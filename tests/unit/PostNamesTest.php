<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "@Rowan" (maintenance task 100; lib/post_names.php, docs/history/maintenance/MAINT100-20270102.md): which names stand in a line, whom they call, what is written down with the line
 * and what goes with it, how they are shown, what Replies and its number make of them, and the list of players while one is written.
 *
 * It runs on the installed test database, so its name sorts after FreshInstallTest's; what it writes there is removed. The pages over HTTP are tests/tooling/test_post_names_http.py's.
 */
final class PostNamesTest extends TestCase
{
    private const array TABLES = ['commentary_names', 'commentary_likes', 'commentary_reports', 'commentary_taken', 'account_blocks', 'account_feed', 'account_pages'];
    private const array PUBLIC = ['village', 'inn', 'gardens', 'motd', 'waiting', 'darkhorse', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll', 'at-forest', 'at-healer', 'at-bank', 'at-weapons', 'at-armor', 'at-stables', 'at-training', 'at-mercenaries'];
    private const array CLOSED = ['clan-3', 'veterans', 'hunterlodge', 'shade', 'superuser', 'pet-5', 'grassyfield'];
    private const array MODULES = ['darkhorse', 'racehuman', 'raceelf', 'racedwarf', 'racetroll', 'cities'];
    /** What anybody who is called is called in this file. No account of another test has such a name. */
    private const array PEOPLE = ['Rowan' => ['Yeoman Rowan`0', 'Yeoman', ''], 'Maren' => ['Page Maren`0', 'Page', ''], 'Brannock' => ['Knight Brannock`0', 'Knight', ''], 'Hespera' => ['Baroness Hespera`0', 'Baroness', ''],
        'Corwin' => ['Yeoman Corwin`0', 'Yeoman', ''], 'Oswin' => ['Farmboy Oswin`0', 'Farmboy', ''], 'Brienne' => ['Farmgirl Brienne`0', 'Farmgirl', '']];

    /** @var list<int> */
    private array $made = [];
    /** @var array<string, int> */
    private array $who = [];
    /** @var list<array<string, mixed>> */
    private array $modules = [];
    private ?string $limit = null;
    private int $firstLine = 0;
    private int $firstRecord = 0;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'modules', 'output', 'translator', 'sanitize', 'holiday_texts', 'http', 'datetime', 'e_rand', 'buffs', 'tempstat', 'pageparts', 'debuglog', 'addnews', 'arrayutil', 'settings', 'datacache', 'forms', 'censor',
                     'commentary', 'commentary_security', 'player_mutation', 'charcleanup', 'abuse_limits', 'moderation_list', 'posts', 'feed', 'player_page'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    private function connect(): void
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
        $this->modules = db_query('SELECT modulename,active FROM modules');
        db_query('UPDATE modules SET active=1 WHERE modulename IN (' . implode(',', array_fill(0, count(self::MODULES), '?')) . ')', true, self::MODULES);
        $this->limit = db_query("SELECT value FROM settings WHERE setting='comment_post_limit'")[0]['value'];
        db_query("UPDATE settings SET value='1000' WHERE setting='comment_post_limit'");
        foreach (self::PEOPLE as $shown => [$name, $title, $ctitle]) $this->who[$shown] = $this->account('sign' . $shown . 'in', ['name' => $name, 'title' => $title, 'ctitle' => $ctitle]);
        $this->signIn($this->who['Corwin']);
    }

