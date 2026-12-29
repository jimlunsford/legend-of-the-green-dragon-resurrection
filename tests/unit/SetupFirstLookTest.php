<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The setup form's first look (maintenance task 79; resurrection_setup_first_look(), lib/setup/run.php): what is wrong that
 * can be known without the database, all of it at once. The service stays the judge, so the two are held together here: the
 * look refuses a value exactly when resurrection_install_run() or db_connect() would, before either opens or writes anything.
 */
final class SetupFirstLookTest extends TestCase
{
    private const array GOOD = ['db_host' => '127.0.0.1:1', 'db_name' => 'game', 'db_user' => 'keeper', 'db_prefix' => '', 'admin_login' => 'Keeper', 'admin_email' => '', 'modules' => 'none'];
    private const string PASSWORD = 'Synthetic setup password 1';

    public static function setUpBeforeClass(): void
    {
        ob_start();
        foreach (['dbwrapper', 'constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'installer/install_run', 'setup/run'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function values(): array
    {
        $values = [];
        foreach ([
            'db_host' => ['localhost' => false, 'db.example.org:3307' => false, '127.0.0.1:1' => false, '' => true, 'a b' => true, 'http://db' => true, 'db:0' => true, 'db:65536' => true, 'db:' => true, '[::1]' => true, "db\n" => true, "db\0" => true],
            'db_name' => ['game' => false, 'game_2' => false, '' => true, 'my-game' => true, 'game name' => true, "game\n" => true, '`game`' => true],
            'db_user' => ['keeper' => false, "o'brien" => false, '' => true],
            'db_prefix' => ['' => false, 'rz_' => false, 'rz-' => true, 'r z' => true, 'é' => true, 'Lotgd_0123456789_abc' => false, 'Lotgd_0123456789_abcd' => true],
            'admin_login' => ['Keeper' => false, 'abc' => false, 'ab' => true, '1abc' => true, 'Keeper the First' => true, '' => true, 'Kéeper' => true],
            'admin_email' => ['' => false, 'keeper@example.org' => false, 'keeper' => true, 'keeper@' => true, 'keeper@example.org ' => true],
        ] as $box => $cases) {
            foreach ($cases as $value => $refused) $values[$box . ' ' . json_encode((string)$value)] = [$box, (string)$value, $refused];
        }
        return $values;
    }

    /** What the service says of these values, with a configuration it could write but never does: null when it gets as far as the closed port. */
    private function service(array $typed, string $password): ?string
    {
        $folder = sys_get_temp_dir() . '/rz-first-look-' . bin2hex(random_bytes(6));
        mkdir($folder);
        $connection = $GLOBALS['dbinfo']['connection'] ?? null;
        $prefix = $GLOBALS['DB_PREFIX'] ?? '';
        try {
            resurrection_install_run('none', $folder . '/dbconnect.php', true, false, $typed['admin_login'], $password, $typed['admin_email'],
                ['DB_HOST' => $typed['db_host'], 'DB_USER' => $typed['db_user'], 'DB_PASS' => 'x', 'DB_NAME' => $typed['db_name'], 'DB_PREFIX' => $typed['db_prefix']], (string)getcwd());
            self::fail('Nothing answers there.');
        } catch (\Throwable $error) {
            $closed = $error->getMessage() === 'Database connection failed.' && ($GLOBALS['dbinfo']['error'] ?? '') === 'Database connection failed.';
            return $closed ? null : $error->getMessage() . ' ' . ($GLOBALS['dbinfo']['error'] ?? '');
        } finally {
            $GLOBALS['dbinfo']['connection'] = $connection;
            $GLOBALS['DB_PREFIX'] = $prefix;
            self::assertSame([], array_diff(scandir($folder) ?: [], ['.', '..']));
            rmdir($folder);
        }
    }

    #[DataProvider('values')]
    public function testTheLookAndTheServiceRefuseTheSame(string $box, string $value, bool $refused): void
    {
        $typed = [$box => $value] + self::GOOD;
        $why = resurrection_setup_first_look('install', $typed, self::PASSWORD, self::PASSWORD);
        self::assertSame($refused ? [$box] : [], array_keys($why));
        // A good host elsewhere is not asked for: only the closed port of this machine is ever tried.
        if ($box === 'db_host' && !$refused && $value !== self::GOOD['db_host']) return;
        // The database's name is the server's to refuse, after it let the game in; its shape is db_identifier()'s.
        if ($box === 'db_name' && $value !== '') {
            try { db_identifier($value); $said = null; } catch (\InvalidArgumentException $error) { $said = $error->getMessage(); }
        } else {
            $said = $this->service($typed, self::PASSWORD);
        }
        self::assertSame($refused, $said !== null, (string)$said);
    }

    public function testThePasswordsRules(): void
    {
        foreach (['short 12345' => 'short', str_repeat('a', 73) => 'long', "with a nul \0 in it" => 'long', str_repeat('a', 72) => null, 'twelve chars' => null] as $password => $broken) {
            $why = resurrection_setup_first_look('install', self::GOOD, (string)$password, (string)$password);
            self::assertSame($broken === null ? [] : ['admin_password' => $broken === 'short' ? 'Too short. Use at least 12 characters. A short sentence works.' : 'Too long. Use a shorter one.'], $why);
            self::assertSame($broken !== null, $this->service(self::GOOD, (string)$password) !== null);
        }
        // Two that differ are the page's own to refuse: the service gets one. Any difference counts.
        self::assertSame(['admin_password2'], array_keys(resurrection_setup_first_look('install', self::GOOD, self::PASSWORD, self::PASSWORD . ' ')));
        self::assertSame(['admin_password2'], array_keys(resurrection_setup_first_look('install', self::GOOD, self::PASSWORD, '')));
    }

    public function testEverythingAtOnceInTheFormsOrder(): void
    {
        $typed = ['db_host' => '', 'db_name' => '', 'db_user' => '', 'db_prefix' => '-', 'admin_login' => '', 'admin_email' => 'x', 'modules' => 'none'];
        $all = ['db_host', 'db_name', 'db_user', 'db_prefix', 'admin_login', 'admin_password', 'admin_password2', 'admin_email'];
        self::assertSame($all, array_keys(resurrection_setup_first_look('install', $typed, 'x', 'y')));
        // With a settings file there the form has no box for the database, and none is refused.
        self::assertSame(array_slice($all, 4), array_keys(resurrection_setup_first_look('install-existing', $typed, 'x', 'y')));
        self::assertSame([], array_diff($all, array_keys(RESURRECTION_SETUP_BOXES)));
    }
}
