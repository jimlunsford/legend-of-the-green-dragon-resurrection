<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * The chat feed (maintenance task 37, Jim's decision of 2026-12-19; chatfeed.php, resurrection_commentary_feed() in
 * lib/commentary.php, the RESURRECTION_FEED_HIT branches in common.php).
 *
 * Pages and feed requests run as BattleCommentaryRenderTest runs them: the PHP CLI over a symlinked tree, one PHP
 * session per player kept across the requests, the status read at shutdown. The feed's headers are an HTTP test's
 * (tests/tooling/test_live_chat_http.py): the CLI sends none.
 *
 * - The feed is not a hit: the account row (laston included), the last hit, the counter, the restore page and the
 *   allowed navigation are as they were, and the talk form's next post is accepted. An idle player who only polls is
 *   signed out after LOGINTIMEOUT as one who does nothing.
 * - Access: only a section the page granted (its newest page, for a signed-in player) in the last LOGINTIMEOUT seconds,
 *   for the clan, clan rank and staff flags it was granted to, and not blocked; 400, 403, 405 and 429 as the brief says.
 * - The answer: oldest first, at most 25 and "more", no locked account's comment, each row the page's row for the same
 *   comment with the name unlinked and no moderator controls; task 36's escaping checks against the feed's rows. Since
 *   maintenance task 55 the server's time stands beside them, and the list has the words the script says an age in.
 *
 * The tree's modules/ is a folder of links to the bundled modules and one test-only module, rzfeedblock, that blocks
 * a section when the test turns it on; its rows are removed afterwards.
 */
