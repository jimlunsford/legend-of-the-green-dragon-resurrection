<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The talk's small rules (maintenance task 55; docs/UI-DESIGN-SPEC.md, "Commentary"): how old a comment is, in one number
 * (resurrection_ago(), lib/datetime.php); in which place of a list the line between new and old stands
 * (resurrection_comment_since(), lib/commentary.php); the words over the box (resurrection_talk_label()); and, since maintenance
 * task 89, that a long run in the talk is broken between letters and that a drunk's *hic* stands between them; and the chat's own
 * rows, which Moderation's lists still have, byte for byte (maintenance task 39's, here since task 101). The pages that
 * show them are played in tests/tooling/test_talk_http.py.
 *
 * It reads and writes the translations of the installed test database FreshInstallTest leaves, so its name sorts after
 * FreshInstallTest's; what it writes there is removed.
 */
final class TalkTest extends TestCase
{
    /** What the page's helpers keep in globals: empty for each test, and put back after it. */
    private const array GLOBALS = ['output' => '', 'nestedtags' => [], 'block_new_output' => false, 'translation_namespace' => 'commentary', 'translation_namespace_stack' => [], 'translation_table' => [],
        'translatorbuttons' => [], 'seentlbuttons' => [], 'modulehook_queries' => [], 'module_preload' => [], 'module_settings' => [], 'module_prefs' => [], 'injected_modules' => [0 => [], 1 => []],
        'blocked_modules' => [], 'unblocked_modules' => [], 'block_all_modules' => false];
    private const int NOW = 1798000000;