    protected function tearDown(): void
    {
        if ($this->limit === null) return;
        $connection = $GLOBALS['dbinfo']['connection'];
        if ($connection->inTransaction()) $connection->rollBack();
        foreach (self::TABLES as $table) db_query('DELETE FROM ' . $table);
        db_query('DELETE FROM commentary WHERE commentid>?', true, [$this->firstLine]);
        // The next test's lines are from the lowest free number on, as if none had been here.
        db_query('ALTER TABLE commentary AUTO_INCREMENT=1');
        db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$this->firstRecord]);
        db_query("DELETE FROM module_hooks WHERE modulename='rznames'");
        db_query("DELETE FROM modules WHERE modulename='rznames'");
        foreach ($this->modules as $module) db_query('UPDATE modules SET active=? WHERE modulename=?', true, [$module['active'], $module['modulename']]);
        foreach ($this->made as $id) foreach (['accounts_output' => 'acctid', 'module_userprefs' => 'userid', 'mail' => 'msgto', 'accounts' => 'acctid'] as $table => $column) db_query("DELETE FROM $table WHERE $column=?", true, [$id]);
        db_query("UPDATE settings SET value=? WHERE setting='comment_post_limit'", true, [$this->limit]);
        $GLOBALS['settings'] = null;
        $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['session'] = ['user' => ['acctid' => 0]];
        $_GET = $_POST = $_SESSION = [];
    }

    // The fixtures.

    /** @param array<string, int|string|null> $fields */
    private function account(string $login, array $fields = []): int
    {
        $values = $fields + ['login' => $login, 'name' => 'Farmboy ' . $login, 'password' => 'x', 'laston' => date('Y-m-d H:i:s'), 'regdate' => date('Y-m-d H:i:s'), 'restorepage' => 'village.php', 'badguy' => '', 'companions' => 'a:0:{}',
            'allowednavs' => 'a:0:{}', 'specialmisc' => '', 'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'emailaddress' => '', 'emailverified' => '', 'emailvalidation' => '', 'race' => 'Human', 'hitpoints' => 10];
        db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
        return $this->made[] = (int)db_insert_id();
    }

    private function signIn(int $id): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['alive'] = (int)$user['hitpoints'] > 0;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'allowednavs' => [], 'counter' => 1];
        $_SESSION = [];
        unset($GLOBALS['resurrection_feed_new']);
    }

    /** @param array<string, int|string> $fields */
    private static function set(int $id, array $fields): void
    {
        foreach ($fields as $column => $value) db_query('UPDATE accounts SET ' . db_identifier($column) . '=? WHERE acctid=?', true, [$value, $id]);
    }

    /** A line of the signed-in player's from a place's box, as addcommentary() hands it on: its number, or 0 where none was kept. */
    private static function says(string $section, string $words, string $verb = 'says'): int
    {
        $last = (int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'];
        injectcommentary($section, $verb, $words, false, true);
        $now = (int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'];
        return $now > $last ? $now : 0;
    }

    /** And an answer of theirs, where the session was shown the place's box. */
    private static function answers(int $post, string $words): int
    {
        $section = (string)db_query('SELECT section FROM commentary WHERE commentid=?', true, [$post])[0]['section'];
        resurrection_talk_grant('talk', $section);
        resurrection_talk_grant('box', $section);
        $done = resurrection_post_reply($post, $words);
        self::assertSame('replied', $done['result'], $words);
        return (int)$done['id'];
    }

    /** Somebody says something: signs in for it, and out again. */
    private function by(string $who, string $section, string $words, int $post = 0): int
    {
        [$session, $kept] = [$GLOBALS['session'], $_SESSION];
        $this->signIn($this->who[$who]);
        $line = $post === 0 ? self::says($section, $words) : self::answers($post, $words);
        [$GLOBALS['session'], $_SESSION] = [$session, $kept];
        unset($GLOBALS['resurrection_feed_new']);
        return $line;
    }

    /** @return array<string, string> whom a line calls, by this file's names for them, as it was typed */
    private function called(int $line): array
    {
        $names = array_flip($this->who);
        $called = [];
        foreach (db_query('SELECT acctid,name FROM commentary_names WHERE commentid=? ORDER BY acctid', true, [$line]) as $row) $called[$names[(int)$row['acctid']] ?? 'somebody'] = (string)$row['name'];
        ksort($called);
        return $called;
    }

    private function module(string $hook, \Closure $does): void
    {
        if (!function_exists('rznames_dohook')) eval('function rznames_dohook($hookname, $args) { return ($GLOBALS["rznames"])($args); }');
        $GLOBALS['rznames'] = $does;
        if (db_query("SELECT modulename FROM modules WHERE modulename='rznames'") === []) {
            db_query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,version,installdate,installedby,filemoddate,infokeys) VALUES ('rznames','Names','','Tests',1,'rznames.php','1.0',NOW(),'Tests',NOW(),'')");
        }
        db_query("DELETE FROM module_hooks WHERE modulename='rznames'");
        db_query("INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES ('rznames',?,'rznames_dohook','',50)", true, [$hook]);
        $GLOBALS['injected_modules'][0]['rznames'] = true;
        $GLOBALS['modulehook_queries'] = $GLOBALS['module_preload'] = $GLOBALS['comsecs'] = [];
    }

    /** The place's posts as its page has them: each line's words as markup, by the line's number. @return array<int, string> */
    private static function shown(string $section = 'village'): array
    {
        $GLOBALS['output'] = '';
        $GLOBALS['comsecs'] = [];
        viewcommentary($section, 'Speak', 100, 'says');
        preg_match_all("~id='rz-line-(\d+)'>.*?<div class='rz-comment-text[^']*'>(.*?)</div>~s", $GLOBALS['output'], $found, PREG_SET_ORDER);
        $shown = [];
        foreach ($found as [, $line, $words]) $shown[(int)$line] = $words;
        return $shown;
    }

    private static function link(int $player, string $name, string $from = ''): string { return "<a class='rz-at' href='bio.php?char=$player$from'" . ($from === '&amp;from=feed' ? " rel='noreferrer'" : '') . ">@$name</a>"; }

    private static function blocks(int $who, int $whom): void { db_query('INSERT INTO account_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', true, [$who, $whom]); }

    /** The number on the button, counted anew. */
    private static function number(): int
    {
        unset($_SESSION['replies_new'], $GLOBALS['resurrection_feed_new']);
        return resurrection_replies_new();
    }

    /** @return list<int> the posts of Replies, in their order */
    private static function replies(int $page = 1): array { return array_map('intval', array_column(resurrection_feed_list('replies', $page)['rows'], 'commentid')); }

    // Which names stand in a line.

    /** @return iterable<string, array{0: string, 1: list<string>}> a player's line as it is kept, and the names in it */
    public static function lines(): iterable
    {
        yield 'at the start' => ['@Rowan, are you coming?', ['Rowan']];
        yield 'at the end' => ['Ask @Rowan', ['Rowan']];
        yield 'alone' => ['@Rowan', ['Rowan']];
        yield 'in brackets' => ['(@Rowan) [@Maren] "@Oswin"', ['Rowan', 'Maren', 'Oswin']];
        yield "with an apostrophe after it" => ["@Rowan's hammer", ['Rowan']];
        yield 'with a letter after it, another name' => ['@Rowans hammer', ['Rowans']];
        yield 'with a sign after it' => ['@Rowan_the_Bold, @Maren-x, @Oswin.', ['Rowan', 'Maren', 'Oswin']];
        yield 'in an address' => ['Write to somebody@Rowan.example or 7@Rowan', []];
        yield 'after a sign that is no letter' => ['cc:@Rowan/@Maren;@Oswin', ['Rowan', 'Maren', 'Oswin']];
        yield 'an accent before it is a letter' => ["caf\u{E9}@Rowan cafe\u{301}@Rowan", []];
        yield 'two signs' => ['@@Rowan', ['Rowan']];
        yield 'nothing after it' => ['@ Rowan, @, @!', []];
        yield 'letters of any alphabet, and digits' => ["@\u{C9}lodie2 @\u{96EA} @7of9", ["\u{C9}lodie2", "\u{96EA}", '7of9']];
        yield 'an accent that stands by itself' => ["@E\u{301}lodie", ["E\u{301}lodie"]];
        yield 'a color before it' => ['`2@Rowan', ['Rowan']];
        yield 'a color before it, after a letter' => ['so`2@Rowan', ['Rowan']];
        yield 'a color after it' => ['@Rowan`2s', ['Rowan']];
        yield 'a color inside it ends it' => ['@Ro`2wan', ['Ro']];
        yield 'the color `@' => ['`@Rowan', []];
        yield 'the color `@ and then a name' => ['`@@Rowan`0', ['Rowan']];
        yield 'two marks and a name: the second is the color' => ['``@Rowan', []];
        yield 'a mark that is no color shows with its letter' => ['`z@Rowan `8@Rowan', []];
        yield 'an emote' => [':@Rowan waves', ['Rowan']];
        yield 'an emote of two' => ['::waves at @Rowan', ['Rowan']];
        yield "an emote's mark is no word" => ['/me@Rowan nods', ['Rowan']];
        yield 'an emote with a color before it' => ['`2:nods at @Rowan', ['Rowan']];
        yield "a place's own verb line" => [':`3whispers, "`#@Rowan, hush.`3"', ['Rowan']];
        yield "the verb's own words call nobody" => [':`3says to @Maren, "`#@Rowan, hush.`3"', ['Rowan']];
        yield 'markup' => ['<b>@Rowan</b> &@Maren;', ['Rowan', 'Maren']];
        yield 'no text at all' => ["@Rowan \xFF", []];
    }

    /** @param list<string> $names */
    #[DataProvider('lines')]
    public function testWhichNamesStandInALine(string $line, array $names): void
    {
        self::assertSame($names, array_column(resurrection_names_in(resurrection_comment_words($line)), 1));
    }

    public function testTheNameAPlayerShowsIsWithoutTheTitleInFrontOfItAndTheColors(): void
    {
        foreach ([
            ['Yeoman Rowan`0', 'Yeoman', '', 'Rowan'],
            // The title's letters begin the name; a name whose title was left out keeps them all, where get_player_basename() gives "ant".
            ['Page Pageant`0', 'Page', '', 'Pageant'],
            ['Pageant`0', 'Page', '', 'Pageant'],
            // The title a player bought is the one they show.
            ['`^Sir `%Hugo`0 Rowan`0', 'Yeoman', '`^Sir `%Hugo`0', 'Rowan'],
            ['Yeoman Rowan`0', 'Yeoman', 'Sir', 'Yeoman Rowan'],
            ['`%Page`0 `^R`@o`#w`$an`0', '`%Page`0', '', 'Rowan'],
            ['Page Green Dragon', 'Page', '', 'Green Dragon'],
            ['Rowan`0', '', '', 'Rowan'],
            ['Page`0', 'Page', '', 'Page'],
            // A mark that shows is a part of the name, and so is a letter after it that is no color's.
            ['Page Ro``wan', 'Page', '', 'Ro`wan'],
            ['Page Ro`zwan', 'Page', '', 'Ro`zwan'],
            ['Page <b>Rowan</b>', 'Page', '', '<b>Rowan</b>'],
        ] as [$name, $title, $ctitle, $shown]) self::assertSame($shown, resurrection_shown_name(['name' => $name, 'title' => $title, 'ctitle' => $ctitle]), $name);
        self::assertSame('ant', get_player_basename(['name' => 'Pageant`0', 'title' => 'Page', 'ctitle' => '']));
    }

    public function testThePagesCallAPlayerByThatNameToo(): void
    {
        // What the dots of a post, the line over a box and the staff's pages under an account call a player (maintenance task 101; until then by get_player_basename(), "ant").
        require_once 'lib/account_page.php';
        foreach ([['Page Pageant`0', 'Page', '', 'Pageant'], ['Pageant`0', 'Page', '', 'Pageant'], ['`%Page`0 `^R`@o`#w`$an`0', '`%Page`0', '', 'Rowan'], ['`^Sir `%Hugo`0 Rowan`0', 'Yeoman', '`^Sir `%Hugo`0', 'Rowan'], ['Page`0', 'Page', '', 'Page']] as [$name, $title, $ctitle, $called]) {
            $account = ['name' => $name, 'title' => $title, 'ctitle' => $ctitle, 'login' => 'signRowan'];
            self::assertSame([$called, $called], [resurrection_post_name($account), resurrection_account_short_name($account)], $name);
        }
        // Without a letter in the name the staff read the login.
        self::assertSame(['', 'signRowan'], [resurrection_post_name(['name' => '`0']), resurrection_account_short_name(['name' => '`0', 'title' => '', 'ctitle' => '', 'login' => 'signRowan'])]);
    }

    // Whom they call.

    public function testWhoIsCalled(): void
    {
        $this->connect();
        $this->who += [
            'Pageant' => $this->account('signPageant', ['name' => 'Page Pageant`0', 'title' => 'Page']),
            'Hugo' => $this->account('signHugo', ['name' => '`^Sir`0 Hugo`0', 'title' => 'Yeoman', 'ctitle' => '`^Sir`0']),
            'Colors' => $this->account('signColors', ['name' => '`%Page`0 `^C`@o`#lor`$ful`0', 'title' => '`%Page`0']),
            'twin' => $this->account('signTwinA', ['name' => 'Page Twin`0', 'title' => 'Page']),
            'other twin' => $this->account('signTwinB', ['name' => 'Farmboy tWIN`0', 'title' => 'Farmboy']),
            'space' => $this->account('signSpace', ['name' => 'Page Green Dragon`0', 'title' => 'Page']),
            'sign' => $this->account('signSign', ['name' => 'Page O`0\'Hara`0', 'title' => 'Page']),
            'locked' => $this->account('signLocked', ['name' => 'Page Shut`0', 'title' => 'Page', 'locked' => 1]),
            'number' => $this->account('signNumber', ['name' => 'Page 1234`0', 'title' => 'Page']),
            'accent' => $this->account('signAccent', ['name' => "Page \u{C9}lodie`0", 'title' => 'Page']),
        ];
        $calls = function (string $words): array { $line = self::says('village', $words); self::assertGreaterThan(0, $line, $words); return $this->called($line); };
        foreach ([
            ['Well met, @Rowan.', ['Rowan' => 'Rowan']],
            ['@ROWAN and @mArEn', ['Maren' => 'mArEn', 'Rowan' => 'ROWAN']],
            ['@Pageant, not @ant or @Page', ['Pageant' => 'Pageant']],
            ['@Hugo is no @Sir and no @Yeoman', ['Hugo' => 'Hugo']],
            ['@Colorful', ['Colors' => 'Colorful']],
            ['@Twin: two players show that name', []],
            ['@Green @Dragon @O @Hara', []],
            ['@Shut is locked', []],
            ['@1234', ['number' => '1234']],
            ["@\u{E9}lodie, and not @elodie", ['accent' => "\u{E9}lodie"]],
            // The sign-in name calls nobody, whoever's it is.
            ['@signRowanin @signTwinA @signPageant', []],
            ['@Nobody', []],
            // One player named twice is called once, by what was typed first.
            ['@rowan and again @Rowan', ['Rowan' => 'rowan']],
            // Their own name is one like any other.
            ['I am @Corwin', ['Corwin' => 'Corwin']],
            // The first five different ones; a name that calls nobody takes no place.
            ['@Nobody @Rowan @rowan @Maren @Twin @Brannock @Hespera @Oswin @Brienne @Corwin', ['Brannock' => 'Brannock', 'Hespera' => 'Hespera', 'Maren' => 'Maren', 'Oswin' => 'Oswin', 'Rowan' => 'Rowan']],
            // With more names than are looked for one by one, every player's is read.
            ['@a @b @c @d @e @f @g @h @i @j @k @Rowan', ['Rowan' => 'Rowan']],
            ['`2@Rowan `@Maren @Os`3win', ['Rowan' => 'Rowan']],
            [':hands @Rowan a mug', ['Rowan' => 'Rowan']],
            // Only a game master's /game is the game's own line.
            ['/game @Rowan', ['Rowan' => 'Rowan']],
        ] as [$words, $wanted]) self::assertSame($wanted, $calls($words), $words);
        // With a place's own verb; and what the verb says calls nobody.
        self::assertSame(['Rowan' => 'Rowan'], $this->called(self::says('gardens', '@Rowan, hush.', 'whispers to @Maren')));
        // The game's own line, a game master's and a module's call nobody.
        $GLOBALS['session']['user']['superuser'] = SU_IS_GAMEMASTER;
        self::assertSame([], $this->called(self::says('village', '/game The ground shakes, @Rowan.')));
        injectsystemcomment('village', '/game @Rowan falls.');
        injectrawcomment('village', $this->who['Maren'], '@Rowan, said by a module.');
        injectcommentary('village', 'says', '@Rowan, written for the player by a module.');
        $lines = implode(',', array_map('intval', array_column(db_query("SELECT commentid FROM commentary WHERE comment LIKE '%falls.' OR comment LIKE '%by a module.'"), 'commentid')));
        self::assertSame([3, []], [count(explode(',', $lines)), db_query("SELECT * FROM commentary_names WHERE commentid IN ($lines)")]);
    }

    public function testADrunksLineCallsWhomItNamesAsItIsKept(): void
    {
        $this->connect();
        db_query("UPDATE modules SET active=1 WHERE modulename='drinks'");
        db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('drinks','drunkeness',?,'60')", true, [$this->who['Corwin']]);
        $GLOBALS['modulehook_queries'] = $GLOBALS['module_prefs'] = [];
        $straight = $slurred = 0;
        for ($n = 0; $n < 60; $n++) {
            $line = self::says('village', "Come here, @Rowan, and bring the lantern, number $n.");
            $kept = (string)db_query('SELECT comment FROM commentary WHERE commentid=?', true, [$line])[0]['comment'];
            $calls = preg_match('/@Rowan(?![\p{L}\p{Nd}])/iu', $kept) === 1;
            self::assertSame($calls ? ['Rowan'] : [], array_keys($this->called($line)), $kept);
            $calls ? $straight++ : $slurred++;
        }
        self::assertGreaterThan(0, $slurred, 'a name the drink changed calls nobody');
        self::assertGreaterThan(0, $straight, 'and one it left calls as ever');
    }

    public function testEachPublicPlaceTellsAndAClosedOneLeavesNothingBehind(): void
    {
        $this->connect();
        foreach ([...self::PUBLIC, ...self::CLOSED] as $section) {
            $public = in_array($section, self::PUBLIC, true);
            $post = $this->by('Corwin', $section, "Post of $section for @Rowan.");
            $reply = $this->by('Maren', $section, "Answer at $section for @Rowan.", $post);
            self::assertSame($public ? [['Rowan' => 'Rowan'], ['Rowan' => 'Rowan']] : [[], []], [$this->called($post), $this->called($reply)], $section);
            $this->signIn($this->who['Rowan']);
            self::assertSame([$public ? 2 : 0, $public ? [$post] : []], [self::number(), self::replies()], $section);
            $at = self::shown($section);
            $link = self::link($this->who['Rowan'], 'Rowan');
            self::assertSame([$public, $public], [str_contains($at[$post], $link), str_contains($at[$reply], $link)], $section);
            self::assertSame($public ? 3 : 0, substr_count($GLOBALS['output'], "data-rz-names='chatfeed.php'") + (str_contains($GLOBALS['output'], "data-rz-names='chatfeed.php'") ? 1 : 0), "$section: the list, in the box and in the reply's");
            db_query('DELETE FROM commentary WHERE commentid>?', true, [$this->firstLine]);
            db_query('DELETE FROM commentary_names');
        }
        // Moderation's box speaks at every place, so it has no list.
        $GLOBALS['output'] = '';
        talkform('X', 'says');
        self::assertStringNotContainsString('data-rz-names', $GLOBALS['output']);
    }

    public function testTheLineAndWhomItCallsAreKeptTogetherOrNotAtAll(): void
    {
        $this->connect();
        $post = $this->by('Maren', 'inn', 'The first.');
        db_query("ALTER TABLE commentary_names ADD CONSTRAINT fixture_names CHECK (name<>'Maren')");
        try {
            $lines = static fn (): array => db_query('SELECT commentid,comment FROM commentary ORDER BY commentid');
            $was = $lines();
            foreach ([static fn () => self::says('inn', 'Ho, @Maren!'), static fn () => self::answers($post, 'Ho, @Maren!')] as $try) {
                try { $try(); self::fail('The line was kept past the constraint.'); } catch (\RuntimeException) { self::assertFalse($GLOBALS['dbinfo']['connection']->inTransaction()); }
                self::assertSame([$was, []], [$lines(), db_query('SELECT * FROM commentary_names')]);
            }
            self::assertSame(['Rowan' => 'Rowan'], $this->called(self::says('inn', 'Ho, @Rowan!')));
        } finally { db_query('ALTER TABLE commentary_names DROP CONSTRAINT fixture_names'); }
    }

    // What goes with what.

    public function testWhomALineCallsGoesAndStaysAsItsLikesDo(): void
    {
        $this->connect();
        $rows = static fn (): array => array_map(static fn (array $row): array => [(int)$row['commentid'], (int)$row['acctid']], db_query('SELECT commentid,acctid FROM commentary_names ORDER BY commentid,acctid'));
        ['Rowan' => $rowan, 'Maren' => $maren, 'Corwin' => $corwin, 'Brannock' => $brannock] = $this->who;
        $post = $this->by('Corwin', 'inn', '@Rowan and @Maren.');
        $reply = $this->by('Maren', 'inn', 'And @Brannock.', $post);
        $other = $this->by('Maren', 'village', '@Rowan, a word.');
        $all = [[$post, $rowan], [$post, $maren], [$reply, $brannock], [$other, $rowan]];
        self::assertSame($all, $rows());
        // Staff take the post down and put it back: it is whole again.
        $staff = ['loggedin' => true, 'user' => ['acctid' => 1, 'superuser' => SU_EDIT_COMMENTS | SU_AUDIT_MODERATION, 'name' => 'Staff', 'clanid' => 0, 'clanrank' => 0]];
        $token = \Resurrection\Security\Csrf::token($_SESSION);
        self::assertSame(1, resurrection_moderate_comments($staff, [$post], 'Because.', false)['deleted']);
        resurrection_posts_sweep();
        self::assertSame($all, $rows(), 'while the line is in the record');
        $this->signIn($rowan);
        self::assertSame([1, [$other]], [self::number(), self::replies()], 'and shows to nobody');
        $_SESSION = ['csrf' => $token];
        $record = (int)db_query('SELECT MAX(modid) AS n FROM moderatedcomments')[0]['n'];
        self::assertStringNotContainsString('Rowan";', (string)db_query('SELECT comment FROM moderatedcomments WHERE modid=?', true, [$record])[0]['comment'], "the record's copy has the words, and nothing of whom they call");
        self::assertSame('back', resurrection_restore_comment_said($staff, $_SESSION, 'POST', $record, $token)['result']);
        $this->signIn($rowan);
        self::assertSame([2, [$other, $post]], [self::number(), self::replies()]);
        self::assertStringContainsString(self::link($rowan, 'Rowan'), self::shown('inn')[$post]);
        // Out of the record too, and the sweep takes it.
        self::assertSame(1, resurrection_moderate_comments($staff, [$other], 'Because.', false)['deleted']);
        db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$this->firstRecord]);
        self::assertSame($all, $rows());
        // A line and an account that are gone: what hangs on nothing goes, twice as once.
        db_query('INSERT INTO commentary_names (commentid,acctid,name) VALUES (?,4294967000,?)', true, [$post, 'Gone']);
        foreach ([1, 2] as $time) { resurrection_posts_sweep(); self::assertSame(array_slice($all, 0, 3), $rows(), "$time"); }
        // A character deleted who was called, and then the author, whose post takes its replies.
        $delete = static function (int $id): void { $GLOBALS['dbinfo']['connection']->beginTransaction(); resurrection_char_delete($id, CHAR_DELETE_MANUAL); $GLOBALS['dbinfo']['connection']->commit(); };
        $delete($brannock);
        self::assertSame([[$post, $rowan], [$post, $maren]], $rows());
        self::assertSame('And @Brannock.', self::shown('inn')[$reply], 'plain words once he is gone');
        $delete($corwin);
        self::assertSame([[], []], [$rows(), db_query('SELECT commentid FROM commentary WHERE commentid IN (?,?)', true, [$post, $reply])]);
        // Taken down by its author.
        $mine = $this->by('Maren', 'inn', '@Rowan?');
        $this->signIn($maren);
        self::assertSame(['taken', []], [resurrection_post_take_down($mine)['result'], $rows()]);
    }

    // What is shown.

    public function testANameIsALinkToWhomItCalledThen(): void
    {
        $this->connect();
        ['Rowan' => $rowan, 'Maren' => $maren] = $this->who;
        $old = (int)(db_query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', true, ['village', $maren, 'Said before this task, @Rowan.']) ? db_insert_id() : 0);
        $lines = [];
        foreach (["@Rowan, are you coming? (@Maren) @Nobody", ':waves at @rowan.', '`2Green for @Rowan, `^gold `0and @ROWAN none.', '@Rowan @Maren @Brannock @Hespera @Oswin @Brienne', "@Rowan <b>bold</b> & 'so'"] as $words) $lines[] = self::says('village', $words);
        $lines[] = self::says('gardens', '@Rowan, hush.', 'whispers');
        $at = fn (string $who, string $name, string $from = ''): string => self::link($this->who[$who], $name, $from);
        $wanted = fn (string $from = ''): array => [
            $at('Rowan', 'Rowan', $from) . ', are you coming? (' . $at('Maren', 'Maren', $from) . ') @Nobody',
            'waves at ' . $at('Rowan', 'rowan', $from) . '.',
            "<span class='colDkGreen'>Green for " . $at('Rowan', 'Rowan', $from) . ", </span><span class='colLtYellow'>gold </span>and " . $at('Rowan', 'ROWAN', $from) . ' none.',
            implode(' ', array_map(fn (string $who): string => $at($who, $who, $from), ['Rowan', 'Maren', 'Brannock', 'Hespera', 'Oswin'])) . ' @Brienne',
            $at('Rowan', 'Rowan', $from) . " &lt;b&gt;bold&lt;/b&gt; &amp; 'so'",
        ];
        $shown = self::shown();
        self::assertSame($wanted(), array_map(static fn (int $line): string => $shown[$line], array_slice($lines, 0, 5)));
        self::assertSame('Said before this task, @Rowan.', $shown[$old]);
        self::assertSame($at('Rowan', 'Rowan') . ', hush.', self::shown('gardens')[$lines[5]]);
        // On the feed, a player's page from it and in the script's answers the link leads back there and sends no referrer.
        $GLOBALS['resurrection_feed_page'] = ['tab' => 'everyone', 'page' => 1, 'players' => 1];
        try {
            $list = resurrection_feed_list('everyone', 1);
            $drawn = resurrection_posts_built($list['rows'], resurrection_posts_hanging(array_map('intval', array_column($list['rows'], 'commentid')), [], true), resurrection_feed_view(['tab' => 'everyone', 'page' => 1, 'players' => 1], false));
            $feed = [];
            foreach ($drawn as $post) { preg_match("~<div class='rz-comment-text[^']*'>(.*?)</div>~s", $post['html'], $words); $feed[$post['id']] = (string)appoencode($words[1], true); }
            self::assertSame($wanted('&amp;from=feed'), array_map(static fn (int $line): string => $feed[$line], array_slice($lines, 0, 5)));
        } finally { unset($GLOBALS['resurrection_feed_page']); }
        // The name is the one of then: renamed since, and another has it now.
        self::set($rowan, ['name' => 'Yeoman Roland`0']);
        $new = $this->account('signNewRowan', ['name' => 'Page Rowan`0', 'title' => 'Page']);
        self::assertSame($wanted(), array_map(static fn (int $line): string => self::shown()[$line], array_slice($lines, 0, 5)));
        $now = self::says('village', '@Rowan!');
        self::assertSame(self::link($new, 'Rowan') . '!', self::shown()[$now]);
        // While he is locked they are plain words, and after it a link again.
        self::set($rowan, ['locked' => 1]);
        self::assertSame('waves at @rowan.', self::shown()[$lines[1]]);
        self::set($rowan, ['locked' => 0]);
        self::assertSame($wanted()[1], self::shown()[$lines[1]]);
        // A visitor has no such page: the name alone.
        $GLOBALS['session'] = ['loggedin' => false, 'user' => ['acctid' => 0, 'superuser' => 0, 'prefs' => [], 'loggedin' => false, 'alive' => false, 'name' => ''], 'allowednavs' => [], 'counter' => 1];
        self::assertSame("waves at <span class='rz-at'>@rowan</span>.", self::shown()[$lines[1]]);
    }

    public function testAHolidayChangesNoNameThatCallsSomebody(): void
    {
        $this->connect();
        $line = self::says('village', '`2Rowan, @Rowan and @Nobody, a merry evening.');
        $emote = self::says('village', ':greets @Rowan merrily.');
        $link = self::link($this->who['Rowan'], 'Rowan');
        $seen = [];
        $this->module('holiday', static function (array $args) use (&$seen): array {
            if ($args['type'] === 'comment') $seen[] = $args['text'];
            return ['text' => str_replace(['Rowan', 'Nobody', 'merry', 'merrily'], ['Rudolph', 'No elf', 'MERRY', 'MERRILY'], $args['text'])] + $args;
        });
        self::assertSame(["greets $link MERRILY.", "<span class='colDkGreen'>Rudolph, $link and @No elf, a MERRY evening.</span>"], array_values(array_slice(self::shown(), 0, 2)));
        // It is asked as often as it was: once for a line's words and once for its author's name.
        self::assertCount(4, $seen);
        // One that takes the line apart doesn't get it.
        $this->module('holiday', static fn (array $args): array => ['text' => $args['type'] === 'comment' ? strrev((string)preg_replace('/[^a-z ]/i', '', $args['text'])) : $args['text']] + $args);
        self::assertSame(["greets $link merrily.", "<span class='colDkGreen'>Rowan, $link and @Nobody, a merry evening.</span>"], [self::shown()[$emote], self::shown()[$line]]);
    }

    public function testWhatIsNoPostKeepsPlainWords(): void
    {
        $this->connect();
        $line = self::says('village', ':greets @Rowan.');
        $row = resurrection_posts_read('c.commentid=?', [$line])[0];
        foreach ([resurrection_comment_row($row, true, false)['html'], resurrection_comment_row($row, false, ['picture' => '', 'place' => 'x'])['html'], resurrection_comment_parts($row, false, false)['words'], (string)resurrection_comment_parts($row, false, false)['ban']] as $words) {
            self::assertStringContainsString('greets @Rowan.', $words);
            self::assertStringNotContainsString('rz-at', $words);
        }
        // And what a drawn post says of itself beside its words is plain too.
        $parts = resurrection_comment_parts($row + ['calls' => ['to' => ['rowan' => 7], 'links' => '']], '', false);
        self::assertSame(["greets <a class='rz-at' href='bio.php?char=7'>@Rowan</a>.", 'greets @Rowan.'], [$parts['words'], $parts['said']]);
        self::assertStringContainsString('greets @Rowan.', (string)$parts['ban']);
    }

    public function testMarkupInALineAndInANameComesOutEscaped(): void
    {
        $this->connect();
        $evil = $this->account('signEvil', ['name' => "<i>Page</i> Evil`0", 'title' => '<i>Page</i>', 'laston' => date('Y-m-d H:i:s', time() + 60)]);
        $this->account('signWorse', ['name' => "Page <script>Evil</script>`0", 'title' => 'Page']);
        $line = self::says('village', "<img src=x onerror='a'>@Evil</a><script>@Evil\x1F</script>");
        self::assertSame(['somebody' => 'Evil'], $this->called($line));
        $shown = self::shown()[$line];
        self::assertSame("&lt;img src=x onerror='a'&gt;" . self::link($evil, 'Evil') . '&lt;/a&gt;&lt;script&gt;' . self::link($evil, 'Evil') . '&lt;/script&gt;', $shown);
        $answer = $this->asked('evil');
        self::assertSame([['name' => 'Evil', 'html' => "<img src='" . $this->portrait('Human') . "' alt='' width='200' height='240'><span>&lt;i&gt;Page&lt;/i&gt; Evil</span>"]], $answer['names']);
        // A name as somebody wrote it in the table alone is no markup either, and links nothing it doesn't stand in.
        db_query('UPDATE commentary_names SET name=? WHERE commentid=?', true, ["'><script>", $line]);
        self::assertStringNotContainsString('<script', self::shown()[$line]);
        self::assertStringNotContainsString('rz-at', self::shown()[$line]);
    }

    public function testAPagesNamesAreOneQueryMoreHoweverManyThereAre(): void
    {
        $this->connect();
        $queries = static function (array $posts, bool $names): int { $was = (int)$GLOBALS['dbinfo']['queriesthishit']; resurrection_posts_hanging($posts, [], $names); return (int)$GLOBALS['dbinfo']['queriesthishit'] - $was; };
        foreach ([1, 24] as $more) {
            for ($n = 0; $n < $more; $n++) $this->by('Maren', 'inn', "@Rowan, and @Brannock, number $n.", $this->by('Corwin', 'inn', "@Maren, @Hespera and @Oswin, post $more-$n."));
            $posts = array_map('intval', array_column(db_query('SELECT commentid FROM commentary WHERE parent=0 AND commentid>?', true, [$this->firstLine]), 'commentid'));
            self::assertSame(1, $queries($posts, true) - $queries($posts, false), count($posts) . ' posts');
        }
        self::assertCount(25, $posts);
    }

    // Replies and the number.

    public function testRepliesHoldsWhatAnswersAPlayerAndWhatNamesThem(): void
    {
        $this->connect();
        $rowan = $this->who['Rowan'];
        $mine = $this->by('Rowan', 'inn', 'Mine, and I am @Rowan.');
        $theirs = $this->by('Maren', 'village', 'Somebody else\'s.');
        $quiet = $this->by('Maren', 'village', 'Nothing of theirs.');
        $this->signIn($rowan);
        self::assertSame([0, []], [self::number(), self::replies()], "the player's own line that names them");
        $answer = $this->by('Hespera', 'inn', 'An answer.', $mine);
        $named = $this->by('Hespera', 'gardens', 'Where is @Rowan?');
        $under = $this->by('Brannock', 'village', 'Ask @Rowan.', $theirs);
        self::assertSame([3, [$theirs, $named, $mine]], [self::number(), self::replies()], 'the newest of these lines decides');
        // A line that answers and names counts once, and a post with several stands once, where its newest puts it.
        $both = $this->by('Maren', 'inn', '@Rowan, both.', $mine);
        self::assertSame([4, [$mine, $theirs, $named]], [self::number(), self::replies()]);
        $this->by('Rowan', 'village', 'I am here, says @Rowan.', $theirs);
        $this->by('Rowan', 'village', 'Nor this.', $quiet);
        self::assertSame([4, [$mine, $theirs, $named]], [self::number(), self::replies()], 'never their own lines');
        // Which posts show all of their replies: with one that names the player always, with a new answer until it is seen.
        self::assertSame([$mine, $theirs], resurrection_feed_answered([$mine, $theirs, $named, $quiet], 0));
        self::assertSame([$theirs], resurrection_feed_answered([$theirs, $quiet], null));
        db_query('DELETE FROM commentary_names WHERE commentid=?', true, [$both]);
        self::assertSame([[], [$mine], []], [resurrection_feed_answered([$mine], null), resurrection_feed_answered([$mine], $both - 1), resurrection_feed_answered([$mine], $both)]);
        db_query('INSERT INTO commentary_names (commentid,acctid,name) VALUES (?,?,?)', true, [$both, $rowan, 'Rowan']);
        // What has been seen is one number for both.
        resurrection_replies_read($named);
        self::assertSame(2, self::number());
        resurrection_replies_read($both);
        self::assertSame([0, [$mine, $theirs, $named]], [self::number(), self::replies()]);
        // The script's question: the ones that stand in this tab, and no other.
        self::assertEqualsCanonicalizing([$mine, $theirs, $named], array_keys(resurrection_feed_there('replies', [$mine, $theirs, $named, $quiet])));
        // Taken down with the reply that named them, and a name alone that is gone.
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$under]);
        self::assertEqualsCanonicalizing([$mine, $named], array_keys(resurrection_feed_there('replies', [$mine, $theirs, $named, $quiet])));
        self::assertSame([$mine, $named], self::replies());
    }

    public function testRepliesHasItsPagesInTheOrderOfTheLinesThatAreForThePlayer(): void
    {
        $this->connect();
        $posts = [];
        for ($n = 0; $n < 30; $n++) $posts[] = $this->by($n % 3 === 0 ? 'Rowan' : 'Maren', 'inn', $n % 3 === 1 ? "Number $n for @Rowan." : "Number $n.");
        $this->signIn($this->who['Rowan']);
        // The others get a line later on: an answer, or a reply that names him.
        foreach ($posts as $n => $post) if ($n % 3 !== 1) $this->by('Hespera', 'inn', $n % 3 === 0 ? "To $n." : "To $n, @Rowan.", $post);
        $wanted = [...array_reverse(array_values(array_filter($posts, static fn (int $n): bool => $n % 3 !== 1, ARRAY_FILTER_USE_KEY))), ...array_reverse(array_values(array_filter($posts, static fn (int $n): bool => $n % 3 === 1, ARRAY_FILTER_USE_KEY)))];
        self::assertSame([30, array_slice($wanted, 0, 25), array_slice($wanted, 25), array_slice($wanted, 25)], [self::number(), self::replies(), self::replies(2), self::replies(9)]);
        foreach ([0 => 1, 24 => 1, 25 => 2, 29 => 2] as $place => $page) self::assertSame(['page' => $page, 'post' => $wanted[$place]], resurrection_feed_where('replies', $wanted[$place]), "$place");
        self::assertSame([true, false], [resurrection_feed_list('replies', 1)['older'], resurrection_feed_list('replies', 2)['older']]);
    }

    public function testABlockAndALockHoldWhenSomebodyReads(): void
    {
        $this->connect();
        ['Rowan' => $rowan, 'Maren' => $maren, 'Brannock' => $brannock] = $this->who;
        foreach ([[$rowan, $maren], [$maren, $rowan]] as $pair) {
            foreach (['before', 'after'] as $when) {
                if ($when === 'before') self::blocks(...$pair);
                $post = $this->by('Maren', 'inn', 'A word, @Rowan.');
                $theirs = $this->by('Brannock', 'inn', 'Another\'s.');
                $reply = $this->by('Maren', 'inn', 'Ask @Rowan.', $theirs);
                if ($when === 'after') self::blocks(...$pair);
                $why = ($pair[0] === $rowan ? 'he blocks' : 'she blocks') . ", $when";
                // Written down all the same: the block is asked when somebody reads.
                self::assertSame([['Rowan' => 'Rowan'], ['Rowan' => 'Rowan']], [$this->called($post), $this->called($reply)], $why);
                $this->signIn($rowan);
                self::assertSame([0, [], []], [self::number(), self::replies(), resurrection_feed_there('replies', [$post, $theirs])], $why);
                // The author gets no sign of it, and neither does anybody else: the name is a link, and the list has him.
                foreach (['Maren', 'Brannock'] as $reader) {
                    $this->signIn($this->who[$reader]);
                    self::assertSame('A word, ' . self::link($rowan, 'Rowan') . '.', self::shown('inn')[$post], "$why: $reader");
                    self::assertSame(['Rowan'], array_column($this->asked('ro')['names'], 'name'), "$why: $reader");
                }
                $this->signIn($rowan);
                self::assertSame(['Maren'], array_column($this->asked('mar')['names'], 'name'), $why);
                db_query('DELETE FROM account_blocks');
                self::assertSame([2, [$theirs, $post]], [self::number(), self::replies()], "$why: taken back");
                db_query('DELETE FROM commentary WHERE commentid>?', true, [$this->firstLine]);
                db_query('DELETE FROM commentary_names');
            }
        }
        // The author locked, and not any more; the post of a reply by one who is; and the post of a reply taken down.
        $post = $this->by('Maren', 'inn', 'A word, @Rowan.');
        $theirs = $this->by('Brannock', 'inn', 'Another\'s.');
        $this->by('Maren', 'inn', 'Ask @Rowan.', $theirs);
        $this->signIn($rowan);
        self::set($maren, ['locked' => 1]);
        self::assertSame([0, []], [self::number(), self::replies()]);
        self::set($maren, ['locked' => 0]);
        self::set($brannock, ['locked' => 1]);
        self::assertSame([1, [$post]], [self::number(), self::replies()]);
        self::set($brannock, ['locked' => 0]);
        self::assertSame([2, [$theirs, $post]], [self::number(), self::replies()]);
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$theirs]);
        self::assertSame([1, [$post]], [self::number(), self::replies()]);
    }

    public function testTheNumberIsCountedAgainWhenANameOrABlockIsNewAndNotForAPlaceThatIsClosedSince(): void
    {
        $this->connect();
        $this->module('publicplaces', static fn (array $places): array => $places + ['rz-quay' => 'The Quay']);
        $post = $this->by('Maren', 'rz-quay', 'At the quay, @Rowan.');
        $closed = $this->by('Maren', 'rz-mill', 'At the mill, @Rowan.');
        self::assertSame([['Rowan' => 'Rowan'], []], [$this->called($post), $this->called($closed)]);
        $this->signIn($this->who['Rowan']);
        self::assertSame([1, 1], [resurrection_replies_new(), $_SESSION['replies_new']['new']]);
        $this->by('Maren', 'inn', 'And here, @Rowan.');
        self::assertSame(2, resurrection_replies_new(), 'a line more is counted at once');
        self::blocks($this->who['Maren'], $this->who['Rowan']);
        self::assertSame(0, resurrection_replies_new());
        db_query('DELETE FROM account_blocks');
        self::assertSame(2, resurrection_replies_new());
        // Staff take one down, which leaves it in the table, and put it back: each time at once.
        $line = db_query("SELECT * FROM commentary WHERE section='inn' AND commentid>?", true, [$this->firstLine])[0];
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$line['commentid']]);
        self::assertSame(1, resurrection_replies_new());
        db_query('INSERT INTO commentary (' . implode(',', array_keys($line)) . ') VALUES (' . implode(',', array_fill(0, count($line), '?')) . ')', true, array_values($line));
        self::assertSame(2, resurrection_replies_new());
        // The module is turned off: what was said there counts no more, and does again once it is on.
        db_query("UPDATE modules SET active=0 WHERE modulename='rznames'");
        $GLOBALS['modulehook_queries'] = $GLOBALS['comsecs'] = [];
        self::assertSame(1, self::number());
        db_query("UPDATE modules SET active=1 WHERE modulename='rznames'");
        $GLOBALS['modulehook_queries'] = $GLOBALS['comsecs'] = [];
        self::assertSame(2, self::number());
    }

    // The list while a name is written.

    /** The chat feed's answer to what is typed after an "@": its body. @return array<string, mixed> */
    private function asked(mixed $typed, int $status = 200): array
    {
        unset($_SESSION['names_asked']);
        $answer = $this->question(['names' => $typed]);
        self::assertSame($status, $answer['status']);
        return $answer['body'];
    }

    /** @param array<string, mixed> $post @return array{status: int, headers: array<string, string>, body: array<string, mixed>} */
    private function question(array $post): array { return resurrection_commentary_feed('POST', [], $post + ['csrf_token' => \Resurrection\Security\Csrf::token($_SESSION)]); }

    private function portrait(string $race): string { return \Resurrection\Ui\Art::portrait($race, $race)['src']; }

    public function testTheListHasWhoseNameBeginsSoTheLastSeenFirst(): void
    {
        $this->connect();
        $ago = static fn (int $minutes): string => date('Y-m-d H:i:s', time() - 60 * $minutes);
        foreach (['Brannock' => 5, 'Brienne' => 2, 'Maren' => 1, 'Rowan' => 9] as $who => $minutes) self::set($this->who[$who], ['laston' => $ago($minutes)]);
        self::set($this->who['Brannock'], ['race' => 'Dwarf']);
        $row = fn (string $race, string $shown, string $name): array => ['name' => $name, 'html' => "<img src='" . $this->portrait($race) . "' alt='' width='200' height='240'><span>$shown</span>"];
        self::assertSame(['names' => [$row('Human', 'Farmgirl Brienne', 'Brienne'), $row('Dwarf', 'Knight Brannock', 'Brannock')], 'words' => ['list' => 'Players', 'count' => '2 players']], $this->asked('Br'));
        $names = fn (string $typed): array => array_column($this->asked($typed)['names'], 'name');
        self::assertSame([['Brannock'], ['Brannock'], ['Brannock'], []], [$names('BRAN'), $names('brannock'), $names('bRa'), $names('brannocks')]);
        self::assertSame('1 player', $this->asked('bran')['words']['count']);
        // The title begins nobody's name, nor does the sign-in name; and the reader isn't in it.
        foreach (['Knig', 'sign', 'signRowanin', 'Corw', 'annock'] as $typed) self::assertSame([], $names($typed), $typed);
        // Nobody whom no name can call: one of two with the same name, whichever of them reads, a locked one, and one whose name has more than letters and digits.
        $twins = [$this->account('signZedA', ['name' => 'Page Zed`0', 'title' => 'Page']), $this->account('signZedB', ['name' => 'Yeoman ZED`0', 'title' => 'Yeoman'])];
        $this->account('signZe', ['name' => 'Page Zealous Zedd`0', 'title' => 'Page']);
        $this->account('signZee', ['name' => "Page Zed'dy`0", 'title' => 'Page']);
        $shut = $this->account('signZeno', ['name' => 'Page Zeno`0', 'title' => 'Page', 'locked' => 1]);
        $never = $this->account('signZelda', ['name' => '`%Page`0 `^Z`@elda`0', 'title' => '`%Page`0', 'laston' => null]);
        $last = $this->account('signZeb', ['name' => 'Page Zeb`0', 'title' => 'Page', 'laston' => $ago(3)]);
        self::assertSame(['Zeb', 'Zelda'], $names('ze'));
        self::assertSame("<span><span class='colLtMagenta'>Page</span> <span class='colLtYellow'>Z</span><span class='colLtGreen'>elda</span></span>", strstr($this->asked('zel')['names'][0]['html'], '<span>'));
        $this->signIn($twins[0]);
        self::assertSame(['Zeb', 'Zelda'], $names('ze'));
        self::set($shut, ['locked' => 0, 'laston' => $ago(0)]);
        self::assertSame(['Zeno', 'Zeb', 'Zelda'], $names('ze'));
        // Six at most, the ones seen last.
        for ($n = 0; $n < 8; $n++) $this->account("signYan$n", ['name' => 'Page Yan' . chr(97 + $n) . '`0', 'title' => 'Page', 'laston' => $ago(20 - $n)]);
        self::assertSame(['Yanh', 'Yang', 'Yanf', 'Yane', 'Yand', 'Yanc'], $names('yan'));
        // Nothing but the name and the row is in an answer.
        self::assertSame([['name', 'html'], ['names', 'words']], [array_keys($this->asked('yan')['names'][0]), array_keys($this->asked('yan'))]);
        self::assertStringNotContainsString('sign', json_encode($this->asked('yan'), JSON_THROW_ON_ERROR));
        self::assertNotContains(null, [$never, $last]);
    }

    public function testWhatTheListRefuses(): void
    {
        $this->connect();
        foreach (['', ' ', 'Br annock', "Br\n", 'Br%', 'B_', "'", '@Br', "\xFF", str_repeat('a', 241), ['Br'], "\u{301}"] as $typed) self::assertSame(['error' => 'Invalid request.'], $this->asked($typed, 400), json_encode($typed, JSON_INVALID_UTF8_SUBSTITUTE) ?: '');
        // Thirty in ten seconds, whatever they ask; then none until the first of them is ten seconds old.
        unset($_SESSION['names_asked']);
        $statuses = [];
        for ($n = 0; $n < 31; $n++) $statuses[] = $this->question(['names' => $n === 3 ? '%' : 'br'])['status'];
        self::assertSame([...array_fill(0, 3, 200), 400, ...array_fill(0, 26, 200), 429], $statuses);
        $refused = $this->question(['names' => 'br']);
        self::assertSame([429, ['error' => 'Too soon.'], true], [$refused['status'], $refused['body'], in_array((int)$refused['headers']['Retry-After'], range(1, 10), true)]);
        self::assertCount(30, $_SESSION['names_asked']);
        $_SESSION['names_asked'][0] -= 10;
        self::assertSame([200, 429], [$this->question(['names' => 'br'])['status'], $this->question(['names' => 'br'])['status']]);
        // Without the token, by a GET, and signed out.
        unset($_SESSION['names_asked']);
        self::assertSame([403, 400, 405], [resurrection_commentary_feed('POST', [], ['names' => 'br', 'csrf_token' => str_repeat('0', 64)])['status'], resurrection_commentary_feed('GET', ['names' => 'br'])['status'], resurrection_commentary_feed('PUT', ['names' => 'br'])['status']]);
        $GLOBALS['session']['loggedin'] = false;
        self::assertSame(403, $this->question(['names' => 'br'])['status']);
        self::assertArrayNotHasKey('names_asked', $_SESSION);
    }
}