final class LiveChatFeedTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic live chat player password';
    private const string BLOCKER = <<<'PHP'
        <?php
        // A test-only module (tests/unit/LiveChatFeedTest.php, maintenance task 37); never shipped.
        function rzfeedblock_getmoduleinfo() {
            return ['name' => 'Chat feed block fixture', 'version' => '1.0', 'author' => 'Tests', 'category' => 'Tests', 'download' => ''];
        }
        function rzfeedblock_install() { return true; }
        function rzfeedblock_uninstall() { return true; }
        function rzfeedblock_dohook($hookname, $args) {
            if ($hookname === 'blockcommentarea' && ($args['section'] ?? '') === 'gardens') $args['block'] = 'yes';
            return $args;
        }
        PHP;

    private static string $tree = '';
    private static string $work = '';
    private static bool $installed = false;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $root = (string)realpath(self::ROOT);
        self::$work = sys_get_temp_dir() . '/resurrection-live-chat-' . bin2hex(random_bytes(6));
        self::$tree = self::$work . '/tree';
        mkdir(self::$tree . '/.sessions', 0700, true);
        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'dbconnect.php', 'modules'], true)) { continue; }
            symlink($root . '/' . $entry, self::$tree . '/' . $entry);
        }
        mkdir(self::$tree . '/modules');
        foreach (scandir($root . '/modules') ?: [] as $entry) {
            if (!in_array($entry, ['.', '..'], true)) { symlink($root . '/modules/' . $entry, self::$tree . '/modules/' . $entry); }
        }
        file_put_contents(self::$tree . '/modules/rzfeedblock.php', self::BLOCKER);
        file_put_contents(self::$tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
        chmod(self::$tree . '/dbconnect.php', 0600);
        $state = self::php('echo resurrection_install_state();');
        if ($state === 'empty') {
            [$code, $out, $err] = self::process([PHP_BINARY, 'scripts/install.php', '--modules=none', self::$tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'LiveChatAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic live chat admin password'] + getenv());
            if ($code !== 0) { throw new \RuntimeException('Install failed: ' . $err . $out); }
            self::$installed = true;
        } elseif ($state !== 'installed') {
            throw new \RuntimeException('The disposable test database must be empty or installed, not ' . $state);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree === '') { return; }
        try {
            if (self::$installed) {
                self::php('foreach (array_column(db_query("SHOW TABLES"), "Tables_in_resurrection_test") as $t) db_query("DROP TABLE " . db_identifier($t));');
            } else {
                self::php('db_query("DELETE FROM module_hooks WHERE modulename=?", true, ["rzfeedblock"]); db_query("DELETE FROM modules WHERE modulename=?", true, ["rzfeedblock"]);');
            }
        } finally {
            self::remove(self::$work);
            self::$tree = '';
        }
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
    }

    /**
     * After a feed request the account row (laston included), the last hit, the counter, the restore page, the allowed
     * navigation and the talk form's counter are exactly as before it, and the comment the player then posts from the
     * page is accepted. Each of the three RESURRECTION_FEED_HIT branches in common.php is pinned here: without the last
     * hit's the session's lasthit moves, without the counter's the post is refused (its counter no longer matches), and
     * the restore page stays the page's own, never the feed's address.
     */
    public function testTheFeedChangesNothingAndThePostAfterItIsAccepted(): void
    {
        $this->withPlayer('RzFeedQuiet', [], function (array $s): void {
            $this->withSection('village', [[$s['acctid'], 'Before the feed.']], function () use ($s): void {
                [$status, $page] = $this->request($s, 'village.php', 'GET', null, true);
                self::assertSame(200, $status);
                // An older last hit, so a refreshed one would show.
                $this->editSession($s, '$_SESSION["session"]["lasthit"] -= 100;');
                $before = $this->snapshot($s);
                self::assertSame('village.php', $before['account']['restorepage']);
                [$status, $body] = $this->request($s, 'chatfeed.php?section=village&after=0');
                self::assertSame(200, $status, $body);
                self::assertCount(1, $this->json($body)['rows']);
                $after = $this->snapshot($s);
                self::assertSame($before['account'], $after['account'], 'the account row, laston included');
                foreach (['lasthit', 'counter', 'commentcounter', 'allowednavs', 'lastcom', 'lastcommentid'] as $key) {
                    self::assertSame($before['session'][$key], $after['session'][$key], $key);
                }
                // The session's copy of the account (the feed does not save it, so it keeps the stored one).
                self::assertSame($before['account']['restorepage'], $after['session']['user']['restorepage'] ?? $before['account']['restorepage'], 'the restore page');
                self::assertSame($before['account']['allowednavs'], serialize($after['session']['allowednavs']));
                // The post from the page the player had open.
                $fields = $this->talkForm($page);
                $fields['insertcommentary'] = 'After the feed.';
                [$status] = $this->request($s, (string)$this->talkAction($page), 'POST', $fields);
                self::assertSame(200, $status);
                self::assertSame(['Before the feed.', 'After the feed.'], array_column(json_decode(self::php('echo json_encode(db_query("SELECT comment FROM commentary WHERE section=? ORDER BY commentid", true, ["village"]));'), true), 'comment'));
            });
        });
    }

    /**
     * An idle player who only polls is signed out after LOGINTIMEOUT, as one who does nothing: each moves back in time
     * twice by 500 seconds (the default timeout is 900), one polling between, and the next request of each ends the
     * session the same way. A poll that kept the player signed in would have left them 500 seconds from their last hit.
     */
    public function testAnIdlePlayerWhoOnlyPollsIsSignedOutAsOneWhoDoesNothing(): void
    {
        self::assertSame('900', trim(self::php('echo getsetting("LOGINTIMEOUT", 900);')));
        $this->withPlayer('RzFeedPoller', [], function (array $poller): void {
            $this->withPlayer('RzFeedIdler', [], function (array $idler) use ($poller): void {
                $this->withSection('village', [[$idler['acctid'], 'Anyone there?']], function () use ($poller, $idler): void {
                    $back = static fn (array $s): string => '$_SESSION["session"]["lasthit"] -= 500;'
                        . ' db_query("UPDATE accounts SET laston=FROM_UNIXTIME(UNIX_TIMESTAMP(laston)-500) WHERE acctid=?", true, [' . $s['acctid'] . ']);';
                    foreach ([$poller, $idler] as $s) {
                        self::assertSame(200, $this->request($s, 'village.php', 'GET', null, true)[0]);
                        $this->editSession($s, $back($s));
                    }
                    [$status, $body] = $this->request($poller, 'chatfeed.php?section=village&after=0');
                    self::assertSame(200, $status, $body);
                    foreach ([$poller, $idler] as $s) { $this->editSession($s, $back($s)); }
                    $ends = [];
                    foreach (['poller' => [$poller, 'chatfeed.php?section=village&after=0'], 'idler' => [$idler, 'village.php']] as $who => [$s, $url]) {
                        [$status, $body] = $this->request($s, $url);
                        $ends[$who] = [$status, $body, is_file(self::$tree . '/.sessions/sess_' . $s['id']),
                            (int)self::php('echo db_query("SELECT loggedin FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . '])[0]["loggedin"];')];
                    }
                    self::assertSame([303, '', false, 0], $ends['idler'], 'one who does nothing is signed out');
                    self::assertSame($ends['idler'], $ends['poller'], 'one who only polls is signed out the same way');
                });
            });
        });
    }

    /**
     * 403 for a section never shown, a grant older than LOGINTIMEOUT, another clan's hall, a hall the player has left, a
     * petition's notes and Staff chat for a player, __all__ (also after the moderation page) and a blocked section; 400
     * for a bad section or after; 405 for any method but GET. A refusal changes nothing in the session.
     */
    public function testTheFeedAnswersOnlyForASectionThePageGranted(): void
    {
        $this->withPlayer('RzFeedGate', [], function (array $s): void {
            $this->withClan('RZG', [$s['acctid']], function (int $clan) use ($s): void {
                $this->withClan('RZO', [], function (int $other) use ($s, $clan): void {
                    $this->withSection('clan-' . $other, [[0, '/gameThe other hall.']], function () use ($s, $clan, $other): void {
                        $this->withSection('clan-' . $clan, [[$s['acctid'], 'Our hall.']], function () use ($s, $clan, $other): void {
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=village&after=0')[0], 'a section never shown');
                            self::assertSame(200, $this->request($s, 'village.php', 'GET', null, true)[0]);
                            $this->editSession($s, '$_SESSION["commentary_feed"]["village"] -= 901;');
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=village&after=0')[0], 'a grant older than LOGINTIMEOUT');
                            // The player's own hall answers; another clan's, never shown, does not.
                            [$status, $page] = $this->request($s, 'clan.php', 'GET', null, true);
                            self::assertSame(200, $status);
                            self::assertStringContainsString("data-rz-feed='chatfeed.php?section=clan-$clan'", $page);
                            self::assertSame(200, $this->request($s, "chatfeed.php?section=clan-$clan&after=0")[0], 'the player\'s own hall');
                            self::assertSame(403, $this->request($s, "chatfeed.php?section=clan-$other&after=0")[0], 'another clan\'s hall');
                            // A player who leaves the clan loses the hall's grant (its scope: clan, rank, staff flags).
                            $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                            self::php('db_query("UPDATE accounts SET clanid=0, clanrank=0 WHERE acctid=?", true, [' . $s['acctid'] . ']);');
                            self::assertSame(403, $this->request($s, "chatfeed.php?section=clan-$clan&after=0")[0], 'a hall the player has left');
                            // Pages a player is refused record nothing.
                            $this->request($s, 'superuser.php', 'GET', null, true);
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=superuser&after=0')[0], 'Staff chat for a player');
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=pet-1&after=0')[0], 'a petition\'s notes for a player');
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=__all__&after=0')[0], '__all__');
                            foreach (['section=village', 'after=0', 'section=&after=0', 'section=a+b&after=0', 'section=' . str_repeat('a', 21) . '&after=0',
                                         'section[]=village&after=0', 'section=village&after=-1', 'section=village&after=1.5', 'section=village&after=+1',
                                         'section=village&after=01', 'section=village&after=99999999999999999999', 'section=village&after[]=0',
                                         'section=village&after=0&posts=a', 'section=village&after=0&posts=1,', 'section=village&after=0&posts=0', 'section=village&after=0&posts[]=1', 'section=village&after=0&open=-1',
                                         'section=village&after=0&posts=' . implode(',', range(1, 101)), 'section=village&all=x', 'section=village&all=-1'] as $query) {
                                self::assertSame(400, $this->request($s, 'chatfeed.php?' . $query)[0], $query);
                            }
                            $state = $this->session($s);
                            foreach (['PUT', 'HEAD'] as $method) {
                                self::assertSame(405, $this->request($s, 'chatfeed.php?section=village&after=0', $method)[0], $method);
                            }
                            // A POST is a heart since maintenance task 96: without the form token it is refused.
                            self::assertSame(403, $this->request($s, 'chatfeed.php?section=village&after=0', 'POST', [])[0]);
                            self::assertSame($state['commentary_feed'] ?? null, $this->session($s)['commentary_feed'] ?? null, 'a refusal records nothing');
                            self::assertArrayNotHasKey('commentary_feed_answered', $this->session($s));
                        });
                    });
                });
            });
        });
        // A moderator: the moderation pages record no grant, so __all__ and the area they showed answer 403.
        $this->withPlayer('RzFeedModerator', ['superuser' => 80], function (array $s): void {
            $this->withSection('village', [[$s['acctid'], 'Order.']], function () use ($s): void {
                $this->request($s, 'moderate.php', 'GET', null, true);
                $this->request($s, 'moderate.php?area=village', 'GET', null, true);
                self::assertArrayNotHasKey('commentary_feed', $this->session($s));
                self::assertSame(403, $this->request($s, 'chatfeed.php?section=__all__&after=0')[0]);
                self::assertSame(403, $this->request($s, 'chatfeed.php?section=village&after=0')[0]);
            });
        });
        // A blocked section: granted by its page, then blocked by a module, answers 403; unblocked, 200.
        $this->withPlayer('RzFeedBlocked', [], function (array $s): void {
            $this->withSection('gardens', [[$s['acctid'], 'Among the flowers.']], function () use ($s): void {
                self::assertSame(200, $this->request($s, 'gardens.php', 'GET', null, true)[0]);
                self::assertIsInt($this->session($s)['commentary_feed']['gardens'] ?? null);
                self::php('db_query("INSERT INTO modules (modulename,formalname,moduleauthor,active,filename,installdate,installedby,category,infokeys,version,download,description,filemoddate) VALUES (?,?,?,1,?,NOW(),?,?,?,?,?,?,?)", true,'
                    . ' ["rzfeedblock", "Chat feed block fixture", "Tests", "rzfeedblock.php", "Tests", "Tests", "|name|version|author|category|download|", "1.0", "", "", date("Y-m-d H:i:s", filemtime("modules/rzfeedblock.php"))]);'
                    . ' db_query("INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)", true, ["rzfeedblock", "blockcommentarea", "rzfeedblock_dohook", "", 50]);');
                try {
                    self::assertSame(403, $this->request($s, 'chatfeed.php?section=gardens&after=0')[0], 'a blocked section');
                } finally {
                    self::php('db_query("DELETE FROM module_hooks WHERE modulename=?", true, ["rzfeedblock"]); db_query("DELETE FROM modules WHERE modulename=?", true, ["rzfeedblock"]);');
                }
                self::assertSame(200, $this->request($s, 'chatfeed.php?section=gardens&after=0')[0], 'the same section unblocked');
            });
        });
    }

    /** One answer per section and session every 10 seconds: a second request inside them is 429 and changes nothing. */
    public function testASecondRequestWithinTenSecondsIs429AndChangesNothing(): void
    {
        $this->withPlayer('RzFeedLimit', [], function (array $s): void {
            $this->withSection('village', [[$s['acctid'], 'Once.']], function () use ($s): void {
                $this->withSection('gardens', [[$s['acctid'], 'Twice.']], function () use ($s): void {
                    $this->request($s, 'village.php', 'GET', null, true);
                    $this->request($s, 'gardens.php', 'GET', null, true);
                    self::assertSame(200, $this->request($s, 'chatfeed.php?section=village&after=0')[0]);
                    $before = $this->snapshot($s);
                    [$status, $body] = $this->request($s, 'chatfeed.php?section=village&after=0');
                    self::assertSame(429, $status);
                    self::assertSame(['error' => 'Too soon.'], $this->json($body));
                    self::assertSame($before, $this->snapshot($s), 'a 429 changes nothing, the time of the last answer included');
                    // Each section has its own limit.
                    self::assertSame(200, $this->request($s, 'chatfeed.php?section=gardens&after=0')[0]);
                    // Ten seconds on, the section answers again.
                    $this->editSession($s, '$_SESSION["commentary_feed_answered"]["village"] -= 10;');
                    self::assertSame(200, $this->request($s, 'chatfeed.php?section=village&after=0')[0]);
                });
            });
        });
    }

    /**
     * The answer: {"rows": [{"id", "class", "html", "told"}], "posts", "gone", "more", "now"}, oldest first, at most 25, "more" when there are
     * others, the server's time in "now", no comment of a locked account; each row the page's own post for the same comment,
     * byte for byte, its buttons, its box for a reply and a moderator's "Take It Down" too, but on their own (maintenance task 99; "Delete" on each from task 96, no controls until then), with the
     * name the unlinked span; the own class as on the page. The page's line "Before your last visit" is no row, and no row has a mark
     * (maintenance task 55). With no post named, the answer names none.
     */
    public function testTheAnswerIsThePagesRowsOldestFirst(): void
    {
        $this->withPlayer('RzFeedRows', ['race' => 'Dwarf', 'superuser' => 16], function (array $s): void {
            $this->withPlayer('RzFeedElf', ['race' => 'Elf', 'loggedin' => 0], function (array $elf) use ($s): void {
                $this->withPlayer('RzFeedLocked', ['locked' => 1, 'loggedin' => 0], function (array $locked) use ($s, $elf): void {
                    $this->withClan('RZF', [$elf['acctid']], function () use ($s, $elf, $locked): void {
                        $comments = [[$elf['acctid'], 'Plain words here.'], [$elf['acctid'], ':waves.'], [$locked['acctid'], 'Hidden.'], [$elf['acctid'], '::is thinking.'],
                            [$elf['acctid'], '/me bows.'], [$elf['acctid'], ':`3sings, "`#A merry tune.`3"'], [0, '/gameThe wind howls.'],
                            [$s['acctid'], 'My own `@green`0 words.'], [$elf['acctid'], '`4Red & <b>bold</b> ``tick']];
                        $this->withSection('village', $comments, function (array $ids) use ($s): void {
                            $this->request($s, 'village.php', 'GET', null, true);
                            // A sign-in after a visit that ended before the first of them (lib/sign_in.php).
                            $this->editSession($s, '$_SESSION["last_visit"] = "2026-10-30 07:00:00";');
                            [, $page] = $this->request($s, 'village.php', 'GET', null, true);
                            $before = time();
                            [$status, $body] = $this->request($s, 'chatfeed.php?section=village&after=0');
                            self::assertSame(200, $status, $body);
                            $answer = $this->json($body);
                            self::assertSame(['rows', 'posts', 'gone', 'more', 'now'], array_keys($answer));
                            self::assertSame([[], []], [$answer['posts'], $answer['gone']]);
                            self::assertFalse($answer['more']);
                            self::assertIsInt($answer['now']);
                            self::assertGreaterThanOrEqual($before, $answer['now']);
                            self::assertLessThanOrEqual(time(), $answer['now']);
                            $shown = array_values(array_filter($ids, static fn (int $n): bool => $n !== 2, ARRAY_FILTER_USE_KEY));
                            self::assertSame($shown, array_column($answer['rows'], 'id'), 'oldest first, the locked account\'s comment left out');
                            $items = $this->pageItems($page);
                            self::assertSame(array_reverse($shown), array_keys($items), 'the page has the newest first');
                            $told = $this->told($page);
                            self::assertSame(array_keys($items), array_keys($told));
                            foreach ($answer['rows'] as $row) {
                                self::assertSame(['id', 'class', 'html', 'told'], array_keys($row));
                                // The page's list says the same of it, so that the next answer leaves it out.
                                self::assertSame($told[$row['id']], $row['told']);
                                [$class, $html] = $items[$row['id']];
                                self::assertSame($class, $row['class'], 'the class of ' . $row['id']);
                                // The page links the portrait and the name; since maintenance task 98 what comes in by itself does too, with the same address.
                                self::assertSame($html, $row['html'], 'the row of ' . $row['id']);
                                self::assertSame(str_contains($row['class'], 'rz-comment-game') ? 0 : 2, substr_count($row['html'], "href='bio.php?char="), 'the game\'s own line has nobody\'s page');
                                self::assertSame(str_contains($row['class'], 'rz-comment-own') ? 0 : 1, substr_count($row['html'], "name='removecomment' value='" . $row['id'] . "'>Take It Down</button>"), 'a moderator\'s');
                                self::assertStringNotContainsString('>Delete</button>', $row['html']);
                                self::assertStringContainsString("name='press' value='like:" . $row['id'] . "'", $row['html']);
                                self::assertStringContainsString("<input type='hidden' name='press' value='reply:" . $row['id'] . "'>", $row['html']);
                            }
                            self::assertSame(['rz-comment rz-post', 'rz-comment rz-post', 'rz-comment rz-post', 'rz-comment rz-post', 'rz-comment rz-post', 'rz-comment rz-comment-game rz-post', 'rz-comment rz-comment-own rz-post', 'rz-comment rz-post'],
                                array_column($answer['rows'], 'class'));
                            // The page's line stands over the player's own words, under the one comment after them; the feed has none.
                            self::assertMatchesRegularExpression("#>ick</span></div>(?:(?!rz-comment-text).)*</li><li class='rz-comment-since'><span>Before your last visit</span></li><li class='rz-comment rz-comment-own rz-post'(?:(?!rz-post-acts).)*My own#s", $page);
                            self::assertSame(1, substr_count($page, 'rz-comment-since'));
                            self::assertDoesNotMatchRegularExpression('/rz-comment-(?:new|since)|\\bNew\\b/', $body);
                            // After the newest, nothing but the time.
                            $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                            $answer = $this->json($this->request($s, 'chatfeed.php?section=village&after=' . end($ids))[1]);
                            self::assertSame(['rows' => [], 'posts' => [], 'gone' => [], 'more' => false], array_diff_key($answer, ['now' => 0]));
                            self::assertGreaterThanOrEqual($before, $answer['now']);
                            // The posts it shows, each as the page was told: none is answered, and the answer is small (maintenance task 97).
                            $asked = 'chatfeed.php?section=village&after=' . end($ids) . '&posts=' . implode(',', array_keys($told)) . '&told=';
                            $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                            [, $body] = $this->request($s, $asked . implode(',', $told));
                            self::assertSame(['rows' => [], 'posts' => [], 'gone' => [], 'more' => false], array_diff_key($this->json($body), ['now' => 0]));
                            self::assertLessThan(200, strlen($body));
                            // One it was told something else of, and one it was told nothing of.
                            $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                            $answer = $this->json($this->request($s, $asked . implode(',', array_replace($told, [$ids[0] => '0a1b2c3d4e5f', $ids[1] => ''])))[1]);
                            self::assertSame([$ids[0] => $told[$ids[0]], $ids[1] => $told[$ids[1]]], array_column($answer['posts'], 'told', 'id'));
                            // What is no such list is refused, and one that doesn't fit the posts says nothing of any.
                            foreach (['x', '0a1b2c3d4e5f6'] as $bad) self::assertSame(400, $this->request($s, $asked . $bad)[0], $bad);
                            $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                            self::assertCount(count($told), $this->json($this->request($s, $asked . reset($told))[1])['posts']);
                        });
                    });
                });
            });
        });
        // Thirty comments: the 25 oldest after `after` and "more" while there are others.
        $this->withPlayer('RzFeedMany', [], function (array $s): void {
            $comments = [];
            for ($i = 1; $i <= 30; $i++) { $comments[] = [$s['acctid'], 'Number ' . $i . '.']; }
            $this->withSection('village', $comments, function (array $ids) use ($s): void {
                $this->request($s, 'village.php', 'GET', null, true);
                foreach ([[0, array_slice($ids, 0, 25), true], [$ids[3], array_slice($ids, 4, 25), true], [$ids[4], array_slice($ids, 5, 25), false]] as [$after, $rows, $more]) {
                    $this->editSession($s, 'unset($_SESSION["commentary_feed_answered"]);');
                    $answer = $this->json($this->request($s, 'chatfeed.php?section=village&after=' . $after)[1]);
                    self::assertSame([$rows, $more], [array_column($answer['rows'], 'id'), $answer['more']], 'after ' . $after);
                }
            });
        });
    }

    /** Maintenance task 36's escaping checks, run against the feed's rows (a name, clan tag, comment and verb). */
    public function testTheFeedsRowsAreEscaped(): void
    {
        $this->withPlayer('RzFeedEscape', [], function (array $s): void {
            $this->withPlayer('RzFeedEscapeFriend', ['race' => 'Elf', 'loggedin' => 0], function (array $friend) use ($s): void {
                self::php('db_query("UPDATE accounts SET name=? WHERE acctid=?", true, [' . var_export('Rz<script>alert(1)</script>"q"&amp;`4Red``', true) . ', ' . $friend['acctid'] . ']);');
                $this->withClan('<"&`4', [$friend['acctid']], function () use ($s, $friend): void {
                    $this->withSection('village', [
                        [$friend['acctid'], '<script>alert(2)</script> "q" & `4red`0 tick`z end`'],
                        [$friend['acctid'], ':`3sing<script>alert(3)</script> "q" & `4red`0 `z, "`#Verb <i>text</i> & "q"`3"'],
                    ], function () use ($s): void {
                        $this->request($s, 'village.php', 'GET', null, true);
                        $answer = $this->json($this->request($s, 'chatfeed.php?section=village&after=0')[1]);
                        $raw = '';
                        foreach ($answer['rows'] as $row) { $raw .= "<li class='" . $row['class'] . "'>" . $row['html'] . '</li>'; }
                        $list = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><ul>' . $raw . '</ul>', LIBXML_NOERROR)->querySelector('ul');
                        self::assertNotNull($list);
                        $items = $list->querySelectorAll('li.rz-post');
                        self::assertSame(2, $items->length);
                        self::assertSame(0, $list->querySelectorAll('script, i')->length);
                        self::assertDoesNotMatchRegularExpression('/<(?:script|i)\b/i', $raw);
                        foreach (['alert(1)', 'alert(2)', 'alert(3)'] as $marker) { self::assertStringContainsString('&lt;script&gt;' . $marker, $raw); }
                        self::assertDoesNotMatchRegularExpression('/&(?![a-z]+;|#[0-9]+;)/i', (string)preg_replace('/<[^>]*>/', '', $raw));
                        foreach ($items as $item) {
                            $name = $item->querySelector('.rz-comment-head > a.rz-comment-name[href^="bio.php?char="]');
                            self::assertSame('Rz<script>alert(1)</script>"q"&amp;Red`', $name?->textContent);
                            self::assertSame('Red`', $name?->querySelector('.colDkRed')?->textContent);
                            self::assertSame('<"&', $item->querySelector('.rz-comment-clan > .rz-comment-tag')?->textContent);
                        }
                        self::assertSame('<script>alert(2)</script> "q" & red tick`z end`', $items[0]->querySelector('.rz-comment-text')?->textContent);
                        self::assertSame('red', $items[0]->querySelector('.rz-comment-text .colDkRed')?->textContent);
                        self::assertSame('sing<script>alert(3)</script> "q" & red `z', $items[1]->querySelector('.rz-comment-verb')?->textContent);
                        self::assertSame('Verb <i>text</i> & "q"', $items[1]->querySelector('.rz-comment-text')?->textContent);
                        foreach ($list->querySelectorAll('*') as $element) {
                            foreach ($element->attributes as $attribute) {
                                self::assertDoesNotMatchRegularExpression('/alert|script|[<>"`]|Verb|tick|sing/', $attribute->value, $element->tagName . ' ' . $attribute->name);
                            }
                        }
                    });
                });
            });
        });
    }

    /**
     * The grant: recorded by the newest page of a section's list (no comscroll, or 0 with no cid) for a signed-in
     * player, with data-rz-feed, data-rz-feed-after (the newest comment) and data-rz-feed-limit (the page's size) on
     * the list; not by an older page, the Newer page back from it, the moderation pages or a signed-out visitor, whose
     * list has none of them. A signed-out feed request gets the redirect every page gives and no rows.
     */
    public function testTheGrantIsRecordedOnTheNewestPageOnly(): void
    {
        $this->withPlayer('RzFeedGrant', [], function (array $s): void {
            $comments = [];
            for ($i = 1; $i <= 30; $i++) { $comments[] = [$s['acctid'], 'Grant ' . $i . '.']; }
            $this->withSection('village', $comments, function (array $ids) use ($s): void {
                $before = time();
                [, $page] = $this->request($s, 'village.php', 'GET', null, true);
                $granted = $this->session($s)['commentary_feed']['village'] ?? null;
                self::assertIsInt($granted);
                self::assertGreaterThanOrEqual($before, $granted);
                self::assertSame(["<ul class='rz-comments rz-posts' data-rz-talk='chatfeed.php?section=village' data-rz-feed='chatfeed.php?section=village' data-rz-feed-after='" . end($ids) . "' data-rz-feed-limit='25' data-rz-feed-refresh-word='Refresh'" . self::STOPPED . " data-rz-feed-told='" . implode(',', array_reverse(array_slice($ids, 5))) . "'>"],
                    $this->lists($page));
                foreach (['village.php?comscroll=1&refresh=1' => 'an older page', 'village.php?comscroll=0&refresh=1' => 'the Newer page back'] as $url => $label) {
                    $this->editSession($s, 'unset($_SESSION["commentary_feed"]);');
                    [, $page] = $this->request($s, $url, 'GET', null, true);
                    self::assertArrayNotHasKey('commentary_feed', $this->session($s), $label);
                    // The hearts and "See All" work in place there too.
                    self::assertSame(["<ul class='rz-comments rz-posts' data-rz-talk='chatfeed.php?section=village' data-rz-feed-refresh-word='Refresh'>"], $this->lists($page), $label);
                }
                $this->editSession($s, 'unset($_SESSION["commentary_feed"]);');
                [, $page] = $this->request($s, 'village.php?comscroll=0', 'GET', null, true);
                self::assertIsInt($this->session($s)['commentary_feed']['village'] ?? null, 'comscroll 0 with no cid is the newest page');
            });
        });
        $this->withPlayer('RzFeedModGrant', ['superuser' => 80], function (array $s): void {
            $this->withSection('village', [[$s['acctid'], 'Moderated.']], function () use ($s): void {
                [, $page] = $this->request($s, 'moderate.php?area=village', 'GET', null, true);
                self::assertArrayNotHasKey('commentary_feed', $this->session($s));
                self::assertStringNotContainsString('data-rz-feed', $page);
            });
        });
        // A signed-out visitor: the MoTD's commentary, shown without a grant or the feed's attributes.
        $this->withSection('motd', [[0, '/gameA notice.']], function (): void {
            $visitor = ['id' => 'rzfeedvisitor' . bin2hex(random_bytes(6)), 'acctid' => 0, 'authversion' => 0, 'superuser' => 0, 'signedout' => true];
            try {
                [$status, $page] = $this->request($visitor, 'motd.php');
                self::assertSame(200, $status);
                self::assertSame(["<ul class='rz-comments rz-posts'>"], $this->lists($page));
                self::assertArrayNotHasKey('commentary_feed', $this->session($visitor));
                [$status, $body] = $this->request($visitor, 'chatfeed.php?section=motd&after=0');
                self::assertSame(302, $status, 'the redirect every page gives a signed-out visitor');
                self::assertStringNotContainsString('rows', $body);
            } finally {
                foreach (glob(self::$tree . '/.sessions/sess_' . $visitor['id']) ?: [] as $file) { unlink($file); }
            }
        });
    }

    /**
     * What the script needs to go on saying how old a comment is (maintenance task 55): for a player who reads Relative
     * Time the list has the words of it, a host's translation with its own marks escaped, and a row from the feed says its
     * age as the page does; for one who reads Real Time or no time the list has none of them.
     */
    public function testTheListHasTheWordsOfAnAgeForRelativeTimeAlone(): void
    {
        $this->withPlayer('RzFeedAges', [], function (array $s): void {
            $this->withSection('village', [[$s['acctid'], 'How long ago?']], function (array $ids) use ($s): void {
                $list = "<ul class='rz-comments rz-posts' data-rz-talk='chatfeed.php?section=village' data-rz-feed='chatfeed.php?section=village' data-rz-feed-after='" . $ids[0] . "' data-rz-feed-limit='25'";
                $end = " data-rz-feed-refresh-word='Refresh'" . self::STOPPED . " data-rz-feed-told='" . $ids[0] . "'>";
                $prefs = fn (string $code) => self::php('$p = unserialize(db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . '])[0]["prefs"], ["allowed_classes" => false]); ' . $code
                    . ' db_query("UPDATE accounts SET prefs=? WHERE acctid=?", true, [serialize($p), ' . $s['acctid'] . ']);');
                $ages = " data-rz-ago-now='just now' data-rz-ago-m='m' data-rz-ago-h='h' data-rz-ago-d='d'";
                foreach (['$p["timestamp"] = 0;' => '', '$p["timestamp"] = 1;' => '', '$p["timestamp"] = 2;' => $ages, 'unset($p["timestamp"]);' => $ages] as $code => $words) {
                    $prefs($code);
                    [, $page] = $this->request($s, 'village.php', 'GET', null, true);
                    self::assertSame([$list . $words . $end], $this->lists($page), $code);
                }
                self::assertSame(1, preg_match("#<time class='rz-comment-time' datetime='[^']+'>[1-9][0-9]*d</time>#", $page, $time));
                self::assertStringContainsString($time[0], $this->json($this->request($s, 'chatfeed.php?section=village&after=0')[1])['rows'][0]['html']);
                self::php('foreach ([["just now", "g\'rade `4e\"ben"], ["d", " Tage"]] as [$in, $out]) db_query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (\'en\',\'datetime\',?,?,\'RzFeedAges\',\'1\')", true, [$in, $out]);');
                try {
                    [, $page] = $this->request($s, 'village.php', 'GET', null, true);
                    self::assertSame([$list . " data-rz-ago-now='g&#039;rade &#96;4e&quot;ben' data-rz-ago-m='m' data-rz-ago-h='h' data-rz-ago-d=' Tage'" . $end], $this->lists($page));
                    self::assertMatchesRegularExpression("#<time [^>]*>[1-9][0-9]* Tage</time>#", $page);
                } finally {
                    self::php('db_query("DELETE FROM translations WHERE author=\'RzFeedAges\'");');
                }
            });
        });
    }

    // The pages.

    /** What the list has the script say when it stops for good (maintenance task 97). */
    private const string STOPPED = " data-rz-feed-stopped='New messages have stopped coming in.'";

    /** @return list<string> the opening tag of each comment list on the page, but for the address its own Refresh leads to and the twelve letters of each post */
    private function lists(string $page): array
    {
        preg_match_all("/<ul class='rz-comments rz-posts'[^>]*>/", $page, $found);
        return preg_replace(["/ data-rz-feed-refresh='[^']*'/", "/(?<=[',])(\\d+):[a-f0-9]{12}(?=[',])/"], ['', '$1'], $found[0]);
    }

    /** @return array<int, string> what the page's list was told each post is like, by its number */
    private function told(string $page): array
    {
        self::assertSame(1, preg_match("/ data-rz-feed-told='([^']*)'/", $page, $found));
        return array_column(array_map(static fn (string $one): array => explode(':', $one), $found[1] === '' ? [] : explode(',', $found[1])), 1, 0);
    }

    /**
     * The page's posts by comment id: [class, inner markup as printed]. None of them has a reply.
     * @return array<int, array{0: string, 1: string}>
     */
    private function pageItems(string $page): array
    {
        preg_match_all("#<li class='([^']* rz-post)' id='rz-line-([0-9]+)'>(.*?)</li>(?=<li class='rz-comment|</ul>\s*<div class='rz-talkfoot'>)#s", $page, $found, PREG_SET_ORDER);
        $items = [];
        foreach ($found as [, $class, $id, $html]) $items[(int)$id] = [$class, $html];
        return $items;
    }

    /** @return array<string, string> the talk form's fields as the browser sends them, less the comment */
    private function talkForm(string $page): array
    {
        $form = \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR)->querySelector('form.rz-talkform');
        self::assertNotNull($form);
        $fields = [];
        foreach ($form->querySelectorAll('input[type="hidden"]') as $input) { $fields[(string)$input->getAttribute('name')] = (string)$input->getAttribute('value'); }
        return $fields;
    }

    private function talkAction(string $page): ?string
    {
        return \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR)->querySelector('form.rz-talkform')?->getAttribute('action');
    }

    /** @return array<mixed> */
    private function json(string $body): array
    {
        $answer = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        return $answer;
    }

    /**
     * The account's row and the session as they stand.
     * @param array<string, mixed> $s
     * @return array{account: array<string, mixed>, session: array<string, mixed>, feed: mixed}
     */
    private function snapshot(array $s): array
    {
        $account = json_decode(self::php('echo json_encode(db_query("SELECT * FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . '])[0]);'), true);
        $session = $this->session($s);
        return ['account' => $account, 'session' => $session['session'] + ['commentcounter' => null, 'lastcom' => null, 'lastcommentid' => null],
            'feed' => [$session['commentary_feed'] ?? null, $session['commentary_feed_answered'] ?? null, $session['commentary_feed_scope'] ?? null]];
    }

    /**
     * @param array<string, mixed> $s
     * @return array<string, mixed>
     */
    private function session(array $s): array
    {
        $file = self::$tree . '/.sessions/sess_' . $s['id'];
        if (!is_file($file)) { return []; }
        $out = self::process([PHP_BINARY, '-r', 'session_save_path(' . var_export(self::$tree . '/.sessions', true) . '); session_id(' . var_export($s['id'], true) . ');'
            . ' session_start(["read_and_close" => true]); echo json_encode($_SESSION);'], self::$tree);
        self::assertSame([0, ''], [$out[0], $out[2]], $out[1] . $out[2]);
        $session = json_decode($out[1], true);
        self::assertIsArray($session);
        return $session;
    }

    /** @param array<string, mixed> $s */
    private function editSession(array $s, string $code): void
    {
        self::php('session_save_path(' . var_export(self::$tree . '/.sessions', true) . '); session_id(' . var_export($s['id'], true) . '); session_start(); ' . $code . ' session_write_close();');
    }

    /**
     * One request in the player's session: [status, body]. A page may first set the account's allowed navigation to its
     * own URL, as the link that led there would have.
     *
     * @param array<string, mixed> $s
     * @param array<string, string>|null $post
     * @return array{0: int, 1: string}
     */
    private function request(array $s, string $url, string $method = 'GET', ?array $post = null, bool $allow = false): array
    {
        if ($allow) {
            self::php('db_query("UPDATE accounts SET allowednavs=?, restorepage=? WHERE acctid=?", true, [serialize([' . var_export($url, true) . ' => true]), "village.php", ' . $s['acctid'] . ']);');
        }
        [$script, $query] = array_pad(explode('?', html_entity_decode($url), 2), 2, '');
        parse_str($query, $get);
        $uri = '/' . $script . ($query === '' ? '' : '?' . $query);
        $status = self::$work . '/status';
        if (is_file($status)) unlink($status);
        $session = empty($s['signedout'])
            ? "if (!isset(\$_SESSION['session'])) \$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$s['acctid']}, 'loggedin' => true]],\n"
                . "    'auth_version' => {$s['authversion']}, 'auth_privileges' => {$s['superuser']}];\n"
            : '';
        file_put_contents(self::$work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => " . var_export($method, true) . ", 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            "\$_POST = " . var_export($post ?? [], true) . ";\n" .
            "\$_COOKIE = [session_name() => " . var_export($s['id'], true) . "];\n" .
            "register_shutdown_function(static function (): void { file_put_contents(" . var_export($status, true) . ", (string)(http_response_code() ?: 200)); });\n" .
            "session_save_path(" . var_export(self::$tree . '/.sessions', true) . "); session_id(" . var_export($s['id'], true) . "); session_start();\n" .
            $session .
            "require '$script';\n");
        [$code, $out, $err] = self::process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . self::$tree . '/.sessions', self::$work . '/page.php'], self::$tree);
        self::assertSame(0, $code, $url . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $url);
        return [(int)file_get_contents($status), $out];
    }

    // The fixtures.

    /**
     * Creates a player with these account fields, runs $test with a session for them, and removes them, their comments
     * and their session afterwards.
     *
     * @param array<string, int|string> $fields
     */
    private function withPlayer(string $login, array $fields, callable $test): void
    {
        $fields += ['loggedin' => 1, 'turns' => 10, 'gold' => 100, 'laston' => date('Y-m-d H:i:s'), 'lasthit' => date('Y-m-d H:i:s', time() + 60)];
        $set = implode(', ', array_map(fn ($k) => $k . '=?', array_keys($fields)));
        $id = (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', ' . var_export(self::PASSWORD, true) . ');'
            . ' db_query("UPDATE accounts SET ' . $set . ' WHERE acctid=?", true, array_merge(' . var_export(array_values($fields), true) . ', [$id])); echo $id;');
        self::assertGreaterThan(0, $id);
        $row = json_decode(self::php('echo json_encode(db_query("SELECT authversion, superuser FROM accounts WHERE acctid=?", true, [' . $id . '])[0]);'), true);
        $s = ['id' => 'rzfeed' . bin2hex(random_bytes(8)), 'acctid' => $id, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
        try {
            $test($s);
        } finally {
            self::php('db_query("DELETE FROM commentary WHERE author=?", true, [' . $id . ']);'
                . ' foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $id . ']);');
            foreach (glob(self::$tree . '/.sessions/sess_' . $s['id']) ?: [] as $file) { unlink($file); }
        }
    }

    /**
     * Runs $test with only these comments in the section, [author, text] at 2026-10-30 08:00 and a minute apart, with
     * the ids given to $test in order; each player sees real time stamps, and comments from 08:00 on are new to them.
     *
     * @param list<array{0: int, 1: string}> $comments
     */
    private function withSection(string $section, array $comments, callable $test): void
    {
        $insert = 'db_query("DELETE FROM commentary WHERE section=?", true, [' . var_export($section, true) . ']); $ids = [];';
        foreach ($comments as $n => [$author, $text]) {
            $insert .= ' db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, [' . var_export($section, true) . ', ' . $author . ', '
                . var_export($text, true) . ', "' . sprintf('2026-10-30 %02d:%02d:00', 8 + intdiv($n, 60), $n % 60) . '"]); $ids[] = (int)db_query("SELECT MAX(commentid) AS id FROM commentary")[0]["id"];';
        }
        $insert .= ' foreach (db_query("SELECT acctid, prefs FROM accounts WHERE login LIKE ?", true, ["RzFeed%"]) as $a) {'
            . ' $p = $a["prefs"] === "" ? [] : unserialize($a["prefs"], ["allowed_classes" => false]); $p["timestamp"] = 1; $p["timeformat"] = "[m/d h:ia]";'
            . ' db_query("UPDATE accounts SET prefs=?, recentcomments=? WHERE acctid=?", true, [serialize($p), "2026-10-30 08:00:00", $a["acctid"]]); }'
            . ' echo json_encode($ids);';
        $ids = json_decode(self::php($insert), true);
        try {
            $test($ids);
        } finally {
            self::php('db_query("DELETE FROM commentary WHERE section=?", true, [' . var_export($section, true) . ']);');
        }
    }

    /**
     * Runs $test with a clan of this short name whose members are its members, then removes it.
     *
     * @param list<int> $members
     */
    private function withClan(string $short, array $members, callable $test): void
    {
        $name = 'Live Chat Clan ' . bin2hex(random_bytes(3));
        $clan = (int)self::php('db_query("INSERT INTO clans (clanname, clanshort, clanmotd, clandesc, motdauthor, descauthor, customsay) VALUES (?, ?, ?, ?, 0, 0, ?)", true, [' . var_export($name, true) . ', ' . var_export($short, true) . ', "", "", ""]);'
            . ' echo db_query("SELECT clanid FROM clans WHERE clanname=?", true, [' . var_export($name, true) . '])[0]["clanid"];');
        if ($members !== []) {
            self::php('db_query("UPDATE accounts SET clanid=?, clanrank=? WHERE acctid IN (' . implode(',', array_map('intval', $members)) . ')", true, [' . $clan . ', 31]);');
        }
        try {
            $test($clan);
        } finally {
            self::php('db_query("DELETE FROM clans WHERE clanid=?", true, [' . $clan . ']);');
        }
    }

    // Processes.

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private static function php(string $code): string
    {
        $preamble = 'require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = self::process([PHP_BINARY, '-r', $preamble . ' ' . $code], self::$tree);
        if ($exit !== 0 || $err !== '') { throw new \RuntimeException("exit $exit: $err$out"); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private static function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('proc_open failed'); }
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { self::remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