    /** @var array<string, mixed> */
    private array $kept = [];
    /** @var array<string, mixed> */
    private array $sessionKept = [];

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'datetime', 'modules', 'holiday_texts', 'output', 'sanitize', 'translator', 'commentary'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function setUp(): void
    {
        foreach ([...array_keys(self::GLOBALS), 'session', 'settings'] as $name) {
            if (array_key_exists($name, $GLOBALS)) $this->kept[$name] = $GLOBALS[$name];
        }
        $this->sessionKept = $_SESSION ?? [];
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
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['acctid' => 7, 'superuser' => 0, 'prefs' => []]];
        $_SESSION = [];
        translator_setup();
    }

    protected function tearDown(): void
    {
        db_query("DELETE FROM translations WHERE author='TalkTest'");
        foreach ([...array_keys(self::GLOBALS), 'session', 'settings'] as $name) {
            if (array_key_exists($name, $this->kept)) $GLOBALS[$name] = $this->kept[$name];
            else unset($GLOBALS[$name]);
        }
        $_SESSION = $this->sessionKept;
    }

    private static function translate(string $uri, string $in, string $out): void
    {
        db_query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,'TalkTest','1')", true, [LANGUAGE, $uri, $in, $out]);
        $GLOBALS['translation_table'] = [];
    }

    /** Whole minutes, hours or days, rounded down, at each side of every edge; under a minute and ahead of the clock, no number. */
    public function testAnAgeIsOneNumberRoundedDown(): void
    {
        $minute = 60; $hour = 3600; $day = 86400;
        foreach ([[0, 'just now'], [1, 'just now'], [59, 'just now'], [60, '1m'], [119, '1m'], [120, '2m'], [9 * $minute + 59, '9m'], [59 * $minute, '59m'], [$hour - 1, '59m'],
                     [$hour, '1h'], [$hour + 35 * $minute, '1h'], [2 * $hour - 1, '1h'], [23 * $hour, '23h'], [$day - 1, '23h'], [24 * $hour, '1d'], [2 * $day - 1, '1d'],
                     [3 * $day, '3d'], [3 * $day + 23 * $hour, '3d'], [400 * $day, '400d'], [-1, 'just now'], [-59, 'just now'], [-60, 'just now'], [-3 * $day, 'just now']] as [$seconds, $says]) {
            self::assertSame($says, resurrection_ago(self::NOW - $seconds, self::NOW), $seconds . ' seconds');
        }
        // With no time given it is the clock's.
        self::assertSame('2h', resurrection_ago(time() - 2 * $hour - 1800));
    }

    /** The letters are the ones reltime() asks for, so that one translation serves both; the words come back for the script. */
    public function testTheLettersAreReltimesAndATranslationIsFound(): void
    {
        self::assertSame('just now', resurrection_ago(self::NOW, self::NOW, $words));
        self::assertSame(['now' => 'just now', 'm' => 'm', 'h' => 'h', 'd' => 'd'], $words);
        foreach (['m' => ' Min.', 'h' => ' Std.', 'd' => ' T.', 'just now' => 'gerade eben'] as $in => $out) self::translate('datetime', $in, $out);
        self::assertSame(['gerade eben', '9 Min.', '1 Std.', '3 T.'], array_map(static fn (int $seconds): string => resurrection_ago(self::NOW - $seconds, self::NOW), [5, 560, 3700, 270000]));
        resurrection_ago(self::NOW, self::NOW, $words);
        self::assertSame(['now' => 'gerade eben', 'm' => ' Min.', 'h' => ' Std.', 'd' => ' T.'], $words);
        self::assertSame('3 T.3 Std.', reltime(time() - 270600), 'reltime() is as it was');
        // The page's own namespace has no say in it.
        self::translate('commentary', 'm', 'wrong');
        self::assertSame('1 Min.', resurrection_ago(self::NOW - 60, self::NOW));
    }

    /**
     * The line stands over the first comment after the player's last page, if that one is not theirs and stands after their
     * own last one. Each list is who spoke (7 is the player, 0 the game) and how long after that page; the answer is a place.
     */
    public function testWhereTheLineStands(): void
    {
        $page = strtotime('2026-12-24 12:00:00');
        $lists = [
            'nobody' => [[], null],
            'nothing new' => [[[3, -60], [4, -1]], null],
            'one second after' => [[[3, 0], [4, 1]], 1],
            'the same second is not after' => [[[3, 0]], null],
            'everything new' => [[[3, 5], [4, 6]], 0],
            'over the first new one, not the others' => [[[3, -60], [4, 60], [5, 61], [3, 62]], 1],
            'under the player\'s own last one' => [[[3, -60], [4, 60], [7, 61], [5, 62], [4, 63]], 3],
            'the player spoke last' => [[[3, -60], [4, 60], [7, 61]], null],
            'only the player spoke' => [[[7, 60], [7, 61]], null],
            'the player\'s own old one is over it too' => [[[4, -90], [7, -60], [3, -30], [5, 60]], 3],
            'what is old stays old after the player\'s last' => [[[7, -60], [3, -30]], null],
            'a game master\'s line is nobody\'s own' => [[[7, 60], [0, 61]], 1],
        ];
        foreach ($lists as $what => [$list, $place]) {
            $_SESSION['last_visit'] = date('Y-m-d H:i:s', $page);
            $rows = array_map(static fn (array $row): array => ['author' => (string)$row[0], 'postdate' => date('Y-m-d H:i:s', $page + $row[1]), 'comment' => 'x'], $list);
            self::assertSame($place, resurrection_comment_since($rows), $what);
        }
        // Without the time of that page there is no line: a visitor, or a player whose sign-in kept none.
        $rows = [['author' => '3', 'postdate' => '2026-12-24 13:00:00']];
        self::assertSame(0, resurrection_comment_since($rows));
        $GLOBALS['session']['loggedin'] = false;
        self::assertNull(resurrection_comment_since($rows));
        $GLOBALS['session']['loggedin'] = true;
        unset($_SESSION['last_visit']);
        self::assertNull(resurrection_comment_since($rows));
    }

    /** Letters of every kind, each one a reader sees as one: an accent of its own, a flag, a family, a tone, a keycap. */
    private const array LETTERS = ['é', 'ß', 'Ж', '龍', 'ท', 'こ', '🐉', '🎉', "e\u{301}", "\u{1F469}\u{200D}\u{1F469}\u{200D}\u{1F467}", "\u{1F1E9}\u{1F1EA}", "\u{1F44B}\u{1F3FD}", "1\u{FE0F}\u{20E3}", '🏴‍☠️'];

    /** @return list<string> a line's letters, one a reader sees each, and a color mark with its letter as one */
    private static function letters(string $line): array
    {
        preg_match_all(\Resurrection\Security\MailContent::LETTER, $line, $found);
        $letters = [];
        for ($n = 0; $n < count($found[0]); $n++) $letters[] = $found[0][$n] === '`' && isset($found[0][$n + 1]) ? '`' . $found[0][++$n] : $found[0][$n];
        return $letters;
    }

    public function testALongRunInTheTalkIsBrokenBetweenLetters(): void
    {
        // Up to 45 in a row stand as they were said, whatever the letters; the next one has a space before it.
        foreach ([...self::LETTERS, 'x', '!'] as $letter) {
            foreach ([1, 12, 30, 45] as $many) self::assertSame(str_repeat($letter, $many), resurrection_comment_broken(str_repeat($letter, $many)), "$many of $letter");
            self::assertSame(str_repeat($letter, 45) . ' ' . $letter, resurrection_comment_broken(str_repeat($letter, 46)), $letter);
            self::assertSame(str_repeat($letter, 45) . ' ' . str_repeat($letter, 46) . ' ' . str_repeat($letter, 3), resurrection_comment_broken(str_repeat($letter, 94)), $letter);
            // A space of the player's own begins a new run.
            $own = str_repeat($letter, 40) . ' ' . str_repeat($letter, 40);
            self::assertSame($own, resurrection_comment_broken($own), $letter);
        }
        // A color mark is never parted from its letter, wherever in the run it stands; both count.
        foreach (['`4', '`é', '``', "`\u{1F1E9}\u{1F1EA}"] as $mark) {
            for ($before = 38; $before <= 48; $before++) {
                $line = str_repeat('x', $before) . $mark . str_repeat('y', 9);
                $broken = resurrection_comment_broken($line);
                self::assertSame($line, str_replace(' ', '', $broken));
                self::assertContains($mark, self::letters($broken), "$mark after $before");
                self::assertSame(1, substr_count($broken, ' '), "$mark after $before");
            }
        }
        // Any line, in lines of letters of every kind: only spaces are added, each between two letters, and no run is longer.
        mt_srand(89);
        $kinds = [...self::LETTERS, ...str_split('abcdefgh ,.!:/'), '`4', '`0', '``', '`é', '`'];
        for ($n = 0; $n < 400; $n++) {
            $line = '';
            for ($many = mt_rand(1, 180); $many > 0; $many--) $line .= $kinds[mt_rand(0, count($kinds) - (mt_rand(0, 1) ? 1 : 6))];
            $broken = resurrection_comment_broken($line);
            self::assertTrue(mb_check_encoding($broken, 'UTF-8'));
            $spaces = static fn (string $letter): bool => trim($letter) !== '';
            self::assertSame(array_values(array_filter(self::letters($line), $spaces)), array_values(array_filter(self::letters($broken), $spaces)), $line);
            foreach (preg_split('/\s+/', $broken) as $run) self::assertLessThanOrEqual(47, array_sum(array_map(static fn (string $letter): int => strlen($letter) > 1 && $letter[0] === '`' ? 2 : 1, self::letters($run))), $run);
        }
        // English, with no color in it, is broken where 1.1.2 broke it.
        for ($n = 0; $n < 400; $n++) {
            $line = '';
            for ($many = mt_rand(1, 200); $many > 0; $many--) $line .= mt_rand(0, 60) === 0 ? ' ' : chr(mt_rand(33, 95));
            self::assertSame(preg_replace("'([^[:space:]]{45,45})([^[:space:]])'", '\\1 \\2', $line), resurrection_comment_broken($line), $line);
        }
        // What is no text at all is left to what refuses it.
        self::assertSame("a\xC3", resurrection_comment_broken("a\xC3"));
        self::assertSame('', resurrection_comment_broken(''));
    }

    public function testADrunksHicStandsBetweenLetters(): void
    {
        require_once 'lib/e_rand.php';
        require_once 'modules/drinks/drunkenize.php';
        $GLOBALS['mostrecentmodule'] = 'drinks';
        $GLOBALS['module_prefs'][7]['drinks'] = [];
        // 1.1.2's own function, under another name, for the lines it never parted a letter of.
        $historical = (string)shell_exec('git -C ' . escapeshellarg(dirname(__DIR__, 2)) . ' show historical-source-1.1.2:modules/drinks/drunkenize.php');
        self::assertStringContainsString('function drinks_drunkenize($commentary,$level){', $historical);
        if (!function_exists('talk_test_drunkenize')) eval('?>' . str_replace('function drinks_drunkenize(', 'function talk_test_drunkenize(', $historical));
        $lines = ['Where is my mug, landlord?', 'I SEE two of you!', '12 34 !? ...', ':) :) :)', "Isn't it so", str_repeat('ale ', 40)];
        foreach ($lines as $line) {
            for ($seed = 1; $seed <= 25; $seed++) {
                foreach ([5, 60, 99] as $level) {
                    mt_srand($seed * 1000 + $level);
                    $was = talk_test_drunkenize($line, $level);
                    mt_srand($seed * 1000 + $level);
                    self::assertSame($was, drinks_drunkenize($line, $level), "$line $seed $level");
                }
            }
        }
        // In every other line each letter of more than one byte, and each color mark with its letter, stands as it was, in its order.
        $whole = static fn (string $line): array => array_values(array_filter(self::letters($line), static fn (string $letter): bool => strlen($letter) > 1));
        foreach (['Où est ma bière?', 'Меня зовут Иван', '龍が飛ぶ', '🐉🐉🐉🐉🐉🐉', "\u{1F469}\u{200D}\u{1F469}\u{200D}\u{1F467} hello \u{1F1E9}\u{1F1EA}", "cafe\u{301} e\u{301}e\u{301}", '`4Red `eale`0 for `%all`0', '``', '`é`é`é', implode('', self::LETTERS)] as $line) {
            for ($seed = 1; $seed <= 60; $seed++) {
                mt_srand($seed);
                $said = drinks_drunkenize($line, 99);
                self::assertTrue(mb_check_encoding($said, 'UTF-8'), $line);
                self::assertSame($whole($line), $whole((string)preg_replace('/\*hic(?:\*hic)*\*/', '', $said)), "$line $seed: $said");
                self::assertNotSame($line, $said);
            }
        }
    }

    /** A line of talk the game adds to is cut to the 280 letters that are kept (maintenance task 96; 200 until then), or to as many as are asked for. */
    public function testALineOfTalkTheGameAddsToIsCutToThe280LettersThatAreKept(): void
    {
        foreach ([...self::LETTERS, 'x', '`4', '``', '`é'] as $letter) {
            $fit = intdiv(280, mb_strlen($letter, 'UTF-8'));
            foreach ([$fit - 1, $fit] as $many) self::assertSame(str_repeat($letter, $many), resurrection_comment_kept(str_repeat($letter, $many)), "$many of $letter");
            foreach ([1, 2, 60] as $more) self::assertSame(str_repeat($letter, $fit), resurrection_comment_kept(str_repeat($letter, $fit + $more)), "$more over of $letter");
        }
        mt_srand(892);
        $kinds = [...self::LETTERS, ...str_split('abcdefgh ,.!:/'), '`4', '`0', '``', '`é'];
        for ($n = 0; $n < 400; $n++) {
            $line = '';
            for ($many = mt_rand(130, 360); $many > 0; $many--) $line .= $kinds[mt_rand(0, count($kinds) - 1)];
            $kept = resurrection_comment_kept($line);
            [$all, $those] = [self::letters($line), self::letters($kept)];
            self::assertSame(array_slice($all, 0, count($those)), $those, $line);
            self::assertLessThanOrEqual(280, mb_strlen($kept, 'UTF-8'), $line);
            // As much as fits.
            if ($kept !== $line) self::assertGreaterThan(280, mb_strlen($kept . $all[count($those)], 'UTF-8'), $line);
        }
        self::assertSame('', resurrection_comment_kept(''));
        self::assertSame('abc', resurrection_comment_kept('abcd', 3));
    }

    /**
     * The words over the box are plain, found under the marks 1.1.2 kept them with; a color a page or a translation gives them
     * stays; over the line that says there is no box they label nothing.
     */
    public function testTheWordsOverTheBox(): void
    {
        $shows = static function (string $words, bool $box): string {
            $GLOBALS['output'] = '';
            output_notl('`4An open color, ');
            resurrection_talk_label($words, $box);
            return (string)preg_replace('/\s+/', ' ', trim($GLOBALS['output']));
        };
        $before = "<span class='colDkRed'>An open color, </span> ";
        self::assertSame($before . "<label for='inputinsertcommentary'> Whisper here </label>", $shows('Whisper here', true));
        self::assertSame($before . "<p class='rz-talk-label'> Whisper here </p>", $shows('Whisper here', false));
        self::assertSame($before . "<label for='inputinsertcommentary'> Say it <span class='colLtMagenta'>&lt;loud&gt;</span> 100% </label>", $shows('Say it `%<loud>`0 100%', true));
        self::translate('commentary', '`n`@Whisper here`n', '`n`@Hier `&leise`0 sprechen`n');
        self::assertSame($before . "<label for='inputinsertcommentary'> Hier <span class='colLtWhite'>leise</span> sprechen </label>", $shows('Whisper here', true));
    }

    public function testAnAddressInALineIsNoLink(): void
    {
        // What a player types is text, an address too: nothing of it is a link, in no kind of line (The Crier's Board's tests held it until maintenance task 101).
        $base = ['commentid' => '9', 'section' => 'village', 'author' => '424242', 'acctid' => '424242', 'name' => 'Joe https://name.example', 'clanrank' => '0', 'clanshort' => null, 'race' => 'Human', 'postdate' => '2026-11-30 10:00:00'];
        $address = 'https://example.com/?a=1&b=2 www.example.com me@example.com <a href="https://example.com">here</a> [x](https://example.com)';
        foreach ([$address, ':' . $address, ':`3says, "`#' . $address . '`3"'] as $line) {
            $row = resurrection_comment_row(['comment' => $line] + $base, false, false);
            self::assertStringNotContainsString('<a', $row['html'], $line);
            self::assertStringContainsString($address, html_entity_decode(strip_tags(str_replace('<wbr>', '', $row['html']))), $line);
            self::assertStringNotContainsString('href="https', $row['html'], $line);
        }
    }

    public function testTheChatsRowsAreByteForByteUnchanged(): void
    {
        // Of each kind of line, with a link to the author's page, without one, and as the message "X" has it, in both kinds of time. Since these hashes were made (maintenance task 39) the portraits' addresses
        // have a version, a name's link doesn't say where it came from (task 98), and the ban reason's clan tag is plain text (task 99): each is read back as it was, and nothing else.
        $rows = self::chatRows();
        $plain = 'assets\/portraits\/race\/human.svg';
        $versioned = $plain . '?v=' . substr((string)hash_file('sha256', 'assets/portraits/race/human.svg'), 0, 12);
        self::assertGreaterThan(0, substr_count($rows, $versioned));
        self::assertSame(substr_count($rows, $plain), substr_count($rows, $versioned), 'every portrait address carries its version');
        self::assertSame([], preg_grep('/\A(?:424242|0)\z/', preg_match_all('/bio\.php\?char=([^\'"]*)/', $rows, $links) > 0 ? $links[1] : ['none'], PREG_GREP_INVERT), 'whose page it is, and nothing else');
        $rows = (string)preg_replace('/bio\.php\?char=(424242(?=[\'"])|0(?="))/', 'bio.php?char=$1&ret=village.php%3Fc%3D4', $rows);
        $rows = str_replace('bio.php?char=0&ret', 'bio.php?char=&ret', $rows);
        $rows = str_replace('"ban":"`&`$<`2<s>&`$> `&', '"ban":"`&`$&lt;`2<s>&`$&gt; `&', $rows, $tags);
        self::assertSame(6, $tags, 'the clan member\'s line, three ways in two kinds of time');
        self::assertSame('8a8b85f3e35cfe67e976164c85722938fb5efc087d737cb48c53691d57ed9062', hash('sha256', str_replace($versioned, $plain, $rows)));
        $kept = array_map(static fn (array $row): array => [$row['class'], $row['link'], $row['ban']], json_decode($rows, true, 512, JSON_THROW_ON_ERROR));
        self::assertSame('842b3f5737c20fb65a369453742f9bd9ccb1ca3b779e09fe4faa8eda78fd8bd3', hash('sha256', json_encode($kept, JSON_THROW_ON_ERROR)), 'the class, the link and the ban reason');
    }

    /** The rows testTheChatsRowsAreByteForByteUnchanged() hashes, as one JSON text. */
    private static function chatRows(): string
    {
        $base = ['commentid' => '9', 'section' => 'village', 'author' => '424242', 'acctid' => '424242', 'name' => '`2Joe <b>&amp;</b>', 'clanrank' => '0', 'clanshort' => null,
            'race' => 'Human', 'postdate' => '2026-11-30 10:00:00'];
        $rows = [];
        foreach (['Hello "there" & <b>you</b> `b`#x', ':waves', '::bows <i>', '/me nods', '`3:shouts', ":`3whispers, \"`#psst <b>`3\"", '/game The dragon stirs.'] as $comment) {
            $rows[] = ['comment' => $comment] + $base;
        }
        $rows[] = ['comment' => '/game The dragon stirs.', 'name' => '', 'author' => '0', 'acctid' => null] + $base;
        $rows[] = ['comment' => 'Clan talk', 'clanrank' => '31', 'clanshort' => '<s>&'] + $base;
        $rows[] = ['comment' => 'New one', 'postdate' => '2026-12-02 10:00:00'] + $base;
        $rows[] = ['comment' => 'Unknown race', 'race' => 'Goblin'] + $base;
        $out = [];
        foreach ([0, 1] as $timestamp) {
            $GLOBALS['session']['user']['prefs'] = ['timestamp' => $timestamp, 'timeoffset' => 0, 'timeformat' => '[m/d h:ia]'];
            foreach ($rows as $row) {
                foreach ([[true, false], [false, false], [true, true]] as [$linkbios, $moderation]) $out[] = resurrection_comment_row($row, $linkbios, $moderation);
            }
        }
        return (string)json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
