<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The taunt under the news of a loss (maintenance task 84; docs/history/maintenance/MAINT84-20261224.md). forestdefeat()
 * (lib/forestoutcomes.php) names the foe that struck the last blow, and select_taunt_array() reads its foe from the global
 * $badguy: the taunt is that foe's, name and weapon, whatever the global holds, and the global is afterwards what it was. The
 * fights themselves are played in tests/tooling/test_fight_page_http.py.
 *
 * It runs on the installed test database FreshInstallTest leaves, so its name sorts after FreshInstallTest's. The news and the
 * debug log it writes are removed, and the taunts put back.
 */
final class LostFightTauntTest extends TestCase
{
    private const array FOES = [['First Foe', 'a rusty rake'], ['Second Foe', 'a bent spoon'], ['Third Foe', 'a wet sock']];

    /** What the page's helpers keep in globals: empty for each test, and put back after it. */
    private const array GLOBALS = ['output' => '', 'nestedtags' => [], 'block_new_output' => false, 'translation_namespace' => 'fixture', 'translation_namespace_stack' => [], 'translation_table' => [],
        'translatorbuttons' => [], 'seentlbuttons' => [], 'resurrection_battle' => null, 'resurrection_made_last' => [], 'resurrection_outcome' => null, 'resurrection_outcome_heads' => []];

    /** @var array<string, mixed> */
    private array $kept = [];
    /** @var list<array<string, mixed>> */
    private array $taunts = [];
    private int $news = 0;
    private int $log = 0;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'datetime', 'modules', 'holiday_texts', 'output', 'sanitize', 'translator', 'addnews', 'debuglog', 'forestoutcomes'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function setUp(): void
    {
        foreach ([...array_keys(self::GLOBALS), 'session', 'badguy', 'settings'] as $name) {
            if (array_key_exists($name, $GLOBALS)) $this->kept[$name] = $GLOBALS[$name];
        }
        foreach (self::GLOBALS as $name => $value) $GLOBALS[$name] = $value;
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $this->taunts = db_query('SELECT tauntid,taunt FROM taunts');
        $this->news = (int)db_query('SELECT COALESCE(MAX(newsid),0) AS n FROM news')[0]['n'];
        $this->log = (int)db_query('SELECT COALESCE(MAX(id),0) AS n FROM debuglog')[0]['n'];
        db_query('UPDATE taunts SET taunt=?', true, ['Beaten by %X, says %W.']);
        $GLOBALS['session'] = ['user' => ['prefs' => []]];
        translator_setup();
    }

    protected function tearDown(): void
    {
        foreach ($this->taunts as $row) db_query('UPDATE taunts SET taunt=? WHERE tauntid=?', true, [$row['taunt'], (int)$row['tauntid']]);
        db_query('DELETE FROM news WHERE newsid>?', true, [$this->news]);
        db_query('DELETE FROM debuglog WHERE id>?', true, [$this->log]);
        foreach ([...array_keys(self::GLOBALS), 'session', 'badguy', 'settings'] as $name) {
            if (array_key_exists($name, $this->kept)) $GLOBALS[$name] = $this->kept[$name];
            else unset($GLOBALS[$name]);
        }
        $this->kept = [];
        parent::tearDown();
    }

    /** A loss to the three foes, struck down by the one at $killer, or by none that says so: the arguments its news was stored with. */
    private static function lose(?int $killer): array
    {
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 1, 'name' => 'Farmboy Rowan', 'sex' => 0, 'weapon' => 'Broadsword', 'armor' => 'Chain Mail', 'level' => 8, 'dragonkills' => 0,
            'gold' => 10, 'experience' => 100, 'hitpoints' => 0, 'alive' => true, 'superuser' => 0, 'location' => 'Degolburg', 'prefs' => []], 'allowednavs' => []];
        $foes = [];
        foreach (self::FOES as $place => [$name, $weapon]) {
            $foes[$place] = ['creaturename' => $name, 'creatureweapon' => $weapon, 'creaturelevel' => 8, 'creaturewin' => ''] + ($place === $killer ? ['killedplayer' => true] : []);
        }
        forestdefeat($foes, 'in the forest', false);
        return unserialize((string)db_query('SELECT arguments FROM news ORDER BY newsid DESC LIMIT 1')[0]['arguments'], ['allowed_classes' => false]);
    }

    public function testTheTauntIsTheKillersAndTheGlobalStaysAsItWas(): void
    {
        $other = ['creaturename' => 'Another', 'creatureweapon' => 'a sharp word'];
        foreach ([0, 1, 2, null] as $killer) {
            // With no foe marked, the page and the news name the last of the list, and so does the taunt.
            [$name, $weapon] = self::FOES[$killer ?? 2];
            foreach (['another foe' => $other, 'the last foe' => ['creaturename' => 'Third Foe', 'creatureweapon' => 'a wet sock'], 'null' => null, 'nothing' => 'unset'] as $label => $held) {
                if ($held === 'unset') unset($GLOBALS['badguy']);
                else $GLOBALS['badguy'] = $held;
                $news = self::lose($killer);
                self::assertSame(['Farmboy Rowan', 'in the forest', $name, [true, 'taunts', 'Beaten by %s, says %s.', $weapon, $name]], $news, $label);
                self::assertSame($held !== 'unset', array_key_exists('badguy', $GLOBALS), $label);
                if ($held !== 'unset') self::assertSame($held, $GLOBALS['badguy'], $label);
            }
        }
        // Every other caller's taunt is the global's foe, as it was.
        $GLOBALS['badguy'] = $other;
        self::assertSame([true, 'taunts', 'Beaten by %s, says %s.', 'a sharp word', 'Another'], select_taunt_array());
        self::assertSame('Beaten by a sharp word, says Another.', select_taunt());
    }

    public function testAFailureLeavesTheGlobalAsItWasToo(): void
    {
        $other = ['creaturename' => 'Another', 'creatureweapon' => 'a sharp word'];
        $GLOBALS['badguy'] = $other;
        db_query('RENAME TABLE taunts TO taunts_away');
        try {
            self::lose(1);
            self::fail('A taunt with no table to read it from.');
        } catch (\RuntimeException $error) {
            self::assertSame('Database operation failed.', $error->getMessage());
        } finally {
            db_query('RENAME TABLE taunts_away TO taunts');
        }
        self::assertSame($other, $GLOBALS['badguy']);
    }
}
