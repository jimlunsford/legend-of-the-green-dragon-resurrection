<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SettingDescriptor;

/**
 * What Game Settings shows and what a save of it stores (Maintenance task 12; docs/history/maintenance/MAINT12-20261202.md). A setting with no
 * stored row shows the default the game's own code reads it with (resurrection_core_defaults()), not the smallest value
 * its declaration allows; every value a fresh install stores is shown exactly as stored; a save goes on only with the
 * values the operator changed from what the form showed; and the village's and the inn's names hold no more than a stored
 * location. The web side, the staff member's own path through the page, is tests/tooling/test_game_settings_http.py.
 *
 * Its name sorts after FreshInstallTest's, because one test reads the installed database FreshInstallTest leaves.
 */
final class GameSettingsDefaultsTest extends TestCase
{
    /**
     * Where code reads a setting with a default other than the one Game Settings shows, which is then the fresh install's
     * value: setting => the other defaults read (resurrection_core_defaults()'s docblock names each reader).
     */
    private const array DISAGREE = [
        'gameadminemail' => ['postmaster@localhost'],
        'allowclans' => ['0'],
        'barkeep' => ['`)Cedrik'],
        'serverlanguages' => ['en,English,de,Deutsch,fr,Français,dk,Danish,es,Español,it,Italian'],
    ];

