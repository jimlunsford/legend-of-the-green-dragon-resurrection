<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * Maintenance task 87: The Lodge's Book (modules/lodgebook.php), Jim Lunsford's module, on the installed test database: its
 * header, info and settings; what a name may hold; how a name goes on a weapon, an armor and a mount and comes off; points for
 * a dragon kill; nights; and the mark for the player's weapon. It runs after FreshInstallTest, whose last install leaves every
 * module off, and before UpgradeTest: it turns the module on for each test and leaves it off, with its rows as they were. What
 * the PHP CLI cannot show (the pages, the presses, the staff's page) is tests/tooling/test_lodge_shop_http.py's.
 */
final class ModuleLodgeBookTest extends TestCase
{
    private const array DEFAULTS = ['killpoints' => 25, 'colorprice' => 100, 'weaponprice' => 50, 'armorprice' => 50, 'mountprice' => 50, 'changeprice' => 25, 'nightsprice' => 25];
    /** @var list<int> accounts made by a test, removed after it */
    private array $made = [];
    /** @var list<array<string, mixed>> */
    private array $settings = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        ob_start();
        require_once 'lib/dbwrapper_pdo.php';
        ob_end_clean();
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['constants', 'datacache', 'settings', 'modules', 'output', 'translator', 'sanitize', 'holiday_texts', 'http', 'datetime', 'e_rand', 'buffs', 'tempstat', 'pageparts', 'debuglog', 'addnews', 'arrayutil', 'commentary',
            'player_mutation', 'censor', 'admin_table', 'module_manager', 'installer/bundled_modules', 'lodge_view', 'inn_view', 'equipment_authority', 'mountname', 'mounts'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $user = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin'])[0];
        $GLOBALS['session'] = ['loggedin' => true, 'user' => ['prefs' => [], 'loggedin' => true, 'superuser' => SU_MANAGE_MODULES] + $user, 'bufflist' => [], 'allowednavs' => [], 'debug' => ''];
        foreach (['module_settings', 'module_prefs', 'modulehook_queries', 'module_preload', 'navschema', 'navbysection', 'translation_namespace_stack', 'blocked_modules', 'unblocked_modules', 'nestedtags', 'playermount'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = 'runmodule.php?module=lodgebook';
        $GLOBALS['SCRIPT_NAME'] = 'runmodule.php';
        foreach (['resline', 'navsection', 'output'] as $key) $GLOBALS[$key] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial' => [], 'unblockpartial' => [], 'blockfull' => [], 'unblockfull' => []];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token' => Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
        self::assertSame([], db_query("SELECT * FROM module_userprefs WHERE modulename='lodgebook'"), 'Fixture invalid: the module has preferences.');
        $this->settings = db_query("SELECT setting,value FROM module_settings WHERE modulename='lodgebook' ORDER BY setting");
        self::assertSame('0', (string)db_query("SELECT active FROM modules WHERE modulename='lodgebook'")[0]['active'], 'Fixture invalid: the module is on.');
        self::assertTrue(activate_module('lodgebook'));
        self::assertTrue(injectmodule('lodgebook'));
    }

    protected function tearDown(): void
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        if ($connection->inTransaction()) $connection->rollBack();
        db_query("DELETE FROM module_userprefs WHERE modulename='lodgebook'");
        db_query("DELETE FROM module_settings WHERE modulename='lodgebook'");
        foreach ($this->settings as $row) db_query("INSERT INTO module_settings (modulename,setting,value) VALUES ('lodgebook',?,?)", true, [$row['setting'], $row['value']]);
        foreach ($this->made as $id) {
            db_query('DELETE FROM debuglog WHERE actor=? OR target=?', true, [$id, $id]);
            db_query('DELETE FROM news WHERE accountid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        $GLOBALS['settings'] = null;
        $GLOBALS['module_settings'] = $GLOBALS['module_prefs'] = [];
        $GLOBALS['session']['loggedin'] = $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['user']['superuser'] = SU_MANAGE_MODULES;
        self::assertTrue(deactivate_module('lodgebook'));
        $_GET = [];
        $_POST = [];
    }

    // Fixtures.

    /** A new account signed in, with these fields; removed in tearDown(). */
    private function player(string $login, array $fields = []): int
    {
        $values = $fields + ['login' => $login, 'name' => 'Farmboy ' . $login, 'password' => 'x', 'laston' => date('Y-m-d H:i:s'), 'regdate' => date('Y-m-d H:i:s'), 'restorepage' => 'village.php', 'badguy' => '',
            'companions' => 'a:0:{}', 'allowednavs' => 'a:0:{}', 'specialmisc' => '', 'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'emailaddress' => '',
            'emailverified' => '', 'emailvalidation' => '', 'race' => 'Human', 'specialty' => 'MP', 'level' => 5, 'hitpoints' => 150, 'maxhitpoints' => 150, 'alive' => 1, 'loggedin' => 1, 'gold' => 5000, 'donation' => 100, 'donationspent' => 0,
            'weapon' => 'Broadsword', 'weapondmg' => 8, 'weaponvalue' => 2400, 'armor' => 'Chain Mail', 'armordef' => 7, 'armorvalue' => 1900, 'attack' => 12, 'defense' => 11];
        db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
        $id = (int)db_insert_id();
        $this->made[] = $id;
        self::signIn($id);
        return $id;
    }

    /** $id signed in as the database holds it, as a page has loaded it: $baseaccount beside it, and the mount through the hook. */
    private static function signIn(int $id): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $GLOBALS['baseaccount'] = $user;
        unset($user['password']);
        $GLOBALS['session']['user'] = ['prefs' => [], 'loggedin' => true, 'dragonpoints' => []] + $user;
        $GLOBALS['session']['loggedin'] = true;
        $GLOBALS['session']['bufflist'] = [];
        $GLOBALS['module_prefs'] = [];
        $GLOBALS['output'] = '';
        $GLOBALS['playermount'] = getmount((int)$user['hashorse']);
        modulehook('everyhit-loggedin');
    }

    /** @return array<string, string> the module's preferences of $id, but for when a name last changed */
    private static function prefs(int $id): array
    {
        $rows = array_column(db_query("SELECT setting,value FROM module_userprefs WHERE modulename='lodgebook' AND userid=? ORDER BY setting", true, [$id]), 'value', 'setting');
        unset($rows['namedat']);
        return $rows;
    }

    /** @return array<string, mixed> */
    private static function row(int $id, string $columns): array
    {
        return array_map('strval', db_query('SELECT ' . $columns . ' FROM accounts WHERE acctid=?', true, [$id])[0]);
    }

    /** @return list<string> */
    private static function logged(int $id): array
    {
        return array_column(db_query('SELECT message FROM debuglog WHERE actor=? OR target=? ORDER BY id', true, [$id, $id]), 'message');
    }

    private static function refused(string $typed): string
    {
        try {
            lodgebook_name($typed);
        } catch (\InvalidArgumentException $error) {
            self::assertSame(8701, $error->getCode());
            return $error->getMessage();
        }
        self::fail('Taken: ' . bin2hex($typed));
    }

    // The module.

    public function testItsHeaderInfoAndSettings(): void
    {
        $lines = explode("\n", (string)file_get_contents('modules/lodgebook.php'));
        $gallery = explode("\n", (string)file_get_contents('modules/gallery.php'));
        self::assertSame("// The Lodge's Book, a module for Legend of the Green Dragon: Resurrection.", $lines[1]);
        self::assertSame(array_slice($gallery, 2, 9), array_slice($lines, 2, 9), 'the license header is the gallery\'s, word for word');
        $info = lodgebook_getmoduleinfo();
        self::assertSame(["The Lodge's Book", 'Jim Lunsford', '1.0', 'Lodge'], [$info['name'], $info['author'], $info['version'], $info['category']]);
        self::assertArrayNotHasKey('prefs', $info);
        $schema = \Resurrection\Http\SettingDescriptor::declare($info['settings']);
        self::assertSame(['killpoints' => ['25', 0, 1000000], 'colorprice' => ['100', 0, 1000000000], 'weaponprice' => ['50', 0, 1000000000], 'armorprice' => ['50', 0, 1000000000], 'mountprice' => ['50', 0, 1000000000],
            'changeprice' => ['25', 0, 1000000000], 'nightsprice' => ['25', 0, 1000000000]], array_map(static fn (array $descriptor): array => [$descriptor['default'], $descriptor['min'], $descriptor['max']], $schema));
        foreach ($schema as $key => $descriptor) self::assertStringContainsString('(0 ', $descriptor['label'], "$key says what 0 does");
        self::assertSame(self::DEFAULTS, lodgebook_settings());
        self::assertSame(['bio-mount', 'boughtarmor', 'boughtmount', 'boughtweapon', 'dragonkill', 'everyhit-loggedin', 'pointsdesc', 'superuser'],
            array_column(db_query("SELECT location FROM module_hooks WHERE modulename='lodgebook' ORDER BY location"), 'location'));
        // A stored value the form refuses closes the shelf before anything is taken, and pays and lists nothing.
        $id = $this->player('BookSettings', ['donation' => 100]);
        foreach (['-1', 'x', '1.5', '1000000001', ''] as $value) {
            set_module_setting('weaponprice', $value, 'lodgebook');
            try { lodgebook_settings(); self::fail("$value was read."); } catch (\DomainException $error) { self::assertSame("Invalid settings of The Lodge's Book.", $error->getMessage()); }
            try { lodgebook_buy_name('weapon', 'Widowmaker', 50); self::fail("$value sold a name."); } catch (\DomainException $error) { self::assertSame("Invalid settings of The Lodge's Book.", $error->getMessage()); }
        }
        self::assertSame(['donation' => '100', 'donationspent' => '0', 'weapon' => 'Broadsword'], self::row($id, 'donation,donationspent,weapon'));
        self::assertSame([], self::prefs($id));
    }

    // A name.

    /** @return array<string, array{string, string}> what is typed, and what is stored */
    public static function names(): array
    {
        return ['a word' => ['Widowmaker', 'Widowmaker'], 'spaces round it and in it' => ["   Old   Faithful  ", 'Old Faithful'], 'every mark' => ["D'Arc-en-Ciel, Jr.! Eh? & Co", "D'Arc-en-Ciel, Jr.! Eh? & Co"],
            'one letter' => ['X', 'X'], 'one number' => ['7', '7'], 'a number among marks' => ["'7'", "'7'"], 'thirty' => [str_repeat('W', 30), str_repeat('W', 30)], 'thirty of two bytes' => [str_repeat('é', 30), str_repeat('é', 30)],
            'accents' => ['Éclair Ñandú Größe', 'Éclair Ñandú Größe'], 'Greek' => ['Ἀχιλλεύς', 'Ἀχιλλεύς'], 'Cyrillic' => ['Вдоводел', 'Вдоводел'], 'Hebrew' => ['שמשון', 'שמשון'], 'Arabic' => ['ذو الفقار', 'ذو الفقار'],
            'Hindi, with its vowel marks' => ['चन्द्रहास', 'चन्द्रहास'], 'Thai' => ['ดาบ', 'ดาบ'], 'Japanese' => ['草薙の剣', '草薙の剣'], 'katakana with its long mark' => ['ソード', 'ソード'], 'Korean' => ['칠성검', '칠성검'],
            'numbers of another script' => ['९', '९'], 'two marks on a letter' => ["q\u{0301}\u{0323}", "q\u{0301}\u{0323}"],
            'looks like an entity' => ['Tom &copy Jerry', 'Tom &copy Jerry']];
    }

    #[DataProvider('names')]
    public function testANameItTakes(string $typed, string $stored): void
    {
        self::assertSame($stored, lodgebook_name($typed));
        self::assertSame($stored, lodgebook_name($stored), 'the name as stored is taken as it is');
    }

    /** @return array<string, array{string, string}> what is typed, and what is said */
    public static function wrong(): array
    {
        $kinds = "A name has only letters, numbers, spaces and ' - . , ! ? & in it.";
        $out = ['nothing' => ['', 'Write a name first.'], 'spaces' => ['    ', 'Write a name first.'], 'not text' => ["Wid\xC3ow", "That can't be read as text."], 'a lone surrogate' => ["\xED\xA0\x80", "That can't be read as text."],
            'thirty-one' => [str_repeat('a', 31), 'That has 31 letters. A name has 30 at most.'], 'thirty-one of two bytes' => [str_repeat('é', 31), 'That has 31 letters. A name has 30 at most.'],
            'marks alone' => ["'-'", 'A name needs a letter or a number in it.'], 'three marks on a letter' => ["q\u{0301}\u{0323}\u{0300}", 'A letter can have two marks at most.']];
        foreach (['a color code' => '`4Red', 'a backtick' => 'Red`', 'the weapon\'s own mark' => 'My `w', 'a tag' => '<b>Bold', 'a quote' => 'The "One"', 'a brace' => 'A {weapon}', 'a percent sign' => '100%s', 'a backslash' => 'a\\b',
            'a slash' => 'a/b', 'a semicolon' => '&copy;', 'a star' => 'Widow*maker', 'an underscore' => 'Widow_maker', 'an at sign' => '@admin', 'a tab' => "a\tb", 'a line' => "a\nb", 'a null' => "a\0b", 'a curly quote' => "It\u{2019}s",
            'a long dash' => "a\u{2014}b", 'a no-break space' => "a\u{00A0}b", 'a zero-width space' => "a\u{200B}b", 'a joiner' => "a\u{200D}b", 'right to left' => "a\u{202E}b", 'an emoji' => "a\u{1F409}", 'a heart' => "a\u{2665}",
            'mathematical letters' => "\u{1D400}\u{1D401}", 'a letterlike sign' => "a\u{2122}", 'a half' => "\u{00BD}", 'a circled number' => "\u{2460}", 'an invisible letter' => "\u{3164}", 'a joining filler' => "a\u{034F}b", 'a variation' => "a\u{FE0F}",
            'a ring round a letter' => "a\u{20DD}", 'a mark with no letter' => "\u{0301}abc", 'a mark on a number' => "7\u{0301}", 'a mark on a space' => "a \u{0301}b"] as $what => $typed) $out[$what] = [$typed, $kinds];
        return $out;
    }

    #[DataProvider('wrong')]
    public function testANameItCannotTake(string $typed, string $said): void
    {
        self::assertSame($said, self::refused($typed));
    }

    public function testEveryOtherAsciiCharacterIsRefused(): void
    {
        $taken = '';
        for ($byte = 0; $byte < 128; $byte++) {
            try {
                self::assertSame('a' . chr($byte) . 'a', lodgebook_name('a' . chr($byte) . 'a'));
                $taken .= chr($byte);
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertSame(" !&',-.0123456789?ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz", $taken);
    }

    public function testAWordTheFilterKnowsIsRefusedWhoeverAsks(): void
    {
        // A word from the installed list, never written here: a plain one of letters, as the filter reads it.
        $words = explode(' ', (string)db_query("SELECT words FROM nastywords WHERE type='nasty'")[0]['words']);
        $word = null;
        foreach ($words as $one) if (preg_match('/\A[a-z]{4,20}\z/', $one) === 1 && resurrection_filter_changes($one)) { $word = $one; break; }
        self::assertNotNull($word, 'Fixture invalid: the installed list has no plain word.');
        foreach ([$word, ucfirst($word), 'The ' . $word . ' One'] as $n => $typed) {
            foreach ([0, SU_EDIT_COMMENTS] as $superuser) {
                $GLOBALS['session']['user']['superuser'] = $superuser;
                self::assertTrue(self::refused($typed) === "That name isn't allowed.", "form $n");
            }
        }
        // The links on a player's page ask the same question; it is asked nowhere else there. They were the gallery's until maintenance task 98.
        foreach (['lib/player_page.php', 'modules/gallery.php'] as $file) self::assertStringNotContainsString('nasty_word_list', (string)file_get_contents($file));
        self::assertStringContainsString('resurrection_filter_changes($link)', (string)file_get_contents('lib/player_page.php'));
        // With the filter off the word is a name like any other.
        savesetting('soap', '0');
        try { self::assertTrue(lodgebook_name($word) === $word); } finally { savesetting('soap', '1'); }
    }

    // Buying.

    public function testANameGoesOnTheWeaponAndTheShopsNameIsKept(): void
    {
        $id = $this->player('BookNamed');
        lodgebook_buy_name('weapon', 'Widowmaker', 50);
        lodgebook_buy_name('armor', 'Old Faithful', 50);
        self::assertSame(['weapon' => 'Widowmaker', 'weapondmg' => '8', 'weaponvalue' => '2400', 'armor' => 'Old Faithful', 'armordef' => '7', 'armorvalue' => '1900', 'attack' => '12', 'defense' => '11', 'gold' => '5000',
            'donation' => '100', 'donationspent' => '100'], self::row($id, 'weapon,weapondmg,weaponvalue,armor,armordef,armorvalue,attack,defense,gold,donation,donationspent'));
        self::assertSame(['armorname' => 'Old Faithful', 'armorshop' => 'Chain Mail', 'weaponname' => 'Widowmaker', 'weaponshop' => 'Broadsword'], self::prefs($id));
        self::assertSame(['spent 50 lodge points on a name for their weapon, Widowmaker', 'spent 50 lodge points on a name for their armor, Old Faithful'], self::logged($id));
        // Nothing left: the next is refused, and nothing changes.
        $before = [self::row($id, '*'), self::prefs($id), self::logged($id)];
        foreach ([['weapon', 'Another', 25], ['mount', 'Biscuit', 50]] as [$thing, $name, $price]) {
            try { lodgebook_buy_name($thing, $name, $price); self::fail('bought'); } catch (\DomainException $error) { self::assertSame('Too few points.', $error->getMessage()); }
        }
        try { lodgebook_buy_nights(25); self::fail('bought'); } catch (\DomainException $error) { self::assertSame('Too few points.', $error->getMessage()); }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id), self::logged($id)]);
        // A change keeps what the shop calls it.
        db_query('UPDATE accounts SET donation=125 WHERE acctid=?', true, [$id]);
        self::signIn($id);
        lodgebook_buy_name('weapon', 'Kindness', 25);
        self::assertSame(['weapon' => 'Kindness', 'donationspent' => '125'], self::row($id, 'weapon,donationspent'));
        self::assertSame('Broadsword', self::prefs($id)['weaponshop']);
        self::assertSame('spent 25 lodge points on a name for their weapon, Kindness, in place of Widowmaker', self::logged($id)[2]);
    }

    public function testEveryPriceIsReadAgainAndZeroMeansWhatTheSettingsSay(): void
    {
        $id = $this->player('BookPrices', ['donation' => 1000]);
        $before = [self::row($id, '*'), self::prefs($id)];
        // Another price than the settings', for the first name, a change and the nights.
        foreach ([static fn () => lodgebook_buy_name('weapon', 'Cheap', 25), static fn () => lodgebook_buy_name('weapon', 'Cheap', 0), static fn () => lodgebook_buy_nights(0), static fn () => lodgebook_buy_nights(24)] as $buy) {
            try { $buy(); self::fail('bought'); } catch (\DomainException $error) { self::assertSame('Repriced.', $error->getMessage()); }
        }
        // Off the shelf: neither bought nor changed.
        foreach (['weaponprice' => static fn () => lodgebook_buy_name('weapon', 'Gone', 0), 'nightsprice' => static fn () => lodgebook_buy_nights(0)] as $setting => $buy) {
            set_module_setting($setting, '0', 'lodgebook');
            try { $buy(); self::fail('bought'); } catch (\DomainException $error) { self::assertSame('Repriced.', $error->getMessage()); }
        }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id)]);
        self::assertNull(lodgebook_price('weapon', lodgebook_settings(), ['weaponname' => 'Widowmaker']), 'a name off the shelf cannot be changed');
        // A free change.
        set_module_setting('changeprice', '0', 'lodgebook');
        lodgebook_buy_name('armor', 'First', 50);
        lodgebook_buy_name('armor', 'Second', 0);
        self::assertSame(['armor' => 'Second', 'donationspent' => '50'], self::row($id, 'armor,donationspent'));
        // Turned off meanwhile.
        db_query("UPDATE modules SET active=0 WHERE modulename='lodgebook'");
        try { lodgebook_buy_name('armor', 'Third', 0); self::fail('bought'); } catch (\DomainException $error) { self::assertSame('The shelf is closed.', $error->getMessage()); }
        finally { db_query("UPDATE modules SET active=1 WHERE modulename='lodgebook'"); }
        self::assertSame('Second', self::row($id, 'armor')['armor']);
    }

    public function testAWriteThatFailsLeavesNothing(): void
    {
        $id = $this->player('BookFails');
        $before = [self::row($id, '*'), self::prefs($id), self::logged($id)];
        db_query("ALTER TABLE debuglog ADD CONSTRAINT fixture_lodgebook CHECK (message NOT LIKE 'spent % lodge points%')");
        try {
            foreach ([static fn () => lodgebook_buy_name('weapon', 'Widowmaker', 50), static fn () => lodgebook_buy_nights(25)] as $buy) {
                try { $buy(); self::fail('bought'); } catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
            }
        } finally { db_query('ALTER TABLE debuglog DROP CONSTRAINT fixture_lodgebook'); }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id), self::logged($id)]);
        self::assertSame('Broadsword', $GLOBALS['session']['user']['weapon'], 'the page has the weapon as it was');
    }

    public function testWithNothingToNameTheNameWaits(): void
    {
        $id = $this->player('BookBare', ['weapon' => 'Fists', 'weapondmg' => 0, 'weaponvalue' => 0, 'armor' => 'T-Shirt', 'armordef' => 0, 'armorvalue' => 0, 'donation' => 150]);
        foreach ([['weapon', 'Widowmaker'], ['armor', 'Old Faithful'], ['mount', 'Biscuit']] as [$thing, $name]) lodgebook_buy_name($thing, $name, 50);
        self::assertSame(['weapon' => 'Fists', 'armor' => 'T-Shirt'], self::row($id, 'weapon,armor'));
        self::assertSame(['armorname' => 'Old Faithful', 'mountname' => 'Biscuit', 'weaponname' => 'Widowmaker'], self::prefs($id));
        // The next ones bought carry them, in the purchase's own transaction.
        foreach (['weapon' => ['weapons', 'weaponid', 'weaponname', 'Widowmaker'], 'armor' => ['armor', 'armorid', 'armorname', 'Old Faithful']] as $kind => [$table, $key, $column, $name]) {
            $item = db_query("SELECT * FROM $table WHERE level=0 ORDER BY value LIMIT 1")[0];
            $GLOBALS['output'] = '';
            $purchase = resurrection_player_mutation(static fn (): array => resurrection_equipment_purchase(resurrection_equipment_shop($kind), (int)$item[$key], (string)$item['value']));
            self::assertSame(['bought', "It's $name now."], [$purchase['outcome'], strip_tags((string)$purchase['heard'])]);
            self::assertSame('', trim((string)$GLOBALS['output']), 'what the hook prints is the answer\'s, not the page\'s');
            self::assertSame([$name, (string)$item['value']], array_values(self::row($id, "$kind,{$kind}value")));
            self::assertSame($item[$column], self::prefs($id)[$kind . 'shop']);
        }
        self::assertTrue(lodgebook_carries('weapon', $GLOBALS['session']['user'], lodgebook_prefs($id)));
        // A weapon the staff give in the user editor keeps the name they typed, and does not carry this one.
        db_query("UPDATE accounts SET weapon='Frostbrand' WHERE acctid=?", true, [$id]);
        self::signIn($id);
        self::assertFalse(lodgebook_carries('weapon', $GLOBALS['session']['user'], lodgebook_prefs($id)));
    }

    public function testAPurchaseThatCannotKeepTheNameIsUndone(): void
    {
        $id = $this->player('BookUndone');
        lodgebook_buy_name('weapon', 'Widowmaker', 50);
        $item = db_query('SELECT * FROM weapons WHERE level=0 ORDER BY damage DESC LIMIT 1')[0];
        db_query('UPDATE accounts SET gold=99999 WHERE acctid=?', true, [$id]);
        self::signIn($id);
        $before = [self::row($id, '*'), self::prefs($id), self::logged($id)];
        db_query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_lodgebook CHECK (setting<>'weaponshop' OR value='Broadsword')");
        try {
            resurrection_player_mutation(static fn (): array => resurrection_equipment_purchase(resurrection_equipment_shop('weapon'), (int)$item['weaponid'], (string)$item['value']));
            self::fail('bought');
        } catch (\RuntimeException $error) {
            self::assertSame('Database operation failed.', $error->getMessage());
        } finally { db_query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_lodgebook'); }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id), self::logged($id)]);
    }

    public function testAMountsNameIsPutOnItsRowAndNowhereElse(): void
    {
        $mounts = db_query('SELECT * FROM mounts ORDER BY mountid LIMIT 2');
        $id = $this->player('BookMount', ['hashorse' => $mounts[0]['mountid']]);
        self::assertSame(['Your ' . $mounts[0]['mountname'], 'your ' . $mounts[0]['mountname']], getmountname());
        lodgebook_buy_name('mount', 'Biscuit', 50);
        $named = static fn (array $mount, string $name): array => ['mountkind' => $mount['mountname'], 'mountname' => $name . ' the ' . $mount['mountname'], 'newname' => $name, 'basename' => $name];
        $is = static fn (): array => array_intersect_key($GLOBALS['playermount'], ['mountkind' => 1, 'mountname' => 1, 'newname' => 1, 'basename' => 1]);
        self::assertEquals($named($mounts[0], 'Biscuit'), $is());
        self::assertSame(['Biscuit', 'Biscuit'], getmountname());
        // On the next page, after a purchase and after a change; the stables' own row is untouched.
        self::signIn($id);
        self::assertEquals($named($mounts[0], 'Biscuit'), $is());
        $GLOBALS['playermount'] = getmount((int)$mounts[1]['mountid']);
        modulehook('boughtmount');
        self::assertEquals($named($mounts[1], 'Biscuit'), $is());
        lodgebook_buy_name('mount', 'Crumb', 25);
        self::assertEquals($named($mounts[1], 'Crumb'), $is());
        self::assertSame($mounts, db_query('SELECT * FROM mounts ORDER BY mountid LIMIT 2'));
        // The bio page asks for the account it shows; one without a mount, or without a name, has none.
        self::assertSame('Crumb the ' . $mounts[0]['mountname'], modulehook('bio-mount', ['acctid' => $id] + $mounts[0])['mountname']);
        self::assertSame(['acctid' => $id], modulehook('bio-mount', ['acctid' => $id]));
        $other = $this->player('BookMountOther', ['hashorse' => $mounts[0]['mountid']]);
        self::assertSame(['acctid' => $other] + $mounts[0], modulehook('bio-mount', ['acctid' => $other] + $mounts[0]));
        self::assertArrayNotHasKey('newname', $GLOBALS['playermount']);
        // The new day reads the row again: the name goes back on the same mount, and on no other.
        $had = resurrection_mount_named($mounts[0], 'Biscuit');
        self::assertSame('Biscuit', resurrection_mount_name_kept($mounts[0], $had)['newname']);
        self::assertSame($mounts[1], resurrection_mount_name_kept($mounts[1], $had));
        self::assertSame($mounts[0], resurrection_mount_name_kept($mounts[0], $mounts[0]));
        self::assertSame([], resurrection_mount_name_kept([], $had));
        self::assertSame($mounts[0], resurrection_mount_name_kept($mounts[0], []));
    }

    // Points for a dragon.

    /** @return array<string, array{string, bool, int, string}> the setting, whether the module is on, the points, the line */
    public static function kills(): array
    {
        return ['25' => ['25', true, 25, "You get 25 points to spend at the Hunter's Lodge."], '1' => ['1', true, 1, "You get 1 point to spend at the Hunter's Lodge."],
            '1,500' => ['1500', true, 1500, "You get 1,500 points to spend at the Hunter's Lodge."], 'none' => ['0', true, 0, ''], 'off' => ['25', false, 0, ''], 'a setting that cannot be read' => ['x', true, 0, '']];
    }

    #[DataProvider('kills')]
    public function testAKillPaysOnceInItsOwnTransaction(string $setting, bool $on, int $points, string $line): void
    {
        $id = $this->player('BookKill', ['level' => 15, 'donation' => 60, 'donationspent' => 50, 'dragonkills' => 1, 'title' => 'Page', 'name' => 'Page BookKill']);
        set_module_setting('killpoints', $setting, 'lodgebook');
        db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('lodgebook','weaponname',?,'Broadsword'),('lodgebook','weaponshop',?,'Short Sword')", true, [$id, $id]);
        if (!$on) db_query("UPDATE modules SET active=0 WHERE modulename='lodgebook'");
        self::signIn($id);
        $GLOBALS['modulehook_queries'] = [];
        $log = (string)tempnam(sys_get_temp_dir(), 'rz-lodgebook-');
        $saved = ini_set('error_log', $log);
        try {
            $kill = self::kill();
            $failures = substr_count((string)file_get_contents($log), 'DomainException at modules/lodgebook.php');
        } finally {
            ini_set('error_log', (string)$saved);
            unlink($log);
            db_query("UPDATE modules SET active=1 WHERE modulename='lodgebook'");
        }
        self::assertSame($setting === 'x' ? 1 : 0, $failures);
        self::assertSame(['dragonkills' => '2', 'donation' => (string)(60 + $points), 'donationspent' => '50', 'weapon' => 'Fists', 'armor' => 'T-Shirt'], self::row($id, 'dragonkills,donation,donationspent,weapon,armor'));
        self::assertSame($line, trim(html_entity_decode(strip_tags($kill['granted']), ENT_QUOTES)));
        self::assertSame($points === 0 ? [] : ["got $points lodge points for slaying the dragon"], array_values(array_filter(self::logged($id), static fn (string $message): bool => str_contains($message, 'lodge points'))));
        // The name stays; what carried it is gone with the old life.
        self::assertSame(['weaponname' => 'Broadsword'] + ($on ? [] : ['weaponshop' => 'Short Sword']), self::prefs($id));
        self::assertFalse(lodgebook_carries('weapon', $GLOBALS['session']['user'], lodgebook_prefs($id)));
    }

    public function testAKillThatFailsPaysNothing(): void
    {
        $id = $this->player('BookKillFails', ['level' => 15, 'dragonkills' => 1]);
        $before = [self::row($id, '*'), self::logged($id)];
        db_query("ALTER TABLE accounts ADD CONSTRAINT fixture_lodgebook CHECK (login<>'BookKillFails' OR dragonkills<2)");
        try { self::kill(); self::fail('slain'); } catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
        finally { db_query('ALTER TABLE accounts DROP CONSTRAINT fixture_lodgebook'); }
        self::assertSame($before, [self::row($id, '*'), self::logged($id)]);
        // And the points stop at the most the column holds.
        $rich = $this->player('BookKillRich', ['level' => 15, 'donation' => 4294967290]);
        self::kill();
        self::assertSame('4294967295', self::row($rich, 'donation')['donation']);
    }

    /** @return array<string, mixed> what a kill gives its page, as dragon.php runs it */
    private static function kill(): array
    {
        $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
        foreach (['dragon_outcomes', 'names', 'titles'] as $library) require_once 'lib/' . $library . '.php';
        if ($installs) restore_error_handler();
        $kill = [];
        resurrection_player_mutation(static function () use (&$kill): void { $kill = resurrection_dragon_complete(false); });
        return $kill;
    }

    // Nights.

    public function testNightsAreBoughtByTenAndUsedOneByOne(): void
    {
        $id = $this->player('BookNights', ['donation' => 50]);
        lodgebook_buy_nights(25);
        lodgebook_buy_nights(25);
        self::assertSame(['nights' => '20'], self::prefs($id));
        self::assertSame(20, resurrection_inn_room_nights());
        self::assertSame(['spent 25 lodge points on 10 nights at the inn, 10 left', 'spent 25 lodge points on 10 nights at the inn, 20 left'], self::logged($id));
        db_query("UPDATE module_userprefs SET value='2' WHERE modulename='lodgebook' AND setting='nights' AND userid=?", true, [$id]);
        foreach ([1, 0] as $left) self::assertSame($left, resurrection_player_mutation(static fn (): ?int => resurrection_inn_room_nights(true)));
        self::assertSame([], self::prefs($id));
        try { resurrection_player_mutation(static fn (): ?int => resurrection_inn_room_nights(true)); self::fail('used'); } catch (\DomainException $error) { self::assertSame('No night left.', $error->getMessage()); }
        // While the module is off the room has no third way to pay, whatever was paid for.
        db_query("UPDATE modules SET active=0 WHERE modulename='lodgebook'");
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        try { self::assertNull(resurrection_inn_room_nights()); } finally { db_query("UPDATE modules SET active=1 WHERE modulename='lodgebook'"); }
    }

    // Colors in the player's name (maintenance task 87b).

    /** @return array<string, array{string, string}> a name with marks, its shortest form */
    public static function shortest(): array
    {
        return ['no mark' => ['Rowan', 'Rowan'], 'one for all' => ['`^Rowan', '`^Rowan'], 'one a letter, the same' => ['`^R`^o`^w`^a`^n', '`^Rowan'], 'at the end' => ['`^Rowan`@', '`^Rowan'],
            'two at the start' => ['`1`2Rowan', '`2Rowan'], 'a change' => ['`^Ro`@wan', '`^Ro`@wan'], 'back again' => ['`^Ro`@w`^an', '`^Ro`@w`^an'], 'before a space only' => ['`^Ro`@ `^wan', '`^Ro wan'],
            'before a space, then another' => ['`^Ro`@ wan', '`^Ro `@wan'], 'the first letters plain' => ['Ro`&wan', 'Ro`&wan'], 'accented' => ['`^É`^owyn', '`^Éowyn'],
            'a reset between' => ['`^Ro`0wan', '`^Ro`0wan'], 'a reset at the end' => ['Page `^Rowan`0', 'Page `^Rowan'], 'another code' => ['`^Ro`bwan', '`^Ro`bwan']];
    }

    #[DataProvider('shortest')]
    public function testAColoredNameInItsShortestForm(string $name, string $shortest): void
    {
        self::assertSame($shortest, lodgebook_shortest($name));
        self::assertSame($shortest, lodgebook_shortest($shortest), 'the shortest form is itself');
    }

    public function testTheMarksAreTheInnsFourteenAndEachHasAColorAndAWord(): void
    {
        self::assertSame(RESURRECTION_INN_COLORS, array_map('strval', array_keys(LODGEBOOK_COLOR_WORDS)));
        self::assertCount(14, array_unique(LODGEBOOK_COLOR_WORDS));
        foreach (RESURRECTION_INN_COLORS as $mark) self::assertMatchesRegularExpression("/\\A<span class='col\\w+'>a<\/span>\\z/", resurrection_appoencode_closed('`' . $mark . 'a'));
    }

    /** @return array<string, array{string, string, ?string}> the name, the title, the letters it has or none */
    public static function letters(): array
    {
        return ['a title and a name' => ['Page Rowan', 'Page', 'Rowan'], 'no title' => ['Rowan', '', 'Rowan'], 'colored' => ['Page `^Ro`@wan`0', 'Page', 'Rowan'], 'a title the name begins with' => ['Page Pageant', 'Page', 'Pageant'],
            'the title again in it' => ['Page Page Turner', 'Page', 'Page Turner'], 'accented' => ['Page Éowyn', 'Page', 'Éowyn'], 'thirty' => ['Page ' . str_repeat('W', 30), 'Page', str_repeat('W', 30)],
            'thirty-one' => ['Page ' . str_repeat('W', 31), 'Page', null], 'thirty-one of two bytes' => ['Page ' . str_repeat('é', 31), 'Page', null], 'a doubled backtick' => ['Page Ro``wan', 'Page', null],
            'a backtick before no code' => ['Page Ro`éwan', 'Page', null], 'a backtick at its end' => ['Page Rowan`', 'Page', null], 'a line break' => ['Page Ro`nwan', 'Page', null], 'the weapon' => ['Page Ro`wwan', 'Page', null],
            'bold' => ['Page `bRowan', 'Page', 'Rowan'], 'the title not in front' => ['Rowan', 'Page', null], 'not text' => ["Page Ro\xC3wan", 'Page', null]];
    }

    #[DataProvider('letters')]
    public function testTheLettersAreThePlayersOwn(string $name, string $title, ?string $letters): void
    {
        self::assertSame($letters, lodgebook_letters(['name' => $name, 'title' => $title, 'ctitle' => '', 'weapon' => 'Broadsword']));
    }

    public function testOnlyTheColorsCanChange(): void
    {
        $user = ['name' => 'Page Rowan', 'title' => 'Page', 'ctitle' => ''];
        foreach (RESURRECTION_INN_COLORS as $mark) self::assertSame('`' . $mark . 'Rowan', lodgebook_colored('`' . $mark . 'Rowan', $user));
        self::assertSame('`1R`2o`3w`4a`5n', lodgebook_colored('  `1R`2o`3w`4a`5n`6 ', $user));
        $letters = "Only the colors can change. Your name's letters are Rowan.";
        foreach (['Rowen' => $letters, 'Rowa' => $letters, 'rowan' => $letters, 'Row an' => $letters, '`^Rowans' => $letters, '' => $letters, '`bRowan' => "`b isn't one of the fourteen marks.",
            '`0Rowan' => "`0 isn't one of the fourteen marks.", '``Rowan' => "`` isn't one of the fourteen marks.", 'Rowan`' => "` isn't one of the fourteen marks.",
            '`~Rowan' => "`~ isn't one of the fourteen marks.", 'Rowan' => "That's how it looks already.", "Row\xC3an" => "That can't be read as text."] as $typed => $why) {
            try {
                lodgebook_colored($typed, $user);
                self::fail('Taken: ' . bin2hex($typed));
            } catch (\InvalidArgumentException $error) {
                self::assertSame([8701, $why], [$error->getCode(), $error->getMessage()]);
            }
        }
    }

    public function testThirtyTwoCharactersAsStoredAndNoMore(): void
    {
        $marked = static function (string $letters, int $marks): string {
            $out = '';
            foreach (mb_str_split($letters) as $n => $letter) $out .= ($n < $marks ? '`' . RESURRECTION_INN_COLORS[$n % 14] : '') . $letter;
            return $out;
        };
        foreach ([['Tenletters', 10, 30], ['Elevenlette', 10, 31], ['Elevenlette', 11, 33], ['Twelveletter', 10, 32], ['Twelveletter', 11, 34], [str_repeat('é', 25), 3, 31], [str_repeat('é', 25), 4, 33], [str_repeat('a', 30), 1, 32]] as [$letters, $marks, $length]) {
            $user = ['name' => 'Page ' . $letters, 'title' => 'Page', 'ctitle' => ''];
            $typed = $marked($letters, $marks);
            self::assertSame($length, mb_strlen($typed, 'UTF-8'), $typed);
            if ($length <= 32) { self::assertSame($typed, lodgebook_colored($typed, $user)); continue; }
            try {
                lodgebook_colored($typed, $user);
                self::fail("Taken at $length characters.");
            } catch (\InvalidArgumentException $error) {
                self::assertSame("That takes $length characters with its marks, and 32 fit. Use fewer marks.", $error->getMessage());
            }
        }
    }

    public function testColorsAreBoughtKeptThroughAKillAndCostAChangeAfter(): void
    {
        $id = $this->player('BookColors', ['donation' => 175, 'level' => 15, 'title' => 'Farmboy', 'name' => 'Farmboy BookColors']);
        lodgebook_buy_colors('`^Book`@Colors', 100);
        self::assertSame(['name' => 'Farmboy `^Book`@Colors`0', 'donationspent' => '100'], self::row($id, 'name,donationspent'));
        self::assertSame(['colorname' => '`^Book`@Colors', 'colorpaid' => '1'], self::prefs($id));
        self::assertSame(['spent 100 lodge points on colors in their name, `^Book`@Colors'], self::logged($id));
        // Another price than a change's, a name that is not as it is stored, or one they have: nothing.
        $before = [self::row($id, '*'), self::prefs($id), self::logged($id)];
        foreach ([['`1BookColors', 100, 'Repriced.'], ['`1B`1ookColors', 25, 'Not a name as it is stored.']] as [$name, $price, $why]) {
            try { lodgebook_buy_colors($name, $price); self::fail('bought'); } catch (\DomainException $error) { self::assertSame($why, $error->getMessage()); }
        }
        try { lodgebook_buy_colors('`^Book`@Colors', 25); self::fail('bought'); } catch (\InvalidArgumentException $error) { self::assertSame("That's how it looks already.", $error->getMessage()); }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id), self::logged($id)]);
        // A dragon kill gives a new title and keeps the colors.
        self::signIn($id);
        self::kill();
        $row = self::row($id, 'name,title,dragonkills');
        self::assertSame('1', $row['dragonkills']);
        self::assertNotSame('Farmboy', $row['title']);
        self::assertSame($row['title'] . ' `^Book`@Colors`0', $row['name']);
        // Plain again, and colored again: each a change.
        self::signIn($id);
        lodgebook_buy_colors('BookColors', 25);
        self::assertSame($row['title'] . ' BookColors`0', self::row($id, 'name')['name']);
        self::assertSame(['colorpaid' => '1'], self::prefs($id));
        self::signIn($id);
        lodgebook_buy_colors('`$BookColors', 25);
        self::assertSame(['name' => $row['title'] . ' `$BookColors`0', 'donationspent' => '150'], self::row($id, 'name,donationspent'));
        // A write that fails leaves nothing.
        self::signIn($id);
        $before = [self::row($id, '*'), self::prefs($id), self::logged($id)];
        db_query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_lodgebook CHECK (setting<>'colorname' OR value<>'`!BookColors')");
        try {
            try { lodgebook_buy_colors('`!BookColors', 25); self::fail('bought'); } catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
        } finally { db_query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_lodgebook'); }
        self::assertSame($before, [self::row($id, '*'), self::prefs($id), self::logged($id)]);
        self::assertSame($before[0]['name'], $GLOBALS['session']['user']['name'], 'the page has the name as it was');
    }

    public function testEveryCachedListThatHoldsANameIsCleared(): void
    {
        $id = $this->player('BookCached', ['donation' => 100, 'title' => 'Page', 'name' => 'Page BookCached']);
        $folder = sys_get_temp_dir() . '/rz-lodge-cache-' . bin2hex(random_bytes(6));
        mkdir($folder);
        $lists = ['list.php-warsonline', 'charlisthomepage', 'newest', 'newest-Degolburg', "home-newest-$id", 'motd', 'motd-2026-12', 'lastmotd'];
        $others = ['home-newest-999999', 'clandata-77', 'mail-' . $id];
        foreach ([...$lists, ...$others] as $name) file_put_contents("$folder/datacache_$name", 'a:0:{}');
        $saved = [$GLOBALS['DB_USEDATACACHE'], $GLOBALS['DB_DATACACHEPATH'] ?? '', $GLOBALS['datacachefilepath'] ?? ''];
        [$GLOBALS['DB_USEDATACACHE'], $GLOBALS['DB_DATACACHEPATH'], $GLOBALS['datacachefilepath']] = [1, $folder, ''];
        try {
            lodgebook_buy_colors('`^BookCached', 100);
            self::assertSame([], array_values(array_filter($lists, static fn (string $name): bool => file_exists("$folder/datacache_$name"))));
            self::assertSame($others, array_values(array_filter($others, static fn (string $name): bool => file_exists("$folder/datacache_$name"))));
        } finally {
            [$GLOBALS['DB_USEDATACACHE'], $GLOBALS['DB_DATACACHEPATH'], $GLOBALS['datacachefilepath']] = $saved;
            $GLOBALS['datacache'] = [];
            foreach (glob("$folder/*") ?: [] as $file) unlink($file);
            rmdir($folder);
        }
    }

    public function testAHauntingsCutNameDoesNotRunOn(): void
    {
        // A haunting stores 50 letters of the haunter's name: the cut can leave a lone backtick, which the page's `0 would go to. A
        // doubled one is a backtick that shows, and stays. The game's own rule since maintenance task 89 (lib/haunt_authority.php), where
        // a name is stored and where it is said, so that a name stored before reads right too; until then this module mended it.
        require_once 'lib/haunt_authority.php';
        $this->player('BookHaunted');
        foreach (['Sir `1a`2b`' => 'Sir `1a`2b', 'Sir `1a`2b``' => 'Sir `1a`2b``', 'Sir `1a```' => 'Sir `1a``', 'Sir `1a`2b`0' => 'Sir `1a`2b`0', 'Plain' => 'Plain', '' => ''] as $stored => $printed) {
            self::assertSame($printed, resurrection_haunter_name($stored));
            if ($stored !== '') self::assertStringNotContainsString('`0', resurrection_appoencode_closed('You have been haunted by ' . $printed . '`0; as a result.'));
            // The module leaves the account's as it is.
            $GLOBALS['session']['user']['hauntedby'] = $stored;
            modulehook('everyhit-loggedin');
            self::assertSame($stored, $GLOBALS['session']['user']['hauntedby']);
        }
        // Fifty letters, whatever they take, and at every place of a cut never half a mark.
        self::assertSame(str_repeat('é', 50), resurrection_haunter_name(str_repeat('é', 58)));
        for ($n = 40; $n <= 60; $n++) {
            $name = resurrection_haunter_name(str_repeat('é', $n) . '`4Red`0 `` end of a long name');
            self::assertLessThanOrEqual(50, mb_strlen($name, 'UTF-8'));
            self::assertSame(1, preg_match('/\A(?:[^`]|`.)*\z/us', $name), $name);
        }
    }

    // The mark for the player's weapon.

    /** @return array<string, array{string, string, string}> the weapon, the text, what it prints */
    public static function marks(): array
    {
        return ['a plain name' => ['Broadsword', 'Your `w.', 'Your Broadsword.'], 'no weapon named' => ['', 'Your `w.', 'Your .'], 'a name with a color' => ['`4Red Blade', '`w', "<span class='colDkRed'>Red Blade"],
            'a name with the mark' => ['Old `w Blade', '`w', 'Old  Blade'], 'the mark alone' => ['`w', 'a`wb', 'ab'], 'the mark twice' => ['`w`w', '`w', ''], 'a doubled backtick before a w' => ['A ``w', '`w', 'A `w'],
            'a doubled backtick, then the mark' => ['A ```wB', '`w', 'A `B'], 'a backtick at its end' => ['A`', '`w', 'A`'], 'an ampersand' => ['Salt & Pepper', '`w', 'Salt &amp; Pepper']];
    }

    #[DataProvider('marks')]
    public function testTheMarkForTheWeaponPrintsTheNameWithoutThatMark(string $weapon, string $text, string $printed): void
    {
        // The mark for the player's weapon prints the weapon's name without that mark. Printed in a process of its own.
        $code = 'chdir($argv[1]); define("RESURRECTION_ENTRY", true); foreach (["constants", "translator", "output", "sanitize"] as $l) require_once "lib/$l.php"; function getsetting($n, $d) { return $n === "charset" ? "UTF-8" : $d; }'
            . ' $nestedtags = []; $session = ["user" => ["weapon" => $argv[2]]]; echo appoencode($argv[3]);';
        $process = proc_open([PHP_BINARY, '-d', 'memory_limit=64M', '-r', $code, '--', getcwd(), $weapon, $text], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        [$out, $err] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
        self::assertSame([0, ''], [proc_close($process), $err], substr($out . $err, 0, 400));
        self::assertSame($printed, $out);
    }
}
