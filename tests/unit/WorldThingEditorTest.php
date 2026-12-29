<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 81: what the editors of mounts, companions and drinks make of one box that was changed (lib/mount_companion_editor.php), and what a
 * line that opens says of what is in it (lib/editor_pages.php). It runs after FreshInstallTest, on the installed database, and stores nothing.
 */
final class WorldThingEditorTest extends TestCase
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
        // lib/errorhandling.php takes PHPUnit's error handler; it is put back.
        $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'http', 'arrayutil', 'pageparts', 'template', 'holiday_texts', 'editor_pages', 'mount_companion_editor'] as $library) require_once 'lib/' . $library . '.php';
        if ($installs) restore_error_handler();
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        loadsettings();
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['prefs' => [], 'loggedin' => true, 'superuser' => SU_EDIT_MOUNTS, 'acctid' => 0, 'level' => 5, 'attack' => 8, 'defense' => 6], 'allowednavs' => [], 'debug' => ''];
        foreach (['navschema', 'navbysection', 'translation_namespace_stack', 'nestedtags', 'modulehook_queries'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['output'] = $GLOBALS['navsection'] = '';
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = 'mounts.php';
        translator_setup();
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
    }

    /** One of the shipped mounts' boxes changed: its own key and no other, in the order they stand, what the form has no box for among them. */
    public function testAMountsBuffKeepsWhatWasNotChanged(): void
    {
        $rows = db_query('SELECT mountid,mountbuff FROM mounts ORDER BY mountid');
        self::assertGreaterThan(1, count($rows));
        $texts = ['name', 'roundmsg', 'wearoff', 'effectmsg', 'effectnodmgmsg', 'effectfailmsg'];
        // What an effect says, which the fights read whether it is there or not.
        $says = ['effectmsg' => '', 'effectnodmgmsg' => '', 'effectfailmsg' => ''];
        foreach ($rows as $row) {
            $stored = \Resurrection\Security\ScalarState::read($row['mountbuff']);
            self::assertIsArray($stored);
            self::assertArrayHasKey('activate', $stored, 'A key the form has no box for.');
            self::assertSame($row['mountbuff'], resurrection_mount_buff($stored, []), 'Nothing changed, not a byte.');
            foreach (RESURRECTION_MOUNT_BUFF as $key) {
                $value = in_array($key, $texts, true) ? "Other `^words'" : ($key === 'invulnerable' ? '1' : '3');
                $now = \Resurrection\Security\ScalarState::read(resurrection_mount_buff($stored, [$key => $value]));
                $all = array_replace($stored, [$key => $value]) + (in_array($key, ['regen', 'minioncount', 'lifetap', 'damageshield'], true) ? $says : []);
                self::assertSame($all, $now, $key);
                if ($key === 'rounds') continue;
                // Emptied, it is gone, and the rest stays.
                self::assertSame(array_diff_key($stored, [$key => 1]), \Resurrection\Security\ScalarState::read(resurrection_mount_buff($stored, [$key => ''])), $key);
            }
        }
        // An emptied text of an effect stays, as an empty one.
        $healer = ['name' => 'Kick', 'rounds' => '5', 'regen' => '2', 'effectmsg' => 'Ah.', 'effectnodmgmsg' => 'Oh.', 'effectfailmsg' => 'Hm.'];
        self::assertEquals(['effectmsg' => ''] + $healer + ['schema' => 'mounts'], \Resurrection\Security\ScalarState::read(resurrection_mount_buff($healer, ['effectmsg' => ''])) + ['schema' => 'mounts']);
        // A new one names the mounts' translations, as 1.1.2's save did; and what the game refuses is refused here.
        self::assertSame(['name' => 'Kick', 'rounds' => '5', 'schema' => 'mounts'], \Resurrection\Security\ScalarState::read(resurrection_mount_buff(null, ['name' => 'Kick', 'rounds' => '5', 'atkmod' => ''])));
        foreach ([['rounds' => ''], ['rounds' => '0'], ['atkmod' => 'phpinfo()'], ['name' => str_repeat('x', 5000)]] as $wrong) {
            try { resurrection_mount_buff(null, $wrong + ['rounds' => '5']); self::fail((string)json_encode(array_keys($wrong))); }
            catch (\InvalidArgumentException $error) { self::assertSame('Invalid mount buff.', $error->getMessage()); }
        }
    }

    public function testACompanionsAbilitiesKeepWhatWasNotChanged(): void
    {
        $rows = db_query('SELECT companionid,abilities FROM companions ORDER BY companionid');
        self::assertNotSame([], $rows);
        foreach ($rows as $row) {
            $stored = \Resurrection\Security\ScalarState::read($row['abilities']);
            self::assertIsArray($stored);
            self::assertSame($row['abilities'], resurrection_companion_abilities($stored, []));
            foreach (['fight' => '1', 'defend' => false, 'heal' => '7', 'magic' => '9'] as $key => $value) {
                $now = \Resurrection\Security\ScalarState::read(resurrection_companion_abilities($stored, [$key => $value]));
                self::assertSame([$key => $value] + $stored, [$key => $now[$key]] + $now, $key);
                self::assertSame(array_keys($stored + [$key => $value]), array_keys($now), $key);
            }
        }
        // A new one's are what 1.1.2's form stored of the same answers: what it does first, what it doesn't last.
        self::assertSame(serialize(['defend' => '1', 'heal' => '3', 'magic' => '0', 'fight' => false]), resurrection_companion_abilities(null, ['fight' => false, 'defend' => '1', 'heal' => '3', 'magic' => '0']));
        $this->expectException(\InvalidArgumentException::class);
        resurrection_companion_abilities(null, ['fight' => '2', 'defend' => false, 'heal' => '0', 'magic' => '0']);
    }

    public function testWhatALineSaysOfWhatIsInIt(): void
    {
        self::assertSame(['Free', '1 gem', '1,200 gems', '200 gold', '6 gems and 1,000 gold'], [resurrection_object_price(0, 0), resurrection_object_price(1, 0), resurrection_object_price(1200, 0), resurrection_object_price(0, 200), resurrection_object_price(6, 1000)]);
        self::assertSame(['', 'from 1 dragon kill on', 'from 12 dragon kills on'], array_map(resurrection_object_kills(...), [0, 1, 12]));
        self::assertSame(['Nothing written', '1 of 3 written', '2 of 2 written'], [resurrection_editor_written(['', ' ']), resurrection_editor_written(['', 'a', "\n"]), resurrection_editor_written(['a', 'b'])]);
        $words = ['atkmod' => ['hits %s times as hard', 1.0], 'minioncount' => ['%s extra blows a round', 0.0, '1 extra blow a round'], 'regen' => ['gets back %s hit points a round', 0.0, 'gets back 1 hit point a round', 'loses %s hit points a round']];
        self::assertSame([], resurrection_editor_does([], $words));
        self::assertSame([], resurrection_editor_does(['atkmod' => '1.0', 'minioncount' => '0', 'regen' => ''], $words), 'A number that changes nothing is not said.');
        self::assertSame(['hits 0.5 times as hard', '1 extra blow a round', 'loses 3 hit points a round'], resurrection_editor_does(['regen' => '-3', 'atkmod' => '.5', 'minioncount' => '1'], $words));
        self::assertSame(['hits (by a formula) times as hard'], resurrection_editor_does(['atkmod' => '<attack>*2'], $words));
        self::assertSame('Kick: hits 2 times as hard, for 20 rounds', resurrection_editor_fight('`&Kick', '20', ['hits 2 times as hard']));
        self::assertSame('Kick: changes nothing, all day', resurrection_editor_fight('Kick', '-1', []));
        self::assertSame('Changes nothing, for 1 round', resurrection_editor_fight('`&  ', '1', []));
    }

    /** A number a buff takes, and one of the two formulas the game ships only while it is what is stored. */
    public function testWhatABuffsBoxTakes(): void
    {
        $wrong = resurrection_editor_number('1.2', $GLOBALS['session']['user']);
        foreach (['', '0', '.5', '1.25', '20', '999999999'] as $value) self::assertSame('', $wrong($value), $value);
        foreach (['-1' => "This can't be below 0.", '1e3' => 'Use a number, such as 2 or 1.25, with no commas.', '1,000' => 'Use a number, such as 2 or 1.25, with no commas.', '<attack>' => 'Use a number, such as 2 or 1.25, with no commas.', 'phpinfo()' => 'Use a number, such as 2 or 1.25, with no commas.'] as $value => $said) self::assertSame($said, $wrong((string)$value), (string)$value);
        self::assertSame('', resurrection_editor_number('', [], true)('-2.5'));
        // What is stored and nobody touched stays, if the game can work it out: the two formulas it ships, and a number written another way.
        $gone = "The game can't work this out. Use a number, or nothing.";
        foreach (['(<attack>?(1+((1+floor(<level>/5))/<attack>)):0)' => '', '(<defense>?(1+((1+floor(<level>/5))/<defense>)):0)' => '', 'debug:1.2' => '', 'true' => '', '<charm>' => $gone, 'round(<maxhitpoints>/10)' => $gone, 'debug:' => $gone] as $value => $said) {
            self::assertSame($said, resurrection_editor_number($value, $GLOBALS['session']['user'])($value), $value);
            self::assertSame($said, resurrection_editor_number($value, $GLOBALS['session']['user'], true)($value), "$value, below 0 too");
            self::assertNotSame('', resurrection_editor_number('1.2', $GLOBALS['session']['user'])($value), "Typed anew: $value");
        }
        $minions = resurrection_editor_number('', [], false, 1000, true);
        self::assertSame(['', '', 'Use a whole number from 0 to 1000, with no commas.', 'The most is 1000.'], array_map($minions, ['0', '1000', '1.5', '1001']));
        $whole = resurrection_editor_whole(-1, 10);
        self::assertSame(['', '', 'Use a whole number from -1 to 10, with no commas.', 'Use a whole number from -1 to 10, with no commas.', 'Use a whole number from -1 to 10, with no commas.'], array_map($whole, ['-1', '10', '11', '', '1.0']));
        self::assertSame(['', 'Too long. It holds 4 bytes, and this has 6.'], array_map(resurrection_editor_bytes(4), ['abcd', "\u{1F409}ab"]));
    }
}
