<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
use Resurrection\Upgrade\StepCatalog;
use Resurrection\Upgrade\UpgradeRefused;
use Resurrection\Upgrade\UpgradeStopped;

/**
 * The upgrade system (lib/upgrade.php, scripts/upgrade.php). The database tests run on the installed database that
 * FreshInstallTest leaves, and each leaves it exactly as it found it: a whole-database snapshot before and after.
 * Test-only steps are in tests/fixtures/upgrade-steps/ and never in upgrades/.
 */
final class UpgradeTest extends TestCase
{
    use RealStepsAside;

    private const string FIXTURES = __DIR__ . '/../fixtures/upgrade-steps';
    /** The fresh install's serverlanguages: English only (Maintenance task 11; 1.1.2's six languages until then). */
    private const string LANGUAGES = 'en,English';
    /** The six-language list a fresh install stored until Maintenance task 11 (step 0003's text), which step 0008 replaces. */
    private const string OLD_LANGUAGES = 'en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian';
    /** The eight rows a fresh install stored until Maintenance task 11 that nothing reads, with their values (step 0008 deletes them). */
    private const array UNREAD = ['show_notices' => '0', 'notify_on_warn' => '0', 'notify_on_error' => '0', 'notify_address' => '', 'notify_every' => '30',
        'newdaycron' => '1', 'dictionary' => '/usr/share/dict/words', 'defaultsuperuser' => '0'];
    /** Step 0008's line in a list of pending steps. */
    private const string CLEANUP = '- step 0008-game-settings-cleanup: Remove eight settings nothing reads (show_notices, notify_on_warn, notify_on_error, notify_address, notify_every, newdaycron, dictionary, defaultsuperuser), store charset as UTF-8, and offer English only where serverlanguages is still the old default list';
    /** Step 0009's line in a list of pending steps (Maintenance task 12). */
    private const string INSTANTEXP = '- step 0009-instantexp-stored-as-shown: Store instantexp as 0 where it is stored empty, as the fresh install now stores it';
    /** Step 0010's line in a list of pending steps (Maintenance task 19). */
    private const string FROMNAME = '- step 0010-mail-from-name: Add the sender name for game mail (mailfromname), Legend of the Green Dragon by default';
    /** The sender name a fresh install stores (Maintenance task 19), which step 0010 adds where it is missing. */
    private const string NAME = 'Legend of the Green Dragon';
    /** Step 0011's line in a list of pending steps (Maintenance task 26). */
    private const string HABERDASHER = "- step 0011-haberdasher: Install and activate the bundled module Deimos' Haberdashery (haberdasher)";
    /** Step 0012's line in a list of pending steps (Maintenance task 28). */
    private const string CITIES = '- step 0012-cities: Install the bundled module Multiple Cities (cities), inactive';
    private const string GALLERY = "- step 0013-gallery: Install and activate the bundled module Thornquill's Gallery (gallery)";
    /** Step 0014's line in a list of pending steps: it does nothing since Maintenance task 101 (it installed The Crier's Board's module in Maintenance task 39). */
    private const string CRIERSBOARD = "- step 0014-criersboard: Nothing any more: it installed The Crier's Board's module (criersboard), which is gone since step 0024";
    /** Step 0015's line in a list of pending steps (Maintenance task 87). */
    private const string LODGEBOOK = "- step 0015-lodgebook: Install and activate the bundled module The Lodge's Book (lodgebook), and pay 25 points for each dragon kill";
    /** Step 0016 as the upgrade's list of pending steps has it (Maintenance task 77). */
    private const string BANADDRESS = "- step 0016-ban-address-length: Let a ban hold an address of 40 letters (bans.ipfilter)";
    /** Step 0017 as the upgrade's list of pending steps has it (Maintenance task 89). */
    private const string LONGERVALUES = '- step 0017-longer-values-and-a-comma: Let a setting hold a long text (settings.value) and an account a mount above 255 (accounts.hashorse), and put the space in "Vampirus, the Bat God"';
    /** Step 0018 as the upgrade's list of pending steps has it (Maintenance task 95). */
    private const string ONEFEED = "- step 0018-one-feed-ground: The ground of the one feed: who answers whom (commentary.parent), a line of 400 letters, the record's commentid, author and byauthor, and five tables (commentary_likes, commentary_reports, commentary_taken, account_follows, account_blocks)";
    /** Step 0019 as the upgrade's list of pending steps has it (Maintenance task 96). */
    private const string HALF = '- step 0019-half-of-a-place: Delete the setting of the older limit on talk (postinglimit)';
    /** Step 0020 as the upgrade's list of pending steps has it (Maintenance task 97). */
    private const string THEFEED = '- step 0020-the-feed: The feed: whose post a reply answers (commentary.answered), and the table account_feed, which holds the last reply each player has seen';
    /** Step 0021 as the upgrade's list of pending steps has it (Maintenance task 98). */
    private const string PLAYERSPAGE = "- step 0021-a-players-page: A player's page: the tables account_pages and account_page_reports, every motto and every link out of Thornquill's Gallery's preferences, and the setting linklevel as the game's own";

    /** Step 0022 as the upgrade's list of pending steps has it (Maintenance task 99). */
    private const string STAFFSSIDE = "- step 0022-the-staffs-side: The staff's side: why a line was taken down and whether its author was banned (moderatedcomments.reason and banned), a reported page as it was (account_page_reports.was), and the record of what was taken off a page (moderatedpages)";

    /** Step 0023 as the upgrade's list of pending steps has it (Maintenance task 100). */
    private const string NAMESCALLED = '- step 0023-names-called: Names called: the table commentary_names, which holds the players a line said in the open calls by "@" and their name';

    /** Step 0024 as the upgrade's list of pending steps has it (Maintenance task 101). */
    private const string OLDBOARD = "- step 0024-the-old-board-goes: The Crier's Board's module goes: its notices, replies, follows, blocks, reports and what its staff took down move into the feed's own tables, and its six tables and its rows leave the database";

    private static ?string $config = null;

