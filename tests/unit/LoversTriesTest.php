<?php
declare(strict_types=1);
namespace Resurrection\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The seven tries at Violet and at Seth (maintenance task 61): their numbers in one table, the line under each button from
 * it, and every try and married visit beside maintenance task 60's code with the same dice.
 */
final class LoversTriesTest extends TestCase
{
    /** Maintenance task 60's commit, whose tries the table's numbers were written into. */
    private const BEFORE = '3ffc86a9668469fc8818a28de9306aab296bddd1';
    private const FILES = ['modules/lovers.php', 'modules/lovers/lovers_violet.php', 'modules/lovers/lovers_seth.php'];

    private static string $work;
    /** @var array{before: array<string, mixed>, now: array<string, mixed>} */
    private static array $runs;

    public static function setUpBeforeClass(): void
    {
        $tree = dirname(__DIR__, 2);
        self::$work = sys_get_temp_dir() . '/resurrection-tries-' . bin2hex(random_bytes(8));
        mkdir(self::$work . '/before/modules/lovers', 0700, true);
        mkdir(self::$work . '/stubs/lib', 0700, true);
        foreach (['buffs', 'partner', 'player_mutation'] as $library) file_put_contents(self::$work . "/stubs/lib/$library.php", "<?php\n");
        foreach (self::FILES as $file) {
            file_put_contents(self::$work . "/before/$file", self::run_(['git', '-C', $tree, 'show', self::BEFORE . ':' . $file]));
        }
        $fixture = $tree . '/tests/fixtures/lovers-tries-run.php';
        foreach (['before' => self::$work . '/before', 'now' => $tree] as $which => $files) {
            self::$runs[$which] = json_decode(self::run_([PHP_BINARY, $fixture, $files, $tree, self::$work . '/stubs']), true, 512, JSON_THROW_ON_ERROR);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$work, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir(self::$work);
    }

    /** @param list<string> $command */
    private static function run_(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $out = (string)stream_get_contents($pipes[1]);
        $errors = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        self::assertSame([0, ''], [$code, $errors], implode(' ', $command) . "\n" . substr($out, 0, 2000) . "\n" . $errors);
        return $out;
    }

    public function testTheTableHoldsTheNumbersOfTheRules(): void
    {
        // 1.1.2's own: what each roll asks, where it stops giving a point, below which charm a no costs one.
        $rows = [1 => [2, 4, 0, 0], 2 => [4, 7, 0, 0], 3 => [7, 11, 0, 0], 4 => [11, 14, 10, 0], 5 => [14, 18, 13, 0], 6 => [18, 25, PHP_INT_MAX, 2], 7 => [22, 0, 0, 'all']];
        self::assertSame($rows, array_map(static fn (array $try): array => [$try['asks'], $try['cap'], $try['below'], $try['fights']], self::$runs['now']['table']));
        self::assertSame([1 => 'Nothing to lose', 2 => 'Nothing to lose', 3 => 'Nothing to lose', 4 => 'Can cost you charm', 5 => 'Can cost you charm',
            6 => 'Costs 2 fights, or charm', 7 => "A no ends your day's fights"], self::$runs['now']['costs']);
    }

    public function testEveryTryIsAsItWasWithTheSameDice(): void
    {
        $tries = static fn (array $cases): array => array_filter($cases, static fn (string $name): bool => str_starts_with($name, 'try '), ARRAY_FILTER_USE_KEY);
        $before = $tries(self::$runs['before']['cases']);
        $now = $tries(self::$runs['now']['cases']);
        // Both partners, the seven tries, every charm from 0 to 30, with 0, 1, 2 and 60 forest fights, and dice that win and
        // dice that lose wherever a roll decides.
        self::assertCount(6456, $before);
        $differ = [];
        $won = [];
        foreach ($before as $name => $was) {
            $is = $now[$name] ?? [];
            $won[(int)($is['won'] ?? 0)] = true;
            unset($is['won'], $was['won']);
            if ($is !== $was) $differ[$name] = ['before' => $was, 'now' => $is];
        }
        self::assertSame([], array_slice($differ, 0, 3, true));
        self::assertCount(0, $differ);
        self::assertSame([0, 1], array_keys($won + [0 => true, 1 => true]));
    }

    public function testTheMarriedVisitDiffersOnlyWhereThereWasNoCharmToLose(): void
    {
        $married = static fn (array $cases): array => array_filter($cases, static fn (string $name): bool => str_starts_with($name, 'married '), ARRAY_FILTER_USE_KEY);
        $before = $married(self::$runs['before']['cases']);
        $now = $married(self::$runs['now']['cases']);
        self::assertCount(1860, $before);
        $changed = 0;
        foreach ($before as $name => $was) {
            $is = $now[$name];
            unset($is['won'], $was['won']);
            if ($was['charm'] >= 0) {
                self::assertSame($was, $is, $name);
                continue;
            }
            // Before, charm went under zero, which the database refuses: now it stays at 0, and the line about a lost point,
            // one line, is not said.
            self::assertStringContainsString('charm=0 ', $name);
            self::assertSame([0, $was['said'] - 1], [$is['charm'], $is['said']], $name);
            self::assertSame(array_diff_key($was, ['charm' => 0, 'said' => 0, 'lines' => 0]), array_diff_key($is, ['charm' => 0, 'said' => 0, 'lines' => 0]), $name);
            $changed++;
        }
        self::assertGreaterThan(0, $changed);
    }
}
