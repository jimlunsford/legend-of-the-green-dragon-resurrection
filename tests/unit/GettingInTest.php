<?php
declare(strict_types=1);

namespace Resurrection\Tests;

use Dom\HTMLDocument;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * Maintenance task 49: the home page, and what an invited friend sees (referral.php, signed out). Maintenance task 50: the
 * sign-up form as it is opened; what it answers is in tests/tooling/test_sign_up_http.py. Each page is rendered
 * by the PHP CLI from a copy of the tree, as TemplateRenderTest does, on the installed test database. Every setting,
 * account and creature the tests change is put back.
 */
final class GettingInTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string LEAD = 'A free fantasy game you play in your browser. Fight in the forest, train under the masters, and get strong enough to slay the Green Dragon.';
    private const string DEFAULT_BANNER = 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.';
    private const array SETTINGS = ['homecurtime', 'homenewdaytime', 'homenewestplayer', 'newestplayer', 'loginbanner', 'allowcreation',
        'maxonline', 'OnlineCount', 'OnlineCountLast', 'requirevalidemail', 'requireemail', 'account_mail', 'account_mail_proof', 'serverurl', 'gameadminemail',
        'game_epoch', 'gameoffsetseconds', 'daysperday'];

    private string $work = '';
    private string $tree = '';
    private bool $installed = false;
    /** @var array<string, mixed>|null */
    private ?array $saved = null;
    /** @var list<int> */
    private array $players = [];

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $this->work = sys_get_temp_dir() . '/resurrection-getting-in-' . bin2hex(random_bytes(6));
        $this->tree = $this->work . '/tree';
        mkdir($this->tree . '/.sessions', 0700, true);
        mkdir($this->work . '/cache', 0700);
        $root = (string)realpath(self::ROOT);
        foreach (scandir($root) ?: [] as $entry) {
            if (!in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { symlink($root . '/' . $entry, $this->tree . '/' . $entry); }
        }
        $this->config(false);
        $state = $this->php('echo resurrection_install_state();');
        self::assertContains($state, ['empty', 'installed']);
        if ($state === 'empty') {
            [$code, $out, $err] = $this->process([PHP_BINARY, 'scripts/install.php', '--modules=none', $this->tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'GettingInAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic getting in password'] + getenv());
            self::assertSame(0, $code, $err . $out);
            $this->installed = true;
        }
        $this->saved = json_decode($this->php('$s = []; foreach (' . var_export(self::SETTINGS, true) . ' as $n) $s[$n] = db_query("SELECT value FROM settings WHERE setting=?", true, [$n]); echo json_encode($s);'), true);
        foreach (GameClock::settings() as $name => $value) { $this->set($name, $value); }
        foreach (['homecurtime' => '1', 'homenewdaytime' => '1', 'homenewestplayer' => '1', 'newestplayer' => '', 'loginbanner' => self::DEFAULT_BANNER,
            'allowcreation' => '1', 'maxonline' => '0', 'requirevalidemail' => '0', 'requireemail' => '0', 'account_mail' => '0'] as $name => $value) {
            $this->set($name, $value);
        }
    }

    protected function tearDown(): void
    {
        if ($this->saved !== null) {
            foreach ($this->players as $id) { $this->php('foreach (["accounts_output"=>"acctid","accounts"=>"acctid"] as $t=>$c) db_query("DELETE FROM $t WHERE $c=?", true, [' . $id . ']);'); }
            foreach ($this->saved as $name => $rows) {
                $this->php('db_query("DELETE FROM settings WHERE setting=?", true, [' . var_export($name, true) . ']);'
                    . ($rows === [] ? '' : 'db_query("INSERT INTO settings (setting,value) VALUES (?,?)", true, [' . var_export($name, true) . ', ' . var_export((string)$rows[0]['value'], true) . ']);'));
            }
        }
        if ($this->installed) {
            $this->php('require_once "lib/all_tables.php"; foreach (get_all_tables() as $name => $d) db_query("DROP TABLE IF EXISTS " . db_prefix($name)); db_query("DROP TABLE IF EXISTS schema_migrations");');
        }
        if ($this->work !== '') { $this->remove($this->work); }
    }

    public function testHomeAsAFreshGameShowsIt(): void
    {
        $newest = $this->player('NewestFriend', ['name' => '`^Farmgirl `&Tamsin`0', 'race' => 'Human']);
        $this->set('newestplayer', (string)$newest);
        $page = $this->get('home.php');
        $d = $this->document($page);

        self::assertSame('Welcome to Resurrection', $this->one($d, 'h1.rz-title'));
        self::assertSame('Legend of the Green Dragon: Resurrection', (string)$d->querySelector('title')?->textContent);
        self::assertSame(self::LEAD, $this->one($d, '.rz-content .rz-lead'));
        self::assertStringNotContainsString('browser based role playing game', $page);
        self::assertSame(['New Here?', 'Game Functions', 'Other Info'], $this->all($d, '.rz-navhead'));
        self::assertSame(['Create a character', 'List Warriors', 'Daily News', 'About Resurrection', 'Its Settings'], $this->all($d, '.rz-navitem .rz-navlabel'));

        self::assertSame(['New Here?', 'Already Playing?'], $this->all($d, '.rz-ways h2'));
        self::assertSame('Pick a name and a password. You\'ll be in the village in a minute.', $this->one($d, '.rz-way-new p'));
        $button = $d->querySelector('.rz-way-new a.rz-button-primary');
        self::assertSame(['create.php', 'Create a Character'], [$button?->getAttribute('href'), trim((string)$button?->textContent)]);

        $form = $d->querySelector('.rz-way-in form');
        self::assertSame(['login.php', 'POST'], [$form?->getAttribute('action'), $form?->getAttribute('method')]);
        self::assertNotNull($form?->querySelector('input[name="csrf_token"]'));
        self::assertSame(['Character name', 'Password'], $this->all($d, '.rz-way-in label'));
        foreach ([['name', 'u', 'username'], ['password', 'p', 'current-password']] as [$name, $key, $complete]) {
            $input = $d->querySelector('.rz-way-in input[name="' . $name . '"]');
            self::assertSame([$name, $key, $complete], [$input?->getAttribute('id'), $input?->getAttribute('accesskey'), $input?->getAttribute('autocomplete')]);
        }
        $submit = $d->querySelector('.rz-way-in input[type="submit"]');
        self::assertSame('Log In', $submit?->getAttribute('value'));
        self::assertStringNotContainsString('rz-button-primary', (string)$submit?->getAttribute('class'));
        self::assertNull($d->querySelector('.rz-signin-error'));
        // The fresh install's own banner is not shown.
        self::assertNull($d->querySelector('.rz-login-banner'));
        self::assertStringNotContainsString('Welcome to the realm', $page);

        // What's in the Forest: the counts the tables hold, then five creatures and the dragon, weakest first.
        $counts = json_decode($this->php('echo json_encode([db_query("SELECT COUNT(*) AS c FROM creatures")[0]["c"], db_query("SELECT COUNT(*) AS c FROM masters")[0]["c"]]);'), true);
        self::assertSame($counts[0] . ' creatures, ' . $counts[1] . ' masters and one dragon.', $this->one($d, '.rz-home-part > p'));
        $rows = json_decode($this->php('echo json_encode(db_query("SELECT creatureid,creaturename,creaturelevel FROM creatures WHERE creatureid IN (234,31,43,304,103)"));'), true);
        $by = [];
        foreach ($rows as $row) { $by[(int)$row['creatureid']] = $row; }
        $names = $levels = $pictures = [];
        foreach ([234, 31, 43, 304, 103] as $id) {
            $names[] = $by[$id]['creaturename'];
            $levels[] = 'Level ' . $by[$id]['creaturelevel'];
            $pictures[] = 'assets/portraits/creature/' . $id . '.svg';
        }
        self::assertSame([...$names, 'The Green Dragon'], $this->all($d, '.rz-foes b'));
        self::assertSame([...$levels, 'Level 18'], $this->all($d, '.rz-foes span'));
        // The dragon's level is the one the dragon fight gives it.
        self::assertStringContainsString('"creaturelevel"=>18,', (string)file_get_contents(self::ROOT . '/lib/dragon_outcomes.php'));
        $shown = [];
        foreach ($d->querySelectorAll('.rz-foes img') as $img) {
            self::assertSame(['lazy', ''], [$img->getAttribute('loading'), $img->getAttribute('alt')]);
            $shown[] = strtok($img->getAttribute('src') ?? '', '?');
        }
        self::assertSame([...$pictures, 'assets/portraits/creature/green-dragon.svg'], $shown);

        // Right Now: the time, the time to the next day with no seconds, the newest player with their portrait.
        self::assertContains('Right Now in ' . $this->php('echo getsetting("villagename", LOCATION_FIELDS);'), $this->all($d, '.rz-home-part h2'));
        self::assertSame(['Village time', 'Until next day', 'Newest player'], $this->all($d, '.rz-rightnow span'));
        $values = $this->all($d, '.rz-rightnow b');
        self::assertMatchesRegularExpression('/\A\d{1,2}:\d\d [ap]m\z/', $values[0]);
        self::assertMatchesRegularExpression('/\A\d+h \d+m\z/', $values[1]);
        self::assertSame('Farmgirl Tamsin', $values[2]);
        self::assertStringStartsWith('assets/portraits/race/human.svg', (string)$d->querySelector('.rz-rightnow-face')?->getAttribute('src'));
        // The footer's credits and attribution are as they were.
        self::assertSame(1, substr_count($page, 'Game Design and Code: Copyright &copy; 2002-2005'));
        self::assertSame(1, substr_count($page, 'class="rz-attribution"'));
        self::assertStringNotContainsString('rz-main-way', $page);
    }

    public function testEachRightNowSettingOffLeavesItsPartOut(): void
    {
        $this->set('newestplayer', (string)$this->player('NewestOne', []));
        $labels = ['homecurtime' => 'Village time', 'homenewdaytime' => 'Until next day', 'homenewestplayer' => 'Newest player'];
        foreach ($labels as $setting => $label) {
            $this->set($setting, '0');
            self::assertSame(array_values(array_diff($labels, [$label])), $this->all($this->document($this->get('home.php')), '.rz-rightnow span'), $setting);
            $this->set($setting, '1');
        }
        foreach (array_keys($labels) as $setting) { $this->set($setting, '0'); }
        $page = $this->get('home.php');
        self::assertStringNotContainsString('rz-rightnow', $page);
        self::assertStringNotContainsString('Right Now', $page);
        self::assertStringContainsString('rz-foes', $page);
    }

    public function testADeletedNewestPlayerAndADeletedCreatureAreLeftOut(): void
    {
        $this->set('newestplayer', '999999999');
        $row = json_decode($this->php('echo json_encode(db_query("SELECT * FROM creatures WHERE creatureid=31")[0]);'), true);
        $count = (int)$this->php('echo db_query("SELECT COUNT(*) AS c FROM creatures")[0]["c"];');
        try {
            $this->php('db_query("DELETE FROM creatures WHERE creatureid=31");');
            $d = $this->document($this->get('home.php'));
            self::assertSame(['Village time', 'Until next day'], $this->all($d, '.rz-rightnow span'));
            self::assertCount(5, $this->all($d, '.rz-foes b'));
            self::assertNotContains($row['creaturename'], $this->all($d, '.rz-foes b'));
            self::assertStringStartsWith(($count - 1) . ' creatures', $this->one($d, '.rz-home-part > p'));
        } finally {
            $this->php('$r = ' . var_export($row, true) . '; db_query("INSERT INTO creatures (" . implode(",", array_keys($r)) . ") VALUES (" . implode(",", array_fill(0, count($r), "?")) . ")", true, array_values($r));');
        }
    }

    public function testARefusedSignInAndATimedOutSessionStandOverTheForm(): void
    {
        $page = $this->get('home.php', '', ['message' => '`4Error, your login was incorrect`0', 'login_incorrect' => true]);
        $d = $this->document($page);
        $box = $d->querySelector('.rz-way-in > .rz-signin-error[role="alert"]');
        self::assertNotNull($box);
        self::assertSame('Error, your login was incorrect', trim((string)$box->textContent));
        self::assertLessThan(strpos($page, "<form action='login.php'"), strpos($page, 'rz-signin-error'));

        $d = $this->document($this->get('home.php', 'op=timeout'));
        self::assertSame('Your session has timed out, you must log in again.', $this->one($d, '.rz-way-in > .rz-signin-error[role="alert"]'));
    }

    public function testAFullGameShowsItsOwnMessageInTheFormsPlace(): void
    {
        $this->set('maxonline', '1');
        $this->set('OnlineCount', '5');
        $this->set('OnlineCountLast', (string)time());
        $d = $this->document($this->get('home.php'));
        self::assertNull($d->querySelector('form[action="login.php"]'));
        // Once, then what to do in the page's own color (maintenance task 50; before: twice, red and yellow).
        self::assertSame('Already Playing? Server Full! Please wait until some users have logged out.',
            trim((string)preg_replace('/\s+/', ' ', (string)$d->querySelector('.rz-way-in')?->textContent)));
        self::assertSame('Server Full!', $this->one($d, '.rz-way-in .rz-loginfull'));
        self::assertSame('Please wait until some users have logged out.', $this->one($d, '.rz-way-in > p'));
        self::assertNull($d->querySelector('.rz-way-in span'));
        // The way to a new character is as it was.
        self::assertNotNull($d->querySelector('.rz-way-new a.rz-button-primary'));
    }

    public function testWithSignUpOffThereIsNoWayToANewCharacter(): void
    {
        $this->set('allowcreation', '0');
        $page = $this->get('home.php');
        $d = $this->document($page);
        self::assertStringNotContainsString('create.php', $page);
        self::assertSame('New characters can\'t be made right now.', $this->one($d, '.rz-way-new p'));
        // Shown at every width: neither carries the class the stylesheet hides on a phone.
        self::assertNull($d->querySelector('.rz-way-new .rz-way-wide'));
        self::assertNotContains('New Here?', $this->all($d, '.rz-navhead'));
        self::assertNotContains('Create a character', $this->all($d, '.rz-navitem .rz-navlabel'));
        self::assertNotNull($d->querySelector('form[action="login.php"]'));
    }

    /** Account mail in effect: an https server URL, a real sender, a confirmed test mail for both, the switch on. */
    private function accountMailOn(): void
    {
        $this->set('serverurl', 'https://game.example.org/');
        $this->set('gameadminemail', 'game@example.org');
        $this->php('require_once "lib/account_mail.php"; savesetting("account_mail_proof", json_encode(["time" => "2026-12-01 00:00:00", "acctid" => 1,'
            . ' "fp" => resurrection_account_mail_fingerprint(resurrection_account_mail_base(), resurrection_account_mail_sender())])); savesetting("account_mail", "1");', true);
    }

    public function testAConfirmedAddressRequiredChangesTheSentence(): void
    {
        $this->accountMailOn();
        $this->set('requirevalidemail', '1');
        $d = $this->document($this->get('home.php'));
        self::assertSame('Pick a name and a password, then confirm your email address.', $this->one($d, '.rz-way-new p'));
        self::assertSame("Forgot your password?", $this->one($d, '.rz-way-in .rz-login-forgot a'));
    }

    public function testTheHostsOwnTextStandsUnderTheFormAndTheDefaultDoesNot(): void
    {
        $this->set('loginbanner', '`^Harvest week`0 starts <b>soon</b>.');
        $page = $this->get('home.php');
        $d = $this->document($page);
        self::assertSame('Harvest week starts <b>soon</b>.', $this->one($d, '.rz-way-in > .rz-login-banner'));
        self::assertNotNull($d->querySelector('.rz-login-banner span.colLtYellow'));
        self::assertGreaterThan(strpos($page, '</form>'), strpos($page, 'rz-login-banner'));
        foreach ([self::DEFAULT_BANNER, ''] as $banner) {
            $this->set('loginbanner', $banner);
            self::assertStringNotContainsString('rz-login-banner', $this->get('home.php'), $banner);
        }
    }

    public function testAHostsOlderTemplateStillGivesAWholeHomePage(): void
    {
        $template = (string)file_get_contents(self::ROOT . '/templates/resurrection.htm');
        $old = preg_replace('/^<!--!(?:lead|bigbutton|waynew|waynewclosed|forest|foe|rightnow|rightnowitem|invitefrom|invitefromportrait|invitegoon'
            . '|invitegoonclosed|formalert|signupstart|signupfield|fieldhelp|fieldwhy|signuppick|signupend)-->.*\n/m', '', $template, -1, $removed);
        self::assertSame(19, $removed);
        self::assertNotSame($template, $old);
        unlink($this->tree . '/templates');
        mkdir($this->tree . '/templates');
        file_put_contents($this->tree . '/templates/resurrection.htm', $old);
        $page = $this->get('home.php');
        self::assertStringNotContainsString('rz-safe-frame', $page);
        self::assertStringNotContainsString('template part', $page);
        $d = $this->document($page);
        self::assertSame(self::LEAD, $this->one($d, '.rz-lead'));
        self::assertNotNull($d->querySelector('form[action="login.php"] input[name="password"]'));
        self::assertNotNull($d->querySelector('.rz-way-new a.rz-button-primary'));
        self::assertCount(6, $this->all($d, '.rz-foes b'));
        // Signing up, and the invitation with sign-up off, are as whole (maintenance task 50): the form is the one the
        // game's own template gives, part for part.
        $older = $this->signUpForm($this->get('create.php'));
        unlink($this->tree . '/templates/resurrection.htm');
        file_put_contents($this->tree . '/templates/resurrection.htm', $template);
        self::assertSame($this->signUpForm($this->get('create.php')), $older);
        file_put_contents($this->tree . '/templates/resurrection.htm', $old);
        $this->set('allowcreation', '0');
        self::assertSame("New characters can't be made right now.", $this->one($this->document($this->get('referral.php')), '.rz-goon > p'));
    }

    /** The sign-up form's markup, without its token. */
    private function signUpForm(string $page): string
    {
        self::assertStringNotContainsString('rz-safe-frame', $page);
        self::assertStringNotContainsString('template part', $page);
        $start = strpos($page, '<form class="rz-signup"');
        self::assertNotFalse($start);
        return (string)preg_replace('/name="csrf_token" value="[a-f0-9]{64}"/', '', substr($page, $start, (int)strpos($page, '</main>') - $start));
    }

    public function testTheSignUpForm(): void
    {
        $page = $this->get('create.php', 'r=Rowan');
        $d = $this->document($page);
        self::assertSame('Create a Character', $this->one($d, 'h1.rz-title'));
        self::assertSame('Create a Character | Legend of the Green Dragon: Resurrection', (string)$d->querySelector('title')?->textContent);
        self::assertStringContainsString('class="rz-scene"', $page);
        // The menu's one link, and the one under the form, which keeps the invitation.
        self::assertSame(['Login'], $this->all($d, '.rz-navitem .rz-navlabel'));
        self::assertSame('Already have a character? Log in', $this->one($d, '.rz-content > a'));
        self::assertSame('home.php?r=Rowan', $d->querySelector('.rz-content > a')?->getAttribute('href'));
        $form = $d->querySelector('form.rz-signup');
        self::assertSame(['create.php?op=create&r=Rowan', 'POST'], [$form?->getAttribute('action'), $form?->getAttribute('method')]);
        // The names it posts, in order; every field empty, neither box picked, each asked for but the address.
        $posted = $asked = [];
        foreach ($form?->querySelectorAll('input[name]') ?? [] as $input) {
            $posted[] = $input->getAttribute('name');
            $asked[] = $input->hasAttribute('required');
            self::assertFalse($input->hasAttribute('checked'));
            self::assertFalse($input->hasAttribute('aria-invalid'));
            if (!in_array($input->getAttribute('name'), ['csrf_token', 'sex'], true)) self::assertFalse($input->hasAttribute('value'));
        }
        self::assertSame(['csrf_token', 'name', 'pass1', 'pass2', 'email', 'sex', 'sex'], $posted);
        self::assertSame([false, true, true, true, false, true, true], $asked);
        self::assertSame(['Character Name', 'Password', 'Password, Again', 'Email (Optional)'], $this->all($d, '.rz-signup > .rz-field > label'));
        self::assertSame(['Your Character Is'], $this->all($d, '.rz-signup > fieldset > legend'));
        self::assertSame(['Female', 'Male'], $this->all($d, '.rz-pick > label'));
        self::assertSame(['1', '0'], array_map(static fn ($input): ?string => $input->getAttribute('value'), iterator_to_array($d->querySelectorAll('.rz-pick > label > input[type="radio"]'))));
        $button = $form?->querySelector('input[type="submit"]');
        self::assertSame(['Create Your Character', 'button rz-button-primary rz-button-big'], [$button?->getAttribute('value'), $button?->getAttribute('class')]);
        self::assertSame(['3 to 25 letters and numbers. Others see it.', 'At least 12 characters. A short sentence works.'], $this->all($d, '.rz-help'));
        $this->assertTied($d);
        self::assertStringNotContainsString('role="alert"', $page);
        self::assertSame(1, substr_count($page, 'Game Design and Code: Copyright &copy; 2002-2005'));
        self::assertSame(1, substr_count($page, 'class="rz-attribution"'));

        // The address, by what the game does with it.
        $this->set('requireemail', '1');
        $email = function (): array {
            $d = $this->document($this->get('create.php'));
            $this->assertTied($d);
            $input = $d->querySelector('#create-email');
            return [$this->all($d, 'label[for="create-email"]')[0], (bool)$input?->hasAttribute('required'), $d->querySelector('#create-email-note')?->textContent];
        };
        self::assertSame(['Email', true, null], $email());
        $this->set('requireemail', '0');
        $this->accountMailOn();
        self::assertSame(['Email (Optional)', false, 'The only way to reset a lost password.'], $email());
        $this->set('requirevalidemail', '1');
        self::assertSame(['Email', true, "A link to confirm it is mailed there. You can log in once it's confirmed."], $email());
        // While account mail is off, requirevalidemail reads as off.
        $this->set('account_mail', '0');
        self::assertSame(['Email (Optional)', false, null], $email());
    }

    /** Each field has its own label over it, and aria-describedby names a line that is there, inside the field. */
    private function assertTied(HTMLDocument $d): void
    {
        foreach ($d->querySelectorAll('.rz-signup .rz-field') as $field) {
            $input = $field->querySelector('input');
            self::assertSame($input?->getAttribute('id'), $field->querySelector('label')?->getAttribute('for'));
            $note = $field->querySelector('p');
            self::assertSame($note?->getAttribute('id'), $input?->getAttribute('aria-describedby'));
        }
        $ids = array_map(static fn ($element): ?string => $element->getAttribute('id'), iterator_to_array($d->querySelectorAll('[id]')));
        self::assertSame(array_unique($ids), $ids);
    }

    public function testSigningUpGoesThroughTheTranslator(): void
    {
        $texts = ['Create a Character' => 'Titel', 'Character Name' => 'Name hier', 'Your Character Is' => 'Du bist', 'Create Your Character' => 'Los'];
        try {
            foreach ($texts as $from => $to) {
                $this->php('db_query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)", true, ["en", "create", ' . var_export($from, true) . ', ' . var_export($to, true) . ', "SigningUp", "1"]);');
            }
            $d = $this->document($this->get('create.php', 'r=Rowan'));
            self::assertSame(array_values($texts), [$this->one($d, 'h1.rz-title'), $this->all($d, '.rz-field > label')[0], $this->one($d, 'legend'), (string)$d->querySelector('.rz-signup input[type="submit"]')?->getAttribute('value')]);
        } finally {
            $this->php('db_query("DELETE FROM translations WHERE author=?", true, ["SigningUp"]);');
        }
    }

    public function testHomeAndTheVillageNeverReadEachOthersCachedNewestPlayer(): void
    {
        $newest = $this->player('CachedFriend', ['name' => 'Farmboy Cachefriend', 'race' => 'Human']);
        $viewer = $this->player('CacheViewer', []);
        $this->set('newestplayer', (string)$newest);
        $version = (int)$this->php('echo db_query("SELECT authversion FROM accounts WHERE acctid=?", true, [' . $viewer . '])[0]["authversion"];');
        $village = function () use ($viewer, $version): string {
            $this->php('db_query("UPDATE accounts SET allowednavs=?, restorepage=?, loggedin=1, laston=?, lasthit=? WHERE acctid=?", true, [serialize(["village.php" => true]), "village.php", date("Y-m-d H:i:s"), date("Y-m-d H:i:s", time() + 60), ' . $viewer . ']);');
            return $this->get('village.php', '', null, ['acctid' => $viewer, 'authversion' => $version]);
        };
        foreach (['village first', 'home first'] as $order) {
            $this->remove($this->work . '/cache');
            mkdir($this->work . '/cache', 0700);
            $this->config(true);
            if ($order === 'village first') { $village(); }
            $home = $this->document($this->get('home.php'));
            $seen = $village();
            self::assertSame('Farmboy Cachefriend', $this->all($home, '.rz-rightnow b')[2], $order);
            self::assertStringStartsWith('assets/portraits/race/human.svg', (string)$home->querySelector('.rz-rightnow-face')?->getAttribute('src'), $order);
            self::assertStringContainsString('Cachefriend', $seen, $order);
            self::assertStringNotContainsString('Warning', $seen, $order);
            // Each query home repeats for a visitor is cached: a change in the tables is not seen at once.
            $this->config(false);
            $old = $this->php('echo db_query("SELECT creaturename FROM creatures WHERE creatureid=43")[0]["creaturename"];');
            $this->config(true);
            try {
                $this->php('db_query("UPDATE creatures SET creaturename=? WHERE creatureid=43", true, ["Renamed Foe"]); db_query("UPDATE accounts SET name=? WHERE acctid=?", true, ["Renamed Friend", ' . $newest . ']);');
                $again = $this->document($this->get('home.php'));
                self::assertContains($old, $this->all($again, '.rz-foes b'), $order);
                self::assertSame('Farmboy Cachefriend', $this->all($again, '.rz-rightnow b')[2], $order);
            } finally {
                $this->php('db_query("UPDATE creatures SET creaturename=? WHERE creatureid=43", true, [' . var_export($old, true) . ']); db_query("UPDATE accounts SET name=? WHERE acctid=?", true, ["Farmboy Cachefriend", ' . $newest . ']);');
            }
        }
    }

    public function testAnInvitationNamesWhoAskedAndKeepsItsWayIn(): void
    {
        $this->player('Rowan', ['name' => '`^Yeoman `&Rowan`0', 'race' => 'Human', 'level' => 8, 'dragonkills' => 1]);
        $page = $this->get('referral.php', 'r=Rowan');
        $d = $this->document($page);
        self::assertSame('Yeoman Rowan Invites You', $this->one($d, 'h1.rz-title'));
        self::assertSame('Yeoman Rowan Invites You | Legend of the Green Dragon: Resurrection', (string)$d->querySelector('title')?->textContent);
        self::assertSame(self::LEAD, $this->one($d, '.rz-lead'));
        self::assertSame(['Yeoman Rowan', 'Level 8 Human, 1 dragon kill'], [$this->one($d, '.rz-from b'), $this->one($d, '.rz-from span')]);
        self::assertStringStartsWith('assets/portraits/race/human.svg', (string)$d->querySelector('.rz-from img')?->getAttribute('src'));
        self::assertSame('create.php?r=Rowan', $d->querySelector('.rz-goon a.rz-button-primary')?->getAttribute('href'));
        self::assertSame('Create a Character', $this->one($d, '.rz-goon a.rz-button-primary'));
        $around = $d->querySelector('.rz-goon a.rz-quietlink');
        self::assertSame(['home.php?r=Rowan', 'Look around first'], [$around?->getAttribute('href'), trim((string)$around?->textContent)]);
        self::assertStringNotContainsString('Legend of the Red Dragon', $page);
        // No picture, no menu, and the way out "Home" beside the title.
        self::assertStringNotContainsString('rz-scene', $page);
        self::assertNull($d->querySelector('nav.rz-nav'));
        self::assertSame(1, substr_count($page, 'class="rz-wayout"'));
        $way = $d->querySelector('main.rz-main-way > h1.rz-title + a.rz-wayout');
        // The address is the nav's own, with no counter: a visitor's have none (Maintenance task 88).
        self::assertSame('home.php', $way?->getAttribute('href'));
        self::assertSame('Home', trim((string)$way?->textContent));
        self::assertStringNotContainsString('href="#rz-nav"', $page);

        // r goes with the visitor from the invitation, through home, to both of its links to create.php.
        parse_str((string)parse_url((string)$around?->getAttribute('href'), PHP_URL_QUERY), $query);
        $home = $this->document($this->get('home.php', http_build_query($query)));
        self::assertSame('create.php?r=Rowan', $home->querySelector('.rz-way-new a.rz-button-primary')?->getAttribute('href'));
        self::assertSame('create.php?r=Rowan', $home->querySelector('nav.rz-nav a[href^="create.php"]')?->getAttribute('href'));

        // No dragon kills, then no race yet, with the unknown portrait.
        $this->php('db_query("UPDATE accounts SET dragonkills=0 WHERE login=?", true, ["Rowan"]);');
        self::assertSame('Level 8 Human', $this->one($this->document($this->get('referral.php', 'r=Rowan')), '.rz-from span'));
        $this->php('db_query("UPDATE accounts SET level=1, race=? WHERE login=?", true, ["0", "Rowan"]);');
        $d = $this->document($this->get('referral.php', 'r=Rowan'));
        self::assertSame('Level 1', $this->one($d, '.rz-from span'));
        self::assertStringStartsWith('assets/portraits/race/unknown.svg', (string)$d->querySelector('.rz-from img')?->getAttribute('src'));
    }

    public function testAnInvitationThatNamesNobodySaysNothingAboutIt(): void
    {
        $this->player('LockedOne', ['locked' => 1]);
        foreach (['' => null, 'r=LockedOne' => 'LockedOne', 'r=NobodyHere' => 'NobodyHere',
            'r=' . rawurlencode('"><script>x</script>') => null, 'r%5B%5D=x' => null] as $query => $carried) {
            $page = $this->get('referral.php', (string)$query);
            $d = $this->document($page);
            self::assertSame('Welcome to Resurrection', $this->one($d, 'h1.rz-title'), (string)$query);
            self::assertSame(self::LEAD, $this->one($d, '.rz-lead'));
            self::assertNull($d->querySelector('.rz-from'), (string)$query);
            self::assertNull($d->querySelector('.rz-content script'));
            self::assertStringNotContainsString('<script>x', $page);
            $tail = $carried === null ? '' : '?r=' . $carried;
            self::assertSame(['create.php' . $tail, 'home.php' . $tail], [
                $d->querySelector('.rz-goon a.rz-button-primary')?->getAttribute('href'),
                $d->querySelector('.rz-goon a.rz-quietlink')?->getAttribute('href')], (string)$query);
        }
        // Home passes on only what a login could be.
        $page = $this->get('home.php', 'r=' . rawurlencode('"><b>x'));
        self::assertStringNotContainsString('create.php?r=', $page);
    }

    public function testASignedOutPageShowsAWayOutOnlyWhenItNamesItsOnlyLink(): void
    {
        foreach (['alone' => '', 'beside another' => 'addnav("Daily News", "news.php");', 'not named' => null] as $label => $other) {
            file_put_contents($this->tree . '/probe.php', "<?php\ndefine('RESURRECTION_ENTRY', true); require_once __DIR__ . '/src/autoload.php';\n"
                . "define('ALLOW_ANONYMOUS', true); require_once 'common.php'; tlschema('probe');\n"
                . 'page_header("Probe"); addnav("Home", "home.php"); ' . ($other ?? '')
                . ($other === null ? '' : ' resurrection_way_out("home.php", "Home");') . " page_footer();\n");
            $page = $this->get('probe.php');
            self::assertSame($label === 'alone' ? 1 : 0, substr_count($page, 'class="rz-wayout"'), $label);
            self::assertSame($label === 'alone' ? 0 : 1, substr_count($page, 'class="rz-nav"'), $label);
        }
    }

    /** @param array<string, mixed> $columns @return int the new account */
    private function player(string $login, array $columns): int
    {
        $id = (int)$this->php('require_once "lib/accounts.php"; echo resurrection_create_account(' . var_export($login, true) . ', "Synthetic getting in player password");');
        self::assertGreaterThan(0, $id);
        $this->players[] = $id;
        foreach ($columns as $column => $value) {
            $this->php('db_query("UPDATE accounts SET ' . $column . '=? WHERE acctid=?", true, [' . var_export($value, true) . ', ' . $id . ']);');
        }
        return $id;
    }

    private function set(string $name, string $value): void
    {
        $this->php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');');
    }

    private function config(bool $cache): void
    {
        file_put_contents($this->tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => (string)getenv('RESURRECTION_TEST_DB_HOST'),
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => $cache ? 1 : 0,
            'DB_DATACACHEPATH' => $cache ? $this->work . '/cache' : '']));
        chmod($this->tree . '/dbconnect.php', 0600);
    }

    private function document(string $page): HTMLDocument
    {
        return HTMLDocument::createFromString($page, LIBXML_NOERROR);
    }

    private function one(HTMLDocument $d, string $selector): string
    {
        $found = $this->all($d, $selector);
        self::assertCount(1, $found, $selector);
        return $found[0];
    }

    /** @return list<string> */
    private function all(HTMLDocument $d, string $selector): array
    {
        $texts = [];
        foreach ($d->querySelectorAll($selector) as $element) { $texts[] = trim((string)$element->textContent); }
        return $texts;
    }

    /**
     * One GET, rendered by the PHP CLI. $state is what a signed-out visitor's session holds; $player signs the request
     * in as that account.
     *
     * @param array<string, mixed>|null $state
     * @param array{acctid: int, authversion: int}|null $player
     */
    private function get(string $script, string $query = '', ?array $state = null, ?array $player = null): string
    {
        parse_str($query, $get);
        $session = '';
        if ($player !== null) {
            $session = "\$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$player['acctid']}, 'loggedin' => true]],\n"
                . "    'auth_version' => {$player['authversion']}, 'auth_privileges' => 0];\n";
        } elseif ($state !== null) {
            $session = "\$_SESSION = ['session' => " . var_export($state, true) . "];\n";
        }
        if ($session !== '') { $session = "session_save_path(" . var_export($this->tree . '/.sessions', true) . "); session_start();\n" . $session; }
        file_put_contents($this->work . '/page.php', "<?php\n"
            . "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export('/' . $script . ($query === '' ? '' : '?' . $query), true)
            . ", 'QUERY_STRING' => " . var_export($query, true) . ", 'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80',\n"
            . "    'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'] + \$_SERVER;\n"
            . "\$_GET = " . var_export($get, true) . ";\n\$_COOKIE = ['lgi' => str_repeat('a', 32)];\n" . $session . "require '$script';\n");
        [$code, $out, $err] = $this->process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . $this->tree . '/.sessions', $this->work . '/page.php'], $this->tree);
        self::assertSame(0, $code, $script . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $script);
        self::assertDoesNotMatchRegularExpression('/(?:Fatal error|Warning:|Deprecated:|template part)/', $out, $script);
        return $out;
    }

    private function php(string $code, bool $assert = true): string
    {
        $preamble = 'set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });'
            . ' require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = $this->process([PHP_BINARY, '-r', $preamble . ' ' . $code], $this->tree);
        if ($assert) { self::assertSame([0, ''], [$exit, $err], $err . $out); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        self::assertIsResource($process);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { $this->remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
