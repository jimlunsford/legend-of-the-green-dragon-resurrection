<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 85: color codes read letters (docs/history/maintenance/MAINT85-20261225.md). A mark in front of a letter
 * that is no code shows both, whole (appoencode()); full_sanitize() takes both, whole; the word filter masks whole letters
 * (soap()); and the copy of a page saveuser() stores is always valid text, and is out of the session after it.
 *
 * Sorts after FreshInstallTest: the filter's words and an account come from the installed database. The game's own error
 * handler is on, so that any PHP message stops a test.
 */
final class TextLettersTest extends TestCase
{
    private const FIXTURE = 'tests/fixtures/color-codes-6e3277d.json';
    /** Letters that are no code, of two, three and four bytes. */
    private const LETTERS = ['é', '€', '😀'];
    /** Bytes that begin no well formed letter: alone, cut short, overlong, a surrogate, past the last letter. */
    private const LOOSE = ["\x80", "\xBF", "\xC3", "\xC0\xAF", "\xC1\xBF", "\xE2\x82", "\xE0\x80\xAF", "\xED\xA0\x80", "\xF0\x9F\x98", "\xF0\x80\x80\xAF", "\xF4\x90\x80\x80", "\xF5\x80\x80\x80", "\xFF"];
    private const GLOBALS = ['session', 'settings', 'nestedtags', 'output', 'baseaccount', 'companions', 'DB_PREFIX', 'DB_USEDATACACHE', 'DB_DATACACHEPATH'];
    /** @var array<string, mixed> */
    private array $kept = [];

