<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 82: the word filter (lib/censor.php; docs/history/maintenance/MAINT82-20261229.md). soap() looks at every
 * find of a pattern and passes the allowed ones, where the first allowed one ended the look; it masks a word where it stands,
 * where it masked the first place in the text with the same letters; and a stored word that PHP can't read as a pattern is
 * passed over, as is one that finds the filter's own mask. Everything else it masks is what it masked: the filter as it was at 660767c is kept here (before()), with a
 * switch for each of the two rules, and thousands of lines built from the list the game ships are compared.
 *
 * Sorts after FreshInstallTest: the filter's words come from the installed database. The game's own error handler is on, so
 * that any PHP message stops a test. A failure names a line or a word by its number, never the word.
 */
final class WordFilterTest extends TestCase
{
    private const GLOBALS = ['session', 'settings', 'nestedtags', 'output', 'DB_PREFIX', 'DB_USEDATACACHE', 'DB_DATACACHEPATH', 'datacache', 'translation_namespace', 'translation_namespace_stack'];
    /** Words that PHP can't read as a pattern, that find nothing with letters in it, or that find the _ which stands where the filter masked. */
    private const BROKEN = ['(', 'bad[', 'a)', '\\', '+', '*', '?', 'bad\\', '(a', '[', 'a{2}{', "\\\\'x", '(?', '**', 'x?', '|', 'x?*', '*()*',
        '.', '..', '.*', '*.', '\\w', '\\S', 'a|_', 'a|__', 'or\\Kc', '\\Kgob', 'an\\\\\\K'];
    /** @var array<string, mixed> */
    private array $kept = [];
    /** @var list<array<string, mixed>> the table as it was */
    private array $rows = [];

