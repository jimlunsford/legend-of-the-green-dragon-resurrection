<?php
declare(strict_types=1);

namespace Resurrection\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Resurrection\Compatibility\LegacySprintf;

/**
 * The marks in a translation (maintenance task 82b; resurrection_text_marks(), lib/translation_pages.php): one that asks for more values than its text has is
 * refused, since the game shows nothing where the text stood. What a text and its translation ask for is what the game's own reader of formats says, so each
 * case here is also formatted as the game formats it, by output_notl() or by sprintf_translate().
 */
final class TranslationMarksTest extends TestCase
{
    protected function setUp(): void {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        ob_start();
        require_once 'lib/dbwrapper_pdo.php';
        ob_end_clean();
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        // lib/errorhandling.php takes PHPUnit's error handler; it is put back.
        $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'http', 'arrayutil', 'pageparts', 'template', 'holiday_texts', 'translation_pages'] as $library) require_once 'lib/' . $library . '.php';
        if ($installs) restore_error_handler();
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        loadsettings();
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['prefs' => [], 'loggedin' => true, 'superuser' => SU_IS_TRANSLATOR, 'acctid' => 0], 'allowednavs' => [], 'debug' => ''];
        $GLOBALS['translation_namespace_stack'] = [];
        $GLOBALS['translation_namespace'] = 'untranslated';
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = 'untranslated.php';
        translator_setup();
    }

    protected function tearDown(): void { $GLOBALS['settings'] = null; }

    /** @return array<string, array{string, string, ?array{int, int}}> the text, its translation, and how many marks each has where it is refused */
    public static function translations(): array {
        return [
            'as many' => ['You have %s gold.', 'Vous avez %s pièces.', null],
            'fewer' => ['You have %s gold and %s gems.', 'Vous avez %s pièces.', null],
            'none' => ['You have %s gold.', 'Vous avez de l\'or.', null],
            'one more' => ['Du %s.', 'Du %s %s.', [1, 2]],
            'three for one' => ['You %s.', '%s %d %s', [1, 3]],
            'two for three' => ['%s, %s', '%s, %s, %s', [2, 3]],
            'another order' => ['%s gives %s a sword.', '%2$s bekommt von %1$s ein Schwert.', null],
            'the second alone' => ['%s gives %s a sword.', '%2$s bekommt ein Schwert.', null],
            'a number past the last' => ['%s gives %s a sword.', '%3$s bekommt ein Schwert.', [2, 3]],
            'a number far past the last' => ['You %s.', '%250$s', [1, 250]],
            'the text has numbers' => ['%2$s and %1$s', '%s und %s', null],
            'the text has numbers, one more' => ['%2$s and %1$s', '%s und %s und %s', [2, 3]],
            'the text has a high number' => ['%3$s alone', '%s, %s, %s', null],
            'a percent sign of its own, doubled' => ['You are %s.', '100%% %s', null],
            'a percent sign of its own, alone at the end' => ['You are %s.', '%s, 100%', [1, 2]],
            'a percent sign before a letter' => ['You are %s.', '%s, 100% sicher', [1, 2]],
            'the text has one doubled' => ['%s takes 5%% of it.', '%s nimmt 5%% davon.', null],
            'the text has one doubled, the translation not' => ['%s takes 5%% of it.', '%s nimmt 5% davon.', [1, 2]],
            'a precision' => ['%s of %s', '%.2f von %05d', null],
            'a precision and one more' => ['%s', '%.2f von %05d', [1, 2]],
            'the color' => ['`%You`0 have %s gold.', '`%Vous`0 avez %s pièces.', null],
            'the color in the translation alone' => ['You have %s gold.', '`%Vous`0 avez %s pièces.', null],
            'the color and one more' => ['`%You`0 have %s gold.', '`%Vous`0 avez %s pièces, %s.', [1, 2]],
            'the color, doubled in the text' => ['`%%You`0 have %s gold.', '`%%Vous`0 avez %s pièces.', null],
            'the color, doubled in both, and one more' => ['`%%You`0 have %s gold.', '`%%Vous`0 avez %s pièces, %s.', [1, 2]],
            'the color, doubled in the text alone' => ['`%%You`0 have %s gold.', '`%Du hast %s Gold.', [1, 2]],
            'the text has no mark' => ['The inn', 'L\'auberge %s %s', null],
            'the text has a percent sign and no mark' => ['Get 100% off!', '100% de remise, %s', null],
            'the text has a doubled percent sign and no mark' => ['Get 100%% off', '100% de remise', null],
            'the text has only the color' => ['`%Pink`0', '`%Rose %s`0', null],
            'the text has only the color, doubled' => ['`%%Pink`0', '`%Rose %s`0', null],
            'many' => [str_repeat('%s ', 40), str_repeat('%s ', 41), [40, 41]],
        ];
    }

    #[DataProvider('translations')]
    public function testATranslationThatAsksForMoreThanItsTextHasIsRefused(string $text, string $translation, ?array $refused): void {
        $said = resurrection_text_marks($text, $translation);
        if ($refused === null) self::assertSame('', $said);
        else self::assertSame("The text has {$refused[0]} mark" . ($refused[0] === 1 ? '' : 's') . " such as %s, and this asks for {$refused[1]}. Write %% for a % of its own.", $said);
    }

    /** What is let through shows and what is refused would not have, with the values the game gives the text. */
    #[DataProvider('translations')]
    public function testWhatIsRefusedIsWhatTheGameCouldNotShow(string $text, string $translation, ?array $refused): void {
        // A text without a mark is shown as it stands, and so is its translation: the game gives it no values.
        $plain = str_replace(['`%%', '`%', '%%'], ' ', $text);
        if (preg_match('/%(?:\d+\$)?\d*(?:\.\d+)?[a-zA-Z]/', $plain) !== 1) { self::assertNull($refused); return; }
        $as = static fn (string $format): string => str_contains($text, '`%%') ? $format : str_replace('`%', '`%%', $format);
        $count = resurrection_text_values($as($text));
        self::assertIsInt($count);
        $values = array_map(static fn (int $n): string => (string)$n, range(1, $count));
        self::assertNotSame('', trim((string)LegacySprintf::format($as($text), $values)));
        self::assertSame($refused === null, LegacySprintf::rewrite($as($translation), $count) !== null);
        self::assertSame($refused === null, trim((string)LegacySprintf::format($as($translation), $values)) !== '');
    }

    /** @return array<string, array{string, int}> */
    public static function formats(): array {
        return ['none' => ['Plain', 0], 'one' => ['%s', 1], 'two' => ['%s %d', 2], 'doubled' => ['100%%', 0], 'a number' => ['%7$s', 7], 'the same twice' => ['%1$s %1$s', 1], 'a number beside one without' => ['%3$s %s', 3],
            // The mark is dropped, and the value it stood for with it.
            'a letter it has none for' => ['%y', 1]];
    }

    #[DataProvider('formats')]
    public function testHowManyValuesAFormatNeeds(string $format, int $values): void {
        self::assertSame($values, resurrection_text_values($format));
        self::assertNotNull(LegacySprintf::rewrite($format, $values));
        if ($values > 0) self::assertNull(LegacySprintf::rewrite($format, $values - 1));
    }

    /** One that no number of values makes a text the game can show: nothing is said of a translation whose own text is one. */
    public function testAFormatThatCannotBeReadAtAll(): void {
        self::assertNull(resurrection_text_values('%0$s'));
        self::assertSame('', resurrection_text_marks('%0$s and %s', '%s %s %s'));
        self::assertSame("The game can't read a mark in this. Write each as the text has it, and %% for a % of its own.", resurrection_text_marks('%s', '%0$s'));
    }
}
