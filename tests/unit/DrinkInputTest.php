<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\BuffState;
use Resurrection\Http\DrinkInput;

final class DrinkInputTest extends TestCase
{
    public function testTypedEditorPreservesRawText(): void
    {
        $raw="`2O'Reilly \\ 🐉";
        $values=DrinkInput::parse(['name'=>$raw,'remarks'=>'<img src=x>','costperlevel'=>'15','hpmin'=>'-5','hpmax'=>'15','buffatkmod'=>'1.1','buffdefmod'=>'.9']);
        self::assertSame($raw,$values['name']);
        self::assertSame('<img src=x>',$values['remarks']);
        self::assertSame(15,$values['costperlevel']);
        self::assertSame(-5,$values['hpmin']);
        self::assertSame('1.1',$values['buffatkmod']);
        self::assertSame('.9',$values['buffdefmod']);
        self::assertArrayNotHasKey('drinkid',$values);
    }

    public function testEditorRejectsUnknownFieldsMalformedTypesAndRanges(): void
    {
        foreach ([['active'=>'1'],['superuser'=>'64'],['name'=>['injected']],['name'=>str_repeat('x',26)],
            ['costperlevel'=>'-1'],['costperlevel'=>'1e3'],['harddrink'=>'2'],['hpmin'=>'10','hpmax'=>'-1'],
            ['buffatkmod'=>'phpinfo()'],['buffatkmod'=>'1; DROP TABLE accounts'],['turnmin'=>'-6']] as $post) {
            try { DrinkInput::parse($post); self::fail('Invalid drink editor fields accepted'); }
            catch (\InvalidArgumentException $error) { self::assertNotEmpty($error->getMessage()); }
        }
    }

    /** Maintenance task 81: until then a drink was saved with a modifier below 0 or with no rounds, and whoever ordered it met BuffState's refusal. */
    public function testWhatIsSavedIsWhatTheBarCanServe(): void
    {
        // A drink's buff as drinks_purchase() makes it (modules/drinks/security.php).
        $keys = ['buffatkmod' => 'atkmod', 'buffdefmod' => 'defmod', 'buffdmgmod' => 'dmgmod', 'buffdmgshield' => 'damageshield'];
        self::assertSame(array_keys($keys), DrinkInput::MODIFIERS);
        foreach (DrinkInput::MODIFIERS as $key) {
            foreach (['-1', '-.5', '-0.1', '-0', '1e3', '1,5', ' 1'] as $value) {
                try { DrinkInput::value($key, $value); self::fail("$key: $value"); }
                catch (\InvalidArgumentException $error) { self::assertSame('Invalid drink modifier.', $error->getMessage()); }
            }
            foreach (['0', '1', '1.25', '.75', '999999.999999'] as $value) {
                self::assertSame($value, DrinkInput::value($key, $value));
                $buff = BuffState::buff('buzz', ['name' => 'Buzz', 'rounds' => 1, 'schema' => 'module-drinks', $keys[$key] => $value], []);
                self::assertSame((float)$value, (float)$buff[$keys[$key]]);
            }
            self::assertSame('0', DrinkInput::value($key, ''));
        }
        foreach (['-1' => -1, '1' => 1, '127' => 127] as $value => $rounds) {
            self::assertSame($rounds, DrinkInput::value('buffrounds', (string)$value));
            self::assertSame($rounds, BuffState::buff('buzz', ['name' => '', 'rounds' => $rounds], [])['rounds']);
        }
        foreach (['0', '-2', '128', '1.5', ''] as $value) {
            try { DrinkInput::value('buffrounds', $value); self::fail("rounds: $value"); }
            catch (\InvalidArgumentException) { self::assertTrue(true); }
        }
        // What the form leaves out is a drink that can be served too.
        self::assertSame(1, DrinkInput::parse(['name' => 'Water'])['buffrounds']);
        // One field at a time holds what the whole form does, and nothing the form has no box for.
        foreach (['active', 'drinkid', 'superuser', ''] as $key) {
            try { DrinkInput::value($key, '1'); self::fail($key); }
            catch (\InvalidArgumentException $error) { self::assertSame('Unknown drink field.', $error->getMessage()); }
        }
    }
}
