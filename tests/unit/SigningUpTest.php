<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Passwords;

/**
 * Signing up (maintenance task 50): which rule a password breaks, everything a sign-up's form holds that has to change,
 * who invited a player, which accounts may sign in, when the game is full, and the parts that must stay one: the one
 * sign-in login.php and create.php share, and the checks of resurrection_require_post(). The pages are in GettingInTest
 * (as the CLI renders them) and tests/tooling/test_sign_up_http.py.
 *
 * It runs on the installed test database FreshInstallTest leaves, so its name sorts after FreshInstallTest's. Every
 * account it makes is removed and every setting it changes put back.
 */
final class SigningUpTest extends TestCase
{
    use AccountMailFixture;

    private const string PASSWORD = 'Synthetic signing up phrase';
    private const array SETTINGS = ['soap', 'maxonline', 'OnlineCount', 'OnlineCountLast', 'requirevalidemail', 'enabletranslation'];

    /** @var array<string, string|null> */
    private array $saved = [];

    public static function setUpBeforeClass(): void
    {
        self::loadAccountMail();
        require_once 'lib/arrayutil.php';
        require_once 'lib/censor.php';
        require_once 'lib/accounts.php';
        require_once 'lib/sign_in.php';
        require_once 'lib/getting_in.php';
    }

    protected function tearDown(): void
    {
        if ($this->saved !== []) {
            db_query("DELETE FROM accounts_output WHERE acctid IN (SELECT acctid FROM accounts WHERE login LIKE 'SigningUp%')");
            db_query("DELETE FROM accounts WHERE login LIKE 'SigningUp%'");
            self::settings($this->saved);
            $this->saved = [];
        }
        $this->restoreAccountMailFixture();
        parent::tearDown();
    }

    private function connect(): void
    {
        $this->connectAccountMail();
        foreach (self::SETTINGS as $name) {
            $rows = db_query('SELECT value FROM settings WHERE setting=?', true, [$name]);
            $this->saved[$name] = $rows === [] ? null : (string)$rows[0]['value'];
        }
        $GLOBALS['session'] = ['user' => ['acctid' => 0, 'superuser' => 0], 'loggedin' => false];
        // The texts as they are written: this process has no page, and so no language.
        self::settings(['soap' => 1, 'account_mail' => 0, 'enabletranslation' => 0]);
    }

    public function testWhichRuleAPasswordBreaks(): void
    {
        $accent = "\u{e9}";
        foreach (['' => 'short', 'a' . "\0" => 'short', str_repeat('a', 11) => 'short', str_repeat('a', 12) => null, str_repeat('a', 72) => null,
            str_repeat('a', 73) => 'long', str_repeat($accent, 5) => 'short', str_repeat($accent, 6) => null, str_repeat($accent, 36) => null,
            str_repeat($accent, 37) => 'long', "Synthetic\0with a NUL" => 'long'] as $password => $rule) {
            $password = (string)$password;
            self::assertSame($rule, Passwords::broken($password), bin2hex($password));
            // The rule that hashes is the same one, and its message is as it was.
            try { $hashed = Passwords::hash($password) !== ''; }
            catch (\InvalidArgumentException $error) {
                $hashed = false;
                self::assertSame('Password must contain 12 to 72 bytes and no NUL characters.', $error->getMessage());
            }
            self::assertSame($rule === null, $hashed, bin2hex($password));
        }
    }

