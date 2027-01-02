<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\CommentSnapshot;
use Resurrection\Security\Csrf;

/**
 * The ground of the one feed (maintenance task 95; lib/posts.php, docs/history/maintenance/MAINT95-20270101.md): the one rule for what a player
 * sees, in the chat's queries and the chat feed's; the public places; who may act on what is said and who may speak; the actions, each with its
 * refusals, at the edge of its numbers and twice; and what goes with what. A line is a row of commentary, a post is a line that answers
 * nothing, a reply is a line that answers a post.
 *
 * It runs on the installed test database, so its name sorts after FreshInstallTest's; what it writes there is removed, so that UpgradeTest finds
 * the tables as the install left them. The pages over HTTP are tests/tooling/test_one_feed_http.py's.
 */
final class PostsTest extends TestCase
{
    private const array TABLES = ['commentary_likes', 'commentary_reports', 'commentary_names', 'commentary_taken', 'account_follows', 'account_blocks', 'account_feed', 'account_pages', 'account_page_reports', 'moderatedpages'];
    /** The game's own closed places; the Shades' section is the gypsy's tent's too. */
    private const array CLOSED = ['clan-3', 'veterans', 'hunterlodge', 'shade', 'superuser', 'pet-5'];
    private const array VILLAGES = ['village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll'];
    private const array MODULES = ['darkhorse', 'racehuman', 'raceelf', 'racedwarf', 'racetroll'];
    // The races' villages are there, and the races' modules name them, only while Multiple Cities is on, which an install leaves off.

