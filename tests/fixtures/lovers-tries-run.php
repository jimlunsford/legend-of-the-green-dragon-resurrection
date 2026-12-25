<?php
/**
 * Runs Violet's and Seth's tries and married visits with the game's own dice (lib/e_rand.php) and nothing else of the game,
 * for LoversTriesTest: php lovers-tries-run.php <dir holding modules/lovers.php and modules/lovers/> <tree> <stub dir>.
 * It is run once on maintenance task 60's files and once on today's, and prints what each case did as JSON.
 */
declare(strict_types=0);
[, $files, $tree, $stubs] = $argv;
define('RESURRECTION_ENTRY', true);
define('INT_MAX', 4294967295);
define('SEX_MALE', 0);
set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    fwrite(STDERR, "$message at $file:$line\n");
    exit(1);
});

$did = [];
function note(string $what, mixed $value): void { global $did; $did[$what][] = $value; }
// The lines: today's are returned, those before were printed. Each is its text and its values.
function line(string $text, array $values): string { return json_encode([$text, $values], JSON_THROW_ON_ERROR); }
function output(string $text, mixed ...$values): void { note('lines', line($text, $values)); }
function resurrection_shop_words(string $text, array $values = []): string { return line($text, $values); }
function translate_inline(string $text): string { return $text; }
function addnews(string $text, mixed ...$values): void { note('news', [$text, $values]); }
function debuglog(string $text): void { note('log', $text); }
function apply_buff(string $name, array $buff): void { note('buffs', [$name, $buff]); }
function set_module_pref(string $name, mixed $value, mixed $module = false): void { note('prefs', [$name, $value]); }
function addnav(mixed ...$nav): void {}
function get_partner(): string { return 'PARTNER'; }

set_include_path($stubs);
require $files . '/modules/lovers.php';
require $tree . '/lib/e_rand.php';
require $files . '/modules/lovers/lovers_violet.php';
require $files . '/modules/lovers/lovers_seth.php';

/** The seeds for a try at this charm: three of any kind, one whose first roll wins and one whose first roll does not. */
function seeds(int $charm, int $asks): array {
    static $found = [];
    if (!isset($found["$charm $asks"])) {
        $seeds = [1, 2, 3];
        if ($charm < $asks) {
            foreach ([true, false] as $wins) {
                for ($seed = 4; $seed < 10000; $seed++) {
                    mt_srand($seed);
                    if ((mt_rand($charm, $asks) === $asks) === $wins) { $seeds[] = $seed; break; }
                }
            }
        }
        $found["$charm $asks"] = $seeds;
    }
    return $found["$charm $asks"];
}

$play = static function (string $who, ?int $choice, int $charm, int $turns, int $married, int $seed): array {
    global $session, $did;
    $did = [];
    $session = ['user' => ['sex' => $who === 'violet' ? 0 : 1, 'marriedto' => $married, 'charm' => (string)$charm, 'turns' => (string)$turns, 'name' => 'Player']];
    mt_srand($seed);
    $told = ('lovers_' . $who)($choice);
    // What today's code returns, the lines among it.
    if (is_array($told)) foreach ([...$told['words'], ...array_filter([$told['charm'], $told['tired']])] as $said) note('lines', $said);
    // The next roll tells that as many dice were thrown.
    $next = mt_rand();
    $lines = $did['lines'] ?? [];
    sort($lines);
    return ['charm' => (int)$session['user']['charm'], 'turns' => (int)$session['user']['turns'], 'married' => (int)$session['user']['marriedto'],
        'news' => $did['news'] ?? [], 'log' => $did['log'] ?? [], 'buffs' => $did['buffs'] ?? [], 'prefs' => $did['prefs'] ?? [], 'lines' => md5(implode("\n", $lines)),
        'said' => count($lines), 'next' => $next, 'won' => is_array($told) ? $told['won'] : null];
};

// What each try asks, as 1.1.2 has it: only the seeds are chosen by it.
$asks = [1 => 2, 2 => 4, 3 => 7, 4 => 11, 5 => 14, 6 => 18, 7 => 22];
$cases = [];
foreach (['violet', 'seth'] as $who) {
    for ($charm = 0; $charm <= 30; $charm++) {
        foreach ($asks as $choice => $asked) {
            foreach ([0, 1, 2, 60] as $turns) {
                foreach (seeds($charm, $asked) as $seed) $cases["try $who $choice charm=$charm turns=$turns seed=$seed"] = $play($who, $choice, $charm, $turns, 0, $seed);
            }
        }
        for ($seed = 1; $seed <= 30; $seed++) $cases["married $who charm=$charm seed=$seed"] = $play($who, null, $charm, 10, INT_MAX, $seed);
    }
}
if (function_exists('lovers_tries')) {
    function lovers_cost_line(string $text, array $values): string { return $values === [] ? $text : vsprintf($text, $values); }
    function resurrection_shop_format(string $text, array $values): string { return vsprintf($text, $values); }
    $table = lovers_tries();
    echo json_encode(['cases' => $cases, 'table' => $table, 'costs' => array_map('lovers_try_cost', $table)], JSON_THROW_ON_ERROR), "\n";
} else {
    echo json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), "\n";
}