    public function testEveryProblemIsFoundInOnePass(): void
    {
        $this->connect();
        resurrection_create_account('SigningUpTaken', self::PASSWORD, 'taken@example.org');
        $good = ['name' => 'SigningUpNew', 'pass1' => self::PASSWORD, 'pass2' => self::PASSWORD, 'email' => '', 'sex' => '0'];
        self::assertSame([], resurrection_signup_problems($good, false, false));
        foreach ([[['name' => 'x'], ['name' => 'shape']], [['name' => ['SigningUpNew']], ['name' => 'shape']], [['name' => "SigningUpNew\n"], ['name' => 'shape']],
            [['name' => 'SigningUpTaken'], ['name' => 'taken']], [['name' => 'signinguptaken'], ['name' => 'taken']],
            [['pass1' => 'short', 'pass2' => 'short'], ['pass1' => 'short']], [['pass1' => str_repeat('a', 73), 'pass2' => str_repeat('a', 73)], ['pass1' => 'long']],
            [['pass2' => self::PASSWORD . ' '], ['pass2' => 'differs']], [['email' => 'x'], ['email' => 'invalid']], [['email' => ['a@example.org']], ['email' => 'invalid']],
            [['sex' => ''], ['sex' => 'none']], [['sex' => '2'], ['sex' => 'none']], [['sex' => 1], ['sex' => 'none']]] as [$change, $problems]) {
            self::assertSame($problems, resurrection_signup_problems([...$good, ...$change], false, false), json_encode($change) ?: '');
        }
        $bad = array_diff_key([...$good, 'name' => '1', 'pass1' => 'one', 'pass2' => 'two'], ['sex' => 1]);
        self::assertSame(['name' => 'shape', 'pass1' => 'short', 'pass2' => 'differs', 'email' => 'missing', 'sex' => 'none'], resurrection_signup_problems($bad, true, false));
        self::assertSame(['name' => 'shape', 'pass1' => 'short', 'email' => 'missing', 'sex' => 'none'], resurrection_signup_problems([], true, true));
        // An address another account has is never one of them, and one mail cannot go to is only where a link is mailed.
        self::assertSame([], resurrection_signup_problems([...$good, 'email' => 'taken@example.org'], true, true));
        $quoted = [...$good, 'email' => '"quoted"@example.org'];
        self::assertSame([], resurrection_signup_problems($quoted, true, false));
        self::assertSame(['email' => 'invalid'], resurrection_signup_problems($quoted, true, true));
        // A word the filter refuses, only while the filter is on.
        $word = current(array_filter(explode(' ', (string)db_query("SELECT words FROM nastywords WHERE type='nasty'")[0]['words']), static fn (string $w): bool => preg_match('/\A[a-z]{4,20}\z/', $w) === 1));
        self::assertIsString($word);
        self::assertSame(['name' => 'word'], resurrection_signup_problems([...$good, 'name' => $word], false, false));
        self::settings(['soap' => 0]);
        self::assertSame([], resurrection_signup_problems([...$good, 'name' => $word], false, false));
    }

    public function testEveryReasonHasItsSentence(): void
    {
        $this->connect();
        foreach (['name' => ['shape', 'word', 'taken'], 'pass1' => ['short', 'long'], 'pass2' => ['differs'], 'email' => ['missing', 'invalid'], 'sex' => ['none']] as $field => $reasons) {
            foreach ($reasons as $reason) self::assertNotSame('', resurrection_signup_why($field, $reason, 'Rowan'), "$field $reason");
        }
        self::assertSame('Rowan is taken. Try another name.', resurrection_signup_why('name', 'taken', 'Rowan'));
        foreach ([1 => 'the one thing marked', 2 => 'the two things marked', 3 => 'the three things marked', 4 => 'the four things marked', 5 => 'the five things marked', 6 => "what's marked"] as $count => $words) {
            self::assertSame("Your character isn't made yet. Fix $words below, and type the password again.", resurrection_signup_marked($count));
        }
    }

    public function testWhoInvitedIsStoredOnlyWhenGiven(): void
    {
        $this->connect();
        $host = resurrection_create_account('SigningUpHost', self::PASSWORD);
        $friend = resurrection_create_account('SigningUpFriend', self::PASSWORD, '', 0, false, $host);
        $referer = static fn (int $id): int => (int)db_query('SELECT referer FROM accounts WHERE acctid=?', true, [$id])[0]['referer'];
        self::assertSame([0, $host], [$referer($host), $referer($friend)]);
        // r names a player who is not locked, in any letter case, or nobody.
        self::assertSame($host, resurrection_invitation_account(resurrection_invitation_login('signinguphost')));
        foreach ([null, 'NobodyHere', "x' OR '1'='1", ['SigningUpHost'], ''] as $r) self::assertSame(0, resurrection_invitation_account(resurrection_invitation_login($r)));
        db_query('UPDATE accounts SET locked=1 WHERE acctid=?', true, [$host]);
        self::assertSame(0, resurrection_invitation_account('SigningUpHost'));
    }

