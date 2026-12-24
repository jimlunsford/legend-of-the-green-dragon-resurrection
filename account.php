<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
/**
 * Account mail's page (Phase 6 tasks 13a, 13b and 13c, S11; docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md,
 * sections 3 and 4, and its decisions). A link in an account mail opens it with a token:
 *
 * - op=open: the token (query string t) is checked (shape, hash, unused, unexpired, at most 5 openings, the account's
 *   authversion unchanged) and exchanged for a 15-minute grant in a new session id, then a 303 to the clean address
 *   (op=reset for a recovery link, op=confirm for the others), with no body. The token is read and removed from the
 *   request before the game starts, so no page, form, session, log, saved page, referer record or restore page ever
 *   holds it. A recovery, verify or change link opens only while account mail is on.
 * - op=confirm: the grant's page (the test mail, or, task 13c, a verify or change link: the account and the address),
 *   and its POST (CSRF), which acts on the token in one transaction (lib/account_verify.php for verify and change). A
 *   visitor signed in as another account is told to log out first. After a change, a notice goes to the old verified
 *   address once the page is sent.
 * - op=resend (task 13c): the sign-in refusal of a sign-up that has not confirmed its address, behind the 10-minute
 *   grant a correct password made in login.php; its POST (CSRF) sends the verify link again, within the limits.
 * - op=forgot (task 13b): the request form while account mail is on; one line and a way to the petition while it is off.
 *   Its POST (CSRF) gets the same page whatever it matched, and the lookup, the token and the mail run after that page
 *   is complete (lib/account_recovery.php).
 * - op=reset (task 13b): the recovery grant's form, and its POST (CSRF), which sets the password in one transaction
 *   and uses up every recovery link of the account; the notice mail follows after the page. A visitor signed in as
 *   another account is told to log out first, and nothing changes.
 *
 * Every other op, every refused token and every missing grant get one fixed page, status 400, whatever the reason.
 * Every response is sent with Referrer-Policy: no-referrer, Cache-Control: no-store and X-Robots-Tag: noindex, no page
 * is kept in accounts_output, and no footer shows the page-gen time or the time to the next new day, so that every
 * forgot-password response is the same page.
 *
 * What the pages say and how they look (Maintenance task 50b, docs/history/maintenance/MAINT50B-20261223.md): each has
 * one title, its words, a form or one wide button, and one way out beside the title: Home, or for a signed-in player
 * Back to the Game, which is badnav.php and shows the page they left. No page here adds anywhere a signed-in player may
 * go: the allowed links and the return page in their account are the same after it as before.
 */
// The token, taken out of the request before anything can record it.
$resurrection_account_token = $_GET['t'] ?? null;
unset($_GET['t'], $_REQUEST['t']);
// Any other copy of the request address a server passes on (REDIRECT_QUERY_STRING, UNENCODED_URL, argv, ...), for a
// value of a token's shape (43 base64url characters), which cannot match anything else by chance.
if (is_string($resurrection_account_token) && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $resurrection_account_token) === 1) {
    array_walk_recursive($_SERVER, static function (mixed &$value) use ($resurrection_account_token): void {
        if (is_string($value) && str_contains($value, $resurrection_account_token)) $value = str_replace($resurrection_account_token, '', $value);
    });
}
$resurrection_account_op = is_string($_GET['op'] ?? null) ? $_GET['op'] : '';
$resurrection_account_clean = in_array($resurrection_account_op, ['open', 'confirm', 'forgot', 'reset', 'resend'], true) ? 'op=' . $resurrection_account_op : '';
$_SERVER['REQUEST_URI'] = 'account.php' . ($resurrection_account_clean === '' ? '' : '?' . $resurrection_account_clean);
$_SERVER['QUERY_STRING'] = $resurrection_account_clean;
define('ALLOW_ANONYMOUS', true);
define('OVERRIDE_FORCED_NAV', true);
define('RESURRECTION_SECRET_URL', true);
define('RESURRECTION_NO_KEPT_PAGE', true);
define('RESURRECTION_QUIET_FOOTER', true);
require_once 'common.php';
require_once 'lib/web_security.php';
require_once 'lib/getting_in.php';
require_once 'lib/account_mail.php';
require_once 'lib/account_recovery.php';
require_once 'lib/account_verify.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