    /**
     * The settings no getsetting() call reads with a default of its own: the value read when no row is stored, and where:
     * file => the read, as it stands in that file.
     */
    private const array READ_ELSEWHERE = [
        'serverurl' => ['', ['lib/server_url.php' => "if (!isset(\$settings['serverurl'])) return null;"]],
        'sourceurl' => ['https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection', [
            'lib/source_link.php' => "if (!isset(\$settings['sourceurl'])) return RESURRECTION_SOURCE_URL;"]],
        'update_check' => ['1', ['lib/update_check.php' => "return resurrection_update_check_setting('update_check') !== '0';"]],
        // Maintenance task 19: the sender name, read as stored, or the game's name with no row.
        // (MailSenderNameTest checks that RESURRECTION_MAIL_FROM_NAME is this name.)
        'mailfromname' => ['Legend of the Green Dragon', ['lib/systemmail.php' => "if (!isset(\$settings['mailfromname'])) return RESURRECTION_MAIL_FROM_NAME;"]],
        'signin_fail_pair' => ['5', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signin_fail_address' => ['20', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signin_fail_account' => ['50', ['lib/signin_throttle.php' => "\$defaults = ['signin_fail_pair' => 5, 'signin_fail_address' => 20, 'signin_fail_account' => 50];"]],
        'signup_hourly' => ['5', ['lib/account_mail.php' => "'signup-requester' => ['requester', ['signup'], false, 3600, 5],"]],
        'mailsizelimit' => ['1024', ['lib/player_mail.php' => "\$defaults = ['mailsizelimit'=>'1024','inboxlimit'=>'50','onlyunreadmails'=>'1',"]],
        'onlyunreadmails' => ['1', ['lib/player_mail.php' => "\$defaults = ['mailsizelimit'=>'1024','inboxlimit'=>'50','onlyunreadmails'=>'1',"]],
        'superuseryommessage' => ['Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.',
            ['lib/player_mail.php' => "'superuseryommessage'=>'Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.'];"]],
    ];

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'sanitize', 'translator', 'all_tables', 'game_settings'] as $library) {
            require_once 'lib/' . $library . '.php';
        }
        ob_end_clean();
    }

    protected function tearDown(): void
    {
        $GLOBALS['settings'] = null;
        parent::tearDown();
    }

    /** The core layout and its schema as Game Settings declares them, from the settings given (no database). */
    private static function schema(array $settings = []): array
    {
        $GLOBALS['settings'] = ['daysperday' => '4', 'serverlanguages' => 'en,English'] + $settings;
        return resurrection_game_settings_schema(resurrection_core_layout());
    }

    /**
     * The literal defaults every shipped file reads each setting with: setting => [value, file], and the reads whose
     * default is not a literal: setting => [expression, file].
     * @return array{0: array<string, list<array{0: string, 1: string}>>, 1: array<string, list<array{0: string, 1: string}>>}
     */
    private static function readers(): array
    {
        $root = dirname(__DIR__, 2);
        $skip = ['lib/configuration_descriptors.php', 'lib/game_settings.php', 'lib/installer/installer_default_settings.php', 'lib/installer/installer_sqlstatements.php'];
        $literal = '\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*"|-?[0-9]+(?:\.[0-9]+)?|true|false|[A-Z_][A-Z0-9_]*|\\\\Resurrection\\\\Http\\\\SecurityHeaders::DEFAULT_MODE';
        $found = []; $other = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = substr((string)$file, strlen($root) + 1);
            if (!str_ends_with($path, '.php') || preg_match('#\A(vendor|tests|\.git|docs|scripts)/#', $path) || in_array($path, $skip, true)) continue;
            $source = (string)file_get_contents((string)$file);
            preg_match_all('/getsetting\(\s*([\'"])([A-Za-z0-9_]+)\1\s*,\s*(' . $literal . ')\s*\)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, , $key, $value]) $found[$key][] = [self::literal($value), $path];
            preg_match_all('/getsetting\(\s*([\'"])([A-Za-z0-9_]+)\1\s*,\s*+(?!(?:' . $literal . ')\s*\))([^;]*)/', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, , $key, $value]) $other[$key][] = [$value, $path];
        }
        return [$found, $other];
    }

    /** A literal default as the settings table would store it. */
    private static function literal(string $value): string
    {
        return match (true) {
            $value === 'true' => '1',
            $value === 'false' => '0',
            str_starts_with($value, "'") => str_replace(["\\'", '\\\\'], ["'", '\\'], substr($value, 1, -1)),
            str_starts_with($value, '"') => stripcslashes(substr($value, 1, -1)),
            is_numeric($value) => $value,
            default => (string)constant($value),
        };
    }

    public function testEachSettingWithNoRowShowsTheDefaultTheGameReadsItWith(): void
    {
        $defaults = resurrection_core_defaults();
        $schema = self::schema();
        // Every setting the form can declare has its default here (requirevalidemail only while account mail is on), and
        // the default is a value the form could save.
        $declared = array_keys($schema);
        $declared[] = 'requirevalidemail';
        sort($declared);
        $keys = array_keys($defaults);
        sort($keys);
        self::assertSame($declared, $keys);
        foreach ($schema as $key => $descriptor) {
            self::assertSame($defaults[$key], $descriptor['default'], $key);
            self::assertNull(resurrection_game_settings_problem($descriptor, $defaults[$key]), $key);
        }
        // The declaration alone gives the smallest allowed number or No, which the form showed for a setting with no row
        // before this task: LOGINTIMEOUT 300 where the game reads 900, the update check off where it reads on.
        $declaredOnly = SettingDescriptor::declare(resurrection_core_layout());
        $sample = ['LOGINTIMEOUT', 'update_check', 'mailsizelimit', 'specialtybonus'];
        self::assertSame(['300', '0', '1', '0'], array_map(static fn (string $key): string => $declaredOnly[$key]['default'], $sample));
        self::assertSame(['900', '1', '1024', '1'], array_map(static fn (string $key): string => $schema[$key]['default'], $sample));

        // Each reader's own default is the one shown, except where readers disagree and the fresh install's value is shown.
        [$found, $other] = self::readers();
        $root = dirname(__DIR__, 2);
        foreach ($defaults as $key => $default) {
            $reads = $found[$key] ?? [];
            if (isset(self::READ_ELSEWHERE[$key])) {
                [$value, $files] = self::READ_ELSEWHERE[$key];
                self::assertSame($value, $default, $key);
                foreach ($files as $file => $read) self::assertStringContainsString($read, (string)file_get_contents($root . '/' . $file), $key . ' in ' . $file);
            } else {
                self::assertNotSame([], $reads, $key . ' is read nowhere with a default');
                self::assertArrayNotHasKey($key, $other, $key . ' is read with a default this test cannot read: ' . json_encode($other[$key] ?? []));
            }
            $values = array_values(array_unique(array_column($reads, 0)));
            $others = array_values(array_diff($values, [$default]));
            self::assertSame(self::DISAGREE[$key] ?? [], $others, $key . ': ' . json_encode($reads));
        }
    }

    public function testASettingWithNoStoredRowShowsTheGamesValueAndASaveLeavesItUnstored(): void
    {
        // LOGINTIMEOUT with no row: the game reads 900 (common.php, getsetting('LOGINTIMEOUT', 900)); the form showed 300.
        $schema = self::schema();
        $stored = ['motditems' => '5', 'turns' => '10', 'instantexp' => '', 'impressum' => "Line one\nLine two", 'defaultlanguage' => 'xx'];
        $shown = resurrection_game_settings_shown($schema, $stored);
        self::assertSame(['900', '1', '1024', '50', '1'], [$shown['LOGINTIMEOUT'], $shown['update_check'], $shown['mailsizelimit'], $shown['inboxlimit'], $shown['specialtybonus']]);
        // A stored value is shown as stored: a yes or no stored empty as No, a choice that is not offered as it is.
        self::assertSame(['0', "Line one\nLine two", 'xx'], [$shown['instantexp'], $shown['impressum'], $shown['defaultlanguage']]);
        self::assertSame('Not a valid choice', resurrection_game_settings_problem($schema['defaultlanguage'], 'xx')[0] ?? null);
        // The form as a browser sends it back (a text box's lines with CR LF), with one change: only that change.
        $sent = $shown;
        $sent['impressum'] = "Line one\r\nLine two";
        $sent['motditems'] = '6';
        self::assertSame(['motditems' => '6'], resurrection_game_settings_submitted($schema, $shown, $sent));
        // Nothing changed: nothing to save.
        self::assertSame([], resurrection_game_settings_submitted($schema, $shown, ['csrf_token' => 'x', 'action_token' => 'y'] + $shown));
        // A choice picked in place of one that is not offered is a change, in the form's order.
        self::assertSame(['turns' => '11', 'defaultlanguage' => 'en'], resurrection_game_settings_submitted($schema, $shown, ['defaultlanguage' => 'en', 'turns' => '11']));
    }

    public function testAValueSentAsTheFormShowedItIsNoChange(): void
    {
        $schema = self::schema();
        $box = $schema['impressum'];
        $line = $schema['loginbanner'];
        $choice = $schema['csp_mode'];
        self::assertTrue(resurrection_game_settings_textbox($box));
        self::assertFalse(resurrection_game_settings_textbox($line));
        foreach (["a\nb", "a\r\nb", "a\rb"] as $stored) {
            self::assertTrue(resurrection_game_settings_same($box, "a\r\nb", $stored), json_encode($stored));
        }
        self::assertFalse(resurrection_game_settings_same($box, "a\r\nc", "a\nb"));
        self::assertFalse(resurrection_game_settings_same($box, "a b", "a\nb"));
        // A one-line field drops line breaks; nothing else is the same.
        self::assertTrue(resurrection_game_settings_same($line, 'ab', "a\nb"));
        self::assertTrue(resurrection_game_settings_same($line, ' x ', ' x '));
        self::assertFalse(resurrection_game_settings_same($line, 'x', ' x '));
        self::assertTrue(resurrection_game_settings_same($choice, 'enforce', 'enforce'));
        self::assertFalse(resurrection_game_settings_same($choice, 'off', 'enforce'));
        // Only the form's settings, sent as text.
        $shown = resurrection_game_settings_shown($schema, []);
        foreach ([[], ['csrf_token' => 'x'], ['charset' => 'UTF-8'], ['permacollect' => '1'], ['turns' => ['10']], [0 => '1']] as $input) {
            try {
                resurrection_game_settings_submitted($schema, $shown, $input);
                self::fail('Accepted ' . json_encode($input));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /** Maintenance task 78: every kind of value is refused with a line to stand beside its box, all of them at once; none is a bare page. */
    public function testASaveIsRefusedWithWhyBesideEach(): void
    {
        $schema = self::schema(['enabletranslation' => '0']);
        $shown = resurrection_game_settings_shown($schema, ['villagename' => 'Degolburg', 'multibasemin' => '2', 'multibasemax' => '3', 'serverurl' => 'https://game.example.org/']);
        $why = static fn (string $key, string $value): ?string => resurrection_game_settings_why($key, $schema[$key], $value);
        $wrong = static fn (array $changes): array => resurrection_game_settings_wrong($schema, $shown, $changes);
        // A bounded number outside its range (Phase 6 task 8), player mail's limits and its age too.
        foreach (['mailsizelimit' => ['1', '65535'], 'inboxlimit' => ['1', '10000'], 'oldmail' => ['1', '3650']] as $key => [$low, $high]) {
            foreach (['0', (string)((int)$high + 1), '', 'many', '1,0'] as $value) self::assertSame("Use a whole number from $low to $high, with no commas.", $why($key, $value), $key . ' ' . $value);
            self::assertNull($why($key, $low));
            self::assertNull($why($key, $high));
        }
        self::assertSame('Use a whole number, with no commas.', $why('suicidedk', 'many'));
        self::assertSame('Use a whole number from -2147483647 to 2147483647, with no commas.', $why('suicidedk', '99999999999'));
        // A top that is PHP's own is no top to name, as the setting's help has it (maintenance task 91); any other range names both ends.
        foreach (['0' => 'Use a whole number, 0 or more, with no commas.', '5' => 'Use a whole number, 5 or more, with no commas.', '-3' => 'Use a whole number, -3 or more, with no commas.'] as $bottom => $said) {
            $price = SettingDescriptor::declare(['price' => "Price,int,$bottom,2147483647|7"])['price'];
            foreach (['-9', 'many', '', '1,000', '-2147483649', '02147483648', ...($bottom === '5' ? ['4'] : [])] as $value) self::assertSame($said, resurrection_game_settings_why('price', $price, $value), $value);
            // To a plain number past it the top is named: "0 or more" would say nothing to 2147483648, which is one.
            foreach (['2147483648', '99999999999999999999'] as $value) self::assertSame("Use a whole number from $bottom to 2147483647, with no commas.", resurrection_game_settings_why('price', $price, $value), $value);
            self::assertNull(resurrection_game_settings_why('price', $price, '2147483647'));
        }
        self::assertSame('Use a whole number from 0 to 2147483646, with no commas.', resurrection_game_settings_why('price', SettingDescriptor::declare(['price' => 'Price,int,0,2147483646|7'])['price'], '-1'));
        self::assertSame('Use a number from 0.25 to 20, with no commas.', $why('pvpattgain', '21'));
        self::assertSame('Use a whole number, or one with a percent sign after it, with no commas: -6 or 5%.', $why('innfee', 'x'));
        foreach (['csp_mode' => 'bogus', 'pvp' => '2', 'daysperday' => '7', 'gameoffsetseconds' => '21601'] as $key => $value) self::assertSame('Choose from what stands here.', $why($key, $value), $key);
        self::assertNull($why('gameoffsetseconds', '450'), 'between two steps is a value it takes');
        // A name longer than a stored location holds, counted in characters.
        self::assertSame('Too long. It holds 25 characters, and this has 26.', $why('villagename', str_repeat('a', RESURRECTION_LOCATION_LENGTH + 1)));
        self::assertNull($why('villagename', str_repeat('a', 25)));
        self::assertNull($why('innname', str_repeat('é', 25)), 'characters, not bytes');
        // Maintenance task 89: a text takes what its own description says, in bytes, and 255 letters where it says nothing. The table holds
        // the longest of them (until then a varchar(255): "About the operator" took 255 letters of its 4,096 bytes).
        self::assertSame('text', get_all_tables()['settings']['value']['type']);
        self::assertSame(255, RESURRECTION_SETTING_LENGTH);
        foreach (['w', 'é', '龍'] as $letter) {
            self::assertNull($why('loginbanner', str_repeat($letter, 255)), $letter);
            self::assertSame('Too long. It holds 255 characters, and this has 256.', $why('loginbanner', str_repeat($letter, 256)), $letter);
        }
        self::assertNull($why('impressum', str_repeat('w', 4096)));
        self::assertNull($why('impressum', str_repeat('é', 2048)));
        self::assertSame('Too long. It holds 4,096 bytes, and this has 4,097.', $why('impressum', str_repeat('w', 4097)));
        self::assertSame('Too long. It holds 4,096 bytes, and this has 4,098.', $why('impressum', str_repeat('é', 2049)));
        $texts = array_filter($schema, static fn (array $descriptor): bool => $descriptor['type'] === 'string' && !isset($descriptor['chars']));
        self::assertSame(['impressum' => 4096], array_filter(array_map(static fn (array $descriptor): ?int => $descriptor['length'], $texts)), 'the one text with a length of its own');
        self::assertGreaterThan(8, count($texts));
        foreach (array_diff_key($texts, ['impressum' => true, 'serverurl' => true, 'sourceurl' => true]) as $key => $descriptor) {
            self::assertSame([null, 'Too long. It holds 255 characters, and this has 256.'], [$why($key, str_repeat('é', 255)), $why($key, str_repeat('é', 256))], $key);
        }
        // And one stored past it is marked, as any other value the form could not save.
        self::assertSame('Too long', resurrection_game_settings_problem($schema['loginbanner'], str_repeat('é', 256))[0]);
        self::assertNull(resurrection_game_settings_problem($schema['loginbanner'], str_repeat('é', 255)));
        self::assertNull(resurrection_game_settings_problem($schema['impressum'], str_repeat('é', 2048)));
        foreach (["a\0b", "a\xC3"] as $value) self::assertSame("That couldn't be read. Type it again.", $why('loginbanner', $value));
        // A game address mail links cannot be built from, and a source address that is none.
        foreach (['', 'game.example.org', 'https://', 'ftp://game.example.org/', 'https://game example.org/', 'https://game.example.org/?x=1', 'https://user@game.example.org/'] as $url) {
            self::assertSame('Use the full address players use, starting with https:// or http://, such as https://game.example.org/.', $why('serverurl', $url), $url);
        }
        foreach (['https://game.example.org/', 'http://localhost:8080/game/', 'https://192.0.2.10'] as $url) self::assertNull($why('serverurl', $url), $url);
        self::assertSame('Use a full address that starts with https:// or http://.', $why('sourceurl', 'nowhere'));
        // A smallest value above its largest: beside both, with the other's name and value, whichever of the two changed.
        self::assertSame(['multibasemin' => 'This can\'t be above "Largest group", which is 3.', 'multibasemax' => 'This can\'t be below "Smallest group", which is 5.'], $wrong(['multibasemin' => '5']));
        self::assertSame(['multibasemin' => 'This can\'t be above "Largest group", which is 1.', 'multibasemax' => 'This can\'t be below "Smallest group", which is 2.'], $wrong(['multibasemax' => '1']));
        self::assertSame([], $wrong(['multibasemin' => '3']));
        self::assertNull($why('multibasemin', '5'), 'a pair is checked against the other settings, not alone');
        // Several at once, in the settings' order, and the pair not where one of its two is no number.
        self::assertSame(['turns', 'multibasemin', 'pvpday'], array_keys($wrong(['pvpday' => 'x', 'multibasemin' => 'many', 'turns' => '99'])));
        // A pair nobody changed is not checked: a save of another setting goes on.
        $stored = resurrection_game_settings_shown($schema, ['multislummin' => '9', 'multislummax' => '1']);
        self::assertSame([], resurrection_game_settings_wrong($schema, $stored, ['turns' => '11']));
        self::assertSame(['multislummin', 'multislummax'], array_keys(resurrection_game_settings_wrong($schema, $stored, ['multislummax' => '2'])));
        // A day that starts later than it lasts, whichever of the two changed.
        $late = resurrection_game_settings_shown($schema, ['daysperday' => '4', 'gameoffsetseconds' => '21600']);
        self::assertSame(['gameoffsetseconds' => "A game day lasts 4 hours then, and this can't be longer."], resurrection_game_settings_wrong($schema, $late, ['daysperday' => '6']));
        self::assertSame([], resurrection_game_settings_wrong($schema, $late, ['daysperday' => '3']));
    }

    /**
     * What a module's range says under its setting: a top that is PHP's own is no top to name, so it says where the numbers begin
     * (maintenance task 89b); any other range says both ends, and a setting without one nothing.
     */
    public function testWhatAModulesRangeSays(): void
    {
        require_once 'lib/module_settings_page.php';
        $GLOBALS['settings'] = ['enabletranslation' => '0'];
        foreach (['Price,int,0,2147483647|1' => '0 or more.', 'Price,int,5,2147483647|7' => '5 or more.', 'Price, int,1,2147483647|50' => '1 or more.', 'Price,range,-3,2147483647,1|0' => '-3 or more.',
            'Price,int,0,2147483646|1' => 'From 0 to 2147483646.', 'Price,int,1,10|5' => 'From 1 to 10.', 'Price,floatrange,0.1,2,.1|1' => 'From 0.1 to 2.', 'Price,int|5' => '', 'Price|5' => '', 'Sure?,bool|1' => ''] as $declaration => $said) {
            self::assertSame($said, resurrection_module_settings_help(SettingDescriptor::declare(['price' => $declaration])['price']), $declaration);
        }
    }

    /** Maintenance task 78: a length of time as "Start each day later by" says it. */
    public function testLaterInWords(): void
    {
        foreach ([0 => 'No later', 300 => '5 minutes', 3600 => '1 hour', 3660 => '1 hour 1 minute', 5400 => '1 hour 30 minutes', 450 => '7 minutes 30 seconds', 1 => '1 second', 86400 => '24 hours', 90000 => '25 hours', -60 => '-1 minute'] as $seconds => $words) {
            self::assertSame($words, resurrection_game_settings_later($seconds));
        }
        // The steps the layout declares, up to a whole game day.
        foreach ([1, 2, 3, 4, 5, 6] as $days) {
            $GLOBALS['settings'] = ['daysperday' => (string)$days, 'serverlanguages' => 'en,English'];
            $layout = resurrection_core_layout();
            self::assertSame('Start each day later by,range,0,' . intdiv(86400, $days) . ',' . RESURRECTION_GAME_SETTINGS_LATER_STEP, $layout['gameoffsetseconds']);
            self::assertSame(range(0, intdiv(86400, $days), 300), array_keys(resurrection_game_settings_schema($layout)['gameoffsetseconds']['choices']));
        }
    }

    /** Maintenance task 78: every setting in one group, each group by the name the layout gives it, and the checklist's settings in theirs. */
    public function testEverySettingIsInOneGroup(): void
    {
        $GLOBALS['settings'] = ['daysperday' => '4', 'serverlanguages' => 'en,English', 'enabletranslation' => '0'];
        $layout = resurrection_core_layout();
        self::assertSame(array_keys(resurrection_game_settings_groups()), array_keys(resurrection_game_settings_items($layout)));
        $all = array_merge(...array_map(static fn (string $group): array => resurrection_game_settings_keys($layout, $group), array_keys(resurrection_game_settings_groups())));
        self::assertCount(127, $all);
        self::assertSame($all, array_unique($all));
        self::assertEqualsCanonicalizing([...array_keys(resurrection_game_settings_schema($layout)), ...array_keys(resurrection_editor_locked($layout))], $all);
        foreach (resurrection_settings_pairs('core') as [$low, $high]) {
            $groups = array_filter(array_keys(resurrection_game_settings_groups()), static fn (string $group): bool => array_intersect([$low, $high], resurrection_game_settings_keys($layout, $group)) !== []);
            self::assertCount(1, $groups, 'a pair is on one page');
        }
        preg_match_all("/resurrection_game_settings_address\('([a-z]+)', '([A-Za-z_]+)'\)/", implode('', array_map('file_get_contents', ['lib/game_settings.php', 'lib/update_check.php', 'lib/account_mail_admin.php', 'lib/staff_home.php', 'badword.php'])), $links, PREG_SET_ORDER);
        self::assertGreaterThan(8, count($links));
        foreach ($links as [, $group, $key]) self::assertContains($key, resurrection_game_settings_keys($layout, $group), $key);
    }

    public function testTheVillageAndInnNamesHoldNoMoreThanAStoredLocation(): void
    {
        // Every column that stores where something is (module_hooks.location names a hook's place, not the game's).
        $columns = [];
        foreach (get_all_tables() as $table => $definition) {
            foreach ($definition as $name => $column) {
                if (is_array($column) && str_ends_with((string)$name, 'location') && ($column['type'] ?? '') !== 'key' && $table !== 'module_hooks') {
                    $columns[$table . '.' . $name] = $column['type'];
                }
            }
        }
        self::assertSame(['accounts.location' => 'varchar(25)', 'companions.companionlocation' => 'varchar(25)', 'mounts.mountlocation' => 'varchar(25)'], $columns);
        self::assertSame(25, RESURRECTION_LOCATION_LENGTH);
        $schema = self::schema();
        self::assertSame([25, 25], [$schema['villagename']['chars'], $schema['innname']['chars']]);
        self::assertSame(['Too long', 'The stored name is longer than the 25 characters a stored location holds. It is kept until you save another.'],
            resurrection_game_settings_problem($schema['villagename'], str_repeat('a', 26)));
        self::assertNull(resurrection_game_settings_problem($schema['villagename'], str_repeat('a', 25)));
        self::assertStringContainsString(' maxlength="25">', resurrection_game_settings_control('villagename', $schema['villagename'], 'Degolburg'));
    }

    public function testAFreshInstallIsShownExactlyAsItIsStored(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) self::markTestSkipped('Requires disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        self::assertTrue(db_connect($host, (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $schema = resurrection_game_settings_schema(resurrection_core_layout());
        $stored = resurrection_settings_values('core');
        $shown = resurrection_game_settings_shown($schema, $stored);
        $missing = [];
        foreach ($schema as $key => $descriptor) {
            if (!array_key_exists($key, $stored)) { $missing[] = $key; continue; }
            self::assertSame($stored[$key], $shown[$key], $key . ' is shown as another value than the one stored');
            self::assertNull(resurrection_game_settings_problem($descriptor, $stored[$key]), $key);
        }
        // The one setting a fresh install leaves unstored shows what the bundled specialty modules read.
        self::assertSame(['specialtybonus'], $missing);
        self::assertSame('1', $shown['specialtybonus']);
        // The three it no longer offers keep their rows (lib/translator.php reads them).
        self::assertSame(['collecttexts', 'permacollect', 'tl_maxallowed'], array_column(db_query("SELECT setting FROM settings WHERE setting IN ('permacollect','tl_maxallowed','collecttexts') ORDER BY setting"), 'setting'));
        foreach (['permacollect', 'tl_maxallowed', 'collecttexts'] as $key) self::assertArrayNotHasKey($key, $schema);
    }
}