    public static function setUpBeforeClass(): void
    {
        ob_start();
        foreach (['constants', 'dbwrapper_pdo', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'holiday_texts', 'censor'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
        if (!defined('LANGUAGE')) define('LANGUAGE', 'en');
    }

    protected function setUp(): void
    {
        foreach (self::GLOBALS as $name) {
            if (array_key_exists($name, $GLOBALS)) $this->kept[$name] = $GLOBALS[$name];
        }
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['session'] = ['user' => ['superuser' => 0, 'weapon' => 'Sword', 'prefs' => []]];
        $GLOBALS['nestedtags'] = [];
        $GLOBALS['translation_namespace'] = 'badword';
        $GLOBALS['translation_namespace_stack'] = [];
        $this->rows = db_query('SELECT words,type FROM nastywords ORDER BY type', true);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        if ($this->rows !== []) {
            db_query('DELETE FROM nastywords');
            foreach ($this->rows as $row) db_query('INSERT INTO nastywords (words,type) VALUES (?,?)', true, [$row['words'], $row['type']]);
        }
        foreach (self::GLOBALS as $name) {
            if (array_key_exists($name, $this->kept)) $GLOBALS[$name] = $this->kept[$name]; else unset($GLOBALS[$name]);
        }
    }

    /** Puts two lists in place of the stored ones. */
    private static function lists(string $filtered, string $allowed = ''): void
    {
        db_query('DELETE FROM nastywords');
        db_query("INSERT INTO nastywords (type,words) VALUES ('nasty',?),('good',?)", true, [$filtered, $allowed]);
    }

    /** $text through the filter, as a player's own. */
    private static function soaped(string $text): string
    {
        return soap($text, false, true);
    }

    /**
     * The filter at 660767c, but for its database, its hook and a moderator's leniency. $every: every find is looked at, the
     * first rule. $stands: a find is masked where it stands, the second.
     * @param list<string> $patterns
     * @param list<string> $allowed
     */
    private static function before(string $input, array $patterns, array $allowed = [], bool $every = false, bool $stands = false): string
    {
        $final = $input;
        $output = (string)full_sanitize($input);
        $mask = str_pad('', strlen($output), 'X');
        $exceptions = array_flip($allowed);
        foreach ($patterns as $word) {
            do {
                $masked = false;
                $times = $word > '' ? (int)preg_match_all($word, $output, $matches, PREG_OFFSET_CAPTURE) : 0;
                for ($x = 0; $x < $times; $x++) {
                    [[$whole, $begins], [$short, $at]] = [$matches[0][$x], $matches[1][$x]];
                    if (isset($exceptions[strtolower($whole)])) {
                        if ($every) continue;
                        break;
                    }
                    $length = strlen($short);
                    if ($stands) {
                        // A word twice over is one find, whose group is its last: what stands there begins with the first.
                        for ($run = $at; $run - $length >= $begins && preg_match($word, substr($output, $run - $length, $length)) === 1;) $run -= $length;
                        $p = (int)strpos($output, $short, $run);
                    } else {
                        $p = (int)strpos($output, $short);
                    }
                    $output = substr($output, 0, $p) . str_pad('', $length, '_') . substr($output, $p + $length);
                    $mask = substr($mask, 0, $p) . str_pad('', $length, '_') . substr($mask, $p + $length);
                    $masked = true;
                }
            } while ($masked);
        }
        $pad = '#@%$!';
        $letter = '(?:[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})';
        for ($x = 0, $y = 0; $x < strlen($mask); $x++, $y++) {
            while (substr($final, $y, 1) === '`') $y += 1 + (preg_match("/\\G$letter/", $final, $found, 0, $y + 1) ? strlen($found[0]) : 1);
            if ($mask[$x] === '_') $final = substr($final, 0, $y) . $pad[$x % 5] . substr($final, $y + 1);
        }
        if ($final !== $input && preg_match_all("/$letter/", $input, $letters, PREG_OFFSET_CAPTURE)) {
            foreach ($letters[0] as [$found, $p]) {
                $length = strlen($found);
                $now = substr($final, $p, $length);
                if ($now !== $found && strspn($now, $pad) < $length) $final = substr_replace($final, substr($pad . $pad, $p % 5, $length), $p, $length);
            }
        }
        return $final;
    }

    /**
     * Made-up lines: words of $words, whole, with letters where a * is, twice over, in capitals, in other letters for the same,
     * and other words, with colors and accents in them and marks and spaces or nothing between them. The same ones each time.
     * @param list<string> $words
     * @param list<string> $others
     * @return list<string>
     */
    private static function lines(array $words, array $others, int $count): array
    {
        $dice = new \Random\Randomizer(new \Random\Engine\Mt19937(82));
        $one = static fn (array $from): string => (string)$from[$dice->getInt(0, count($from) - 1)];
        $lines = [];
        while (count($lines) < $count) {
            $line = '';
            for ($n = $dice->getInt(1, 7); $n > 0; $n--) {
                $word = $one($dice->getInt(0, 9) < 6 ? $words : $others);
                $bare = trim($word, '*');
                $word = match ($dice->getInt(0, 9)) {
                    0, 1 => (str_starts_with($word, '*') ? $one(['', 'p', 'Cl', 'é', 'gr']) : '') . $bare . (str_ends_with($word, '*') ? $one(['', 's', 'ing', 'ö', 'ic']) : ''),
                    2 => $bare . $bare,
                    3 => $bare . $one(['', '-', 'e', 'é']) . $bare . $bare,
                    4 => strtoupper($bare),
                    5 => ucfirst($bare),
                    6 => strtr($bare, ['a' => '4', 'e' => '3', 'i' => '1', 'o' => '0', 's' => '$', 't' => '7']),
                    7 => $one(['x', 'e', 'é', '7']) . $bare . $one(['', 'x', 'ß']),
                    default => $bare,
                };
                if ($dice->getInt(0, 4) === 0 && mb_strlen($word, 'UTF-8') > 1) {
                    $at = $dice->getInt(0, mb_strlen($word, 'UTF-8') - 1);
                    $word = mb_substr($word, 0, $at, 'UTF-8') . $one(['`4', '`0', '`b', '`é', '`%', '``']) . mb_substr($word, $at, null, 'UTF-8');
                }
                $line .= $word . $one([' ', ' ', ' ', ' ', ' ', ', ', '. ', '-', '', '!', ' `5', ' é ', "'s ", '_', '😀', ' "', ')(']);
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /** @return list<string> the words the game ships */
    private function shipped(): array
    {
        $words = array_values(array_filter(explode(' ', (string)array_column($this->rows, 'words', 'type')['nasty']), static fn (string $word): bool => $word !== ''));
        self::assertCount(182, $words);
        return $words;
    }

    public function testWithTheShippedListALineIsMaskedAsItWasButWhereAWordStands(): void
    {
        $patterns = nasty_word_list();
        $words = $this->shipped();
        $masked = $moved = 0;
        foreach (self::lines($words, ['the', 'a', 'dragon', 'grass', 'classic', 'passing', 'ale', 'Élan', 'naïve', 'button', 'cockpit', 'shuttle', 'orc', 'no', 'peacock'], 4000) as $number => $line) {
            $was = self::before($line, $patterns);
            $now = self::soaped($line);
            if ($was !== $line) $masked++;
            // The same letters and marks, but for a word that stood earlier in the line too.
            self::assertTrue($now === self::before($line, $patterns, [], true, true), "line $number");
            self::assertTrue(resurrection_filter_changes($line) === ($was !== $line), "line $number: whether anything is masked");
            self::assertTrue(($now === $line) === ($was === $line), "line $number: masked then and now");
            if ($now === $was) continue;
            $moved++;
            // Nothing is allowed in the shipped list, so the first rule changes none of them.
            self::assertTrue($was === self::before($line, $patterns, [], true, false), "line $number: the first rule");
        }
        self::assertGreaterThan(3000, $masked);
        self::assertGreaterThan(20, $moved);
        self::assertLessThan(1000, $moved);
    }

    public function testEveryShippedWordAloneIsMaskedAsItWas(): void
    {
        $patterns = nasty_word_list();
        foreach ($this->shipped() as $number => $word) {
            foreach ([trim($word, '*'), strtoupper(trim($word, '*')), '`4' . trim($word, '*') . '`0!', 'The ' . trim($word, '*') . ', and é.'] as $line) {
                self::assertTrue(self::soaped($line) === self::before($line, $patterns), "word $number");
            }
        }
    }

    public function testEachLineThatDiffersIsExplainedByOneOfTheTwoRules(): void
    {
        $words = ['*orc*', 'troll', 'imp*', '*gob', 'orcish', 'dra*'];
        $allowed = ['torch', 'force', 'orchard', 'imply', 'dragon', 'important', 'grorcs'];
        self::lists(implode(' ', $words), implode(' ', $allowed));
        $patterns = nasty_word_list();
        $counts = ['first' => 0, 'second' => 0, 'both' => 0, 'same' => 0];
        foreach (self::lines([...$words, ...$words, ...$allowed], [...$allowed, 'the', 'forced', 'Torch', 'an', 'ale'], 6000) as $number => $line) {
            $was = self::before($line, $patterns, $allowed);
            $now = self::soaped($line);
            self::assertSame(self::before($line, $patterns, $allowed, true, true), $now, "line $number: $line");
            if ($now === $was) { $counts['same']++; continue; }
            $first = self::before($line, $patterns, $allowed, true, false) !== $was;
            $second = self::before($line, $patterns, $allowed, false, true) !== $was;
            self::assertTrue($first || $second, "line $number: $line");
            $counts[$first && $second ? 'both' : ($first ? 'first' : 'second')]++;
        }
        foreach ($counts as $rule => $count) self::assertGreaterThan(50, $count, $rule);
    }

    /** $read as a player reads it: each _ in it is a letter that is masked, and its mark goes by its place in the text without color codes. */
    private static function marked(string $read): string
    {
        $out = '';
        $place = 0;
        foreach (preg_split('/(`.)/u', $read, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            if (str_starts_with($part, '`')) { $out .= $part; continue; }
            foreach ($part === '' ? [] : str_split($part) as $byte) {
                $out .= $byte === '_' ? '#@%$!'[$place % 5] : $byte;
                $place++;
            }
        }
        return $out;
    }

    /** @param array<string, string> $lines a line => what a player reads, with a _ for each letter that is masked */
    private static function reads(array $lines): void
    {
        foreach ($lines as $line => $read) {
            self::assertSame(self::marked($read), self::soaped((string)$line), (string)$line);
            self::assertSame($read !== (string)$line, resurrection_filter_changes((string)$line), (string)$line);
        }
    }

    public function testEveryFindIsLookedAtAndAnAllowedOnePasses(): void
    {
        self::lists('*orc*', 'torch force');
        self::reads(['torch orc' => 'torch ___', 'orc torch' => '___ torch', 'torch orc force orc torch' => 'torch ___ force ___ torch', 'torch torches' => 'torch t___hes', 'TORCH Orc' => 'TORCH ___',
            'a torch, a force' => 'a torch, a force', '`4torch `2orc`0' => '`4torch `2___`0', 'torch' => 'torch', 'torc' => 't___']);
        self::assertSame('torch orc', self::before('torch orc', nasty_word_list(), ['torch', 'force']));
        // An allowed find of one pattern, and another pattern's in the same line, before it and after it.
        self::lists('*orc* imp*', 'torch imply');
        self::reads(['torch imp' => 'torch ___', 'imp torch' => '___ torch', 'imply orc' => 'imply ___', 'orc imply imp' => '___ imply ___', 'imply torch' => 'imply torch']);
        // An allowed word is the whole of what is found, in any letters, and no pattern.
        self::lists('*orc*', 'orc tor.h *orc*');
        self::reads(['orc' => 'orc', 'ORC' => 'ORC', 'orcs' => '___s', 'torch' => 't___h']);
    }

    public function testAWordIsMaskedWhereItStands(): void
    {
        self::lists('gob *ork');
        self::reads(['hobgoblin gob' => 'hobgoblin ___', 'gobble the gob' => 'gobble the ___', 'Gob gob' => '___ ___', 'gob gob' => '___ ___', 'goblet, gob, goblet' => 'goblet, ___, goblet', '`2gobble`0 `4g`bob' => '`2gobble`0 `4_`b__',
            // Twice over with nothing between is one find: the first is masked, and what is left is no word by itself.
            'gobgob' => '___gob', 'goblet gobgob' => 'goblet ___gob', 'gobGOB' => 'gob___',
            // With a * in front both are found.
            'workork' => 'w______', 'works workork' => 'works w______', 'workwork' => 'workw___']);
        $patterns = nasty_word_list();
        foreach (['hobgoblin gob' => 'hob___lin ___', 'gobgob' => '___gob', 'gobGOB' => 'gob___', 'workork' => 'w______', 'workwork' => 'w___w___', 'gob gob' => '___ ___'] as $line => $read) self::assertSame(self::marked($read), self::before($line, $patterns), $line);
    }

    public function testAWordThatIsNoPatternIsPassedOverAndTheOthersAreMasked(): void
    {
        foreach (self::BROKEN as $broken) {
            foreach (["$broken orc gob", "orc $broken gob", "orc gob $broken"] as $list) {
                self::lists($list, 'gobs');
                self::reads(['an orc and a gob, gobs' => 'an ___ and a ___, gobs', 'a (fine) day, [and] a+b \\ or *so*? | no {2}' => 'a (fine) day, [and] a+b \\ or *so*? | no {2}', '' => '']);
            }
        }
    }

    /** A \K moves a find's beginning into the word, so that what stands before the word was masked, or nothing was (maintenance task 89). */
    public function testAWordWithAKInItIsPassedOver(): void
    {
        foreach (['ba\\Kd', '*ba\\Kd*', '\\Kbad', 'bad\\K', 'b\\Kad\\K', 'ba(?:\\K)d'] as $word) {
            self::lists("orc $word gob");
            self::reads(['a bad orc, a gob and badly' => 'a bad ___, a ___ and badly']);
            self::assertSame([true], array_values(array_unique(array_map(resurrection_filter_moves(...), array_filter(resurrection_filter_patterns($word))))), $word);
        }
        // A \ that stands for itself and a K after it are two letters of a word.
        foreach (['ba\\\\Kd' => 'ba\\Kd', 'K' => 'K', 'oK' => 'oK'] as $word => $letters) {
            self::lists("orc $word");
            self::reads(["a $letters orc" => 'a ' . str_repeat('_', strlen($letters)) . ' ___']);
            self::assertSame([false], array_values(array_unique(array_map(resurrection_filter_moves(...), array_filter(resurrection_filter_patterns((string)$word))))), (string)$word);
        }
    }

    /** A find whose letters are masked already is none, so the look ends for a pattern that finds a longer mask than the runs it is asked for. */
    public function testTheLookEndsWhateverThePatternIs(): void
    {
        [$longer, $shorter] = [str_repeat('k', 121), str_repeat('m', 120)];
        self::lists('\\w{121} orc');
        $masked = str_repeat('_', 121);
        self::reads(["$shorter $longer orc" => "$shorter $masked ___", "$longer `4$longer`0, $shorter" => "$masked `4$masked`0, $shorter", $longer . $longer => $masked . $masked, $shorter => $shorter]);
        // One a player typed is a word like another.
        self::reads(["$masked orc" => str_repeat('_', 121) . ' ___']);
    }

    /** A . in a word is any one letter. A word that needs a letter of its own doesn't find the mask, and none of the shipped ones does. */
    public function testAWordThatNeedsALetterIsNoneThatFindsTheMask(): void
    {
        self::lists('f..k');
        self::reads(['a fork, a flank and f__k' => 'a ____, a flank and ____']);
        self::assertSame([true], array_values(array_map(resurrection_filter_finds_mask(...), array_filter(resurrection_filter_patterns('.')))));
        foreach ([...$this->shipped(), 'f..k', '\\w{121}', 'orc_', '*.orc'] as $number => $word) {
            foreach (array_filter(resurrection_filter_patterns($word)) as $pattern) self::assertFalse(resurrection_filter_finds_mask($pattern), "word $number");
        }
    }

    public function testAWordsPatternIsTheOneTheListHasForIt(): void
    {
        $all = resurrection_filter_patterns(implode(' ', $this->shipped()));
        self::assertSame(nasty_word_list(), $all);
        self::assertSame(array_values(array_filter($all)), array_merge(...array_map(static fn (string $word): array => array_values(array_filter(resurrection_filter_patterns($word))), $this->shipped())));
        foreach ($all as $number => $pattern) if ($pattern !== '') self::assertIsInt(preg_match($pattern, 'a'), "word $number");
    }

    public function testAModeratorsWordsGoThroughAndTheHookIsCalledWhenItWas(): void
    {
        self::lists('orc', '');
        $GLOBALS['session']['user']['superuser'] = SU_EDIT_COMMENTS;
        $GLOBALS['output'] = '';
        self::assertSame('an orc', soap('an orc'));
        $said = html_entity_decode(strip_tags((string)$GLOBALS['output']), ENT_QUOTES, 'UTF-8');
        self::assertStringContainsString('The filter would have tripped on "an orc" but since you\'re a moderator, I\'m going to be lenient on you.  The text would have read, "' . self::marked('an ___') . '"', $said);
        $GLOBALS['output'] = '';
        self::assertSame('an ale', soap('an ale'));
        self::assertSame('', $GLOBALS['output']);
        $GLOBALS['session']['user']['superuser'] = 0;
        // With the filter off nothing is changed for anybody.
        $GLOBALS['settings'] = ['soap' => '0'] + (array)$GLOBALS['settings'];
        self::assertSame('an orc', soap('an orc'));
        self::assertFalse(resurrection_filter_changes('an orc'));
    }
}