// This page adds nowhere to go (Maintenance task 50b): saveuser() writes only what the account was loaded with, so
// without these two a signed-in player's allowed links and return page stay as the page they left had them.
unset($baseaccount['allowednavs'], $baseaccount['restorepage']);

/** The one page for a link that cannot be used, whatever the reason: the small page, with one way out. */
function resurrection_account_expired(): never {
    http_response_code(400);
    page_header('Not Now');
    output('This link has expired or was already used. Ask for a new one.');
    resurrection_small_page();
    [$link, $label] = resurrection_account_way();
    addnav($label, $link);
    page_footer();
    exit;
}

/**
 * Where a page of account.php leads back to: home for a visitor; for a signed-in player the page they left, which
 * badnav.php shows, as the Log Out page's way back does.
 *
 * @return array{0: string, 1: string} the address and what it is called
 */
function resurrection_account_way(): array {
    global $session;
    return !empty($session['loggedin']) ? ['badnav.php', 'Back to the Game'] : ['home.php', 'Home'];
}

/** The way out beside the title, the only link a page of account.php has in a menu. */
function resurrection_account_nav(): void {
    [$link, $label] = resurrection_account_way();
    resurrection_way_out($link, $label);
    addnav($label, $link);
}

/** A fixed text of these pages, translated, as HTML. */
function resurrection_account_text(string $text): string {
    return resurrection_getting_in_text(translate_inline($text));
}

/** A translated sentence as HTML with names and addresses put in, each escaped and bold: none is part of the text. */
function resurrection_account_sentence(string $text, string ...$values): string {
    $bold = array_map(static fn (string $value): string => '<strong>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>', $values);
    return (string)\Resurrection\Compatibility\LegacySprintf::format(resurrection_account_text($text), $bold);
}

/** A form's wide gold button. */
function resurrection_account_submit(string $text): string {
    return '<input type="submit" class="' . resurrection_button_class(true) . ' rz-button-big" value="' . resurrection_account_text($text) . '">';
}

/** A wide gold button that is a link. */
function resurrection_account_button(string $link, string $text, string $attributes = ''): void {
    rawoutput('<p class="rz-account-bar"><a href="' . $link . '"' . $attributes . ' class="' . resurrection_button_class(true) . ' rz-button-big">'
        . resurrection_account_text($text) . '</a></p>');
}

/** The button after a confirmation: Log In, to home, for a visitor; Back to the Game for a signed-in player. */
function resurrection_account_done_button(): void {
    global $session;
    [$link, $label] = resurrection_account_way();
    resurrection_account_button($link, !empty($session['loggedin']) ? $label : 'Log In');
}

/** The attributes of a link to the petition, opened as the header's Petition for Help is. */
function resurrection_account_petition_attributes(): string {
    return ' target="_blank" rel="noopener"' . resurrection_popup_attributes('550x300', true);
}