    public static function setUpBeforeClass(): void
    {
        ob_start();
        foreach (['constants', 'dbwrapper_pdo', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'censor', 'buffs', 'saveuser'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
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
        self::assertSame('UTF-8', getsetting('charset', 'ISO-8859-1'));
        $GLOBALS['session'] = ['user' => ['superuser' => 0, 'weapon' => 'Sword']];
        $GLOBALS['nestedtags'] = [];
        unset($GLOBALS['companions']);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        foreach (self::GLOBALS as $name) {
            if (array_key_exists($name, $this->kept)) $GLOBALS[$name] = $this->kept[$name];
            else unset($GLOBALS[$name]);
        }
    }

    /** @return array{0: string, 1: list<string>} the HTML of $text, and what it left open */
    private static function shown(string $text, bool $priv = false): array
    {
        $GLOBALS['nestedtags'] = [];
        $html = appoencode($text, $priv);
        return [$html, array_map(strval(...), array_keys(array_filter($GLOBALS['nestedtags'])))];
    }

    // appoencode() ---------------------------------------------------------------------------------------------------

    public function testEveryAsciiByteAfterAMarkComesOutAsBefore(): void
    {
        $fixture = json_decode((string)file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(128 * 2 * 2, $fixture['cases']);
        $GLOBALS['session']['user']['weapon'] = $fixture['weapon'];
        foreach ($fixture['cases'] as [$byte, $priv, $which, $html, $open]) {
            $text = str_replace('{}', '`' . chr($byte), $fixture['texts'][$which]);
            self::assertSame([$html, $open], self::shown($text, $priv), "byte $byte, $which, " . ($priv ? 'trusted' : 'escaped'));
        }
    }

    public function testALetterAfterAMarkIsWhole(): void
    {
        foreach (self::LETTERS as $letter) {
            $marked = '`' . $letter;
            $cases = [
                'at the start' => ["$marked<b> & after", "$marked&lt;b&gt; &amp; after", []],
                'in the middle' => ["one <i> $marked two <i>", "one &lt;i&gt; $marked two &lt;i&gt;", []],
                'at the end' => ["one & $marked", "one &amp; $marked", []],
                'alone' => [$marked, $marked, []],
                'inside a color' => ["`4red $marked still`0 not", "<span class='colDkRed'>red $marked still</span> not", []],
                'before a code' => ["$marked`4red", "$marked<span class='colDkRed'>red", ['font']],
                'after a code' => ["`b$marked`b.", "<b>$marked</b>.", []],
                'two in a row' => ["$marked$marked<u>", "$marked$marked&lt;u&gt;", []],
                'with the same letter after it' => ["$marked$letter\"", $marked . htmlentities($letter) . '&quot;', []],
                'after a mark of its own' => ["``$letter<", '`' . htmlentities($letter) . '&lt;', []],
                'after three marks' => ["```$letter<", "``$letter&lt;", []],
            ];
            foreach ($cases as $where => [$text, $html, $open]) {
                self::assertSame([$html, $open], self::shown($text), "$letter $where");
                // Trusted text: the same, and its own markup as it is.
                self::assertSame([html_entity_decode($html, ENT_COMPAT, 'UTF-8'), $open], self::shown($text, true), "$letter $where, trusted");
            }
        }
        // The first and the last letter of each length.
        foreach (["\u{80}", "\u{7FF}", "\u{800}", "\u{D7FF}", "\u{E000}", "\u{FFFF}", "\u{10000}", "\u{10FFFF}"] as $letter) {
            self::assertSame("a`$letter&lt;", self::shown("a`$letter<")[0], bin2hex($letter));
        }
    }

    public function testAMarkAtTheEndShowsAsAMark(): void
    {
        foreach ([false, true] as $priv) {
            self::assertSame(['`', []], self::shown('`', $priv));
            self::assertSame(['The words end`', []], self::shown('The words end`', $priv));
            self::assertSame(["<span class='colDkRed'>red`", ['font']], self::shown('`4red`', $priv));
            self::assertSame(["<span class='colDkRed'>`", ['font']], self::shown('`4`', $priv));
            // Two marks are one mark; three are that one and a mark at the end.
            self::assertSame(['a`', []], self::shown('a``', $priv));
            self::assertSame(['a``', []], self::shown('a```', $priv));
            self::assertSame(['`é`', []], self::shown('`é`', $priv));
        }
        $GLOBALS['session']['user']['weapon'] = 'Sword`';
        self::assertSame(['a Sword`!', []], self::shown('a `w!'));
    }

    public function testBytesThatBeginNoLetterStayEscaped(): void
    {
        foreach (self::LOOSE as $loose) {
            foreach (["`$loose", "`$loose<script>", "one <b> `$loose`4<script>`0", "`$loose`", "``$loose<b>"] as $text) {
                $name = bin2hex($text);
                [$html] = self::shown($text);
                // Nothing of the text's own is markup, whatever its bytes are, and what a mark prints is one byte.
                self::assertSame('', str_replace(["<span class='colDkRed'>", '</span>'], '', implode('', self::tags($html))), $name);
                [$trusted] = self::shown($text, true);
                self::assertSame(str_replace(['``', '`4', '`0'], ['`', "<span class='colDkRed'>", '</span>'], $text), $trusted, $name);
            }
            self::assertSame('`' . $loose[0], self::shown("`$loose[0]")[0]);
        }
    }

    /** @return list<string> every piece of $html from a "<" on */
    private static function tags(string $html): array
    {
        preg_match_all('/<[^>]*>?/', $html, $found);
        return $found[0];
    }

    // full_sanitize() ------------------------------------------------------------------------------------------------

    public function testFullSanitizeTakesAWholeLetter(): void
    {
        for ($byte = 0; $byte < 128; $byte++) {
            // A line break after a mark stays, and so does the mark.
            self::assertSame($byte === 10 ? "a`\nb" : 'ab', full_sanitize('a`' . chr($byte) . 'b'), "byte $byte");
        }
        foreach (self::LETTERS as $letter) {
            foreach (["`$letter" => '', "`{$letter}after" => 'after', "one `$letter two" => 'one  two', "one `$letter" => 'one ', "`4red `$letter`0." => 'red .',
                      "`$letter`4red" => 'red', "`$letter`$letter$letter" => $letter, "``$letter" => $letter, "`$letter<b>" => '<b>'] as $text => $plain) {
                self::assertSame($plain, full_sanitize($text), $text);
            }
        }
        foreach (['`' => '`', 'words`' => 'words`', '`4red`' => 'red`', '``' => '', '```' => '`', '`é`' => '`'] as $text => $plain) {
            self::assertSame($plain, full_sanitize($text), $text);
        }
        foreach (self::LOOSE as $loose) {
            self::assertSame(substr($loose, 1) . '<b>', full_sanitize("`$loose<b>"), bin2hex($loose));
        }
    }

    // soap() ---------------------------------------------------------------------------------------------------------

    /** @return list<string> the words of the installed list; a failure names one by its number, never the word */
    private static function words(): array
    {
        $rows = db_query("SELECT words FROM nastywords WHERE type='nasty'");
        $words = array_values(array_unique(array_filter(array_map(static fn (string $word): string => trim($word, '*'), explode(' ', (string)$rows[0]['words'])))));
        self::assertGreaterThan(100, count($words));
        return $words;
    }

    /** $text through the filter, as a player's own. */
    private static function filtered(string $text): string
    {
        return soap($text, false, true);
    }

    /** $text with every symbol the filter writes as one of them, for where it masks. */
    private static function places(string $text): string
    {
        return strtr($text, '#@%$!', '_____');
    }

    public function testTheFilterMasksAWordBesideAMarkedLetter(): void
    {
        $masked = 0;
        foreach (self::words() as $number => $word) {
            $alone = self::filtered($word);
            $places = self::places($alone);
            if ($places === str_repeat('_', strlen($word))) $masked++;
            // The symbols go by position in the text without its codes.
            foreach (str_split($alone) as $at => $byte) {
                if ($byte !== $word[$at]) self::assertTrue($byte === '#@%$!'[$at % 5], "word $number, byte $at");
            }
            self::assertTrue(self::places(self::filtered("`4$word`0")) === "`4$places`0", "word $number, in a color");
            $first = mb_substr($word, 0, 1);
            foreach (self::LETTERS as $letter) {
                $marked = '`' . $letter;
                foreach (['before' => ["$marked $word", "$marked $places"], 'right before' => [$marked . $word, $marked . $places],
                          'before, with a letter between' => ["$marked $letter $word", "$marked $letter $places"],
                          'inside' => [$first . $marked . substr($word, strlen($first)), substr($places, 0, strlen($first)) . $marked . substr($places, strlen($first))],
                          'right after' => [$word . $marked, $places . $marked], 'after' => ["$word $marked.", "$places $marked."],
                          'on both sides' => ["$letter$marked $word $marked$letter", "$letter$marked $places $marked$letter"]] as $where => [$text, $expected]) {
                    $result = self::filtered($text);
                    self::assertTrue(mb_check_encoding($result, 'UTF-8'), "word $number, $letter $where: not valid text");
                    self::assertTrue(self::places($result) === $expected, "word $number, $letter $where");
                }
                foreach (["`\n$word $letter", "$letter`\n$letter$letter $word $letter$letter"] as $text) {
                    self::assertTrue(mb_check_encoding(self::filtered($text), 'UTF-8'), "word $number, $letter after a mark and a line break");
                }
            }
        }
        self::assertGreaterThan(100, $masked);
        foreach (['`é', 'Some `é words `€ of a `😀 bio.', 'Words`', "`é\n`€"] as $text) self::assertSame($text, self::filtered($text));
    }

    /**
     * The bytes the filter reads as each letter, from its own source.
     * @return array<string, list<string>> each letter's bytes above ASCII
     */
    private static function readAs(): array
    {
        preg_match_all('/(?:str_replace\("([a-z])"|\)(s)\/\'),\'\[(.+)\]\',\$search\)/', (string)file_get_contents('lib/censor.php'), $found, PREG_SET_ORDER);
        $bytes = [];
        foreach ($found as [, $letter, $other, $class]) {
            preg_match_all('/\\\\([0-7]{3})/', $class, $codes);
            $bytes[$letter . $other] = array_map(static fn (string $code): string => chr((int)octdec($code)), $codes[1]);
        }
        $bytes['k'] = $bytes['c'];
        ksort($bytes);
        self::assertSame(['a', 'b', 'c', 'd', 'e', 'i', 'k', 'l', 'n', 'o', 'p', 'r', 's', 't', 'u', 'x', 'y'], array_keys($bytes));
        return $bytes;
    }

    /** @return list<string> letters with $byte in them: the one of that number, and the first and last that begin with it or have it later */
    private static function lettersWith(string $byte): array
    {
        $letters = [(string)mb_chr(ord($byte), 'UTF-8')];
        foreach (['', "\xC3", "\xE2", "\xE2\x82", "\xF0", "\xF0\x9F", "\xF0\x9F\x98"] as $before) {
            foreach (["\x80", "\x90", "\x9F", "\xBF"] as $after) {
                for ($more = 0; $more < 4; $more++) $letters[] = $before . $byte . str_repeat($after, $more);
            }
        }
        return array_values(array_unique(array_filter($letters, static fn (string $letter): bool => mb_check_encoding($letter, 'UTF-8') && mb_strlen($letter, 'UTF-8') === 1)));
    }

    public function testTheFilterMasksWholeLetters(): void
    {
        $swaps = array_map(static fn (array $bytes): array => array_values(array_unique(array_merge(...array_map(self::lettersWith(...), $bytes ?: ["\xE9"])))), self::readAs());
        self::assertContains("\u{7000}", $swaps['c']);
        self::assertContains("\u{7FFF}", $swaps['k']);
        [$covered, $left, $texts] = [0, 0, 0];
        foreach (self::words() as $number => $word) {
            $parts = [];
            foreach (mb_str_split($word) as $at => $letter) {
                foreach ($swaps[$letter] ?? [] as $swap) $parts[] = mb_substr($word, 0, $at) . $swap . mb_substr($word, $at + 1);
            }
            // Many to a text, each a word of its own.
            foreach (array_chunk($parts, 40) as $chunk) {
                $text = implode(' ', $chunk);
                $result = self::filtered($text);
                self::assertTrue(mb_check_encoding($result, 'UTF-8'), "word $number: not valid text");
                self::assertTrue(strlen($text) === strlen($result), "word $number: its length");
                preg_match_all('/[^\x00-\x7F]/u', $text, $found, PREG_OFFSET_CAPTURE);
                foreach ($found[0] as [$whole, $place]) {
                    $now = substr($result, $place, strlen($whole));
                    if ($now === $whole) { $left++; continue; }
                    self::assertTrue(self::places($now) === str_repeat('_', strlen($whole)), "word $number, " . mb_ord($whole) . ' in part');
                    $covered++;
                }
                $texts += count($chunk);
            }
        }
        self::assertGreaterThan(10000, $texts);
        self::assertGreaterThan(20, $covered);
        self::assertGreaterThan(1000, $left);
    }

    // saveuser() -----------------------------------------------------------------------------------------------------

    /** The administrator's account, signed in, with this copy of a page. */
    private static function holding(string $copy): int
    {
        $account = db_query('SELECT * FROM accounts ORDER BY acctid LIMIT 1')[0];
        $GLOBALS['baseaccount'] = $account;
        unset($account['password']);
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $account, 'allowednavs' => ['village.php' => true], 'bufflist' => [], 'output' => $copy];
        $GLOBALS['session']['user']['prefs'] = [];
        return (int)$account['acctid'];
    }

    /** @param callable(): void $test what to do in a transaction that is put back */
    private static function putBack(callable $test): void
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        self::assertFalse(defined('NO_SAVE_USER'));
        $connection->beginTransaction();
        try { $test(); } finally { $connection->rollBack(); }
    }

    public function testTheKeptCopyIsAlwaysValidText(): void
    {
        self::putBack(static function (): void {
            $valid = "<p>Words, `é, € and 😀.\r\n\t</p>\u{FFFD}?";
            foreach ([$valid => $valid, "<p>caf\xC3</p>\xE2\x82 <b>\xFF" => '<p>caf?</p>? <b>?'] as $copy => $stored) {
                $account = self::holding((string)$copy);
                saveuser();
                self::assertSame([['output' => $stored]], db_query('SELECT output FROM accounts_output WHERE acctid=?', true, [$account]));
                self::assertArrayNotHasKey('output', $GLOBALS['session']);
                self::assertSame(['acctid', 'login'], array_keys($GLOBALS['session']['user']));
            }
            // No copy: the stored one stays.
            foreach (['', null] as $none) {
                $account = self::holding('');
                if ($none === null) unset($GLOBALS['session']['output']);
                saveuser();
                self::assertSame([['output' => '<p>caf?</p>? <b>?']], db_query('SELECT output FROM accounts_output WHERE acctid=?', true, [$account]));
                self::assertArrayNotHasKey('output', $GLOBALS['session']);
            }
        });
    }

    public function testTheCopyIsOutOfTheSessionWhateverTheDatabaseSays(): void
    {
        $refused = static function (): bool {
            try { saveuser(); } catch (\RuntimeException $error) { return $error->getMessage() === 'Database operation failed.'; }
            return false;
        };
        self::putBack(static function () use ($refused): void {
            // The account's own row is refused before the copy is reached.
            self::holding('<p>A page</p>');
            $GLOBALS['session']['user']['gold'] = 'no number';
            self::assertTrue($refused());
            self::assertArrayNotHasKey('output', $GLOBALS['session']);
            // The copy itself is refused: this connection's own table of that name has no room for it.
            db_query('CREATE TEMPORARY TABLE accounts_output (acctid INT UNSIGNED PRIMARY KEY, output VARCHAR(5) NOT NULL)');
            try {
                self::holding('<p>A page</p>');
                self::assertTrue($refused());
                self::assertArrayNotHasKey('output', $GLOBALS['session']);
            } finally { db_query('DROP TEMPORARY TABLE accounts_output'); }
        });
    }
}