    public function testAnAccountIsHeldBackExactlyWhereTheSignInRefusesIt(): void
    {
        $this->connect();
        $id = resurrection_create_account('SigningUpHeld', self::PASSWORD);
        $proof = json_encode(['time' => '2026-11-12 10:00:00', 'acctid' => 1, 'fp' => resurrection_account_mail_fingerprint('https://game.example.org/', 'game@example.org')]);
        foreach ([0, 1] as $mail) {
            self::ready();
            self::settings(['account_mail' => $mail, 'account_mail_proof' => $proof]);
            self::assertSame((bool)$mail, resurrection_account_mail_on());
            foreach ([0, 1] as $locked) {
                foreach (['', 'rz-pending', 'waiting'] as $marker) {
                    db_query('UPDATE accounts SET locked=?,emailvalidation=? WHERE acctid=?', true, [$locked, $marker, $id]);
                    $refused = resurrection_sign_in_check('SigningUpHeld', self::PASSWORD)['account'] === false;
                    self::assertSame($refused, resurrection_sign_in_held(db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0]), "mail $mail, locked $locked, '$marker'");
                }
            }
        }
    }

    public function testWhenTheGameIsFull(): void
    {
        $this->connect();
        foreach ([[0, 0, false], [0, 9, false], [1, 0, false], [1, 1, true], [5, 4, false], [5, 5, true], [5, 6, true]] as [$most, $online, $full]) {
            self::settings(['maxonline' => $most]);
            self::assertSame($full, resurrection_game_full($online), "$online of $most");
        }
        // The count: the stored one for a minute, then taken again by home.php's own rule.
        self::settings(['OnlineCount' => 7, 'OnlineCountLast' => time()]);
        self::assertSame(7, resurrection_online_count());
        self::settings(['OnlineCountLast' => time() - 3600]);
        $online = static fn (): int => (int)db_query('SELECT COUNT(*) AS n FROM accounts WHERE locked=0 AND loggedin=1 AND laston>?', true, [date('Y-m-d H:i:s', time() - (int)getsetting('LOGINTIMEOUT', 900))])[0]['n'];
        $before = $online();
        self::assertSame($before, resurrection_online_count());
        self::assertSame((string)$before, (string)db_query("SELECT value FROM settings WHERE setting='OnlineCount'")[0]['value']);
        foreach (['Playing' => [1, 0, 60], 'Away' => [1, 0, 86400], 'Locked' => [1, 1, 60], 'Out' => [0, 0, 60]] as $name => [$loggedin, $locked, $age]) {
            $id = resurrection_create_account('SigningUp' . $name, self::PASSWORD);
            db_query('UPDATE accounts SET loggedin=?,locked=?,laston=? WHERE acctid=?', true, [$loggedin, $locked, date('Y-m-d H:i:s', time() - $age), $id]);
        }
        self::settings(['OnlineCountLast' => time() - 3600]);
        self::assertSame($before + 1, resurrection_online_count());
        // home.php and create.php ask the one rule.
        foreach (['home.php', 'create.php'] as $page) self::assertSame(1, substr_count((string)file_get_contents($page), 'resurrection_game_full('), $page);
        self::assertStringNotContainsString('"maxonline"', (string)file_get_contents('home.php'));
    }

    public function testThereIsOneSignIn(): void
    {
        // Only lib/sign_in.php begins a login, and only login.php and create.php call it, once each.
        $begin = $calls = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator('.', \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', 'tests', '.git', '.phpstan-cache'], true))) as $file) {
            if ($file->getExtension() !== 'php') continue;
            $code = implode('', array_map(static fn (\PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text, \PhpToken::tokenize((string)file_get_contents($file->getPathname()))));
            $path = ltrim(str_replace('\\', '/', $file->getPathname()), './');
            if (($n = preg_match_all('/(?<!function )resurrection_begin_login\(/', $code)) > 0) $begin[$path] = $n;
            if (($n = preg_match_all('/(?<!function )resurrection_sign_in\(/', $code)) > 0) $calls[$path] = $n;
        }
        ksort($calls);
        self::assertSame(['lib/sign_in.php' => 1], $begin);
        self::assertSame(['create.php' => 1, 'login.php' => 1], $calls);
    }

    public function testTheChecksOnAFormsTokenAreAsTheyWere(): void
    {
        $source = (string)file_get_contents('lib/web_security.php');
        $start = strpos($source, 'function resurrection_require_post(');
        self::assertNotFalse($start);
        $body = substr($source, $start, (int)strpos($source, "\n}\n", $start) - $start + 3);
        // Byte for byte as at 82ffa6f, but for the call that refuses.
        self::assertSame(2, substr_count($body, 'resurrection_refuse_form($purpose);'));
        self::assertSame('ee197f324685c3f2', substr(hash('sha256', str_replace('resurrection_refuse_form($purpose);', "resurrection_refuse_action(403, 'Invalid form submission.');", $body)), 0, 16));
        // Each form of login.php, create.php and account.php has its own page to go back to, and nothing else has one.
        $purposes = [];
        foreach (['login.php', 'create.php', 'account.php'] as $page) {
            preg_match_all("/resurrection_require_post\\('([a-z-]+)'\\)/", (string)file_get_contents($page), $found);
            $purposes = [...$purposes, ...$found[1]];
        }
        $listed = array_keys(RESURRECTION_FORM_PAGES);
        sort($listed);
        $purposes = array_values(array_unique($purposes));
        sort($purposes);
        self::assertSame($purposes, $listed);
        foreach (RESURRECTION_FORM_PAGES as $purpose => $address) self::assertMatchesRegularExpression('/\A(?:home|create|account)\.php(?:\?op=(?:forgot|reset|resend|confirm))?\z/', $address, $purpose);
    }
}
