<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 39: The Crier's Board (modules/criersboard.php), Jim Lunsford's notice board, on the installed test
 * database; and maintenance task 40's follows, replies page and limit. It runs after FreshInstallTest, which installs the module inactive, and after ModuleCertificationTest, which
 * runs every bundled module's lifecycle; it turns the board on for each test and leaves it off, its tables empty and its
 * settings as they were, so UpgradeTest finds the installed rows. What the PHP CLI cannot show (the pages, the 429's
 * Retry-After, the kept text and a replayed POST) is tests/tooling/test_criersboard_http.py's.
 */
final class ModuleCriersBoardTest extends TestCase
{
    private const string PASSWORD = 'Synthetic crier password';
    /** @var list<int> accounts made by a test, removed after it */
    private array $made = [];
    /** @var list<int> clans made by a test, removed after it */
    private array $clans = [];
    /** @var list<array<string, mixed>> */
    private array $settings = [];
    /** @var array<string, string|null> game settings a test changes, as they were */
    private array $game = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','settings','commentary','player_mutation','charcleanup','censor','tabledescriptor'] as $library) require_once 'lib/' . $library . '.php';
        require_once 'lib/module_manager.php';
        require_once 'lib/installer/bundled_modules.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $rows = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin']);
        $user = $rows[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['superuser'] = SU_MANAGE_MODULES;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'runmodule.php?module=criersboard';
        $_SERVER['REQUEST_URI'] = 'runmodule.php?module=criersboard';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        $GLOBALS['resline'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial'=>[], 'unblockpartial'=>[], 'blockfull'=>[], 'unblockfull'=>[]];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token'=>Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        self::assertSame([], db_query('SELECT noticeid FROM criersboard'), 'Fixture invalid: the board holds notices.');
        self::assertSame([], self::follows(), 'Fixture invalid: the board holds follows.');
        self::assertSame([], self::pins(), 'Fixture invalid: the board holds pin times.');
        $this->settings = db_query("SELECT setting,value FROM module_settings WHERE modulename='criersboard' ORDER BY setting");
        self::assertSame('0', (string)db_query("SELECT active FROM modules WHERE modulename='criersboard'")[0]['active'], 'Fixture invalid: the board is on.');
        self::assertTrue(activate_module('criersboard'));
        self::assertTrue(injectmodule('criersboard'));
    }

    protected function tearDown(): void
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        if ($connection->inTransaction()) $connection->rollBack();
        criersboard_tables();
        db_query('DELETE FROM criersboard');
        db_query('DELETE FROM criersboard_follows');
        db_query('DELETE FROM criersboard_pins');
        db_query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'");
        $GLOBALS['module_prefs'] = [];
        db_query("DELETE FROM module_settings WHERE modulename='criersboard'");
        foreach ($this->settings as $row) db_query("INSERT INTO module_settings (modulename,setting,value) VALUES ('criersboard',?,?)", true, [$row['setting'], $row['value']]);
        foreach ($this->game as $setting => $value) {
            if ($value === null) db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            else db_query('REPLACE INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        }
        foreach ($this->made as $id) {
            db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        foreach ($this->clans as $id) db_query('DELETE FROM clans WHERE clanid=?', true, [$id]);
        $GLOBALS['settings'] = null;
        $GLOBALS['module_settings'] = [];
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        $_GET = []; $_POST = [];
    }

    /** A new account; removed in tearDown(). */
    private function account(string $login, array $fields = []): int
    {
        $values = $fields + ['login' => $login, 'name' => 'Farmboy ' . $login, 'password' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'laston' => date('Y-m-d H:i:s'), 'regdate' => date('Y-m-d H:i:s'), 'restorepage' => 'village.php', 'badguy' => '', 'companions' => 'a:0:{}',
            'allowednavs' => 'a:0:{}', 'specialmisc' => '', 'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '',
            'emailaddress' => '', 'emailverified' => '', 'emailvalidation' => '', 'race' => 'Human', 'level' => 5];
        db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')',
            true, array_values($values));
        $id = (int)db_insert_id();
        $this->made[] = $id;
        return $id;
    }

    /** $id signed in, at $level with $kills dragon kills and $superuser's flags, as the database holds it. */
    private static function signIn(int $id, int $level = 5, int $kills = 0, int $superuser = 0): void
    {
        db_query('UPDATE accounts SET level=?, dragonkills=?, superuser=? WHERE acctid=?', true, [$level, $kills, $superuser, $id]);
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $GLOBALS['session']['user'] = $user;
        $GLOBALS['session']['loggedin'] = true;
    }

    /** The module manager signed in again (FixtureAdmin's flag), to turn the board on or off. */
    private static function manager(): void
    {
        $GLOBALS['session']['loggedin'] = true;
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['superuser'] = SU_MANAGE_MODULES;
    }

    /** A game setting changed for one test, put back in tearDown(). */
    private function game(string $setting, string $value): void
    {
        if (!array_key_exists($setting, $this->game)) {
            $rows = db_query('SELECT value FROM settings WHERE setting=?', true, [$setting]);
            $this->game[$setting] = $rows === [] ? null : (string)$rows[0]['value'];
        }
        db_query('REPLACE INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        $GLOBALS['settings'] = null;
    }

    /** A row on the board, put there as the board stores one, $ago seconds old. */
    private static function row(int $author, int $parent, string $text, int $ago = 0): int
    {
        db_query('INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,?,?,?)', true, [$author, $parent, $text, date('Y-m-d H:i:s', time() - $ago)]);
        return (int)db_insert_id();
    }

    /** @return list<array<string, mixed>> the board's rows, in id order */
    private static function board(): array
    {
        return db_query('SELECT noticeid,author,parent,notice FROM criersboard ORDER BY noticeid');
    }

    /** @return list<array{0: int, 1: int}> every follow, [follower, followed], in order */
    private static function follows(): array
    {
        return array_map(static fn (array $r): array => [(int)$r['follower'], (int)$r['followed']], db_query('SELECT follower,followed FROM criersboard_follows ORDER BY follower,followed'));
    }

    /** A follow, put there as the board stores one. */
    private static function followed(int $follower, int ...$followed): void
    {
        foreach ($followed as $id) db_query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,NOW())', true, [$follower, $id]);
    }

    /** @return list<int> the author of every pin time, in id order */
    private static function pins(): array
    {
        return array_map(static fn (array $r): int => (int)$r['author'], db_query('SELECT author FROM criersboard_pins ORDER BY pinid'));
    }

    /** A pin time $ago seconds old. */
    private static function pinned(int $author, int $ago): void
    {
        db_query('INSERT INTO criersboard_pins (author,pindate) VALUES (?,?)', true, [$author, date('Y-m-d H:i:s', time() - $ago)]);
    }

    /** What $draw prints. */
    private static function shown(\Closure $draw): string
    {
        $GLOBALS['output'] = '';
        $draw();
        return $GLOBALS['output'];
    }

    /** The Following page as the signed-in player sees it. */
    private static function followingPage(int $page = 1, int $players = 1): string
    {
        return self::shown(static fn () => criersboard_following(null, '', $page, $players, criersboard_settings()));
    }

    /** The page as the game would keep it: each private part replaced by the note. */
    private static function keptCopy(string $page): string
    {
        // The game keeps the note in a part's place only when it registered a secret, and it skips an empty one
        // (resurrection_secret_register()). So an empty private part would stay as its two bare markers, which the
        // replacement below would hide: no page may hold one.
        self::assertStringNotContainsString(RESURRECTION_SECRET_OPEN . RESURRECTION_SECRET_CLOSE, $page, 'an empty private part');
        return (string)preg_replace('/' . preg_quote(RESURRECTION_SECRET_OPEN, '/') . '.*?' . preg_quote(RESURRECTION_SECRET_CLOSE, '/') . '/s', RESURRECTION_SECRET_NOTE, $page);
    }

    /** $work's refusal: its status and message. */
    private static function refused(\Closure $work): array
    {
        try {
            $work();
        } catch (\DomainException $error) {
            return [$error->getCode(), $error->getMessage()];
        }
        self::fail('Not refused.');
    }

    public function testHeaderInfoSettingsHooksAndItsPlaceInTheBundle(): void
    {
        // Jim's decision 2: the header, word for word, gallery's with the module's name.
        $lines = explode("\n", (string)file_get_contents('modules/criersboard.php'));
        self::assertSame(['<?php', "// The Crier's Board, a module for Legend of the Green Dragon: Resurrection.", '// Copyright (c) 2026 Jim Lunsford.', '// A Phoenix 2:33 LLC Project.', '//',
            '// You may use, change and share this module under either of these licenses, as you choose:',
            '// - the GNU Affero General Public License, version 3 or (at your option) any later version, with the additional permission below; or',
            '// - Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of Legend of the Green Dragon 1.1.2.', '//',
            '// Additional permission under GNU AGPL version 3 section 7: If you modify this module, or any covered work, by combining it with Legend of the Green Dragon 1.1.2 or a work based on it, such as Legend of the Green Dragon: Resurrection (or a modified version of either), containing parts covered by the terms of Creative Commons Attribution-NonCommercial-ShareAlike 2.0, Jim Lunsford grants you additional permission to convey the resulting work and to run it so that users interact with it over a network.'],
            array_slice($lines, 0, 10));
        $info = criersboard_getmoduleinfo();
        self::assertSame(["The Crier's Board", 'Jim Lunsford', '1.0', 'Village'], [$info['name'], $info['author'], $info['version'], $info['category']]);
        self::assertSame('1.0', resurrection_bundled_module_versions()['criersboard']);
        self::assertContains('criersboard', resurrection_bundled_modules());
        self::assertNotContains('criersboard', resurrection_recommended_modules());
        self::assertSame('criersboard', RESURRECTION_MODULE_UNINSTALL_STEPS['criersboard']);
        self::assertSame(['bioend', 'delete_character', 'newday-runonce', 'scene', 'village'], array_column(db_query("SELECT location FROM module_hooks WHERE modulename='criersboard' ORDER BY location"), 'location'));
        self::assertSame([], db_query("SELECT event_type FROM module_event_hooks WHERE modulename='criersboard'"));
        // The three declared settings at their defaults (ModuleCertificationTest's lifecycle round trip, which runs
        // before this file, leaves its own marker setting, certification-preserved, on every module).
        $declared = array_column($this->settings, 'value', 'setting');
        unset($declared['certification-preserved']);
        self::assertSame(['postlevel' => '5', 'postlimit' => '5', 'postwindow' => '600'], $declared);
        self::assertSame(['postlevel' => 5, 'postlimit' => 5, 'postwindow' => 600], criersboard_settings());
        // Bounded as gallery's: a value outside its declaration closes the board, never a bigger or smaller one read.
        foreach (['postlevel' => ['1', '15'], 'postlimit' => ['1', '100'], 'postwindow' => ['60', '86400']] as $setting => $good) {
            foreach ($good as $value) {
                set_module_setting($setting, $value, 'criersboard');
                self::assertSame((int)$value, criersboard_settings()[$setting], "$setting $value");
            }
            foreach (['0', '-1', 'x', '1.5', (string)((int)$good[1] + 1)] as $value) {
                set_module_setting($setting, $value, 'criersboard');
                try { criersboard_settings(); self::fail("$setting $value was read."); }
                catch (\DomainException $error) { self::assertSame('Invalid board settings.', $error->getMessage(), "$setting $value"); }
            }
            set_module_setting($setting, ['postlevel' => '5', 'postlimit' => '5', 'postwindow' => '600'][$setting], 'criersboard');
        }
        self::assertSame(['postlevel' => 5, 'postlimit' => 5, 'postwindow' => 600], criersboard_settings());
        // The table: one row a notice or a reply, sized for 280 characters, indexed for each query.
        // Since maintenance task 40 the follows and the pins too, each with its own index for each query.
        // An integer column's display width is left out: MariaDB reports int(11), MySQL 8.4 drops display widths and
        // reports int. The type, its signedness and its size are compared exactly on every server.
        foreach ([
            'criersboard' => [['noticeid' => 'int unsigned', 'author' => 'int unsigned', 'parent' => 'int unsigned', 'notice' => 'varchar(280)', 'postdate' => 'datetime'],
                ['PRIMARY' => ['noticeid'], 'author' => ['author', 'postdate'], 'notices' => ['author', 'parent', 'postdate'], 'recent' => ['parent', 'postdate']]],
            'criersboard_follows' => [['follower' => 'int unsigned', 'followed' => 'int unsigned', 'followdate' => 'datetime'],
                ['PRIMARY' => ['follower', 'followed'], 'followed' => ['followed', 'follower']]],
            'criersboard_pins' => [['pinid' => 'int unsigned', 'author' => 'int unsigned', 'pindate' => 'datetime'],
                ['PRIMARY' => ['pinid'], 'author' => ['author', 'pindate']]],
        ] as $table => [$wanted, $keys]) {
            $columns = array_map(static fn (string $type): string => (string)preg_replace('/\A(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type),
                array_column(db_query('SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', true, [$table]), 't', 'c'));
            self::assertSame($wanted, $columns, $table);
            $indexes = [];
            foreach (db_query('SELECT INDEX_NAME AS i, COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME, SEQ_IN_INDEX', true, [$table]) as $row) $indexes[$row['i']][] = $row['c'];
            ksort($indexes, SORT_STRING);
            self::assertSame($keys, $indexes, $table);
        }
        // A call on tables that already match makes none and changes none, inside a transaction too (step 0014).
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        self::assertSame([], criersboard_tables());
        self::assertTrue($connection->inTransaction());
        $connection->rollBack();
        self::assertStringNotContainsString('serialize', (string)file_get_contents('modules/criersboard.php'));
    }

    public function testFromTheLevelOrWithADragonKillNoticesAndRepliesAlike(): void
    {
        $a = $this->account('CrierLevel');
        $b = $this->account('CrierOther');
        $notice = self::row($b, 0, 'Lost: one goat.');
        self::assertTrue(criersboard_may_post(['level' => 5, 'dragonkills' => 0], 5));
        self::assertFalse(criersboard_may_post(['level' => 4, 'dragonkills' => 0], 5));
        self::assertTrue(criersboard_may_post(['level' => 1, 'dragonkills' => 1], 5));
        self::assertTrue(criersboard_may_post(['level' => 1, 'dragonkills' => 0], 1));
        self::assertFalse(criersboard_may_post(['level' => 14, 'dragonkills' => 0], 15));
        // Below the level: refused, 403, in plain words, and nothing pinned.
        self::signIn($a, 4);
        $before = self::board();
        self::assertSame([403, 'Your notice was not pinned: you can pin a notice or a reply from level 5, or with a dragon kill. Nothing was changed.'],
            self::refused(static fn () => criersboard_pin(0, 'Hello')));
        self::assertSame([403, 'Your reply was not pinned: you can pin a notice or a reply from level 5, or with a dragon kill. Nothing was changed.'],
            self::refused(static fn () => criersboard_pin($notice, 'Hello')));
        self::assertSame($before, self::board());
        // The board reads all the same, and says from which level.
        $GLOBALS['output'] = '';
        criersboard_board(null, 1, 1, criersboard_settings());
        self::assertStringContainsString('You can pin a notice from level 5, or with a dragon kill.', $GLOBALS['output']);
        self::assertStringContainsString('Lost: one goat.', $GLOBALS['output']);
        self::assertStringNotContainsString("name='text'", $GLOBALS['output'], 'no box below the level');
        // At the level, and with a dragon kill at level 1: pinned.
        self::signIn($a, 5);
        self::assertSame('pinned', criersboard_pin(0, 'At five')['result']);
        self::signIn($a, 1, 1);
        self::assertSame('pinned', criersboard_pin($notice, 'With a kill')['result']);
        // The setting moves the level.
        set_module_setting('postlevel', '15', 'criersboard');
        self::signIn($a, 14);
        self::assertSame(403, self::refused(static fn () => criersboard_pin(0, 'Hello'))[0]);
        self::signIn($a, 15);
        self::assertSame('pinned', criersboard_pin(0, 'At fifteen')['result']);
        self::assertSame([[$a, 0, 'At five'], [$a, $notice, 'With a kill'], [$a, 0, 'At fifteen']],
            array_map(static fn (array $r): array => [(int)$r['author'], (int)$r['parent'], $r['notice']], array_slice(self::board(), 1)));
        // A board that is off pins nothing.
        $user = $GLOBALS['session']['user'];
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        $GLOBALS['session']['user'] = $user;
        try {
            try { criersboard_pin(0, 'Off'); self::fail('Pinned while off.'); }
            catch (\DomainException $error) { self::assertSame('The board is closed.', $error->getMessage()); }
        } finally { self::manager(); self::assertTrue(activate_module('criersboard')); }
        self::assertCount(4, self::board());
    }

    public function testTheLimitItsWindowAndTheModerator(): void
    {
        $a = $this->account('CrierLimit');
        self::signIn($a);
        $settings = criersboard_settings();
        // Five notices and replies together in ten minutes; the sixth waits, and is not pinned.
        $first = criersboard_pin(0, 'One')['id'];
        foreach (['Two', 'Three'] as $text) self::assertSame('pinned', criersboard_pin(0, $text)['result']);
        foreach (['Four', 'Five'] as $text) self::assertSame('pinned', criersboard_pin($first, $text)['result']);
        $before = self::board();
        $limited = criersboard_pin(0, 'Six');
        self::assertSame('limited', $limited['result']);
        self::assertGreaterThan(590, $limited['wait']);
        self::assertLessThanOrEqual(600, $limited['wait']);
        self::assertSame('limited', criersboard_pin($first, 'Six')['result'], 'a reply counts the same');
        self::assertSame($before, self::board(), 'nothing pinned');
        self::assertSame('Your notice was not pinned: you can pin 5 notices and replies in 10 minutes. Try again in 10 minutes. Nothing was changed.',
            criersboard_limited_message('notice', $limited['wait'], $settings));
        self::assertSame('Your reply was not pinned: you can pin 1 notice or reply in 90 seconds. Try again in 1 second. Nothing was changed.',
            criersboard_limited_message('reply', 1, ['postlevel' => 5, 'postlimit' => 1, 'postwindow' => 90]));
        // The window: the oldest moved past it frees one place, and only one.
        db_query('UPDATE criersboard_pins SET pindate=? WHERE author=? ORDER BY pinid LIMIT 1', true, [date('Y-m-d H:i:s', time() - 601), $a]);
        self::assertSame(0, criersboard_wait($a, 0, $settings));
        self::assertSame('pinned', criersboard_pin(0, 'Six')['result']);
        self::assertSame('limited', criersboard_pin(0, 'Seven')['result']);
        // The settings move the limit and the window.
        set_module_setting('postlimit', '7', 'criersboard');
        self::assertSame('pinned', criersboard_pin(0, 'Seven')['result']);
        set_module_setting('postwindow', '60', 'criersboard');
        db_query('UPDATE criersboard_pins SET pindate=? WHERE author=?', true, [date('Y-m-d H:i:s', time() - 61), $a]);
        self::assertSame(0, criersboard_wait($a, 0, criersboard_settings()));
        // A moderator (SU_EDIT_COMMENTS) never waits, as resurrection_comment_wait() exempts them; another flag does.
        set_module_setting('postlimit', '1', 'criersboard');
        set_module_setting('postwindow', '600', 'criersboard');
        self::signIn($a, 5, 0, SU_EDIT_COMMENTS);
        foreach (['M1', 'M2', 'M3'] as $text) self::assertSame('pinned', criersboard_pin(0, $text)['result']);
        self::assertSame(0, criersboard_wait($a, SU_EDIT_COMMENTS, criersboard_settings()));
        self::signIn($a, 5, 0, SU_EDIT_USERS);
        self::assertSame('limited', criersboard_pin(0, 'U1')['result']);
        // The count is the board's own: chat comments do not count against it.
        $b = $this->account('CrierChatter');
        db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('village',?,'chat',NOW()),('village',?,'chat',NOW())", true, [$b, $b]);
        try {
            self::signIn($b);
            self::assertSame('pinned', criersboard_pin(0, 'Chat does not count')['result']);
        } finally {
            db_query('DELETE FROM commentary WHERE author=?', true, [$b]);
        }
    }

    public function testTwoHundredEightyCharactersTheWordFilterAndTheColourCap(): void
    {
        // 280 as typed, colour codes included, counted as the chat counts them (in characters, not bytes); the 281st refused.
        self::assertSame(str_repeat('a', 278) . '`2', criersboard_clean('notice', str_repeat('a', 278) . '`2'));
        self::assertSame(str_repeat('雪', 280), criersboard_clean('notice', str_repeat('雪', 280)));
        foreach ([str_repeat('a', 281), str_repeat('a', 279) . '`2', str_repeat('雪', 281)] as $long) {
            self::assertSame([400, 'Your notice was not pinned: it is longer than 280 characters. Nothing was changed.'],
                self::refused(static fn () => criersboard_clean('notice', $long)));
        }
        self::assertSame([400, 'Your reply was not pinned: it is longer than 280 characters. Nothing was changed.'],
            self::refused(static fn () => criersboard_clean('reply', str_repeat('b', 281))));
        foreach (['', '   ', '`2`@', "`n"] as $empty) {
            self::assertSame([400, 'Your notice was not pinned: it is empty. Nothing was changed.'], self::refused(static fn () => criersboard_clean('notice', $empty)), json_encode($empty));
        }
        foreach (["one\ntwo", "tab\there", "nul\0here"] as $control) {
            self::assertSame([400, 'Your notice was not pinned: it cannot hold line breaks or control characters. Nothing was changed.'],
                self::refused(static fn () => criersboard_clean('notice', $control)));
        }
        self::assertSame([400, 'Your notice was not pinned: it is not valid text. Nothing was changed.'], self::refused(static fn () => criersboard_clean('notice', "bad \xff byte")));
        // Trimmed, and the chat's `n taken out.
        self::assertSame('Hear ye', criersboard_clean('notice', '  Hear`n ye  '));
        // The word filter, as the chat's: on, a nasty word is masked; off, it is kept.
        $nasty = 'What the shit is this';
        $this->game('soap', '1');
        self::assertNotSame($nasty, soap($nasty));
        self::assertSame(soap($nasty), criersboard_clean('notice', $nasty));
        $this->game('soap', '0');
        self::assertSame($nasty, criersboard_clean('notice', $nasty));
        // The colour cap, as the chat's (injectcommentary(), lib/commentary.php): from the maxcolors-th code on, the codes
        // are taken out, so a cap of 3 keeps two.
        $this->game('maxcolors', '3');
        self::assertSame('`1a`2bcde', criersboard_clean('notice', '`1a`2b`3c`4d`5e'));
        $this->game('maxcolors', '10');
        self::assertSame('`1a`2b`3c`4d`5e', criersboard_clean('notice', '`1a`2b`3c`4d`5e'));
        // What a player pins is what clean() gives, through the pin.
        $a = $this->account('CrierText');
        self::signIn($a);
        $this->game('maxcolors', '3');
        criersboard_pin(0, criersboard_clean('notice', '`1x`2y`3z'));
        self::assertSame('`1x`2yz', self::board()[0]['notice']);
    }

    public function testEveryPlayerValueIsEscapedAndNothingBecomesALink(): void
    {
        $hostile = "<script>alert(1)</script> \"q\" 'a' & `b `#bold https://evil.example/x";
        db_query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,'','',0,0,'')", true, ['Crier <b>Clan</b>', '<s>&']);
        $clan = (int)db_insert_id();
        $this->clans[] = $clan;
        $a = $this->account('CrierEscape', ['name' => '`2<script>x</script> "Q" & \'s', 'clanid' => $clan, 'clanrank' => CLAN_MEMBER]);
        $b = $this->account('CrierEscapeTwo', ['name' => "<img src=x onerror=alert(2)>"]);
        $notice = self::row($a, 0, $hostile);
        self::row($b, $notice, $hostile . ' reply');
        self::signIn($b);
        $GLOBALS['output'] = '';
        criersboard_board(null, 1, 1, criersboard_settings());
        $page = $GLOBALS['output'];
        self::assertStringNotContainsString('<script', $page);
        self::assertStringNotContainsString('<img src=x', $page);
        self::assertStringNotContainsString('<s>', $page);
        self::assertStringNotContainsString('<b>', $page);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page);
        self::assertStringContainsString('&lt;img src=x onerror=alert(2)&gt;', $page);
        self::assertStringContainsString('&lt;s&gt;&amp;', $page, 'the clan tag');
        self::assertStringContainsString('&lt;/script&gt; &quot;q&quot; \'a\' &amp; &#96;b ', $page, 'quotes, the ampersand and a backtick that is no colour code, as text');
        self::assertStringNotContainsString('`#', $page, 'a colour code is never shown as typed');
        self::assertStringNotContainsString('href="https://evil', $page);
        self::assertStringNotContainsString("href='https://evil", $page);
        self::assertSame(1, preg_match_all('/<a [^>]*href=[\'"]https:/', $page), 'the one outside link is Bonumark Stream\'s');
        self::assertStringContainsString("<a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a>", $page);
        // Every row is the chat's (resurrection_comment_row(), its board form): no emote, verb or game line on the board.
        foreach ([':waves', '::waves', '/me waves', '/game says'] as $text) {
            $GLOBALS['output'] = '';
            $id = self::row($a, 0, $text);
            criersboard_list(criersboard_notices($a, 1, 1)['rows'], false, false, 'x');
            self::assertStringContainsString("<div class='rz-comment-text'>", $GLOBALS['output'], $text);
            self::assertStringNotContainsString('rz-comment-action', $GLOBALS['output'], $text);
            self::assertStringNotContainsString('rz-comment-game', $GLOBALS['output'], $text);
            self::assertStringNotContainsString('rz-comment-new', $GLOBALS['output'], $text);
            db_query('DELETE FROM criersboard WHERE noticeid=?', true, [$id]);
        }
    }

    public function testRepliesOneLevelDeepFiftyAtMostOldestFirst(): void
    {
        $a = $this->account('CrierReply');
        $b = $this->account('CrierReplyTwo');
        $notice = self::row($a, 0, 'Notice');
        self::signIn($b, 5, 0, SU_EDIT_COMMENTS);
        $reply = criersboard_pin($notice, 'First reply')['id'];
        // A reply to a reply, and to a notice not there: refused, nothing pinned.
        $before = self::board();
        self::assertSame([409, 'Your reply was not pinned: you can reply to a notice, not to a reply. Nothing was changed.'], self::refused(static fn () => criersboard_pin($reply, 'Deeper')));
        self::assertSame([404, 'Your reply was not pinned: that notice is not on the board. Nothing was changed.'], self::refused(static fn () => criersboard_pin($reply + 1000, 'Nowhere')));
        self::assertSame($before, self::board());
        // Fifty replies, then the fifty-first refused in plain words.
        for ($n = 2; $n <= 49; $n++) self::row($a, $notice, "Reply $n", 100 - $n);
        self::assertSame('pinned', criersboard_pin($notice, 'Reply 50')['result']);
        $before = self::board();
        self::assertSame([409, 'Your reply was not pinned: that notice already has 50 replies, the most it can hold. Nothing was changed.'], self::refused(static fn () => criersboard_pin($notice, 'Reply 51')));
        self::assertSame($before, self::board());
        // Oldest first, all fifty, under the notice.
        $replies = criersboard_replies([$notice])[$notice];
        self::assertSame([...array_map(static fn (int $n): string => "Reply $n", range(2, 49)), 'First reply', 'Reply 50'], array_column($replies, 'comment'));
        // Deleting a reply leaves the notice; deleting the notice takes its replies.
        self::assertSame('reply', criersboard_delete($reply));
        self::assertCount(49, criersboard_replies([$notice])[$notice]);
        self::signIn($a);
        $other = self::row($b, 0, 'Another notice');
        $kept = self::row($a, $other, 'Kept reply');
        self::assertSame('notice', criersboard_delete($notice));
        self::assertSame([[$other, 0], [$kept, $other]], array_map(static fn (array $r): array => [(int)$r['noticeid'], (int)$r['parent']], self::board()));
    }

    public function testDeletingSomeoneElsesOrOneNotThereIsRefusedAndChangesNothing(): void
    {
        $a = $this->account('CrierOwner');
        $b = $this->account('CrierStranger');
        $notice = self::row($a, 0, 'Mine');
        $reply = self::row($a, $notice, 'Mine too');
        self::signIn($b, 15, 3, SU_EDIT_COMMENTS);
        $before = self::board();
        self::assertSame([403, 'That was not deleted: it is not yours. Nothing was changed.'], self::refused(static fn () => criersboard_delete($notice)));
        self::assertSame([403, 'That was not deleted: it is not yours. Nothing was changed.'], self::refused(static fn () => criersboard_delete($reply)));
        self::assertSame([404, 'That was not deleted: it is not on the board. Nothing was changed.'], self::refused(static fn () => criersboard_delete($reply + 1000)));
        self::assertSame($before, self::board());
        // Deleted once, the second time it is not there.
        self::signIn($a);
        self::assertSame('reply', criersboard_delete($reply));
        self::assertSame([404, 'That was not deleted: it is not on the board. Nothing was changed.'], self::refused(static fn () => criersboard_delete($reply)));
        // The board's own Delete is only on the player's own rows.
        self::row($b, $notice, 'Theirs');
        $GLOBALS['output'] = '';
        criersboard_list(criersboard_notices(null, 1, 25)['rows'], true, true, 'r');
        self::assertSame(1, substr_count($GLOBALS['output'], "aria-label='Delete your notice'"));
        self::assertSame(0, substr_count($GLOBALS['output'], "aria-label='Delete your reply'"));
        self::assertStringContainsString('name="action_token"', $GLOBALS['output']);
        self::assertStringContainsString("method='POST'", $GLOBALS['output']);
    }

    public function testRecentAndAPlayersNoticesNewestFirstTwentyFiveToAPage(): void
    {
        $a = $this->account('CrierPager');
        $b = $this->account('CrierPagerTwo');
        $locked = $this->account('CrierLocked', ['locked' => 1]);
        $ids = [];
        for ($n = 1; $n <= 27; $n++) $ids[$n] = self::row($n % 2 ? $a : $b, 0, "Notice $n", 1000 - $n);
        self::row($locked, 0, 'From a locked account');
        self::row($a, $ids[27], 'A reply, not a notice');
        $texts = static fn (array $list): array => array_column($list['rows'], 'comment');
        $page = criersboard_notices(null, 1, 25);
        self::assertSame([27, 1, 2], [$page['total'], $page['page'], $page['pages']]);
        self::assertSame(array_map(static fn (int $n): string => "Notice $n", range(27, 3)), $texts($page));
        $page = criersboard_notices(null, 2, 25);
        self::assertSame(['Notice 2', 'Notice 1'], $texts($page));
        self::assertSame(['Notice 2', 'Notice 1'], $texts(criersboard_notices(null, 99, 25)), 'a page past the last shows the last');
        self::assertSame(2, criersboard_notices(null, 99, 25)['page']);
        // One player's: theirs only, newest first.
        $mine = criersboard_notices($a, 1, 25);
        self::assertSame(14, $mine['total']);
        self::assertSame(array_map(static fn (int $n): string => "Notice $n", range(27, 1, 2)), $texts($mine));
        self::assertSame(0, criersboard_notices($locked, 1, 25)['total'], 'a locked account\'s notices are not shown');
        // The board's pages: Older and Newer, each a link while there is a page that way.
        self::signIn($a);
        $GLOBALS['output'] = '';
        criersboard_board(null, 1, 1, criersboard_settings());
        $out = $GLOBALS['output'];
        self::assertStringContainsString("<a class='button' href='runmodule.php?module=criersboard&amp;page=2'>Older</a><span class='button rz-pager-off' aria-disabled='true'>Newer</span>", $out);
        self::assertLessThan(strpos($out, 'Your notices'), strpos($out, 'Notice 27'));
        self::assertSame(2, substr_count($out, "<h3 class='rz-bios-heading'>"));
        $GLOBALS['output'] = '';
        criersboard_board(null, 2, 1, criersboard_settings());
        self::assertStringContainsString("<span class='button rz-pager-off' aria-disabled='true'>Older</span><a class='button' href='runmodule.php?module=criersboard'>Newer</a>", $GLOBALS['output']);
    }

    public function testTheBioFootIsShownToASignedInPlayerOnly(): void
    {
        $a = $this->account('CrierBio');
        $b = $this->account('CrierReader');
        for ($n = 1; $n <= 12; $n++) $last = self::row($a, 0, "Bio notice $n", 100 - $n);
        self::row($b, $last, 'A reply on the bio');
        self::signIn($b);
        $GLOBALS['output'] = '';
        criersboard_dohook('bioend', ['acctid' => $a, 'name' => 'Farmboy CrierBio']);
        $out = $GLOBALS['output'];
        self::assertStringContainsString("<h3 class='rz-bios-heading'>Notices on the Crier&#039;s Board</h3>", $out);
        self::assertSame(10, substr_count($out, 'Bio notice '));
        self::assertStringContainsString('Bio notice 12', $out);
        self::assertStringNotContainsString('Bio notice 2<', $out);
        self::assertStringContainsString('A reply on the bio', $out);
        self::assertStringContainsString("href='runmodule.php?module=criersboard&amp;op=notices&amp;id=$a'>All of Farmboy CrierBio&#039;s notices (12)</a>", $out);
        self::assertStringNotContainsString("name='text'", $out, 'the bio only reads');
        self::assertStringNotContainsString('Delete', $out);
        // Signed out: nothing at all.
        $GLOBALS['session']['user']['loggedin'] = false;
        $GLOBALS['output'] = '';
        criersboard_dohook('bioend', ['acctid' => $a, 'name' => 'Farmboy CrierBio']);
        self::assertSame('', $GLOBALS['output']);
        // A player with no notices: the heading, the counts and Follow (maintenance task 40), and no list.
        self::signIn($a);
        $GLOBALS['output'] = '';
        criersboard_dohook('bioend', ['acctid' => $b, 'name' => 'x']);
        self::assertStringContainsString("<h3 class='rz-bios-heading'>Notices on the Crier&#039;s Board</h3>\n<p>Following 0, Followers 0</p>", $GLOBALS['output']);
        self::assertStringContainsString(">Follow</button>", $GLOBALS['output']);
        self::assertStringNotContainsString("rz-comments", $GLOBALS['output'], 'their reply is not a notice of theirs');
        self::assertStringNotContainsString('op=notices', $GLOBALS['output']);
        // An account that is not there: nothing.
        self::assertSame('', self::shown(static fn () => criersboard_bio($b + 100000, 'x')));
    }

    public function testADeletedCharactersNoticesAndRepliesGoWithItAndStayOnARollback(): void
    {
        $a = $this->account('CrierGone');
        $b = $this->account('CrierStays');
        $theirs = self::row($a, 0, 'Their notice');
        self::row($b, $theirs, 'A reply on their notice');
        $mine = self::row($b, 0, 'A notice that stays');
        self::row($a, $mine, 'Their reply on it');
        self::row($b, $mine, 'A reply that stays');
        $c = $this->account('CrierWitness');
        self::followed($a, $b, $c);
        self::followed($b, $a, $c);
        self::followed($c, $a);
        foreach ([$a, $b, $a] as $author) self::pinned($author, 30);
        $follows = self::follows();
        $before = self::board();
        $connection = $GLOBALS['dbinfo']['connection'];
        // Rolled back: everything kept, the account too.
        $connection->beginTransaction();
        resurrection_char_delete($a, CHAR_DELETE_MANUAL);
        self::assertSame([[$mine, 'A notice that stays'], [$mine + 2, 'A reply that stays']], array_map(static fn (array $r): array => [(int)$r['noticeid'], $r['notice']], self::board()));
        self::assertSame([[$b, $c]], self::follows(), 'their follows go both ways');
        self::assertSame([$b], self::pins());
        $connection->rollBack();
        self::assertSame($before, self::board());
        self::assertSame($follows, self::follows());
        self::assertSame([$a, $b, $a], self::pins());
        self::assertCount(1, db_query('SELECT acctid FROM accounts WHERE acctid=?', true, [$a]));
        // Committed: their notices with every reply on them, and their replies on others' notices, gone.
        $connection->beginTransaction();
        resurrection_char_delete($a, CHAR_DELETE_MANUAL);
        $connection->commit();
        self::assertSame([[$mine, 0, 'A notice that stays'], [$mine + 2, $mine, 'A reply that stays']],
            array_map(static fn (array $r): array => [(int)$r['noticeid'], (int)$r['parent'], $r['notice']], self::board()));
        self::assertSame([[$b, $c]], self::follows());
        self::assertSame([$b], self::pins());
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE acctid=?', true, [$a]));
    }

    public function testTheDailyHookTakesTheRowsOfACharacterDeletedWhileTheBoardWasOff(): void
    {
        // Jim's decision: a deleted character's board goes with them. Deleted while the board is off, the delete_character
        // hook does not run, so their rows stay (and are never shown); the newday-runonce hook, once a game day, takes
        // them: their notices with every reply on them, and their replies on others' notices. Nobody else's row changes,
        // a locked account's included.
        self::assertSame(['newday-runonce'], array_column(db_query("SELECT location FROM module_hooks WHERE modulename='criersboard' AND location='newday-runonce'"), 'location'));
        $gone = $this->account('CrierGoneOff');
        $stays = $this->account('CrierStaysOn');
        $locked = $this->account('CrierLocked', ['locked' => 1]);
        $theirs = self::row($gone, 0, 'Their notice');
        self::row($stays, $theirs, 'A reply on their notice');
        $mine = self::row($stays, 0, 'A notice that stays');
        self::row($gone, $mine, 'Their reply on it');
        self::row($stays, $mine, 'A reply that stays');
        $held = self::row($locked, 0, 'A locked account\'s notice');
        self::row($stays, $held, 'A reply on it');
        $kept = [[$mine, 0, 'A notice that stays'], [$mine + 2, $mine, 'A reply that stays'], [$held, 0, 'A locked account\'s notice'], [$held + 1, $held, 'A reply on it']];
        $rows = static fn (): array => array_map(static fn (array $r): array => [(int)$r['noticeid'], (int)$r['parent'], $r['notice']], self::board());
        // Maintenance task 40: the follows either way, and the pin times; those of accounts that are there stay, a
        // locked one's too, but a pin time older than a day goes whoever's it is.
        self::followed($gone, $stays);
        self::followed($stays, $gone, $locked);
        self::followed($locked, $gone, $stays);
        foreach ([[$gone, 30], [$stays, 86000], [$stays, 86500], [$locked, 30], [$locked, 90000]] as [$author, $ago]) self::pinned($author, $ago);
        $follows = self::follows();
        $keptFollows = [[$stays, $locked], [$locked, $stays]];
        // The character deleted while the board is off: their rows stay, hidden.
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        resurrection_char_delete($gone, CHAR_DELETE_MANUAL);
        $connection->commit();
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE acctid=?', true, [$gone]));
        $before = self::board();
        self::assertCount(7, $before, 'the board was off: nothing went');
        self::assertSame($follows, self::follows());
        self::assertCount(5, self::pins());
        self::assertTrue(activate_module('criersboard'));
        // Inside daily maintenance's transaction the hook's deletes are part of it: rolled back, every row is kept.
        $connection->beginTransaction();
        self::assertSame([], criersboard_dohook('newday-runonce', []));
        self::assertSame($kept, $rows());
        self::assertSame($keptFollows, self::follows());
        self::assertSame([$stays, $locked], self::pins());
        $connection->rollBack();
        self::assertSame($before, self::board());
        self::assertSame($follows, self::follows());
        self::assertCount(5, self::pins());
        // On its own it opens a transaction of its own; their rows go, and nobody else's change.
        self::assertSame([], criersboard_dohook('newday-runonce', []));
        self::assertFalse($connection->inTransaction());
        self::assertSame($kept, $rows());
        self::assertSame($keptFollows, self::follows());
        self::assertSame([$stays, $locked], self::pins());
        // Run again, nothing changes.
        criersboard_dohook('newday-runonce', []);
        self::assertSame($kept, $rows());
    }

    public function testUninstallDropsTheTablesAndOffKeepsThem(): void
    {
        $a = $this->account('CrierUninstall');
        self::row($a, 0, 'Kept while off');
        self::followed($a, (int)$GLOBALS['session']['user']['acctid'], $this->account('CrierUninstallTwo'));
        self::pinned($a, 30);
        // Off: the data stays.
        self::assertTrue(deactivate_module('criersboard'));
        self::assertCount(1, self::board());
        self::assertCount(2, self::follows());
        self::assertSame([$a], self::pins());
        // The uninstall question names the loss: the module's own step.
        self::assertStringContainsString('Its own uninstall step deletes its three tables: every notice and reply on the board (1 now), every follow (2 now), and the times its limit counts.', implode(' ', resurrection_module_uninstall_losses('criersboard')[2]));
        $kept = [];
        foreach (['modules', 'module_settings', 'module_hooks'] as $table) $kept[$table] = db_query('SELECT * FROM ' . db_identifier($table) . " WHERE modulename='criersboard'");
        $GLOBALS['output'] = '';
        try {
            self::assertTrue(uninstall_module('criersboard'));
            foreach (['criersboard', 'criersboard_follows', 'criersboard_pins'] as $table) self::assertFalse(db_table_exists($table), "uninstall dropped $table");
            foreach (array_keys($kept) as $table) self::assertSame([], db_query('SELECT * FROM ' . db_identifier($table) . " WHERE modulename='criersboard'"), $table);
        } finally {
            criersboard_tables();
            foreach ($kept as $table => $rows) {
                db_query('DELETE FROM ' . db_identifier($table) . " WHERE modulename='criersboard'");
                foreach ($rows as $row) db_query('INSERT INTO ' . db_identifier($table) . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
            $GLOBALS['module_settings'] = [];
            self::assertTrue(activate_module('criersboard'));
        }
        self::assertSame([], self::board());
        self::assertSame([], self::follows());
        self::assertSame([], self::pins());
    }

    public function testATableThatCannotBeMadeLeavesNoneThisCallMade(): void
    {
        // Maintenance task 40: criersboard_tables() returns the tables it made, and drops exactly those before it throws
        // when a later one fails. Here the third cannot be made: a view stands where its name goes, which reads as a
        // table that is there only when it can be read (this one cannot: its own table is gone).
        db_query('DROP TABLE criersboard_follows');
        db_query('DROP TABLE criersboard_pins');
        $failing = static function (): void {
            db_query('CREATE TABLE criersboard_away (a int)');
            db_query('CREATE VIEW criersboard_pins AS SELECT a FROM criersboard_away');
            db_query('DROP TABLE criersboard_away');
            try {
                criersboard_tables();
                self::fail('The third table was made.');
            } catch (\RuntimeException $error) {
                self::assertSame('Database operation failed.', $error->getMessage());
            } finally {
                db_query('DROP VIEW criersboard_pins');
            }
        };
        $failing();
        self::assertTrue(db_table_exists('criersboard'), 'a table already there stays');
        self::assertFalse(db_table_exists('criersboard_follows'), 'the one this call made is gone');
        db_query('DROP TABLE criersboard');
        $failing();
        self::assertFalse(db_table_exists('criersboard'));
        self::assertFalse(db_table_exists('criersboard_follows'));
        self::assertSame(['criersboard', 'criersboard_follows', 'criersboard_pins'], criersboard_tables());
        self::assertSame([], criersboard_tables());
    }

    public function testFollowAndUnfollowAreAtOnceAndEachRefusalChangesNothing(): void
    {
        $a = $this->account('CrierFollower');
        $b = $this->account('CrierFollowed', ['name' => '`2Zed `bthe`b "Loud"']);
        $locked = $this->account('CrierHeld', ['locked' => 1]);
        // At level 1 with no dragon kill: following posts nothing, so any player may.
        self::signIn($a, 1);
        $mail = db_query('SELECT COUNT(*) AS n FROM mail')[0]['n'];
        $told = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]);
        self::assertSame(['name' => '`2Zed `bthe`b "Loud"', 'locked' => false], criersboard_follow($b, true));
        self::assertSame([[$a, $b]], self::follows(), 'one-way');
        $row = db_query('SELECT followdate FROM criersboard_follows');
        criersboard_follow($b, true);
        self::assertSame([[$a, $b]], self::follows(), 'again: nothing changes');
        self::assertSame($row, db_query('SELECT followdate FROM criersboard_follows'));
        self::assertSame($mail, db_query('SELECT COUNT(*) AS n FROM mail')[0]['n'], 'no game mail');
        self::assertSame($told, db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]), 'the followed player is not told');
        // Refused, nothing changed: themselves, one not there, a locked one.
        foreach ([true, false] as $follow) {
            self::assertSame([409, 'You cannot follow yourself. Nothing was changed.'], self::refused(static fn () => criersboard_follow($a, $follow)));
            self::assertSame([404, 'There is no such player on the board. Nothing was changed.'], self::refused(static fn () => criersboard_follow($locked + 100000, $follow)));
        }
        self::assertSame([404, 'There is no such player on the board. Nothing was changed.'], self::refused(static fn () => criersboard_follow($locked, true)));
        self::assertSame([[$a, $b]], self::follows());
        // A locked player can be unfollowed; unfollowing twice changes nothing.
        self::followed($a, $locked);
        self::assertTrue(criersboard_follow($locked, false)['locked']);
        self::assertSame([[$a, $b]], self::follows());
        criersboard_follow($b, false);
        criersboard_follow($b, false);
        self::assertSame([], self::follows());
        // 500 at most, every row held counted (these name nobody who is there); the 501st refused, one already
        // followed still answers, and unfollowing makes room.
        $values = [];
        for ($n = 1; $n <= 499; $n++) $values[] = '(' . $a . ',' . (2000000 + $n) . ',NOW())';
        db_query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES ' . implode(',', $values));
        criersboard_follow($b, true);
        $c = $this->account('CrierOneMore');
        $before = self::follows();
        self::assertCount(500, $before);
        self::assertSame([409, 'You already follow 500 players, the most you can. Unfollow someone first. Nothing was changed.'], self::refused(static fn () => criersboard_follow($c, true)));
        criersboard_follow($b, true);
        self::assertSame($before, self::follows());
        criersboard_follow($b, false);
        criersboard_follow($c, true);
        self::assertCount(500, self::follows());
        // A board that is off follows nobody.
        $user = $GLOBALS['session']['user'];
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        $GLOBALS['session']['user'] = $user;
        try {
            try { criersboard_follow($b, true); self::fail('Followed while off.'); }
            catch (\DomainException $error) { self::assertSame('The board is closed.', $error->getMessage()); }
        } finally { self::manager(); self::assertTrue(activate_module('criersboard')); }
        self::assertCount(500, self::follows());
    }

    public function testTheFollowingPageItsOrderItsPagesAndItsTwoEmptyLines(): void
    {
        $a = $this->account('CrierFan');
        $b = $this->account('CrierLoud');
        $c = $this->account('CrierLouder');
        $other = $this->account('CrierUnheard');
        $locked = $this->account('CrierShut', ['locked' => 1]);
        self::signIn($a);
        self::row($a, 0, 'My own notice');
        self::row($other, 0, 'Nobody follows this');
        // Following no one: Barnaby's line, word for word, and no list.
        $out = self::followingPage();
        self::assertStringContainsString("\"Nobody you're listening for yet,\" Barnaby says. \"Find a name you like on the board and follow it. I'll do the shouting.\"",
            html_entity_decode(strip_tags($out), ENT_QUOTES));
        self::assertStringContainsString("output(\"`&\\\"Nobody you're listening for yet,\\\"`7 Barnaby says. `&\\\"Find a name you like on the board and follow it. I'll do the shouting.\\\"`0\");",
            (string)file_get_contents('modules/criersboard.php'), 'with the codes Jim gave');
        self::assertStringNotContainsString('<ul', $out);
        self::assertStringNotContainsString('Players you follow', $out);
        // Following someone, but no notice up (a locked player's is not shown): the Quiet day line, and the players.
        self::followed($a, $b, $locked);
        self::row($locked, 0, 'From a locked account');
        $out = self::followingPage();
        self::assertStringContainsString('"Quiet day," Barnaby says, and sounds a little disappointed.', html_entity_decode(strip_tags($out), ENT_QUOTES));
        self::assertStringContainsString('Players you follow', $out);
        self::assertStringContainsString('Farmboy CrierShut', $out, 'a locked player is listed, to be unfollowed');
        self::assertStringNotContainsString('rz-comments', $out);
        // Newest first, 25 to a page, only the followed players' notices, each with its replies.
        self::followed($a, $c);
        for ($n = 1; $n <= 27; $n++) $last = self::row($n % 2 ? $b : $c, 0, "Heard $n.", 1000 - $n);
        self::row($other, $last, 'A reply by someone else');
        self::row($b, self::row($other, 0, 'Still nobody follows this'), 'Their reply elsewhere');
        $list = criersboard_followed_notices($a, 1);
        self::assertSame([27, 1, 2], [$list['total'], $list['page'], $list['pages']]);
        self::assertSame(array_map(static fn (int $n): string => "Heard $n.", range(27, 3)), array_column($list['rows'], 'comment'));
        self::assertSame(['Heard 2.', 'Heard 1.'], array_column(criersboard_followed_notices($a, 99)['rows'], 'comment'));
        $out = self::followingPage();
        self::assertStringContainsString('Heard 27.', $out);
        self::assertStringContainsString('A reply by someone else', $out);
        foreach (['Heard 2.', 'My own notice', 'ody follows this', 'Their reply elsewhere', 'From a locked account'] as $absent) self::assertStringNotContainsString($absent, $out, $absent);
        self::assertStringContainsString("<a class='button' href='runmodule.php?module=criersboard&amp;op=following&amp;page=2'>Older</a>", $out);
        self::assertStringContainsString("<input type='hidden' name='from' value='following'>", $out);
        self::assertSame(25, substr_count($out, "name='text'"), 'a Reply box on each');
        $out = self::followingPage(2);
        self::assertStringContainsString('Heard 1.', $out);
        self::assertStringNotContainsString('Heard 3.', $out);
        // Players you follow: by name, 25 to a page, each with Unfollow, its pager keeping the notices' page.
        for ($n = 10; $n <= 34; $n++) self::followed($a, $this->account("CrierMany$n", ['name' => "Aa $n"]));
        self::assertSame([28, 2], [criersboard_followed_players($a, 1)['total'], criersboard_followed_players($a, 1)['pages']]);
        $out = self::followingPage(2);
        self::assertSame(25, substr_count($out, '>Unfollow</button>'));
        self::assertLessThan(strpos($out, 'Aa 34'), strpos($out, 'Aa 10'));
        self::assertStringNotContainsString('Farmboy CrierShut', $out);
        self::assertStringContainsString("href='runmodule.php?module=criersboard&amp;op=following&amp;page=2&amp;players=2'>Older</a>", $out);
        $out = self::followingPage(1, 2);
        self::assertSame(3, substr_count($out, '>Unfollow</button>'));
        self::assertStringContainsString('Farmboy CrierShut', $out);
        // Below the level: the notices read, with no box.
        self::signIn($a, 4);
        self::assertStringNotContainsString("name='text'", self::followingPage());
    }

    public function testNobodyElseEverSeesWhoFollowsWhom(): void
    {
        $a = $this->account('CrierSecret', ['name' => 'Quiet Ann']);
        $b = $this->account('CrierIdol', ['name' => 'Known Ben']);
        $c = $this->account('CrierNosy', ['name' => 'Nosy Cat']);
        self::row($a, 0, 'By Ann');
        self::row($b, 0, 'By Ben');
        self::followed($a, $b);
        // Another player: neither bio, neither notices, nor their own Following page names the other of the two.
        self::signIn($c);
        foreach ([[$a, 'Quiet Ann', 'Ben'], [$b, 'Known Ben', 'Ann']] as [$id, $name, $hidden]) {
            $out = self::shown(static fn () => criersboard_bio($id, $name));
            self::assertStringNotContainsString($hidden, $out);
            self::assertStringNotContainsString('id=' . ($id === $a ? $b : $a), $out);
            self::assertStringContainsString($id === $a ? '<p>Following 1, Followers 0</p>' : '<p>Following 0, Followers 1</p>', $out);
            self::assertStringContainsString("aria-label='Follow $name'", $out, 'their own relation: they follow neither');
        }
        // Whatever the request carries, the Following page is the signed-in player's own.
        $_GET = ['module' => 'criersboard', 'op' => 'following', 'id' => (string)$a, 'char' => (string)$a, 'follower' => (string)$a, 'acctid' => (string)$a];
        $_POST += ['id' => (string)$a, 'follower' => (string)$a];
        $out = self::followingPage();
        self::assertStringNotContainsString('By Ben', $out);
        self::assertStringNotContainsString('Known Ben', $out);
        self::assertStringContainsString("Nobody you're listening for yet", html_entity_decode($out, ENT_QUOTES));
        // The followed player learns the number and nothing more.
        self::signIn($b);
        $out = self::shown(static fn () => criersboard_bio($b, 'Known Ben'));
        self::assertStringContainsString('<p>Following 0, Followers 1</p>', $out);
        self::assertStringNotContainsString('Ann', $out);
        self::assertStringNotContainsString('ollow</button>', $out, 'no button on your own');
        self::assertStringNotContainsString('Ann', self::shown(static fn () => criersboard_follow_part(criersboard_author($b))));
        // The follower's own pages, as the account editor shows them to staff: the kept copy of the page and the
        // player's allowed links name nobody they follow. The names' links lead through this session's own words.
        self::signIn($a);
        $GLOBALS['session']['allowednavs'] = [];
        $out = self::followingPage();
        self::assertStringContainsString('Known Ben', $out);
        self::assertStringContainsString('By Ben', $out);
        self::assertStringNotContainsString('bio.php', $out);
        $kept = self::keptCopy($out);
        foreach (['Known Ben', 'By Ben', 'Unfollow', 'op=bio'] as $told) self::assertStringNotContainsString($told, $kept, $told);
        self::assertStringContainsString(RESURRECTION_SECRET_NOTE, $kept);
        $links = implode("\n", array_keys($GLOBALS['session']['allowednavs']));
        self::assertStringNotContainsString('bio.php', $links);
        self::assertStringNotContainsString('id=', $links);
        self::assertStringContainsString('op=bio&to=b', $links);
        self::assertSame([$b], array_values($_SESSION['criersboard_bios']), 'one word a player, kept in the session');
        // On another player's pages the button is private, and the allowed links are the same whether they follow or not.
        $seen = [];
        foreach ([true, false] as $follows) {
            if (!$follows) criersboard_follow($b, false);
            $GLOBALS['session']['allowednavs'] = [];
            $out = self::shown(static fn () => criersboard_bio($b, 'Known Ben'));
            self::assertStringContainsString($follows ? '>Unfollow</button>' : '>Follow</button>', $out);
            self::assertStringNotContainsString('ollow</button>', self::keptCopy($out));
            // The follower's count is another thing: it is Ben's own page that says one fewer.
            $seen[] = array_keys($GLOBALS['session']['allowednavs']);
        }
        self::assertSame($seen[0], $seen[1]);
    }

    public function testTheCountsLeaveOutLockedAccountsAndALockedPlayersBioOffersOnlyUnfollow(): void
    {
        $a = $this->account('CrierCounted');
        $b = $this->account('CrierCounter');
        $locked = $this->account('CrierBarred', ['locked' => 1]);
        self::followed($a, $b, $locked);
        self::followed($b, $a);
        self::followed($locked, $a, $b);
        self::assertSame(['following' => 1, 'followers' => 1], criersboard_counts($a));
        self::assertSame(['following' => 1, 'followers' => 1], criersboard_counts($b));
        // Every bio page has the foot, a locked player's too: Unfollow if you follow them, never Follow.
        self::signIn($a);
        $GLOBALS['session']['allowednavs'] = [];
        $out = self::shown(static fn () => criersboard_bio($locked, 'x'));
        self::assertStringContainsString('<p>Following 2, Followers 1</p>', $out);
        self::assertStringContainsString('>Unfollow</button>', $out);
        $links = array_keys($GLOBALS['session']['allowednavs']);
        self::signIn($b);
        $GLOBALS['session']['allowednavs'] = [];
        $none = self::shown(static fn () => criersboard_bio($locked, 'x'));
        self::assertStringNotContainsString('ollow</button>', $none);
        // What staff can see of the two pages is the same, so neither tells who follows the locked player.
        self::assertSame(self::keptCopy($out), self::keptCopy($none));
        self::assertSame($links, array_keys($GLOBALS['session']['allowednavs']));
    }

    public function testNewRepliesAreSaidUntilThePageIsOpened(): void
    {
        $a = $this->account('CrierAsked');
        $b = $this->account('CrierAnswers');
        $locked = $this->account('CrierGagged');
        $line = '>New replies to your notices</a>';
        $board = static fn (): string => self::shown(static fn () => criersboard_board(null, 1, 1, criersboard_settings()));
        $open = static fn (int $page = 1): string => self::shown(static fn () => criersboard_replies_page(null, $page, criersboard_settings()));
        self::signIn($a);
        self::assertStringContainsString('Nobody has replied to your notices yet.', $open());
        $first = self::row($a, 0, 'First question', 50);
        $second = self::row($a, 0, 'Second question', 40);
        $quiet = self::row($a, 0, 'Unanswered question', 30);
        // The player's own reply, a locked player's, and a reply on someone else's notice: none is new.
        self::row($a, $quiet, 'My own reply');
        self::row($b, self::row($b, 0, 'Not yours'), 'Not on yours');
        $gagged = self::row($locked, $quiet, 'A locked reply');
        db_query('UPDATE accounts SET locked=1 WHERE acctid=?', true, [$locked]);
        self::assertStringNotContainsString($line, $board());
        self::assertStringContainsString('Nobody has replied to your notices yet.', $open());
        // Another player's: said, as a link to the page, until its first page is opened; reading the board changes nothing.
        self::row($b, $second, 'Answer to the second', 20);
        $newest = self::row($b, $first, 'Answer to the first', 10);
        foreach ([1, 2] as $time) self::assertStringContainsString("href='runmodule.php?module=criersboard&amp;op=replies'" . $line, $board());
        self::signIn($b);
        self::assertStringNotContainsString($line, $board(), 'only the notice\'s author');
        self::signIn($a);
        $out = $open();
        self::assertLessThan(strpos($out, 'Second question'), strpos($out, 'First question'), 'the newest reply first, not the newest notice');
        self::assertStringNotContainsString('Unanswered question', $out);
        self::assertStringContainsString("<input type='hidden' name='from' value='replies'>", $out);
        self::assertSame((string)$newest, (string)get_module_pref('repliesseen', 'criersboard', $a));
        self::assertStringNotContainsString($line, $board());
        // Only up: a lower id, as a slower page would bring, is not stored.
        criersboard_seen($gagged);
        $GLOBALS['module_prefs'] = [];
        criersboard_seen($newest - 1);
        self::assertSame([['value' => (string)$newest]], db_query("SELECT value FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen' AND userid=?", true, [$a]));
        // Back with a newer one.
        self::row($b, $second, 'One more answer');
        self::assertStringContainsString($line, $board());
        // 25 to a page; only the first page clears it.
        for ($n = 1; $n <= 24; $n++) self::row($b, self::row($a, 0, "Question $n."), "Answer $n.");
        $open(2);
        self::assertStringContainsString($line, $board());
        self::assertSame([26, 2], [criersboard_replied_notices($a, 1)['total'], criersboard_replied_notices($a, 1)['pages']]);
        self::assertSame(['First question'], array_column(criersboard_replied_notices($a, 2)['rows'], 'comment'));
        $open();
        self::assertStringNotContainsString($line, $board());
    }

    public function testPinningAndDeletingAndPinningAgainIsLimited(): void
    {
        $a = $this->account('CrierChurn');
        self::signIn($a);
        for ($n = 1; $n <= 5; $n++) criersboard_delete(criersboard_pin(0, "Churn $n")['id']);
        self::assertSame([], self::board());
        self::assertSame([$a, $a, $a, $a, $a], self::pins(), 'one row a pin, kept when the notice goes');
        $limited = criersboard_pin(0, 'Churn 6');
        self::assertSame('limited', $limited['result']);
        self::assertGreaterThan(590, $limited['wait']);
        self::assertSame([], self::board());
        self::assertCount(5, self::pins(), 'a refusal is not a pin');
        // Once the window has passed: pinned.
        db_query('UPDATE criersboard_pins SET pindate=?', true, [date('Y-m-d H:i:s', time() - 601)]);
        self::assertSame('pinned', criersboard_pin(0, 'Churn 6')['result']);
        self::assertCount(6, self::pins(), 'no window longer than a day needs them, but these are minutes old');
        // A pin takes the author's times older than a day, and nobody else's; a reply counts as a notice does.
        $b = $this->account('CrierChurnTwo');
        self::pinned($b, 90000);
        db_query('UPDATE criersboard_pins SET pindate=? WHERE author=?', true, [date('Y-m-d H:i:s', time() - 86500), $a]);
        criersboard_pin((int)self::board()[0]['noticeid'], 'A reply');
        self::assertSame([$b, $a], self::pins());
        // With the longest window the setting allows, a time just inside it still counts.
        set_module_setting('postlimit', '1', 'criersboard');
        set_module_setting('postwindow', '86400', 'criersboard');
        db_query('UPDATE criersboard_pins SET pindate=? WHERE author=?', true, [date('Y-m-d H:i:s', time() - 86000), $a]);
        self::assertSame('limited', criersboard_pin(0, 'Too soon')['result']);
        // The pin and its time are one transaction: when the time cannot be written, nothing is pinned.
        set_module_setting('postlimit', '100', 'criersboard');
        $before = self::board();
        db_query('RENAME TABLE criersboard_pins TO criersboard_pins_away');
        try {
            db_query('CREATE TABLE criersboard_pins (author int, pindate datetime, pinid int NOT NULL)');
            try { criersboard_pin(0, 'Half'); self::fail('Pinned without its time.'); }
            catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
        } finally {
            db_query('DROP TABLE IF EXISTS criersboard_pins');
            db_query('RENAME TABLE criersboard_pins_away TO criersboard_pins');
        }
        self::assertSame($before, self::board());
    }

    public function testANameIsEscapedOnEachNewPage(): void
    {
        $name = '`2<script>x</script> "Q" & \'s `z``';
        $a = $this->account('CrierPlain');
        $b = $this->account('CrierHostile', ['name' => $name]);
        self::followed($a, $b);
        self::row($b, 0, 'By the hostile name');
        self::row($b, self::row($a, 0, 'Mine'), 'Their reply');
        self::signIn($a);
        $pages = [
            'following' => self::followingPage(),
            'replies' => self::shown(static fn () => criersboard_replies_page(null, 1, criersboard_settings())),
            'bio' => self::shown(static fn () => criersboard_bio($b, $name)),
            'part' => self::shown(static fn () => criersboard_follow_part(criersboard_author($b), 'You now follow ' . full_sanitize($name) . '.')),
        ];
        foreach ($pages as $page => $out) {
            self::assertStringNotContainsString('<script', $out, $page);
            self::assertStringNotContainsString('</script', $out, $page);
            self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; ', $out, $page);
            self::assertStringNotContainsString('`2', $out, "$page: a colour code is never shown as typed");
            // No quote of the name ends an attribute: every tag parses, and the only elements are the board's.
            preg_match_all('/<([a-z0-9]+)/', $out, $tags);
            self::assertSame([], array_values(array_diff(array_unique($tags[1]), ['h3', 'p', 'a', 'ul', 'li', 'nav', 'span', 'div', 'form', 'input', 'button', 'label', 'img', 'time', 'br'])), $page);
        }
        foreach (['following', 'bio', 'part'] as $page) {
            self::assertStringContainsString("aria-label='Unfollow &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s ", $pages[$page], $page);
        }
        self::assertStringContainsString('You now follow &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s ', $pages['part']);
    }

    public function testTheVillageLinkAndTheScene(): void
    {
        $GLOBALS['session']['user']['location'] = 'Romar';
        $_GET = ['module' => 'criersboard'];
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'village', 'alt' => 'Romar'], criersboard_dohook('scene', ['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x']));
        $_GET = ['module' => 'gallery'];
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x'], criersboard_dohook('scene', ['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x']));
        $_GET = ['module' => 'criersboard'];
        self::assertSame(['script' => 'village.php', 'scene' => 'village', 'alt' => 'x'], criersboard_dohook('scene', ['script' => 'village.php', 'scene' => 'village', 'alt' => 'x']));
        $source = (string)file_get_contents('modules/criersboard.php');
        self::assertStringContainsString("addnav(\$args['infonav']);", $source);
        self::assertStringContainsString("addnav(\"V?The Crier's Board\",\"runmodule.php?module=criersboard\");", $source);
    }

    /**
     * The chat's rows, as resurrection_comment_row() made them at 3602a9e, before the board's parameter: every kind (a
     * plain comment, the three emotes, an area's verb, a game master's line), with a clan tag and without, linked and not,
     * on a moderation page and not, new and not, with each time format but the relative one (which reads the clock), and
     * player values holding markup. Called with the board's parameter left out and given as null, every row is the one
     * 3602a9e made, byte for byte: its markup, class, link and ban reason. The hash was taken by this same function on a
     * checkout of 3602a9e (docs/history/maintenance/MAINT39-20261221.md).
     */
    public function testTheChatsRowsAreByteForByteUnchanged(): void
    {
        foreach ([false, true] as $explicit) {
            self::assertSame('6de86bb8fa5afab1f086b35663e10d54b7074fb332c0879359603884406e8983', hash('sha256', self::chatRows($explicit)), $explicit ? 'with null' : 'without');
        }
    }

    /** The rows testTheChatsRowsAreByteForByteUnchanged() hashes, as one JSON text. */
    public static function chatRows(bool $explicit): string
    {
        $GLOBALS['session']['user']['recentcomments'] = '2026-12-01 00:00:00';
        $_SERVER['REQUEST_URI'] = 'village.php?c=4';
        $base = ['commentid' => '9', 'section' => 'village', 'author' => '424242', 'acctid' => '424242', 'name' => '`2Joe <b>&amp;</b>', 'clanrank' => '0', 'clanshort' => null,
            'race' => 'Human', 'postdate' => '2026-11-30 10:00:00'];
        $rows = [];
        foreach (['Hello "there" & <b>you</b> `b`#x', ':waves', '::bows <i>', '/me nods', '`3:shouts', ":`3whispers, \"`#psst <b>`3\"", '/game The dragon stirs.'] as $comment) {
            $rows[] = ['comment' => $comment] + $base;
        }
        $rows[] = ['comment' => '/game The dragon stirs.', 'name' => '', 'author' => '0', 'acctid' => null] + $base;
        $rows[] = ['comment' => 'Clan talk', 'clanrank' => '31', 'clanshort' => '<s>&'] + $base;
        $rows[] = ['comment' => 'New one', 'postdate' => '2026-12-02 10:00:00'] + $base;
        $rows[] = ['comment' => 'Unknown race', 'race' => 'Goblin'] + $base;
        $out = [];
        foreach ([0, 1] as $timestamp) {
            $GLOBALS['session']['user']['prefs'] = ['timestamp' => $timestamp, 'timeoffset' => 0, 'timeformat' => '[m/d h:ia]'];
            foreach ($rows as $row) {
                foreach ([[true, false], [false, false], [true, true]] as [$linkbios, $moderation]) {
                    $out[] = $explicit ? resurrection_comment_row($row, $linkbios, $moderation, 'New', null) : resurrection_comment_row($row, $linkbios, $moderation, 'New');
                }
            }
        }
        return (string)json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
