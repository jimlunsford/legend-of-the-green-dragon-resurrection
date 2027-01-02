<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 39: The Crier's Board (modules/criersboard.php), Jim Lunsford's notice board, on the installed test
 * database; maintenance task 40's follows, replies page and limit; and maintenance task 41's reports, blocks and staff
 * removal. It runs after FreshInstallTest, which installs the module inactive, and after ModuleCertificationTest, which
 * runs every bundled module's lifecycle; it turns the board on for each test and leaves it off, its tables empty and its
 * settings as they were, so UpgradeTest finds the installed rows. What the PHP CLI cannot show (the pages, the 429's
 * Retry-After, the kept text and a replayed POST) is tests/tooling/test_criersboard_http.py's.
 */
final class ModuleCriersBoardTest extends TestCase
{
    private const string PASSWORD = 'Synthetic crier password';
    /** The board's tables, in the order criersboard_tables() makes them. */
    private const array TABLES = ['criersboard', 'criersboard_follows', 'criersboard_pins', 'criersboard_blocks', 'criersboard_reports', 'criersboard_audit'];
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
        foreach (['modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil','settings','commentary','player_mutation','charcleanup','censor','tabledescriptor','admin_table'] as $library) require_once 'lib/' . $library . '.php';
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
        self::assertSame([[], [], []], [self::blocks(), self::reports(), self::audit()], 'Fixture invalid: the board holds blocks, reports or removals.');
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
        foreach (self::TABLES as $table) db_query('DELETE FROM ' . $table);
        db_query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'");
        $GLOBALS['module_prefs'] = [];
        db_query("DELETE FROM module_settings WHERE modulename='criersboard'");
        foreach ($this->settings as $row) db_query("INSERT INTO module_settings (modulename,setting,value) VALUES ('criersboard',?,?)", true, [$row['setting'], $row['value']]);
        foreach ($this->game as $setting => $value) {
            if ($value === null) db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            else db_query('REPLACE INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        }
        foreach ($this->made as $id) {
            db_query('DELETE FROM debuglog WHERE actor=? OR target=?', true, [$id, $id]);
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

    /** @return list<array{0: int, 1: int}> every block, [blocker, blocked], in order */
    private static function blocks(): array
    {
        return array_map(static fn (array $r): array => [(int)$r['blocker'], (int)$r['blocked']], db_query('SELECT blocker,blocked FROM criersboard_blocks ORDER BY blocker,blocked'));
    }

    /** A block, put there as the board stores one. */
    private static function blocked(int $blocker, int $blocked): void
    {
        db_query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', true, [$blocker, $blocked]);
    }

    /** @return list<array{0: int, 1: int, 2: string, 3: int}> every report, [item, reporter, reason, who closed it], in order */
    private static function reports(): array
    {
        return array_map(static fn (array $r): array => [(int)$r['item'], (int)$r['reporter'], (string)$r['reason'], (int)$r['closed']],
            db_query('SELECT item,reporter,reason,closed FROM criersboard_reports ORDER BY item,reporter'));
    }

    /** A report $ago seconds old. */
    private static function reported(int $item, int $reporter, string $reason = '', int $ago = 0, int $closed = 0): void
    {
        db_query('INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,?,?,?)', true, [$item, $reporter, $reason, date('Y-m-d H:i:s', time() - $ago), $closed]);
    }

    /** @return list<array<int, mixed>> the audit, [item, author, parent, text, reports, moderator, reason, who restored it], in order */
    private static function audit(): array
    {
        return array_map(static fn (array $r): array => [(int)$r['item'], (int)$r['author'], (int)$r['parent'], (string)$r['notice'], (int)$r['reports'], (int)$r['moderator'], (string)$r['reason'], (int)$r['restoredby']],
            db_query('SELECT item,author,parent,notice,reports,moderator,reason,restoredby FROM criersboard_audit ORDER BY auditid'));
    }

    /** @return array<string, list<array<string, mixed>>> every row of the board's six tables */
    private static function everything(): array
    {
        return array_combine(self::TABLES, array_map(static fn (string $table): array => db_query('SELECT * FROM ' . $table . ' ORDER BY 1,2'), self::TABLES));
    }

    /** What $draw prints. */
    private static function shown(\Closure $draw): string
    {
        $GLOBALS['output'] = '';
        $draw();
        return $GLOBALS['output'];
    }

    /** A tab of the board as the signed-in player sees it (maintenance task 69). */
    private static function tab(string $tab, int $page = 1, array $state = [], int $players = 1): string
    {
        return self::shown(static fn () => criersboard_board($tab, $page, criersboard_settings(), $state, $players));
    }

    /** The Following tab as the signed-in player sees it. */
    private static function followingPage(int $page = 1, int $players = 1): string
    {
        return self::tab('following', $page, [], $players);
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
        // The sixth of them, among the bio page's buttons, since maintenance task 57.
        self::assertSame(['bioactions', 'bioend', 'delete_character', 'moderatepages', 'newday-runonce', 'scene', 'village'], array_column(db_query("SELECT location FROM module_hooks WHERE modulename='criersboard' ORDER BY location"), 'location'));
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
        // Since maintenance task 40 the follows and the pins too, and since task 41 the blocks, the reports and the audit,
        // each with its own index for each query.
        // An integer column's display width is left out: MariaDB reports int(11), MySQL 8.4 drops display widths and
        // reports int. The type, its signedness and its size are compared exactly on every server.
        foreach ([
            'criersboard' => [['noticeid' => 'int unsigned', 'author' => 'int unsigned', 'parent' => 'int unsigned', 'notice' => 'varchar(280)', 'postdate' => 'datetime', 'removed' => 'int unsigned'],
                ['PRIMARY' => ['noticeid'], 'author' => ['author', 'postdate'], 'notices' => ['author', 'parent', 'postdate'], 'recent' => ['parent', 'postdate']]],
            'criersboard_follows' => [['follower' => 'int unsigned', 'followed' => 'int unsigned', 'followdate' => 'datetime'],
                ['PRIMARY' => ['follower', 'followed'], 'followed' => ['followed', 'follower']]],
            'criersboard_pins' => [['pinid' => 'int unsigned', 'author' => 'int unsigned', 'pindate' => 'datetime'],
                ['PRIMARY' => ['pinid'], 'author' => ['author', 'pindate']]],
            'criersboard_blocks' => [['blocker' => 'int unsigned', 'blocked' => 'int unsigned', 'blockdate' => 'datetime'],
                ['PRIMARY' => ['blocker', 'blocked'], 'blocked' => ['blocked', 'blocker']]],
            'criersboard_reports' => [['item' => 'int unsigned', 'reporter' => 'int unsigned', 'reason' => 'varchar(100)', 'reportdate' => 'datetime', 'closed' => 'int unsigned'],
                ['PRIMARY' => ['item', 'reporter'], 'open' => ['closed', 'item'], 'reporter' => ['reporter', 'closed']]],
            'criersboard_audit' => [['auditid' => 'int unsigned', 'item' => 'int unsigned', 'author' => 'int unsigned', 'parent' => 'int unsigned', 'notice' => 'varchar(280)', 'postdate' => 'datetime',
                'reports' => 'int unsigned', 'moderator' => 'int unsigned', 'reason' => 'varchar(255)', 'auditdate' => 'datetime', 'restoredby' => 'int unsigned', 'restoredate' => 'datetime'],
                ['PRIMARY' => ['auditid']]],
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
        // The board reads all the same, and says from which level; no box, and no Reply.
        $GLOBALS['output'] = self::tab('everyone');
        self::assertStringNotContainsString('rz-reply-box', $GLOBALS['output']);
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
        // Each of the four is a sentence of its own for a host to translate, its numbers values (maintenance task 91).
        $kept = $GLOBALS['translation_table'] ?? [];
        $line = static fn (string $what, string $noun): string => 'Your ' . $what . ' was not pinned: you can pin %s ' . $noun . ' in %s. Try again in %s. Nothing was changed.';
        $GLOBALS['translation_table'] = ['module-criersboard' => [$line('notice', 'notices and replies') => 'A %s/%s/%s', $line('notice', 'notice or reply') => 'B %s/%s/%s',
            $line('reply', 'notices and replies') => 'Attendez %3$s: %1$s en %2$s, 100%%.', $line('reply', 'notice or reply') => 'D %s/%s/%s'], 'datetime' => ['%s seconds' => '%s secondes', '1 second' => 'une seconde']] + $kept;
        try {
            foreach ([['notice', 5, 'A 5/90 secondes/une seconde'], ['notice', 1, 'B 1/90 secondes/une seconde'], ['reply', 5, 'Attendez une seconde: 5 en 90 secondes, 100%.'], ['reply', 1, 'D 1/90 secondes/une seconde']] as [$what, $limit, $said]) {
                self::assertSame($said, criersboard_limited_message($what, 1, ['postlevel' => 5, 'postlimit' => $limit, 'postwindow' => 90]));
            }
        } finally { $GLOBALS['translation_table'] = $kept; }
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
        $page = self::tab('everyone');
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
        // Every row is the chat's (resurrection_comment_row(), its board form): no emote, verb or game line on the board, and
        // nothing that says what is new, though this player was last here before it was pinned.
        $_SESSION['last_visit'] = '2001-01-01 00:00:00';
        foreach ([':waves', '::waves', '/me waves', '/game says'] as $text) {
            $GLOBALS['output'] = '';
            $id = self::row($a, 0, $text);
            criersboard_list(criersboard_notices($a, 1, 1)['rows'], 'notices');
            self::assertStringContainsString("<div class='rz-comment-text'>", $GLOBALS['output'], $text);
            self::assertStringNotContainsString('rz-comment-action', $GLOBALS['output'], $text);
            self::assertStringNotContainsString('rz-comment-game', $GLOBALS['output'], $text);
            self::assertDoesNotMatchRegularExpression('/rz-comment-(?:new|since)|New since/', $GLOBALS['output'], $text);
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
        self::assertSame([409, 'Your reply was not pinned: that notice has no room for more replies. Nothing was changed.'], self::refused(static fn () => criersboard_pin($notice, 'Reply 51')));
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
        // The board's own Take Down is only on the player's own rows.
        self::row($b, $notice, 'Theirs');
        $GLOBALS['output'] = '';
        criersboard_list(criersboard_notices(null, 1, 25)['rows'], 'everyone', 1, true);
        self::assertSame(1, substr_count($GLOBALS['output'], "aria-label='Take down your notice'"));
        self::assertSame(0, substr_count($GLOBALS['output'], "aria-label='Take down your reply'"));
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
        // The board's pages: Older and Newer, each only where it leads somewhere; nothing greyed (maintenance task 69).
        self::signIn($a);
        $out = self::tab('everyone');
        self::assertStringContainsString("<nav class='rz-pager' aria-label='Recent notices, pages'><a class='button' href='runmodule.php?module=criersboard&amp;page=2'>Older</a></nav>", $out);
        self::assertStringNotContainsString('>Newer<', $out);
        self::assertStringNotContainsString('rz-pager-off', $out);
        // No heading says the title again, and none stands over the list.
        self::assertStringNotContainsString('<h3', $out);
        $out = self::tab('everyone', 2);
        self::assertStringContainsString("<nav class='rz-pager' aria-label='Recent notices, pages'><a class='button' href='runmodule.php?module=criersboard'>Newer</a></nav>", $out);
        self::assertStringNotContainsString('>Older<', $out);
        // Yours: the player's own, newest first, at its own address.
        $out = self::tab('yours');
        self::assertStringContainsString('Notice 27', $out);
        self::assertStringNotContainsString('Notice 26', $out);
        self::assertStringNotContainsString('rz-pager', $out, '14 notices: one page');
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
        self::assertStringNotContainsString('rz-reply-box', $out, 'no Reply');
        self::assertStringNotContainsString('Delete', $out);
        // Its rows are the board's without Reply or Follow: the reader's own reply has Take Down (maintenance task 69).
        self::assertSame(1, substr_count($out, "aria-label='Take down your reply'"));
        self::assertStringNotContainsString("aria-label='Take down your notice'", $out);
        self::assertSame(1, substr_count($out, ">Follow</button>"), 'the player\'s own buttons only, none on a row');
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
        // Maintenance task 41: blocks either way, reports filed by them and on every row that goes, and a removal of theirs.
        foreach ([[$a, $c], [$b, $a], [$b, $c]] as [$blocker, $blocked]) self::blocked($blocker, $blocked);
        foreach ([$theirs, $theirs + 1, $mine, $mine + 1, $mine + 2] as $item) self::reported($item, $c, 'By the witness');
        self::reported($mine, $a, 'Filed by them');
        self::reported($mine + 2, $a, 'Filed by them, closed', 0, $c);
        db_query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (?,?,0,'Their notice',NOW(),2,?,'Rude',NOW(),0)", true, [$theirs, $a, $c]);
        db_query('UPDATE criersboard SET removed=? WHERE noticeid=?', true, [(int)db_insert_id(), $theirs]);
        $all = self::everything();
        $gone = static function () use ($a, $b, $c, $theirs, $mine): void {
            self::assertSame([[$b, $c]], self::blocks(), 'their blocks go both ways');
            self::assertSame([[$mine, $c, 'By the witness', 0], [$mine + 2, $c, 'By the witness', 0]], self::reports(), 'the reports they filed, open or closed, and those on every row that goes');
            self::assertSame([[$theirs, $a, 0, 'Their notice', 2, $c, 'Rude', 0]], self::audit(), 'the audit keeps the text, the reason and the moderator');
        };
        $follows = self::follows();
        $before = self::board();
        $connection = $GLOBALS['dbinfo']['connection'];
        // Rolled back: everything kept, the account too.
        $connection->beginTransaction();
        resurrection_char_delete($a, CHAR_DELETE_MANUAL);
        self::assertSame([[$mine, 'A notice that stays'], [$mine + 2, 'A reply that stays']], array_map(static fn (array $r): array => [(int)$r['noticeid'], $r['notice']], self::board()));
        self::assertSame([[$b, $c]], self::follows(), 'their follows go both ways');
        self::assertSame([$b], self::pins());
        $gone();
        $connection->rollBack();
        self::assertSame($all, self::everything());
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
        $gone();
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE acctid=?', true, [$a]));
        // The record names no one for a character that is gone, offers no Put It Back, and one is refused.
        self::signIn($c, 5, 0, SU_AUDIT_MODERATION | SU_EDIT_USERS);
        $out = self::shown(static fn () => criersboard_staff_audit(1));
        self::assertStringContainsString("<span class=\"rz-who-none\" aria-hidden=\"true\"></span><div class='rz-srow-text'><b>a deleted character</b>", $out);
        self::assertStringContainsString('Their notice', $out);
        self::assertStringContainsString('Rude', $out);
        self::assertStringNotContainsString('CrierGone', $out);
        self::assertStringNotContainsString('<form', $out);
        self::assertStringContainsString('It is gone: its author deleted it, or the character was deleted.', $out);
        $auditid = (int)db_query('SELECT auditid FROM criersboard_audit')[0]['auditid'];
        $all = self::everything();
        self::assertSame([409, 'That was not restored: it is gone, because its author deleted it or the character was deleted. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('restore', $auditid)));
        self::assertSame($all, self::everything());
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
        // Maintenance task 41: the blocks where either account is gone, and the reports whose reporter or row is gone; the
        // audit is never swept.
        foreach ([[$gone, $stays], [$stays, $gone], [$locked, $stays]] as [$blocker, $blocked]) self::blocked($blocker, $blocked);
        foreach ([[$mine, $gone], [$theirs, $stays], [$theirs + 1, $locked], [$mine + 1, $stays], [$mine, $locked], [$held, $stays], [9000000, $stays]] as [$item, $reporter]) self::reported($item, $reporter);
        db_query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (?,?,0,'Swept never',NOW(),0,?,'Old',NOW(),0)", true, [$theirs, $gone, $stays]);
        $swept = static function () use ($locked, $stays, $mine, $held, $theirs, $gone): void {
            self::assertSame([[$locked, $stays]], self::blocks());
            self::assertSame([[$mine, $locked, '', 0], [$held, $stays, '', 0]], self::reports());
            self::assertSame([[$theirs, $gone, 0, 'Swept never', 0, $stays, 'Old', 0]], self::audit());
        };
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
        $swept();
        $connection->rollBack();
        self::assertCount(7, self::reports());
        self::assertCount(3, self::blocks());
        self::assertSame($before, self::board());
        self::assertSame($follows, self::follows());
        self::assertCount(5, self::pins());
        // On its own it opens a transaction of its own; their rows go, and nobody else's change.
        self::assertSame([], criersboard_dohook('newday-runonce', []));
        self::assertFalse($connection->inTransaction());
        self::assertSame($kept, $rows());
        self::assertSame($keptFollows, self::follows());
        self::assertSame([$stays, $locked], self::pins());
        $swept();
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
        // Maintenance task 41: a block, two open reports beside a closed one, and a removal beside a copy its author left.
        self::blocked($a, $a + 1);
        foreach ([[1, 0], [2, 0], [3, 9]] as [$reporter, $closed]) self::reported(1, $reporter, 'Kept', 0, $closed);
        foreach ([9, 0] as $moderator) db_query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (1,?,0,'Kept',NOW(),1,?,'',NOW(),0)", true, [$a, $moderator]);
        $all = self::everything();
        // Off: the data stays.
        self::assertTrue(deactivate_module('criersboard'));
        self::assertSame($all, self::everything());
        self::assertCount(1, self::board());
        self::assertCount(2, self::follows());
        self::assertSame([$a], self::pins());
        // The uninstall question names the loss: the module's own step.
        self::assertStringContainsString('Its own uninstall step deletes its six tables: every notice and reply on the board (1 now), every follow (2 now), every block (1 now), every report (2 open now), the audit with every removal by staff (1 now), and the times its limit counts.', implode(' ', resurrection_module_uninstall_losses('criersboard')[2]));
        $kept = [];
        foreach (['modules', 'module_settings', 'module_hooks'] as $table) $kept[$table] = db_query('SELECT * FROM ' . db_identifier($table) . " WHERE modulename='criersboard'");
        $GLOBALS['output'] = '';
        try {
            self::assertTrue(uninstall_module('criersboard'));
            foreach (self::TABLES as $table) self::assertFalse(db_table_exists($table), "uninstall dropped $table");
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
        self::assertSame(array_fill_keys(self::TABLES, []), self::everything());
    }

    public function testATableThatCannotBeMadeLeavesNoneThisCallMade(): void
    {
        // Maintenance task 40: criersboard_tables() returns the tables it made, and drops exactly those before it throws
        // when a later one fails. Here each from the second on cannot be made: a view stands where its name goes, which
        // reads as a table that is there only when it can be read (this one cannot: its own table is gone).
        $failing = static function (string $blocked): void {
            db_query('CREATE TABLE criersboard_away (a int)');
            db_query('CREATE VIEW ' . $blocked . ' AS SELECT a FROM criersboard_away');
            db_query('DROP TABLE criersboard_away');
            try {
                criersboard_tables();
                self::fail("$blocked was made.");
            } catch (\RuntimeException $error) {
                self::assertSame('Database operation failed.', $error->getMessage());
            } finally {
                db_query('DROP VIEW ' . $blocked);
            }
        };
        foreach (array_slice(self::TABLES, 1) as $n => $blocked) {
            // The first there already, the others not: the ones this call made are gone, and the first stays.
            foreach (array_slice(self::TABLES, 1) as $table) db_query('DROP TABLE ' . $table);
            $failing($blocked);
            self::assertTrue(db_table_exists('criersboard'), "$blocked: a table already there stays");
            foreach (array_slice(self::TABLES, 1) as $table) self::assertFalse(db_table_exists($table), "$blocked: $table");
            // None there: none left.
            db_query('DROP TABLE criersboard');
            $failing($blocked);
            foreach (self::TABLES as $table) self::assertFalse(db_table_exists($table), "$blocked: $table, none there before");
            self::assertSame(self::TABLES, criersboard_tables());
        }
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
        self::assertSame(['name' => '`2Zed `bthe`b "Loud"', 'locked' => false, 'already' => false], criersboard_follow($b, true));
        self::assertSame([[$a, $b]], self::follows(), 'one-way');
        $row = db_query('SELECT followdate FROM criersboard_follows');
        self::assertTrue(criersboard_follow($b, true)['already'], 'said so, for the board (maintenance task 69)');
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
        self::assertStringNotContainsString('rz-notices', $out);
        self::assertStringNotContainsString('<ul class="rz-people">', $out);
        self::assertStringNotContainsString('Players You Follow', $out);
        // Following someone, but no notice up (a locked player's is not shown): the Quiet day line, and the players.
        self::followed($a, $b, $locked);
        self::row($locked, 0, 'From a locked account');
        $out = self::followingPage();
        self::assertStringContainsString('"Quiet day," Barnaby says, and sounds a little disappointed.', html_entity_decode(strip_tags($out), ENT_QUOTES));
        self::assertStringContainsString('Players You Follow', $out);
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
        self::assertSame(25, substr_count($out, "<details class='rz-reply-box'>"), 'a Reply box on each');
        self::assertStringNotContainsString(">Follow</button>", $out, 'no Follow on Following: the list under them has Unfollow');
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
        // Maintenance task 57: the bioactions hook puts the same part among the page's buttons, and the foot leaves it out then.
        $foot = self::shown(static fn () => criersboard_bio($b, 'Known Ben'));
        $part = self::shown(static fn () => criersboard_follow_part(criersboard_author($b)));
        self::assertSame($part, self::shown(static fn () => criersboard_dohook('bioactions', ['acctid' => $b, 'name' => 'Known Ben'])));
        self::assertStringContainsString('>Follow</button>', $part);
        self::assertSame(str_replace($part, '', $foot), self::shown(static fn () => criersboard_dohook('bioend', ['acctid' => $b, 'name' => 'Known Ben'])));
        self::assertSame($foot, self::shown(static fn () => criersboard_dohook('bioend', ['acctid' => $b, 'name' => 'Known Ben'])), 'without the hook, the foot has it');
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
        // Maintenance task 69: the count of new replies on the Replies tab, in the circle Mail has (before: a button).
        $line = "<span class='rz-badge' aria-hidden='true'>";
        $board = static fn (): string => self::tab('everyone');
        $open = static fn (int $page = 1): string => self::tab('replies', $page);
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
        foreach ([1, 2] as $time) {
            $out = $board();
            self::assertMatchesRegularExpression("~href='runmodule\\.php\\?module=criersboard&amp;op=replies'><span>Replies</span>.*?<span class='rz-badge' aria-hidden='true'>2</span><span class='rz-sr'>, 2 new</span>~s", $out);
            // The count is the player's alone: the page the game keeps holds none of it.
            self::assertStringNotContainsString($line, self::keptCopy($out));
            self::assertStringNotContainsString('2 new', self::keptCopy($out));
        }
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
        self::assertStringContainsString($line . '1</span>', $board());
        // Not the player's own, a locked player's or a blocked one's (maintenance task 69 counts them as the rule does).
        $blocked = $this->account('CrierNoisy');
        self::row($blocked, $second, 'From one you blocked');
        self::row($a, $second, 'Your own');
        self::assertStringContainsString($line . '2</span>', $board());
        self::blocked($a, $blocked);
        self::assertStringContainsString($line . '1</span>', $board());
        // Opening Replies shows none, and then none anywhere.
        self::assertStringNotContainsString($line, $open());
        self::assertStringNotContainsString($line, $board());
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
            'replies' => self::tab('replies'),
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
            self::assertSame([], array_values(array_diff(array_unique($tags[1]), ['h2', 'h3', 'p', 'a', 'ul', 'li', 'nav', 'span', 'div', 'form', 'input', 'button', 'label', 'img', 'time', 'br', 'details', 'summary', 'textarea', 'b', 'small'])), $page);
        }
        foreach (['following', 'bio', 'part'] as $page) {
            self::assertStringContainsString("aria-label='Unfollow &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s ", $pages[$page], $page);
        }
        self::assertStringContainsString('You now follow &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s ', $pages['part']);
    }

    public function testReportOnceAnItemAndEachRefusalChangesNothing(): void
    {
        $a = $this->account('CrierReporter');
        $b = $this->account('CrierReportee');
        $locked = $this->account('CrierReportLocked', ['locked' => 1]);
        $notice = self::row($b, 0, 'Rude notice');
        $reply = self::row($b, $notice, 'Rude reply');
        $mine = self::row($a, $notice, 'My own reply');
        $held = self::row($locked, 0, 'A locked player\'s notice');
        $under = self::row($b, $held, 'A reply under it');
        // At level 1 with no dragon kill: a report posts nothing on the board, so any player may, with a reason or none.
        self::signIn($a, 1);
        $told = [db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]), db_query('SELECT COUNT(*) AS n FROM mail'), self::board()];
        criersboard_report($notice, 'It is rude');
        criersboard_report($reply, '');
        self::assertSame([[$notice, $a, 'It is rude', 0], [$reply, $a, '', 0]], self::reports());
        self::assertSame($told, [db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]), db_query('SELECT COUNT(*) AS n FROM mail'), self::board()], 'a report alone hides nothing and tells nobody');
        self::assertSame(['Rude notice'], array_column(criersboard_notices(null, 1, 25)['rows'], 'comment'));
        // Refused, on the page that asks and in the change alike: their own, one already reported (closed by staff too), one
        // not there, one hidden by a lock, and a reply whose notice is hidden.
        self::blocked($b, $this->account('CrierBystander'));
        $all = self::everything();
        $refusals = [[$mine, 409, 'You cannot report your own notice or reply. Nothing was changed.'], [$notice, 409, 'You already reported that. Nothing was changed.'],
            [$under + 1000, 404, 'That was not reported: it is not on the board. Nothing was changed.'], [$held, 404, 'That was not reported: it is not on the board. Nothing was changed.'],
            [$under, 404, 'That was not reported: it is not on the board. Nothing was changed.']];
        foreach ($refusals as [$id, $status, $message]) {
            self::assertSame([$status, $message], self::refused(static fn () => criersboard_reportable($id)), "$id, the page");
            self::assertSame([$status, $message], self::refused(static fn () => criersboard_report($id, 'x')), "$id, the change");
        }
        self::assertSame($all, self::everything());
        db_query('UPDATE criersboard_reports SET closed=?', true, [$b]);
        self::assertSame([409, 'You already reported that. Nothing was changed.'], self::refused(static fn () => criersboard_report($notice, 'Again')));
        // A removed one is not on the board, nor is a reply under it.
        db_query('DELETE FROM criersboard_reports');
        db_query('UPDATE criersboard SET removed=7 WHERE noticeid=?', true, [$notice]);
        foreach ([$notice, $reply] as $id) self::assertSame([404, 'That was not reported: it is not on the board. Nothing was changed.'], self::refused(static fn () => criersboard_report($id, 'x')));
        db_query('UPDATE criersboard SET removed=0');
        // At most 20 open reports, whatever they are on; a closed one frees a place.
        for ($n = 1; $n <= 20; $n++) self::reported(self::row($b, 0, "Notice $n"), $a);
        $all = self::everything();
        self::assertSame([409, 'You already have 20 reports waiting for staff, the most you can. Staff read those first. Nothing was changed.'], self::refused(static fn () => criersboard_report($notice, 'x')));
        self::assertSame([409, 'You already have 20 reports waiting for staff, the most you can. Staff read those first. Nothing was changed.'], self::refused(static fn () => criersboard_reportable($notice)));
        self::assertSame($all, self::everything());
        db_query('UPDATE criersboard_reports SET closed=? ORDER BY item LIMIT 1', true, [$b]);
        criersboard_report($notice, 'x');
        self::assertCount(21, self::reports());
        // The reason: at most 100 characters (not bytes), valid text on one line, trimmed; it may be empty.
        self::assertSame(str_repeat('雪', 100), criersboard_reason(' ' . str_repeat('雪', 100) . ' ', 100, false, 'Not sent'));
        self::assertSame('', criersboard_reason('  ', 100, false, 'Not sent'));
        foreach ([str_repeat('雪', 101) => 'the reason is longer than 100 characters', "two\nlines" => 'the reason cannot hold line breaks or control characters', "nul\0here" => 'the reason cannot hold line breaks or control characters',
            "bad \xff byte" => 'the reason is not valid text'] as $raw => $why) {
            self::assertSame([400, "Not sent: $why. Nothing was changed."], self::refused(static fn () => criersboard_reason((string)$raw, 100, false, 'Not sent')));
        }
        // A board that is off takes no report and no block.
        $user = $GLOBALS['session']['user'];
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        $GLOBALS['session']['user'] = $user;
        $all = self::everything();
        try {
            foreach ([static fn () => criersboard_report($reply, ''), static fn () => criersboard_block($b, true), static fn () => criersboard_moderate('remove', $notice, 'x')] as $change) {
                self::assertSame('The board is closed.', self::refused($change)[1]);
            }
        } finally { self::manager(); self::assertTrue(activate_module('criersboard')); }
        self::assertSame($all, self::everything());
    }

    public function testBlockAndUnblockAreAtOnceTakeTheFollowsAndEachRefusalChangesNothing(): void
    {
        $a = $this->account('CrierBlocker');
        $b = $this->account('CrierBlockee', ['name' => '`2Zed `bthe`b "Loud"']);
        $c = $this->account('CrierThird');
        $locked = $this->account('CrierBlockLocked', ['locked' => 1]);
        self::signIn($a, 1);
        self::followed($a, $b, $c);
        self::followed($b, $a, $c);
        $told = [db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]), db_query('SELECT COUNT(*) AS n FROM mail'), db_query('SELECT COUNT(*) AS n FROM debuglog')];
        self::assertSame('`2Zed `bthe`b "Loud"', criersboard_block($b, true));
        self::assertSame([[$a, $b]], self::blocks());
        self::assertSame([[$a, $c], [$b, $c]], self::follows(), 'the follows between the two go, both ways, and no other');
        self::assertSame($told, [db_query('SELECT * FROM accounts WHERE acctid=?', true, [$b]), db_query('SELECT COUNT(*) AS n FROM mail'), db_query('SELECT COUNT(*) AS n FROM debuglog')], 'the other player is not told, nor is a log');
        // Again: nothing changes, and it says the same.
        $all = self::everything();
        self::assertSame('`2Zed `bthe`b "Loud"', criersboard_block($b, true));
        self::assertSame($all, self::everything());
        // Refused: themselves, one not there, a locked one.
        foreach ([true, false] as $block) {
            self::assertSame([409, 'You cannot block yourself. Nothing was changed.'], self::refused(static fn () => criersboard_block($a, $block)));
            self::assertSame([404, 'There is no such player on the board. Nothing was changed.'], self::refused(static fn () => criersboard_block($locked + 100000, $block)));
        }
        self::assertSame([404, 'There is no such player on the board. Nothing was changed.'], self::refused(static fn () => criersboard_block($locked, true)));
        self::assertSame($all, self::everything());
        // One who was locked since can be unblocked; unblocking twice changes nothing, and brings no follow back.
        self::blocked($a, $locked);
        criersboard_block($locked, false);
        self::assertSame($all, self::everything());
        self::assertSame('`2Zed `bthe`b "Loud"', criersboard_block($b, false));
        criersboard_block($b, false);
        self::assertSame([], self::blocks());
        self::assertSame([[$a, $c], [$b, $c]], self::follows());
        // The blocked player can block back: each holds their own, and one Unblock leaves the other.
        criersboard_block($b, true);
        self::signIn($b);
        criersboard_block($a, true);
        self::assertSame([[$a, $b], [$b, $a]], self::blocks());
        criersboard_block($a, false);
        self::assertSame([[$a, $b]], self::blocks());
        self::signIn($a);
        // 500 at most; the 501st refused, one already blocked still answers, and unblocking makes room.
        $values = [];
        for ($n = 1; $n <= 499; $n++) $values[] = '(' . $a . ',' . (2000000 + $n) . ',NOW())';
        db_query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES ' . implode(',', $values));
        $all = self::everything();
        self::assertSame([409, 'You already block 500 players, the most you can. Unblock someone first. Nothing was changed.'], self::refused(static fn () => criersboard_block($c, true)));
        criersboard_block($b, true);
        self::assertSame($all, self::everything(), 'the refused block took no follow away either');
        criersboard_block($b, false);
        criersboard_block($c, true);
        self::assertCount(500, self::blocks());
        self::assertSame([[$b, $c]], self::follows());
        // The block and the follows it takes are one transaction: when the follows cannot go, there is no block.
        criersboard_block($c, false);
        db_query('RENAME TABLE criersboard_follows TO criersboard_follows_away');
        try { criersboard_block($c, true); self::fail('Blocked without its follows.'); }
        catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
        finally { db_query('RENAME TABLE criersboard_follows_away TO criersboard_follows'); }
        self::assertCount(499, self::blocks());
    }

    public function testABlockHidesEachPlayerFromTheOtherInEveryQuery(): void
    {
        $a = $this->account('CrierHides');
        $b = $this->account('CrierHidden');
        $c = $this->account('CrierBetween');
        $settings = criersboard_settings();
        foreach ([$a, $b] as $n => $author) {
            $notices[$author] = self::row($author, 0, "Notice by $author", 100 - $n);
        }
        $common = self::row($c, 0, 'Common notice', 90);
        foreach ([$a, $b] as $author) {
            $replies[$author] = self::row($author, $common, "Reply by $author", 80);
            $answers[$author] = self::row($author, $notices[$author === $a ? $b : $a], "Answer by $author", 70);
        }
        // A third player's answer on a second notice of each, so that no list below is empty with the block either: a list
        // whose count is 0 never runs its second query.
        foreach ([$a, $b] as $author) {
            $second[$author] = self::row($author, 0, "Second by $author", 60);
            self::row($c, $second[$author], "Third player to $author", 50);
        }
        // The newest reply on each one's notices is the other's.
        foreach ([$a, $b] as $author) $newest[$author] = self::row($author, $notices[$author === $a ? $b : $a], "Later by $author", 40);
        // Each query on its own: what the viewer sees of the other.
        $texts = static fn (array $rows): array => array_column($rows, 'comment');
        $sees = static function (int $viewer, int $other) use ($texts, $notices, $replies, $answers, $newest, $common, $c, $settings): array {
            self::signIn($viewer);
            db_query('DELETE FROM criersboard_follows');
            self::followed($viewer, $other, $c);   // a follow that a block would have taken: the query leaves it out by itself
            $in = static fn (string $text, array $rows): bool => in_array($text, $texts($rows), true);
            $recent = criersboard_notices(null, 1, 25);
            $seen = [
                'Recent' => $in("Notice by $other", $recent['rows']),
                'Recent, the count' => $recent['total'] === 5,
                'the replies on a common notice' => $in("Reply by $other", criersboard_replies([$common])[$common]),
                'the replies on your own notice' => $in("Answer by $other", criersboard_replies([$notices[$viewer]])[$notices[$viewer]] ?? []),
                'the bio foot\'s notices' => criersboard_notices($other, 1, 10)['rows'] !== [],
                'the bio foot\'s count' => criersboard_notices($other, 1, 10)['total'] === 2,
                'the notices page' => criersboard_author($other) !== null,
                'Following' => $in("Notice by $other", criersboard_followed_notices($viewer, 1)['rows']),
                'Following, the count' => criersboard_followed_notices($viewer, 1)['total'] === 3,
                'Replies to your notices' => $in("Notice by $viewer", criersboard_replied_notices($viewer, 1)['rows']),
                'Replies to your notices, the count' => criersboard_replied_notices($viewer, 1)['total'] === 2,
                'the new-replies line' => criersboard_newest_reply($viewer) === $newest[$other],
                'a notice to report' => criersboard_item($notices[$other]) !== null,
                'a reply to report' => criersboard_item($replies[$other]) !== null,
                'your own reply under their notice, to report' => criersboard_item($answers[$viewer]) !== null,
            ];
            // Whole pages: Everyone, Yours, Following, Replies and the bio's foot name nothing of theirs.
            $pages = self::tab('everyone') . self::tab('yours') . self::tab('following') . self::tab('replies')
                . self::shown(static fn () => criersboard_bio($other, 'x'));
            db_query("DELETE FROM module_userprefs WHERE modulename='criersboard'");
            $GLOBALS['module_prefs'] = [];
            $seen['the pages'] = str_contains($pages, "by $other");
            self::assertStringContainsString("Notice by $viewer", $pages, 'their own stays');
            self::assertStringContainsString('Common notice', $pages, 'and so does a third player\'s');
            return $seen;
        };
        foreach ([[$a, $b], [$b, $a]] as [$viewer, $other]) self::assertSame([true], array_values(array_unique($sees($viewer, $other))), 'with no block, everything');
        self::blocked($a, $b);
        foreach (['the blocker' => [$a, $b], 'the blocked player' => [$b, $a]] as $who => [$viewer, $other]) {
            foreach ($sees($viewer, $other) as $query => $shown) self::assertFalse($shown, "$who: $query");
        }
        // A third player sees both, and so do the staff's lists.
        self::signIn($c);
        self::assertSame(5, criersboard_notices(null, 1, 25)['total']);
        self::assertCount(2, criersboard_replies([$common])[$common]);
        self::assertSame(13, criersboard_recent_items(1)['total']);
        // Unblocked: everything is back.
        db_query('DELETE FROM criersboard_blocks');
        foreach ([[$a, $b], [$b, $a]] as [$viewer, $other]) self::assertSame([true], array_values(array_unique($sees($viewer, $other))));
    }

    public function testABlockedPlayerSeesWordForWordWhatALockedAccountGives(): void
    {
        $a = $this->account('CrierShutsOut', ['name' => 'Quiet Ann']);
        $b = $this->account('CrierShutOut');
        $c = $this->account('CrierFriend');
        $notice = self::row($a, 0, 'By Ann');
        self::row($b, $notice, 'Answered before');
        self::followed($a, $c);
        self::followed($c, $a);
        $seen = static function () use ($a, $b, $notice): array {
            self::signIn($b);
            $GLOBALS['session']['allowednavs'] = [];
            $foot = self::shown(static fn () => criersboard_bio($a, 'Quiet Ann'));
            $links = array_keys($GLOBALS['session']['allowednavs']);
            $all = self::everything();
            $refusals = [self::refused(static fn () => criersboard_pin($notice, 'Hello')), self::refused(static fn () => criersboard_follow($a, true)), self::refused(static fn () => criersboard_report($notice, ''))];
            self::assertSame($all, self::everything());
            return [$foot, $links, $refusals, criersboard_author($a)];
        };
        self::blocked($a, $b);
        $blocked = $seen();
        db_query('DELETE FROM criersboard_blocks');
        db_query('UPDATE accounts SET locked=1 WHERE acctid=?', true, [$a]);
        $locked = $seen();
        db_query('UPDATE accounts SET locked=0 WHERE acctid=?', true, [$a]);
        self::assertSame($locked, $blocked);
        // And what that is: the heading, the two counts and nothing more; the same 404s; no word of a block.
        self::assertSame("\n<h3 class='rz-bios-heading'>Notices on the Crier&#039;s Board</h3>\n<p>Following 1, Followers 1</p>\n" . RESURRECTION_SECRET_OPEN . '<!--rz-criersboard-->' . RESURRECTION_SECRET_CLOSE . "\n", $blocked[0]);
        self::assertSame([[404, 'Your reply was not pinned: that notice is not on the board. Nothing was changed.'], [404, 'There is no such player on the board. Nothing was changed.'],
            [404, 'That was not reported: it is not on the board. Nothing was changed.']], $blocked[2]);
        self::assertNull($blocked[3], 'the notices page is the 404');
        // The blocker sees the same, plus Unblock; and what staff can read of the two pages is the same.
        self::blocked($a, $b);
        self::signIn($a);
        $GLOBALS['session']['allowednavs'] = [];
        $foot = self::shown(static fn () => criersboard_bio($b, 'Farmboy CrierShutOut'));
        self::assertStringContainsString('<p>Following 0, Followers 0</p>', $foot);
        self::assertSame(['Unblock'], preg_match_all("/<button[^>]*>([^<]*)</", $foot, $found) ? $found[1] : []);
        self::assertStringNotContainsString('<ul', $foot);
        self::assertStringNotContainsString('<a ', $foot);
        self::assertStringNotContainsString('lock', str_replace('op=block', '', self::keptCopy($foot)));
        self::assertSame($blocked[1], array_keys($GLOBALS['session']['allowednavs']), 'all four addresses, whichever button there is');
        self::assertSame(['follow', 'unfollow', 'block', 'unblock'], array_map(static fn (string $link): string => substr($link, strlen(CRIERSBOARD_ADDRESS . '&op=')), $blocked[1]));
        self::assertSame([404, 'There is no such player on the board. Nothing was changed.'], self::refused(static fn () => criersboard_follow($b, true)), 'nor can the blocker follow');
        self::assertNull(criersboard_author($b));
        // With no block: Follow and Block, both private, with the same allowed links and the same kept part.
        db_query('DELETE FROM criersboard_blocks');
        $GLOBALS['session']['allowednavs'] = [];
        $free = self::shown(static fn () => criersboard_bio($b, 'Farmboy CrierShutOut'));
        self::assertSame(['Follow', 'Block'], preg_match_all("/<button[^>]*>([^<]*)</", $free, $found) ? $found[1] : []);
        self::assertSame(self::keptCopy($foot), self::keptCopy($free));
        self::assertSame($blocked[1], array_keys($GLOBALS['session']['allowednavs']));
    }

    public function testBlockedPlayersIsThePlayersOwnListAndIsNeverKept(): void
    {
        $a = $this->account('CrierListA');
        $b = $this->account('CrierListB', ['name' => 'Known Ben', 'locked' => 1]);
        self::signIn($a);
        $page = static fn (string $said = '', int $n = 1): string => self::shown(static fn () => criersboard_blocked($said, $n));
        $out = $page();
        self::assertStringContainsString('You have not blocked anyone.', $out);
        self::assertStringNotContainsString('You have not blocked anyone.', self::keptCopy($out));
        $none = self::keptCopy($out);
        self::blocked($a, $b);
        $GLOBALS['session']['allowednavs'] = [];
        $out = $page('You blocked Known Ben. Neither of you sees the other\'s notices or replies.');
        self::assertStringContainsString('Known Ben', $out, 'a locked player too, to be unblocked');
        self::assertStringContainsString("aria-label='Unblock Known Ben'", $out);
        self::assertStringContainsString('You blocked Known Ben. Neither of you sees the other&#039;s notices or replies.', $out);
        self::assertStringNotContainsString('bio.php', $out);
        self::assertStringNotContainsString('op=bio', $out);
        self::assertSame($none, self::keptCopy($out), 'what is kept is the same as with nobody blocked');
        self::assertStringNotContainsString('id=', implode("\n", array_keys($GLOBALS['session']['allowednavs'])));
        // By name, 25 to a page.
        for ($n = 10; $n <= 35; $n++) self::blocked($a, $this->account("CrierWall$n", ['name' => "Aa $n"]));
        $list = criersboard_blocked_players($a, 1);
        self::assertSame([27, 2, 'Aa 10'], [$list['total'], $list['pages'], $list['rows'][0]['name']]);
        self::assertSame(['Aa 35', 'Known Ben'], array_column(criersboard_blocked_players($a, 99)['rows'], 'name'));
        self::assertStringContainsString("<a class='button' href='runmodule.php?module=criersboard&amp;op=blocked&amp;page=2'>Older</a>", $page());
        // Whatever the request carries, the list is the signed-in player's own.
        self::signIn($b);
        $_GET = ['module' => 'criersboard', 'op' => 'blocked', 'id' => (string)$a, 'blocker' => (string)$a, 'acctid' => (string)$a];
        $_POST += ['id' => (string)$a, 'blocker' => (string)$a];
        self::assertStringContainsString('You have not blocked anyone.', $page());
    }

    public function testStaffRemovalWhatTheAuthorAndTheOthersSeeAndRestore(): void
    {
        $author = $this->account('CrierRemoved');
        $other = $this->account('CrierOnlooker');
        $staff = $this->account('CrierStaff', ['name' => '`4Staff Sam']);
        $settings = criersboard_settings();
        $notice = self::row($author, 0, 'Rude notice', 50);
        $reply = self::row($other, $notice, 'A reply on it', 40);
        $elsewhere = self::row($other, 0, 'Another notice', 30);
        $theirs = self::row($author, $elsewhere, 'Rude reply', 20);
        self::reported($notice, $other, 'So rude');
        self::reported($notice, $staff, '');
        self::reported($reply, $author, 'They started it');
        // The flag is read again inside the change, whatever the session says; Restore needs the other one.
        $all = self::everything();
        foreach ([[0, 'remove'], [0, 'keep'], [SU_AUDIT_MODERATION, 'remove'], [SU_EDIT_COMMENTS, 'restore']] as [$flags, $act]) {
            self::signIn($staff, 5, 0, $flags);
            $GLOBALS['session']['user']['superuser'] = SU_EDIT_COMMENTS | SU_AUDIT_MODERATION;
            self::assertSame([403, 'This action is not authorized. Nothing was changed.'], self::refused(static fn () => criersboard_moderate($act, $notice, 'x')), "$act with $flags");
        }
        self::assertSame($all, self::everything());
        self::signIn($staff, 5, 0, SU_EDIT_COMMENTS);
        criersboard_moderate('remove', $notice, 'Rude, says the staff');
        criersboard_moderate('remove', $theirs, 'Rude again');
        self::assertSame([[$notice, $author, 0, 'Rude notice', 2, $staff, 'Rude, says the staff', 0], [$theirs, $author, $elsewhere, 'Rude reply', 0, $staff, 'Rude again', 0]], self::audit());
        self::assertSame([[$notice, $other, 'So rude', $staff], [$notice, $staff, '', $staff], [$reply, $author, 'They started it', 0]], self::reports(), 'its open reports closed, by whom');
        self::assertSame(["`4Staff Sam`0 removed a notice on the Crier's Board", "`4Staff Sam`0 removed a reply on the Crier's Board"],
            array_column(db_query('SELECT message FROM debuglog WHERE actor=? AND target=? ORDER BY id', true, [$staff, $author]), 'message'));
        self::assertSame([], db_query('SELECT messageid FROM mail WHERE msgto=?', true, [$author]), 'no mail');
        // Already removed, or not there, or under a removed notice: 409, nothing changed.
        $all = self::everything();
        foreach ([$notice, $theirs, $reply, 9000000] as $id) {
            self::assertSame([409, 'That was not removed: it is no longer on the board. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('remove', $id, 'x')));
            self::assertSame([409, 'That was not kept: it is no longer on the board. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('keep', $id)));
        }
        self::assertSame($all, self::everything());
        // The author: "This notice was removed by staff." only in Your notices, with Delete and nothing else: not its text,
        // its replies, the reason or a Reply. Their removed reply in its place, on the notice it is on.
        $board = static fn (): string => self::tab('everyone');
        self::signIn($author);
        $recent = $board();
        $yours = self::tab('yours');
        $out = $recent . $yours;
        self::assertStringNotContainsString('This notice was removed by staff.', $recent);
        self::assertSame(1, substr_count($yours, 'This notice was removed by staff.'));
        self::assertMatchesRegularExpression("~<li class='rz-comment rz-notice rz-comment-own'><div class='rz-comment-body'><div class='rz-comment-text'>This notice was removed by staff\\.</div><div class='rz-notice-acts'><form action='runmodule\\.php\\?module=criersboard&amp;op=delete' method='POST'[^>]*>(?:<input type=['\"]hidden['\"][^>]*>)*<button type='submit' class='[^']*' data-rz-once aria-label='Take down your notice'>Take Down</button></form></div></div></li>~", $yours);
        self::assertStringNotContainsString('rz-reply-box', $yours, 'no Reply box');
        self::assertSame(1, substr_count($recent, 'This reply was removed by staff.'));
        foreach (['Rude notice', 'Rude reply', 'A reply on it', 'says the staff', 'Rude again', 'Staff Sam'] as $hidden) self::assertStringNotContainsString($hidden, $out, $hidden);
        // Everywhere else the notice is gone for its author too: their bio, their notices, and their own page of replies.
        self::assertSame(0, criersboard_notices($author, 1, 25)['total']);
        self::assertSame([0, 0], [criersboard_replied_notices($author, 1)['total'], criersboard_newest_reply($author)]);
        // Their notice with a removed reply by another player: not a reply to them, nor a new one; the one that is up is.
        $asked = self::row($author, 0, 'Asked by the author', 10);
        $quietly = self::row($author, 0, 'Asked again', 9);
        $up = self::row($other, $asked, 'An answer that is up', 8);
        self::row($other, $quietly, 'An answer staff removed', 7);
        db_query('UPDATE criersboard SET removed=9000000 WHERE notice=?', true, ['An answer staff removed']);
        self::assertSame(['Asked by the author'], array_column(criersboard_replied_notices($author, 1)['rows'], 'comment'));
        self::assertSame([1, $up], [criersboard_replied_notices($author, 1)['total'], criersboard_newest_reply($author)]);
        // Recent and Following leave the removed notice out of their rows and their counts.
        self::followed($other, $author);
        self::signIn($other);
        foreach ([criersboard_notices(null, 1, 25), criersboard_followed_notices($other, 1)] as $n => $list) {
            self::assertSame($n === 0 ? ['Asked again', 'Asked by the author', 'Another notice'] : ['Asked again', 'Asked by the author'], array_column($list['rows'], 'comment'));
            self::assertSame(count($list['rows']), $list['total']);
        }
        db_query('DELETE FROM criersboard WHERE noticeid=? OR noticeid=? OR parent=? OR parent=?', true, [$asked, $quietly, $asked, $quietly]);
        // Everyone else, a moderator included: nothing at all.
        foreach ([[$other, 0], [$staff, SU_EDIT_COMMENTS]] as [$viewer, $flags]) {
            self::signIn($viewer, 5, 0, $flags);
            $out = $board() . self::shown(static fn () => criersboard_bio($author, 'x'));
            foreach (['removed by staff', 'Rude notice', 'Rude reply', 'A reply on it'] as $hidden) self::assertStringNotContainsString($hidden, $out, $hidden);
            self::assertStringContainsString('Another notice', $out);
        }
        self::assertSame([404, 'Your reply was not pinned: that notice is not on the board. Nothing was changed.'], self::refused(static fn () => criersboard_pin($notice, 'Hello')));
        // The 50 replies count a removed one, so a restore never makes a 51st.
        for ($n = 2; $n <= 50; $n++) self::row($other, $elsewhere, "Reply $n");
        self::signIn($other);
        self::assertSame([409, 'Your reply was not pinned: that notice has no room for more replies. Nothing was changed.'], self::refused(static fn () => criersboard_pin($elsewhere, 'Reply 51')));
        // Restored: back with its replies, the audit marked, the closed reports still closed; a second Restore is refused.
        [$first, $second] = array_map('intval', array_column(db_query('SELECT auditid FROM criersboard_audit ORDER BY auditid'), 'auditid'));
        self::signIn($staff, 5, 0, SU_AUDIT_MODERATION);
        criersboard_moderate('restore', $first);
        self::assertSame([[$notice, $author, 0, 'Rude notice', 2, $staff, 'Rude, says the staff', $staff], [$theirs, $author, $elsewhere, 'Rude reply', 0, $staff, 'Rude again', 0]], self::audit());
        self::assertSame([$staff, $staff, 0], array_column(self::reports(), 3));
        self::assertSame("`4Staff Sam`0 restored a notice on the Crier's Board", db_query('SELECT message FROM debuglog WHERE target=? ORDER BY id DESC LIMIT 1', true, [$author])[0]['message']);
        self::assertSame([409, 'That was already restored. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('restore', $first)));
        self::assertSame([409, 'That was not restored: staff did not remove it. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('restore', 9000000)));
        self::signIn($other);
        $out = $board();
        self::assertStringContainsString('Rude notice', $out);
        self::assertStringContainsString('A reply on it', $out);
        // Removed a second time, an older audit row cannot put it back.
        self::signIn($staff, 5, 0, SU_EDIT_COMMENTS | SU_AUDIT_MODERATION);
        criersboard_moderate('remove', $notice, 'Once more');
        self::assertSame(409, self::refused(static fn () => criersboard_moderate('restore', $first))[0]);
        db_query('UPDATE criersboard_audit SET restoredby=0 WHERE auditid=?', true, [$first]);
        self::assertSame(409, self::refused(static fn () => criersboard_moderate('restore', $first))[0], 'nor one that does not say it was restored');
        db_query('UPDATE criersboard_audit SET restoredby=? WHERE auditid=?', true, [$staff, $first]);
        // The author deletes the removed line: gone for good, no second copy, and Restore is refused and not offered.
        self::signIn($author);
        criersboard_delete($theirs);
        self::assertCount(3, self::audit());
        self::signIn($staff, 5, 0, SU_AUDIT_MODERATION);
        $all = self::everything();
        self::assertSame([409, 'That was not restored: it is gone, because its author deleted it or the character was deleted. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('restore', $second)));
        self::assertSame($all, self::everything());
        $out = self::shown(static fn () => criersboard_staff_audit(1));
        self::assertSame(1, substr_count($out, '<button type="submit" class="button" aria-label="Put It Back: Farmboy CrierRemoved">Put It Back</button>'), 'one row can be put back: the last removal');
        self::assertSame(1, substr_count($out, 'It is gone: its author deleted it, or the character was deleted.'));
        self::assertMatchesRegularExpression('/Put back by Staff Sam, (?:just now|1 minute ago)\./', $out);
    }

    public function testKeepTheCountAndTheHook(): void
    {
        require_once 'lib/staff_shell.php';
        require_once 'lib/staff_home.php';
        $author = $this->account('CrierKept');
        $one = $this->account('CrierOne');
        $two = $this->account('CrierTwo');
        $staff = $this->account('CrierKeeper');
        $notice = self::row($author, 0, 'Kept notice', 50);
        $reply = self::row($author, $notice, 'Kept reply', 40);
        $offered = static fn (int $open): array => [['name' => "The Crier's Board", 'link' => 'runmodule.php?module=criersboard&op=staff', 'audit' => 'runmodule.php?module=criersboard&op=staffaudit', 'open' => $open]];
        $count = static function (int $expected) use ($offered, $staff): void {
            self::signIn($staff, 5, 0, SU_EDIT_COMMENTS);
            self::assertSame($expected, criersboard_open_items());
            self::assertSame($offered($expected), resurrection_moderate_pages());
            $home = array_column(resurrection_staff_home_queue(time()), null, 'name');
            // What is reported of what players say everywhere stands over the board's own row (maintenance task 99).
            self::assertSame(['Reported by Players', "The Crier's Board", 'Said Today', 'Staff Chat'], array_keys($home));
            self::assertSame(['name' => "The Crier's Board", 'line' => $expected > 0 ? 'Reported by players.' : 'Nothing reported.', 'number' => $expected,
                'act' => ['Open', 'runmodule.php?module=criersboard&op=staff']], $home["The Crier's Board"]);
        };
        $count(0);
        // Two reports on one item count once; an item counts while it is on the board, its notice too.
        self::reported($notice, $one, 'First', 100);
        self::reported($notice, $two, 'Second', 50);
        $count(1);
        self::reported($reply, $one, '', 20);
        $count(2);
        // Keep: every open report on it closed; it stays up. Kept again, with nothing open: 409.
        criersboard_moderate('keep', $notice);
        self::assertSame([[$notice, $one, 'First', $staff], [$notice, $two, 'Second', $staff], [$reply, $one, '', 0]], self::reports());
        self::assertSame([], self::audit());
        self::assertCount(2, self::board());
        self::assertSame("Farmboy CrierKeeper`0 kept a reported notice on the Crier's Board", db_query('SELECT message FROM debuglog WHERE target=?', true, [$author])[0]['message']);
        $count(1);
        self::assertSame([409, 'That has no open report. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('keep', $notice)));
        // The players whose reports were closed cannot report it again; another player's opens it again.
        self::signIn($one);
        self::assertSame([409, 'You already reported that. Nothing was changed.'], self::refused(static fn () => criersboard_report($notice, 'Again')));
        self::signIn($this->account('CrierThree'));
        criersboard_report($notice, 'Third');
        $count(2);
        self::assertSame([[$reply, 1], [$notice, 1]], array_map(static fn (array $r): array => [(int)$r['noticeid'], (int)$r['reports']], criersboard_reported_items(1)['rows']), 'the open ones only, the oldest report first');
        // Removing the notice takes the reply under it off the count; restoring it brings the reply's report back.
        criersboard_moderate('remove', $notice, 'Rude');
        $count(0);
        self::signIn($staff, 5, 0, SU_AUDIT_MODERATION);
        criersboard_moderate('restore', (int)db_query('SELECT auditid FROM criersboard_audit')[0]['auditid']);
        $count(1);
        criersboard_moderate('remove', $reply, 'Rude');
        $count(0);
        // Without the flag Staff home offers nothing.
        self::signIn($staff, 5, 0, SU_EDIT_USERS);
        self::assertNotContains("The Crier's Board", array_column(resurrection_staff_home_queue(time()), 'name'));
        // The hook failing: logged, and the pages are whole.
        self::signIn($staff, 5, 0, SU_EDIT_COMMENTS);
        $log = tempnam(sys_get_temp_dir(), 'crier');
        $before = ini_set('error_log', $log);
        db_query('RENAME TABLE criersboard_reports TO criersboard_reports_away');
        $GLOBALS['output'] = 'before';
        try {
            self::assertSame([], resurrection_moderate_pages());
            self::assertSame('before', $GLOBALS['output']);
            self::assertSame(['Reported by Players', 'Said Today', 'Staff Chat'], array_column(resurrection_staff_home_queue(time()), 'name'));
        } finally {
            db_query('RENAME TABLE criersboard_reports_away TO criersboard_reports');
            ini_set('error_log', (string)$before);
            $logged = (string)file_get_contents($log);
            unlink($log);
        }
        self::assertSame(2, substr_count($logged, 'RuntimeException'), $logged);
        // What a module may offer: a name, and only its own runmodule.php address; the count is a whole number, not below 0.
        // What the hook prints and the nav it adds are dropped.
        require_once 'tests/fixtures/rzoffers.php';
        $GLOBALS['injected_modules'][0]['rzoffers'] = true;
        $page = $offered(3)[0];
        foreach ([
            'as it is' => [['criersboard' => $page], [$page]],
            'another module\'s address' => [['criersboard' => ['link' => 'runmodule.php?module=gallery&op=staff'] + $page], []],
            'a longer name' => [['criersboard' => ['link' => 'runmodule.php?module=criersboardx'] + $page], []],
            'a core page' => [['criersboard' => ['link' => 'user.php?op=del'] + $page], []],
            'off site' => [['criersboard' => ['link' => 'https://evil.example/runmodule.php?module=criersboard'] + $page], []],
            'markup' => [['criersboard' => ['link' => "runmodule.php?module=criersboard&op='><b"] + $page], []],
            'no name' => [['criersboard' => ['name' => ''] + $page], []],
            'under no module\'s name' => [[$page], []],
            'not a page' => [['criersboard' => 'runmodule.php?module=criersboard'], []],
            'a foreign audit' => [['criersboard' => ['audit' => 'moderate.php?op=audit'] + $page], [['audit' => ''] + $page]],
            'no audit and no count' => [['criersboard' => ['name' => $page['name'], 'link' => $page['link']]], [['audit' => '', 'open' => 0] + $page]],
            'a count below zero' => [['criersboard' => ['open' => -4] + $page], [['open' => 0] + $page]],
        ] as $what => [$answer, $expected]) {
            $GLOBALS['rz_moderatepages_fixture'] = $answer;
            $GLOBALS['modulehook_queries']['moderatepages'] = [['modulename' => 'rzoffers', 'location' => 'moderatepages', 'function' => 'rzoffers_dohook', 'whenactive' => '']];
            $GLOBALS['output'] = 'before';
            $GLOBALS['session']['allowednavs'] = [];
            self::assertEquals($expected, resurrection_moderate_pages(), $what);
            self::assertSame(['before', []], [$GLOBALS['output'], $GLOBALS['session']['allowednavs']], $what);
        }
        unset($GLOBALS['modulehook_queries']['moderatepages'], $GLOBALS['rz_moderatepages_fixture']);
        // With the board off nothing is offered: the label and Staff home are as they were.
        self::manager();
        self::assertTrue(deactivate_module('criersboard'));
        try {
            $GLOBALS['session']['user']['superuser'] = SU_EDIT_COMMENTS;
            self::assertSame([], resurrection_moderate_pages());
            self::assertSame(['Reported by Players', 'Said Today', 'Staff Chat'], array_column(resurrection_staff_home_queue(time()), 'name'));
        } finally { self::manager(); self::assertTrue(activate_module('criersboard')); }
    }

    public function testDeletingAReportedNoticeLeavesACopyForStaff(): void
    {
        $author = $this->account('CrierHasty');
        $other = $this->account('CrierReplier');
        $staff = $this->account('CrierReader');
        $notice = self::row($author, 0, 'Reported, then deleted');
        $said = self::row($other, $notice, 'A reported reply by someone else');
        $quiet = self::row($other, $notice, 'A reply nobody reported');
        $kept = self::row($other, $notice, 'A reply whose report was closed');
        $plain = self::row($author, 0, 'Never reported');
        self::reported($notice, $other, 'One');
        self::reported($notice, $staff, 'Two');
        self::reported($notice, $staff + 50, 'Closed', 0, $staff);
        self::reported($said, $author, 'Three');
        self::reported($kept, $author, '', 0, $staff);
        self::reported($plain, $other, '', 0, $staff);
        self::signIn($author);
        criersboard_delete($plain);
        self::assertSame([], self::audit(), 'no open report, no copy');
        self::assertSame('notice', criersboard_delete($notice));
        self::assertSame([], self::board(), 'gone from the board at once, its replies too');
        self::assertSame([], self::reports(), 'and every report on them');
        self::assertSame([[$notice, $author, 0, 'Reported, then deleted', 2, 0, '', 0], [$said, $other, $notice, 'A reported reply by someone else', 1, 0, '', 0]], self::audit());
        // On the record's page: said so, with no Put It Back, and one is refused.
        self::signIn($staff, 5, 0, SU_AUDIT_MODERATION);
        $out = self::shown(static fn () => criersboard_staff_audit(1));
        self::assertSame(1, preg_match_all('/<small>A notice\. Its author deleted it while it was reported, (?:just now|1 minute ago)\. 2 reports\.<\/small>/', $out));
        self::assertSame(1, preg_match_all('/<small>A reply\. Its author deleted it while it was reported, (?:just now|1 minute ago)\. 1 report\.<\/small>/', $out));
        self::assertStringNotContainsString('<form', $out);
        $all = self::everything();
        foreach (db_query('SELECT auditid FROM criersboard_audit') as $row) {
            self::assertSame([409, 'That was not restored: staff did not remove it. Nothing was changed.'], self::refused(static fn () => criersboard_moderate('restore', (int)$row['auditid'])));
        }
        self::assertSame($all, self::everything());
        // The copy, the reports and the row go in one transaction: when the copy cannot be written, the notice stays.
        $again = self::row($author, 0, 'Reported again');
        self::reported($again, $other);
        $all = self::everything();
        self::signIn($author);
        db_query('RENAME TABLE criersboard_audit TO criersboard_audit_away');
        try { criersboard_delete($again); self::fail('Deleted without its copy.'); }
        catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
        finally { db_query('RENAME TABLE criersboard_audit_away TO criersboard_audit'); }
        self::assertSame($all, self::everything());
    }

    public function testTheStaffListsTheirOrderTheirPagesAndTheAuthorsLink(): void
    {
        $author = $this->account('CrierAuthored');
        $locked = $this->account('CrierHeldBack', ['locked' => 1]);
        $staff = $this->account('CrierSorter');
        $ids = [];
        for ($n = 1; $n <= 27; $n++) $ids[$n] = self::row($author, 0, "Line $n.", 1000 - $n);
        $held = self::row($locked, 0, 'By a locked player', 2000);
        $reply = self::row($author, $ids[27], 'A reply line', 1);
        // The most open reports first, then the oldest report.
        self::reported($ids[3], $staff, 'late', 10);
        self::reported($ids[5], $staff, 'early', 90);
        self::reported($reply, $staff, 'most, one', 5);
        self::reported($reply, $locked, '', 4);
        self::reported($held, $staff + 99, 'by nobody now', 50);
        self::assertSame([$reply, $ids[5], $held, $ids[3]], array_map(static fn (array $r): int => (int)$r['noticeid'], criersboard_reported_items(1)['rows']));
        self::assertSame([29, 2], [criersboard_recent_items(1)['total'], criersboard_recent_items(1)['pages']]);
        self::assertSame(['Line 3.', 'Line 2.', 'Line 1.', 'By a locked player'], array_column(criersboard_recent_items(2)['rows'], 'notice'));
        // The page: Reported, then Newest on the Board; each reporter with their reason; a reason box and Take It Down on every line,
        // Keep It on the reported, with Their Account for staff who can open it.
        self::signIn($staff, 5, 0, SU_EDIT_COMMENTS);
        $GLOBALS['session']['allowednavs'] = [];
        $page = static fn (int $reported = 1, int $n = 1): string => self::shown(static fn () => criersboard_staff_lists($reported, $n));
        $out = $page();
        [$reported, $recent] = explode("<div class='rz-shead'><h2>Newest on the Board</h2></div>", $out);
        self::assertStringContainsString("<div class='rz-shead'><h2>Reported</h2><span>4 waiting</span></div>", $reported);
        self::assertStringContainsString('<small>2 reports:</small><small>Farmboy CrierSorter: &quot;most, one&quot;</small><small>Farmboy CrierHeldBack: no reason given</small>', $reported);
        self::assertStringContainsString('<small>1 report:</small><small>a deleted character: &quot;by nobody now&quot;</small>', $reported);
        self::assertSame([4, 4, 4], [substr_count($reported, '>Take It Down</summary>'), substr_count($reported, '>Take It Down</button>'), substr_count($reported, '>Keep It</button>')]);
        self::assertSame([25, 25, 0], [substr_count($recent, '>Take It Down</summary>'), substr_count($recent, '>Take It Down</button>'), substr_count($recent, '>Keep It</button>')]);
        self::assertSame(29, substr_count($out, "name='reason' maxlength='255'"));
        preg_match_all("/ id='([^']+)'/", $out, $found);
        self::assertSame($found[1], array_values(array_unique($found[1])), 'each box\'s id is its own');
        self::assertMatchesRegularExpression('/<small>A reply, pinned (?:just now|\d+ minutes? ago)\.<\/small>/', $reported);
        self::assertStringNotContainsString('user.php', $out . implode(array_keys($GLOBALS['session']['allowednavs'])));
        self::assertStringContainsString('op=staff&amp;page=2', $recent);
        self::assertStringContainsString('By a locked player', $page(1, 2));
        self::signIn($staff, 5, 0, SU_EDIT_COMMENTS | SU_EDIT_USERS);
        self::assertStringContainsString("<a class=\"button\" href=\"user.php?op=edit&amp;userid=$author\" aria-label=\"Their Account: Farmboy CrierAuthored\">Their Account</a>", $page());
        self::assertArrayHasKey('user.php?op=edit&userid=' . $author, $GLOBALS['session']['allowednavs']);
        // A page of either past the end shows its last, and each pager keeps the other list's page.
        for ($n = 6; $n <= 27; $n++) self::reported($ids[$n], $staff, '', 1);
        self::assertStringContainsString('op=staff&amp;reported=2&amp;page=2', $page(1, 99));
        self::assertStringContainsString('op=staff&amp;reported=2&amp;page=2', $page(99, 1));
        // Both empty: said.
        db_query('DELETE FROM criersboard');
        $out = $page();
        self::assertStringContainsString('Nothing on the board is reported.', $out);
        self::assertStringNotContainsString('waiting', $out);
        self::assertStringContainsString('Nothing is pinned on the board.', $out);
        self::assertStringContainsString('Nothing was taken down from the board.', self::shown(static fn () => criersboard_staff_audit(1)));
    }

    public function testEveryValueIsEscapedOnEachNewPageTheStaffsIncluded(): void
    {
        $hostile = "`2<script>x</script> \"Q\" & 's `z``";
        $a = $this->account('CrierClean');
        $b = $this->account('CrierDirty', ['name' => $hostile]);
        $notice = self::row($b, 0, $hostile);
        $reply = self::row($b, $notice, $hostile);
        self::reported($notice, $b, $hostile);
        self::reported($reply, $a, $hostile);
        self::blocked($a, $b);
        self::signIn($a, 5, 0, SU_EDIT_COMMENTS | SU_AUDIT_MODERATION);
        $pages = ['blocked' => self::shown(static fn () => criersboard_blocked('You blocked ' . full_sanitize($hostile) . '.', 1))];
        db_query('DELETE FROM criersboard_blocks');
        db_query('DELETE FROM criersboard_reports WHERE item=?', true, [$notice]);
        $pages['ask'] = self::shown(static fn () => criersboard_ask(criersboard_reportable($notice)));
        $pages['report buttons'] = self::tab('everyone', 1, ['note' => 'Reported. Staff will look at it.']);
        self::reported($notice, $b, $hostile);
        foreach ([0, SU_EDIT_USERS] as $flags) {
            self::signIn($a, 5, 0, SU_EDIT_COMMENTS | SU_AUDIT_MODERATION | $flags);
            $pages["staff $flags"] = self::shown(static fn () => criersboard_staff_lists(1, 1));
        }
        criersboard_moderate('remove', $reply, $hostile);
        db_query('UPDATE accounts SET name=? WHERE acctid=?', true, [$hostile, $a]);
        criersboard_moderate('remove', $notice, $hostile);
        criersboard_moderate('restore', (int)db_query('SELECT MAX(auditid) AS n FROM criersboard_audit')[0]['n']);
        $pages['audit'] = self::shown(static fn () => criersboard_staff_audit(1));
        foreach ($pages as $page => $out) {
            self::assertStringNotContainsString('<script', $out, $page);
            self::assertStringNotContainsString('</script', $out, $page);
            self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; ', $out, $page);
            self::assertStringNotContainsString('`2', $out, "$page: a colour code is never shown as typed, but as text");
            // No quote ends an attribute: every tag parses, and the only elements are the board's.
            preg_match_all('/<([a-z0-9]+)/', $out, $tags);
            self::assertSame([], array_values(array_diff(array_unique($tags[1]), ['h2', 'h3', 'p', 'a', 'ul', 'li', 'nav', 'span', 'div', 'form', 'input', 'button', 'label', 'img', 'time', 'br',
                'table', 'caption', 'thead', 'tbody', 'tr', 'th', 'td', 'details', 'summary', 'textarea', 'b', 'small', 'blockquote'])), $page);
            $dom = \Dom\HTMLDocument::createFromString("<!DOCTYPE html><html><head><title>x</title></head><body>$out</body></html>", LIBXML_NOERROR);
            foreach ($dom->querySelectorAll('*') as $element) {
                foreach ($element->attributes as $attribute) self::assertMatchesRegularExpression('/\A[a-z][a-z-]*\z/', $attribute->name, "$page: an attribute a value made");
            }
        }
        // A reason is plain text, its codes as typed; a name's codes are taken out; and the buttons name whom they act on.
        self::assertStringContainsString(": &quot;&#96;2&lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s &#96;z&#96;&#96;&quot;</small>", $pages['staff 0']);
        self::assertStringContainsString('<summary class=\'button\' aria-label="Take It Down: &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s">Take It Down</summary>', $pages['staff 0']);
        self::assertStringContainsString("aria-label='Report the notice by &lt;script&gt;x&lt;/script&gt; &quot;Q&quot; &amp; &#039;s ", $pages['report buttons']);
    }

    public function testReportIsOnEveryRowOfAnotherPlayerAndSaysReportedOnceDone(): void
    {
        $a = $this->account('CrierPresses');
        $b = $this->account('CrierPressed');
        $settings = criersboard_settings();
        $mine = self::row($a, 0, 'My notice');
        $their = self::row($b, 0, 'Their notice');
        self::row($b, $mine, 'Their reply');
        self::row($a, $their, 'My reply');
        self::followed($a, $b);
        self::signIn($a, 1);
        $pages = [
            'Everyone' => static fn () => criersboard_board('everyone', 1, $settings), 'Yours' => static fn () => criersboard_board('yours', 1, $settings),
            'Following' => static fn () => criersboard_board('following', 1, $settings),
            'Replies' => static fn () => criersboard_board('replies', 1, $settings), 'the bio foot' => static fn () => criersboard_bio($b, 'x'),
            'the notices page' => static fn () => criersboard_list(criersboard_notices($b, 1, 25)['rows'], 'notices'),
        ];
        // Their notice and their reply on Everyone, the reply again in Yours; one each on the others. Never on the player's
        // own, and below the level all the same.
        $buttons = ['Everyone' => 2, 'Yours' => 1, 'Following' => 1, 'Replies' => 1, 'the bio foot' => 1, 'the notices page' => 1];
        foreach ($pages as $page => $draw) {
            $GLOBALS['session']['allowednavs'] = [];
            $out = self::shown($draw);
            self::assertSame($buttons[$page], substr_count($out, '>Report</button>'), $page);
            self::assertStringNotContainsString('>Reported<', $out, $page);
            self::assertStringNotContainsString('by Farmboy CrierPresses', $out, "$page: none on their own");
            $links = array_filter(array_keys($GLOBALS['session']['allowednavs']), static fn (string $link): bool => str_contains($link, 'report'));
            self::assertSame(['runmodule.php?module=criersboard&op=report'], array_values($links), "$page: the one address, naming no row");
        }
        criersboard_report($their, '');
        foreach ($pages as $page => $draw) {
            $out = self::shown($draw);
            $done = $page === 'Replies' || $page === 'Yours' ? 0 : 1;
            self::assertSame([$done, $buttons[$page] - $done], [substr_count($out, ">Reported</span>"), substr_count($out, '>Report</button>')], $page);
        }
    }

    public function testTheVillageLinkAndTheScene(): void
    {
        $GLOBALS['session']['user']['location'] = 'Romar';
        $_GET = ['module' => 'criersboard'];
        // The board's own scene (maintenance task 44), and no alt text of its own: the page uses the scene's name.
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'board', 'alt' => 'x'], criersboard_dohook('scene', ['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x']));
        require_once 'src/Ui/Art.php';
        $page = \Resurrection\Ui\Art::scene('runmodule.php', \Resurrection\Ui\Art::PLAYER,
            static fn (string $scene): string => \Resurrection\Ui\Art::name($scene, static fn (string $s): string => 'unused', static fn (string $text): string => $text, 'A Page'),
            static fn (array $args): array => criersboard_dohook('scene', $args), 'criersboard', $_GET);
        self::assertSame(['src' => 'assets/scenes/board.svg?v=' . substr((string)hash_file('sha256', 'assets/scenes/board.svg'), 0, 12),
            'alt' => "The Crier's Board", 'width' => 1200, 'height' => 320], $page);
        $_GET = ['module' => 'gallery'];
        self::assertSame(['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x'], criersboard_dohook('scene', ['script' => 'runmodule.php', 'scene' => 'fallback', 'alt' => 'x']));
        $_GET = ['module' => 'criersboard'];
        self::assertSame(['script' => 'village.php', 'scene' => 'village', 'alt' => 'x'], criersboard_dohook('scene', ['script' => 'village.php', 'scene' => 'village', 'alt' => 'x']));
        $source = (string)file_get_contents('modules/criersboard.php');
        self::assertStringContainsString("addnav(\$args['infonav']);", $source);
        self::assertStringContainsString("addnav(\"V?The Crier's Board\",\"runmodule.php?module=criersboard\");", $source);
    }

    /**
     * The chat's rows, whatever the board's parameter does to its own: every kind (a plain comment, the three emotes, an
     * area's verb, a game master's line), with a clan tag and without, linked and not, on a moderation page and not, with
     * each time format but the relative one (which reads the clock), and player values holding markup. Called with the
     * board's parameter left out and given as null, every row is the same, byte for byte: its markup, class, link and ban
     * reason. The first hash was the rows' at 3602a9e, before that parameter (docs/history/maintenance/MAINT39-20261221.md);
     * this one is the rows' as maintenance task 55 drew them (docs/history/maintenance/MAINT55-20261224.md), whose link and
     * ban reason are still 3602a9e's, by a hash of their own. Since maintenance task 44 a portrait's address carries its
     * file's version: every one in the rows must be exactly that, and it alone is read back as 3602a9e wrote it before the
     * hash is compared. So is the address of a player's page: since maintenance task 98 the page is a paper, and its address is
     * whose page it is and nothing else, where it also had the page it came back to (and, for a line with no author, no number).
     * And so is the clan's tag in the ban reason: since maintenance task 99's follow-up its two signs are plain text, as the rest
     * of the reason is, and not &lt; and &gt;.
     */
    public function testTheChatsRowsAreByteForByteUnchanged(): void
    {
        foreach ([false, true] as $explicit) {
            $rows = self::chatRows($explicit);
            $plain = 'assets\/portraits\/race\/human.svg';
            $versioned = $plain . '?v=' . substr((string)hash_file('sha256', 'assets/portraits/race/human.svg'), 0, 12);
            self::assertGreaterThan(0, substr_count($rows, $versioned));
            self::assertSame(substr_count($rows, $plain), substr_count($rows, $versioned), 'every portrait address carries its version');
            self::assertSame([], preg_grep('/\A(?:424242|0)\z/', preg_match_all('/bio\.php\?char=([^\'"]*)/', $rows, $links) > 0 ? $links[1] : ['none'], PREG_GREP_INVERT), 'whose page it is, and nothing else');
            $rows = (string)preg_replace('/bio\.php\?char=(424242(?=[\'"])|0(?="))/', 'bio.php?char=$1&ret=village.php%3Fc%3D4', $rows);
            $rows = str_replace('bio.php?char=0&ret', 'bio.php?char=&ret', $rows);
            $rows = str_replace('"ban":"`&`$<`2<s>&`$> `&', '"ban":"`&`$&lt;`2<s>&`$&gt; `&', $rows, $tags);
            self::assertSame(6, $tags, 'the clan member\'s line, three ways in two kinds of time');
            self::assertSame('8a8b85f3e35cfe67e976164c85722938fb5efc087d737cb48c53691d57ed9062', hash('sha256', str_replace($versioned, $plain, $rows)), $explicit ? 'with null' : 'without');
            $kept = array_map(static fn (array $row): array => [$row['class'], $row['link'], $row['ban']], json_decode($rows, true, 512, JSON_THROW_ON_ERROR));
            self::assertSame('842b3f5737c20fb65a369453742f9bd9ccb1ca3b779e09fe4faa8eda78fd8bd3', hash('sha256', json_encode($kept, JSON_THROW_ON_ERROR)), 'the class, the link and the ban reason');
        }
    }

    /** The rows testTheChatsRowsAreByteForByteUnchanged() hashes, as one JSON text. */
    public static function chatRows(bool $explicit): string
    {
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
                    $out[] = $explicit ? resurrection_comment_row($row, $linkbios, $moderation, null) : resurrection_comment_row($row, $linkbios, $moderation);
                }
            }
        }
        return (string)json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