/** The page for a link of another account than the one signed in: nothing happens until the player logs out. */
function resurrection_account_log_out_first(): never {
    global $session;
    page_header('Log Out First');
    rawoutput('<div class="rz-account"><p class="rz-lead">'
        . resurrection_account_text("This link is for another account than the one you're playing. Log out, then open the link from the mail again. Nothing has changed.")
        . '</p>');
    // The Log Out page's own form (login.php?op=logout).
    rawoutput('<div class="rz-account-bar"><form action="login.php?op=logout" method="POST">' . resurrection_csrf_field('sign-out')
        . resurrection_account_submit('Log Out') . '</form>');
    rawoutput('<a class="rz-quietlink" href="badnav.php">' . \Resurrection\Compatibility\LegacySprintf::format(resurrection_account_text('Keep playing as %s'),
        [htmlspecialchars((string)($session['user']['login'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]) . '</a></div></div>');
    resurrection_account_nav();
    page_footer();
    exit;
}

/**
 * Why the reset refused a new password, field by field as sign-up marks them (resurrection_signup_problems()). It only
 * says why: resurrection_account_recovery_reset() has decided.
 *
 * @return array<string, string>
 */
function resurrection_account_password_problems(#[\SensitiveParameter] string $password, #[\SensitiveParameter] string $repeat): array {
    $problems = [];
    $broken = \Resurrection\Security\Passwords::broken($password);
    if ($broken !== null) $problems['pass1'] = $broken;
    if (!hash_equals($password, $repeat)) $problems['pass2'] = 'differs';
    return $problems;
}

/** One password field of the new password's form, empty always, with what is wrong with it or else its help. */
function resurrection_account_password_field(string $name, string $id, string $label, ?string $why, string $help = ''): void {
    $note = '';
    $attributes = ' autocomplete="new-password" required';
    if ($why !== null) {
        $note = resurrection_getting_in_part('fieldwhy', ['id' => $id . '-note', 'text' => resurrection_getting_in_text(resurrection_signup_why($name, $why, ''))]);
        $attributes .= ' aria-invalid="true" aria-describedby="' . $id . '-note"';
    } elseif ($help !== '') {
        $note = resurrection_getting_in_part('fieldhelp', ['id' => $id . '-note', 'text' => resurrection_account_text($help)]);
        $attributes .= ' aria-describedby="' . $id . '-note"';
    }
    rawoutput(resurrection_getting_in_part('signupfield', ['bad' => $why === null ? '' : ' rz-bad', 'label' => resurrection_account_text($label),
        'type' => 'password', 'name' => $name, 'attributes' => $attributes, 'note' => $note, 'id' => $id]));
}

/**
 * The end of a signed-in session on the page that changed its account's password: the new password has signed the
 * account out everywhere, this browser with it, so the page and what follows are a visitor's.
 */
function resurrection_account_signed_out(): void {
    global $session;
    resurrection_end_session();
    $session['loggedin'] = false;
    $session['user']['loggedin'] = false;
    $session['user']['superuser'] = 0;
    $session['user']['acctid'] = 0;
}

$op = in_array($resurrection_account_op, ['open', 'confirm', 'forgot', 'reset', 'resend'], true) ? $resurrection_account_op : '';
// A form of this page that is too old, from a signed-in player: the small page a visitor gets from
// resurrection_refuse_form(), with Try Again to the form's own page. Nothing is done, counted or saved. A visitor's
// answer stays that function's own.
if (!empty($session['loggedin'])) {
    resurrection_form_refusal(static function () use ($op): never {
        global $output, $navbysection, $navsection;
        http_response_code(403);
        header('Cache-Control: no-store');
        try {
            $output = '';
            $navbysection = [];
            $navsection = '';
            tlschema('refusal');
            page_header('Not Now');
            output(RESURRECTION_OLD_FORM);
            resurrection_small_page();
            addnav('Try Again', 'account.php' . ($op === '' ? '' : '?op=' . $op));
            tlschema();
            page_footer(false);
        } catch (Throwable) {
            // The frame could not be drawn: the plain answer.
        }
        resurrection_refuse_action(403, 'Invalid form submission.');
    });
}
if ($op === 'forgot') {
    unset($resurrection_account_token);
    $posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    page_header($posted ? 'Check Your Mail' : 'Forgot Your Password?');
    if ($posted) {
        // The same page for every request that passes CSRF, whatever it names and whatever happens to it (3.1).
        resurrection_require_post('forgot-password');
        $who = $_POST['who'] ?? null;
        unset($_POST['who'], $_REQUEST['who']);
        rawoutput('<div class="rz-account"><p class="rz-lead">' . htmlspecialchars(RESURRECTION_ACCOUNT_RECOVERY_ANSWER, ENT_QUOTES, 'UTF-8') . '</p></div>');
        resurrection_account_send_then(static function () use ($who): void { resurrection_account_recovery_request($who); }, RESURRECTION_ACCOUNT_RESPONSE_FLOOR);
    } elseif (!resurrection_account_mail_on()) {
        rawoutput('<div class="rz-account"><p class="rz-lead">' . htmlspecialchars(RESURRECTION_ACCOUNT_RECOVERY_OFF, ENT_QUOTES, 'UTF-8') . '</p>');
        resurrection_account_button('petition.php', 'Petition for Help', resurrection_account_petition_attributes());
        rawoutput('</div>');
    } else {
        rawoutput('<div class="rz-account"><form class="rz-account-form" action="account.php?op=forgot" method="POST">' . resurrection_csrf_field('forgot-password'));
        rawoutput(resurrection_getting_in_part('signupfield', ['bad' => '', 'label' => resurrection_account_text('Character name or email address'),
            'type' => 'text', 'name' => 'who', 'attributes' => ' maxlength="128" autocomplete="username" required', 'note' => '', 'id' => 'rz-forgot-who']));
        rawoutput('<p class="rz-account-bar">' . resurrection_account_submit('Email Me a Link') . '</p></form>');
        $staff = '<a href="petition.php"' . resurrection_account_petition_attributes() . '>' . resurrection_account_text('Ask the staff') . '</a>';
        rawoutput('<p class="rz-account-hint">' . \Resurrection\Compatibility\LegacySprintf::format(resurrection_account_text(
            "If your account has an address you've confirmed, a link to choose a new password goes to it. No address, or no way into it? %s to reset your password."), [$staff])
            . '</p></div>');
        addnav('', 'account.php?op=forgot');
    }
    resurrection_account_nav();
    page_footer();
}
if ($op === 'open') {
    $token = $resurrection_account_token;
    unset($resurrection_account_token);
    // Every opening is counted for the requester before the token is looked at; one held back by the limit is
    // recorded as such and not counted again. A link is opened with GET only.
    if (resurrection_account_mail_limited('open') !== null) {
        resurrection_account_mail_log('open', 'limited');
        unset($token);
        resurrection_account_expired();
    }
    resurrection_account_mail_log('open', 'counted');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        unset($token);
        resurrection_account_expired();
    }
    // A recovery, verify or change link opens only while account mail is on (section 6: links mailed earlier get the
    // expired page).
    $opened = resurrection_account_token_open($token, resurrection_account_mail_on() ? ['mailtest', 'recover', 'verify', 'email'] : ['mailtest']);
    unset($token);
    if ($opened === null) resurrection_account_expired();
    resurrection_account_grant_store($opened);
    header('Location: account.php?op=' . ($opened['purpose'] === 'recover' ? 'reset' : 'confirm'), true, 303);
    exit;
}
unset($resurrection_account_token);
if ($op === 'reset') {
    $grant = resurrection_account_grant('recover');
    if ($grant === null || !resurrection_account_mail_on()) { resurrection_account_grant_clear(); resurrection_account_expired(); }
    // The grant's token must still be live: unused, unexpired, and its account's authversion still the token's.
    $rows = db_query('SELECT a.acctid,a.login FROM ' . db_prefix('account_tokens') . ' t JOIN ' . db_prefix('accounts')
        . " a ON a.acctid=t.acctid AND a.authversion=t.authversion WHERE t.tokenid=? AND t.tokenhash=? AND t.purpose='recover' AND t.used IS NULL AND t.expires>?", true,
        [$grant['tokenid'], $grant['hash'], date('Y-m-d H:i:s')]);
    if (count($rows) !== 1) { resurrection_account_grant_clear(); resurrection_account_expired(); }
    // Someone signed in as another account (3.3, point 7): nothing happens until they log out.
    if (!empty($session['loggedin']) && (int)($session['user']['acctid'] ?? 0) !== (int)$rows[0]['acctid']) resurrection_account_log_out_first();
    $refused = false;
    $problems = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        resurrection_require_post('reset-password');
        $pass1 = is_string($_POST['pass1'] ?? null) ? $_POST['pass1'] : '';
        $pass2 = is_string($_POST['pass2'] ?? null) ? $_POST['pass2'] : '';
        unset($_POST['pass1'], $_POST['pass2'], $_REQUEST['pass1'], $_REQUEST['pass2']);
        try { $reset = resurrection_account_recovery_reset($grant, $pass1, $pass2); }
        catch (InvalidArgumentException $error) { $reset = null; $refused = true; $problems = resurrection_account_password_problems($pass1, $pass2); }
        catch (DomainException $error) { unset($pass1, $pass2); resurrection_account_grant_clear(); resurrection_account_expired(); }
        unset($pass1, $pass2);
        if ($reset !== null) {
            resurrection_account_grant_clear();
            resurrection_rotate_session();
            if (!empty($session['loggedin'])) resurrection_account_signed_out();
            page_header('Password Changed');
            rawoutput('<div class="rz-account"><p class="rz-lead">' . resurrection_account_text(
                'Log in with your new password. Every other place you were logged in has been logged out, and a notice is on its way to your address.') . '</p>');
            resurrection_account_button('home.php', 'Log In');
            rawoutput('</div>');
            resurrection_account_send_then(static function () use ($reset): void { resurrection_account_recovery_notices($reset); }, 0.0);
            resurrection_account_nav();
            page_footer();
        }
    }
    page_header('Choose a New Password');
    rawoutput('<div class="rz-account">');
    if ($refused) {
        rawoutput(resurrection_getting_in_part('formalert', ['text' => resurrection_account_text("Your password isn't changed yet. Fix what's marked below.")]));
    }
    rawoutput('<p class="rz-lead">' . resurrection_account_sentence('For %s. It signs you out everywhere else.', (string)$rows[0]['login']) . '</p>');
    rawoutput('<form class="rz-account-form" action="account.php?op=reset" method="POST">' . resurrection_csrf_field('reset-password'));
    resurrection_account_password_field('pass1', 'rz-reset-pass1', 'New password', $problems['pass1'] ?? null, 'At least 12 characters. A short sentence works.');
    resurrection_account_password_field('pass2', 'rz-reset-pass2', 'The same again', $problems['pass2'] ?? null);
    rawoutput('<p class="rz-account-bar">' . resurrection_account_submit('Save the New Password') . '</p></form></div>');
    addnav('', 'account.php?op=reset');
    resurrection_account_nav();
    page_footer();
}
if ($op === 'resend') {
    // The sign-in refusal for a sign-up that has not confirmed its address (task 13c, 4.1): only with the 10-minute
    // grant a correct password made, while account mail is on and the account is still pending.
    $acctid = resurrection_account_resend_grant();
    $rows = $acctid === null ? [] : db_query('SELECT acctid,login,emailvalidation FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$acctid]);
    if ($rows === [] || (string)$rows[0]['emailvalidation'] !== RESURRECTION_ACCOUNT_PENDING || !resurrection_account_mail_on()) {
        unset($_SESSION['account_resend']);
        resurrection_account_expired();
    }
    $said = null;
    $sent = false;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        resurrection_require_post('resend-link');
        $result = resurrection_account_verify_send((int)$rows[0]['acctid']);
        $sent = $result === 'sent';
        $said = match ($result) {
            'sent' => 'A new link is on its way to the address you signed up with. It works for 24 hours. Check your spam folder too.',
            'limited' => 'Too many links were sent for this account. Try again later.',
            default => 'The mail could not be sent. Try again later, or use Petition for Help.',
        };
    }
    page_header('Confirm Your Email Address First');
    rawoutput('<div class="rz-account">');
    if ($said !== null) {
        // What came of sending it: a sent one is news, a refused one is a refusal.
        $said = htmlspecialchars($said, ENT_QUOTES, 'UTF-8');
        rawoutput($sent ? '<p class="rz-account-said" role="status">' . $said . '</p>' : resurrection_getting_in_part('formalert', ['text' => $said]));
    }
    rawoutput('<p class="rz-lead">' . resurrection_account_sentence(
        '%s can log in once its email address is confirmed. Open the link in the mail sent when the account was made, and press Confirm on the page it shows.',
        (string)$rows[0]['login']) . '</p>');
    rawoutput('<form class="rz-account-form" action="account.php?op=resend" method="POST">' . resurrection_csrf_field('resend-link')
        . '<p class="rz-account-bar">' . resurrection_account_submit('Send the Link Again') . '</p></form></div>');
    addnav('', 'account.php?op=resend');
    resurrection_account_nav();
    page_footer();
}
if ($op !== 'confirm') resurrection_account_expired();

// A verify or change link (task 13c, 4.1 and 4.2): its page names the account and the address, and its POST confirms.
foreach (['verify', 'email'] as $purpose) {
    $grant = resurrection_account_grant($purpose);
    if ($grant === null) continue;
    $view = resurrection_account_mail_on() ? resurrection_account_confirm_view($grant) : null;
    if ($view === null) { resurrection_account_grant_clear(); resurrection_account_expired(); }
    if (!empty($session['loggedin']) && (int)($session['user']['acctid'] ?? 0) !== $view['acctid']) resurrection_account_log_out_first();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        resurrection_require_post('confirm-link');
        try { $done = resurrection_account_confirm($grant); }
        catch (DomainException $error) { resurrection_account_grant_clear(); resurrection_account_expired(); }
        resurrection_account_grant_clear();
        resurrection_rotate_session();
        page_header($purpose === 'verify' ? 'Address Confirmed' : 'Address Changed');
        $words = resurrection_account_sentence('%s belongs to %s now. If you ever lose your password, a link goes there.', $view['address'], $view['login']);
        if ($purpose === 'verify') {
            if ($done['pending']) $words .= ' ' . resurrection_account_text('You can log in now.');
        } elseif ($done['oldverified']) {
            $words .= ' ' . resurrection_account_text('A notice is on its way to the old address.');
        }
        rawoutput('<div class="rz-account"><p class="rz-lead">' . $words . '</p>');
        resurrection_account_done_button();
        rawoutput('</div>');
        if ($purpose !== 'verify' && $done['oldverified']) {
            resurrection_account_send_then(static function () use ($done): void {
                resurrection_account_email_notice($done['acctid'], $done['login'], $done['old'], true);
            }, 0.0);
        }
        resurrection_account_nav();
        page_footer();
    }
    page_header('Confirm Your Email Address');
    rawoutput('<div class="rz-account"><p class="rz-lead">' . resurrection_account_sentence($purpose === 'verify'
        ? 'Confirm %s as the address of %s? Nothing changes until you press Confirm.'
        : 'Make %s the address of %s? Nothing changes until you press Confirm.', $view['address'], $view['login']) . '</p>');
    rawoutput('<form class="rz-account-form" action="account.php?op=confirm" method="POST">' . resurrection_csrf_field('confirm-link')
        . '<p class="rz-account-bar">' . resurrection_account_submit('Confirm') . '</p></form></div>');
    addnav('', 'account.php?op=confirm');
    resurrection_account_nav();
    page_footer();
}

