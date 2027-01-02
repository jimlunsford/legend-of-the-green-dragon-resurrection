<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * What the game makes of a page a module offers for moderation (maintenance task 41, the `moderatepages` hook; resurrection_moderate_pages(), lib/staff_shell.php): what counts as one, what
 * the hook prints and adds, one that throws, and its row on Staff Home. The module is tests/fixtures/rzoffers.php; until maintenance task 101 it was The Crier's Board's, whose tests held this.
 * The pages over HTTP are test_staff_shell_http.py's, test_staff_home_http.py's and test_moderation_pages_http.py's.
 *
 * It runs on the installed test database, so its name sorts after FreshInstallTest's, and writes nothing there.
 */
final class ModeratePagesTest extends TestCase
{
    private const array PAGE = ['name' => "The Fixture's Notes", 'link' => 'runmodule.php?module=rzoffers&op=staff', 'audit' => 'runmodule.php?module=rzoffers&op=staffaudit', 'open' => 3];

    /** @var array<string, mixed> */
    private array $kept = [];

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'datetime', 'modules', 'holiday_texts', 'output', 'sanitize', 'translator', 'http', 'pageparts', 'commentary', 'staff_shell', 'staff_home'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
        require_once 'tests/fixtures/rzoffers.php';
    }

    protected function setUp(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $fresh = ['DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '', 'settings' => null, 'output' => '', 'nestedtags' => [], 'navbysection' => [], 'navsection' => '', 'navschema' => [], 'block_new_output' => false,
            'translation_namespace' => 'superuser', 'translation_namespace_stack' => [], 'translation_table' => [], 'translatorbuttons' => [], 'seentlbuttons' => [], 'modulehook_queries' => [], 'module_preload' => [],
            'module_settings' => [], 'module_prefs' => [], 'blocked_modules' => [], 'unblocked_modules' => [], 'block_all_modules' => false, 'injected_modules' => [0 => ['rzoffers' => true], 1 => []],
            'session' => ['loggedin' => true, 'user' => ['acctid' => 7, 'superuser' => SU_EDIT_COMMENTS, 'prefs' => []], 'allowednavs' => []], 'rz_moderatepages_fixture' => [], 'REQUEST_URI' => '/superuser.php'];
        foreach ($fresh as $name => $value) {
            $this->kept[$name] = [array_key_exists($name, $GLOBALS), $GLOBALS[$name] ?? null];
            $GLOBALS[$name] = $value;
        }
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        if (!defined('LANGUAGE')) translator_setup();
    }

    protected function tearDown(): void
    {
        foreach ($this->kept as $name => [$there, $value]) {
            if ($there) $GLOBALS[$name] = $value;
            else unset($GLOBALS[$name]);
        }
    }

    /** What the pages that run the hook have of it, with this as its answer, and what the hook left on the page and among its links. */
    private static function offers(mixed $answer): array
    {
        $GLOBALS['rz_moderatepages_fixture'] = $answer;
        $GLOBALS['modulehook_queries']['moderatepages'] = [['modulename' => 'rzoffers', 'location' => 'moderatepages', 'function' => 'rzoffers_dohook', 'whenactive' => '']];
        $GLOBALS['output'] = 'before';
        $GLOBALS['session']['allowednavs'] = [];
        return [resurrection_moderate_pages(), $GLOBALS['output'], $GLOBALS['session']['allowednavs']];
    }

    public function testWhatAModuleMayOfferAndWhatItsHookPrintsIsDropped(): void
    {
        // A name, and only its own runmodule.php address; the count is a whole number, not below 0. What the hook prints and the nav it adds are dropped.
        $page = self::PAGE;
        foreach ([
            'as it is' => [['rzoffers' => $page], [$page]],
            "another module's address" => [['rzoffers' => ['link' => 'runmodule.php?module=gallery&op=staff'] + $page], []],
            'a longer name' => [['rzoffers' => ['link' => 'runmodule.php?module=rzoffersx'] + $page], []],
            'a core page' => [['rzoffers' => ['link' => 'user.php?op=del'] + $page], []],
            'off site' => [['rzoffers' => ['link' => 'https://evil.example/runmodule.php?module=rzoffers'] + $page], []],
            'markup' => [['rzoffers' => ['link' => "runmodule.php?module=rzoffers&op='><b"] + $page], []],
            'no name' => [['rzoffers' => ['name' => ''] + $page], []],
            "under no module's name" => [[$page], []],
            'not a page' => [['rzoffers' => 'runmodule.php?module=rzoffers'], []],
            'a foreign audit' => [['rzoffers' => ['audit' => 'moderate.php?op=audit'] + $page], [['audit' => ''] + $page]],
            'no audit and no count' => [['rzoffers' => ['name' => $page['name'], 'link' => $page['link']]], [['audit' => '', 'open' => 0] + $page]],
            'a count below zero' => [['rzoffers' => ['open' => -4] + $page], [['open' => 0] + $page]],
            'nothing' => [[], []],
        ] as $what => [$answer, $expected]) {
            self::assertEquals([$expected, 'before', []], self::offers($answer), $what);
        }
    }

    public function testStaffHomeHasARowForItAndAHookThatFailsLeavesThePagesWhole(): void
    {
        $home = static function (mixed $answer, int $flag = SU_EDIT_COMMENTS): array {
            self::offers($answer);
            $GLOBALS['session']['user']['superuser'] = $flag;
            return array_column(resurrection_staff_home_queue(time()), null, 'name');
        };
        // What is reported of what players say everywhere stands over the module's own row (maintenance task 99).
        foreach ([3 => 'Reported by players.', 0 => 'Nothing reported.'] as $open => $line) {
            $rows = $home(['rzoffers' => ['open' => $open] + self::PAGE]);
            self::assertSame(['Reported by Players', self::PAGE['name'], 'Said Today', 'Staff Chat'], array_keys($rows));
            self::assertSame(['name' => self::PAGE['name'], 'line' => $line, 'number' => $open, 'act' => ['Open', self::PAGE['link']]], $rows[self::PAGE['name']]);
        }
        // Without the flag, and with no module that offers one, there is none.
        self::assertArrayNotHasKey(self::PAGE['name'], $home(['rzoffers' => self::PAGE], SU_EDIT_USERS));
        self::assertSame(['Reported by Players', 'Said Today', 'Staff Chat'], array_keys($home([])));
        // One that throws is logged, each time it is asked, and offers nothing.
        $log = tempnam(sys_get_temp_dir(), 'offers');
        $before = ini_set('error_log', $log);
        try {
            self::assertSame([[], 'before', []], self::offers(new \RuntimeException('Broken.')));
            self::assertSame(['Reported by Players', 'Said Today', 'Staff Chat'], array_column(resurrection_staff_home_queue(time()), 'name'));
        } finally {
            ini_set('error_log', (string)$before);
            $logged = (string)file_get_contents($log);
            unlink($log);
        }
        self::assertSame(2, substr_count($logged, 'RuntimeException'), $logged);
    }
}