    /** @var list<int> */
    private array $made = [];
    /** @var array<string, string|null> */
    private array $game = [];
    /** @var list<array<string, mixed>> which modules were on */
    private array $modules = [];
    private int $firstLine = 0;
    private int $firstRecord = 0;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'modules', 'output', 'translator', 'sanitize', 'holiday_texts', 'http', 'datetime', 'e_rand', 'buffs', 'tempstat', 'pageparts', 'debuglog', 'addnews', 'arrayutil', 'settings', 'datacache', 'forms', 'censor',
                     'commentary', 'commentary_security', 'player_mutation', 'charcleanup', 'abuse_limits', 'moderation_list', 'posts'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect((string)getenv('RESURRECTION_TEST_DB_HOST'), (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        foreach (['module_settings', 'module_prefs', 'modulehook_queries', 'module_preload', 'navschema', 'navbysection', 'translation_namespace_stack', 'translation_table', 'translatorbuttons', 'seentlbuttons', 'blocked_modules', 'unblocked_modules', 'nestedtags', 'comsecs'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['block_new_output'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = 'commentary';
        $GLOBALS['navsection'] = $GLOBALS['output'] = $GLOBALS['resline'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = '/village.php';
        $_SERVER['SCRIPT_NAME'] = '/village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $GLOBALS['session'] = ['loggedin' => false, 'user' => ['acctid' => 0, 'superuser' => 0, 'prefs' => []], 'allowednavs' => [], 'counter' => 1];
        $_GET = $_POST = $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        if (!defined('LANGUAGE')) translator_setup();
        foreach (self::TABLES as $table) self::assertSame([], db_query('SELECT * FROM ' . $table), "Fixture invalid: $table has rows.");
        $this->firstLine = (int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'];
        $this->firstRecord = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        // The modules with a place of their own are on, as the recommended install has them, and Multiple Cities is off.
        $this->modules = db_query('SELECT modulename,active FROM modules');
        db_query('UPDATE modules SET active=1 WHERE modulename IN (?,?,?,?,?)', true, self::MODULES);
        self::cities(0);
        // Many lines in a moment: the tests of the limit set their own.
        $this->game('comment_post_limit', '100');
    }

    protected function tearDown(): void
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        if ($connection->inTransaction()) $connection->rollBack();
        foreach (self::TABLES as $table) db_query('DELETE FROM ' . $table);
        db_query('DELETE FROM commentary WHERE commentid>?', true, [$this->firstLine]);
        db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$this->firstRecord]);
        db_query("DELETE FROM module_hooks WHERE modulename='rzplaces'");
        db_query("DELETE FROM modules WHERE modulename='rzplaces'");
        foreach ($this->modules as $module) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$module['active'], $module['modulename']]);
        foreach ($this->made as $id) {
            db_query('DELETE FROM mail WHERE msgto=?', true, [$id]);
            db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        foreach ($this->game as $setting => $value) {
            if ($value === null) db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            else db_query('REPLACE INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        }
        $GLOBALS['settings'] = null;
        $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['session'] = ['user' => ['acctid' => 0]];
        $_GET = $_POST = $_SESSION = [];
    }

    // The fixtures.

    private static function cities(int $active): void { db_query("UPDATE modules SET active=? WHERE modulename='cities'", true, [$active]); $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = []; }

    private function game(string $setting, string $value): void
    {
        if (!array_key_exists($setting, $this->game)) $this->game[$setting] = db_query('SELECT value FROM settings WHERE setting=?', true, [$setting])[0]['value'] ?? null;
        db_query('REPLACE INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        $GLOBALS['settings'] = null;
    }

    /** @param array<string, int|string> $fields */
    private function account(string $login, array $fields = []): int
    {
        $values = $fields + ['login' => $login, 'name' => 'Farmboy ' . $login, 'password' => 'x', 'laston' => date('Y-m-d H:i:s'), 'regdate' => date('Y-m-d H:i:s'), 'restorepage' => 'village.php', 'badguy' => '', 'companions' => 'a:0:{}',
            'allowednavs' => 'a:0:{}', 'specialmisc' => '', 'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'emailaddress' => '', 'emailverified' => '', 'emailvalidation' => '', 'race' => 'Human', 'hitpoints' => 10];
        db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
        return $this->made[] = (int)db_insert_id();
    }

    /** $id signed in, as common.php has the account: alive is what the hit points say. Nothing was shown to this session yet, unless $kept. */
    private static function signIn(int $id, bool $kept = false): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['alive'] = (int)$user['hitpoints'] > 0;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'allowednavs' => [], 'counter' => 1];
        if (!$kept) $_SESSION = [];
    }

    private static function visitor(): void
    {
        $GLOBALS['session'] = ['loggedin' => false, 'user' => ['acctid' => 0, 'superuser' => 0, 'prefs' => [], 'loggedin' => false, 'alive' => false, 'name' => ''], 'allowednavs' => [], 'counter' => 1];
        $_SESSION = [];
    }

    /** A line, put there as the game stores one, $ago seconds old. */
    private static function line(int $author, string $text, int $parent = 0, string $section = 'village', int $ago = 0): int
    {
        db_query('INSERT INTO commentary (section,author,comment,postdate,parent) VALUES (?,?,?,?,?)', true, [$section, $author, $text, date('Y-m-d H:i:s', time() - $ago), $parent]);
        return (int)db_insert_id();
    }

    private static function like(int $line, int $who): void { db_query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,NOW())', true, [$line, $who]); }
    private static function calls(int $line, int $who): void { db_query("INSERT INTO commentary_names (commentid,acctid,name) VALUES (?,?,'x')", true, [$line, $who]); }
    private static function report(int $line, int $who, int $closed = 0): void { db_query("INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),?)", true, [$line, $who, $closed]); }
    private static function blocks(int $who, int $whom): void { db_query('INSERT INTO account_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', true, [$who, $whom]); }
    private static function follows(int $who, int $whom): void { db_query('INSERT INTO account_follows (follower,followed,followdate) VALUES (?,?,NOW())', true, [$who, $whom]); }
    private static function set(int $id, string $column, int $value): void { db_query('UPDATE accounts SET ' . db_identifier($column) . '=? WHERE acctid=?', true, [$value, $id]); }

    /** @return list<int> the lines there are since the test began, in their order */
    private function lines(): array { return array_map('intval', array_column(db_query('SELECT commentid FROM commentary WHERE commentid>? ORDER BY commentid', true, [$this->firstLine]), 'commentid')); }

    /** @return list<list<int>> two columns of a table, in order */
    private static function pairs(string $table, string $one, string $other): array
    {
        return array_map(static fn (array $row): array => [(int)$row[$one], (int)$row[$other]], db_query("SELECT $one,$other FROM $table ORDER BY $one,$other"));
    }

    /** @return array<string, mixed> everything an action could change */
    private function everything(): array
    {
        $all = ['commentary' => db_query('SELECT * FROM commentary ORDER BY commentid'), 'record' => db_query('SELECT * FROM moderatedcomments ORDER BY modid')];
        foreach (self::TABLES as $table) $all[$table] = db_query('SELECT * FROM ' . $table . ' ORDER BY 1,2');
        return $all + ['log' => db_query('SELECT COUNT(*) AS n FROM debuglog'), 'gamelog' => db_query('SELECT COUNT(*) AS n FROM gamelog'), 'mail' => db_query('SELECT COUNT(*) AS n FROM mail')];
    }

    /** An action refused, with nothing changed. */
    private function refused(int $status, string $kind, \Closure $act, string $why = ''): void
    {
        $was = $this->everything();
        self::assertSame(['result' => $kind, 'status' => $status], array_diff_key($act(), ['wait' => 0]), $why);
        self::assertSame($was, $this->everything(), $why);
    }

    /** The talk of a place as its page shows it to whom is signed in. */
    private static function talk(string $section, int $limit = 100): string
    {
        $GLOBALS['output'] = '';
        $GLOBALS['comsecs'] = [];
        viewcommentary($section, 'Speak', $limit, 'says');
        return $GLOBALS['output'];
    }

    /** @return list<string> the fixture's names of the lines in a page or a feed's answer, in the order they stand */
    private static function named(string $text): array
    {
        preg_match_all('/\[([a-z-]+)\]/', $text, $found);
        return $found[1];
    }

    // What a player sees.

    /**
     * Every pair of reader and author, on a post and on a reply to one, in the chat's three queries, the chat feed's and one line's. The
     * readers: a player with a block each way, one nobody knows, and a visitor. The authors: one like any other, one who is locked, one the
     * reader blocks, one who blocks the reader, one whose account is gone, the game itself and the reader. Since maintenance task 96 a page
     * and the feed have the newest first, each with the replies the reader sees: of more than two the oldest, and how many there are.
     */
    public function testTheRuleForEveryPairOfReaderAndAuthorInEveryQueryOfTheTalk(): void
    {
        $me = $this->account('PostsMe');
        $who = ['plain' => $this->account('PostsPlain'), 'locked' => $this->account('PostsLocked', ['locked' => 1]), 'mine' => $this->account('PostsMine'), 'theirs' => $this->account('PostsTheirs'),
            'nobody' => 4294967290, 'game' => 0, 'me' => $me];
        $other = $this->account('PostsOther');
        self::blocks($me, $who['mine']);
        self::blocks($who['theirs'], $me);
        // A block between two others is nobody else's.
        self::blocks($who['plain'], $who['mine']);
        $hidden = static fn (int $reader, string $author, string $section): bool => $author === 'locked' || ($reader === $me && in_array($author, ['mine', 'theirs'], true) && !in_array($section, ['superuser', 'pet-12'], true));
        foreach (['village', 'motd', 'clan-3', 'superuser', 'pet-12', 'pet-shop'] as $section) {
            db_query('DELETE FROM commentary WHERE section=?', true, [$section]);
            $posts = $replies = [];
            $mark = self::line(0, 'The first of all.', 0, $section);
            db_query('DELETE FROM commentary WHERE commentid=?', true, [$mark]);
            foreach ($who as $author => $id) $posts[$author] = self::line($id, "[$author]", 0, $section);
            foreach ($posts as $post => $number) foreach ($who as $author => $id) $replies["$post-$author"] = self::line($id, "[$post-$author]", $number, $section);
            foreach (['me' => $me, 'other' => $other, 'visitor' => 0] as $reader => $id) {
                $id === 0 ? self::visitor() : self::signIn($id);
                $sees = array_values(array_filter(array_keys($who), static fn (string $author): bool => !$hidden($id, $author, $section)));
                // One line, a post or a reply, which is seen only while the post is.
                foreach ($posts as $author => $number) self::assertSame(in_array($author, $sees, true), resurrection_post_seen($number) !== null, "$reader, $author's post in $section");
                foreach ($replies as $pair => $number) {
                    [$post, $author] = explode('-', $pair);
                    self::assertSame(in_array($post, $sees, true) && in_array($author, $sees, true), resurrection_post_seen($number) !== null, "$reader, $author's reply to $post in $section");
                }
                // The page's newest, the newest first, each post with the oldest reply the reader sees and the count of them by the same rule.
                $with = static fn (array $shown): array => array_merge([], ...array_map(static fn (string $author): array => [$author, $author . '-' . $sees[0]], $shown));
                $newest = static fn (array $shown): array => $with(array_reverse($shown));
                $_GET = [];
                $page = self::talk($section);
                self::assertSame($newest($sees), self::named($page), "$reader in $section");
                self::assertSame(count($sees), substr_count($page, '>See All ' . count($sees) . ' Replies</a>'), "$reader in $section: how many replies");
                self::assertSame(count($sees), substr_count($page, "<span class='rz-sr'>Reply, </span><span>" . count($sees) . '</span>'), "$reader in $section: the bubbles' counts");
                // All of them under one post, in the order they were said.
                $_GET = ['replies' => (string)$posts[$sees[1]]];
                $whole = [];
                foreach (array_reverse($sees) as $author) array_push($whole, $author, ...array_map(static fn (string $other): string => "$author-$other", $author === $sees[1] ? $sees : [$sees[0]]));
                self::assertSame($whole, self::named(self::talk($section)), "$reader in $section, the replies to one");
                // The page after one that was scrolled from: what came after a line, and how many of them there are.
                foreach ([count($sees) => false, count($sees) - 1 => true] as $limit => $newer) {
                    $_GET = ['comscroll' => '0'];
                    $GLOBALS['session']['lastcom'] = 1;
                    $GLOBALS['session']['lastcommentid'] = $mark;
                    $page = self::talk($section, $limit);
                    self::assertSame($newest(array_slice($sees, 0, $limit)), self::named($page), "$reader in $section, $limit a page");
                    self::assertSame($newer, str_contains($page, 'comscroll=-1'), "$reader in $section: newer than $limit");
                }
                $_GET = [];
                // The chat feed's, for who is signed in and was shown the newest page.
                if ($id === 0) continue;
                self::talk($section);
                $answer = resurrection_commentary_feed('GET', ['section' => $section, 'after' => (string)$mark]);
                self::assertSame([200, $with($sees)], [$answer['status'], self::named(implode('', array_column($answer['body']['rows'], 'html')))], "the feed of $section for $reader");
                unset($_SESSION['commentary_feed_answered']);
                // How the posts a page shows are now, each with its replies, and which of them this reader doesn't see; another place's post is one of those.
                $elsewhere = self::line($other, '[elsewhere]', 0, 'grassyfield');
                $answer = resurrection_commentary_feed('GET', ['section' => $section, 'after' => (string)max($posts), 'posts' => implode(',', [...$posts, $elsewhere, 4294967000]), 'open' => (string)$posts[$sees[1]]])['body'];
                self::assertSame([], $answer['rows']);
                self::assertSame(array_map(static fn (string $author): int => $posts[$author], $sees), array_column($answer['posts'], 'id'), "$reader in $section");
                foreach ($answer['posts'] as $n => $standing) self::assertSame(array_map(static fn (string $author): string => $sees[$n] . '-' . $author, $n === 1 ? $sees : [$sees[0]]), self::named($standing['html']));
                self::assertSame([...array_values(array_diff_key($posts, array_flip($sees))), $elsewhere, 4294967000], $answer['gone'], "$reader in $section");
                unset($_SESSION['commentary_feed_answered']);
                db_query('DELETE FROM commentary WHERE commentid=?', true, [$elsewhere]);
            }
        }
        // The staff's list shows every line, the replies and what a block hides, as it did; a locked account's it never showed.
        self::signIn($me);
        $listed = array_column(resurrection_moderation_rows('superuser', 0)['rows'], 'comment');
        self::assertCount(25, $listed);
        self::assertNotSame([], preg_grep('/-/', $listed));
        self::assertSame([], preg_grep('/-locked\]/', $listed));
        $listed = array_column(array_merge(resurrection_moderation_rows('village', 0)['rows'], resurrection_moderation_rows('village', 1)['rows']), 'comment');
        self::assertContains('[mine-theirs]', $listed);
    }

    /** A line staff deleted hides its replies with it, and the replies come back with it, their likes and reports too. */
    public function testAReplyIsSeenOnlyWhileItsPostIsThere(): void
    {
        [$me, $author] = [$this->account('PostsMe'), $this->account('PostsAuthor')];
        $post = self::line($author, '[post]');
        $reply = self::line($me, '[reply]', $post);
        self::like($reply, $author);
        self::report($post, $me);
        self::signIn($me);
        self::assertSame('[reply]', resurrection_post_seen($reply)['comment'] ?? null);
        $hanging = [self::pairs('commentary_likes', 'commentid', 'acctid'), self::pairs('commentary_reports', 'commentid', 'reporter')];
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        self::assertSame('village', resurrection_archive_comment($author, $post, 'Because.')['section'] ?? null);
        $connection->commit();
        self::assertSame([null, null], [resurrection_post_seen($post), resurrection_post_seen($reply)]);
        self::assertSame([$reply], $this->lines(), 'the reply stays where it is');
        self::assertSame($hanging, [self::pairs('commentary_likes', 'commentid', 'acctid'), self::pairs('commentary_reports', 'commentid', 'reporter')]);
        // The record says why, and its open reports are closed with the staff member's number (maintenance task 99).
        $record = db_query('SELECT modid,commentid,author,byauthor,reason,banned FROM moderatedcomments WHERE modid>?', true, [$this->firstRecord])[0];
        self::assertSame([$post, $author, 0, 'Because.', 0], [(int)$record['commentid'], (int)$record['author'], (int)$record['byauthor'], $record['reason'], (int)$record['banned']]);
        self::assertSame((string)$author, (string)db_query('SELECT closed FROM commentary_reports WHERE commentid=?', true, [$post])[0]['closed']);
        self::assertSame(['back'], array_column($this->putBack([(int)$record['modid']]), 'result'));
        self::assertSame(['[post]', '[reply]'], [resurrection_post_seen($post)['comment'] ?? null, resurrection_post_seen($reply)['comment'] ?? null]);
        self::assertSame($hanging, [self::pairs('commentary_likes', 'commentid', 'acctid'), self::pairs('commentary_reports', 'commentid', 'reporter')]);
    }

    // The places.

    public function testThePublicPlacesAreTheGamesOwnTheBundledModulesWhileTheyAreOnAndWhatAModuleSaysIs(): void
    {
        self::signIn($this->account('PostsMe'));
        $places = static function (): array { $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = []; return resurrection_public_places(); };
        $own = ['village' => getsetting('villagename', LOCATION_FIELDS) . ' Square', 'inn' => getsetting('innname', LOCATION_INN), 'gardens' => 'Gardens', 'motd' => 'MotD', 'waiting' => 'Clan Hall Waiting Area',
            'at-forest' => 'The Forest', 'at-healer' => "Healer's Hut", 'at-bank' => 'Ye Olde Bank', 'at-weapons' => "MightyE's Weaponry", 'at-armor' => 'Pegasus Armor', 'at-stables' => "Merick's Stables", 'at-training' => "Bluspring's Warrior Training", 'at-mercenaries' => 'Mercenary Camp'];
        // As an install has it: the five with a talk, the eight without one since maintenance task 97, and the tavern's.
        self::assertSame([...array_keys($own), 'darkhorse'], array_keys($places()));
        self::cities(1);
        $all = $places();
        self::assertSame([], array_diff([...array_keys($own), 'darkhorse', ...self::VILLAGES], array_keys($all)));
        self::assertCount(18, $all);
        self::assertSame($own, array_slice($all, 0, 13, true));
        foreach ($all as $section => $name) self::assertDoesNotMatchRegularExpression('/`|<|\A\z/', $name, "$section, as plain text");
        self::assertStringStartsWith('City of ', $all['village-Elf']);
        // Each bundled module's only while it is on.
        foreach (array_combine(self::MODULES, ['darkhorse', ...self::VILLAGES]) as $module => $section) {
            db_query('UPDATE modules SET active=0 WHERE modulename=?', true, [$module]);
            self::assertSame(array_diff_key($all, [$section => '']), $places(), "$module is off");
            self::assertFalse(resurrection_public_place($section));
            db_query('UPDATE modules SET active=1 WHERE modulename=?', true, [$module]);
        }
        db_query('UPDATE modules SET active=0 WHERE modulename IN (?,?,?,?,?)', true, self::MODULES);
        self::assertSame($own, $places());
        // Another module's, through the hook: what it adds is there, as plain text. It opens none of the game's closed places, however it writes
        // their names, and takes none of the game's own away.
        $GLOBALS['rzplaces'] = static function (array $args): array {
            self::assertArrayHasKey('gardens', $args);
            unset($args['inn'], $args['at-bank']);
            $args['gardens'] = $args['at-forest'] = $args['AT-FOREST'] = 'Mine now';
            foreach (['superuser', 'shade', 'veterans', 'hunterlodge', 'clan-3', 'pet-7', '__feed__', 'Superuser', 'SHADE', 'Clan-3', 'PET-7', 'clan-3-board', 'clan-', 'not a place', 'way-too-long-for-a-section', ''] as $closed) $args[$closed] = 'Opened';
            return $args + ['quay' => '`4The `bQuay`b <i>`0', 'mill' => '`0', '42' => 'The Answer', 'odd' => ['x']];
        };
        $this->placesModule('publicplaces');
        self::assertSame($own + ['quay' => 'The Quay <i>', 'mill' => 'mill', 42 => 'The Answer'], $places());
        foreach (['quay' => true, 'mill' => true, '42' => true, 'Quay' => false, 'nowhere' => false, 'darkhorse' => false] + array_fill_keys([...self::CLOSED, 'Superuser', 'clan-3-board'], false) + array_fill_keys(array_keys($own), true) as $section => $public) {
            self::assertSame($public, resurrection_public_place((string)$section), (string)$section);
        }
        db_query("UPDATE modules SET active=0 WHERE modulename='rzplaces'");
        self::assertSame($own, $places());
        // Nor does the hook of Moderation's names take, name or get one of the eight, and Moderation has each (maintenance task 97).
        $eight = array_slice($own, 5, 8, true);
        $GLOBALS['rzplaces'] = static function (array $args): array {
            self::assertSame([], array_intersect_key($args, RESURRECTION_STANDING_PLACES), 'the hook gets what it got');
            return ['at-forest' => 'Mine now', 'at-nowhere' => 'x'] + $args;
        };
        db_query("UPDATE modules SET active=1 WHERE modulename='rzplaces'");
        db_query("UPDATE module_hooks SET location='moderate' WHERE modulename='rzplaces'");
        self::assertSame($own, $places());
        self::assertSame($eight, array_intersect_key(commentarylocs(), RESURRECTION_STANDING_PLACES));
        self::assertSame($eight, array_intersect_key(resurrection_comment_places(), RESURRECTION_STANDING_PLACES));
        self::assertSame([], array_diff(array_keys($eight), resurrection_kept_places()), 'what is said there stays');
    }

    /** The test's own module on a hook, which $GLOBALS['rzplaces'] answers; never shipped. */
    private function placesModule(string $hook): void
    {
        if (!function_exists('rzplaces_dohook')) eval('function rzplaces_dohook($hookname, $args) { return ($GLOBALS["rzplaces"])($args); }');
        db_query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,version,installdate,installedby,filemoddate,infokeys) VALUES ('rzplaces','Places','','Tests',1,'rzplaces.php','1.0',NOW(),'Tests',NOW(),'')");
        db_query("INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES ('rzplaces',?,'rzplaces_dohook','',50)", true, [$hook]);
        $GLOBALS['injected_modules'][0]['rzplaces'] = true;
        $GLOBALS['modulehook_queries'] = [];
    }

    // Who may act and who may speak.

    /** @return list<string> the sections of the fourteen places to talk and the four races' villages; Moderation's box speaks in all of them */
    private static function sections(): array { return ['village', 'inn', 'gardens', 'darkhorse', 'motd', 'waiting', ...self::CLOSED, ...self::VILLAGES]; }

    public function testWhoMayActAndWhoMaySpeakAtEachPlace(): void
    {
        self::cities(1);
        $me = $this->account('PostsMe', ['clanid' => 3, 'clanrank' => 10]);
        $may = static fn (string $section): array => [resurrection_may_act($section), resurrection_may_speak($section)];
        foreach (self::sections() as $section) {
            $public = !in_array($section, self::CLOSED, true);
            foreach ([10 => 'living', 0 => 'dead'] as $points => $life) {
                self::set($me, 'hitpoints', $points);
                // Nothing was shown to this session.
                self::signIn($me);
                self::assertSame([$public, $public && $points > 0], $may($section), "$section, the $life");
                // The talk alone, as where the box isn't there; then the box.
                resurrection_talk_grant('talk', $section);
                self::assertSame([true, $public && $points > 0], $may($section), "$section, the $life, with its talk");
                resurrection_talk_grant('box', $section);
                self::assertSame([true, true], $may($section), "$section, the $life, with its box");
                // And nowhere else.
                foreach (['clan-4', 'pet-6', 'nowhere'] as $elsewhere) self::assertSame([false, false], $may($elsewhere));
                // The clan, the rank, the flags or the life changed since the page.
                foreach (['clanid' => 4, 'clanrank' => 20, 'superuser' => SU_EDIT_PETITIONS, 'hitpoints' => $points > 0 ? 0 : 10] as $column => $value) {
                    $was = (int)db_query('SELECT ' . $column . ' FROM accounts WHERE acctid=?', true, [$me])[0][$column];
                    self::set($me, $column, $value);
                    self::signIn($me, true);
                    $living = $column === 'hitpoints' ? $value > 0 : $points > 0;
                    self::assertSame([$public, $public && $living], $may($section), "$section, the $life, with another $column");
                    self::set($me, $column, $was);
                    self::signIn($me, true);
                    self::assertSame([true, true], $may($section));
                }
                // How long it lasts: LOGINTIMEOUT seconds, and never from a time to come.
                $lasts = (int)getsetting('LOGINTIMEOUT', 900);
                foreach ([[$lasts - 5, true], [$lasts + 1, false], [-60, false]] as [$ago, $holds]) {
                    $_SESSION['commentary_talk'][$section] = $_SESSION['commentary_box'][$section] = time() - $ago;
                    self::assertSame([$public || $holds, ($public && $points > 0) || $holds], $may($section), "$section, the $life, $ago seconds later");
                }
            }
            // Nobody who isn't signed in.
            self::visitor();
            resurrection_talk_grant('box', $section);
            self::assertSame([], $_SESSION);
            self::assertSame([false, false], $may($section));
        }
    }

    /** The page itself gives the two: the talk with each page of it, the box where there is one, and Moderation's box for every place. */
    public function testThePagesRecordWhatTheyShow(): void
    {
        $me = $this->account('PostsMe');
        self::signIn($me);
        for ($n = 0; $n < 3; $n++) self::line(0, "/gameLine $n.", 0, 'hunterlodge');
        self::talk('hunterlodge');
        self::assertSame([true, true], [resurrection_may_act('hunterlodge'), resurrection_may_speak('hunterlodge')]);
        self::assertSame(['hunterlodge'], array_keys($_SESSION['commentary_feed']));
        // A list that stands on a page goes on for who died since, as it did; what is said there is no longer theirs to act on.
        self::set($me, 'hitpoints', 0);
        self::signIn($me, true);
        self::assertSame([true, false, false], [resurrection_talk_granted('feed', 'hunterlodge'), resurrection_may_act('hunterlodge'), resurrection_may_speak('hunterlodge')]);
        self::assertSame(200, resurrection_commentary_feed('GET', ['section' => 'hunterlodge', 'after' => '0'])['status']);
        self::set($me, 'hitpoints', 10);
        // An older page, which the chat feed has no grant for, shows the talk and the box too.
        self::signIn($me);
        $_GET = ['comscroll' => '1'];
        self::talk('hunterlodge', 1);
        self::assertSame([true, true, false], [resurrection_may_act('hunterlodge'), resurrection_may_speak('hunterlodge'), isset($_SESSION['commentary_feed'])]);
        $_GET = [];
        // A talk without its box, for whom a module mutes; until maintenance task 96 for who had no posts left in it that day too.
        self::signIn($me);
        self::line($me, 'Mine.', 0, 'hunterlodge');
        self::talk('hunterlodge', 2);
        self::assertSame([true, true], [resurrection_may_act('hunterlodge'), resurrection_may_speak('hunterlodge')]);
        $GLOBALS['rzplaces'] = static fn (array $args): array => ['mute' => true, 'mutemsg' => 'Hush.'] + $args;
        $this->placesModule('insertcomment');
        self::signIn($me);
        self::assertStringContainsString('Hush.', self::talk('hunterlodge', 2));
        self::assertSame([true, false], [resurrection_may_act('hunterlodge'), resurrection_may_speak('hunterlodge')]);
        db_query("DELETE FROM module_hooks WHERE modulename='rzplaces'");
        $GLOBALS['modulehook_queries'] = [];
        // A list with no box of its own (the message "X").
        self::signIn($me);
        viewcommentary('veterans', 'X', 10);
        self::assertSame([true, false], [resurrection_may_act('veterans'), resurrection_may_speak('veterans')]);
        // Moderation's box offers every place; it shows none of their talk.
        self::signIn($me);
        talkform('X', 'says');
        foreach (array_keys(commentarylocs()) as $section) self::assertTrue(resurrection_may_speak((string)$section), (string)$section);
        self::assertSame([false, false], [resurrection_may_act('shade'), isset($_SESSION['commentary_talk'])]);
        self::assertFalse(resurrection_may_speak('clan-3'));
    }

    // The actions.

    public function testAReplyToAPostTheySeeWhereTheyMaySpeak(): void
    {
        [$me, $author, $locked, $blocked, $blocks] = [$this->account('PostsMe'), $this->account('PostsAuthor'), $this->account('PostsLocked', ['locked' => 1]), $this->account('PostsBlocked'), $this->account('PostsBlocks')];
        self::blocks($me, $blocked);
        self::blocks($blocks, $me);
        $post = self::line($author, '[post]');
        $of = ['locked' => self::line($locked, 'x'), 'blocked' => self::line($blocked, 'x'), 'blocks' => self::line($blocks, 'x')];
        $closed = self::line($author, 'x', 0, 'clan-3');
        self::signIn($me);
        $done = resurrection_post_reply($post, '  A `4red`0 answer.  ');
        self::assertSame(['result' => 'replied', 'status' => 200, 'id' => $done['id']], $done);
        $row = db_query('SELECT section,author,comment,parent FROM commentary WHERE commentid=?', true, [$done['id']])[0];
        self::assertSame(['village', $me, 'A `4red`0 answer.', $post], [$row['section'], (int)$row['author'], $row['comment'], (int)$row['parent']]);
        // Twice is two replies, as two lines of talk from two boxes are two: the page's own one-use token is what stops a form sent again.
        self::assertSame('replied', resurrection_post_reply($post, 'A `4red`0 answer.')['result']);
        // The game's own line can be answered.
        self::assertSame('replied', resurrection_post_reply(self::line(0, '/gameA wind blows.'), 'Brr.')['result']);
        // One answer for what they don't see, whatever hides it.
        $gone = self::line($author, 'x');
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$gone]);
        foreach ($of + ['never there' => 4294967000, 'gone' => $gone, 'a place that wasn\'t shown' => $closed, 'number 0' => 0] as $why => $line) $this->refused(404, 'gone', static fn (): array => resurrection_post_reply((int)$line, 'Hello.'), (string)$why);
        $under = self::line($author, 'x', $of['locked']);
        $this->refused(404, 'gone', static fn (): array => resurrection_post_reply($under, 'Hello.'), 'a reply they don\'t see, before what it is');
        // To a reply, and of nothing.
        $this->refused(409, 'not-a-post', static fn (): array => resurrection_post_reply($done['id'], 'Hello.'));
        foreach (['', '  ', ':', '::', '/me', '`4', '`4 `0', '`n'] as $nothing) $this->refused(400, 'empty', static fn (): array => resurrection_post_reply($post, $nothing), $nothing);
        foreach (["a\nb", "a\x07", "a\xC3"] as $bad) $this->refused(400, 'unreadable', static fn (): array => resurrection_post_reply($post, $bad));
        // At a closed place where the talk was shown and the box wasn't, and then was.
        resurrection_talk_grant('talk', 'clan-3');
        $this->refused(409, 'place', static fn (): array => resurrection_post_reply($closed, 'Hello.'));
        resurrection_talk_grant('box', 'clan-3');
        self::assertSame('replied', resurrection_post_reply($closed, 'Hello.')['result']);
        // The clan left since, in another request: the account is read again, whatever this session still has.
        self::set($me, 'clanid', 9);
        $this->refused(404, 'gone', static fn (): array => resurrection_post_reply($closed, 'Hello.'));
        self::set($me, 'clanid', 0);
        // The dead see a public post and can't answer it.
        self::set($me, 'hitpoints', 0);
        $this->refused(409, 'place', static fn (): array => resurrection_post_reply($post, 'Hello.'));
        self::signIn($me);
        $this->refused(409, 'place', static fn (): array => resurrection_post_reply($post, 'Hello.'));
        self::assertSame('liked', resurrection_post_like($post, true)['result']);
        // But under the Message of the Day, whose box they were shown.
        $motd = self::line($author, 'x', 0, 'motd');
        $this->refused(409, 'place', static fn (): array => resurrection_post_reply($motd, 'Boo.'));
        resurrection_talk_grant('box', 'motd');
        self::assertSame('replied', resurrection_post_reply($motd, 'Boo.')['result']);
        self::visitor();
        $this->refused(403, 'signed-out', static fn (): array => resurrection_post_reply($post, 'Hello.'));
        // An account that is gone since.
        self::signIn($me);
        $GLOBALS['session']['user']['acctid'] = 4294967001;
        $this->refused(403, 'signed-out', static fn (): array => resurrection_post_reply($post, 'Hello.'));
    }

    /**
     * What a line of talk gets, a reply gets: the word filter, the colors, a module's hook, a long run broken, the cut; and the place's verb as the box
     * this session was shown there has it (maintenance task 96), or none where it was shown no box.
     */
    public function testAReplysTextGetsWhatALineOfTalkGets(): void
    {
        $me = $this->account('PostsMe');
        $post = self::line(0, '/gameHush.', 0, 'gardens');
        self::signIn($me);
        $this->game('soap', '1');
        $this->game('maxcolors', '4');
        $kept = static function (string $text) use ($post): string { return (string)db_query('SELECT comment FROM commentary WHERE commentid=?', true, [resurrection_post_reply($post, $text)['id']])[0]['comment']; };
        $said = static function (string $text, string $verb): string { injectcommentary('gardens', $verb, $text, 'gardens'); return (string)db_query('SELECT comment FROM commentary ORDER BY commentid DESC LIMIT 1')[0]['comment']; };
        foreach (['Good `2day`0.', '`1a`2b`3c`4d`5e', 'damn it', str_repeat('x', 46), str_repeat('龍', 46) . ' end', ':waves.', '/me waves.', str_repeat('word ', 60), "one`ntwo", 'a <b>tag</b> & "quotes"', '/game no game master'] as $text) {
            $plain = $said($text, 'says');
            self::assertSame($plain, $kept($text), $text);
            self::assertLessThanOrEqual(280, mb_strlen($plain));
        }
        // 280 letters of the words are kept, and the verb stands round them whole.
        foreach ([279 => 279, 280 => 280, 281 => 280, 400 => 280] as $typed => $stored) {
            $line = substr(str_repeat('word ', 80), 0, $typed - 1) . 'x';
            self::assertSame($stored, mb_strlen($said($line, 'says')));
            self::assertSame(':`3whispers, "`#' . mb_substr($line, 0, $stored) . '`3"', $said($line, 'whispers'));
        }
        self::assertSame(':`3whispers, "`#Hello.`3"', $said('Hello.', 'whispers'));
        self::assertSame('Hello.', $kept('Hello.'));
        $_SESSION['commentary_sections']['gardens'] = ['talkline' => 'whispers', 'schema' => 'gardens'];
        self::assertSame(':`3whispers, "`#Hello.`3"', $kept('Hello.'));
        foreach ([':waves.', '::bows.', '/me nods.'] as $emote) self::assertSame($emote, $kept($emote));
        self::assertSame(':`3whispers, "`#' . str_repeat('龍', 45) . ' ' . str_repeat('龍', 46) . '`3"', $kept(str_repeat('龍', 91)));
        unset($_SESSION['commentary_sections']);
        self::assertNotSame('damn it', $kept('damn it'));
        self::assertSame(str_repeat('x', 45) . ' x', $kept(str_repeat('x', 46)));
        // A game master's answer is their own too.
        self::set($me, 'superuser', SU_IS_GAMEMASTER);
        self::signIn($me);
        $done = resurrection_post_reply($post, '/gameThunder.');
        self::assertSame((string)$me, (string)db_query('SELECT author FROM commentary WHERE commentid=?', true, [$done['id']])[0]['author']);
        // The hook commentary has it as it has a line, and not before a refusal.
        $seen = [];
        $GLOBALS['rzplaces'] = static function (array $args) use (&$seen): array { $seen[] = $args; $args['commentline'] .= ' Hm.'; $args['commenttalk'] = 'mumbles'; return $args; };
        $this->placesModule('commentary');
        self::set($me, 'superuser', 0);
        self::signIn($me);
        self::assertSame('Well. Hm.', $kept('Well.'));
        self::assertSame(':`3mumbles, "`#Well. Hm.`3"', $said('Well.', 'says'));
        self::assertSame([['commentline' => 'Well.', 'commenttalk' => 'says'], ['commentline' => 'Well.', 'commenttalk' => 'says']], $seen);
        $this->refused(409, 'not-a-post', static fn (): array => resurrection_post_reply($done['id'], 'Well.'));
        self::assertCount(2, $seen);
    }

    public function testTheFiftiethReplyIsTheLastAndAModeratorsCountsToo(): void
    {
        [$me, $author] = [$this->account('PostsMe'), $this->account('PostsAuthor')];
        $post = self::line($author, '[post]', 0, 'village', 5000);
        for ($n = 0; $n < 49; $n++) self::line($author, "$n", $post, 'village', 5000);
        self::signIn($me);
        self::assertSame('replied', resurrection_post_reply($post, 'The fiftieth.')['result']);
        $this->refused(409, 'full', static fn (): array => resurrection_post_reply($post, 'One more.'));
        self::set($me, 'superuser', SU_EDIT_COMMENTS);
        self::signIn($me);
        $this->refused(409, 'full', static fn (): array => resurrection_post_reply($post, 'One more.'));
        self::assertSame('replied', resurrection_post_reply(self::line($author, 'Another.'), 'Here there is room.')['result']);
    }

    public function testRepliesAndLinesTakenDownCountInTheLimitOfWhichAModeratorIsFree(): void
    {
        $this->game('comment_post_limit', '3');
        $this->game('comment_post_window', '60');
        $me = $this->account('PostsMe');
        $post = self::line(0, '/gameHush.');
        self::signIn($me);
        $mine = self::line($me, 'Mine.', 0, 'village', 20);
        self::assertSame('replied', resurrection_post_reply($post, 'One.')['result']);
        self::assertSame(0, resurrection_comment_wait($me, 0));
        self::assertSame('replied', resurrection_post_reply($post, 'Two.')['result']);
        $limited = resurrection_post_reply($post, 'Three.');
        self::assertSame(['limited', 429], [$limited['result'], $limited['status']]);
        self::assertEqualsWithDelta(40, $limited['wait'], 5);
        // Taking a line down makes no room: its time is kept, and so are those of the player's own replies to it.
        self::assertSame('replied', resurrection_post_act($mine, static fn (array $line): array => ['result' => 'replied', 'id' => injectrawcomment('village', $me, 'To myself.', (int)$line['commentid'])])['result']);
        $wait = resurrection_comment_wait($me, 0);
        $times = db_query('SELECT author,postdate FROM commentary WHERE author=? AND (commentid=? OR parent=?) ORDER BY postdate', true, [$me, $mine, $mine]);
        self::assertSame(['result' => 'taken', 'status' => 200, 'what' => 'post'], resurrection_post_take_down($mine));
        self::assertSame($times, db_query('SELECT author,postdate FROM commentary_taken ORDER BY postdate'));
        self::assertCount(2, $times);
        self::assertEqualsWithDelta($wait, resurrection_comment_wait($me, 0), 5);
        self::assertSame('limited', resurrection_post_reply($post, 'Three.')['result']);
        // Another's line of talk isn't held by it, and a moderator never waits.
        self::assertSame(0, resurrection_comment_wait($this->account('PostsOther'), 0));
        self::set($me, 'superuser', SU_EDIT_COMMENTS);
        self::signIn($me);
        self::assertSame('replied', resurrection_post_reply($post, 'Three.')['result']);
    }

    public function testALikeIsOnceAndTakenBackOnce(): void
    {
        [$me, $author, $blocks] = [$this->account('PostsMe'), $this->account('PostsAuthor'), $this->account('PostsBlocks')];
        self::blocks($blocks, $me);
        $post = self::line($author, 'x');
        $reply = self::line($author, 'x', $post);
        $game = self::line(0, '/gamex');
        $hidden = self::line($blocks, 'x');
        $own = self::line($me, 'x');
        self::signIn($me);
        foreach ([$post, $reply, $game, $own] as $line) {
            self::assertSame(['result' => 'liked', 'status' => 200, 'already' => false], resurrection_post_like($line, true));
            self::assertSame(['result' => 'liked', 'status' => 200, 'already' => true], resurrection_post_like($line, true));
        }
        self::assertSame([[$post, $me], [$reply, $me], [$game, $me], [$own, $me]], self::pairs('commentary_likes', 'commentid', 'acctid'));
        self::assertSame(['result' => 'unliked', 'status' => 200, 'already' => false], resurrection_post_like($post, false));
        self::assertSame(['result' => 'unliked', 'status' => 200, 'already' => true], resurrection_post_like($post, false));
        self::assertSame([[$reply, $me], [$game, $me], [$own, $me]], self::pairs('commentary_likes', 'commentid', 'acctid'));
        foreach ([$hidden, 4294967000, self::line($author, 'x', 0, 'shade')] as $line) foreach ([true, false] as $like) $this->refused(404, 'gone', static fn (): array => resurrection_post_like($line, $like));
        // The dead like what is said in the open.
        self::set($me, 'hitpoints', 0);
        self::signIn($me);
        self::assertSame('liked', resurrection_post_like($post, true)['result']);
        self::visitor();
        $this->refused(403, 'signed-out', static fn (): array => resurrection_post_like($post, true));
    }

    public function testTakingDownAPostTakesItsRepliesTheirLikesAndReportsAndTheRecordKeepsWhatWasReported(): void
    {
        [$me, $other, $third] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsThird')];
        $post = self::line($me, '[post]');
        $replies = [self::line($other, '[reported]', $post), self::line($me, '[mine]', $post), self::line($third, '[closed]', $post)];
        $beside = self::line($other, '[beside]');
        $under = self::line($me, '[under]', $beside);
        foreach ([$post, ...$replies, $beside, $under] as $line) { self::like($line, $third); self::like($line, $me); }
        self::report($post, $other);
        self::report($post, $third);
        self::report($replies[0], $third);
        self::report($replies[2], $other, 1);
        self::report($beside, $third);
        self::signIn($me);
        // Somebody else's, seen or not.
        $this->refused(403, 'not-theirs', static fn (): array => resurrection_post_take_down($beside));
        $this->refused(403, 'not-theirs', static fn (): array => resurrection_post_take_down($replies[0]));
        $hidden = self::line($third, 'x');
        self::blocks($third, $me);
        $this->refused(404, 'gone', static fn (): array => resurrection_post_take_down($hidden));
        db_query('DELETE FROM account_blocks');
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$hidden]);
        self::assertSame(['result' => 'taken', 'status' => 200, 'what' => 'post'], resurrection_post_take_down($post));
        self::assertSame([$beside, $under], $this->lines());
        self::assertSame([[$beside, $me], [$beside, $third], [$under, $me], [$under, $third]], self::pairs('commentary_likes', 'commentid', 'acctid'));
        self::assertSame([[$beside, $third]], self::pairs('commentary_reports', 'commentid', 'reporter'));
        // The record: the two with an open report, by whom it was taken down, and never put back.
        $record = db_query('SELECT modid,commentid,author,byauthor,moderator,comment FROM moderatedcomments WHERE modid>? ORDER BY commentid', true, [$this->firstRecord]);
        self::assertSame([[$post, $me, 1, $me], [$replies[0], $other, 1, $me]], array_map(static fn (array $row): array => [(int)$row['commentid'], (int)$row['author'], (int)$row['byauthor'], (int)$row['moderator']], $record));
        $copy = CommentSnapshot::read($record[1]['comment']);
        self::assertSame([(string)$replies[0], 'village', (string)$other, '[reported]', (string)$post, 'Farmboy PostsOther'], array_map('strval', [$copy['commentid'], $copy['section'], $copy['author'], $copy['comment'], $copy['parent'], $copy['name']]));
        $done = $this->putBack(array_map('intval', array_column($record, 'modid')));
        self::assertSame(['down', 'down'], array_column($done, 'result'));
        self::assertSame("Nothing was put back. It was taken down by its author, so it can't be put back.", resurrection_moderation_returned($done[0]));
        // A reply alone, and again: it is gone.
        self::assertSame(['result' => 'taken', 'status' => 200, 'what' => 'reply'], resurrection_post_take_down($under));
        $this->refused(404, 'gone', static fn (): array => resurrection_post_take_down($under));
        self::assertSame([$beside], $this->lines());
        // Their own goes always (maintenance task 96; until then not at a place that wasn't shown, nor under a post they no longer saw): wherever it
        // was said, whoever blocked whom and whoever is locked, and when the post it answers was deleted by staff.
        $closed = self::line($me, 'x', 0, 'shade');
        self::assertSame('may', resurrection_post_takable($closed)['result']);
        self::assertSame('taken', resurrection_post_take_down($closed)['result']);
        $mine = [self::line($me, 'x', $beside), self::line($me, 'x', $beside), self::line($me, 'x', 4294967000)];
        self::blocks($other, $me);
        self::assertSame(['taken', 'reply'], array_slice(array_values(array_diff_key(resurrection_post_take_down($mine[0]), ['status' => 0])), 0, 2));
        self::set($other, 'locked', 1);
        self::assertSame('taken', resurrection_post_take_down($mine[1])['result']);
        self::assertSame('taken', resurrection_post_take_down($mine[2])['result']);
        // Another's they don't see stays as if it weren't there.
        $this->refused(404, 'gone', static fn (): array => resurrection_post_take_down($beside));
        $this->refused(404, 'gone', static fn (): array => resurrection_post_takable($beside));
    }

    /** Each action is one transaction (The Crier's Board's tests held it until maintenance task 101): where the last of it can't be written, nothing of it is there. */
    public function testAnActionThatFailsPartOfTheWayChangesNothing(): void
    {
        [$me, $other] = [$this->account('PostsMe'), $this->account('PostsOther')];
        $post = self::line($me, '[post]');
        $reply = self::line($other, '[reply]', $post);
        self::like($post, $other);
        foreach ([$post, $reply] as $line) self::report($line, $other);
        self::follows($me, $other);
        self::follows($other, $me);
        self::signIn($me);
        $was = $this->everything();
        foreach (['the record of a reported post that is taken down' => ['moderatedcomments', static fn (): array => resurrection_post_take_down($post)], 'the time of a line that is taken down' => ['commentary_taken', static fn (): array => resurrection_post_take_down($post)],
            'the follow a block takes away' => ['account_follows', static fn (): array => resurrection_block($other, true)]] as $what => [$table, $act]) {
            db_query('RENAME TABLE ' . $table . ' TO ' . $table . '_away');
            try {
                $act();
                self::fail("Nothing failed: $what.");
            } catch (\RuntimeException $error) {
                self::assertSame('Database operation failed.', $error->getMessage(), $what);
            } finally {
                db_query('RENAME TABLE ' . $table . '_away TO ' . $table);
            }
            self::assertSame($was, $this->everything(), $what);
        }
        // With everything in its place again each of them is done.
        self::assertSame(['taken', 'blocked'], [resurrection_post_take_down($post)['result'], resurrection_block($other, true)['result']]);
        self::assertSame([[], [[$other, $me]]], [$this->lines(), self::pairs('account_follows', 'follower', 'followed')]);
    }

    /** A line said twice in a row is said once: the place's posts are read for it, and a reply between the two is none (maintenance task 96). */
    public function testALineSaidTwiceInARowReadsThePostsAlone(): void
    {
        [$me, $other] = [$this->account('PostsMe'), $this->account('PostsOther')];
        self::signIn($me);
        $say = function (string $words): int { injectcommentary('village', 'says', $words, 'village'); return count($this->lines()); };
        self::assertSame(1, $say('Hello.'));
        self::assertSame(1, $say('Hello.'));
        $post = $this->lines()[0];
        self::line($other, 'Hello yourself.', $post);
        self::assertSame(2, $say('Hello.'), 'a reply after it is no line of the place\'s own');
        self::line($me, 'Hello.', $post);
        self::assertSame(4, $say('And you?'));
        self::line($other, 'Well.');
        self::assertSame(6, $say('And you?'), 'another\'s post is');
    }

    /** The talk that stays, and what daily maintenance takes of the rest (maintenance task 96). */
    public function testWhatIsSaidAtAPublicPlaceStaysAndAtAClosedOneGoesWithAge(): void
    {
        self::signIn($this->account('PostsMe'));
        $places = ['village', 'inn', 'gardens', 'motd', 'waiting', 'darkhorse', ...self::VILLAGES];
        $takes = function (): array {
            $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = [];
            [$where, $values] = resurrection_old_talk(date('Y-m-d H:i:s', time() - 180 * 86400));
            return array_column(db_query('SELECT DISTINCT section FROM commentary WHERE commentid>? AND ' . $where . ' ORDER BY section', true, [$this->firstLine, ...$values]), 'section');
        };
        foreach ([...$places, ...self::CLOSED, 'rzpub', 'grassyfield'] as $section) {
            self::line(0, '/gameOld.', 0, $section, 181 * 86400);
            self::line(0, '/gameYoung.', 0, $section, 179 * 86400);
        }
        $closed = [...self::CLOSED, 'grassyfield', 'rzpub'];
        sort($closed);
        // Multiple Cities on and off: its villages' talk, and the tavern's, stays either way.
        foreach ([1, 0] as $on) {
            self::cities($on);
            db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$on, 'darkhorse']);
            $found = $takes();
            sort($found);
            self::assertSame($closed, $found, $on ? 'on' : 'off');
        }
        // Another module's stays while it says that it is public.
        $GLOBALS['rzplaces'] = static fn (array $args): array => $args + ['rzpub' => 'The Cellar', 'shade' => 'Not theirs to open'];
        $this->placesModule('publicplaces');
        self::assertSame([false, true], [in_array('rzpub', $takes(), true), in_array('shade', $takes(), true)]);
    }

    /** What hangs on a page's posts is asked for in as many queries however many they are (maintenance task 96). */
    public function testThePagesQueriesDoNotGrowWithItsPosts(): void
    {
        [$me, $other] = [$this->account('PostsMe'), $this->account('PostsOther')];
        self::signIn($me);
        $asked = [];
        foreach ([2, 20] as $posts) {
            db_query('DELETE FROM commentary WHERE section=?', true, ['village']);
            for ($n = 0; $n < $posts; $n++) {
                $post = self::line($other, "[p$n]");
                for ($r = 0; $r < $n % 5; $r++) self::like(self::line($me, "[r$r]", $post), $other);
            }
            // Asked twice, so that what the first one alone asks (a setting, a hook) is out of it.
            self::talk('village');
            $was = (int)$GLOBALS['dbinfo']['queriesthishit'];
            self::talk('village');
            $asked[$posts] = (int)$GLOBALS['dbinfo']['queriesthishit'] - $was;
        }
        self::assertSame($asked[2], $asked[20]);
        self::assertLessThan(20, $asked[20]);
    }

    public function testAReportHasItsRefusalsAndHidesNothing(): void
    {
        [$me, $author] = [$this->account('PostsMe'), $this->account('PostsAuthor')];
        $post = self::line($author, '[post]');
        self::signIn($me);
        self::assertSame(['result' => 'reported', 'status' => 200], resurrection_post_report($post, '  ' . str_repeat('é', 100) . ' '));
        $row = db_query('SELECT commentid,reporter,reason,closed FROM commentary_reports')[0];
        self::assertSame([$post, $me, str_repeat('é', 100), 0], [(int)$row['commentid'], (int)$row['reporter'], $row['reason'], (int)$row['closed']]);
        self::assertNotNull(resurrection_post_seen($post), 'a report hides nothing');
        $this->refused(409, 'already', static fn (): array => resurrection_post_report($post, ''));
        db_query('UPDATE commentary_reports SET closed=1');
        $this->refused(409, 'already', static fn (): array => resurrection_post_report($post, ''), 'one the staff closed');
        $own = self::line($me, 'x', 0, 'inn');
        $this->refused(409, 'own', static fn (): array => resurrection_post_report($own, ''));
    }

    public function testAReportOfTheGamesLineOfNothingAndPastTheTwentieth(): void
    {
        [$me, $author, $locked] = [$this->account('PostsMe'), $this->account('PostsAuthor'), $this->account('PostsLocked', ['locked' => 1])];
        self::signIn($me);
        $game = self::line(0, '/gamex');
        $hidden = self::line($locked, 'x');
        $post = self::line($author, 'x');
        $reply = self::line($author, 'x', $post);
        $this->refused(409, 'game', static fn (): array => resurrection_post_report($game, ''));
        foreach ([$hidden, 4294967000] as $line) $this->refused(404, 'gone', static fn (): array => resurrection_post_report($line, ''));
        $this->refused(400, 'long', static fn (): array => resurrection_post_report($post, str_repeat('é', 101)));
        foreach (["a\nb", "\xff"] as $bad) $this->refused(400, 'unreadable', static fn (): array => resurrection_post_report($post, $bad));
        // Nineteen open and any number closed: one more, and no other until the staff close one.
        for ($n = 0; $n < 19; $n++) self::report(1000000 + $n, $me);
        for ($n = 0; $n < 30; $n++) self::report(2000000 + $n, $me, 1);
        self::assertSame('reported', resurrection_post_report($reply, '')['result']);
        $this->refused(409, 'full', static fn (): array => resurrection_post_report($post, ''));
        db_query('UPDATE commentary_reports SET closed=7 WHERE commentid=1000000');
        self::assertSame('reported', resurrection_post_report($post, 'Spam.')['result']);
        // The dead may, in the open.
        self::set($author, 'hitpoints', 0);
        self::signIn($author);
        self::assertSame('reported', resurrection_post_report(self::line($me, 'x'), '')['result']);
    }

    public function testFollowingIsOneWayAndFiveHundredAtMost(): void
    {
        [$me, $other, $locked, $blocked, $blocks] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsLocked', ['locked' => 1]), $this->account('PostsBlocked'), $this->account('PostsBlocks')];
        self::blocks($me, $blocked);
        self::blocks($blocks, $me);
        self::line($blocks, 'x');
        self::signIn($me);
        self::assertSame(['result' => 'followed', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => false], resurrection_follow($other, true));
        self::assertSame(['result' => 'followed', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => true], resurrection_follow($other, true));
        self::assertSame([[$me, $other]], self::pairs('account_follows', 'follower', 'followed'));
        self::assertSame([['following' => 1, 'followers' => 0], ['following' => 0, 'followers' => 1]], [resurrection_follow_counts($me), resurrection_follow_counts($other)]);
        $this->refused(409, 'self', static fn (): array => resurrection_follow($me, true));
        foreach (['the game' => 0, 'nobody' => 4294967000, 'locked' => $locked, 'blocked' => $blocked] as $why => $id) $this->refused(404, 'gone', static fn (): array => resurrection_follow($id, true), (string)$why);
        // One who blocks them is followed as anybody is: the button is on that player's page, and another answer would tell (maintenance task 98; 'gone' until then).
        self::assertSame(['result' => 'followed', 'status' => 200, 'name' => 'Farmboy PostsBlocks', 'already' => false], resurrection_follow($blocks, true));
        self::assertSame([[$me, $other], [$me, $blocks]], self::pairs('account_follows', 'follower', 'followed'));
        self::assertSame([2, 1, 0], [resurrection_follow_counts($me)['following'], resurrection_follow_counts($blocks)['followers'], count(resurrection_posts_read('c.author=?', [$blocks]))]);
        // To stop is answered alike, whoever it is: a lock and a block look the same.
        foreach ([$locked, $blocked, $blocks] as $id) self::assertSame(['result', 'status', 'name'], array_keys(resurrection_follow($id, false)));
        $this->refused(404, 'gone', static fn (): array => resurrection_follow(4294967000, false));
        // Every one held counts, the locked too; the two numbers a page shows leave them out.
        for ($n = 0; $n < 498; $n++) self::follows($me, 1000000 + $n);
        self::follows($me, $locked);
        $this->refused(409, 'full', fn (): array => resurrection_follow($this->account('PostsNew'), true));
        self::assertSame(['result' => 'unfollowed', 'status' => 200, 'name' => 'Farmboy PostsLocked'], resurrection_follow($locked, false));
        $new = end($this->made);
        self::assertSame('followed', resurrection_follow($new, true)['result']);
        $this->refused(409, 'full', fn (): array => resurrection_follow($this->account('PostsNewer'), true));
        self::assertTrue(resurrection_follow($other, true)['already'], 'one they follow is no new one');
        self::assertSame(2, resurrection_follow_counts($me)['following']);
        self::visitor();
        $this->refused(403, 'signed-out', static fn (): array => resurrection_follow($other, true));
    }

    /** A block takes the blocker's own follow away; the other's stays and shows nothing (maintenance task 99; both went until then). */
    public function testABlockTakesTheBlockersOwnFollowAndTellsNobody(): void
    {
        [$me, $other, $locked] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsLocked', ['locked' => 1])];
        self::follows($me, $other);
        self::follows($other, $me);
        self::follows($other, $locked);
        $post = self::line($other, 'x');
        $mine = self::line($me, 'x');
        self::signIn($me);
        $logs = array_slice($this->everything(), -3);
        self::assertSame(['result' => 'blocked', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => false], resurrection_block($other, true));
        self::assertSame(['result' => 'blocked', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => true], resurrection_block($other, true));
        self::assertSame([[$me, $other]], self::pairs('account_blocks', 'blocker', 'blocked'));
        self::assertSame([[$other, $me], [$other, $locked]], self::pairs('account_follows', 'follower', 'followed'));
        self::assertNull(resurrection_post_seen($post));
        // What I said is gone for the other, as if I were locked; to follow me and to stop are answered as with anybody, so that neither tells (to follow was refused as with the
        // locked until maintenance task 98, when the button came to a player's page).
        self::signIn($other);
        self::assertNull(resurrection_post_seen($mine));
        // Their follow of me stands, so that the button on my page, their list and my two numbers are what they were.
        self::assertSame([true, ['following' => 0, 'followers' => 1]], [resurrection_follows($me), resurrection_follow_counts($me)]);
        self::assertSame(['result' => 'followed', 'status' => 200, 'name' => 'Farmboy PostsMe', 'already' => true], resurrection_follow($me, true));
        self::assertNull(resurrection_post_seen($mine));
        $this->refused(404, 'gone', static fn (): array => resurrection_follow($locked, true));
        self::assertSame(array_diff_key(resurrection_follow($locked, false), ['name' => '']), array_diff_key(resurrection_follow($me, false), ['name' => '']));
        // Their own block of me is their own, and stays when mine goes.
        self::assertSame(['result' => 'blocked', 'already' => false], array_diff_key(resurrection_block($me, true), ['status' => 0, 'name' => '']));
        self::signIn($me);
        self::assertSame(['result' => 'unblocked', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => false], resurrection_block($other, false));
        self::assertSame(['result' => 'unblocked', 'status' => 200, 'name' => 'Farmboy PostsOther', 'already' => true], resurrection_block($other, false));
        self::assertNull(resurrection_post_seen($post));
        self::assertSame([[$other, $me]], self::pairs('account_blocks', 'blocker', 'blocked'));
        self::assertSame($logs, array_slice($this->everything(), -3), 'no log and no letter');
        $this->refused(409, 'self', static fn (): array => resurrection_block($me, true));
        foreach ([0, 4294967000, $locked] as $id) $this->refused(404, 'gone', static fn (): array => resurrection_block($id, true));
        for ($n = 0; $n < 499; $n++) self::blocks($me, 1000000 + $n);
        self::assertSame('blocked', resurrection_block($other, true)['result']);
        $this->refused(409, 'full', fn (): array => resurrection_block($this->account('PostsNew'), true));
        self::assertSame('unblocked', resurrection_block($other, false)['result']);
        self::assertSame('blocked', resurrection_block(end($this->made), true)['result']);
    }

    /** No function here takes a player to ask about but the one that gives the two numbers, and no answer names another's follow, block or report. */
    public function testWhomAPlayerFollowsBlocksOrReportedIsTheirsAlone(): void
    {
        [$me, $other, $third] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsThird')];
        $post = self::line($third, 'x');
        $mine = self::line($third, 'x', 0, 'inn');
        self::signIn($me);
        $answers = static fn (): array => [resurrection_post_like($post, true), resurrection_post_like($post, false), resurrection_post_report($post, ''), resurrection_follow($third, true), resurrection_follow($third, false),
            resurrection_block($third, true), resurrection_block($third, false), resurrection_follow($other, true), resurrection_follow($other, false), resurrection_follow_counts($me), resurrection_post_seen($mine) !== null];
        $without = $answers();
        foreach (self::TABLES as $table) db_query('DELETE FROM ' . $table);
        self::follows($other, $third);
        self::blocks($other, $third);
        self::report($post, $other);
        self::report($mine, $other);
        self::assertSame($without, $answers(), 'what another follows, blocks and reported changes no answer');
        $takes = [];
        foreach (get_defined_functions()['user'] as $function) {
            $about = new \ReflectionFunction($function);
            if ($about->getFileName() !== (string)realpath('lib/posts.php')) continue;
            $code = implode('', array_slice((array)file($about->getFileName()), $about->getStartLine() - 1, $about->getEndLine() - $about->getStartLine() + 1));
            if (!preg_match("/db_prefix\\('(?:account_follows|account_blocks|commentary_reports|account_page_reports)'\\)/", $code)) continue;
            $takes[$about->getName()] = array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $about->getParameters());
        }
        ksort($takes);
        self::assertSame(['resurrection_block' => ['id', 'block'], 'resurrection_blocks' => ['id'], 'resurrection_follow' => ['id', 'follow'], 'resurrection_follow_counts' => ['acctid'], 'resurrection_follows' => ['id'],
            'resurrection_page_report' => ['id', 'reason'], 'resurrection_page_unreportable' => ['id', 'uid'], 'resurrection_post_report' => ['id', 'reason'], 'resurrection_post_take_down' => ['id'], 'resurrection_post_unreportable' => ['line', 'uid'],
            'resurrection_posts_of_deleted' => ['acctid'], 'resurrection_posts_remove' => ['ids'], 'resurrection_posts_shown' => [], 'resurrection_replies_new' => []], $takes);
    }

    // Two sessions at once.

    /**
     * Runs each call in a process of its own, signed in as its player, while this connection holds the lock that all of them need, until they
     * all wait for it.
     *
     * @param list<array{0: int, 1: string}> $calls the player and the call
     * @return list<array<string, mixed>> their answers
     */
    private function atOnce(string $held, array $calls): array
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        $running = [];
        $connection->beginTransaction();
        try {
            db_query($held . ' FOR UPDATE');
            foreach ($calls as [$player, $call]) {
                $code = 'define("RESURRECTION_ENTRY", true); require "src/autoload.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "modules", "output", "sanitize", "translator", "holiday_texts", "datetime", "http", "censor", "commentary", "posts"] as $l) require_once "lib/$l.php"; ob_end_clean();'
                    . ' $DB_PREFIX = ""; $DB_USEDATACACHE = 0; $DB_DATACACHEPATH = ""; $settings = null; $modulehook_queries = $module_settings = $module_prefs = $blocked_modules = $unblocked_modules = $translation_namespace_stack = $translation_table = $translatorbuttons = $seentlbuttons = []; $injected_modules = [[], []]; $block_all_modules = false; $output = $translation_namespace = ""; $REQUEST_URI = $_SERVER["REQUEST_URI"] = "/village.php"; $SCRIPT_NAME = $_SERVER["SCRIPT_NAME"] = "village.php"; define("LANGUAGE", "en");'
                    . ' db_connect(getenv("RESURRECTION_TEST_DB_HOST"), getenv("RESURRECTION_TEST_DB_USER"), getenv("RESURRECTION_TEST_DB_PASSWORD")) && db_select_db("resurrection_test") or exit(2);'
                    . ' $user = db_query("SELECT * FROM accounts WHERE acctid=' . $player . '")[0]; $user["alive"] = true; $user["prefs"] = []; $session = ["loggedin" => true, "user" => $user]; $_SESSION = []; echo json_encode(' . $call . ');';
                $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
                self::assertIsResource($process);
                $running[] = [$process, $pipes];
            }
            for ($tries = 0; $tries < 300; $tries++) {
                $waiting = (int)db_query("SELECT COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND COMMAND<>'Sleep' AND INFO LIKE '%FOR UPDATE%'")[0]['n'];
                if ($waiting === count($calls)) break;
                usleep(50_000);
            }
            self::assertSame(count($calls), $waiting, 'all of them wait for the lock');
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) $connection->rollBack();
            $answers = [];
            foreach ($running as [$process, $pipes]) {
                $answers[] = [(string)stream_get_contents($pipes[1]), (string)stream_get_contents($pipes[2])];
                proc_close($process);
            }
        }
        return array_map(static function (array $answer): array {
            self::assertSame('', $answer[1], $answer[0]);
            return json_decode($answer[0], true, 512, JSON_THROW_ON_ERROR);
        }, $answers);
    }

    public function testTwoSessionsAtOnceNeverPassAnEdge(): void
    {
        [$me, $other, $author] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsAuthor')];
        $kinds = static function (array $answers): array { $kinds = array_column($answers, 'result'); sort($kinds); return $kinds; };
        // The fiftieth reply, of two players.
        $post = self::line($author, '[post]', 0, 'village', 5000);
        for ($n = 0; $n < 49; $n++) self::line($author, "$n", $post, 'village', 5000);
        self::assertSame(['full', 'replied'], $kinds($this->atOnce("SELECT commentid FROM commentary WHERE commentid=$post", [[$me, "resurrection_post_reply($post, 'Mine.')"], [$other, "resurrection_post_reply($post, 'Mine.')"]])));
        self::assertSame('50', (string)db_query('SELECT COUNT(*) AS n FROM commentary WHERE parent=?', true, [$post])[0]['n']);
        // The five hundredth follow and block, the twentieth report and the last line of the limit, of one player in two sessions.
        $lock = "SELECT acctid FROM accounts WHERE acctid=$me";
        for ($n = 0; $n < 499; $n++) self::follows($me, 1000000 + $n);
        self::assertSame(['followed', 'full'], $kinds($this->atOnce($lock, [[$me, "resurrection_follow($other, true)"], [$me, "resurrection_follow($author, true)"]])));
        self::assertCount(500, self::pairs('account_follows', 'follower', 'followed'));
        for ($n = 0; $n < 499; $n++) self::blocks($me, 1000000 + $n);
        $more = [$this->account('PostsFourth'), $this->account('PostsFifth')];
        self::assertSame(['blocked', 'full'], $kinds($this->atOnce($lock, [[$me, "resurrection_block($more[0], true)"], [$me, "resurrection_block($more[1], true)"]])));
        $lines = [self::line($author, 'x'), self::line($author, 'x')];
        for ($n = 0; $n < 19; $n++) self::report(1000000 + $n, $me);
        self::assertSame(['full', 'reported'], $kinds($this->atOnce($lock, [[$me, "resurrection_post_report($lines[0], '')"], [$me, "resurrection_post_report($lines[1], '')"]])));
        self::assertCount(20, self::pairs('commentary_reports', 'commentid', 'reporter'));
        $this->game('comment_post_limit', '1');
        $talker = $this->account('PostsTalker');
        self::assertSame(['limited', 'replied'], $kinds($this->atOnce("SELECT acctid FROM accounts WHERE acctid=$talker", [[$talker, "resurrection_post_reply($lines[0], 'x')"], [$talker, "resurrection_post_reply($lines[1], 'x')"]])));
        // One like, asked for twice at once.
        $liked = $this->atOnce($lock, [[$me, "resurrection_post_like($lines[0], true)"], [$me, "resurrection_post_like($lines[0], true)"]]);
        self::assertSame([['liked', 'liked'], 1], [$kinds($liked), count(array_filter(array_column($liked, 'already')))]);
        // An answer while its post is taken down: it goes with it, or finds it gone.
        $post = self::line($author, '[post]');
        $this->game('comment_post_limit', '100');
        $done = $kinds($this->atOnce("SELECT commentid FROM commentary WHERE commentid=$post", [[$other, "resurrection_post_reply($post, 'Mine.')"], [$author, "resurrection_post_take_down($post)"]]));
        self::assertContains($done, [['gone', 'taken'], ['replied', 'taken']]);
        self::assertSame([], db_query('SELECT commentid FROM commentary WHERE commentid=? OR parent=?', true, [$post, $post]));
    }

    // What goes with what.

    /**
     * "Put It Back", one after the other, as the staff member who reads the record.
     *
     * @param list<int> $records
     * @return list<array<string, mixed>>
     */
    private function putBack(array $records): array
    {
        $actor = ['loggedin' => true, 'user' => ['acctid' => 1, 'superuser' => SU_AUDIT_MODERATION]];
        $state = [];
        $token = Csrf::token($state);
        return array_map(static fn (int $record): array => resurrection_restore_comment_said($actor, $state, 'POST', $record, $token), $records);
    }

    /** @param array<string, mixed> $line */
    private function kept(array $line, int $byauthor = 0, bool $numbered = true): int
    {
        $line += ['commentid' => 1, 'section' => 'village', 'author' => 1, 'comment' => 'x', 'postdate' => '2026-12-01 10:00:00', 'name' => 'x', 'login' => 'x', 'clanrank' => 0, 'clanshort' => null];
        db_query('INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author,byauthor) VALUES (1,NOW(),?,?,?,?)', true, [CommentSnapshot::encode($line), $numbered ? $line['commentid'] : 0, $numbered ? $line['author'] : 0, $byauthor]);
        return (int)db_insert_id();
    }

    public function testWhatPutBackRefusesAndWhatItSays(): void
    {
        $base = $this->firstLine + 1000;
        $there = self::line(0, '/gameStill here.');
        // A copy from before, without a parent and its numbers; a reply to a post that is there; one whose post is in the record; and the post itself.
        $old = $this->kept(['commentid' => $base, 'comment' => str_repeat('龍', 400)], 0, false);
        $post = $this->kept(['commentid' => $base + 1, 'parent' => '0']);
        $replies = [$this->kept(['commentid' => $base + 2, 'parent' => (string)$there]), $this->kept(['commentid' => $base + 3, 'parent' => $base + 1])];
        self::assertSame([['back', false], ['back', false], ['back', true]], array_map(static fn (array $one): array => [$one['result'], $one['waits'] ?? null], $this->putBack([$old, ...$replies])), 'the reply waits for its post');
        self::assertNull($this->seen($base + 3));
        self::assertSame(['back'], array_column($this->putBack([$post]), 'result'));
        self::assertSame([$there, $base, $base + 1, $base + 2, $base + 3], $this->lines());
        self::assertSame([0, 0, $there, $base + 1], array_map('intval', array_column(db_query('SELECT parent FROM commentary WHERE commentid>=? ORDER BY commentid', true, [$base]), 'parent')));
        self::assertSame(str_repeat('龍', 400), db_query('SELECT comment FROM commentary WHERE commentid=?', true, [$base])[0]['comment']);
        self::assertNotNull($this->seen($base + 3));
        // A post that is gone, and one whose author took it down, whose copy can't come back either.
        $orphan = $this->kept(['commentid' => $base + 10, 'parent' => $base + 9]);
        $down = $this->kept(['commentid' => $base + 11, 'parent' => 0], 1);
        $under = $this->kept(['commentid' => $base + 12, 'parent' => $base + 11]);
        // One that can't be read, one whose number another line has, and one that isn't there any more (maintenance task 99: each has a button of its own).
        db_query("INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author) VALUES (1,NOW(),'x',?,1)", true, [$base + 20]);
        $broken = (int)db_insert_id();
        $taken = $this->kept(['commentid' => $base, 'parent' => 0]);
        foreach ([[$orphan, "It is a reply to a post that's gone, so it can't be put back."], [$under, "It is a reply to a post that's gone, so it can't be put back."], [$down, "It was taken down by its author, so it can't be put back."],
                     [$broken, "It can't be read, so it can't be put back."], [$taken, "It can't be put back: another line has its number now."], [$old, "It isn't in the record any more."]] as [$record, $says]) {
            $was = $this->everything();
            self::assertSame('Nothing was put back. ' . $says, resurrection_moderation_returned($this->putBack([$record])[0]));
            self::assertSame($was, $this->everything());
        }
    }

    private function seen(int $line): ?array { self::visitor(); return resurrection_post_seen($line); }

    /** A reply as the game stores one: it says whose words it answers (maintenance task 97). */
    private static function replies(int $author, int $post): int
    {
        $line = self::line($author, 'x', $post, (string)db_query('SELECT section FROM commentary WHERE commentid=?', true, [$post])[0]['section']);
        db_query('UPDATE commentary SET answered=? WHERE commentid=?', true, [resurrection_comment_answered($post), $line]);
        return $line;
    }

    public function testTheNumberOfNewRepliesIsWhatThePlayerMaySeeAndHasNotSeen(): void
    {
        // Maintenance task 97: the number on the feed's button. By somebody else, by the one rule, to a post of theirs, at a public place, later than the last they saw.
        [$me, $other, $blocked, $blocks, $locked] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsBlocked'), $this->account('PostsBlocks'), $this->account('PostsLocked', ['locked' => 1])];
        self::blocks($me, $blocked);
        self::blocks($blocks, $me);
        $post = self::line($me, 'x');
        $closed = [self::line($me, 'x', 0, 'shade'), self::line($me, 'x', 0, 'clan-3'), self::line($me, 'x', 0, 'rz-nowhere')];
        $theirs = self::line($other, 'x');
        self::signIn($me);
        self::assertSame([0, 0], [resurrection_replies_new(), resurrection_replies_seen()]);
        self::replies($me, $post);
        foreach ([$blocked, $blocks, $locked] as $who) self::replies($who, $post);
        foreach ($closed as $line) self::replies($other, $line);
        self::replies($me, $theirs);
        self::replies($other, $theirs);
        self::assertSame(0, resurrection_replies_new());
        $first = self::replies($other, $post);
        $second = self::replies($other, self::line($me, 'x', 0, 'at-forest'));
        self::assertSame(2, resurrection_replies_new());
        // The rule shows what an account that is gone said, and so it counts.
        $gone = self::replies(4294967000, $post);
        self::assertSame(3, resurrection_replies_new());
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$gone]);
        // For whom it is not, it isn't there: another player, and a visitor, who can't mark anything as read either.
        self::signIn($blocked);
        self::assertSame(0, resurrection_replies_new());
        self::visitor();
        resurrection_replies_read($second);
        self::assertSame([0, 0, []], [resurrection_replies_new(), resurrection_replies_seen(), db_query('SELECT * FROM account_feed')]);
        // Read up to one of them, and never back.
        self::signIn($me);
        resurrection_replies_read($first);
        self::assertSame([1, $first], [resurrection_replies_new(), resurrection_replies_seen()]);
        resurrection_replies_read($second);
        resurrection_replies_read($first);
        resurrection_replies_read(0);
        self::assertSame([0, $second], [resurrection_replies_new(), resurrection_replies_seen()]);
        self::assertSame([[$me, $second]], self::pairs('account_feed', 'acctid', 'repliesseen'));
        // What is taken down, or whose author is blocked, counts no more.
        $third = self::replies($other, $post);
        self::assertSame(1, resurrection_replies_new());
        self::blocks($me, $other);
        self::assertSame(0, resurrection_replies_new());
        db_query('DELETE FROM account_blocks WHERE blocker=? AND blocked=?', true, [$me, $other]);
        self::assertSame(1, resurrection_replies_new());
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$third]);
        self::assertSame(0, resurrection_replies_new());
    }

    public function testTheNumberIsKeptAndCountedAgainWhenSomethingChanged(): void
    {
        [$me, $other] = [$this->account('PostsMe'), $this->account('PostsOther')];
        $post = self::line($me, 'x');
        self::signIn($me);
        self::assertSame(0, resurrection_replies_new());
        self::assertArrayNotHasKey('replies_new', $_SESSION, 'nothing is kept of none');
        $last = self::replies($other, $post);
        self::replies($other, $post);
        self::assertSame(2, resurrection_replies_new());
        self::assertSame(2, $_SESSION['replies_new']['new']);
        // An account locked since is seen within a minute; a reply more, one less, one read or a block at once.
        self::set($other, 'locked', 1);
        self::assertSame(2, resurrection_replies_new());
        $_SESSION['replies_new']['at'] -= 60;
        self::assertSame(0, resurrection_replies_new());
        self::set($other, 'locked', 0);
        $more = self::replies($other, $post);
        self::assertSame(3, resurrection_replies_new());
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$last]);
        self::assertSame(2, resurrection_replies_new());
        self::blocks($other, $me);
        self::assertSame(0, resurrection_replies_new());
        db_query('DELETE FROM account_blocks');
        self::assertSame(2, resurrection_replies_new());
        // Another account in the same session has its own.
        self::signIn($other, true);
        self::assertSame(0, resurrection_replies_new());
        self::signIn($me, true);
        resurrection_replies_read($more);
        self::assertSame(0, resurrection_replies_new());
    }

    /**
     * Maintenance task 98: a player pins one post of their own, said in the open, and another takes its place; a reply, a post of a closed place, somebody else's and one that is hidden are
     * refused. What goes is pinned no more, by its author's hand, staff's or a deletion of the post above it, and what staff put back stays unpinned.
     */
    public function testThePinIsOneOfOnesOwnSaidInTheOpenAndGoesWithIt(): void
    {
        [$me, $other] = [$this->account('PostsMe'), $this->account('PostsOther')];
        $pin = static fn (): array => self::pairs('account_pages', 'acctid', 'pinned');
        [$first, $second] = [self::line($me, 'x'), self::line($me, 'x', 0, 'at-forest')];
        $theirs = self::line($other, 'x');
        self::signIn($me);
        foreach ([[$first, true, 'pinned', false, $first], [$first, true, 'pinned', true, $first], [$second, true, 'pinned', false, $second], [$first, false, 'unpinned', true, $second], [$second, false, 'unpinned', false, 0], [$second, false, 'unpinned', true, 0]] as [$post, $on, $result, $already, $now]) {
            self::assertSame(['result' => $result, 'status' => 200, 'already' => $already], resurrection_post_pin($post, $on));
            self::assertSame([[$me, $now]], $pin());
        }
        $reply = self::line($me, 'x', $theirs);
        $this->refused(403, 'not-theirs', static fn (): array => resurrection_post_pin($theirs, true));
        $this->refused(409, 'not-a-post', static fn (): array => resurrection_post_pin($reply, true));
        $this->refused(404, 'gone', static fn (): array => resurrection_post_pin(4294967000, true));
        foreach (self::CLOSED as $section) {
            // A place where the player may not act has nothing to pin, and where they may it is no post of their page.
            $answer = resurrection_post_pin(self::line($me, 'x', 0, $section), true);
            self::assertContains([$answer['result'], $answer['status']], [['place', 409], ['gone', 404], ['not-here', 403]], $section);
        }
        self::assertSame([[$me, 0]], $pin());
        // Taken down by its author.
        resurrection_post_pin($first, true);
        self::assertSame('taken', resurrection_post_take_down($first)['result']);
        self::assertSame([[$me, 0]], $pin());
        // By staff; and put back it is a post like any other. Another's pin to the same number, which only a hand in the database makes, is no business of theirs.
        resurrection_post_pin($second, true);
        $keeper = $this->account('PostsKeeper', ['superuser' => SU_EDIT_COMMENTS]);
        db_query('INSERT INTO account_pages (acctid,pinned) VALUES (?,?)', true, [$other, $theirs]);
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        resurrection_posts_remove([$second]);
        $connection->rollBack();
        self::assertSame([[$me, $second], [$other, $theirs]], $pin(), 'a deletion undone leaves the pin');
        self::signIn($keeper);
        $connection->beginTransaction();
        resurrection_posts_remove([$second]);
        $connection->commit();
        self::assertSame([[$me, 0], [$other, $theirs]], $pin());
    }

    /**
     * Maintenance task 98: a player's page is reported with a reason or none, once until staff closed it, and with the reports of posts it counts against the twenty.
     */
    public function testAPageIsReportedOnceUntilStaffCloseIt(): void
    {
        [$me, $other, $locked] = [$this->account('PostsMe'), $this->account('PostsOther'), $this->account('PostsLocked', ['locked' => 1])];
        self::signIn($me);
        self::assertSame(['result' => 'may', 'status' => 200], resurrection_page_reportable($other));
        self::assertSame(['result' => 'reported', 'status' => 200], resurrection_page_report($other, '  ' . str_repeat('é', 100) . ' '));
        self::assertSame([[$other, $me, str_repeat('é', 100), 0]], array_map(static fn (array $row): array => [(int)$row['acctid'], (int)$row['reporter'], $row['reason'], (int)$row['closed']], db_query('SELECT * FROM account_page_reports')));
        foreach ([static fn (): array => resurrection_page_report($other, ''), static fn (): array => resurrection_page_reportable($other)] as $ask) $this->refused(409, 'already', $ask);
        // The report has the page as it stood, for the staff (maintenance task 99): a part with nothing in it, and one staff stopped, as none.
        self::assertSame('{"motto":"","words":"","links":[]}', db_query('SELECT `was` FROM account_page_reports')[0]['was']);
        db_query('UPDATE account_page_reports SET closed=5');
        db_query("INSERT INTO account_pages (acctid,motto,mottoblocked,link2,link4) VALUES (?,'`iBlocked for inappropriate usage`i',1,'https://two.example/é','https://four.example')", true, [$other]);
        db_query("UPDATE accounts SET bio='`^Hail`0 \"you\" \u{1F409}',biotime=NOW() WHERE acctid=?", true, [$other]);
        self::assertSame('reported', resurrection_page_report($other, '')['result'], 'a page changes: closed, it can be reported again');
        self::assertSame(['motto' => '', 'words' => "`^Hail`0 \"you\" \u{1F409}", 'links' => ['https://two.example/é', 'https://four.example']], json_decode((string)db_query('SELECT `was` FROM account_page_reports WHERE closed=0')[0]['was'], true));
        $this->refused(409, 'self', static fn (): array => resurrection_page_report($me, ''));
        $this->refused(404, 'gone', static fn (): array => resurrection_page_report(4294967000, ''));
        $this->refused(400, 'long', static fn (): array => resurrection_page_report($locked, str_repeat('é', 101)));
        foreach (["a\nb", "\xff"] as $bad) $this->refused(400, 'unreadable', static fn (): array => resurrection_page_report($locked, $bad));
        // A block either way and a lock change nothing of it.
        self::blocks($locked, $me);
        self::assertSame('reported', resurrection_page_report($locked, '')['result']);
        // Twenty open ones, of posts and of pages together, and no other until one is closed.
        for ($n = 0; $n < 18; $n++) self::report(1000000 + $n, $me);
        $third = $this->account('PostsThird');
        $this->refused(409, 'full', static fn (): array => resurrection_page_report($third, ''));
        $post = self::line($third, 'x');
        $this->refused(409, 'full', static fn (): array => resurrection_post_report($post, ''));
        db_query('UPDATE account_page_reports SET closed=5 WHERE acctid=?', true, [$locked]);
        self::assertSame('reported', resurrection_page_report($third, '')['result']);
    }

    /**
     * Maintenance task 98: the count of a player's posts and the list say the same for every reader, by the one rule and the list of public places; where the player blocks the
     * reader, nobody's lines are looked for, so that the answer takes no longer for one with many.
     */
    public function testAPlayersPageCountsWhatItShows(): void
    {
        require_once 'lib/player_page.php';
        [$me, $author] = [$this->account('PostsMe'), $this->account('PostsAuthor')];
        $open = [];
        foreach (['village', 'inn', 'gardens', 'darkhorse', 'motd', 'waiting', 'at-forest', 'at-bank'] as $section) $open[] = self::line($author, 'x', 0, $section);
        foreach ([...self::CLOSED, 'nowhere'] as $section) self::line($author, 'x', 0, $section);
        $under = self::line($author, 'x', self::line($me, 'x'));
        $count = static function () use ($author): array {
            $voice = resurrection_page_voice($author);
            $pinned = resurrection_page_pinned($author, $voice);
            $count = resurrection_page_count($voice);
            return [$voice, $count, array_map('intval', array_column(resurrection_page_list($voice, $pinned, 1, $count)['rows'], 'commentid'))];
        };
        self::signIn($me);
        self::assertSame([$author, count($open), array_reverse($open)], $count());
        self::assertSame([$under => true], [$under => resurrection_page_there($author, [$under]) === []], 'a reply is not among them');
        // Pinned, it stands first, once.
        db_query('INSERT INTO account_pages (acctid,pinned) VALUES (?,?)', true, [$author, $open[1]]);
        self::assertSame([$author, count($open), [$open[1], ...array_values(array_diff(array_reverse($open), [$open[1]]))]], $count());
        self::blocks($me, $author);
        self::assertSame([$author, 0, []], $count(), 'one the reader blocks');
        db_query('DELETE FROM account_blocks');
        self::blocks($author, $me);
        self::assertSame([RESURRECTION_PAGE_NOBODY, 0, []], $count(), 'one who blocks the reader');
        self::assertSame([], resurrection_page_there($author, $open));
        db_query('DELETE FROM account_blocks');
        self::set($author, 'locked', 1);
        self::assertSame([$author, 0, []], $count(), 'a locked one');
        self::signIn($author);
        self::assertSame(0, $count()[1]);
    }

    public function testADeletedCharacterTakesWhatTheySaidAndDidInTheDeletionsTransaction(): void
    {
        [$gone, $other, $third] = [$this->account('PostsGone'), $this->account('PostsOther'), $this->account('PostsThird')];
        $post = self::line($gone, 'x');
        $onTheirs = self::line($other, 'x', $post);
        $otherPost = self::line($other, 'x');
        $reply = self::line($gone, 'x', $otherPost);
        $beside = self::line($third, 'x', $otherPost);
        foreach ([$post, $onTheirs, $otherPost, $reply, $beside] as $line) foreach ([$gone, $other, $third] as $who) { self::like($line, $who); self::report($line, $who); self::calls($line, $who); }
        foreach ([[$gone, $other], [$other, $gone], [$other, $third]] as [$one, $two]) { self::follows($one, $two); self::blocks($one, $two); }
        foreach ([$gone, $other] as $who) {
            db_query('INSERT INTO commentary_taken (author,postdate) VALUES (?,NOW())', true, [$who]);
            db_query('INSERT INTO account_feed (acctid,repliesseen) VALUES (?,7)', true, [$who]);
            db_query("INSERT INTO account_pages (acctid,motto,pinned) VALUES (?,'x',?)", true, [$who, $who === $gone ? $post : $otherPost]);
        }
        foreach ([[$gone, $other], [$other, $gone], [$other, $third]] as [$page, $who]) db_query('INSERT INTO account_page_reports (acctid,reporter,reportdate) VALUES (?,?,NOW())', true, [$page, $who]);
        // And what staff took off a page: theirs, and one they took off another's as staff (maintenance task 99).
        foreach ([[$gone, $other], [$other, $gone]] as [$page, $who]) db_query("INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,?,NOW(),'x','{\"motto\":\"x\"}')", true, [$page, $who]);
        $record = $this->kept(['commentid' => 77, 'author' => $gone]);
        $was = $this->everything();
        $connection = $GLOBALS['dbinfo']['connection'];
        foreach ([false, true] as $commit) {
            self::signIn($other);
            $connection->beginTransaction();
            resurrection_char_delete($gone, CHAR_DELETE_MANUAL);
            if (!$commit) { $connection->rollBack(); self::assertSame($was, $this->everything(), 'a deletion undone undoes it all'); continue; }
            $connection->commit();
        }
        self::assertSame([$otherPost, $beside], $this->lines());
        self::assertSame([[$otherPost, $other], [$otherPost, $third], [$beside, $other], [$beside, $third]], self::pairs('commentary_likes', 'commentid', 'acctid'));
        self::assertSame([[$otherPost, $other], [$otherPost, $third], [$beside, $other], [$beside, $third]], self::pairs('commentary_reports', 'commentid', 'reporter'));
        // Whom their lines call, and every calling of them (Maintenance task 100).
        self::assertSame([[$otherPost, $other], [$otherPost, $third], [$beside, $other], [$beside, $third]], self::pairs('commentary_names', 'commentid', 'acctid'));
        self::assertSame([[$other, $third]], self::pairs('account_follows', 'follower', 'followed'));
        self::assertSame([[$other, $third]], self::pairs('account_blocks', 'blocker', 'blocked'));
        self::assertSame([(string)$other], array_map('strval', array_column(db_query('SELECT author FROM commentary_taken'), 'author')));
        self::assertSame([[$other, 7]], self::pairs('account_feed', 'acctid', 'repliesseen'));
        // What stood on their page, and the reports of it and theirs (Maintenance task 98).
        self::assertSame([[[$other, $otherPost]], [[$other, $third]]], [self::pairs('account_pages', 'acctid', 'pinned'), self::pairs('account_page_reports', 'acctid', 'reporter')]);
        // The record of what was taken off theirs goes, and the staff member who is gone is 0 in the other.
        self::assertSame([[$other, 0]], self::pairs('moderatedpages', 'acctid', 'moderator'));
        $kept = db_query('SELECT commentid,author,comment FROM moderatedcomments WHERE modid=?', true, [$record])[0];
        self::assertSame([77, $gone, 'Deleted character'], [(int)$kept['commentid'], (int)$kept['author'], CommentSnapshot::read($kept['comment'])['name']]);
    }

    public function testWhatHangsOnNothingGoesAndWhatCanComeBackStays(): void
    {
        [$one, $two] = [$this->account('PostsOne'), $this->account('PostsTwo')];
        $now = time();
        $base = $this->firstLine + 5000;
        $post = self::line($one, 'x');
        $reply = self::line($two, 'x', $post);
        $lost = self::line($two, 'x', $base);
        $this->kept(['commentid' => $base + 1, 'parent' => 0]);
        $waits = self::line($two, 'x', $base + 1);
        foreach ([$post, $reply, $lost, $waits, $base, $base + 1] as $line) { self::like($line, $one); self::report($line, $two); self::calls($line, $two); }
        // Of accounts that are gone: a like, a report, a calling of them, and a follow and a block either way.
        $nobody = 4294967000;
        self::like($post, $nobody);
        self::report($post, $nobody);
        self::calls($post, $nobody);
        foreach ([[$one, $two], [$one, $nobody], [$nobody, $one]] as [$a, $b]) { self::follows($a, $b); self::blocks($a, $b); }
        foreach ([$one, $nobody] as $who) db_query('INSERT INTO account_feed (acctid,repliesseen) VALUES (?,7)', true, [$who]);
        // Pages of one who is there, pinned to what is, of one whose pin is to nothing, and of one who is gone; and reports either way.
        foreach ([[$one, $post], [$two, $base + 9], [$nobody, 0]] as [$who, $pin]) db_query("INSERT INTO account_pages (acctid,motto,pinned) VALUES (?,'x',?)", true, [$who, $pin]);
        foreach ([[$one, $two], [$one, $nobody], [$nobody, $one]] as [$a, $b]) db_query('INSERT INTO account_page_reports (acctid,reporter,reportdate) VALUES (?,?,NOW())', true, [$a, $b]);
        foreach ([$one, $nobody] as $who) db_query("INSERT INTO moderatedpages (acctid,moderator,moddate,parts) VALUES (?,?,NOW(),'{}')", true, [$who, $nobody]);
        foreach ([0, 3599, 3600, 7200] as $ago) db_query('INSERT INTO commentary_taken (author,postdate) VALUES (?,?)', true, [$ago + 1, date('Y-m-d H:i:s', $now - $ago)]);
        $logs = array_slice($this->everything(), -3);
        foreach (['once', 'twice'] as $time) {
            resurrection_posts_sweep($now);
            self::assertSame([$post, $reply, $waits], $this->lines(), $time);
            self::assertSame([[$post, $one], [$reply, $one], [$waits, $one], [$base + 1, $one]], self::pairs('commentary_likes', 'commentid', 'acctid'), $time);
            self::assertSame([[$post, $two], [$reply, $two], [$waits, $two], [$base + 1, $two]], self::pairs('commentary_reports', 'commentid', 'reporter'), $time);
            self::assertSame([[$post, $two], [$reply, $two], [$waits, $two], [$base + 1, $two]], self::pairs('commentary_names', 'commentid', 'acctid'), $time);
            self::assertSame([[$one, $two]], self::pairs('account_follows', 'follower', 'followed'), $time);
            self::assertSame([[$one, $two]], self::pairs('account_blocks', 'blocker', 'blocked'), $time);
            self::assertSame([[$one, 7]], self::pairs('account_feed', 'acctid', 'repliesseen'), $time);
            self::assertSame([[[$one, $post], [$two, 0]], [[$one, $two]]], [self::pairs('account_pages', 'acctid', 'pinned'), self::pairs('account_page_reports', 'acctid', 'reporter')], $time);
            self::assertSame([[$one, $nobody]], self::pairs('moderatedpages', 'acctid', 'moderator'), $time);
            self::assertSame([1, 3600], array_map('intval', array_column(db_query('SELECT author FROM commentary_taken ORDER BY author'), 'author')), $time);
        }
        self::assertSame($logs, array_slice($this->everything(), -3), 'no line in any log');
    }
}