$grant = resurrection_account_grant('mailtest');
if ($grant === null) resurrection_account_expired();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    resurrection_require_post('confirm-link');
    try { $login = resurrection_account_mail_test_confirm($grant); }
    catch (DomainException $error) { resurrection_account_grant_clear(); resurrection_account_expired(); }
    resurrection_account_grant_clear();
    resurrection_rotate_session();
    page_header('Test Mail Confirmed');
    rawoutput('<div class="rz-account"><p class="rz-lead">' . resurrection_account_sentence(
        "The test mail reached the inbox of the account %s, and its link reached this game. That account's email address is now verified.", $login) . '</p>');
    rawoutput('<p class="rz-lead">' . resurrection_account_text('An administrator can now turn on account mail on the Account mail page.') . '</p>');
    resurrection_account_done_button();
    rawoutput('</div>');
} else {
    $rows = db_query('SELECT a.login FROM ' . db_prefix('account_tokens') . ' t JOIN ' . db_prefix('accounts') . ' a ON a.acctid=t.acctid WHERE t.tokenid=?', true, [$grant['tokenid']]);
    page_header('Confirm the Test Mail');
    rawoutput('<div class="rz-account"><p class="rz-lead">' . resurrection_account_sentence(
        'This link came in the test mail sent from the Account mail page to the address of the account %s.', (string)($rows[0]['login'] ?? '')) . '</p>');
    rawoutput('<p class="rz-lead">' . resurrection_account_text(
        "Confirming it proves that mail from the game arrives and that its links reach the game, and verifies that account's email address. Nothing changes until you press Confirm.") . '</p>');
    rawoutput('<form class="rz-account-form" action="account.php?op=confirm" method="POST">' . resurrection_csrf_field('confirm-link')
        . '<p class="rz-account-bar">' . resurrection_account_submit('Confirm') . '</p></form></div>');
}
resurrection_account_nav();
page_footer();
