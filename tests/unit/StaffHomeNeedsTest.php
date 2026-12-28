<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 74: when daily maintenance counts as late, to the second, on Settings' checklist and on Staff Home at once,
 * and the parts of a staff page (lib/staff_parts.php) that its five pages do not show yet, for the pages that will: a row's state,
 * "More" and a form for its button. It runs after FreshInstallTest, on the installed database, and stores nothing.
 */
final class StaffHomeNeedsTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        ob_start();
        require_once 'lib/dbwrapper_pdo.php';
        ob_end_clean();
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'http', 'arrayutil', 'pageparts', 'template', 'holiday_texts', 'staff_home'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        loadsettings();
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['prefs' => [], 'loggedin' => true, 'superuser' => SU_EDIT_CONFIG, 'acctid' => 0], 'allowednavs' => [], 'debug' => ''];
        foreach (['navschema', 'navbysection', 'translation_namespace_stack', 'nestedtags', 'modulehook_queries'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = $GLOBALS['navsection'] = '';
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = 'superuser.php';
        translator_setup();
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function days(): array
    {
        return ['one a day' => ['1', 86400, '1 day'], 'four' => ['4', 21600, '6 hours'], 'six' => ['6', 14400, '4 hours'], 'no number of them' => ['x', 21600, '6 hours'], 'too many' => ['24', 21600, '6 hours']];
    }

    #[DataProvider('days')]
    public function testMaintenanceIsLateASecondAfterAGameDayAndAnHour(string $perday, int $length, string $words): void
    {
        $now = 1798459200;
        foreach ([-1 => false, 0 => false, 1 => true] as $second => $late) {
            $ran = gmdate('Y-m-d H:i:s', $now - $length - 3600 - $second);
            $GLOBALS['settings'] = ['daysperday' => $perday, 'maintenance_last_run' => json_encode(['time' => $ran, 'path' => 'web', 'result' => 'complete'])] + $GLOBALS['settings'];
            $line = array_column(resurrection_game_settings_checklist($now), null, 'title')['Daily maintenance ran recently'];
            self::assertSame(!$late, $line['ok'], $perday . ' ' . $second);
            self::assertSame($late ? "The last run was at $ran UTC, more than a game day ($words) and an hour ago: check its schedule." : "The last run, at $ran UTC, was complete.", $line['reason']);
            $home = resurrection_staff_home_server($now);
            self::assertSame($late ? 1 : 0, substr_count($home, '<b>Daily maintenance is late</b>'), $perday . ' ' . $second);
            self::assertSame($late ? 0 : 1, substr_count($home, 'daily maintenance ran '), $perday . ' ' . $second);
            if ($late) self::assertStringContainsString(', and a game day is ' . $words . '. Check its schedule.</small>', $home);
        }
    }

    public function testARowsStateItsFormAndMore(): void
    {
        $row = resurrection_staff_row(['name' => 'A <Mount>', 'line' => ['One', '', 'Two & three'], 'href' => 'mounts.php?op=edit&id=1', 'state' => ['On', true], 'number' => 1200, 'said' => '1,200 owners',
            'act' => resurrection_admin_post('Turn Off', 'mounts.php?op=deactivate&id=1', '<input type="hidden" name="csrf_token" value="x">'), 'more' => [resurrection_admin_link('Delete', 'mounts.php?op=del&id=1')]]);
        self::assertStringContainsString('<b><a href="mounts.php?op=edit&amp;id=1">A &lt;Mount&gt;</a></b><small>One</small><small></small><small>Two &amp; three</small></div><span class=\'rz-state\'>On</span>'
            . '<b class=\'rz-count\' aria-hidden=\'true\'>1,200</b><span class=\'rz-sr\'>1,200 owners</span>', $row);
        self::assertStringContainsString("<div class='rz-srow-acts'><form method='POST' action=\"mounts.php?op=deactivate&amp;id=1\">", $row);
        // More opens with no script, named for its row.
        self::assertStringContainsString("<details class='rz-smore'><summary class='button' aria-label=\"More: A &lt;Mount&gt;\">More</summary><div><a href=\"mounts.php?op=del&amp;id=1\">Delete</a></div></details>", $row);
        foreach (['mounts.php?op=edit&id=1', 'mounts.php?op=deactivate&id=1', 'mounts.php?op=del&id=1'] as $address) self::assertArrayHasKey($address, $GLOBALS['session']['allowednavs']);
        self::assertStringContainsString("<span class='rz-state rz-state-bad'>Broken</span></li>", resurrection_staff_row(['name' => 'Another', 'state' => ['Broken', false]]));
        self::assertStringContainsString("<b class='rz-count rz-count-none'>0</b></li>", resurrection_staff_row(['name' => 'None', 'number' => 0]));
        self::assertSame('', resurrection_staff_rows([]));
        // Another site's address is no page of the game's.
        $away = resurrection_staff_row(['name' => 'Away', 'href' => 'https://example.org/', 'away' => true]);
        self::assertStringContainsString('<a href="https://example.org/" target="_blank" rel="noopener noreferrer">Away</a>', $away);
        self::assertArrayNotHasKey('https://example.org/', $GLOBALS['session']['allowednavs']);
    }

    /** A bar is as long as its number beside the largest, never gone while its number is not 0. */
    public function testABarsLength(): void
    {
        $bars = resurrection_staff_bars(array_map(static fn (int $n): array => ['name' => 'Day', 'number' => $n, 'said' => $n . ' accounts'], [1000, 500, 3, 0]));
        self::assertSame(4, preg_match_all('/rz-fill-(\d+)"/', $bars, $found));
        self::assertSame(['100', '50', '1', '0'], $found[1]);
        self::assertStringContainsString('rz-fill-0"', resurrection_staff_bars([['name' => 'Day', 'number' => 0, 'said' => 'none']]));
        self::assertStringNotContainsString('style=', $bars);
    }
}
