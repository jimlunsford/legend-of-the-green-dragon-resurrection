<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * What a drink's line says (maintenance task 60, docs/UI-DESIGN-SPEC.md, "The barkeep"): written from the drink's own row, so
 * that a host's drink describes itself; the truth of modules/drinks/security.php, with "may" for a chance and never the
 * chances. The three bundled drinks word for word, then made-up rows for each part, each sign, always and by chance.
 */
final class DrinkLineTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    /** A row that does nothing; each case changes what it tests. */
    private const array NOTHING = ['hpchance' => 0, 'turnchance' => 0, 'alwayshp' => 0, 'alwaysturn' => 0, 'hpmin' => 0, 'hpmax' => 0, 'hppercent' => 0,
        'turnmin' => 0, 'turnmax' => 0, 'buffrounds' => 10, 'buffatkmod' => '0', 'buffdefmod' => '0', 'buffdmgmod' => '0', 'buffdmgshield' => '0'];

    public function testTheThreeBundledDrinksAreSaidWordForWord(): void
    {
        // modules/drinks/install.php's three rows.
        $ale = ['hpchance' => 2, 'turnchance' => 1, 'hppercent' => 10, 'turnmin' => 1, 'turnmax' => 1, 'buffrounds' => 10, 'buffatkmod' => '1.25'];
        $martini = ['alwayshp' => 1, 'alwaysturn' => 1, 'hpmin' => -5, 'hpmax' => 15, 'turnmin' => -1, 'turnmax' => 1, 'buffrounds' => 12,
            'buffatkmod' => '1.1', 'buffdefmod' => '.9', 'buffdmgmod' => '1.5'];
        $mule = ['hpchance' => 2, 'turnchance' => 3, 'hpmin' => -10, 'hpmax' => -1, 'turnmin' => 1, 'turnmax' => 3, 'buffrounds' => 15,
            'buffdmgmod' => '1.3', 'buffdmgshield' => '1.3'];
        self::assertSame([
            '25% more attack for 10 rounds. May heal you or add a forest fight.',
            '10% more attack, 50% more damage and 10% less defense for 12 rounds. May heal or hurt you, and may add or cost a forest fight.',
            '30% more damage for 15 rounds, and foes who hit you are hurt back. May hurt you or add forest fights.',
        ], $this->lines([$ale, $martini, $mule]));
    }

    public function testEachModifierUpAndDownRoundsAndTheDamageShield(): void
    {
        self::assertSame([
            '100% more attack for 10 rounds.',
            '20% less attack for 10 rounds.',
            '25% more damage for 1 round.',
            '50% less damage all day.',
            '12.5% more defense for 10 rounds.',
            '10% more attack and 10% more defense for 10 rounds.',
            'Foes who hit you are hurt back for 10 rounds.',
            '10% more attack for 10 rounds, and foes who hit you are hurt back.',
            '',
            '',
            '',
        ], $this->lines([
            ['buffatkmod' => '2'], ['buffatkmod' => '0.8'], ['buffdmgmod' => ' 1.25 ', 'buffrounds' => 1], ['buffdmgmod' => '.5', 'buffrounds' => -1],
            ['buffdefmod' => '1.125'], ['buffatkmod' => '1.1', 'buffdefmod' => '1.1'], ['buffdmgshield' => '0.5'],
            ['buffatkmod' => '1.1', 'buffdmgshield' => '2'],
            // No rounds, a modifier of one, and nothing at all.
            ['buffatkmod' => '1.5', 'buffrounds' => 0], ['buffatkmod' => '1'], [],
        ]));
    }

    public function testAModifierThatIsNoPlainNumberSaysNothingAndTheRestStands(): void
    {
        self::assertSame([
            '',
            '30% more damage for 10 rounds.',
            'May heal you.',
            '',
        ], $this->lines([
            ['buffatkmod' => '<level>*0.1+1'],
            ['buffatkmod' => 'strong', 'buffdmgmod' => '1.3', 'buffdmgshield' => '<b>1</b>'],
            ['buffdefmod' => '-2', 'hpchance' => 5, 'hpmin' => 0, 'hpmax' => 4],
            ['buffatkmod' => '', 'buffdefmod' => 'NaN', 'buffdmgmod' => '1,5'],
        ]));
    }

    public function testHitPointsAndForestFightsByTheirSignsAlwaysAndByChance(): void
    {
        self::assertSame([
            'Heals you.',
            'Hurts you.',
            'Adds a forest fight.',
            'Costs forest fights.',
            'May heal you.',
            'May hurt you.',
            'May add forest fights.',
            'May cost a forest fight.',
            // A range with nothing in it may do nothing, even when it is always rolled.
            'May heal you.',
            'May heal or hurt you.',
            'May add or cost forest fights.',
            // A percentage stands before the range, and its sign is the drink's.
            'Hurts you.',
            // One chance alone is certain: nothing else can be rolled.
            'Heals you.',
            'Adds a forest fight.',
            // Both always: both happen.
            'Heals you. Costs a forest fight.',
            // One always, one by chance.
            'Heals you. May add a forest fight.',
            // A chance for each and neither always: one of the two.
            'May hurt you or cost forest fights.',
            'May heal or hurt you, or add a forest fight.',
            '',
        ], $this->lines([
            ['alwayshp' => 1, 'hpmin' => 1, 'hpmax' => 5], ['alwayshp' => 1, 'hpmin' => -5, 'hpmax' => -1],
            ['alwaysturn' => 1, 'turnmin' => 1, 'turnmax' => 1], ['alwaysturn' => 1, 'turnmin' => -3, 'turnmax' => -2],
            ['hpchance' => 1, 'turnchance' => 1, 'hpmin' => 2, 'hpmax' => 3], ['hpchance' => 1, 'turnchance' => 1, 'hpmin' => -3, 'hpmax' => -2],
            ['hpchance' => 1, 'turnchance' => 1, 'turnmin' => 2, 'turnmax' => 5], ['hpchance' => 1, 'turnchance' => 1, 'turnmin' => -1, 'turnmax' => -1],
            ['alwayshp' => 1, 'hpmin' => 0, 'hpmax' => 5], ['alwayshp' => 1, 'hpmin' => -5, 'hpmax' => 5], ['alwaysturn' => 1, 'turnmin' => -2, 'turnmax' => 2],
            ['alwayshp' => 1, 'hppercent' => -20, 'hpmin' => 5, 'hpmax' => 9],
            ['hpchance' => 3, 'hpmin' => 2, 'hpmax' => 3], ['turnchance' => 3, 'turnmin' => 1, 'turnmax' => 1],
            ['alwayshp' => 1, 'alwaysturn' => 1, 'hpmin' => 1, 'hpmax' => 1, 'turnmin' => -1, 'turnmax' => -1],
            ['alwayshp' => 1, 'turnchance' => 2, 'hpchance' => 2, 'hpmin' => 1, 'hpmax' => 2, 'turnmin' => 1, 'turnmax' => 1],
            ['hpchance' => 1, 'turnchance' => 9, 'hpmin' => -4, 'hpmax' => -1, 'turnmin' => -3, 'turnmax' => -1],
            ['hpchance' => 1, 'turnchance' => 1, 'hpmin' => -4, 'hpmax' => 4, 'turnmin' => 1, 'turnmax' => 1],
            ['hpchance' => 1, 'turnchance' => 1],
        ]));
    }

    public function testNoChanceIsGivenAsANumber(): void
    {
        $line = $this->lines([['hpchance' => 7, 'turnchance' => 3, 'hpmin' => 1, 'hpmax' => 9, 'turnmin' => 1, 'turnmax' => 2, 'buffrounds' => 0]])[0];
        self::assertSame('May heal you or add forest fights.', $line);
        self::assertDoesNotMatchRegularExpression('/[0-9]/', $line);
    }

    /**
     * @param list<array<string, mixed>> $changes each row's changes from one that does nothing
     * @return list<string>
     */
    private function lines(array $changes): array
    {
        $rows = array_map(static fn (array $change): array => $change + self::NOTHING, $changes);
        $process = proc_open([PHP_BINARY, 'tests/fixtures/drink-line-render.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, self::ROOT);
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($rows, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        self::assertSame([0, ''], [$code, $err], $out . $err);
        return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    }
}
