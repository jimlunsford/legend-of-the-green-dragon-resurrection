<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private const array STATE = ['session', 'settings', 'output', 'translation_table', 'translation_namespace', 'translation_namespace_stack', 'translation_is_enabled', 'seentlbuttons', 'translatorbuttons',
        'translatorwords', 'translatorloose', 'translatorfinished'];

    /** @var array<string, mixed> */
    private array $kept = [];
    /** @var list<int> */
    private array $made = [];

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            db_query('DELETE FROM accounts WHERE acctid IN (?,?,?,?)', true, array_pad($this->made, 4, 0));
            db_query("DELETE FROM translations WHERE author='TranslatorTest'");
            db_query("DELETE FROM untranslated WHERE intext LIKE 'TranslatorTest%'");
        }
        foreach ($this->kept as $name => $value) $GLOBALS[$name] = $value;
        $this->kept = $this->made = [];
        parent::tearDown();
    }

    /** A page being made, with the T's on or off, whose parts of the game hold these translations. */
    private function page(array $tables, bool $links = false): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/settings.php';
        require_once 'lib/output.php';
        require_once 'lib/sanitize.php';
        require_once 'lib/translator.php';
        if (!defined('LANGUAGE')) define('LANGUAGE', 'en');
        foreach (self::STATE as $name) $this->kept[$name] ??= $GLOBALS[$name] ?? null;
        foreach (['translation_namespace_stack', 'seentlbuttons', 'translatorbuttons', 'translatorwords', 'translatorloose', 'translatorfinished'] as $name) $GLOBALS[$name] = [];
        $GLOBALS['session'] = ['user' => ['superuser' => $links ? SU_IS_TRANSLATOR : 0], 'translator_links' => $links];
        $GLOBALS['settings'] = ['enabletranslation' => '1', 'collecttexts' => '0', 'cachetranslations' => '0', 'defaultlanguage' => 'en'];
        [$GLOBALS['output'], $GLOBALS['translation_table'], $GLOBALS['translation_namespace'], $GLOBALS['translation_is_enabled']] = ['', $tables, 'refusal', true];
    }

    /**
     * A message is translated once (maintenance task 91): what was made with values, and what a translation was found for, is shown as it is; anything else is looked
     * up where it is shown, as ever, a value that a format of marks alone gave back among it.
     */
    public function testAFinishedMessageIsNotLookedUpAgain(): void
    {
        $limit = 'You can post %s in %s.';
        $tables = ['refusal' => ['Fini.' => 'Wrong', 'Encore 4 en 5.' => 'Wrong', 'You can post 4 in 5.' => 'Wrong', 'Plain.' => 'Simple.', 'Breathe.' => 'Respirez.'], 'mail' => ['Done.' => 'Fini.'], 'talk' => []];
        $this->page($tables);
        self::assertSame('Fini.', resurrection_translator_message((string)translate('Done.', 'mail')));
        self::assertSame('You can post 4 in 5.', resurrection_translator_message((string)sprintf_translate(true, 'talk', $limit, 4, 5)));
        self::assertSame('Simple.', resurrection_translator_message('Plain.'));
        self::assertSame('Simple.', resurrection_translator_message((string)sprintf_translate('%s', 'Plain.')), 'marks alone make nothing');
        self::assertSame('Simple.', resurrection_translator_message((string)sprintf_translate(true, 'talk', 'Plain.')), 'one without values is a text still');
        // Several in one: each its own way, and the whole not again.
        $GLOBALS['translation_table']['refusal']['Respirez.`n`nYou can post 4 in 5.'] = 'Wrong';
        $whole = resurrection_translator_together(['Breathe.', 'You can post 4 in 5.'], '`n`n');
        self::assertSame('Respirez.`n`nYou can post 4 in 5.', $whole);
        self::assertSame($whole, resurrection_translator_message($whole));
    }

    /** With the T's on, a refusal's page, which drops what stood before it, has the T's of what its message was made of, and none for the message. */
    public function testAFinishedMessageHasTheTsOfItsParts(): void
    {
        $this->page(['refusal' => [], 'talk' => [], 'datetime' => []], true);
        $time = (string)sprintf_translate(true, 'datetime', '%s seconds', 5);
        $message = (string)sprintf_translate(true, 'talk', 'You can post %s in %s.', 4, $time);
        $message = resurrection_translator_together(['Breathe.', $message]);
        resurrection_translator_forget();
        self::assertSame('Breathe. You can post 4 in 5 seconds.', resurrection_translator_message($message));
        self::assertEqualsCanonicalizing(['Breathe.', 'You can post %s in %s.', '%s seconds'], array_values($GLOBALS['translatorloose']));
        self::assertStringNotContainsString('5', rawurldecode(implode('', array_keys($GLOBALS['translatorloose']))));
    }

    /**
     * Each reader's letter is in their own language, whoever was written to before and whatever the page had loaded, and the page has its own back, also when
     * something throws. What a letter's language lacks waits in that language, never in the page's and never in English (maintenance task 91).
     */
    public function testALetterIsInItsReadersLanguageAndThePageKeepsItsOwn(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        [$GLOBALS['DB_PREFIX'], $GLOBALS['DB_USEDATACACHE'], $GLOBALS['DB_DATACACHEPATH']] = ['', 0, ''];
        require_once 'lib/dbwrapper_pdo.php';
        require_once 'lib/settings.php';
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        // The page is a Spanish one that has used the mail's texts already.
        $spanish = ['mail' => ['TranslatorTest %s' => 'Hola %s', 'TranslatorTest own' => 'Propio'], 'refusal' => ['TranslatorTest here' => 'Aqui']];
        $this->page($spanish);
        $GLOBALS['settings']['collecttexts'] = '1';
        foreach (['fr' => 'Bonjour %s', 'de' => 'Hallo %s'] as $language => $words) {
            db_query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,'mail','TranslatorTest %s',?,'TranslatorTest','1')", true, [$language, $words]);
        }
        $reader = function (string $login, string $prefs): int {
            db_query('DELETE FROM accounts WHERE login=?', true, [$login]);
            db_query("INSERT INTO accounts (login,name,password,prefs,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,donationconfig,laston,lasthit,lastmotd,regdate) VALUES (?,?,'',?,'','','','','','','',NOW(),NOW(),NOW(),NOW())", true, [$login, $login, $prefs]);
            return $this->made[] = (int)db_insert_id();
        };
        $of = static fn (string $code): string => serialize(['language' => $code]);
        [$french, $german, $english, $broken] = [$reader('TransFrench', $of('fr')), $reader('TransGerman', $of('de')), $reader('TransEnglish', $of('en')), $reader('TransBroken', 'no preferences')];
        $letter = ['TranslatorTest %s', 'x'];
        self::assertSame('Hola x', translate_mail($letter));
        foreach ([[$french, 'Bonjour x'], [$german, 'Hallo x'], [$english, 'TranslatorTest x'], [$french, 'Bonjour x'], [0, 'Hola x']] as [$to, $words]) self::assertSame($words, translate_mail($letter, $to));
        self::assertSame(['Propio', 'Aqui'], [translate('TranslatorTest own', 'mail'), translate('TranslatorTest here')]);
        self::assertSame($spanish, $GLOBALS['translation_table']);
        self::assertSame([], db_query("SELECT language FROM untranslated WHERE intext LIKE 'TranslatorTest%'"), 'English is written in, and the others have it');
        // What a language lacks waits in it.
        foreach ([$french, $german, $english] as $to) translate_mail('TranslatorTest lacks', $to);
        self::assertSame([['language' => 'de', 'namespace' => 'mail'], ['language' => 'fr', 'namespace' => 'mail']], db_query("SELECT language,namespace FROM untranslated WHERE intext='TranslatorTest lacks' ORDER BY language"));
        // A reader whose preferences can't be read.
        try { translate_mail($letter, $broken); self::fail('No letter can be made.'); }
        catch (\DomainException) { self::assertSame([$spanish, 'refusal', false], [$GLOBALS['translation_table'], $GLOBALS['translation_namespace'], isset($GLOBALS['session']['tlanguage'])]); }
    }

    public function testTranslatorButtonsTolerateAnEmptiedSession(): void
    {
        require_once 'lib/constants.php';
        require_once 'lib/translator.php';
        $saved = [$GLOBALS['session'] ?? null, $GLOBALS['translation_is_enabled'] ?? null, $GLOBALS['seentlbuttons'] ?? null, $GLOBALS['translatorbuttons'] ?? null];
        try {
            $GLOBALS['translation_is_enabled'] = true;
            $GLOBALS['translatorbuttons'] = [];
            $text = '`n`4You fall under a ban currently in place on this website:`n';
            // checkban empties the session before it translates the ban message.
            foreach ([[], ['user' => []], ['user' => ['superuser' => 0]]] as $session) {
                $GLOBALS['session'] = $session;
                self::assertFalse(tlbutton_push($text, false, 'ban'));
                self::assertSame('', tlbutton_pop());
                self::assertSame('', tlbutton_clear());
            }
            // Maintenance task 17: a translator gets no button until the T links are turned on for the session
            // (lib/translator_switch.php), and still gets it once they are.
            $GLOBALS['session'] = ['user' => ['superuser' => SU_IS_TRANSLATOR]];
            $GLOBALS['seentlbuttons'] = ['ban' => [$text => true]];
            self::assertFalse(tlbutton_push($text, false, 'ban'));
            self::assertSame('', tlbutton_clear());
            $GLOBALS['session']['translator_links'] = true;
            self::assertTrue(tlbutton_push($text, false, 'ban'));
            self::assertSame('', tlbutton_clear());
            self::assertSame([], $GLOBALS['translatorbuttons']);
        } finally {
            [$GLOBALS['session'], $GLOBALS['translation_is_enabled'], $GLOBALS['seentlbuttons'], $GLOBALS['translatorbuttons']] = $saved;
        }
    }
}