    public static function setUpBeforeClass(): void
    {
        // lib/names.php loads the database wrapper, which installs the application's error handler.
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/fresh_install', 'upgrade'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
        require_once __DIR__ . '/../support/database_snapshot.php';
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$config !== null && file_exists(self::$config)) { unlink(self::$config); }
        self::$config = null;
    }

    /** Connect to the installed test database, or skip without one. */
    private function connect(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        $GLOBALS['REQUEST_URI'] = '';
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        self::assertSame('installed', resurrection_install_state());
        self::assertSame('current', resurrection_database_state(), 'The installed test database must start current.');
        if (self::$config === null) {
            self::$config = tempnam(sys_get_temp_dir(), 'resurrection-upgrade-config-');
            file_put_contents(self::$config, LegacyConfig::render(['DB_HOST' => $host, 'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'),
                'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'), 'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '',
                'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
            chmod(self::$config, 0600);
        }
    }

    /** @return array{0: int, 1: string, 2: string} exit code, stdout, stderr of php scripts/upgrade.php */
    private function command(string ...$arguments): array
    {
        $process = proc_open([PHP_BINARY, 'scripts/upgrade.php', ...$arguments, (string)self::$config], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($process);
        self::assertStringNotContainsString((string)getenv('RESURRECTION_TEST_DB_PASSWORD'), $out . $err);
        return [$code, (string)$out, (string)$err];
    }

    /** @return list<string> the report lines of an upgrade run in this process */
    private function upgrade(string $directory, bool $apply): array
    {
        $lines = [];
        resurrection_upgrade($directory, $apply, static function (string $line) use (&$lines): void { $lines[] = $line; });
        $GLOBALS['settings'] = null;
        return $lines;
    }

    /** @return list<string> */
    private static function ledger(): array
    {
        return array_column(db_query('SELECT step FROM upgrade_steps ORDER BY step'), 'step');
    }

    /** @param list<string> $steps */
    private static function forget(array $steps): void
    {
        foreach ($steps as $step) { db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$step]); }
    }

    /**
     * A snapshot with the ledger's times left out (a step recorded again gets a new time).
     * @return array<string, mixed>
     */
    private static function withoutLedgerTimes(): array
    {
        $snapshot = resurrection_database_snapshot();
        $snapshot['rows']['upgrade_steps'] = array_column(db_query('SELECT step FROM upgrade_steps ORDER BY step'), 'step');
        return $snapshot;
    }

    private static function directory(string $name): string
    {
        return realpath(self::FIXTURES . '/' . $name) ?: throw new \RuntimeException('Missing fixture directory.');
    }

    public function testCatalogOrdersStepsByNumberAndChecksTheirFiles(): void
    {
        self::assertSame(['0001-account-mail', '0002-signin-limits', '0003-utf8-seed-text', '0004-anonymous-form-secret', '0005-abuse-limits', '0006-plain-login-banner', '0007-update-check', '0008-game-settings-cleanup', '0009-instantexp-stored-as-shown', '0010-mail-from-name', '0011-haberdasher', '0012-cities', '0013-gallery', '0014-criersboard', '0015-lodgebook', '0016-ban-address-length', '0017-longer-values-and-a-comma', '0018-one-feed-ground', '0019-half-of-a-place', '0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes'], StepCatalog::ids(dirname(__DIR__, 2) . '/upgrades'), 'The real steps, in number order (Phase 6 task 13a added the first, task 18\'s fix the second, task 20 the third, Maintenance task 2 the fourth, Maintenance task 4 the fifth, Maintenance task 5 the sixth, Maintenance task 7 the seventh, Maintenance task 11 the eighth, Maintenance task 12 the ninth, Maintenance task 19 the tenth, Maintenance task 26 the eleventh, Maintenance task 28 the twelfth, Maintenance task 31 the thirteenth, Maintenance task 39 the fourteenth, Maintenance task 87 the fifteenth, Maintenance task 77 the sixteenth, Maintenance task 89 the seventeenth).');
        self::assertSame(['0001-first', '0002-second', '0010-tenth'], StepCatalog::ids(self::directory('order')));
        $directory = sys_get_temp_dir() . '/resurrection-steps-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $write = static function (string $name, string $body = "<?php return ['description' => 'Fixture', 'apply' => static function (): void {}];\n") use ($directory): void {
            file_put_contents($directory . '/' . $name, $body);
        };
        try {
            foreach (['0010-c.php', '0002-b.php', '0001-a.php', 'README.md'] as $name) { $write($name); }
            self::assertSame(['0001-a', '0002-b', '0010-c'], StepCatalog::ids($directory));
            self::assertSame('Fixture', StepCatalog::load($directory, '0002-b')['description']);
            foreach (['notes.txt', '1-a.php', '0001_a.php', '0003-A.php', '0003-.php', '0003-a--b.php', '00003-a.php', '0003-' . str_repeat('a', 60) . '.php', '0002-again.php'] as $bad) {
                $write($bad);
                try { StepCatalog::ids($directory); self::fail('Accepted ' . $bad); }
                catch (\UnexpectedValueException $error) { self::assertStringContainsString($bad === '0002-again.php' ? 'share the number 0002' : $bad, $error->getMessage()); }
                unlink($directory . '/' . $bad);
            }
            foreach (["<?php return ['apply' => static function (): void {}];", "<?php return ['description' => '', 'apply' => static function (): void {}];",
                      "<?php return ['description' => 'x', 'apply' => 'phpinfo'];", "<?php return ['description' => 'x', 'apply' => static function (): void {}, 'extra' => 1];",
                      '<?php return null;'] as $body) {
                $write('0004-bad.php', $body);
                try { StepCatalog::load($directory, '0004-bad'); self::fail('Loaded ' . $body); }
                catch (\UnexpectedValueException $error) { self::assertSame('Upgrade step 0004-bad must return only a description and an apply function.', $error->getMessage()); }
            }
        } finally {
            array_map('unlink', glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }

    /**
     * Each bundled module file's version and the infokeys a fresh install records for it, read without a database.
     * @return array<string, array{0: string, 1: string}>
     */
    private static function moduleFiles(): array
    {
        $code = "define('DB_NODB', true); \$session = ['user' => ['superuser' => 0]]; \$REQUEST_URI = ''; ob_start();"
            . " foreach (['dbwrapper_pdo','constants','datacache','settings','modules','output','sanitize','translator','installer/bundled_modules'] as \$l) require_once 'lib/' . \$l . '.php';"
            . " \$v = []; foreach (resurrection_bundled_modules() as \$m) { require_once 'modules/' . \$m . '.php'; \$i = (\$m . '_getmoduleinfo')(); \$v[\$m] = [\$i['version'], '|' . implode('|', array_keys(\$i)) . '|']; }"
            . ' ob_end_clean(); echo json_encode($v);';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), (string)$err);
        self::assertSame('', $err);
        return json_decode((string)$out, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testBundledModuleVersionsMatchTheModuleFiles(): void
    {
        $files = self::moduleFiles();
        self::assertCount(28, $files);
        self::assertSame(array_map(static fn (array $file): string => $file[0], $files), resurrection_bundled_module_versions(),
            'resurrection_bundled_module_versions() must list each bundled module file\'s version.');
    }

    /** The host guide online at this version's tag, which the command's messages link (Phase 6 task 17, R4). */
    private static function guide(): string
    {
        require_once 'src/Version.php';
        return 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/blob/' . \Resurrection\Version::docRef() . '/docs/HOST-GUIDE.md';
    }

    public function testACurrentDatabaseIsLeftUntouchedAndApplyingNeedsABackup(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        $refusal = 'Upgrade refused. Take a fresh backup of the database first, then run again with --backup-confirmed. Some upgrade changes cannot be rolled back: MySQL and MariaDB commit a table change the moment it runs, so if an upgrade stops partway, the backup is the way back. To see what would change without changing anything, use --dry-run. The host guide says how to take and restore a backup ("Backups and restore": ' . self::guide() . '#10-backups-and-restore). Nothing was changed.' . "\n";
        self::assertSame([1, '', $refusal], $this->command());
        $current = "The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.\n";
        self::assertSame([0, $current, ''], $this->command('--dry-run'));
        self::assertSame([0, $current, ''], $this->command('--backup-confirmed'));
        self::assertSame([1, '', "Upgrade refused. Give --dry-run or --backup-confirmed, not both. Nothing was changed.\n"], $this->command('--dry-run', '--backup-confirmed'));
        self::assertSame([1, '', 'Upgrade refused. Unknown option. Use --dry-run or --backup-confirmed (the host guide, "Upgrade": ' . self::guide() . "#9-upgrade). Nothing was changed.\n"], $this->command('--force'));
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAMissingLedgerIsBehindAndTheUpgradeCreatesIt(): void
    {
        // A development database installed before the upgrade system has no ledger. Dropping the installed test
        // database's ledger loses only its record of the real steps, whose changes that database already has (a fresh
        // install has them): the upgrade creates the ledger, runs each real step, which finds its changes there and
        // makes none, and records it. Each step's applied time is put back after, so the database is as it was.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $steps = StepCatalog::ids($real);
        self::assertSame($steps, self::ledger());
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $before = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = array_map(static fn (string $id): string => '- step ' . $id . ': ' . StepCatalog::load($real, $id)['description'], $steps);
        $applied = array_map(static fn (string $id): string => '- applied and recorded step ' . $id, $steps);
        db_query('DROP TABLE upgrade_steps');
        try {
            self::assertSame('behind', resurrection_database_state());
            $missing = resurrection_database_snapshot();
            self::assertArrayNotHasKey('upgrade_steps', $missing['tables']);
            self::assertSame([0, implode("\n", ['Pending:', '- create the upgrade ledger (the upgrade_steps table)', ...$pending, 'Dry run: nothing was changed.']) . "\n", ''], $this->command('--dry-run'));
            self::assertSame($missing, resurrection_database_snapshot());
            self::assertSame([0, implode("\n", ['Pending:', '- create the upgrade ledger (the upgrade_steps table)', ...$pending, 'Applying:', '- created the upgrade ledger (the upgrade_steps table)', ...$applied,
                'Upgrade complete: applied ' . count($steps) . ' upgrade step(s) and 0 module upgrade(s). The database is current.']) . "\n", ''], $this->command('--backup-confirmed'));
            // The same table as a fresh install's, the same steps recorded, and nothing else changed.
            self::assertSame($fresh, self::withoutLedgerTimes());
        } finally {
            if (!db_table_exists('upgrade_steps')) { db_query(table_create_from_descriptor('upgrade_steps', resurrection_upgrade_ledger_descriptor())); }
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
        }
        self::assertSame($before, resurrection_database_snapshot());
        $GLOBALS['settings'] = null;
        self::assertSame('current', resurrection_database_state());
    }

    /**
     * Undo what upgrade step 0001 adds, as a database from before it: its two tables and its column, and its ledger row.
     * Valid only when that loses nothing: both tables empty and every emailverified its default. A database from before
     * 0001 is from before 0002 too (steps run in order), so 0002's rows and ledger row go as well: valid only while the
     * three sign-in limits hold their defaults.
     * @param list<string> $objects which of 'account_tokens', 'account_mail_log', 'emailverified' to remove
     */
    private static function undoAccountMail(array $objects): void
    {
        self::assertSame([], db_query('SELECT tokenid FROM account_tokens'), 'Fixture invalid: account_tokens has rows.');
        self::assertSame([], db_query('SELECT eventid FROM account_mail_log'), 'Fixture invalid: account_mail_log has rows.');
        self::assertSame([], db_query("SELECT acctid FROM accounts WHERE emailverified<>''"), 'Fixture invalid: an account has an emailverified value.');
        foreach ($objects as $object) {
            db_query($object === 'emailverified' ? 'ALTER TABLE accounts DROP COLUMN emailverified' : 'DROP TABLE ' . $object);
        }
        self::forget(['0001-account-mail']);
        self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '20', 'signin_fail_pair' => '5'],
            array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account') ORDER BY setting"), 'value', 'setting'),
            'Fixture invalid: a sign-in limit is not its default.');
        db_query("DELETE FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account')");
        self::forget(['0002-signin-limits']);
        // And from before 0018 (Maintenance task 95): a talk of posts alone. And from before 0016 (Maintenance task 77): a ban holds 15 letters
        // of an address.
        self::undoPlayersPage();
        self::undoTheFeed();
        self::undoHalf();
        self::undoOneFeed();
        self::undoLongerValues();
        self::undoBanAddress();
        // And from before 0014, which does nothing since Maintenance task 101; and from before 0015 (Maintenance task 87): no Lodge's Book.
        self::forget(['0014-criersboard']);
        self::undoLodgebook();
        // And from before 0013 (Maintenance task 31): no Thornquill's Gallery.
        self::undoGallery();
        // And from before 0012 (Maintenance task 28): no Multiple Cities.
        self::undoCities();
        // And from before 0011 (Maintenance task 26): no Deimos' Haberdashery.
        self::undoHaberdasher();
        // And from before 0010 (Maintenance task 19): no sender name for game mail.
        self::undoMailFromName();
        // And from before 0009 (Maintenance task 12): instantexp stored empty.
        self::undoInstantexp();
        // And from before 0008 (Maintenance task 11): the eight rows nothing reads and the six-language list. First,
        // because 0008 replaces the list that 0003 writes.
        self::undoGameSettingsCleanup();
        // And from before 0003 (Phase 6 task 20): the three seed values as an rc.1 install wrote them.
        self::undoSeedText();
        // And from before 0004 (Maintenance task 2): no anonymous form secret.
        self::undoFormSecret();
        // And from before 0005 (Maintenance task 4): no sign-up, comment or mail limit rows, and no mail index by sender.
        self::undoAbuseLimits();
        // And from before 0006 (Maintenance task 5): 1.1.2's login banner.
        self::undoLoginBanner();
        // And from before 0007 (Maintenance task 7): no update check setting.
        self::undoUpdateCheck();
        $GLOBALS['settings'] = null;
    }

    /** The fresh install's anonymous form secret, kept while a test undoes step 0004 (Maintenance task 2). */
    private static ?string $formSecret = null;

    /**
     * Undo what upgrade step 0004 adds (Maintenance task 2), as a database from before it, such as one installed from
     * v1.0.0: the anon_form_secret settings row, and 0004's ledger row. The fresh install's value is kept, for
     * keepFormSecret() to put back. Valid only while the install's secret is well formed.
     */
    private static function undoFormSecret(): void
    {
        $rows = db_query("SELECT value FROM settings WHERE setting='anon_form_secret'");
        self::assertCount(1, $rows, 'Fixture invalid: the install has no anonymous form secret.');
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', (string)$rows[0]['value'], 'Fixture invalid: the install\'s anonymous form secret is not 64 hex characters.');
        self::$formSecret = (string)$rows[0]['value'];
        db_query("DELETE FROM settings WHERE setting='anon_form_secret'");
        self::forget(['0004-anonymous-form-secret']);
    }

    /**
     * After an upgrade that ran step 0004: the secret it made is 32 new random bytes, so it cannot be the fresh
     * install's. It must be there, well formed and new. The fresh install's value is then put back, so that every other
     * value of the upgraded database is compared with the fresh install's exactly.
     */
    private static function keepFormSecret(): void
    {
        $rows = db_query("SELECT value FROM settings WHERE setting='anon_form_secret'");
        self::assertCount(1, $rows, 'step 0004 made the anonymous form secret');
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', (string)$rows[0]['value'], 'step 0004 made a well-formed secret');
        self::assertNotSame(self::$formSecret, $rows[0]['value'], 'step 0004 made a new random secret');
        self::restoreFormSecret();
    }

    /** The fresh install's anonymous form secret back in its row, whatever a failure left (each test's finally). */
    private static function restoreFormSecret(): void
    {
        if (self::$formSecret === null) return;
        db_query("INSERT INTO settings (setting,value) VALUES ('anon_form_secret',?) ON DUPLICATE KEY UPDATE value=?", true, [self::$formSecret, self::$formSecret]);
        $GLOBALS['settings'] = null;
    }

    /** The five limit settings step 0005 adds (Maintenance task 4), with the defaults the fresh install writes, by name. */
    private const array ABUSE_LIMITS = ['comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600', 'signup_hourly' => '5'];

    /** @return array<string, string> the five limit settings' stored rows, by name */
    private static function abuseLimits(): array
    {
        return array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window') ORDER BY setting"), 'value', 'setting');
    }

    /** @return list<string> the columns of the mail table's originator index, in order; none without that index */
    private static function mailIndex(): array
    {
        return array_column(db_query("SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mail' AND INDEX_NAME='originator' ORDER BY SEQ_IN_INDEX"), 'col');
    }

    /**
     * Undo what upgrade step 0005 adds (Maintenance task 4), as a database from before it, such as one installed from
     * v1.0.0: the five limit settings, the mail table's originator (originator, sent) index, and 0005's ledger row.
     * Valid only while the five settings hold their defaults (the index holds no data of its own). Each test that calls
     * it runs the step again in its finally, which puts back whatever a failure left out.
     */
    private static function undoAbuseLimits(): void
    {
        self::assertSame(self::ABUSE_LIMITS, self::abuseLimits(), 'Fixture invalid: a sign-up, comment or mail limit is not its default.');
        self::assertSame(['originator', 'sent'], self::mailIndex(), 'Fixture invalid: the mail table has no originator (originator, sent) index.');
        db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window')");
        db_query('ALTER TABLE mail DROP KEY originator');
        self::forget(['0005-abuse-limits']);
        $GLOBALS['settings'] = null;
    }

    /** 1.1.2's default login banner, which every install up to 1.0.0 stored, and the fresh install's (Maintenance task 5, J7). */
    private const string OLD_BANNER = '*BETA* This is a BETA of this website, things are likely to change now and again, as it is under active development *BETA*';
    private const string NEW_BANNER = 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.';

    /** @return list<string> the stored login banner; none without its row */
    private static function loginBanner(): array
    {
        return array_column(db_query("SELECT value FROM settings WHERE setting='loginbanner'"), 'value');
    }

    /**
     * Undo what upgrade step 0006 changes (Maintenance task 5, J7), as a database from before it, such as one installed
     * from v1.0.0: the login banner back to 1.1.2's default, and 0006's ledger row. Valid only while the banner is the
     * fresh install's. Each test that calls it runs the step again in its finally, which puts the fresh banner back.
     */
    private static function undoLoginBanner(): void
    {
        self::assertSame([self::NEW_BANNER], self::loginBanner(), 'Fixture invalid: the login banner is not the fresh install\'s.');
        db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [self::OLD_BANNER]);
        self::forget(['0006-plain-login-banner']);
        $GLOBALS['settings'] = null;
    }

    /** The installed test database's update check setting, kept while a test undoes step 0007 (Maintenance task 7). */
    private static ?string $updateCheck = null;

    /**
     * Undo what upgrade step 0007 adds (Maintenance task 7), as a database from before it, such as one installed from
     * v1.0.0: the update_check settings row, and 0007's ledger row. The fresh install stores it on ('1'); FreshInstallTest
     * turns it off ('0') for the rest of the suite, so that no test's daily maintenance asks GitHub, and that value is
     * kept for keepUpdateCheck() to put back. Valid only while the setting is the suite's and no check is on record (a
     * check, never an install or a step, writes update_check_last).
     */
    private static function undoUpdateCheck(): void
    {
        self::assertSame([['value' => '0']], db_query("SELECT value FROM settings WHERE setting='update_check'"), 'Fixture invalid: the update check is not the suite\'s (off).');
        self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'Fixture invalid: an update check is on record.');
        self::$updateCheck = '0';
        db_query("DELETE FROM settings WHERE setting='update_check'");
        self::forget(['0007-update-check']);
        $GLOBALS['settings'] = null;
    }

    /**
     * After an upgrade that ran step 0007: the row it added is on ('1'), as a fresh install stores it, and no check is on
     * record. The suite's value (off) is then put back, so that every other value of the upgraded database is compared
     * with the installed one exactly, and no later test's daily maintenance asks GitHub.
     */
    private static function keepUpdateCheck(): void
    {
        self::assertSame([['value' => '1']], db_query("SELECT value FROM settings WHERE setting='update_check'"), 'step 0007 added the update check, on');
        self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'step 0007 wrote no check record');
        self::restoreUpdateCheck();
    }

    /** The suite's update check setting back in its row, whatever a failure left (each test's finally). */
    private static function restoreUpdateCheck(): void
    {
        if (self::$updateCheck === null) return;
        db_query("INSERT INTO settings (setting,value) VALUES ('update_check',?) ON DUPLICATE KEY UPDATE value=?", true, [self::$updateCheck, self::$updateCheck]);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0008 changes (Maintenance task 11), as a database from before it, such as one installed from
     * v1.1.0-rc.1: the eight rows nothing reads, with the values that install stored, the six-language serverlanguages
     * list (step 0003's text), and 0008's ledger row; charset was UTF-8 there too. Valid only while the database holds the
     * fresh install's values: none of the eight, charset UTF-8, English only, and English the default language. Undo it
     * before step 0003, whose list this step replaces.
     */
    private static function undoGameSettingsCleanup(): void
    {
        $names = array_keys(self::UNREAD);
        self::assertSame([], db_query('SELECT setting FROM settings WHERE setting IN (' . implode(',', array_fill(0, count($names), '?')) . ')', true, $names), 'Fixture invalid: a row step 0008 deletes is stored.');
        self::assertSame([['value' => 'UTF-8']], db_query("SELECT value FROM settings WHERE setting='charset'"), 'Fixture invalid: charset is not UTF-8.');
        self::assertSame([['value' => self::LANGUAGES]], db_query("SELECT value FROM settings WHERE setting='serverlanguages'"), 'Fixture invalid: serverlanguages is not the fresh install\'s.');
        self::assertSame([['value' => 'en']], db_query("SELECT value FROM settings WHERE setting='defaultlanguage'"), 'Fixture invalid: the default language is not English.');
        foreach (self::UNREAD as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        db_query("UPDATE settings SET value=? WHERE setting='serverlanguages'", true, [self::OLD_LANGUAGES]);
        self::forget(['0008-game-settings-cleanup']);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0009 changes (Maintenance task 12), as a database from before it, such as one installed from
     * v1.1.0-rc.1 or v1.0.0: instantexp stored empty, as their installers stored false, and 0009's ledger row. Valid only
     * while the database holds the fresh install's 0. Each test that calls it runs the step again in its finally, which
     * puts the 0 back.
     */
    private static function undoInstantexp(): void
    {
        self::assertSame([['value' => '0']], db_query("SELECT value FROM settings WHERE setting='instantexp'"), 'Fixture invalid: instantexp is not the fresh install\'s 0.');
        db_query("UPDATE settings SET value='' WHERE setting='instantexp'");
        self::forget(['0009-instantexp-stored-as-shown']);
        $GLOBALS['settings'] = null;
    }

    /**
     * Undo what upgrade step 0010 adds (Maintenance task 19), as a database from before it, such as one installed from
     * v1.1.0-rc.2, v1.1.0-rc.1 or v1.0.0: the mailfromname settings row, and 0010's ledger row. Valid only while the
     * database holds the fresh install's name. Each test that calls it runs the step again in its finally, which puts the
     * row back.
     */
    private static function undoMailFromName(): void
    {
        self::assertSame([['value' => self::NAME]], db_query("SELECT value FROM settings WHERE setting='mailfromname'"), 'Fixture invalid: the sender name is not the fresh install\'s.');
        db_query("DELETE FROM settings WHERE setting='mailfromname'");
        self::forget(['0010-mail-from-name']);
        $GLOBALS['settings'] = null;
    }

    /** The tables steps 0011 and 0012 write a bundled module's rows in (Maintenance tasks 26 and 28). */
    private const array HABERDASHER_TABLES = ['modules', 'module_settings', 'module_hooks'];

    /**
     * The installed test database's rows of each module whose step a test undoes (Deimos' Haberdashery's for 0011,
     * Multiple Cities' for 0012), by module, kept while the test runs.
     * @var array<string, array<string, list<array<string, mixed>>>>
     */
    private static array $installedModules = [];

    /** @return array<string, list<array<string, mixed>>> $module's rows in each table its step writes, in a stable order */
    private static function moduleRows(string $module): array
    {
        $rows = [];
        foreach (self::HABERDASHER_TABLES as $table) {
            $rows[$table] = db_query('SELECT * FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]);
            usort($rows[$table], static fn (array $a, array $b): int => strcmp((string)json_encode($a), (string)json_encode($b)));
        }
        return $rows;
    }

    /**
     * A snapshot without $module's rows in the tables its step writes, for a test's "no other table changed": the
     * module's keep function checks those rows on their own.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutModule(array $snapshot, string $module): array
    {
        foreach (self::HABERDASHER_TABLES as $table) {
            $snapshot['rows'][$table] = array_values(array_filter($snapshot['rows'][$table],
                static fn (string $row): bool => json_decode($row, true, 512, JSON_THROW_ON_ERROR)['modulename'] !== $module));
        }
        return $snapshot;
    }

    /**
     * Undo what $step adds, as a database from before it: $module's row in modules, its settings and its hooks, and the
     * step's ledger row. The installed test database's rows are kept, for keepModule() to check the step against and to
     * put back. Valid only while the module is installed at $version with its hooks. A player's preferences for it are
     * left where they are: the step neither reads nor writes them.
     */
    private static function undoModule(string $module, string $step, string $version, string $name): void
    {
        $rows = self::moduleRows($module);
        self::assertCount(1, $rows['modules'], 'Fixture invalid: ' . $name . ' is not installed.');
        self::assertSame($version, $rows['modules'][0]['version'], 'Fixture invalid: ' . $name . ' is not at its version.');
        self::assertNotSame([], $rows['module_hooks'], 'Fixture invalid: ' . $name . ' has no hooks.');
        self::$installedModules[$module] = $rows;
        foreach (self::HABERDASHER_TABLES as $table) db_query('DELETE FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]);
        self::forget([$step]);
        unset($GLOBALS['module_settings'][$module]);
    }

    /**
     * After an upgrade that ran $module's step: it is installed as the fresh install installs it, active ('1') or not
     * ('0') as $active says the fresh install leaves it. Its row is the fresh install's: installed by "Installer", with
     * the infokeys of its getmoduleinfo(), and otherwise the installed row but for its install time. Its settings are
     * their declared defaults, and its hooks are the installed ones. The installed database's rows are then put back,
     * so that every other value of the upgraded database is compared with the installed one exactly.
     */
    private static function keepModule(string $module, string $step, string $active, string $name): void
    {
        $made = self::moduleRows($module);
        self::assertCount(1, $made['modules'], 'step ' . $step . ' installed ' . $name);
        $row = $made['modules'][0];
        require_once dirname(__DIR__, 2) . '/modules/' . $module . '.php';
        $info = ($module . '_getmoduleinfo')();
        self::assertSame([$active, 'Installer', '|' . implode('|', array_keys($info)) . '|'], [(string)$row['active'], $row['installedby'], $row['infokeys']],
            'step ' . $step . ' installed it as the fresh install does, ' . ($active === '1' ? 'and activated it' : 'and left it inactive'));
        $kept = (array)self::$installedModules[$module]['modules'][0];
        foreach (['active', 'installedby', 'infokeys', 'installdate'] as $column) unset($row[$column], $kept[$column]);
        self::assertSame($kept, $row, 'its row is otherwise the installed one\'s');
        $defaults = [];
        foreach ($info['settings'] as $key => $descriptor) {
            if (!is_string($key)) continue;
            $parts = explode('|', $descriptor, 2);
            if (isset($parts[1])) $defaults[$key] = $parts[1];
        }
        ksort($defaults);
        self::assertSame($defaults, array_column(db_query('SELECT setting,value FROM module_settings WHERE modulename=? ORDER BY setting', true, [$module]), 'value', 'setting'), 'its settings are their declared defaults');
        self::assertSame(self::$installedModules[$module]['module_hooks'], $made['module_hooks'], 'its hooks are the installed ones');
        self::restoreModule($module);
    }

    /** The installed test database's rows of $module back, whatever a failure left (each test's finally). */
    private static function restoreModule(string $module): void
    {
        if (!isset(self::$installedModules[$module])) return;
        foreach (self::$installedModules[$module] as $table => $rows) {
            db_query('DELETE FROM ' . db_identifier($table) . ' WHERE modulename=?', true, [$module]);
            foreach ($rows as $row) {
                db_query('INSERT INTO ' . db_identifier($table) . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
        }
        unset($GLOBALS['module_settings'][$module]);
    }

    /**
     * Step 0011 (Maintenance task 26): Deimos' Haberdashery, which the fresh install activates (the installed test
     * database has it inactive, because FreshInstallTest's last install chose no modules, and ModuleCertificationTest
     * reinstalled it through the module manager).
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutHaberdasher(array $snapshot): array { return self::withoutModule($snapshot, 'haberdasher'); }
    private static function undoHaberdasher(): void { self::undoModule('haberdasher', '0011-haberdasher', '2.6', "Deimos' Haberdashery"); }
    private static function keepHaberdasher(): void { self::keepModule('haberdasher', '0011-haberdasher', '1', "Deimos' Haberdashery"); }
    private static function restoreHaberdasher(): void { self::restoreModule('haberdasher'); }

    /**
     * Step 0012 (Maintenance task 28): Multiple Cities, which the fresh install installs and leaves inactive, because
     * 1.1.2's installer left it off the recommended list (Jim's decision of 2026-12-20).
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutCities(array $snapshot): array { return self::withoutModule($snapshot, 'cities'); }
    private static function undoCities(): void { self::undoModule('cities', '0012-cities', '1.0', 'Multiple Cities'); }
    private static function keepCities(): void { self::keepModule('cities', '0012-cities', '0', 'Multiple Cities'); }
    private static function restoreCities(): void { self::restoreModule('cities'); }

    /**
     * Step 0013 (Maintenance task 31): Thornquill's Gallery, which the fresh install activates, as it is on
     * resurrection_recommended_modules() (Jim's decisions of 2026-12-19 and 2026-12-20).
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutGallery(array $snapshot): array { return self::withoutModule($snapshot, 'gallery'); }
    private static function undoGallery(): void
    {
        // The setting linklevel, which a database from before step 0021 has, went with the module; the step installs the gallery without it.
        db_query("DELETE FROM module_settings WHERE modulename='gallery' AND setting='linklevel'");
        self::undoModule('gallery', '0013-gallery', '1.2', "Thornquill's Gallery");
    }
    private static function keepGallery(): void { self::keepModule('gallery', '0013-gallery', '1', "Thornquill's Gallery"); }
    private static function restoreGallery(): void { self::restoreModule('gallery'); }

    /**
     * Step 0015 (Maintenance task 87): The Lodge's Book, which the fresh install activates, as it is on
     * resurrection_recommended_modules() (Jim's decision of 2026-12-25). Its step also pays each account 25 points for each
     * dragon kill, so undoing it is valid only while no account of the installed test database has one.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutLodgebook(array $snapshot): array { return self::withoutModule($snapshot, 'lodgebook'); }
    private static function undoLodgebook(): void
    {
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE dragonkills>0'), 'Fixture invalid: an account has a dragon kill, which step 0015 would pay.');
        self::undoModule('lodgebook', '0015-lodgebook', '1.0', "The Lodge's Book");
    }
    private static function keepLodgebook(): void { self::keepModule('lodgebook', '0015-lodgebook', '1', "The Lodge's Book"); }
    private static function restoreLodgebook(): void { self::restoreModule('lodgebook'); }

    /**
     * Step 0016 (Maintenance task 77): bans.ipfilter, 40 letters, back to the 15 every install before it made, and its ledger row
     * removed. Valid only while no ban of the installed test database is longer.
     */
    private static function undoBanAddress(): void
    {
        self::assertSame([], db_query('SELECT ipfilter FROM bans WHERE CHAR_LENGTH(ipfilter)>15'), 'Fixture invalid: a ban on a long address.');
        self::assertSame('varchar(40)', self::banAddressType(), 'Fixture invalid: bans.ipfilter is not the fresh install\'s.');
        db_query("ALTER TABLE bans MODIFY COLUMN ipfilter varchar(15) NOT NULL DEFAULT ''");
        self::forget(['0016-ban-address-length']);
    }

    private static function banAddressType(): string { return (string)array_column(db_query('SHOW COLUMNS FROM bans'), 'Type', 'Field')['ipfilter']; }

    /** Put back what undoBanAddress() took, if a failure left it: the step changes only a column that is shorter. */
    private static function restoreBanAddress(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0016-ban-address-length')['apply'])(); }

    /**
     * A snapshot without the bans table's own shape, which step 0016 changes; its rows stay.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutBanAddress(array $snapshot): array
    {
        unset($snapshot['tables']['bans']);
        return $snapshot;
    }

    /**
     * Step 0017 (Maintenance task 89): settings.value back to the varchar(255) and accounts.hashorse back to the tinyint every install
     * before it made, the graveyard's bat god back to 1.1.2's own spelling, and its ledger row removed. Valid only while no setting of the
     * installed test database is longer and nobody has a mount above 255.
     */
    private static function undoLongerValues(): void
    {
        self::assertSame([], db_query('SELECT setting FROM settings WHERE CHAR_LENGTH(value)>255'), 'Fixture invalid: a long setting.');
        self::assertSame([], db_query('SELECT acctid FROM accounts WHERE hashorse>255'), 'Fixture invalid: a mount above 255.');
        self::assertSame(['text', self::columnType('mounts', 'mountid')], self::longerTypes(), 'Fixture invalid: a column is not the fresh install\'s.');
        self::assertSame([['creatureid' => '221']], db_query("SELECT creatureid FROM creatures WHERE creaturename='Vampirus, the Bat God'"), 'Fixture invalid: the bat god is not the fresh install\'s.');
        db_query("ALTER TABLE settings MODIFY COLUMN value varchar(255) NOT NULL DEFAULT ''");
        db_query("ALTER TABLE accounts MODIFY COLUMN hashorse tinyint(4) unsigned NOT NULL DEFAULT '0'");
        db_query("UPDATE creatures SET creaturename='Vampirus,the Bat God' WHERE creatureid=221");
        self::forget(['0017-longer-values-and-a-comma']);
    }

    private static function columnType(string $table, string $column): string { return (string)array_column(db_query('SHOW COLUMNS FROM ' . $table), 'Type', 'Field')[$column]; }

    /** @return array{string, string} the two columns step 0017 changes */
    private static function longerTypes(): array { return [self::columnType('settings', 'value'), self::columnType('accounts', 'hashorse')]; }

    /** Put back what undoLongerValues() took, if a failure left it: the step changes only what is still as it was before it. */
    private static function restoreLongerValues(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0017-longer-values-and-a-comma')['apply'])(); }

    /**
     * A snapshot without what step 0017 changes: the two columns' own definitions, and the comma in one creature's name. Every other
     * column and every row stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutLongerValues(array $snapshot): array
    {
        foreach ([['settings', 'value'], ['accounts', 'hashorse']] as [$table, $column]) {
            foreach ($snapshot['tables'][$table]['columns'] as $place => $row) if ($row['name'] === $column) $snapshot['tables'][$table]['columns'][$place] = [$column, 'step 0017'];
        }
        $snapshot['rows']['creatures'] = str_replace('"Vampirus,the Bat God"', '"Vampirus, the Bat God"', $snapshot['rows']['creatures']);
        return $snapshot;
    }

    /**
     * What step 0018 (Maintenance task 95) makes, in its order, each with what takes it away again. Undone from the last to the first, so that a
     * key goes before its column.
     */
    private const array ONE_FEED_CHANGES = [
        'commentary.parent' => 'ALTER TABLE commentary DROP COLUMN parent',
        'commentary.comment' => "ALTER TABLE commentary MODIFY COLUMN comment varchar(200) NOT NULL DEFAULT ''",
        'the key on parent' => 'ALTER TABLE commentary DROP KEY parent',
        'the key on author and parent' => 'ALTER TABLE commentary DROP KEY author',
        'moderatedcomments.commentid' => 'ALTER TABLE moderatedcomments DROP COLUMN commentid',
        'moderatedcomments.author' => 'ALTER TABLE moderatedcomments DROP COLUMN author',
        'moderatedcomments.byauthor' => 'ALTER TABLE moderatedcomments DROP COLUMN byauthor',
        'the key on commentid' => 'ALTER TABLE moderatedcomments DROP KEY commentid',
        'commentary_likes' => 'DROP TABLE commentary_likes',
        'commentary_reports' => 'DROP TABLE commentary_reports',
        'commentary_taken' => 'DROP TABLE commentary_taken',
        'account_follows' => 'DROP TABLE account_follows',
        'account_blocks' => 'DROP TABLE account_blocks',
    ];

    /**
     * A database from before step 0018, or, with $made, one whose run stopped after that many of its changes; and its ledger row removed. Valid
     * only while nothing is lost by it: no reply, no line of more than 200 letters, no record with a number, and the five tables empty.
     */
    private static function undoOneFeed(int $made = 0): void
    {
        self::assertSame([], db_query('SELECT commentid FROM commentary WHERE parent<>0 OR CHAR_LENGTH(comment)>200'), 'Fixture invalid: a reply, or a long line.');
        self::assertSame([], db_query('SELECT modid FROM moderatedcomments WHERE commentid<>0 OR author<>0 OR byauthor<>0'), 'Fixture invalid: a record with its numbers.');
        foreach (['commentary_likes', 'commentary_reports', 'commentary_taken', 'account_follows', 'account_blocks'] as $table) self::assertSame([], db_query('SELECT * FROM ' . $table), "Fixture invalid: $table has rows.");
        foreach (array_reverse(array_slice(self::ONE_FEED_CHANGES, $made)) as $undo) db_query($undo);
        self::forget(['0018-one-feed-ground']);
    }

    /** Put back what undoOneFeed() took, if a failure left it: the step makes only what is missing. */
    private static function restoreOneFeed(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0018-one-feed-ground')['apply'])(); }

    /**
     * A snapshot without what step 0018 makes: the two tables' own shape, their new columns' values, and its five tables. Every line and every
     * record stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutOneFeed(array $snapshot): array
    {
        $snapshot = self::withoutTheFeed($snapshot);
        $snapshot = self::withoutPlayersPage($snapshot);
        foreach (['commentary', 'moderatedcomments', 'commentary_likes', 'commentary_reports', 'commentary_taken', 'account_follows', 'account_blocks'] as $table) unset($snapshot['tables'][$table]);
        foreach (['commentary_likes', 'commentary_reports', 'commentary_taken', 'account_follows', 'account_blocks'] as $table) unset($snapshot['rows'][$table]);
        if (isset($snapshot['rows'])) {
            $snapshot['rows']['commentary'] = preg_replace('/,"parent":"0"\}\z/', '}', $snapshot['rows']['commentary']);
            $snapshot['rows']['moderatedcomments'] = preg_replace('/,"commentid":"0","author":"0","byauthor":"0"\}\z/', '}', $snapshot['rows']['moderatedcomments']);
        }
        return self::withoutHalf($snapshot);
    }

    /** A database from before step 0019 (Maintenance task 96): the older limit's setting, as every install before it stored it, and the step's ledger row removed. */
    private static function undoHalf(): void
    {
        self::assertSame([], db_query("SELECT setting FROM settings WHERE setting='postinglimit'"), 'Fixture invalid: the install has the older limit.');
        db_query("INSERT INTO settings (setting,value) VALUES ('postinglimit','1')");
        self::forget(['0019-half-of-a-place']);
    }

    /** Take away what undoHalf() put back, if a failure left it. */
    private static function restoreHalf(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0019-half-of-a-place')['apply'])(); }

    /**
     * A snapshot without the row step 0019 deletes. Every other row stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutHalf(array $snapshot): array
    {
        if (isset($snapshot['rows']['settings'])) $snapshot['rows']['settings'] = array_values(array_filter($snapshot['rows']['settings'], static fn (string $row): bool => !str_contains($row, '"postinglimit"')));
        return $snapshot;
    }

    /** What step 0020 makes, its four changes in its order, each with what undoes it. Every reply's answered holds a number until it is filled. */
    private const array THE_FEED_CHANGES = [
        'commentary.answered' => 'ALTER TABLE commentary DROP COLUMN answered',
        'whose post each reply answers' => 'UPDATE commentary SET answered=0',
        'the key on answered' => 'ALTER TABLE commentary DROP KEY answered',
        'account_feed' => 'DROP TABLE account_feed',
    ];

    /**
     * A database from before step 0020 (Maintenance task 97), or, with $made, one whose run stopped after that many of its changes; and its ledger row removed. Valid only
     * while nobody has read a reply.
     */
    private static function undoTheFeed(int $made = 0): void
    {
        self::assertSame([], db_query('SELECT * FROM account_feed'), 'Fixture invalid: account_feed has rows.');
        foreach (array_reverse(array_slice(self::THE_FEED_CHANGES, $made)) as $undo) db_query($undo);
        self::forget(['0020-the-feed']);
    }

    /** Put back what undoTheFeed() took, if a failure left it: the step makes only what is missing. */
    private static function restoreTheFeed(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0020-the-feed')['apply'])(); }

    /**
     * A snapshot without what step 0020 makes: commentary's own shape, its new column's values, and account_feed. Every line stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutTheFeed(array $snapshot): array
    {
        unset($snapshot['tables']['commentary'], $snapshot['tables']['account_feed'], $snapshot['rows']['account_feed']);
        if (isset($snapshot['rows']['commentary'])) $snapshot['rows']['commentary'] = preg_replace('/,"answered":"\d+"\}\z/', '}', $snapshot['rows']['commentary']);
        return $snapshot;
    }

    /** What step 0021 makes, its changes in their order, each with what undoes it (Maintenance task 98). A player's motto and links are the test's own. */
    private const array PLAYERS_PAGE_CHANGES = [
        'account_pages' => 'DROP TABLE account_pages',
        'account_page_reports' => 'DROP TABLE account_page_reports',
        "the setting linklevel, the game's" => "DELETE FROM settings WHERE setting='linklevel'",
        "the setting linklevel, the gallery's" => "INSERT INTO module_settings (modulename,setting,value) SELECT 'gallery','linklevel','5' FROM modules WHERE modulename='gallery' ON DUPLICATE KEY UPDATE value=module_settings.value",
    ];

    /**
     * A database from before step 0021 (Maintenance task 98), or, with $made, one whose run stopped after that many of its changes; and its ledger row removed. Valid only
     * while nobody has put anything on their page.
     */
    private static function undoPlayersPage(int $made = 0): void
    {
        foreach (['account_pages', 'account_page_reports'] as $table) self::assertSame([], db_query('SELECT * FROM ' . $table), "Fixture invalid: $table has rows.");
        // Step 0022 is on top of it.
        self::undoStaffsSide();
        foreach (array_reverse(array_slice(self::PLAYERS_PAGE_CHANGES, $made)) as $undo) db_query($undo);
        self::forget(['0021-a-players-page']);
    }

    /** Put back what undoPlayersPage() took, if a failure left it: the step makes only what is missing. */
    private static function restorePlayersPage(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0021-a-players-page')['apply'])();
        self::restoreStaffsSide();
    }

    /** What step 0022 makes, its four changes in their order, each with what undoes it (Maintenance task 99). */
    private const array STAFFS_SIDE_CHANGES = [
        'moderatedcomments.reason' => 'ALTER TABLE moderatedcomments DROP COLUMN reason',
        'moderatedcomments.banned' => 'ALTER TABLE moderatedcomments DROP COLUMN banned',
        'account_page_reports.was' => 'ALTER TABLE account_page_reports DROP COLUMN `was`',
        'moderatedpages' => 'DROP TABLE moderatedpages',
    ];

    /**
     * A database from before step 0022 (Maintenance task 99), or, with $made, one whose run stopped after that many of its changes; and its ledger row removed. Valid only
     * while staff took nothing off a page.
     */
    private static function undoStaffsSide(int $made = 0): void
    {
        self::assertSame([], db_query('SELECT * FROM moderatedpages'), 'Fixture invalid: moderatedpages has rows.');
        // Step 0023 is on top of it.
        self::undoNamesCalled();
        foreach (array_reverse(array_slice(self::STAFFS_SIDE_CHANGES, $made)) as $undo) db_query($undo);
        self::forget(['0022-the-staffs-side']);
    }

    /** Put back what undoStaffsSide() took, if a failure left it: the step makes only what is missing. */
    private static function restoreStaffsSide(): void
    {
        (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0022-the-staffs-side')['apply'])();
        self::restoreNamesCalled();
    }

    /** What step 0023 makes, its one change with what undoes it (Maintenance task 100). */
    private const array NAMES_CALLED_CHANGES = ['commentary_names' => 'DROP TABLE commentary_names'];

    /**
     * A database from before step 0023 (Maintenance task 100), or, with $made, one whose run stopped after its change; and its ledger row removed. Valid only while no line calls
     * anybody.
     */
    private static function undoNamesCalled(int $made = 0): void
    {
        self::assertSame([], db_query('SELECT * FROM commentary_names'), 'Fixture invalid: commentary_names has rows.');
        foreach (array_reverse(array_slice(self::NAMES_CALLED_CHANGES, $made)) as $undo) db_query($undo);
        // Step 0024 is on top of it, and an install has nothing for it to move.
        self::forget(['0023-names-called', '0024-the-old-board-goes']);
    }

    /** Put back what undoNamesCalled() took, if a failure left it: the step makes only what is missing. */
    private static function restoreNamesCalled(): void { (StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0023-names-called')['apply'])(); }

    /**
     * A snapshot without what step 0022 makes: the two tables' own shape, their new columns' values, and moderatedpages, and without step 0023's table. Every record and every report stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutStaffsSide(array $snapshot): array
    {
        unset($snapshot['tables']['moderatedcomments'], $snapshot['tables']['account_page_reports'], $snapshot['tables']['moderatedpages'], $snapshot['rows']['moderatedpages'], $snapshot['tables']['commentary_names'], $snapshot['rows']['commentary_names']);
        if (isset($snapshot['rows']['moderatedcomments'])) $snapshot['rows']['moderatedcomments'] = preg_replace('/,"reason":"","banned":"0"\}\z/', '}', $snapshot['rows']['moderatedcomments']);
        if (isset($snapshot['rows']['account_page_reports'])) $snapshot['rows']['account_page_reports'] = preg_replace('/,"was":null\}\z/', '}', $snapshot['rows']['account_page_reports']);
        return $snapshot;
    }

    /**
     * A snapshot without what step 0021 makes or takes: its two tables and the setting linklevel, the game's and the gallery's. Every other row stays.
     * @param array{tables: array<string, mixed>, rows: array<string, list<string>>} $snapshot
     * @return array{tables: array<string, mixed>, rows: array<string, list<string>>}
     */
    private static function withoutPlayersPage(array $snapshot): array
    {
        $snapshot = self::withoutStaffsSide($snapshot);
        foreach (['account_pages', 'account_page_reports'] as $table) unset($snapshot['tables'][$table], $snapshot['rows'][$table]);
        foreach (['settings', 'module_settings'] as $table) {
            if (isset($snapshot['rows'][$table])) $snapshot['rows'][$table] = array_values(array_filter($snapshot['rows'][$table], static fn (string $row): bool => !str_contains($row, '"linklevel"')));
        }
        return $snapshot;
    }

    /**
     * The three seed values step 0003 rewrites, back to the broken bytes a v1.0.0-rc.1 install wrote (its own
     * installer's lines: master 5, serverlanguages, the nasty word list), and 0003's ledger row removed. Valid only
     * while they hold the fresh install's values.
     */
    private static function undoSeedText(): void
    {
        foreach (self::seedText() as [$sql, $fixed, $broken, $read]) {
            self::assertSame($fixed, $read(), 'Fixture invalid: a seed value is not the fresh install\'s.');
            db_query($sql, true, [$broken]);
            self::assertSame($broken, $read());
        }
        self::forget(['0003-utf8-seed-text']);
    }

    /** @return list<array{string, string, string, \Closure(): string}> each seed row: its UPDATE, the fixed value, rc.1's value, a reader */
    private static function seedText(): array
    {
        $rc1 = (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show v1.0.0-rc.1:lib/installer/installer_sqlstatements.php');
        self::assertStringContainsString("VALUES (5,'Un\u{FFFD}lith'", $rc1, 'v1.0.0-rc.1 seeds master 5 with the replacement character');
        preg_match('/VALUES \("(\*damn\*[^"]*)", "nasty"\)/', $rc1, $words);
        preg_match("/'serverlanguages','([^']*)'/", $rc1, $languages);
        self::assertCount(2, $words);
        self::assertCount(2, $languages);
        $value = static fn (string $sql): \Closure => static fn (): string => (string)(db_query($sql)[0]['v'] ?? '');
        return [
            ['UPDATE masters SET creaturename=? WHERE creatureid=5', 'Unélith', 'Un' . "\u{FFFD}" . 'lith', $value('SELECT creaturename AS v FROM masters WHERE creatureid=5')],
            ["UPDATE settings SET value=? WHERE setting='serverlanguages'", 'en,English,fr,Français,dk,Danish,de,Deutsch,es,Español,it,Italian', $languages[1], $value("SELECT value AS v FROM settings WHERE setting='serverlanguages'")],
            ["UPDATE nastywords SET words=? WHERE type='nasty'", str_replace('kyrp' . "\u{FFFD}" . '*', 'kyrpä*', $words[1]), $words[1], $value("SELECT words AS v FROM nastywords WHERE type='nasty'")],
        ];
    }

    public function testAccountMailStepMatchesTheFreshInstall(): void
    {
        // Phase 6 task 13a: the first real step. On a database without it, the upgrade brings back exactly the fresh
        // install's schema and rows; run again, it changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        try {
            self::undoAccountMail(['account_tokens', 'account_mail_log', 'emailverified']);
            $old = resurrection_database_snapshot();
            self::assertArrayNotHasKey('account_tokens', $old['tables']);
            self::assertArrayNotHasKey('account_mail_log', $old['tables']);
            self::assertNotContains('emailverified', array_column($old['tables']['accounts']['columns'], 'name'));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', '- step 0001-account-mail: Add account mail: the account_tokens and account_mail_log tables and the accounts.emailverified column',
                '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account', '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)',
                '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in', '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender', '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default', '- step 0007-update-check: Add the update check setting (update_check), on by default', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'],
                $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', '- step 0001-account-mail: Add account mail: the account_tokens and account_mail_log tables and the accounts.emailverified column',
                '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account', '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)',
                '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in', '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender', '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default', '- step 0007-update-check: Add the update check setting (update_check), on by default', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0001-account-mail', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 24 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: the database is current and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0001-account-mail')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            // The sign-in limits undoAccountMail() removed, if a failure left them out (0002 adds only missing rows), and
            // the seed text it set back (0003 changes only the broken values), and the install's own form secret, and the
            // limit rows and mail index it removed (0005 adds only what is missing), the banner it set back (0006
            // changes only 1.1.2's default), and the suite's update check setting it removed.
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its definitions out and reads none from shared code.
        $source = (string)file_get_contents($real . '/0001-account-mail.php');
        foreach (['resurrection_', 'require', 'include', 'table_create', 'descriptor'] as $shared) self::assertStringNotContainsString($shared, $source);
    }

    public function testSignInLimitsStepAddsMissingRowsAndKeepsAChangedOne(): void
    {
        // Phase 6 task 18's fix: the fresh install stores the three sign-in limits; a database installed from
        // v1.0.0-rc.1 has no rows. Step 0002 adds each missing row with its default, so the upgraded database matches
        // the fresh install; it keeps a row that exists, whatever its value, changes no other row, and a rerun changes
        // nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $names = ['signin_fail_pair', 'signin_fail_address', 'signin_fail_account'];
        $limits = static fn (): array => array_column(db_query("SELECT setting,value FROM settings WHERE setting IN ('signin_fail_pair','signin_fail_address','signin_fail_account') ORDER BY setting"), 'value', 'setting');
        $remove = static function (array $settings): void { foreach ($settings as $setting) db_query('DELETE FROM settings WHERE setting=?', true, [$setting]); };
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $saved = $limits();
        $original = resurrection_database_snapshot();
        try {
            // The test database is installed fresh: its limits are the defaults, so it is the fresh install to match.
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '20', 'signin_fail_pair' => '5'], $saved, 'Fixture invalid: the limits are not the defaults.');
            $fresh = self::withoutLedgerTimes();
            // A database from before the step: no rows, and 0002 not recorded; so from before 0003 too (Phase 6 task 20),
            // and from before 0004 (Maintenance task 2), 0005 (Maintenance task 4), 0006 (Maintenance task 5), 0007
            // (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12).
            $remove($names);
            self::forget(['0002-signin-limits']);
            // And from before 0009 and 0008, undone first: 0008 replaces the list 0003 writes.
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            self::undoSeedText();
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            $GLOBALS['settings'] = null;
            $old = resurrection_database_snapshot();
            self::assertSame([], $limits());
            self::assertSame('behind', resurrection_database_state());
            $pending = '- step 0002-signin-limits: Add the sign-in limit settings with their defaults: signin_fail_pair, signin_fail_address and signin_fail_account';
            $seed = '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)';
            $secret = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
            $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
            $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
            $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
            self::assertSame(['Pending:', $pending, $seed, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $seed, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 23 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator already set the pair limit to 8 and the address limit to its lowest, 5, and one row is
            // missing: the step adds only the missing row, keeps both values, and changes no other row.
            db_query("UPDATE settings SET value='8' WHERE setting='signin_fail_pair'");
            db_query("UPDATE settings SET value='5' WHERE setting='signin_fail_address'");
            $remove(['signin_fail_account']);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '5', 'signin_fail_pair' => '8'], $limits());
            $added = array_values(array_diff($after['rows']['settings'], $before['rows']['settings']));
            self::assertSame([json_encode(['setting' => 'signin_fail_account', 'value' => '50'])], $added);
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            self::assertSame(['signin_fail_account' => '50', 'signin_fail_address' => '5', 'signin_fail_pair' => '8'], $limits(), 'a rerun keeps them');
        } finally {
            $remove($names);
            foreach ($saved as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table.
        $source = (string)file_get_contents($real . '/0002-signin-limits.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['signin_fail_pair' => '5', 'signin_fail_address' => '20', 'signin_fail_account' => '50']", $source);
    }

    public function testSeedTextStepFixesTheBrokenValuesAndLeavesAnEditedOne(): void
    {
        // Phase 6 task 20 (R9): v1.0.0-rc.1 seeded master 5, serverlanguages and the nasty word list with U+FFFD where
        // 1.1.2 had Latin-1 letters. Step 0003 writes the text 1.1.2 meant wherever the row still holds exactly rc.1's
        // value, so the upgraded database matches the fresh install; a value an administrator edited is left alone, no
        // other row changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $seed = self::seedText();
        try {
            // A database from before 0003 is from before 0004 (Maintenance task 2), 0005 (Maintenance task 4), 0006
            // (Maintenance task 5), 0007 (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12)
            // too; 0009 and 0008 are undone first, because 0008 replaces the list 0003 writes.
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            self::undoSeedText();
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            $old = resurrection_database_snapshot();
            self::assertSame('behind', resurrection_database_state());
            $pending = '- step 0003-utf8-seed-text: Write the UTF-8 text 1.1.2 meant into three seed values: master 5 (Unélith), serverlanguages (Français, Español) and the nasty word list (kyrpä*)';
            $secret = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
            $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
            $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
            $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
            self::assertSame(['Pending:', $pending, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $secret, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0003-utf8-seed-text', '- applied and recorded step 0004-anonymous-form-secret',
                '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 22 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // serverlanguages ends English only: step 0008 (Maintenance task 11) replaces 0003's list, the old default.
            foreach ($seed as $n => [, $fixed, , $read]) self::assertSame($n === 1 ? self::LANGUAGES : $fixed, $read());
            self::assertSame('Unélith', $seed[0][3]());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator renamed master 5 (to a name that still carries the replacement character) and edited the
            // word list; serverlanguages is still rc.1's. The step fixes only serverlanguages and keeps both edits.
            foreach ($seed as [$sql, , $broken]) db_query($sql, true, [$broken]);
            $renamed = 'Un' . "\u{FFFD}" . 'lith the Wise';
            db_query($seed[0][0], true, [$renamed]);
            $words = $seed[2][2] . ' extra';
            db_query($seed[2][0], true, [$words]);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame($renamed, $seed[0][3]());
            self::assertSame($seed[1][1], $seed[1][3]());
            self::assertSame($words, $seed[2][3]());
            $changed = array_keys(array_filter($after['rows'], static fn (array $rows, string $table): bool => $rows !== $before['rows'][$table], ARRAY_FILTER_USE_BOTH));
            self::assertSame(['settings'], $changed, 'only the settings row changed');
            self::assertCount(1, array_diff($after['rows']['settings'], $before['rows']['settings']));
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::assertSame($after, resurrection_database_snapshot(), 'a rerun changes nothing');
        } finally {
            foreach ($seed as [$sql, $fixed]) db_query($sql, true, [$fixed]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out and reads none from shared code; the installer seeds the fixed text.
        $source = (string)file_get_contents($real . '/0003-utf8-seed-text.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE'] as $shared) self::assertStringNotContainsString($shared, $source);
        $installer = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_sqlstatements.php');
        self::assertStringNotContainsString("\u{FFFD}", $installer);
        foreach (["(5,'Unélith'", 'fr,Français', 'es,Español', ' kyrpä* '] as $text) self::assertStringContainsString($text, $installer);
    }

    public function testFormSecretStepAddsTheSecretAndKeepsAWellFormedOne(): void
    {
        // Maintenance task 2: the fresh install stores the anonymous form secret (32 random bytes as 64 hex characters,
        // the anon_form_secret setting); a database installed from v1.0.0 has no row. Step 0004 adds one, with its own
        // random value, so the upgraded database holds what a fresh install does. It keeps a well-formed secret, replaces
        // one that is not 64 hex characters (the game would refuse to sign with it), changes no other row, and a rerun
        // changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='anon_form_secret'"), 'value');
        $pending = '- step 0004-anonymous-form-secret: Add the anonymous form secret: 32 random bytes that sign the form tokens of visitors who are not signed in';
        $abuse = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        try {
            // A database from before 0004 is from before 0005 (Maintenance task 4), 0006 (Maintenance task 5), 0007
            // (Maintenance task 7), 0008 (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoFormSecret();
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $abuse, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits',
                '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 21 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepFormSecret();
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, keeps the well-formed secret.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            self::assertSame([self::$formSecret], $read());
            // A value that is not 64 lower-case hex characters is replaced by a new secret; only that row changes, and a
            // rerun keeps the new one.
            foreach (['', str_repeat('g', 64), str_repeat('AB', 32), substr((string)self::$formSecret, 1), self::$formSecret . '0', self::$formSecret . "\n"] as $bad) {
                db_query("UPDATE settings SET value=? WHERE setting='anon_form_secret'", true, [$bad]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
                $after = resurrection_database_snapshot();
                [$made] = $read();
                self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $made, var_export($bad, true));
                self::assertNotSame(self::$formSecret, $made);
                $changed = array_keys(array_filter($after['rows'], static fn (array $rows, string $table): bool => $rows !== $before['rows'][$table], ARRAY_FILTER_USE_BOTH));
                self::assertSame(['settings'], $changed, 'only the settings table changed');
                self::assertSame([json_encode(['setting' => 'anon_form_secret', 'value' => $made])], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
                self::assertSame([json_encode(['setting' => 'anon_form_secret', 'value' => $bad])], array_values(array_diff($before['rows']['settings'], $after['rows']['settings'])));
                unset($before['rows'], $after['rows']);
                self::assertSame($before, $after, 'no table definition changed');
                (StepCatalog::load($real, '0004-anonymous-form-secret')['apply'])();
                self::assertSame([$made], $read(), 'a rerun keeps it');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step makes its value itself and reads nothing from shared code; the fresh install makes the same row.
        $source = (string)file_get_contents($real . '/0004-anonymous-form-secret.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'echo', 'print', 'error_log'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString('bin2hex(random_bytes(32))', $source);
        $install = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString("['anon_form_secret', bin2hex(random_bytes(32))]", $install);
    }

    public function testAbuseLimitsStepAddsTheSettingsAndTheMailIndexAndKeepsChangedValues(): void
    {
        // Maintenance task 4 (J3): the fresh install stores the five limit settings (sign-ups, comments, player mail) and
        // gives the mail table an index on its sender and time; a database installed from v1.0.0 has neither. Step 0005
        // adds each missing row with its default and the index, so the upgraded database matches the fresh install. It
        // keeps a row that exists, whatever its value, puts right an originator index that holds other columns, changes
        // nothing else, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0005-abuse-limits: Add the limits on sign-ups, comments and player mail: five settings with their defaults (signup_hourly, comment_post_limit, comment_post_window, mail_send_limit, mail_send_window) and an index on mail by sender';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $banner = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        try {
            // A database from before 0005 is from before 0006 (Maintenance task 5), 0007 (Maintenance task 7), 0008
            // (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoAbuseLimits();
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], self::abuseLimits());
            self::assertSame([], self::mailIndex());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $banner, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner',
                '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 20 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            self::assertSame(self::ABUSE_LIMITS, self::abuseLimits());
            self::assertSame(['originator', 'sent'], self::mailIndex());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An administrator already set the comment limit to 3 and the mail window to its longest, a day, and two rows
            // are missing: the step adds only the missing rows, keeps both values, and changes no other row or table.
            db_query("UPDATE settings SET value='3' WHERE setting='comment_post_limit'");
            db_query("UPDATE settings SET value='86400' WHERE setting='mail_send_window'");
            db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','mail_send_limit')");
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            $after = resurrection_database_snapshot();
            $kept = ['comment_post_limit' => '3', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '86400', 'signup_hourly' => '5'];
            self::assertSame($kept, self::abuseLimits());
            self::assertSame([json_encode(['setting' => 'mail_send_limit', 'value' => '10']), json_encode(['setting' => 'signup_hourly', 'value' => '5'])],
                array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            self::assertSame($kept, self::abuseLimits(), 'a rerun keeps them');
            // An index named originator that holds other columns (the sender alone, or the two the other way round) is put
            // right: only the mail table's indexes change, and no row. A rerun changes nothing.
            foreach (['originator', 'sent,originator'] as $columns) {
                db_query('ALTER TABLE mail DROP KEY originator, ADD KEY originator (' . $columns . ')');
                self::assertSame(explode(',', $columns), self::mailIndex());
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
                $after = resurrection_database_snapshot();
                self::assertSame(['originator', 'sent'], self::mailIndex(), $columns);
                self::assertSame($before['rows'], $after['rows'], 'no row changed');
                self::assertSame($upgraded['tables']['mail']['indexes'], $after['tables']['mail']['indexes'], 'the fresh install\'s mail indexes');
                $before['tables']['mail']['indexes'] = $after['tables']['mail']['indexes'] = [];
                self::assertSame($before['tables'], $after['tables'], 'no other definition changed');
                (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
                self::assertSame(['originator', 'sent'], self::mailIndex(), 'a rerun keeps it');
            }
            self::assertSame($upgraded['tables'], resurrection_database_snapshot()['tables']);
        } finally {
            db_query("DELETE FROM settings WHERE setting IN ('signup_hourly','comment_post_limit','comment_post_window','mail_send_limit','mail_send_window')");
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values and its index out, reads none from shared code, and touches only the settings rows and
        // the mail table's index; the fresh install writes the same values and makes the same index.
        $source = (string)file_get_contents($real . '/0005-abuse-limits.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'DROP TABLE', 'DROP COLUMN'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['signup_hourly' => '5', 'comment_post_limit' => '6', 'comment_post_window' => '60', 'mail_send_limit' => '10', 'mail_send_window' => '600']", $source);
        self::assertStringContainsString('ADD KEY originator (originator,sent)', $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        foreach (['"signup_hourly"=>5,', '"comment_post_limit"=>6,', '"comment_post_window"=>60,', '"mail_send_limit"=>10,', '"mail_send_window"=>600,'] as $line) self::assertStringContainsString($line, $defaults);
        self::assertStringContainsString("\$tables['mail']['key-originator'] = ['name' => 'originator', 'type' => 'key', 'columns' => 'originator,sent'];",
            (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php'));
    }

    public function testLoginBannerStepReplacesOnlyTheOldDefault(): void
    {
        // Maintenance task 5 (J7): the fresh install stores a plain welcome as the login banner; a database installed from
        // v1.0.0 holds 1.1.2's "*BETA*" banner. Step 0006 replaces the banner only where it is still exactly that default,
        // byte for byte, so the upgraded database matches the fresh install. A banner an operator wrote is kept, even one
        // that differs from the default only by case or a trailing space (which the settings table's collation would call
        // equal); a missing row is added; no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0006-plain-login-banner: Replace 1.1.2\'s default login banner ("*BETA* This is a BETA of this website ...") with the plain welcome a fresh install stores, only where the stored banner is still exactly that default';
        $check = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $bannerRow = static fn (string $value): string => (string)json_encode(['setting' => 'loginbanner', 'value' => $value]);
        $banner = self::loginBanner();
        try {
            self::assertSame([self::NEW_BANNER], $banner, 'the fresh install stores the plain welcome');
            // A database from before 0006 is from before 0007 (Maintenance task 7), 0008 (Maintenance task 11) and 0009
            // (Maintenance task 12) too.
            self::undoLoginBanner();
            self::undoUpdateCheck();
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([self::OLD_BANNER], self::loginBanner());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, $check, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 19 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            self::assertSame([self::NEW_BANNER], self::loginBanner());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // An operator's own banner is kept, whatever it is: their own words, 1.1.2's default with a color code, a
            // trailing space or other case, or nothing at all. Nothing changes, and a rerun keeps it.
            foreach (['`@Welcome, traveller!`0', '`^' . self::OLD_BANNER . '`0', self::OLD_BANNER . ' ', strtolower(self::OLD_BANNER), str_replace('BETA', 'Beta', self::OLD_BANNER), ''] as $own) {
                db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [$own]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
                self::assertSame($before, resurrection_database_snapshot(), var_export($own, true));
                (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
                self::assertSame([$own], self::loginBanner(), 'a rerun keeps it');
            }
            // 1.1.2's default exactly, from any earlier state: replaced, and only that row changes.
            db_query("UPDATE settings SET value=? WHERE setting='loginbanner'", true, [self::OLD_BANNER]);
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame([$bannerRow(self::NEW_BANNER)], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([$bannerRow(self::OLD_BANNER)], array_values(array_diff($before['rows']['settings'], $after['rows']['settings'])));
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            // No row (the game then reads, and stores, its default): the step adds the fresh install's, and only that row.
            db_query("DELETE FROM settings WHERE setting='loginbanner'");
            $before = resurrection_database_snapshot();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            $after = resurrection_database_snapshot();
            self::assertSame([$bannerRow(self::NEW_BANNER)], array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])));
            self::assertSame([], array_diff($before['rows']['settings'], $after['rows']['settings']), 'no settings row changed or removed');
            unset($before['rows']['settings'], $after['rows']['settings']);
            self::assertSame($before, $after, 'no other table changed');
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            // The banner this test found, whatever it was, so a failure here leaves no value for a later test to find.
            db_query("DELETE FROM settings WHERE setting='loginbanner'");
            foreach ($banner as $value) db_query("INSERT INTO settings (setting,value) VALUES ('loginbanner',?)", true, [$value]);
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table. The fresh
        // install and the home page's fallback hold the new banner, and nothing else in the game holds the old one.
        $source = (string)file_get_contents($real . '/0006-plain-login-banner.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("\$old = '" . self::OLD_BANNER . "';", $source);
        self::assertStringContainsString("\$new = '" . self::NEW_BANNER . "';", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertStringContainsString('"loginbanner"=>"' . self::NEW_BANNER . '",', $defaults);
        $home = (string)file_get_contents(dirname(__DIR__, 2) . '/home.php');
        self::assertStringContainsString('getsetting("loginbanner","' . self::NEW_BANNER . '")', $home);
        foreach ([$defaults, $home] as $file) self::assertStringNotContainsString('This is a BETA of this website', $file);
    }

    public function testUpdateCheckStepAddsTheSettingOnAndKeepsAnExistingOne(): void
    {
        // Maintenance task 7 (Jim's decision of 2026-12-01: the update check is on by default, and a host can turn it off
        // in Game Settings): the fresh install stores update_check '1'; a database installed from v1.0.0 has no row, which
        // the game reads as on. Step 0007 adds the row, on, so the upgraded database holds what a fresh install does. It
        // keeps a row that exists, an administrator's off among them, changes no other row or table, never writes the
        // check's own record (update_check_last), and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $pending = '- step 0007-update-check: Add the update check setting (update_check), on by default';
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='update_check'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'update_check', 'value' => $value]);
        try {
            // A database from before 0007 is from before 0008 (Maintenance task 11) and 0009 (Maintenance task 12) too.
            self::undoUpdateCheck();
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', $pending, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', $pending, self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0007-update-check', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 18 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row a fresh install has, on, and nothing else: no other settings row, and no other table but the
            // ledger's new row.
            // And what step 0008 changes (Maintenance task 11): English only in place of the old list, and the eight rows
            // nothing reads gone; and step 0009 (Maintenance task 12): instantexp 0 in place of empty; and step 0010
            // (Maintenance task 19): the sender name added.
            $after = resurrection_database_snapshot();
            $row = static fn (string $setting, string $value): string => (string)json_encode(['setting' => $setting, 'value' => $value]);
            // And step 0019's, the older limit on talk (Maintenance task 96).
            $removed = [$row('instantexp', ''), $row('postinglimit', '1'), $row('serverlanguages', self::OLD_LANGUAGES)];
            foreach (self::UNREAD as $setting => $value) $removed[] = $row($setting, $value);
            sort($removed, SORT_STRING);
            self::assertSame([$row('instantexp', '0'), $row('linklevel', '5'), $row('mailfromname', self::NAME), $row('serverlanguages', self::LANGUAGES), $settingRow('1')], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame($removed, array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // Step 0011's rows (Maintenance task 26) are checked on their own, by keepHaberdasher(), step 0012's
            // (Maintenance task 28) by keepCities(), step 0013's (Maintenance task 31) by keepGallery(), and step 0014's (Maintenance task 39) is none since Maintenance task 101.
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($old))))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($after))))))), 'no other table changed');
            self::keepUpdateCheck();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            (StepCatalog::load($real, '0007-update-check')['apply'])();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row that exists is kept, whatever it holds: off (an administrator's choice, and the suite's), on, or a
            // value the game reads as on. Nothing changes, and a rerun keeps it.
            foreach (['0', '1', ''] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='update_check'", true, [$value]);
                $before = resurrection_database_snapshot();
                (StepCatalog::load($real, '0007-update-check')['apply'])();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
                (StepCatalog::load($real, '0007-update-check')['apply'])();
                self::assertSame([$value], $read(), 'a rerun keeps it');
            }
            self::assertSame([], db_query("SELECT value FROM settings WHERE setting='update_check_last'"), 'no check record');
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its value out, reads none from shared code, and touches only the settings table; the fresh
        // install writes the same value.
        $source = (string)file_get_contents($real . '/0007-update-check.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['update_check', '1']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertStringContainsString('"update_check"=>1,', $defaults);
    }

    public function testGameSettingsCleanupStepRemovesUnreadRowsAndOffersEnglishOnlyWhereTheListIsTheOldDefault(): void
    {
        // Maintenance task 11: a fresh install no longer stores the eight rows 1.1.2's installer wrote that nothing reads,
        // stores charset as UTF-8, and offers English only; a database installed from v1.1.0-rc.1 (or upgraded from
        // v1.0.0) holds the eight rows and 1.1.2's six-language list. Step 0008 deletes each of the eight that is stored,
        // stores charset as UTF-8 (adding a missing row), and offers English only where serverlanguages still holds
        // exactly the old list and English is the default language (or none is stored), so the upgraded database matches
        // the fresh install. A list an administrator edited is kept, and so is the old list while another language is the
        // default; no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $settingsOf = static fn (array $snapshot): array => array_column(array_map(static fn (string $row): array => json_decode($row, true, 512, JSON_THROW_ON_ERROR), $snapshot['rows']['settings']), 'value', 'setting');
        $set = static function (string $setting, ?string $value): void {
            db_query('DELETE FROM settings WHERE setting=?', true, [$setting]);
            if ($value !== null) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
        };
        $kept = $settingsOf($original);
        $touched = ['charset', 'serverlanguages', 'defaultlanguage', ...array_keys(self::UNREAD)];
        // The rows and values undoGameSettingsCleanup() puts back are the ones a v1.1.0-rc.1 install stored.
        $git = static fn (string $path): string => (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show v1.1.0-rc.1:' . $path);
        $rc1 = $git('lib/installer/installer_default_settings.php');
        foreach (self::UNREAD as $setting => $value) {
            if ($setting === 'newdaycron') continue;
            self::assertMatchesRegularExpression('/^\t"' . $setting . '"=>' . (is_numeric($value) ? $value : '"' . preg_quote($value, '/') . '"') . ',$/m', $rc1, $setting);
        }
        self::assertMatchesRegularExpression('/^\t"newdaycron"=>0,$/m', $rc1);
        $rc1Install = $git('lib/installer/fresh_install.php');
        foreach (["savesetting('charset', 'UTF-8');", "savesetting('newdaycron', 1);", "savesetting('serverlanguages', '" . self::OLD_LANGUAGES . "');"] as $line) {
            self::assertStringContainsString($line, $rc1Install);
        }
        try {
            // A database from before 0008 is from before 0009 (Maintenance task 12) too.
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            self::undoGameSettingsCleanup();
            $old = resurrection_database_snapshot();
            $stored = $settingsOf($old);
            foreach (self::UNREAD as $setting => $value) self::assertSame($value, $stored[$setting] ?? null, $setting);
            self::assertSame(self::OLD_LANGUAGES, $stored['serverlanguages']);
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::CLEANUP, self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 17 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            $stored = $settingsOf(resurrection_database_snapshot());
            foreach (array_keys(self::UNREAD) as $setting) self::assertArrayNotHasKey($setting, $stored);
            self::assertSame([self::LANGUAGES, 'UTF-8', 'en'], [$stored['serverlanguages'], $stored['charset'], $stored['defaultlanguage']]);
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step = StepCatalog::load($real, '0008-game-settings-cleanup')['apply'];
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Each case alone, on the upgraded database: case => [rows before the step, rows after it] (null: no row).
            // charset and serverlanguages are compared byte for byte, though the settings table's collation would call a
            // trailing space or another case equal.
            $cases = [
                'two of the eight, holding values of their own' => [['dictionary' => '/usr/share/dict/american-english', 'notify_every' => '5'], ['dictionary' => null, 'notify_every' => null]],
                'no charset row' => [['charset' => null], ['charset' => 'UTF-8']],
                '1.1.2\'s charset' => [['charset' => 'ISO-8859-1'], ['charset' => 'UTF-8']],
                'UTF-8 in lower case' => [['charset' => 'utf-8'], ['charset' => 'UTF-8']],
                'the old list, English the default' => [['serverlanguages' => self::OLD_LANGUAGES], ['serverlanguages' => self::LANGUAGES, 'defaultlanguage' => 'en']],
                'the old list, no default language stored' => [['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => null], ['serverlanguages' => self::LANGUAGES, 'defaultlanguage' => null]],
                'the old list, German the default' => [['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => 'de'], ['serverlanguages' => self::OLD_LANGUAGES, 'defaultlanguage' => 'de']],
                'an edited list' => [['serverlanguages' => 'en,English,de,Deutsch'], ['serverlanguages' => 'en,English,de,Deutsch']],
                'the old list and a space' => [['serverlanguages' => self::OLD_LANGUAGES . ' '], ['serverlanguages' => self::OLD_LANGUAGES . ' ']],
                'the old list in capitals' => [['serverlanguages' => strtoupper(self::OLD_LANGUAGES)], ['serverlanguages' => strtoupper(self::OLD_LANGUAGES)]],
            ];
            $upgradedSettings = $settingsOf($upgraded);
            foreach ($cases as $case => [$rows, $expected]) {
                foreach ($rows as $setting => $value) $set($setting, $value);
                $before = resurrection_database_snapshot();
                $step();
                $after = resurrection_database_snapshot();
                $values = $settingsOf($after);
                foreach ($expected as $setting => $value) self::assertSame($value, $values[$setting] ?? null, $case . ': ' . $setting);
                self::assertSame(array_diff_key($settingsOf($before), $expected), array_diff_key($values, $expected), $case . ': no other settings row changed');
                unset($before['rows']['settings'], $after['rows']['settings']);
                self::assertSame($before, $after, $case . ': no other table changed');
                $again = resurrection_database_snapshot();
                $step();
                self::assertSame($again, resurrection_database_snapshot(), $case . ': a rerun changes nothing');
                foreach (array_keys($rows + $expected) as $setting) $set($setting, $upgradedSettings[$setting] ?? null);
                self::assertSame($upgraded, resurrection_database_snapshot(), $case . ': put back');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            foreach ($touched as $setting) $set($setting, $kept[$setting] ?? null);
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table; the fresh
        // install stores what it leaves.
        $source = (string)file_get_contents($real . '/0008-game-settings-cleanup.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("\$old = '" . self::OLD_LANGUAGES . "';", $source);
        self::assertStringContainsString("['" . implode("', '", array_keys(self::UNREAD)) . "']", $source);
        $install = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString("savesetting('serverlanguages', '" . self::LANGUAGES . "');", $install);
        self::assertStringContainsString("savesetting('charset', 'UTF-8');", $install);
    }

    public function testInstantexpStepStoresZeroOnlyWhereTheValueIsEmpty(): void
    {
        // Maintenance task 12: every install up to v1.1.0-rc.1 stored instantexp empty (1.1.2's installer default was
        // false), which the game reads as No and Game Settings shows as No, so the first save of the form stored 0 and
        // logged a change nobody made. The fresh install now stores 0. Step 0009 stores 0 where the value is empty
        // exactly, so the upgraded database matches the fresh install, and the game reads it as it read the empty one.
        // Any other value is kept (a single space too, which some collations compare as equal to nothing), a missing row
        // stays missing, no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='instantexp'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'instantexp', 'value' => $value]);
        // The empty value undoInstantexp() puts back is the one v1.1.0-rc.1 and v1.0.0 stored, and the game reads it as No.
        foreach (['v1.1.0-rc.1', 'v1.0.0'] as $tag) {
            $defaults = (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show ' . $tag . ':lib/installer/installer_default_settings.php');
            self::assertSame(2, substr_count($defaults, "\t\"instantexp\"=>false,\n"), $tag);
        }
        $step = StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'];
        try {
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            self::undoInstantexp();
            $old = resurrection_database_snapshot();
            self::assertSame([''], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::INSTANTEXP, self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 16 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row changed, from empty to 0, and nothing else but the ledger's new row (and step 0010's sender name,
            // Maintenance task 19, which a database from before 0009 lacks too).
            $after = resurrection_database_snapshot();
            self::assertSame([$settingRow('0'), (string)json_encode(['setting' => 'linklevel', 'value' => '5']), (string)json_encode(['setting' => 'mailfromname', 'value' => self::NAME])], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame([$settingRow(''), (string)json_encode(['setting' => 'postinglimit', 'value' => '1'])], array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed, but for step 0019\'s');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // Step 0011's rows (Maintenance task 26) are checked on their own, by keepHaberdasher(), step 0012's
            // (Maintenance task 28) by keepCities(), step 0013's (Maintenance task 31) by keepGallery(), and step 0014's (Maintenance task 39) is none since Maintenance task 101.
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($old))))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($after))))))), 'no other table changed');
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // Each stored value alone, on the upgraded database: only the empty one becomes 0; null is no row.
            foreach (['' => '0', ' ' => ' ', '0' => '0', '1' => '1', 'x' => 'x', '00' => '00'] as $stored => $expected) {
                $stored = (string)$stored;
                db_query("UPDATE settings SET value=? WHERE setting='instantexp'", true, [$stored]);
                $before = resurrection_database_snapshot();
                $step();
                $after = resurrection_database_snapshot();
                self::assertSame([(string)$expected], $read(), var_export($stored, true));
                $changed = $stored === (string)$expected ? [] : [$settingRow((string)$expected)];
                self::assertSame($changed, array_values(array_diff($after['rows']['settings'], $before['rows']['settings'])), var_export($stored, true) . ': no other settings row changed');
                unset($before['rows']['settings'], $after['rows']['settings']);
                self::assertSame($before, $after, var_export($stored, true) . ': no other table changed');
                $again = resurrection_database_snapshot();
                $step();
                self::assertSame($again, resurrection_database_snapshot(), var_export($stored, true) . ': a rerun changes nothing');
            }
            db_query("DELETE FROM settings WHERE setting='instantexp'");
            $before = resurrection_database_snapshot();
            $step();
            self::assertSame($before, resurrection_database_snapshot(), 'a missing row stays missing');
            self::assertSame([], $read());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            db_query("INSERT INTO settings (setting,value) VALUES ('instantexp','0') ON DUPLICATE KEY UPDATE value='0'");
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its values out, reads none from shared code, and touches only the settings table's one row;
        // the fresh install stores 0 (the defaults listed it twice, as 1.1.2's did, until maintenance task 18 removed the
        // second; InstallerDefaultsTest checks that each default is named once).
        $source = (string)file_get_contents($real . '/0009-instantexp-stored-as-shown.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'INSERT', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(1, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString(" SET value='0' WHERE setting='instantexp' AND LENGTH(value)=0\"", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, "\t\"instantexp\"=>0,\n"));
        self::assertStringNotContainsString('"instantexp"=>false', $defaults);
    }

    public function testMailFromNameStepAddsTheRowAndKeepsAStoredOne(): void
    {
        // Maintenance task 19: the fresh install stores the sender name for game mail, mailfromname, as "Legend of the
        // Green Dragon"; a database installed from v1.1.0-rc.2, v1.1.0-rc.1 or v1.0.0 has no row. Step 0010 adds the row,
        // so the upgraded database holds what a fresh install does. It keeps a row that exists, whatever it holds (a
        // blank name, which sends the bare address as 1.1.2 did, among them), changes no other row or table, and a rerun
        // changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0010-mail-from-name')['apply'];
        $read = static fn (): array => array_column(db_query("SELECT value FROM settings WHERE setting='mailfromname'"), 'value');
        $settingRow = static fn (string $value): string => (string)json_encode(['setting' => 'mailfromname', 'value' => $value]);
        try {
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::undoMailFromName();
            $old = resurrection_database_snapshot();
            self::assertSame([], $read());
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::FROMNAME, self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 15 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The one row a fresh install has, and nothing else but the ledger's new row.
            $after = resurrection_database_snapshot();
            self::assertSame([(string)json_encode(['setting' => 'linklevel', 'value' => '5']), $settingRow(self::NAME)], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
            self::assertSame([(string)json_encode(['setting' => 'postinglimit', 'value' => '1'])], array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), 'no other settings row changed or removed, but for step 0019\'s');
            unset($old['rows']['settings'], $after['rows']['settings'], $old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            // Step 0011's rows (Maintenance task 26) are checked on their own, by keepHaberdasher(), step 0012's
            // (Maintenance task 28) by keepCities(), step 0013's (Maintenance task 31) by keepGallery(), and step 0014's (Maintenance task 39) is none since Maintenance task 101.
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($old))))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($after))))))), 'no other table changed');
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row that exists is kept, whatever it holds: blank (the bare address), an administrator's own name, a
            // name outside ASCII, the game's name. Nothing changes, and a rerun keeps it.
            foreach (['', 'The Boar\'s Head Inn', 'Légende du Dragon Vert', self::NAME] as $value) {
                db_query("UPDATE settings SET value=? WHERE setting='mailfromname'", true, [$value]);
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), var_export($value, true));
                $step();
                self::assertSame([$value], $read(), 'a rerun keeps it');
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            // The fresh install's name, whatever a failure left: the row is put back as the install stored it.
            db_query("INSERT INTO settings (setting,value) VALUES ('mailfromname',?) ON DUPLICATE KEY UPDATE value=?", true, [self::NAME, self::NAME]);
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step writes its value out, reads none from shared code, and touches only the settings table; the fresh
        // install writes the same value.
        $source = (string)file_get_contents($real . '/0010-mail-from-name.php');
        foreach (['resurrection_', 'require', 'include', 'getsetting', 'savesetting', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP'] as $shared) self::assertStringNotContainsString($shared, $source);
        self::assertSame(2, substr_count($source, "db_prefix('settings')"));
        self::assertStringContainsString("['mailfromname', 'Legend of the Green Dragon']", $source);
        $defaults = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/installer_default_settings.php');
        self::assertSame(1, substr_count($defaults, '"mailfromname"=>"Legend of the Green Dragon",'));
    }

    public function testHaberdasherStepInstallsAndActivatesTheModuleAsTheFreshInstallDoes(): void
    {
        // Maintenance task 26 (Jim's decisions of 2026-12-19): Deimos' Haberdashery is the first module admitted from the
        // archive, and it is on by default, because 1.1.2's recommended list names it. The fresh install installs and
        // activates it; a database installed from v1.1.0 or before has no row for it, and a module upgrade only raises the
        // version of an installed module. Step 0011 installs it through the fresh install's own two functions and
        // activates it, in one transaction, so the upgraded database holds what a fresh install does. A row already
        // there, active or not, is left alone, no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0011-haberdasher')['apply'];
        self::assertContains('haberdasher', resurrection_bundled_modules());
        self::assertContains('haberdasher', resurrection_recommended_modules());
        self::assertSame('2.6', resurrection_bundled_module_versions()['haberdasher']);
        try {
            // Steps 0012 and 0013 come after it, so a database without step 0011 is one from before all three (the ledger's order).
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            $old = resurrection_database_snapshot();
            self::assertSame([], db_query("SELECT modulename FROM modules WHERE modulename='haberdasher'"));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0011-haberdasher',
                '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 14 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The modules' own rows, and nothing else but the ledger's new rows.
            $after = resurrection_database_snapshot();
            unset($old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($old))))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities(self::withoutHaberdasher($after))))))), 'no other table changed');
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row already there is left alone, whatever its state: inactive (as an administrator who turned it off
            // leaves it, and as this database holds it), active, or with its settings and hooks gone. Nothing changes,
            // and a rerun keeps it.
            foreach (['inactive' => static fn () => db_query("UPDATE modules SET active=0 WHERE modulename='haberdasher'"),
                      'active' => static fn () => db_query("UPDATE modules SET active=1 WHERE modulename='haberdasher'"),
                      'no settings or hooks' => static function (): void {
                          db_query("DELETE FROM module_settings WHERE modulename='haberdasher'");
                          db_query("DELETE FROM module_hooks WHERE modulename='haberdasher'");
                      }] as $state => $change) {
                $change();
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state);
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state . ': a rerun keeps it');
                self::restoreHaberdasher();
            }
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step installs the module with the fresh install's own functions, in a transaction of its own, and changes
        // nothing where a row is there; the fresh install calls the same functions, and activates the module because it
        // is on the recommended list.
        $source = (string)file_get_contents($real . '/0011-haberdasher.php');
        self::assertStringContainsString("resurrection_install_bundled_module('haberdasher');", $source);
        self::assertStringContainsString("resurrection_activate_installed_modules(['haberdasher']);", $source);
        self::assertStringContainsString('beginTransaction()', $source);
        self::assertStringContainsString('->commit()', $source);
        self::assertStringContainsString('->rollBack()', $source);
        foreach (['UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'INSERT', 'set_module_setting', 'module_addhook'] as $own) self::assertStringNotContainsString($own, $source);
        $bundled = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/bundled_modules.php');
        self::assertStringContainsString('foreach (resurrection_bundled_modules() as $module) { resurrection_install_bundled_module($module); }', $bundled);
        $install = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/installer/fresh_install.php');
        self::assertStringContainsString('resurrection_install_bundled_modules();', $install);
        self::assertStringContainsString('resurrection_activate_installed_modules(', $install);
    }

    public function testCitiesStepInstallsTheModuleInactiveAsTheFreshInstallDoes(): void
    {
        // Maintenance task 28 (Jim's decisions of 2026-12-20): Multiple Cities is the second module admitted from the
        // archive, bundled and off by default, because 1.1.2's installer left it off its recommended list. The fresh
        // install installs it and leaves it inactive; a database installed before has no row for it, and a module upgrade
        // only raises the version of an installed module. Step 0012 installs it through the fresh install's own function,
        // in one transaction, and activates nothing, so the upgraded database holds what a fresh install does. A row
        // already there, active or not, is left alone, no other row or table changes, and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0012-cities')['apply'];
        self::assertContains('cities', resurrection_bundled_modules());
        self::assertNotContains('cities', resurrection_recommended_modules());
        self::assertSame('1.0', resurrection_bundled_module_versions()['cities']);
        try {
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            $old = resurrection_database_snapshot();
            self::assertSame([], db_query("SELECT modulename FROM modules WHERE modulename='cities'"));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 13 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The module's own rows, and nothing else but the ledger's new row.
            $after = resurrection_database_snapshot();
            unset($old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities($old)))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery(self::withoutCities($after)))))), 'no other table changed');
            self::assertSame('0', (string)db_query("SELECT active FROM modules WHERE modulename='cities'")[0]['active'], 'step 0012 activated nothing');
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row already there is left alone, whatever its state: inactive (as the fresh install and this database
            // hold it), active (as a host who turned it on leaves it), or with its settings and hooks gone. Nothing
            // changes, and a rerun keeps it.
            foreach (['inactive' => static fn () => db_query("UPDATE modules SET active=0 WHERE modulename='cities'"),
                      'active' => static fn () => db_query("UPDATE modules SET active=1 WHERE modulename='cities'"),
                      'no settings or hooks' => static function (): void {
                          db_query("DELETE FROM module_settings WHERE modulename='cities'");
                          db_query("DELETE FROM module_hooks WHERE modulename='cities'");
                      }] as $state => $change) {
                $change();
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state);
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state . ': a rerun keeps it');
                self::restoreCities();
                self::restoreGallery();
                self::restoreLodgebook();
                self::restoreBanAddress();
                self::restoreLongerValues();
                self::restoreOneFeed();
                self::restoreHalf();
                self::restoreTheFeed();
                self::restorePlayersPage();
            }
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step installs the module with the fresh install's own function, in a transaction of its own, activates
        // nothing, and changes nothing where a row is there; the fresh install calls the same function, and activates
        // only the recommended list, which does not name it.
        $source = (string)file_get_contents($real . '/0012-cities.php');
        self::assertStringContainsString("resurrection_install_bundled_module('cities');", $source);
        self::assertStringNotContainsString('resurrection_activate_installed_modules', $source);
        self::assertStringNotContainsString('activate_module', $source);
        self::assertStringContainsString('beginTransaction()', $source);
        self::assertStringContainsString('->commit()', $source);
        self::assertStringContainsString('->rollBack()', $source);
        foreach (['UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'INSERT', 'set_module_setting', 'module_addhook'] as $own) self::assertStringNotContainsString($own, $source);
    }

    /** The six tables of The Crier's Board's module: their columns and keys are tests/fixtures/criersboard-tables.json's. */
    private const array BOARD_TABLES = ['criersboard', 'criersboard_follows', 'criersboard_pins', 'criersboard_blocks', 'criersboard_reports', 'criersboard_audit'];
    /** What the step writes into, which an install has empty but for the talk and the record. */
    private const array FEED_TABLES = ['commentary_likes', 'commentary_reports', 'commentary_names', 'account_follows', 'account_blocks', 'account_feed', 'account_pages'];
    /** The players of the board's tests, with their names, and the number of one whose account is gone. */
    private const array BOARD_PLAYERS = [700001 => 'Anna', 700002 => 'Bram', 700003 => 'Cora', 700004 => 'Dirk', 700005 => 'Staff'];
    private const int GONE = 700099;
    /** The last number the talk has given before the step runs: a moved line has its old one and this. */
    private const int ABOVE = 800000;

    /** The players, and the talk's next number. */
    private static function boardPlayers(): void
    {
        foreach (self::BOARD_PLAYERS as $id => $name) {
            db_query('INSERT INTO accounts (acctid,login,name,title,password,race,level,hitpoints,maxhitpoints,superuser,clanid,clanrank,laston,regdate,lasthit,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig)'
                . " VALUES (?,?,?,'Farmboy','x','Human',5,50,50,?,?,?,NOW(),NOW(),'1970-01-01 00:00:00','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','')", true, [$id, $name, 'Farmboy ' . $name, $name === 'Staff' ? SU_EDIT_COMMENTS | SU_AUDIT_MODERATION : 0, $name === 'Bram' ? 9001 : 0, $name === 'Bram' ? 10 : 0]);
        }
        db_query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (9001,'The Ember Guard','EMBER','','')");
    }

    /** A database from before step 0024, as 1.2.0-rc.1 and main have one: the six tables, and the module's rows, active or not, or none (null). */
    private static function oldBoard(?string $active, string $prefix = ''): void
    {
        $tables = json_decode((string)file_get_contents(__DIR__ . '/../fixtures/criersboard-tables.json'), true, 512, JSON_THROW_ON_ERROR)['tables'];
        self::assertSame(self::BOARD_TABLES, array_keys($tables));
        foreach ($tables as $table => $columns) db_query('CREATE TABLE ' . db_identifier($prefix . $table) . ' (' . $columns . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        db_query('ALTER TABLE ' . db_identifier($prefix . 'commentary') . ' AUTO_INCREMENT=' . (self::ABOVE + 1));
        self::forget(['0024-the-old-board-goes']);
        if ($active === null) return;
        db_query('INSERT INTO ' . db_identifier($prefix . 'modules') . " (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,type,extras,category,infokeys,version,download)"
            . " VALUES ('criersboard','The Crier''s Board','A notice board.','Jim Lunsford',?,'criersboard.php','2026-12-21 00:00:00','Installer','2026-12-21 00:00:00',0,'','Village','|name|author|version|category|description|settings|','1.0','')", true, [$active]);
        foreach (['village', 'bioactions', 'bioend', 'delete_character', 'newday-runonce', 'scene', 'moderatepages'] as $hook) {
            db_query('INSERT INTO ' . db_identifier($prefix . 'module_hooks') . " (modulename,location,`function`,whenactive) VALUES ('criersboard',?,'criersboard_dohook','')", true, [$hook]);
        }
        db_query('INSERT INTO ' . db_identifier($prefix . 'module_event_hooks') . " (event_type,modulename,event_chance) VALUES ('village','criersboard','0')");
        db_query('INSERT INTO ' . db_identifier($prefix . 'module_objprefs') . " (modulename,objtype,setting,objid,value) VALUES ('criersboard','rzfixture','kept',1,'1')");
        db_query('INSERT INTO ' . db_identifier($prefix . 'module_settings') . " (modulename,setting,value) VALUES ('criersboard','postlevel','5'),('criersboard','postlimit','5'),('criersboard','postwindow','600')");
    }

    /** What is left of the board in the database: its tables, and the tables with a row of the module. @return list<string> */
    private static function boardLeft(): array
    {
        $left = array_column(db_query("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'criersboard%' ORDER BY TABLE_NAME"), 't');
        foreach (['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'] as $table) if (db_query('SELECT modulename FROM ' . $table . " WHERE modulename='criersboard'") !== []) $left[] = $table;
        return $left;
    }

    /** Rows of each of some tables, as lists of values in the order of the tables' own columns. @param array<string, list<list<int|string|null>>> $rows */
    private static function boardRows(array $rows, string $prefix = ''): void
    {
        foreach ($rows as $table => $list) {
            if ($table === 'seen') $table = 'module_userprefs';
            foreach ($list as $row) db_query('INSERT INTO ' . db_identifier($prefix . $table) . ' VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, $row);
        }
    }

    /**
     * What the step moved, in the form of the cases' second half: the lines above the talk's own, the records, each with its copy read, and the rows of the players.
     * @return array<string, list<list<mixed>>>
     */
    private static function moved(string $prefix = ''): array
    {
        $all = static fn (string $sql): array => array_map('array_values', db_query($sql));
        $ints = static fn (array $rows, array $text): array => array_map(static fn (array $row): array => array_map(static fn (mixed $value, int $place): mixed => in_array($place, $text, true) ? $value : (int)$value, $row, array_keys($row)), $rows);
        $records = [];
        foreach (db_query('SELECT * FROM ' . db_identifier($prefix . 'moderatedcomments') . ' WHERE commentid>' . self::ABOVE . ' ORDER BY modid') as $row) {
            $copy = \Resurrection\Security\CommentSnapshot::read($row['comment']);
            self::assertSame($row['comment'], \Resurrection\Security\CommentSnapshot::encode($copy), 'the copy is one the game writes');
            self::assertSame(['commentid', 'section', 'author', 'comment', 'postdate', 'parent', 'name', 'login', 'clanrank', 'clanshort'], array_keys($copy));
            self::assertSame([$row['commentid'], $row['author'], 'village', '0'], [$copy['commentid'], $copy['author'], $copy['section'], $row['banned']]);
            $records[] = [(int)$row['commentid'] - self::ABOVE, (int)$row['author'], (int)$row['byauthor'], (int)$row['moderator'], $row['moddate'], $row['reason'], $copy['comment'], $copy['postdate'], (int)$copy['parent'], $copy['name'], $copy['login'], $copy['clanrank'], $copy['clanshort']];
        }
        return [
            'lines' => $ints($all('SELECT commentid-' . self::ABOVE . ',section,author,comment,postdate,parent,answered FROM ' . db_identifier($prefix . 'commentary') . ' WHERE commentid>' . self::ABOVE . ' ORDER BY commentid'), [1, 3, 4]),
            'records' => $records,
            'reports' => $ints($all('SELECT commentid-' . self::ABOVE . ',reporter,reason,reportdate,closed FROM ' . db_identifier($prefix . 'commentary_reports') . ' ORDER BY commentid,reporter'), [2, 3]),
            'follows' => $ints($all('SELECT follower,followed,followdate FROM ' . db_identifier($prefix . 'account_follows') . ' ORDER BY follower,followed'), [2]),
            'blocks' => $ints($all('SELECT blocker,blocked,blockdate FROM ' . db_identifier($prefix . 'account_blocks') . ' ORDER BY blocker,blocked'), [2]),
            'seen' => $ints($all('SELECT acctid,repliesseen FROM ' . db_identifier($prefix . 'account_feed') . ' ORDER BY acctid'), []),
            'called' => $all('SELECT commentid FROM ' . db_identifier($prefix . 'commentary_names')),
        ];
    }

    /**
     * Every kind of row the board held, each by itself: what its tables had, and what the core's have once step 0024 has run. No number is in two of them, so they can stand together too.
     * @return array<string, array{0: array<string, list<list<int|string|null>>>, 1: array<string, list<list<mixed>>>}>
     */
    private static function boardKinds(): array
    {
        [$anna, $bram, $cora, $dirk, $staff] = array_keys(self::BOARD_PLAYERS);
        $above = self::ABOVE;
        $at = static fn (int $n): string => sprintf('2026-12-24 10:%02d:%02d', intdiv($n, 60), $n % 60);
        $late = '2026-12-28 09:08:07';
        $line = static fn (int $n, int $author, string $said, int $parent = 0, int $answered = 0): array => [$n, 'village', $author, $said, $at($n), $parent === 0 ? 0 : $above + $parent, $answered];
        $notice = static fn (int $n, int $author, string $said, int $parent = 0, int $removed = 0): array => [$n, $author, $parent, $said, $at($n), $removed];
        $audit = static fn (int $id, int $n, int $author, string $said, int $parent, int $moderator, string $reason, int $back = 0): array => [$id, $n, $author, $parent, $said, $at($n), 1, $moderator, $reason, $late, $back, $back === 0 ? null : $late];
        $of = [$anna => ['Farmboy Anna', 'Anna', '0', null], $bram => ['Farmboy Bram', 'Bram', '10', 'EMBER'], self::GONE => ['Deleted character', 'Deleted character', '0', null]];
        $record = static fn (int $n, int $author, string $said, int $parent, int $own, int $moderator, string $reason): array => [$n, $author, $own, $moderator, $late, $reason, $said, $at($n), $parent === 0 ? 0 : $above + $parent, ...$of[$author]];
        // Each text with whether the talk would take its beginning for a mark: then it gets one space in front.
        $texts = [[':waves', true], ['::waves', true], ['/me waves', true], ['/game The sky falls', true], ['`3:waves', true], ['`3`b:waves', false], ['`^`$/me waves', true], ['``:waves', true], ['`:waves', true], ['`2`3`4::waves', true], ['`2/game x', true],
            ['/ME waves', false], ['/mew waves', true], ['Well: met', false], ['`2Well met :)', false], ['`é:waves', false], ['@Bram :waves', false], ["`2 :waves", false], [str_repeat("\u{1F409}", 280), false], [':' . str_repeat('x', 279), true]];
        $kinds = [
            'a notice' => [['criersboard' => [$notice(1, $anna, "`2Hail`0, it's \"one\" & <b>two</b>. @Bram \\ %s é")]], ['lines' => [$line(1, $anna, "`2Hail`0, it's \"one\" & <b>two</b>. @Bram \\ %s é")]]],
            'replies' => [['criersboard' => [$notice(2, $anna, 'Two'), $notice(3, $bram, 'To Anna', 2), $notice(4, $anna, 'My own', 2)]], ['lines' => [$line(2, $anna, 'Two'), $line(3, $bram, 'To Anna', 2, $anna), $line(4, $anna, 'My own', 2, $anna)]]],
            'words that begin with a mark' => [['criersboard' => array_map(static fn (array $text, int $n): array => $notice(10 + $n, $bram, $text[0]), $texts, array_keys($texts))],
                ['lines' => array_map(static fn (array $text, int $n): array => $line(10 + $n, $bram, ($text[1] ? ' ' : '') . $text[0]), $texts, array_keys($texts))]],
            'a notice staff took down, with its replies' => [['criersboard' => [$notice(30, $anna, ':Rude', 0, 1), $notice(31, $bram, 'Why?', 30), $notice(32, $anna, 'Why not?', 30)], 'criersboard_audit' => [$audit(1, 30, $anna, ':Rude', 0, $staff, 'Be kind.')],
                'criersboard_reports' => [[30, $bram, 'Rude.', $at(33), $staff]]],
                ['lines' => [$line(31, $bram, 'Why?', 30, $anna), $line(32, $anna, 'Why not?', 30, $anna)], 'records' => [$record(30, $anna, ' :Rude', 0, 0, $staff, 'Be kind.')], 'reports' => [[30, $bram, 'Rude.', $at(33), $staff]]]],
            'a reply staff took down' => [['criersboard' => [$notice(40, $anna, 'Forty'), $notice(41, $bram, 'A reply', 40, 2)], 'criersboard_audit' => [$audit(2, 41, $bram, 'A reply', 40, $staff, 'No.')]],
                ['lines' => [$line(40, $anna, 'Forty')], 'records' => [$record(41, $bram, 'A reply', 40, 0, $staff, 'No.')]]],
            'deleted while it was reported, with a reported reply' => [['criersboard_audit' => [$audit(3, 50, $anna, 'Reported', 0, 0, ''), $audit(4, 51, $bram, 'Reported too', 50, 0, '')]],
                ['records' => [$record(50, $anna, 'Reported', 0, 1, $anna, ''), $record(51, $bram, 'Reported too', 50, 1, $bram, '')]]],
            'deleted for good after staff took it down' => [['criersboard' => [$notice(53, $anna, 'It stands')], 'criersboard_audit' => [$audit(5, 52, $anna, 'Gone', 0, $staff, 'No.'), $audit(6, 54, $bram, 'Gone too', 53, $staff, 'No.')]],
                ['lines' => [$line(53, $anna, 'It stands')], 'records' => [$record(52, $anna, 'Gone', 0, 1, $anna, ''), $record(54, $bram, 'Gone too', 53, 1, $bram, '')]]],
            'a reply staff took down whose notice its author then deleted' => [['criersboard_audit' => [$audit(7, 56, $bram, 'It went with it', 55, $staff, 'No.')]], ['records' => [$record(56, $bram, 'It went with it', 55, 0, $staff, 'No.')]]],
            'put back' => [['criersboard' => [$notice(60, $anna, 'Back again')], 'criersboard_audit' => [$audit(8, 60, $anna, 'Back again', 0, $staff, 'No.', $staff)]], ['lines' => [$line(60, $anna, 'Back again')]]],
            'reports, open and closed' => [['criersboard' => [$notice(62, $anna, 'Reported twice')], 'criersboard_reports' => [[62, $bram, "It's \"bad\" `2here", $at(63), 0], [62, $cora, '', $at(64), $staff]]],
                ['lines' => [$line(62, $anna, 'Reported twice')], 'reports' => [[62, $bram, "It's \"bad\" `2here", $at(63), 0], [62, $cora, '', $at(64), $staff]]]],
            'accounts that are gone' => [[
                'criersboard' => [$notice(70, self::GONE, 'Nobody\'s'), $notice(71, $anna, 'To nobody', 70), $notice(72, $anna, 'Seventy-two'), $notice(73, self::GONE, 'From nobody', 72), $notice(74, self::GONE, 'Taken', 0, 9), $notice(75, $bram, 'To it', 74), $notice(78, $anna, 'By staff who are gone', 0, 12)],
                'criersboard_audit' => [$audit(9, 74, self::GONE, 'Taken', 0, $staff, 'No.'), $audit(10, 76, self::GONE, 'Taken and gone', 0, $staff, 'No.'), $audit(11, 77, self::GONE, 'Deleted', 0, 0, ''), $audit(12, 78, $anna, 'By staff who are gone', 0, self::GONE, 'No.'),
                    $audit(13, 79, $bram, 'To one that can come back', 76, $staff, 'No.')],
                'criersboard_reports' => [[71, $bram, '', $at(80), 0], [72, self::GONE, '', $at(80), 0], [73, $bram, '', $at(80), 0], [74, $bram, '', $at(80), $staff]],
                'criersboard_follows' => [[self::GONE, $anna, $at(81)], [$anna, self::GONE, $at(81)]], 'criersboard_blocks' => [[self::GONE, $anna, $at(81)], [$anna, self::GONE, $at(81)]], 'criersboard_pins' => [[1, self::GONE, $at(81)]],
                'seen' => [['criersboard', 'repliesseen', self::GONE, '3']]],
                ['lines' => [$line(72, $anna, 'Seventy-two')], 'records' => [$record(74, self::GONE, 'Taken', 0, 0, $staff, 'No.'), $record(76, self::GONE, 'Taken and gone', 0, 0, $staff, 'No.'), $record(77, self::GONE, 'Deleted', 0, 1, 0, ''),
                    $record(78, $anna, 'By staff who are gone', 0, 0, 0, 'No.'), $record(79, $bram, 'To one that can come back', 76, 1, $bram, '')]]],
            'a follow and a block' => [['criersboard_follows' => [[$anna, $bram, $at(82)]], 'criersboard_blocks' => [[$cora, $dirk, $at(83)]]], ['follows' => [[$anna, $bram, $at(82)]], 'blocks' => [[$cora, $dirk, $at(83)]]]],
            'when a line was pinned' => [['criersboard_pins' => [[2, $anna, $at(84)], [3, $bram, $at(84)]]], []],
            // One that had seen up to reply 90, one whose last had gone since, one with no number there, and one with another module's.
            'what was seen of the replies' => [['criersboard' => [$notice(89, $anna, 'Eighty-nine'), $notice(90, $bram, 'To it', 89)], 'seen' => [['criersboard', 'repliesseen', $anna, '90'], ['criersboard', 'repliesseen', $bram, '4000000000'], ['criersboard', 'repliesseen', $cora, 'x'], ['rzfixture', 'repliesseen', $dirk, '90']]],
                ['lines' => [$line(89, $anna, 'Eighty-nine'), $line(90, $bram, 'To it', 89, $anna)], 'seen' => [[$anna, $above + 90], [$bram, $above + 90]]]],
        ];
        $none = array_fill_keys(['lines', 'records', 'reports', 'follows', 'blocks', 'seen', 'called'], []);
        return array_map(static fn (array $kind): array => [$kind[0], array_replace($none, $kind[1])], $kinds);
    }

    /** What a test of the board wrote goes, and the talk's next number is what it was. */
    private static function boardClean(int $record): void
    {
        foreach (self::FEED_TABLES as $table) db_query('DELETE FROM ' . $table);
        db_query('DELETE FROM commentary WHERE commentid>' . (self::ABOVE - 1000));
        db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$record]);
        foreach (self::BOARD_TABLES as $table) db_query('DROP TABLE IF EXISTS ' . $table);
        foreach (['modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'] as $table) db_query('DELETE FROM ' . $table . " WHERE modulename IN ('criersboard','rzfixture')");
        foreach (['commentary', 'moderatedcomments'] as $table) db_query('ALTER TABLE ' . $table . ' AUTO_INCREMENT=1');
    }

    /** @param list<array<string, mixed>> $times */
    private static function boardPutAway(array $times, int $record): void
    {
        if (db_table_exists('module_objprefs_away')) db_query('RENAME TABLE module_objprefs_away TO module_objprefs');
        self::boardClean($record);
        db_query('DELETE FROM mail WHERE msgto>700000 AND msgto<700100');
        db_query('DELETE FROM accounts WHERE acctid>700000 AND acctid<700100');
        db_query('DELETE FROM clans WHERE clanid=9001');
        foreach ($times as $row) {
            db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
            db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
        }
        $GLOBALS['settings'] = null;
    }

    public function testTheOldBoardsOwnStepDoesNothingAnyMore(): void
    {
        // Maintenance task 101: step 0014 installed The Crier's Board's module through its own file, which is gone. It changes nothing in a database that hasn't run it, and
        // neither the bundle nor the code names the module.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $original = resurrection_database_snapshot();
        (StepCatalog::load($real, '0014-criersboard')['apply'])();
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame([], self::boardLeft());
        self::assertNotContains('criersboard', resurrection_bundled_modules());
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/modules/criersboard.php');
        foreach (['0014-criersboard', '0024-the-old-board-goes'] as $step) {
            self::assertDoesNotMatchRegularExpression('/\b(?:require|include)(?:_once)?\b|resurrection_install_bundled_module|criersboard_[a-z]+\(/', (string)file_get_contents("$real/$step.php"), $step);
        }
    }

    public function testTheOldBoardsStepMovesEveryKindOfRowAndTakesTheModuleAway(): void
    {
        // Maintenance task 101: each kind of row of The Crier's Board by itself, and all of them together, with its module on, off, and without its rows. A second run changes nothing, and
        // once what the step moved is taken out an upgraded database is a fresh install's.
        $this->connect();
        require_once 'lib/commentary.php';
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        $step = StepCatalog::load($real, '0024-the-old-board-goes')['apply'];
        $kinds = self::boardKinds();
        $together = [[], []];
        foreach ($kinds as $kind) foreach ($kind as $half => $tables) foreach ($tables as $table => $rows) $together[$half][$table] = [...($together[$half][$table] ?? []), ...$rows];
        foreach ($together[1] as $table => $rows) usort($together[1][$table], static fn (array $one, array $other): int => ($table === 'records' ? 0 : $one[0] <=> $other[0]) ?: $one[1] <=> $other[1]);
        // The record has the order of the board's own.
        $together[1]['records'] = array_merge(...array_values(array_map(static fn (array $kind): array => $kind[1]['records'], $kinds)));
        $together[1]['seen'] = [[700001, self::ABOVE + 90], [700002, self::ABOVE + 90]];
        $cases = [['nothing at all', '1', [], $kinds['when a line was pinned'][1]]];
        foreach ($kinds as $name => [$rows, $wanted]) $cases[] = [$name, '1', $rows, $wanted];
        foreach (['on' => '1', 'off' => '0', 'its rows gone' => null] as $state => $active) $cases[] = ["all of them, $state", $active, $together[0], $together[1]];
        try {
            self::boardPlayers();
            $players = self::withoutLedgerTimes();
            foreach ($cases as [$name, $active, $rows, $wanted]) {
                self::oldBoard($active);
                self::boardRows($rows);
                $old = resurrection_database_snapshot();
                self::assertSame('behind', resurrection_database_state(), $name);
                self::assertSame(['Pending:', self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false), $name);
                self::assertSame($old, resurrection_database_snapshot(), $name);
                ob_start();
                // The report is the whole of what it says: no player, no number and no text.
                self::assertSame(['Pending:', self::OLDBOARD, 'Applying:', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 1 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true), $name);
                self::assertSame('', ob_get_clean(), $name);
                self::assertSame($wanted, self::moved(), $name);
                self::assertSame([], self::boardLeft(), $name);
                // The talk takes none of them for an emote or a game master's line.
                foreach ($wanted['lines'] as $line) {
                    $said = (string)comment_sanitize($line[3]);
                    self::assertSame(['plain', $said], [resurrection_comment_kind($said, resurrection_comment_mark($said), true)['kind'], resurrection_comment_words($line[3])], $line[3]);
                }
                $after = resurrection_database_snapshot();
                $step();
                self::assertSame($after, resurrection_database_snapshot(), "$name: a second time nothing changes");
                // The next line has a number above every one the board gave, a line taken down or gone among them.
                $given = max([0, ...array_column($rows['criersboard'] ?? [], 0), ...array_column($rows['criersboard_audit'] ?? [], 1)]);
                db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('inn',700001,'Next','2027-01-02 12:00:00')");
                self::assertSame(self::ABOVE + $given + 1, db_insert_id(), $name);
                self::boardClean($record);
                self::assertSame($players, self::withoutLedgerTimes(), "$name: an upgraded database and a fresh one are the same but for what was moved");
            }
        } finally {
            if (ob_get_level() > 1 && ob_get_contents() === '') ob_end_clean();
            self::boardPutAway($times, $record);
        }
        self::assertSame($original, resurrection_database_snapshot());
        self::assertSame($fresh['rows'], self::withoutLedgerTimes()['rows']);
    }

    public function testTheOldBoardsStepStandsAboveWhatTheTalkAndTheRecordHave(): void
    {
        // A moved line's number is above every one that the talk, the record, or what hangs on a line has held, whichever of them it was: also one that only the copy of a record from before
        // step 0018 has. The lines that are there stay as they are.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        $copy = static fn (int $id): string => serialize(['commentid' => (string)$id, 'section' => 'inn', 'author' => '700001', 'comment' => 's:9:"commentid";i:4000000000;', 'postdate' => '2026-12-24 10:11:12']);
        $held = [
            'a line there' => "INSERT INTO commentary (commentid,section,author,comment,postdate) VALUES (900001,'inn',700001,'Here','2026-12-24 10:11:12')",
            'a post of a reply' => "INSERT INTO commentary (commentid,section,author,comment,postdate,parent) VALUES (700123,'inn',700001,'Here','2026-12-24 10:11:12',900001)",
            'the record' => "INSERT INTO moderatedcomments (commentid,author,comment,moddate) VALUES (900001,700001,'" . $copy(900001) . "','2026-12-24 10:11:12')",
            'the copy of an old record' => "INSERT INTO moderatedcomments (commentid,author,comment,moddate) VALUES (0,0,'" . $copy(900001) . "','2026-12-24 10:11:12')",
            'the same, as an integer' => "INSERT INTO moderatedcomments (commentid,author,comment,moddate) VALUES (0,0,'a:1:{s:9:\"commentid\";i:900001;}','2026-12-24 10:11:12')",
            'a like' => "INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (900001,700001,'2026-12-24 10:11:12')",
            'a report' => "INSERT INTO commentary_reports (commentid,reporter,reason,reportdate) VALUES (900001,700001,'','2026-12-24 10:11:12')",
            'a name' => "INSERT INTO commentary_names (commentid,acctid,name) VALUES (900001,700001,'Anna')",
            'a pin' => 'INSERT INTO account_pages (acctid,pinned) VALUES (700001,900001)',
            'the last reply seen' => 'INSERT INTO account_feed (acctid,repliesseen) VALUES (700001,900001)',
            'the next number' => 'ALTER TABLE commentary AUTO_INCREMENT=900002',
        ];
        try {
            self::boardPlayers();
            foreach ($held as $what => $sql) {
                self::oldBoard('1');
                db_query($sql);
                $stays = db_query('SELECT * FROM commentary ORDER BY commentid');
                self::boardRows(['criersboard' => [[1, 700001, 0, 'One', '2026-12-24 10:00:01', 0], [2, 700002, 1, 'Two', '2026-12-24 10:00:02', 0], [7, 700002, 0, 'Seven', '2026-12-24 10:00:03', 3]], 'criersboard_audit' => [[3, 7, 700002, 0, 'Seven', '2026-12-24 10:00:03', 0, 700005, 'No.', '2026-12-25 00:00:00', 0, null]],
                    'seen' => [['criersboard', 'repliesseen', 700001, '2'], ['criersboard', 'repliesseen', 700002, '1']]]);
                $this->upgrade($real, true);
                self::assertSame([['900002', '0', '0'], ['900003', '900002', '700001']], array_map('array_values', db_query("SELECT commentid,parent,answered FROM commentary WHERE section='village' AND commentid>900000 ORDER BY commentid")), $what);
                self::assertSame('900008', db_query('SELECT MAX(commentid) AS n FROM moderatedcomments')[0]['n'], $what);
                self::assertSame([['700001', '900003'], ['700002', '900002']], array_map('array_values', db_query('SELECT acctid,repliesseen FROM account_feed ORDER BY acctid')), $what);
                self::assertSame($stays, array_values(array_filter(db_query('SELECT * FROM commentary ORDER BY commentid'), static fn (array $row): bool => $row['section'] !== 'village' || (int)$row['commentid'] < 900000)), $what);
                db_query("INSERT INTO commentary (section,author,comment) VALUES ('inn',700001,'Next')");
                self::assertSame(900009, db_insert_id(), $what);
                db_query('DELETE FROM commentary WHERE commentid=700123');
                self::boardClean($record);
            }
        } finally {
            db_query('DELETE FROM commentary WHERE commentid=700123');
            self::boardPutAway($times, $record);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheOldBoardsFollowsAndBlocksMeetTheCoresEachWay(): void
    {
        // Every pair of a follow and a block between two players, in the core and on the board, each way. What both have is there once, as the core has it. A block, whichever had it, takes the
        // blocker's own follow away, and leaves the other's.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        [$anna, $bram] = [700001, 700002];
        $ways = [[$anna, $bram], [$bram, $anna]];
        $seen = 0;
        try {
            self::boardPlayers();
            // Eight things can be there or not: a follow and a block, each way, in the core and on the board. Neither the core nor the board ever held a follow beside a block of the follower's own, and the
            // board none beside a block at all.
            for ($bits = 0; $bits < 256; $bits++) {
                $has = static fn (int $bit): bool => ($bits >> $bit & 1) === 1;
                $rows = ['account_follows' => [], 'account_blocks' => [], 'criersboard_follows' => [], 'criersboard_blocks' => []];
                foreach ($ways as $way => $pair) {
                    if ($has($way)) $rows['account_follows'][] = [...$pair, '2026-12-30 00:00:00'];
                    if ($has(2 + $way)) $rows['account_blocks'][] = [...$pair, '2026-12-30 00:00:00'];
                    if ($has(4 + $way)) $rows['criersboard_follows'][] = [...$pair, '2026-12-24 00:00:00'];
                    if ($has(6 + $way)) $rows['criersboard_blocks'][] = [...$pair, '2026-12-24 00:00:00'];
                }
                if (($has(0) && $has(2)) || ($has(1) && $has(3)) || (($has(4) || $has(5)) && ($has(6) || $has(7)))) continue;
                $seen++;
                $wanted = ['follows' => [], 'blocks' => []];
                foreach ($ways as $way => $pair) {
                    if ($has(2 + $way) || $has(6 + $way)) $wanted['blocks'][] = [...$pair, $has(2 + $way) ? '2026-12-30 00:00:00' : '2026-12-24 00:00:00'];
                    elseif ($has($way) || $has(4 + $way)) $wanted['follows'][] = [...$pair, $has($way) ? '2026-12-30 00:00:00' : '2026-12-24 00:00:00'];
                }
                self::oldBoard('1');
                self::boardRows($rows);
                $this->upgrade($real, true);
                self::assertSame($wanted, array_intersect_key(self::moved(), $wanted), json_encode($rows, JSON_THROW_ON_ERROR));
                self::boardClean($record);
            }
        } finally {
            self::boardPutAway($times, $record);
        }
        self::assertSame(63, $seen);
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheOldBoardsStepStoppedAnywhereHasMovedEverythingOrNothing(): void
    {
        // All the rows move in one transaction, and then each table goes, at once and for good. A run stopped in the transaction has changed nothing; one stopped at the drop of any of the six has
        // moved everything, once; and the next run makes of each what a run that never stopped makes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        $rows = [];
        foreach (self::boardKinds() as $kind) foreach ($kind[0] as $table => $list) $rows[$table] = [...($rows[$table] ?? []), ...$list];
        $stopped = function (string $at) use ($real): void {
            try {
                $this->upgrade($real, true);
                self::fail("The step went on past $at.");
            } catch (UpgradeStopped $error) {
                self::assertMatchesRegularExpression('/\AUpgrade stopped: step 0024-the-old-board-goes failed \(dbwrapper_pdo\.php:\d+, [^()]*\) and was not recorded\. The database is at the last good step: 0023-names-called\./', $error->getMessage(), $at);
                foreach (['7000', '8000', 'Farmboy', 'Anna', 'Hail', 'Reported', 'Be kind'] as $theirs) self::assertStringNotContainsString($theirs, $error->getMessage(), $at);
            }
            $GLOBALS['settings'] = null;
        };
        $drop = static fn (string $name): mixed => db_query('DROP TABLE IF EXISTS ' . $name);
        $keys = ['criersboard' => ['noticeid'], 'criersboard_follows' => ['follower', 'followed'], 'criersboard_pins' => ['pinid'], 'criersboard_blocks' => ['blocker', 'blocked'], 'criersboard_reports' => ['item', 'reporter'], 'criersboard_audit' => ['auditid']];
        try {
            self::boardPlayers();
            self::oldBoard('1');
            self::boardRows($rows);
            $this->upgrade($real, true);
            $whole = self::withoutLedgerTimes();
            $wanted = self::moved();
            self::assertCount(12, $wanted['records']);
            self::boardClean($record);

            // In the transaction, at each of its writes: a table it writes to wants a value it doesn't give, one of the board's rows is held by a table that refers to it, or the table it takes the
            // module's rows out of isn't there.
            self::oldBoard('1');
            self::boardRows($rows);
            $old = resurrection_database_snapshot();
            $holds = static fn (string $table, array $key): mixed => db_query('CREATE TABLE rz_holds (' . implode(',', array_map(static fn (string $column): string => "$column int(11) unsigned NOT NULL", $key)) . ', FOREIGN KEY (' . implode(',', $key) . ") REFERENCES $table (" . implode(',', $key) . ')) ENGINE=InnoDB');
            $writes = [];
            foreach (['commentary', 'account_blocks', 'account_follows', 'commentary_reports', 'account_feed', 'moderatedcomments'] as $table)
                $writes["the rows of $table"] = [static fn (): mixed => db_query("ALTER TABLE $table ADD COLUMN rz_stop int NOT NULL"), static fn (): mixed => db_query("ALTER TABLE $table DROP COLUMN rz_stop")];
            foreach ($keys as $table => $key)
                $writes["the emptying of $table"] = [static function () use ($table, $key, $holds): void { $holds($table, $key); db_query('INSERT INTO rz_holds SELECT ' . implode(',', $key) . " FROM $table LIMIT 1"); }, static fn (): mixed => $drop('rz_holds')];
            foreach (['module_hooks', 'module_event_hooks', 'module_objprefs'] as $table)
                $writes["the module's rows in $table"] = [static fn (): mixed => db_query("RENAME TABLE $table TO {$table}_away"), static fn (): mixed => db_query("RENAME TABLE {$table}_away TO $table")];
            foreach ($writes as $at => [$stop, $go]) {
                $stop();
                try { $stopped($at); } finally { $go(); }
                self::assertSame($old, resurrection_database_snapshot(), "stopped at $at: nothing was moved");
            }
            // A run that was undone can have used up numbers, as MySQL keeps them; the next one begins above those.
            db_query('ALTER TABLE commentary AUTO_INCREMENT=' . (self::ABOVE + 1));
            db_query('ALTER TABLE moderatedcomments AUTO_INCREMENT=1');
            $this->upgrade($real, true);
            self::assertSame($wanted, self::moved());
            self::assertSame($whole, self::withoutLedgerTimes());
            self::boardClean($record);

            // At each drop: a table that refers to it holds it.
            foreach ($keys as $table => $key) {
                self::oldBoard('1');
                self::boardRows($rows);
                $holds($table, $key);
                $stopped("the drop of $table");
                self::assertSame($wanted, self::moved(), "stopped at $table: everything was moved");
                $left = self::boardLeft();
                self::assertSame(array_values(array_slice(array_keys($keys), (int)array_search($table, array_keys($keys), true))), array_values(array_intersect(array_keys($keys), $left)), "stopped at $table");
                self::assertSame([], array_diff($left, array_keys($keys)), "stopped at $table: the module's rows are gone");
                foreach ($left as $one) self::assertSame([], db_query('SELECT * FROM ' . $one), "stopped at $table: $one has nothing that could be moved twice");
                $drop('rz_holds');
                self::assertSame('- applied and recorded step 0024-the-old-board-goes', $this->upgrade($real, true)[3], $table);
                self::assertSame($wanted, self::moved(), "$table: nothing twice and nothing lost");
                self::assertSame($whole, self::withoutLedgerTimes(), $table);
                db_query("INSERT INTO commentary (section,author,comment) VALUES ('inn',700001,'Next')");
                self::assertSame(self::ABOVE + 91, db_insert_id(), "$table: the numbers didn't move on");
                self::boardClean($record);
            }
        } finally {
            $drop('rz_holds');
            self::boardPutAway($times, $record);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testWhatStaffTookDownOnTheOldBoardIsPutBackByTheGame(): void
    {
        // A notice and a reply that staff took down on the board go back through the game's own "Put It Back": each stands in the talk as it was said, its replies with it, and its author gets a letter.
        // What its author deleted for good can't be, and neither can a reply whose notice is gone.
        $this->connect();
        foreach (['output', 'e_rand', 'holiday_texts', 'commentary', 'commentary_security', 'posts', 'post_view', 'systemmail', 'moderation_list'] as $library) require_once 'lib/' . $library . '.php';
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        $session = $GLOBALS['session'] ?? null;
        $kept = [$_SESSION ?? null, $GLOBALS['translation_namespace'] ?? null, $GLOBALS['translation_namespace_stack'] ?? null];
        $kinds = self::boardKinds();
        $rows = [];
        foreach (['a notice staff took down, with its replies', 'a reply staff took down', 'deleted for good after staff took it down', 'a reply staff took down whose notice its author then deleted', 'accounts that are gone'] as $name) {
            foreach ($kinds[$name][0] as $table => $list) $rows[$table] = [...($rows[$table] ?? []), ...$list];
        }
        $sees = static function (int $reader, int $line): bool {
            $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => $reader, 'superuser' => 0, 'prefs' => [], 'loggedin' => true]];
            return resurrection_post_seen(self::ABOVE + $line) !== null;
        };
        $back = static function (int $line): array {
            $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 700005, 'name' => 'Farmboy Staff', 'superuser' => SU_EDIT_COMMENTS | SU_AUDIT_MODERATION, 'prefs' => [], 'loggedin' => true]];
            $id = (int)db_query('SELECT modid FROM moderatedcomments WHERE commentid=?', true, [self::ABOVE + $line])[0]['modid'];
            $token = \Resurrection\Security\Csrf::token($_SESSION);
            return resurrection_restore_comment_said($GLOBALS['session'], $_SESSION, 'POST', $id, $token);
        };
        try {
            $_SESSION = [];
            $GLOBALS['translation_namespace'] = 'moderate';
            $GLOBALS['translation_namespace_stack'] = [];
            if (!defined('LANGUAGE')) translator_setup();
            self::boardPlayers();
            self::oldBoard('1');
            self::boardRows($rows);
            $this->upgrade($real, true);
            // The replies to a notice that was taken down wait for it.
            self::assertSame([false, false, false, true, false], array_map(static fn (int $line): bool => $sees(700003, $line), [30, 31, 32, 40, 41]));
            self::assertSame(['result' => 'back', 'name' => 'Farmboy Anna', 'waits' => false, 'told' => true], $back(30));
            self::assertSame(['result' => 'back', 'name' => 'Farmboy Bram', 'waits' => false, 'told' => true], $back(41));
            self::assertSame([true, true, true, true, true], array_map(static fn (int $line): bool => $sees(700003, $line), [30, 31, 32, 40, 41]));
            self::assertSame([['800030', 'village', '700001', ' :Rude', '2026-12-24 10:00:30', '0', '0'], ['800041', 'village', '700002', 'A reply', '2026-12-24 10:00:41', '800040', '700001']],
                array_map('array_values', db_query('SELECT commentid,section,author,comment,postdate,parent,answered FROM commentary WHERE commentid IN (800030,800041) ORDER BY commentid')));
            self::assertSame([['700001'], ['700002']], array_map('array_values', db_query('SELECT msgto FROM mail WHERE msgto>700000 AND msgto<700100 ORDER BY msgto')));
            self::assertSame([['result' => 'down'], ['result' => 'down'], ['result' => 'replies'], ['result' => 'down']], array_map($back, [52, 54, 56, 79]));
            self::assertSame([], db_query('SELECT modid FROM moderatedcomments WHERE commentid IN (800030,800041)'));
            // And taken down again it is the game's own record, letter for letter but for the time and the reason.
            $was = db_query('SELECT comment FROM moderatedcomments WHERE commentid=800078')[0]['comment'];
            self::assertSame(['result' => 'back', 'name' => 'Farmboy Anna', 'waits' => false, 'told' => true], $back(78));
            db_query('DELETE FROM moderatedcomments WHERE commentid=800078');
            $line = db_query('SELECT * FROM commentary WHERE commentid=800078')[0];
            resurrection_comment_record(700005, $line, false, 'No.');
            self::assertSame($was, db_query('SELECT comment FROM moderatedcomments WHERE commentid=800078')[0]['comment']);
        } finally {
            if ($session === null) unset($GLOBALS['session']); else $GLOBALS['session'] = $session;
            [$_SESSION, $GLOBALS['translation_namespace'], $GLOBALS['translation_namespace_stack']] = [$kept[0] ?? [], $kept[1], $kept[2]];
            self::boardPutAway($times, $record);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheOldBoardsStepKeepsToAHostsTablePrefix(): void
    {
        // A host's tables can have a prefix: the step then reads and writes those alone, and drops the board's among them.
        $this->connect();
        $original = resurrection_database_snapshot();
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $step = StepCatalog::load(dirname(__DIR__, 2) . '/upgrades', '0024-the-old-board-goes')['apply'];
        $kinds = self::boardKinds();
        $rows = [];
        foreach ($kinds as $kind) foreach ($kind[0] as $table => $list) $rows[$table] = [...($rows[$table] ?? []), ...$list];
        $tables = ['accounts', 'clans', 'settings', 'commentary', 'moderatedcomments', ...self::FEED_TABLES, 'modules', 'module_hooks', 'module_event_hooks', 'module_settings', 'module_userprefs', 'module_objprefs'];
        $record = (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n'];
        try {
            self::boardPlayers();
            foreach ($tables as $table) {
                db_query("CREATE TABLE rzp_$table LIKE $table");
                if (in_array($table, ['accounts', 'clans', 'settings', 'modules'], true)) db_query("INSERT INTO rzp_$table SELECT * FROM $table");
            }
            self::boardPutAway($times, $record);
            self::oldBoard('1', 'rzp_');
            self::boardRows($rows, 'rzp_');
            foreach ($times as $row) db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?) ON DUPLICATE KEY UPDATE applied=VALUES(applied)', true, [$row['step'], $row['applied']]);
            $others = db_query("SELECT modulename FROM rzp_modules WHERE modulename<>'criersboard' ORDER BY modulename");
            $GLOBALS['DB_PREFIX'] = 'rzp_';
            $GLOBALS['settings'] = null;
            $step();
            $GLOBALS['DB_PREFIX'] = '';
            $GLOBALS['settings'] = null;
            $moved = self::moved('rzp_');
            self::assertSame(array_merge(...array_values(array_map(static fn (array $kind): array => $kind[1]['lines'], $kinds))), $moved['lines']);
            self::assertSame([12, 3, 1, 1, 2], [count($moved['records']), count($moved['reports']), count($moved['follows']), count($moved['blocks']), count($moved['seen'])]);
            self::assertSame($others, db_query('SELECT modulename FROM rzp_modules ORDER BY modulename'));
            self::assertSame([], db_query("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE '%criersboard%'"));
        } finally {
            $GLOBALS['DB_PREFIX'] = '';
            $GLOBALS['settings'] = null;
            foreach ([...$tables, ...self::BOARD_TABLES] as $table) db_query("DROP TABLE IF EXISTS rzp_$table");
            self::boardPutAway($times, $record);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    /**
     * Maintenance tasks 32 and 98: Thornquill's Gallery is 1.2 in the bundled registry (lib/installer/bundled_modules.php) as in
     * its file, so a game with 1.0 installed (the version before the profile page) or 1.1 (the one that had it) has a module upgrade pending, and
     * the upgrade leaves the same gallery rows a fresh install holds: the 1.2 row and its hooks, without the three of the profile page that went, and no
     * linklevel, which is the game's. From 1.1 steps 0021 and 0022 are pending with it, and the first moves what it held. Its settings and preferences are kept, and a rerun changes nothing.
     */
    public function testGalleryUpgradesFromItsEarlierVersionsToWhatAFreshInstallHolds(): void
    {
        $this->connect();
        // As scripts/upgrade.php runs it: a command has an empty request address, which a module upgrade's schema stack reads.
        $requestUri = $GLOBALS['REQUEST_URI'] ?? null;
        $schemas = [$GLOBALS['translation_namespace'] ?? null, $GLOBALS['translation_namespace_stack'] ?? null];
        $GLOBALS['REQUEST_URI'] = '';
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['translation_namespace_stack'] = [];
        $real = dirname(__DIR__, 2) . '/upgrades';
        $original = resurrection_database_snapshot();
        // As the bundled modules' upgrade test does: the module upgrade records the file's info keys, as the fresh install
        // does, and a module the module manager reinstalled holds get_module_info()'s (the same flags).
        $infokeys = db_query("SELECT infokeys FROM modules WHERE modulename='gallery'")[0]['infokeys'];
        db_query("UPDATE modules SET infokeys=? WHERE modulename='gallery'", true, [self::moduleFiles()['gallery'][1]]);
        $fresh = self::withoutLedgerTimes();
        self::assertSame('1.2', resurrection_bundled_module_versions()['gallery']);
        $hooks = static fn (): array => array_column(db_query("SELECT location FROM module_hooks WHERE modulename='gallery' ORDER BY location"), 'location');
        self::assertSame(['battle-victory', 'biostat', 'chooseportrait', 'ownportraits', 'playerportrait', 'village'], $hooks());
        $times = array_column(db_query("SELECT step,applied FROM upgrade_steps WHERE step IN ('0021-a-players-page','0022-the-staffs-side','0023-names-called','0024-the-old-board-goes')"), 'applied', 'step');
        $module = static fn (string $from): string => "- module gallery: upgrade from $from to 1.2";
        try {
            // A database with each: the version's own row and hooks; a setting the host changed, and a player's data, stay.
            foreach (['1.0' => ['battle-victory', 'playerportrait', 'village'], '1.1' => ['battle-victory', 'bioactions', 'bioinfo', 'biostat', 'playerportrait', 'superuser', 'village']] as $from => $had) {
                $from = (string)$from;
                db_query("UPDATE modules SET version=? WHERE modulename='gallery'", true, [$from]);
                db_query("DELETE FROM module_hooks WHERE modulename='gallery'");
                foreach ($had as $hook) db_query("INSERT INTO module_hooks (modulename,location,`function`,whenactive) VALUES ('gallery',?,'gallery_dohook','')", true, [$hook]);
                db_query("UPDATE module_settings SET value='7000' WHERE modulename='gallery' AND setting='titleprice'");
                db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','o:r:elf',1,'1') ON DUPLICATE KEY UPDATE value='1'");
                $steps = [];
                if ($from === '1.1') {
                    self::undoPlayersPage();
                    $steps = [self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD];
                    db_query("UPDATE module_settings SET value='8' WHERE modulename='gallery' AND setting='linklevel'");
                    db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','motto',1,'Nine down.'),('gallery','link1',1,'https://one.example'),('gallery','profiletime',1,'2026-12-24 10:11:12')");
                }
                $old = resurrection_database_snapshot();
                self::assertSame('behind', resurrection_database_state());
                self::assertSame(['Pending:', ...$steps, $module($from), 'Dry run: nothing was changed.'], $this->upgrade($real, false));
                self::assertSame($old, resurrection_database_snapshot());
                self::assertSame(['Pending:', ...$steps, $module($from), 'Applying:', ...($steps === [] ? [] : ['- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes']), "- upgraded module gallery from $from to 1.2",
                    'Upgrade complete: applied ' . count($steps) . ' upgrade step(s) and 1 module upgrade(s). The database is current.'], $this->upgrade($real, true));
                self::assertSame('1.2', db_query("SELECT version FROM modules WHERE modulename='gallery'")[0]['version']);
                self::assertSame(['battle-victory', 'biostat', 'chooseportrait', 'ownportraits', 'playerportrait', 'village'], $hooks());
                self::assertSame([[], $from === '1.1' ? '8' : '5'], [db_query("SELECT value FROM module_settings WHERE modulename='gallery' AND setting='linklevel'"), db_query("SELECT value FROM settings WHERE setting='linklevel'")[0]['value']]);
                self::assertSame('7000', db_query("SELECT value FROM module_settings WHERE modulename='gallery' AND setting='titleprice'")[0]['value'], 'a changed setting is kept');
                self::assertSame(['o:r:elf' => '1'], array_column(db_query("SELECT setting,value FROM module_userprefs WHERE modulename='gallery' AND userid=1"), 'value', 'setting'), 'a preference is kept');
                self::assertSame($from === '1.1' ? [['1', 'Nine down.', 'https://one.example', '2026-12-24 10:11:12']] : [], array_map('array_values', db_query('SELECT acctid,motto,link1,changed FROM account_pages')));
                // Put back what the host and the player changed: then it is what a fresh install holds, row for row.
                db_query("UPDATE module_settings SET value='5000' WHERE modulename='gallery' AND setting='titleprice'");
                db_query("DELETE FROM module_userprefs WHERE modulename='gallery' AND setting='o:r:elf' AND userid=1");
                db_query('DELETE FROM account_pages');
                db_query("UPDATE settings SET value='5' WHERE setting='linklevel'");
                self::assertSame($fresh, self::withoutLedgerTimes(), $from);
                self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            }
        } finally {
            db_query("UPDATE modules SET version='1.2', infokeys=? WHERE modulename='gallery'", true, [$infokeys]);
            db_query("UPDATE module_settings SET value='5000' WHERE modulename='gallery' AND setting='titleprice'");
            db_query("DELETE FROM module_userprefs WHERE modulename='gallery' AND setting='o:r:elf' AND userid=1");
            db_query("DELETE FROM module_userprefs WHERE modulename='gallery' AND setting IN ('motto','link1','profiletime')");
            self::restorePlayersPage();
            db_query("DELETE FROM upgrade_steps WHERE step IN ('0021-a-players-page','0022-the-staffs-side','0023-names-called','0024-the-old-board-goes')");
            foreach ($times as $step => $time) db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$step, $time]);
            $GLOBALS['settings'] = null;
            $GLOBALS['REQUEST_URI'] = $requestUri;
            [$GLOBALS['translation_namespace'], $GLOBALS['translation_namespace_stack']] = $schemas;
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testGalleryStepInstallsAndActivatesTheModuleAsTheFreshInstallDoes(): void
    {
        // Maintenance task 31 (Jim's decisions of 2026-12-19 and 2026-12-20): Thornquill's Gallery is the first module
        // Phoenix 2:33 LLC built for the game, bundled and on by default. The fresh install installs and activates it; a
        // database installed before has no row for it, and a module upgrade only raises the version of an installed
        // module. Step 0013 installs it through the fresh install's own two functions and activates it, in one
        // transaction, exactly as 0011 does for Deimos' Haberdashery, so the upgraded database holds the same gallery
        // row a fresh install does. A row already there, active or not, is left alone, no other row or table changes,
        // and a rerun changes nothing.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0013-gallery')['apply'];
        self::assertContains('gallery', resurrection_bundled_modules());
        self::assertContains('gallery', resurrection_recommended_modules());
        self::assertSame('1.2', resurrection_bundled_module_versions()['gallery']);
        try {
            self::forget(['0014-criersboard']);
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::undoGallery();
            $old = resurrection_database_snapshot();
            self::assertSame([], db_query("SELECT modulename FROM modules WHERE modulename='gallery'"));
            self::assertSame('behind', resurrection_database_state());
            self::assertSame(['Pending:', self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes',
                'Upgrade complete: applied 12 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            // The module's own rows, and nothing else but the ledger's new row.
            $after = resurrection_database_snapshot();
            unset($old['rows']['upgrade_steps'], $after['rows']['upgrade_steps']);
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery($old))))), self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress(self::withoutLodgebook(self::withoutGallery($after))))), 'no other table changed');
            self::assertSame('1', (string)db_query("SELECT active FROM modules WHERE modulename='gallery'")[0]['active'], 'step 0013 activated it');
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Run again: current, and nothing changes. The step itself, run again, changes nothing either.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            $step();
            self::assertSame($upgraded, resurrection_database_snapshot());
            // A row already there is left alone, whatever its state: inactive (as a host who turned it off leaves it, and
            // as this database holds it), active, or with its settings and hooks gone. Nothing changes, and a rerun
            // keeps it.
            foreach (['inactive' => static fn () => db_query("UPDATE modules SET active=0 WHERE modulename='gallery'"),
                      'active' => static fn () => db_query("UPDATE modules SET active=1 WHERE modulename='gallery'"),
                      'no settings or hooks' => static function (): void {
                          db_query("DELETE FROM module_settings WHERE modulename='gallery'");
                          db_query("DELETE FROM module_hooks WHERE modulename='gallery'");
                      }] as $state => $change) {
                $change();
                $before = resurrection_database_snapshot();
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state);
                $step();
                self::assertSame($before, resurrection_database_snapshot(), $state . ': a rerun keeps it');
                self::restoreGallery();
                self::restoreLodgebook();
                self::restoreBanAddress();
                self::restoreLongerValues();
                self::restoreOneFeed();
                self::restoreHalf();
                self::restoreTheFeed();
                self::restorePlayersPage();
            }
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
        // The step installs and activates the module with the fresh install's own functions, in a transaction of its own,
        // as 0011 does, and changes nothing where a row is there.
        $source = (string)file_get_contents($real . '/0013-gallery.php');
        self::assertStringContainsString("resurrection_install_bundled_module('gallery');", $source);
        self::assertStringContainsString("resurrection_activate_installed_modules(['gallery']);", $source);
        self::assertStringContainsString('beginTransaction()', $source);
        self::assertStringContainsString('->commit()', $source);
        self::assertStringContainsString('->rollBack()', $source);
        foreach (['UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'INSERT', 'set_module_setting', 'module_addhook'] as $own) self::assertStringNotContainsString($own, $source);
    }

    public function testLodgebookStepInstallsTheModuleAndPaysEveryKillOnce(): void
    {
        // Maintenance task 87 (Jim's decision of 2026-12-25): The Lodge's Book is bundled and on by default, and each account
        // gets 25 points for each dragon it has slain. Step 0015 does both in one transaction. The database is v1.1.0's: its
        // last step is 0010, so 0011 to 0015 are pending. Its players have 0, 1 and 40 kills, with points earned and spent.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $step = StepCatalog::load($real, '0015-lodgebook')['apply'];
        $players = ['LodgeNone' => [0, 0, 0], 'LodgeNoneSpent' => [0, 100, 40], 'LodgeOne' => [1, 0, 0], 'LodgeOneSpent' => [1, 50, 50], 'LodgeForty' => [40, 25, 10], 'LodgeRich' => [40, 4294967000, 7]];
        $paid = ['LodgeNone' => ['0', '0'], 'LodgeNoneSpent' => ['100', '40'], 'LodgeOne' => ['25', '0'], 'LodgeOneSpent' => ['75', '50'], 'LodgeForty' => ['1025', '10'], 'LodgeRich' => ['4294967295', '7']];
        $before = array_map(static fn (array $was): array => [(string)$was[1], (string)$was[2]], $players);
        $points = static function (): array {
            $found = [];
            foreach (db_query("SELECT login,donation,donationspent FROM accounts WHERE login LIKE 'Lodge%' ORDER BY acctid") as $row) $found[$row['login']] = [(string)$row['donation'], (string)$row['donationspent']];
            return $found;
        };
        $rows = static fn (): array => array_map('count', self::moduleRows('lodgebook'));
        self::assertSame('1.0', resurrection_bundled_module_versions()['lodgebook']);
        self::assertContains('lodgebook', resurrection_recommended_modules());
        try {
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::undoLodgebook();
            self::forget(['0014-criersboard']);
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            foreach ($players as $login => [$kills, $earned, $spent]) {
                db_query("INSERT INTO accounts (login,name,password,dragonkills,donation,donationspent,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,emailaddress,emailverified,emailvalidation,laston,regdate) VALUES (?,?,'x',?,?,?,'','','','','','','','','','','','2026-12-01 00:00:00','2026-12-01 00:00:00')",
                    true, [$login, $login, $kills, $earned, $spent]);
            }
            $old = resurrection_database_snapshot();
            // Shown first, and nothing changes.
            self::assertSame(['Pending:', self::HABERDASHER, self::CITIES, self::GALLERY, self::CRIERSBOARD, self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            // Stopped halfway, while it pays: neither the module nor a point of it is there.
            db_query("ALTER TABLE accounts ADD CONSTRAINT fixture_lodgebook CHECK (login<>'LodgeForty' OR donation<1000)");
            try {
                $this->upgrade($real, true);
                self::fail('The step paid past the constraint.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('0015-lodgebook', $error->getMessage());
            } finally { db_query('ALTER TABLE accounts DROP CONSTRAINT fixture_lodgebook'); }
            self::assertSame(['modules' => 0, 'module_settings' => 0, 'module_hooks' => 0], array_intersect_key($rows(), ['modules' => 1, 'module_settings' => 1, 'module_hooks' => 1]));
            self::assertSame($before, $points());
            self::assertNotContains('0015-lodgebook', self::ledger());
            // Run: the module as the fresh install has it, and each kill paid; what was spent is as it was.
            unset($GLOBALS['module_settings']['lodgebook']);
            self::assertSame(['Pending:', self::LODGEBOOK, self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 10 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($paid, $points());
            self::assertSame('1', (string)db_query("SELECT active FROM modules WHERE modulename='lodgebook'")[0]['active']);
            self::assertSame(['armorprice' => '50', 'changeprice' => '25', 'colorprice' => '100', 'killpoints' => '25', 'mountprice' => '50', 'nightsprice' => '25', 'weaponprice' => '50'],
                array_column(db_query("SELECT setting,value FROM module_settings WHERE modulename='lodgebook' ORDER BY setting"), 'value', 'setting'));
            // Run again; run after a stop between the step and its record; and the step by itself: nobody is paid twice.
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            self::forget(['0015-lodgebook', '0016-ban-address-length', '0017-longer-values-and-a-comma', '0018-one-feed-ground', '0019-half-of-a-place', '0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes']);
            self::assertSame('behind', resurrection_database_state());
            $this->upgrade($real, true);
            $step();
            self::assertSame($paid, $points());
            // The module there already, off, or with its settings gone: left as it is, and nobody is paid.
            foreach (["UPDATE modules SET active=0 WHERE modulename='lodgebook'", "DELETE FROM module_settings WHERE modulename='lodgebook'"] as $change) {
                db_query($change);
                $was = resurrection_database_snapshot();
                $step();
                self::assertSame($was, resurrection_database_snapshot());
            }
            self::assertSame($paid, $points());
            // Of the accounts only the points earned changed.
            db_query("UPDATE accounts SET donation=GREATEST(0, CAST(donation AS SIGNED) - 25 * CAST(dragonkills AS SIGNED)) WHERE login LIKE 'Lodge%' AND login<>'LodgeRich'");
            db_query("UPDATE accounts SET donation=4294967000 WHERE login='LodgeRich'");
            self::assertSame($old['rows']['accounts'], resurrection_database_snapshot()['rows']['accounts']);
        } finally {
            db_query("DELETE FROM accounts WHERE login LIKE 'Lodge%'");
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testBanAddressStepLengthensTheColumnAndKeepsEveryBan(): void
    {
        // Maintenance task 77: bans.ipfilter held 15 letters, so a ban on an address with colons could not be stored. Step 0016 makes it
        // 40, as a fresh install has it, and as accounts.lastip is. Every ban stored before stays as it was.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0016-ban-address-length')['apply'];
        $long = '2001:db8:1234:5678:9abc:def0:1234:5678';
        $bans = [['192.168.100.100', '', '2026-12-31 00:00:00', 'A whole address, 15 letters.'], ['198.51.', '', null, '`4For good.'], ['', str_repeat('f', 32), null, 'A browser.'], ['198.51.', '', '2027-01-31 00:00:00', 'The same start again.']];
        $stored = static fn (): array => db_query("SELECT ipfilter,uniqueid,banexpire,banreason,banner,lasthit FROM bans WHERE banner='UpgradeFixture' ORDER BY ipfilter,uniqueid,banreason");
        self::assertSame('varchar(40)', self::banAddressType(), 'the fresh install');
        self::assertSame('varchar(40)', (string)array_column(db_query('SHOW COLUMNS FROM accounts'), 'Type', 'Field')['lastip']);
        try {
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::assertSame('varchar(15)', self::banAddressType());
            foreach ($bans as [$address, $browser, $expires, $reason]) db_query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,?,?,?,'UpgradeFixture','2026-12-01 10:00:00')", true, [$address, $browser, $expires, $reason]);
            $was = $stored();
            self::assertCount(4, $was);
            try {
                db_query("INSERT INTO bans (ipfilter,banner,banreason) VALUES (?,'UpgradeFixture','Too long for it.')", true, [$long]);
                self::fail('A long address went into the old column.');
            } catch (\Throwable $error) { self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $error); }
            self::assertSame($was, $stored());
            $old = resurrection_database_snapshot();
            // Shown first, and nothing changes; then run.
            self::assertSame(['Pending:', self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::BANADDRESS, self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 9 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame('varchar(40)', self::banAddressType());
            self::assertSame($was, $stored(), 'every ban is as it was');
            $after = resurrection_database_snapshot();
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress($old)))['tables'], self::withoutOneFeed(self::withoutLongerValues(self::withoutBanAddress($after)))['tables'], 'no other table changed');
            // The step a second time, by itself, and one stopped before its record: nothing changes.
            $step();
            self::assertSame($after, resurrection_database_snapshot());
            self::forget(['0016-ban-address-length', '0017-longer-values-and-a-comma', '0018-one-feed-ground', '0019-half-of-a-place', '0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes']);
            $this->upgrade($real, true);
            self::assertSame($was, $stored());
            // A host's own longer column is not cut.
            db_query("ALTER TABLE bans MODIFY COLUMN ipfilter varchar(64) NOT NULL DEFAULT ''");
            $step();
            self::assertSame('varchar(64)', self::banAddressType());
            db_query("ALTER TABLE bans MODIFY COLUMN ipfilter varchar(40) NOT NULL DEFAULT ''");
            db_query("INSERT INTO bans (ipfilter,banner,banreason) VALUES (?,'UpgradeFixture','It fits now.')", true, [$long]);
            self::assertSame($long, db_query("SELECT ipfilter FROM bans WHERE banreason='It fits now.'")[0]['ipfilter']);
            db_query("DELETE FROM bans WHERE banner='UpgradeFixture'");
            self::assertSame($fresh, self::withoutLedgerTimes(), 'an upgraded database and a fresh one are the same');
        } finally {
            db_query("DELETE FROM bans WHERE banner='UpgradeFixture'");
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testLongerValuesStepLengthensTwoColumnsAndPutsTheSpaceAfterOneComma(): void
    {
        // Maintenance task 89: settings.value held 255 letters, so "About the operator" could not hold the 4,096 bytes its help says;
        // accounts.hashorse held 255, so nobody could own a mount above it; and the graveyard's bat god had no space after his comma.
        // Step 0017 makes all three as a fresh install has them, and every value stored before stays as it was.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0017-longer-values-and-a-comma')['apply'];
        $mountid = self::columnType('mounts', 'mountid');
        $player = (int)db_query('SELECT MIN(acctid) AS acctid FROM accounts')[0]['acctid'];
        $mount = (string)db_query('SELECT hashorse FROM accounts WHERE acctid=?', true, [$player])[0]['hashorse'];
        self::assertSame('0', $mount);
        // The same spelling under another number, and the ones that are not it, to the byte.
        $others = ['Vampirus,the Bat Gods' => 'Vampirus,the Bat Gods', 'vampirus,the bat god' => 'vampirus,the bat god', 'Vampirus,the Bat God ' => 'Vampirus,the Bat God ', 'Vampirus,  the Bat God' => 'Vampirus,  the Bat God', 'Vampirus, the Bat God' => 'Vampirus, the Bat God'];
        $names = static fn (): array => array_column(db_query("SELECT creatureid,creaturename FROM creatures WHERE creatureid=221 OR createdby='UpgradeFixture' ORDER BY creatureid"), 'creaturename');
        $values = static fn (): array => db_query("SELECT setting,value FROM settings WHERE setting LIKE 'fixture\\_%' ORDER BY setting");
        $refused = static function (string $sql, array $with): void {
            try { db_query($sql, true, $with); }
            catch (\Throwable $error) { self::assertStringContainsString('SQLSTATE 22', (string)($GLOBALS['dbinfo']['error_context'] ?? ''), $error->getMessage()); return; }
            self::fail('The old column took it.');
        };
        $clean = static function () use ($player): void {
            db_query("DELETE FROM settings WHERE setting LIKE 'fixture\\_%'");
            db_query("DELETE FROM creatures WHERE createdby='UpgradeFixture'");
            db_query('UPDATE accounts SET hashorse=0 WHERE acctid=?', true, [$player]);
        };
        self::assertSame(['text', $mountid], self::longerTypes(), 'the fresh install');
        self::assertSame(['Vampirus, the Bat God'], $names());
        try {
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::assertSame(['varchar(255)', str_replace('int', 'tinyint', str_replace('(11)', '(4)', $mountid))], self::longerTypes());
            foreach (['fixture_accents' => str_repeat('é', 255), 'fixture_spaces' => '  as it was  ', 'fixture_empty' => ''] as $setting => $value) db_query('INSERT INTO settings (setting,value) VALUES (?,?)', true, [$setting, $value]);
            db_query('UPDATE accounts SET hashorse=255 WHERE acctid=?', true, [$player]);
            foreach (['Vampirus,the Bat God', ...array_values($others)] as $name) db_query("INSERT INTO creatures (creaturename,creaturelevel,createdby) VALUES (?,16,'UpgradeFixture')", true, [$name]);
            $refused("INSERT INTO settings (setting,value) VALUES ('fixture_long',?)", [str_repeat('é', 256)]);
            $refused('UPDATE accounts SET hashorse=256 WHERE acctid=?', [$player]);
            $was = $values();
            self::assertCount(3, $was);
            $old = resurrection_database_snapshot();
            // Shown first, and nothing changes; then run.
            self::assertSame(['Pending:', self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::LONGERVALUES, self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 8 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame(['text', $mountid], self::longerTypes());
            self::assertSame($was, $values(), 'every setting is as it was');
            self::assertSame('255', (string)db_query('SELECT hashorse FROM accounts WHERE acctid=?', true, [$player])[0]['hashorse']);
            self::assertSame(['Vampirus, the Bat God', 'Vampirus, the Bat God', ...array_values($others)], $names());
            $after = resurrection_database_snapshot();
            $after['rows']['upgrade_steps'] = $old['rows']['upgrade_steps'];
            self::assertSame(self::withoutOneFeed(self::withoutLongerValues($old)), self::withoutOneFeed(self::withoutLongerValues($after)), 'nothing else changed');
            // The step a second time, by itself, and one stopped before its record: nothing changes.
            $after = resurrection_database_snapshot();
            $step();
            self::assertSame($after, resurrection_database_snapshot());
            self::forget(['0017-longer-values-and-a-comma', '0018-one-feed-ground', '0019-half-of-a-place', '0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes']);
            $once = self::withoutLedgerTimes();
            $this->upgrade($real, true);
            $twice = self::withoutLedgerTimes();
            unset($once['rows']['upgrade_steps'], $twice['rows']['upgrade_steps']);
            self::assertSame($once, $twice);
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            // The ledger has the time of the step's second run (maintenance task 89b: until then it was compared with the first's, and differed when the
            // clock's second had turned).
            $after['rows']['upgrade_steps'] = resurrection_database_snapshot()['rows']['upgrade_steps'];
            // One of the three done and the rest not: only the rest is made.
            db_query("ALTER TABLE settings MODIFY COLUMN value varchar(255) NOT NULL DEFAULT ''");
            $step();
            self::assertSame($after, resurrection_database_snapshot());
            // What a host made longer still is left as it is.
            db_query("ALTER TABLE settings MODIFY COLUMN value mediumtext NOT NULL DEFAULT ('')");
            db_query("ALTER TABLE accounts MODIFY COLUMN hashorse bigint(20) unsigned NOT NULL DEFAULT '0'");
            $wider = self::longerTypes();
            $step();
            self::assertSame($wider, self::longerTypes());
            self::assertSame('mediumtext', $wider[0]);
            self::assertStringStartsWith('bigint', $wider[1]);
            db_query("ALTER TABLE settings MODIFY COLUMN value text NOT NULL DEFAULT ('')");
            db_query("ALTER TABLE accounts MODIFY COLUMN hashorse int(11) unsigned NOT NULL DEFAULT '0'");
            // And what could not be stored before fits.
            db_query("INSERT INTO settings (setting,value) VALUES ('fixture_long',?)", true, [str_repeat('é', 2048)]);
            self::assertSame(str_repeat('é', 2048), db_query("SELECT value FROM settings WHERE setting='fixture_long'")[0]['value']);
            db_query('UPDATE accounts SET hashorse=4294967295 WHERE acctid=?', true, [$player]);
            self::assertSame('4294967295', (string)db_query('SELECT hashorse FROM accounts WHERE acctid=?', true, [$player])[0]['hashorse']);
            $clean();
            self::assertSame($fresh, self::withoutLedgerTimes(), 'an upgraded database and a fresh one are the same');
        } finally {
            $clean();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testOneFeedStepMakesTheGroundAndKeepsEveryLineAndRecord(): void
    {
        // Maintenance task 95: step 0018 makes what the one feed stands on, thirteen changes, as a fresh install has them, and every line and
        // every record stored before stays as it was. From the shape of 1.2.0-rc.1, which is the one before it, and from 1.1.0's, whose last step
        // is 0010; run twice; and stopped after each of its changes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0018-one-feed-ground')['apply'];
        $length = static fn (): string => self::columnType('commentary', 'comment');
        $key = static fn (string $table, string $name): array => array_column(db_query('SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX', true, [$table, $name]), 'col');
        $lines = [[21, 'village', str_repeat('龍', 200)], [0, 'inn', '/gameThe fire burns low.'], [21, 'clan-3', ':`3says, "`#  two spaces `3"'], [22, null, '']];
        $record = serialize(['commentid' => '77', 'section' => 'village', 'author' => '21', 'comment' => 'Deleted long ago.', 'postdate' => '2026-12-01 10:00:00', 'name' => 'Fixture', 'login' => 'fixture', 'clanrank' => '0', 'clanshort' => null]);
        $store = static function () use ($lines, $record): void {
            foreach ($lines as [$author, $section, $said]) db_query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', true, [$section, $author, $said, '2026-12-01 10:00:00']);
            db_query("INSERT INTO moderatedcomments (comment,moderator,moddate) VALUES (?,1,'2026-12-01 11:00:00')", true, [$record]);
        };
        $first = [(int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'], (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n']];
        $clean = static function () use ($first): void {
            db_query('DELETE FROM commentary WHERE commentid>?', true, [$first[0]]);
            db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$first[1]]);
        };
        $was = static fn (): array => [db_query('SELECT commentid,section,author,comment,postdate FROM commentary ORDER BY commentid'), db_query('SELECT modid,comment,moderator,moddate FROM moderatedcomments ORDER BY modid')];
        self::assertSame('varchar(400)', $length(), 'the fresh install');
        try {
            // 1.2.0-rc.1's shape.
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::assertSame('varchar(200)', $length());
            self::assertSame([], db_query("SHOW TABLES LIKE 'account\\_follows'"));
            $store();
            $stored = $was();
            $old = resurrection_database_snapshot();
            // Shown first, and nothing changes; then run.
            self::assertSame(['Pending:', self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::ONEFEED, self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 7 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame($stored, $was(), 'every line and every record is as it was');
            self::assertSame([['n' => (string)count($stored[0])]], db_query('SELECT COUNT(*) AS n FROM commentary WHERE parent=0'));
            self::assertSame([['n' => (string)count($stored[1])]], db_query('SELECT COUNT(*) AS n FROM moderatedcomments WHERE commentid=0 AND author=0 AND byauthor=0'));
            $after = resurrection_database_snapshot();
            $after['rows']['upgrade_steps'] = $old['rows']['upgrade_steps'];
            self::assertSame(self::withoutOneFeed($old), self::withoutOneFeed($after), 'nothing else changed');
            // The step a second time, by itself, and one stopped before its record: nothing changes.
            $after = resurrection_database_snapshot();
            $step();
            self::assertSame($after, resurrection_database_snapshot());
            self::forget(['0018-one-feed-ground', '0019-half-of-a-place', '0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes']);
            $this->upgrade($real, true);
            self::assertSame($stored, $was());
            self::assertSame(['The database is current: 24 of 24 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($real, true));
            // What a host made longer still is left as it is, and a key of the same name on other columns is put right.
            db_query("ALTER TABLE commentary MODIFY COLUMN comment varchar(500) NOT NULL DEFAULT ''");
            db_query('ALTER TABLE commentary DROP KEY author, ADD KEY author (author), DROP KEY parent, ADD KEY parent (parent,postdate)');
            db_query('ALTER TABLE moderatedcomments DROP KEY commentid, ADD KEY commentid (moderator)');
            $step();
            self::assertSame('varchar(500)', $length());
            self::assertSame([['author', 'parent'], ['parent'], ['commentid']], [$key('commentary', 'author'), $key('commentary', 'parent'), $key('moderatedcomments', 'commentid')]);
            db_query("ALTER TABLE commentary MODIFY COLUMN comment varchar(400) NOT NULL DEFAULT ''");
            db_query('UPDATE commentary SET comment=? WHERE commentid>? AND author=0', true, [str_repeat('龍', 400), $first[0]]);
            $clean();
            self::assertSame($fresh, self::withoutLedgerTimes(), 'an upgraded database and a fresh one are the same');

            // A run stopped after each of its changes, the last of them before its record: the next one makes the rest.
            $changes = array_keys(self::ONE_FEED_CHANGES);
            self::assertCount(13, $changes);
            foreach (range(1, 13) as $made) {
                self::undoPlayersPage();
                self::undoTheFeed();
                self::undoHalf();
                self::undoOneFeed($made);
                $store();
                $stored = $was();
                self::assertSame('behind', resurrection_database_state(), $changes[$made - 1]);
                self::assertSame('- applied and recorded step 0018-one-feed-ground', $this->upgrade($real, true)[9], $changes[$made - 1]);
                self::assertSame($stored, $was(), $changes[$made - 1]);
                $clean();
                self::assertSame($fresh, self::withoutLedgerTimes(), 'stopped after ' . $changes[$made - 1]);
            }

            // 1.1.0's shape: from before 0011, the last step it has being 0010.
            self::undoPlayersPage();
            self::undoTheFeed();
            self::undoHalf();
            self::undoOneFeed();
            self::undoLongerValues();
            self::undoBanAddress();
            self::forget(['0014-criersboard']);
            self::undoLodgebook();
            self::undoGallery();
            self::undoCities();
            self::undoHaberdasher();
            self::assertSame('0010-mail-from-name', db_query('SELECT MAX(step) AS step FROM upgrade_steps')[0]['step']);
            $store();
            $stored = $was();
            $done = $this->upgrade($real, true);
            self::assertSame('Upgrade complete: applied 14 upgrade step(s) and 0 module upgrade(s). The database is current.', end($done));
            self::assertSame($stored, $was());
            $clean();
            self::keepHaberdasher();
            self::keepCities();
            self::keepGallery();
            self::keepLodgebook();
            self::assertSame($fresh, self::withoutLedgerTimes(), 'from 1.1.0');
        } finally {
            $clean();
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheOlderLimitsSettingGoesWhateverItHolds(): void
    {
        // Maintenance task 96: step 0019 deletes postinglimit, which a fresh install has no more, whatever a host had it at, and nothing else.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0019-half-of-a-place')['apply'];
        self::assertSame([], db_query("SELECT setting FROM settings WHERE setting='postinglimit'"), 'the fresh install');
        try {
            foreach (['1', '0', '', 'anything'] as $value) {
                self::undoPlayersPage();
                self::undoTheFeed();
                self::undoHalf();
                db_query("UPDATE settings SET value=? WHERE setting='postinglimit'", true, [$value]);
                db_query("INSERT INTO settings (setting,value) VALUES ('postinglimits','kept')");
                $old = resurrection_database_snapshot();
                self::assertSame(['Pending:', self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
                self::assertSame($old, resurrection_database_snapshot());
                self::assertSame(['Pending:', self::HALF, self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 6 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
                $after = resurrection_database_snapshot();
                self::assertSame(array_values(array_diff($old['rows']['settings'], $after['rows']['settings'])), array_values(array_filter($old['rows']['settings'], static fn (string $row): bool => str_contains($row, '"postinglimit"'))));
                // And step 0021's linklevel (Maintenance task 98).
                self::assertSame(['{"setting":"linklevel","value":"5"}'], array_values(array_diff($after['rows']['settings'], $old['rows']['settings'])));
                // A second run changes nothing.
                $step();
                self::assertSame($after, resurrection_database_snapshot());
                db_query("DELETE FROM settings WHERE setting='postinglimits'");
                self::assertSame($fresh, self::withoutLedgerTimes(), 'an upgraded database and a fresh one are the same');
            }
        } finally {
            db_query("DELETE FROM settings WHERE setting='postinglimits'");
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheFeedStepSaysWhoseWordsAReplyAnswersAndMakesItsTable(): void
    {
        // Maintenance task 97: step 0020 makes what the feed's number and its tabs are read by, four changes, as a fresh install has them, and every line stays as it was. From
        // the shape before it, with replies to a player, to themselves, to the game's own line, to a post staff deleted and can put back, and to one that is gone; run twice; and
        // stopped after each of its changes.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0020-the-feed')['apply'];
        $first = [(int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'], (int)db_query('SELECT COALESCE(MAX(modid),0) AS n FROM moderatedcomments')[0]['n']];
        $clean = static function () use ($first): void {
            db_query('DELETE FROM commentary WHERE commentid>?', true, [$first[0]]);
            db_query('DELETE FROM moderatedcomments WHERE modid>?', true, [$first[1]]);
        };
        $says = static function (int $author, string $said, int $parent = 0): int {
            db_query("INSERT INTO commentary (section,author,comment,postdate,parent) VALUES ('village',?,?,'2026-12-31 10:00:00',?)", true, [$author, $said, $parent]);
            return (int)db_insert_id();
        };
        // What each line says, and the account whose words it answers once the step has run.
        $store = static function () use ($says, $first): array {
            $post = $says(21, 'A post of 21.');
            $game = $says(0, '/gameThe fire burns low.');
            $deleted = $first[0] + 900000;
            db_query("INSERT INTO moderatedcomments (comment,moderator,moddate,commentid,author,byauthor) VALUES ('',1,'2026-12-31 11:00:00',?,23,0)", true, [$deleted]);
            foreach ([[22, $post], [21, $post], [22, $game], [22, $deleted], [22, $deleted + 1]] as $n => [$author, $parent]) $says($author, "Reply $n.", $parent);
            return ['A post of 21.' => '0', '/gameThe fire burns low.' => '0', 'Reply 0.' => '21', 'Reply 1.' => '21', 'Reply 2.' => '0', 'Reply 3.' => '23', 'Reply 4.' => '0'];
        };
        $answered = static fn (): array => array_column(db_query('SELECT comment,answered FROM commentary WHERE commentid>? ORDER BY commentid', true, [$first[0]]), 'answered', 'comment');
        $was = static fn (): array => [db_query('SELECT commentid,section,author,comment,postdate,parent FROM commentary ORDER BY commentid'), db_query('SELECT modid,comment,moderator,moddate,commentid,author,byauthor FROM moderatedcomments ORDER BY modid')];
        $key = static fn (): array => array_column(db_query("SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commentary' AND INDEX_NAME='answered' ORDER BY SEQ_IN_INDEX"), 'col');
        try {
            self::undoPlayersPage();
            self::undoTheFeed();
            self::assertSame([[], []], [$key(), db_query("SHOW TABLES LIKE 'account\\_feed'")]);
            $wanted = $store();
            $stored = $was();
            $old = resurrection_database_snapshot();
            self::assertSame(['Pending:', self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false));
            self::assertSame($old, resurrection_database_snapshot());
            self::assertSame(['Pending:', self::THEFEED, self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 5 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
            self::assertSame([$wanted, $stored, ['answered', 'commentid'], []], [$answered(), $was(), $key(), db_query('SELECT * FROM account_feed')], 'nobody has read a reply, and every line and record is as it was');
            $after = resurrection_database_snapshot();
            $after['rows']['upgrade_steps'] = $old['rows']['upgrade_steps'];
            self::assertSame(self::withoutPlayersPage(self::withoutTheFeed($old)), self::withoutPlayersPage(self::withoutTheFeed($after)), 'nothing else changed but what step 0021 does');
            // The step a second time, by itself, and one stopped before its record: nothing changes, and what a player has read stays.
            db_query('INSERT INTO account_feed (acctid,repliesseen) VALUES (21,5)');
            $after = resurrection_database_snapshot();
            $step();
            self::assertSame($after, resurrection_database_snapshot());
            // Steps run in order: the one after it runs again too.
            self::forget(['0020-the-feed', '0021-a-players-page', '0022-the-staffs-side', '0023-names-called', '0024-the-old-board-goes']);
            $this->upgrade($real, true);
            self::assertSame([['acctid' => '21', 'repliesseen' => '5']], db_query('SELECT * FROM account_feed'));
            db_query('DELETE FROM account_feed');
            // A key of the same name on other columns is put right.
            db_query('ALTER TABLE commentary DROP KEY answered, ADD KEY answered (answered,author)');
            $step();
            self::assertSame(['answered', 'commentid'], $key());
            $clean();
            self::assertSame($fresh, self::withoutLedgerTimes(), 'an upgraded database and a fresh one are the same');

            // A run stopped after each of its changes, the last of them before its record: the next one makes the rest.
            foreach (array_keys(self::THE_FEED_CHANGES) as $n => $change) {
                $wanted = $store();
                $stored = $was();
                if ($n > 0) $step();
                self::undoPlayersPage();
                self::undoTheFeed($n + 1);
                self::assertSame('behind', resurrection_database_state(), $change);
                self::assertSame('- applied and recorded step 0020-the-feed', $this->upgrade($real, true)[7], $change);
                self::assertSame([$wanted, $stored], [$answered(), $was()], $change);
                $clean();
                self::assertSame($fresh, self::withoutLedgerTimes(), "stopped after $change");
            }
        } finally {
            $clean();
            db_query('DROP TABLE IF EXISTS account_feed');
            self::restoreTheFeed();
            self::restorePlayersPage();
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            $GLOBALS['settings'] = null;
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    /**
     * What players had on their pages under Thornquill's Gallery, as its preferences, and the row of account_pages each has once step 0021 has run: a motto in colors with marks that SQL reads, links
     * with one left out between them, a blocked motto with links, one blocked and nothing else, links alone, and a time only a hand in the database stored.
     * @return array{0: array<int, array<string, string>>, 1: list<array<string, string|null>>}
     */
    private static function pagesFromTheGallery(): array
    {
        $blocked = '`iBlocked for inappropriate usage`i';
        $prefs = [
            21 => ['motto' => "`^Nine `7down; it's \"one\" to go. \\ %s é", 'link1' => 'https://one.example/a?b=1&c=2', 'link3' => 'https://three.example', 'profiletime' => '2026-12-24 10:11:12'],
            22 => ['motto' => $blocked, 'mottoblocked' => '1', 'link5' => 'https://five.example', 'profiletime' => '2026-12-25 00:00:00'],
            23 => ['motto' => $blocked, 'mottoblocked' => '1', 'profiletime' => '2026-12-26 23:59:59'],
            24 => ['link2' => 'https://' . str_repeat('a', 180) . '.example', 'profiletime' => '2026-12-27 01:02:03'],
            25 => ['motto' => 'Kept.', 'profiletime' => 'yesterday'],
        ];
        $rows = [];
        foreach ($prefs as $id => $held) {
            $row = ['acctid' => (string)$id, 'motto' => $held['motto'] ?? '', 'mottoblocked' => $held['mottoblocked'] ?? '0'];
            for ($n = 1; $n <= 5; $n++) $row['link' . $n] = $held['link' . $n] ?? '';
            $rows[] = $row + ['banner' => '', 'pinned' => '0', 'changed' => $held['profiletime'] === 'yesterday' ? null : $held['profiletime']];
        }
        return [$prefs, $rows];
    }

    public function testThePlayersPageStepMovesEveryMottoAndLinkOutOfTheGallery(): void
    {
        // Maintenance task 98: step 0021 makes account_pages and account_page_reports, moves every player's motto and links there from the gallery's preferences, and makes its setting
        // linklevel the game's. With the gallery on, off and not installed; what else the gallery keeps of a player stays; and stopped after each of its changes.
        $this->connect();
        $requestUri = $GLOBALS['REQUEST_URI'] ?? null;
        $schemas = [$GLOBALS['translation_namespace'] ?? null, $GLOBALS['translation_namespace_stack'] ?? null];
        $GLOBALS['REQUEST_URI'] = '';
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['translation_namespace_stack'] = [];
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $step = StepCatalog::load($real, '0021-a-players-page')['apply'];
        [$prefs, $rows] = self::pagesFromTheGallery();
        $was = db_query("SELECT active FROM modules WHERE modulename='gallery'")[0]['active'];
        $theirs = ['o:c:4' => '1', 'shown' => 'c:4', 'u:c:4' => '1'];
        $store = static function (array $of) use ($theirs): void {
            foreach ($of as $id => $held) foreach ($held + $theirs as $name => $value) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,?)", true, [$name, $id, $value]);
            // A preference of another module with the same name is nobody's motto.
            db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('fixture_other','motto',21,'Not a motto.')");
        };
        $clean = static function (): void {
            db_query("DELETE FROM module_userprefs WHERE userid>20 AND modulename IN ('gallery','fixture_other')");
            if (db_table_exists('account_pages')) db_query('DELETE FROM account_pages');
        };
        $level = static fn (): array => [db_query("SELECT value FROM settings WHERE setting='linklevel'")[0]['value'] ?? null, db_query("SELECT value FROM module_settings WHERE modulename='gallery' AND setting='linklevel'")[0]['value'] ?? null];
        $kept = static fn (): array => array_column(db_query("SELECT CONCAT(userid,' ',setting) AS k,value FROM module_userprefs WHERE modulename='gallery' AND userid>20 ORDER BY userid,setting"), 'value', 'k');
        $stays = [];
        foreach (array_keys($prefs) as $id) foreach ($theirs as $name => $value) $stays["$id $name"] = $value;
        try {
            foreach (['on' => '1', 'off' => '0', 'not installed' => null] as $gallery => $active) {
                foreach (['7' => '7', '15' => '15', '99' => '5', 'x' => '5'] as $host => $wanted) {
                    $host = (string)$host;
                    self::undoPlayersPage();
                    if ($active === null) self::undoGallery();
                    else {
                        db_query("UPDATE modules SET active=? WHERE modulename='gallery'", true, [$active]);
                        db_query("UPDATE module_settings SET value=? WHERE modulename='gallery' AND setting='linklevel'", true, [$host]);
                    }
                    self::forget(['0021-a-players-page']);
                    if ($active === null) db_query("INSERT INTO upgrade_steps (step,applied) VALUES ('0013-gallery',NOW())");
                    $store($prefs);
                    $old = resurrection_database_snapshot();
                    self::assertSame(['Pending:', self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false), "$gallery $host");
                    self::assertSame($old, resurrection_database_snapshot());
                    self::assertSame(['Pending:', self::PLAYERSPAGE, self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 4 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true));
                    self::assertSame($rows, db_query('SELECT * FROM account_pages ORDER BY acctid'), "$gallery: every motto, mark, link and time, as it was");
                    self::assertSame($stays, $kept(), "$gallery: nothing of the page is left there, and the portraits are");
                    self::assertSame([$active === null ? '5' : $wanted, null], $level(), "$gallery $host");
                    self::assertSame([], db_query('SELECT * FROM account_page_reports'));
                    $after = resurrection_database_snapshot();
                    $same = static function (array $snapshot): array {
                        $snapshot = self::withoutPlayersPage($snapshot);
                        unset($snapshot['rows']['upgrade_steps'], $snapshot['rows']['module_userprefs']);
                        return $snapshot;
                    };
                    self::assertSame($same($old), $same($after), "$gallery: nothing else changed");
                    // The step a second time: nothing changes, and what a player wrote since stays.
                    db_query("UPDATE account_pages SET motto='Newer.',banner='forest',pinned=7 WHERE acctid=25");
                    db_query("UPDATE settings SET value='9' WHERE setting='linklevel'");
                    $after = resurrection_database_snapshot();
                    $step();
                    self::assertSame($after, resurrection_database_snapshot());
                    $clean();
                    db_query("UPDATE settings SET value='5' WHERE setting='linklevel'");
                    if ($active === null) self::restoreGallery();
                    else db_query("UPDATE modules SET active=? WHERE modulename='gallery'", true, [$was]);
                    self::assertSame($fresh, self::withoutLedgerTimes(), "$gallery: an upgraded database and a fresh one are the same");
                }
            }

            // More players than one transaction takes, and a run stopped after each change: after either table, after 500 players, and after the game's setting. The next one makes the rest.
            $many = [];
            for ($id = 1001; $id <= 1620; $id++) $many[$id] = ['motto' => "Motto $id.", 'link1' => "https://n$id.example", 'profiletime' => '2026-12-24 10:11:12'];
            $states = ['account_pages' => 1, 'account_page_reports' => 2, '500 players' => 2, "the game's linklevel" => 3, "the gallery's linklevel, before the record" => 4];
            foreach ($states as $state => $made) {
                $step();
                self::undoPlayersPage($made);
                if ($made === 3) self::assertSame(['5', '5'], $level());
                $store($many);
                if ($state !== 'account_pages' && $state !== 'account_page_reports') {
                    // As the step leaves them: the players it has moved have their row, and no preference.
                    foreach (array_slice($many, 0, $state === '500 players' ? 500 : 620, true) as $id => $held) {
                        db_query('INSERT INTO account_pages (acctid,motto,link1,changed) VALUES (?,?,?,?)', true, [$id, $held['motto'], $held['link1'], $held['profiletime']]);
                        db_query("DELETE FROM module_userprefs WHERE modulename='gallery' AND userid=? AND setting IN ('motto','link1','profiletime')", true, [$id]);
                    }
                }
                self::assertSame('behind', resurrection_database_state(), $state);
                self::assertSame('- applied and recorded step 0021-a-players-page', $this->upgrade($real, true)[6], $state);
                self::assertSame(array_map(static fn (int $id): array => [(string)$id, "Motto $id.", "https://n$id.example", '2026-12-24 10:11:12'], array_keys($many)),
                    array_map('array_values', db_query('SELECT acctid,motto,link1,changed FROM account_pages ORDER BY acctid')), $state);
                self::assertSame([], db_query("SELECT userid FROM module_userprefs WHERE modulename='gallery' AND setting IN ('motto','link1','profiletime')"), $state);
                self::assertSame(['5', null], $level(), $state);
                $clean();
                self::assertSame($fresh, self::withoutLedgerTimes(), "stopped after $state");
            }
        } finally {
            $clean();
            db_query("DELETE FROM settings WHERE setting='linklevel'");
            self::restoreGallery();
            db_query("UPDATE modules SET active=? WHERE modulename='gallery'", true, [$was]);
            self::restorePlayersPage();
            db_query("DELETE FROM upgrade_steps WHERE step='0013-gallery'");
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            $GLOBALS['settings'] = null;
            $GLOBALS['REQUEST_URI'] = $requestUri;
            [$GLOBALS['translation_namespace'], $GLOBALS['translation_namespace_stack']] = $schemas;
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheStaffsSideStepKeepsEveryRecordAndEveryReport(): void
    {
        // Maintenance task 99: step 0022 gives a record its reason and its ban, a page's report its copy, and makes moderatedpages. The records and the reports that are there stay as they
        // are, with no reason, no ban and no copy, whether the run goes through or is stopped after any of its changes, and an upgraded database is a fresh one's but for them.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $copy = serialize(['commentid' => '77', 'section' => 'inn', 'author' => '21', 'comment' => "Gone. \u{1F409}", 'postdate' => '2026-12-24 10:11:12', 'parent' => '0', 'name' => 'Page Gone', 'login' => 'Gone', 'clanrank' => '0', 'clanshort' => null]);
        $store = static function () use ($copy): void {
            // A record from before maintenance task 95, one of staff's since, and one its author took down.
            foreach ([[0, 0, 0], [77, 21, 0], [78, 21, 1]] as $n => [$line, $author, $own]) {
                db_query('INSERT INTO moderatedcomments (modid,comment,moderator,moddate,commentid,author,byauthor) VALUES (?,?,?,?,?,?,?)', true, [9001 + $n, $copy, $own === 1 ? 21 : 1, '2026-12-24 10:11:12', $line, $author, $own]);
            }
            db_query("INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (77,22,'Rude.','2026-12-24 10:00:00',0),(78,22,'','2026-12-24 10:00:00',1)");
            db_query("INSERT INTO account_page_reports (reportid,acctid,reporter,reason,reportdate,closed) VALUES (9001,21,22,'The motto.','2026-12-24 10:00:00',0),(9002,21,23,'','2026-12-24 10:00:00',1)");
        };
        $clean = static function (): void {
            db_query('DELETE FROM moderatedcomments WHERE modid>9000');
            db_query('DELETE FROM commentary_reports WHERE reporter IN (22,23)');
            db_query('DELETE FROM account_page_reports WHERE reportid>9000');
        };
        $kept = static fn (): array => [db_query('SELECT modid,comment,moderator,moddate,commentid,author,byauthor FROM moderatedcomments ORDER BY modid'), db_query('SELECT * FROM commentary_reports ORDER BY commentid,reporter'),
            db_query('SELECT reportid,acctid,reporter,reason,reportdate,closed FROM account_page_reports ORDER BY reportid')];
        $step = StepCatalog::load($real, '0022-the-staffs-side')['apply'];
        try {
            foreach ([0 => 'from main', ...array_map(static fn (string $change): string => 'stopped after ' . $change, array_keys(self::STAFFS_SIDE_CHANGES))] as $made => $state) {
                self::undoStaffsSide($made);
                $store();
                $held = $kept();
                $old = resurrection_database_snapshot();
                self::assertSame('behind', resurrection_database_state(), $state);
                self::assertSame(['Pending:', self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false), $state);
                self::assertSame($old, resurrection_database_snapshot(), $state);
                self::assertSame(['Pending:', self::STAFFSSIDE, self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true), $state);
                self::assertSame($held, $kept(), $state);
                self::assertSame([['reason' => '', 'banned' => '0']], db_query('SELECT DISTINCT reason,banned FROM moderatedcomments'), $state);
                self::assertSame([['was' => null]], db_query('SELECT DISTINCT `was` FROM account_page_reports'), $state);
                self::assertSame([], db_query('SELECT * FROM moderatedpages'), $state);
                // A second time: nothing changes, and what staff did since stays.
                db_query("UPDATE moderatedcomments SET reason='Because.',banned=1 WHERE modid=9002");
                db_query("UPDATE account_page_reports SET `was`='{\"motto\":\"Hail\"}' WHERE reportid=9001");
                db_query("INSERT INTO moderatedpages (modid,acctid,moderator,moddate,reason,parts) VALUES (9001,21,1,'2026-12-24 10:11:12','Because.','{\"motto\":\"Hail\"}')");
                $after = resurrection_database_snapshot();
                $step();
                self::assertSame($after, resurrection_database_snapshot(), $state);
                db_query('DELETE FROM moderatedpages');
                $clean();
                self::assertSame($fresh, self::withoutLedgerTimes(), $state . ': an upgraded database and a fresh one are the same');
            }
        } finally {
            db_query('DELETE FROM moderatedcomments WHERE modid>9000');
            db_query('DELETE FROM commentary_reports WHERE reporter IN (22,23)');
            db_query('DELETE FROM account_page_reports WHERE reportid>9000');
            self::restoreStaffsSide();
            db_query('DELETE FROM moderatedpages');
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testTheNamesCalledStepMakesItsTableAndLooksThroughNoOldLine(): void
    {
        // Maintenance task 100: step 0023 makes commentary_names, empty: what was said before calls nobody, whatever it says. Every line, like and record stays as it is, whether the run
        // goes through or was stopped after the change, and an upgraded database is a fresh one's.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $player = (int)db_query('SELECT MIN(acctid) AS n FROM accounts')[0]['n'];
        $name = resurrection_shown_name(db_query('SELECT name,title,ctitle FROM accounts WHERE acctid=?', true, [$player])[0]);
        $clean = static function (): void {
            db_query('DELETE FROM commentary WHERE commentid>900000');
            db_query('DELETE FROM commentary_likes WHERE commentid>900000');
        };
        $step = StepCatalog::load($real, '0023-names-called')['apply'];
        try {
            foreach (['from main', 'stopped after commentary_names'] as $made => $state) {
                self::undoNamesCalled($made);
                db_query("INSERT INTO commentary (commentid,section,author,comment,postdate,parent,answered) VALUES (900001,'inn',?,?,'2026-12-24 10:11:12',0,0),(900002,'inn',?,?,'2026-12-24 10:12:12',900001,?)", true, [$player, "Well met, @$name.", $player, "@$name @$name", $player]);
                db_query("INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (900001,?,'2026-12-24 10:13:12')", true, [$player]);
                $held = static fn (): array => [db_query('SELECT * FROM commentary ORDER BY commentid'), db_query('SELECT * FROM commentary_likes ORDER BY commentid,acctid')];
                $before = $held();
                $old = resurrection_database_snapshot();
                self::assertSame('behind', resurrection_database_state(), $state);
                self::assertSame(['Pending:', self::NAMESCALLED, self::OLDBOARD, 'Dry run: nothing was changed.'], $this->upgrade($real, false), $state);
                self::assertSame($old, resurrection_database_snapshot(), $state);
                self::assertSame(['Pending:', self::NAMESCALLED, self::OLDBOARD, 'Applying:', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes', 'Upgrade complete: applied 2 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($real, true), $state);
                self::assertSame([$before, []], [$held(), db_query('SELECT * FROM commentary_names')], $state);
                // A second time: nothing changes, and whom a line calls since stays.
                db_query('INSERT INTO commentary_names (commentid,acctid,name) VALUES (900001,?,?)', true, [$player, $name]);
                $after = resurrection_database_snapshot();
                $step();
                self::assertSame($after, resurrection_database_snapshot(), $state);
                db_query('DELETE FROM commentary_names');
                $clean();
                db_query('ALTER TABLE commentary AUTO_INCREMENT=1');
                self::assertSame($fresh, self::withoutLedgerTimes(), $state . ': an upgraded database and a fresh one are the same');
            }
        } finally {
            $clean();
            self::restoreNamesCalled();
            db_query('DELETE FROM commentary_names');
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testAccountMailStepStoppedMidwayFinishesOnRerun(): void
    {
        // MySQL and MariaDB commit each table change at once, so a run stopped inside the step leaves the changes before
        // the stop. From the state after each of its three changes (and with each change alone missing), the rerun
        // checks each change first, makes only the missing ones, records the step, and ends as the fresh install.
        $this->connect();
        $real = dirname(__DIR__, 2) . '/upgrades';
        $times = db_query('SELECT step,applied FROM upgrade_steps ORDER BY step');
        $original = resurrection_database_snapshot();
        $fresh = self::withoutLedgerTimes();
        $states = [
            'stopped after creating account_tokens' => ['account_mail_log', 'emailverified'],
            'stopped after creating account_mail_log' => ['emailverified'],
            'stopped after adding emailverified, before the ledger row' => [],
            'only account_tokens missing' => ['account_tokens'],
            'only account_mail_log missing' => ['account_mail_log'],
        ];
        try {
            foreach ($states as $state => $missing) {
                self::undoAccountMail($missing);
                self::assertSame('behind', resurrection_database_state(), $state);
                $lines = $this->upgrade($real, true);
                self::assertSame(['- applied and recorded step 0001-account-mail', '- applied and recorded step 0002-signin-limits', '- applied and recorded step 0003-utf8-seed-text',
                    '- applied and recorded step 0004-anonymous-form-secret', '- applied and recorded step 0005-abuse-limits', '- applied and recorded step 0006-plain-login-banner', '- applied and recorded step 0007-update-check',
                    '- applied and recorded step 0008-game-settings-cleanup', '- applied and recorded step 0009-instantexp-stored-as-shown', '- applied and recorded step 0010-mail-from-name', '- applied and recorded step 0011-haberdasher', '- applied and recorded step 0012-cities', '- applied and recorded step 0013-gallery', '- applied and recorded step 0014-criersboard', '- applied and recorded step 0015-lodgebook', '- applied and recorded step 0016-ban-address-length', '- applied and recorded step 0017-longer-values-and-a-comma', '- applied and recorded step 0018-one-feed-ground', '- applied and recorded step 0019-half-of-a-place', '- applied and recorded step 0020-the-feed', '- applied and recorded step 0021-a-players-page', '- applied and recorded step 0022-the-staffs-side', '- applied and recorded step 0023-names-called', '- applied and recorded step 0024-the-old-board-goes'], array_slice($lines, 26, 24), $state);
                self::keepFormSecret();
                self::keepUpdateCheck();
                self::keepHaberdasher();
                self::keepCities();
                self::keepGallery();
                self::keepLodgebook();
                self::assertSame($fresh, self::withoutLedgerTimes(), $state);
            }
        } finally {
            foreach ($times as $row) {
                db_query('DELETE FROM upgrade_steps WHERE step=?', true, [$row['step']]);
                db_query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?)', true, [$row['step'], $row['applied']]);
            }
            // The sign-in limits undoAccountMail() removed, if a failure left them out (0002 adds only missing rows), and
            // the seed text it set back (0003 changes only the broken values), and the install's own form secret, and the
            // limit rows and mail index it removed (0005 adds only what is missing), the banner it set back (0006
            // changes only 1.1.2's default), and the suite's update check setting it removed.
            (StepCatalog::load($real, '0002-signin-limits')['apply'])();
            (StepCatalog::load($real, '0003-utf8-seed-text')['apply'])();
            self::restoreFormSecret();
            (StepCatalog::load($real, '0005-abuse-limits')['apply'])();
            (StepCatalog::load($real, '0006-plain-login-banner')['apply'])();
            self::restoreUpdateCheck();
            // The eight rows and the old list undoGameSettingsCleanup() put back, if a failure left them: 0008 changes
            // only those.
            (StepCatalog::load($real, '0008-game-settings-cleanup')['apply'])();
            // And instantexp, if a failure left it empty: 0009 changes only an empty value.
            (StepCatalog::load($real, '0009-instantexp-stored-as-shown')['apply'])();
            // And the sender name, if a failure left it out: 0010 adds only a missing row.
            (StepCatalog::load($real, '0010-mail-from-name')['apply'])();
            // And Deimos' Haberdashery's, Multiple Cities' and Thornquill's Gallery's rows, if a failure left them out: the installed database's own
            // rows put back.
            self::restoreHaberdasher();
            self::restoreCities();
            self::restoreGallery();
            self::restoreLodgebook();
            self::restoreBanAddress();
            self::restoreLongerValues();
            self::restoreOneFeed();
            self::restoreHalf();
            self::restoreTheFeed();
            self::restorePlayersPage();
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testAnUpgradeFromAnOlderStepMatchesTheFreshInstall(): void
    {
        // The equivalence test. The installed database is a fresh install at HEAD. With the equivalence steps as HEAD's
        // steps, that install would have recorded all three; each step makes a change the install already has. Undoing
        // them builds the database at an older step, and the upgrade must bring back exactly the fresh install.
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('equivalence');
        $steps = StepCatalog::ids($directory);
        self::assertSame(['0001-make-accounts-login-unique', '0002-add-accounts-lastnewday', '0003-seed-server-languages'], $steps);
        $original = resurrection_database_snapshot();
        // The fixture is valid only when the undone changes lose nothing: every lastnewday is still its default.
        self::assertSame([], db_query("SELECT acctid FROM accounts WHERE lastnewday<>''"), 'Fixture invalid: an account has a lastnewday value.');
        self::assertSame([['value' => self::LANGUAGES]], db_query("SELECT value FROM settings WHERE setting='serverlanguages'"));
        try {
            foreach ($steps as $step) { resurrection_upgrade_record($step); }
            $fresh = self::withoutLedgerTimes();
            $undo = [
                '0003-seed-server-languages' => static fn () => db_query("DELETE FROM settings WHERE setting='serverlanguages'"),
                '0002-add-accounts-lastnewday' => static fn () => db_query('ALTER TABLE accounts DROP COLUMN lastnewday'),
                '0001-make-accounts-login-unique' => static fn () => db_query('ALTER TABLE accounts DROP INDEX `login`, ADD KEY `login` (`login`)'),
            ];
            // At step 0002: only the last step is pending.
            $undo['0003-seed-server-languages']();
            self::forget(['0003-seed-server-languages']);
            $GLOBALS['settings'] = null;
            self::assertSame(['Pending:', '- step 0003-seed-server-languages: Seed the server languages setting', 'Applying:', '- applied and recorded step 0003-seed-server-languages',
                'Upgrade complete: applied 1 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            // At no step: all three are pending, and the upgrade applies them in order.
            foreach ($undo as $change) { $change(); }
            self::forget($steps);
            $old = resurrection_database_snapshot();
            self::assertNotSame($fresh['tables']['accounts'], $old['tables']['accounts']);
            self::assertSame(['Pending:', '- step 0001-make-accounts-login-unique: Make the accounts login index unique', '- step 0002-add-accounts-lastnewday: Add the accounts lastnewday column',
                '- step 0003-seed-server-languages: Seed the server languages setting', 'Applying:', '- applied and recorded step 0001-make-accounts-login-unique',
                '- applied and recorded step 0002-add-accounts-lastnewday', '- applied and recorded step 0003-seed-server-languages',
                'Upgrade complete: applied 3 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame($fresh, self::withoutLedgerTimes());
            // Upgrading again changes nothing.
            $upgraded = resurrection_database_snapshot();
            self::assertSame(['The database is current: 3 of 3 upgrade steps applied, and every installed bundled module is at its version. Nothing was changed.'], $this->upgrade($directory, true));
            self::assertSame($upgraded, resurrection_database_snapshot());
        } finally {
            self::forget($steps);
        }
        self::assertSame($original, resurrection_database_snapshot());
    }

    public function testStepsRunInNumberOrderAndOnlyPendingOnesRun(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('order');
        $before = resurrection_database_snapshot();
        $log = static fn () => db_query("SELECT value FROM settings WHERE setting='upgrade_fixture_log'")[0]['value'] ?? null;
        try {
            $this->upgrade($directory, true);
            self::assertSame('0001,0002,0010', $log());
            self::assertSame(['0001-first', '0002-second', '0010-tenth'], self::ledger());
            self::forget(['0010-tenth']);
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_log'");
            self::assertSame(['0010-tenth'], resurrection_upgrade_state(StepCatalog::ids($directory))['pending']);
            $this->upgrade($directory, true);
            self::assertSame('0010', $log());
        } finally {
            self::forget(['0001-first', '0002-second', '0010-tenth']);
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_log'");
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testAReRunAfterAPartialFailureFinishesTheUpgrade(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $directory = self::directory('partial');
        $before = resurrection_database_snapshot();
        $columns = static fn () => array_column(db_query('SHOW COLUMNS FROM upgrade_fixture_probe'), 'Field');
        try {
            db_query("INSERT INTO settings (setting,value) VALUES ('upgrade_fixture_fail','1')");
            $lines = [];
            try {
                resurrection_upgrade($directory, true, static function (string $line) use (&$lines): void { $lines[] = $line; });
                self::fail('The failing step did not stop the upgrade.');
            } catch (UpgradeStopped $stopped) {
                self::assertMatchesRegularExpression('/\AUpgrade stopped: step 0002-two-changes failed \(0002-two-changes\.php:\d+\) and was not recorded\. The database is at the last good step: 0001-create-probe\. Nothing after the failure ran\. '
                    . 'Fix the cause and run the upgrade again: recorded steps are skipped, and every step checks for its own changes before it makes them\. If the cause cannot be fixed, restore the backup taken before this upgrade\.\z/', $stopped->getMessage());
            }
            self::assertSame(['Pending:', '- step 0001-create-probe: Create the probe table', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row',
                'Applying:', '- applied and recorded step 0001-create-probe'], $lines);
            // The first change of the failed step is committed; its second change and the step after it did not run.
            self::assertSame(['0001-create-probe'], self::ledger());
            self::assertSame(['id', 'first'], $columns());
            self::assertSame([], db_query('SELECT id FROM upgrade_fixture_probe'));
            self::assertSame('behind', resurrection_upgrade_state(StepCatalog::ids($directory))['state']);
            // The cause fixed, the re-run skips the recorded step and the failed step skips its committed change.
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_fail'");
            self::assertSame(['Pending:', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row', 'Applying:',
                '- applied and recorded step 0002-two-changes', '- applied and recorded step 0003-insert-row',
                'Upgrade complete: applied 2 upgrade step(s) and 0 module upgrade(s). The database is current.'], $this->upgrade($directory, true));
            self::assertSame(['0001-create-probe', '0002-two-changes', '0003-insert-row'], self::ledger());
            self::assertSame(['id', 'first', 'second'], $columns());
            self::assertSame([['id' => '1', 'first' => '1', 'second' => '2']], db_query('SELECT * FROM upgrade_fixture_probe'));
        } finally {
            db_query('DROP TABLE IF EXISTS upgrade_fixture_probe');
            db_query("DELETE FROM settings WHERE setting='upgrade_fixture_fail'");
            self::forget(['0001-create-probe', '0002-two-changes', '0003-insert-row']);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testADryRunListsWhatIsPendingAndChangesNothing(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $before = resurrection_database_snapshot();
        self::assertSame(['Pending:', '- step 0001-create-probe: Create the probe table', '- step 0002-two-changes: Add two probe columns', '- step 0003-insert-row: Insert the probe row',
            'Dry run: nothing was changed.'], $this->upgrade(self::directory('partial'), false));
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testTheLockKeepsUpgradesInstallsAndMaintenanceApart(): void
    {
        $this->connect();
        $this->setAsideRealSteps();
        $before = resurrection_database_snapshot();
        $other = new \PDO('mysql:host=' . explode(':', (string)getenv('RESURRECTION_TEST_DB_HOST'))[0] . ';port=' . (explode(':', (string)getenv('RESURRECTION_TEST_DB_HOST'))[1] ?? '3306') . ';dbname=resurrection_test',
            (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD'));
        $take = static fn (string $lock): string => (string)$other->query('SELECT GET_LOCK(' . $other->quote($lock) . ', 0)')->fetchColumn();
        $release = static fn (string $lock): string => (string)$other->query('SELECT RELEASE_LOCK(' . $other->quote($lock) . ')')->fetchColumn();
        $busy = "Upgrade refused. Another upgrade, an install or maintenance (cron.php) is running on this database. Run the upgrade again once it has finished. Nothing was changed.\n";
        // A running install (its lock) or a running cron.php (the maintenance lock) keeps the upgrade from starting.
        foreach ([resurrection_install_lock_name(), resurrection_maintenance_lock_name()] as $lock) {
            self::assertSame('1', $take($lock));
            try {
                self::assertSame([1, '', $busy], $this->command('--dry-run'));
                self::assertSame([1, '', $busy], $this->command('--backup-confirmed'));
            } finally { self::assertSame('1', $release($lock)); }
        }
        // While an upgrade runs, a second upgrade, an install and cron.php cannot take their locks.
        $directory = sys_get_temp_dir() . '/resurrection-steps-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $GLOBALS['upgrade_fixture_lock'] = ['config' => self::$config, 'php' => PHP_BINARY, 'root' => dirname(__DIR__, 2),
            'install' => resurrection_install_lock_name(), 'maintenance' => resurrection_maintenance_lock_name(), 'other' => $other, 'seen' => []];
        file_put_contents($directory . '/0001-check-the-locks.php', <<<'PHP'
            <?php
            return ['description' => 'Check the locks from outside', 'apply' => static function (): void {
                $fixture =& $GLOBALS['upgrade_fixture_lock'];
                foreach (['install', 'maintenance'] as $name) {
                    $fixture['seen'][$name] = (string)$fixture['other']->query('SELECT GET_LOCK(' . $fixture['other']->quote($fixture[$name]) . ', 0)')->fetchColumn();
                }
                $process = proc_open([$fixture['php'], 'scripts/upgrade.php', '--dry-run', $fixture['config']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $fixture['root']);
                stream_get_contents($pipes[1]); fclose($pipes[1]);
                $fixture['seen']['upgrade'] = stream_get_contents($pipes[2]); fclose($pipes[2]);
                proc_close($process);
            }];
            PHP);
        try {
            self::assertTrue(resurrection_upgrade_lock());
            try { $this->upgrade($directory, true); } finally { resurrection_upgrade_unlock(); }
            self::assertSame(['install' => '0', 'maintenance' => '0', 'upgrade' => $busy], $GLOBALS['upgrade_fixture_lock']['seen']);
            // Released afterwards: the other connection gets both.
            foreach (['install', 'maintenance'] as $name) {
                self::assertSame('1', $take($GLOBALS['upgrade_fixture_lock'][$name]));
                self::assertSame('1', $release($GLOBALS['upgrade_fixture_lock'][$name]));
            }
        } finally {
            self::forget(['0001-check-the-locks']);
            unlink($directory . '/0001-check-the-locks.php');
            rmdir($directory);
            unset($GLOBALS['upgrade_fixture_lock']);
        }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testANewerDatabaseIsRefusedAndNotChanged(): void
    {
        $this->connect();
        $before = resurrection_database_snapshot();
        // A step this code does not have: a newer version upgraded the database.
        resurrection_upgrade_record('9999-from-a-newer-version');
        try {
            $GLOBALS['settings'] = null;
            self::assertSame('ahead', resurrection_database_state());
            $ahead = resurrection_database_snapshot();
            $refusal = "Upgrade refused. This database is newer than this version of Resurrection: it has upgrade steps this version does not have (9999-from-a-newer-version). A downgrade is refused: run the newer version again, or restore the backup taken before it upgraded this database. Nothing was changed.\n";
            self::assertSame([1, '', $refusal], $this->command('--backup-confirmed'));
            self::assertSame([1, '', $refusal], $this->command('--dry-run'));
            self::assertSame($ahead, resurrection_database_snapshot());
        } finally { self::forget(['9999-from-a-newer-version']); }
        // A bundled module newer than this code's.
        $module = (string)db_query('SELECT modulename FROM modules ORDER BY modulename LIMIT 1')[0]['modulename'];
        $stored = (string)db_query('SELECT version FROM modules WHERE modulename=?', true, [$module])[0]['version'];
        db_query("UPDATE modules SET version='99.0' WHERE modulename=?", true, [$module]);
        try {
            self::assertSame('ahead', resurrection_database_state());
            self::assertSame([1, '', 'Upgrade refused. This database is newer than this version of Resurrection: it has module ' . $module . ' 99.0, newer than this version\'s ' . $stored
                . ". A downgrade is refused: run the newer version again, or restore the backup taken before it upgraded this database. Nothing was changed.\n"], $this->command('--backup-confirmed'));
            self::assertSame('99.0', db_query('SELECT version FROM modules WHERE modulename=?', true, [$module])[0]['version']);
        } finally { db_query('UPDATE modules SET version=? WHERE modulename=?', true, [$stored, $module]); }
        // A step missing before one that is applied.
        $directory = self::directory('out-of-order');
        $this->setAsideRealSteps();
        resurrection_upgrade_record('0002-second');
        try {
            self::assertSame('out-of-order', resurrection_upgrade_state(StepCatalog::ids($directory))['state']);
            $gap = resurrection_database_snapshot();
            try { $this->upgrade($directory, true); self::fail('An out-of-order database was upgraded.'); }
            catch (UpgradeRefused $refusal) {
                self::assertSame('The database\'s upgrade record is out of order: step 0001-first is not applied, but the later step 0002-second is. Steps only run in order, so this is not repaired: restore the backup taken before the last upgrade. Nothing was changed.', $refusal->getMessage());
            }
            self::assertSame($gap, resurrection_database_snapshot());
        } finally { self::forget(['0002-second']); $this->restoreRealSteps(); }
        self::assertSame($before, resurrection_database_snapshot());
    }

    public function testABundledModuleUpgradeRunsTheModuleLifecycleAndMatchesTheFreshInstall(): void
    {
        // Every installed bundled module recorded at an older version, as a database from a release before each
        // module's current version would be. The upgrade runs each module's upgrade and ends as the fresh install.
        $this->connect();
        $original = resurrection_database_snapshot();
        $installed = array_column(db_query('SELECT modulename,version FROM modules ORDER BY modulename'), 'version', 'modulename');
        self::assertSame(array_keys(resurrection_bundled_module_versions()), array_keys($installed));
        // The upgrade records a module's metadata as the fresh install does (resurrection_install_bundled_modules()).
        // A module the module manager reinstalled has get_module_info()'s infokeys, which add "description" and
        // "requires"; only the flags in them are ever read (|settings|, |prefs|, |prefs-...|), and they are the same.
        // The fixture starts from the fresh install's rows.
        $infokeys = array_column(db_query('SELECT modulename,infokeys FROM modules ORDER BY modulename'), 'infokeys', 'modulename');
        foreach (self::moduleFiles() as $module => [, $keys]) { db_query('UPDATE modules SET infokeys=? WHERE modulename=?', true, [$keys, $module]); }
        $before = resurrection_database_snapshot();
        db_query("UPDATE modules SET version='0.1'");
        try {
            self::assertSame('behind', resurrection_database_state());
            $pending = array_map(static fn (string $module): string => '- module ' . $module . ': upgrade from 0.1 to ' . $installed[$module], array_keys($installed));
            self::assertSame([0, implode("\n", ['Pending:', ...$pending, 'Dry run: nothing was changed.']) . "\n", ''], $this->command('--dry-run'));
            $done = array_map(static fn (string $module): string => '- upgraded module ' . $module . ' from 0.1 to ' . $installed[$module], array_keys($installed));
            self::assertSame([0, implode("\n", ['Pending:', ...$pending, 'Applying:', ...$done, 'Upgrade complete: applied 0 upgrade step(s) and 28 module upgrade(s). The database is current.']) . "\n", ''],
                $this->command('--backup-confirmed'));
            // Hooks, settings, active state and support tables are exactly as they were.
            self::assertSame($before, resurrection_database_snapshot());
        } finally {
            foreach ($installed as $module => $version) { db_query('UPDATE modules SET version=?, infokeys=? WHERE modulename=?', true, [$version, $infokeys[$module], $module]); }
        }
        self::assertSame($original, resurrection_database_snapshot());
    }
}
