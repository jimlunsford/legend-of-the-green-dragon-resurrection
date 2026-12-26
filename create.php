<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// Keep the historical renderer and account/module boundaries.
define('ALLOW_ANONYMOUS', true);
require_once 'common.php';
require_once 'lib/http.php';
require_once 'lib/accounts.php';
require_once 'lib/checkban.php';
require_once 'lib/web_security.php';
require_once 'lib/account_verify.php';
require_once 'lib/account_recovery.php';
require_once 'lib/abuse_limits.php';
require_once 'lib/getting_in.php';
require_once 'lib/sign_in.php';

use Resurrection\Http\Input;

checkban();
tlschema('create');
page_header('Create a Character');
// The invitation this visit came with (Maintenance task 50), as home and referral.php read it.
$invited = resurrection_invitation_login(httpget('r'));
// 1.1.2's password recovery (op=forgot) is removed: an unknown op is refused (400). Resets stay an admin action in
// the user editor. op=val, the old email validation link, still answers 410.
try { $op = Input::choice($_GET, 'op', ['', 'create', 'val'], ''); }
catch (InvalidArgumentException $error) {
    http_response_code(400);
    resurrection_getting_in_say("That page isn't here. Nothing was changed.", 'Create a Character', resurrection_invitation_address('create.php', $invited), 'Not Now');
}
if ($op === 'val') {
    http_response_code(410);
    resurrection_getting_in_say("This link is from an old version of the game. It doesn't work any more.", 'Log In', 'home.php', 'Not Now');
}
if (!getsetting('allowcreation', 1)) resurrection_getting_in_say("New characters can't be made right now.", 'Home', 'home.php', 'Not Now');

// Phase 6 task 13c (S11 section 4.1, decision 4): while requirevalidemail is on (it reads as on only while account
// mail is), the address is required and must pass the account mail address rules, the account is made pending,
// and the verify mail goes out after the page.
$verify = (int)getsetting('requirevalidemail', 0) === 1;
$needed = $verify || (bool)getsetting('requireemail', 0);

/**
 * The form once more (Maintenance task 50), with the name, the address, Female or Male and the invitation as they were
 * sent and both passwords empty: each of $problems at its field, or $say over the form.
 *
 * @param array<string, string> $problems
 */
$refuse = static function (int $status, array $problems = [], ?string $say = null) use ($invited, $needed, $verify): never {
    // No password is in reach of anything the page prints, a module's part of the form included.
    unset($_POST['pass1'], $_POST['pass2'], $_REQUEST['pass1'], $_REQUEST['pass2']);
    http_response_code($status);
    resurrection_signup_form($invited, $needed, $verify, $_POST, $problems, $say);
    addnav('Login', 'index.php');
    page_footer();
    exit; // page_footer() always exits; this states it for the never return type.
};
// One sentence for three refusals, so that the page never says which it was: an address another account has, a module that
// gives no reason, and an account that could not be made for a reason the game does not know.
$unsaid = static fn (): string => resurrection_getting_in_text(translate_inline("This character can't be made with these details. Try another name or another email address."));

if ($op === '') {
    resurrection_signup_form($invited, $needed, $verify);
    addnav('Login', 'index.php');
    page_footer();
}

resurrection_require_post('sign-up');
$problems = resurrection_signup_problems($_POST, $needed, $verify);
if ($problems !== []) $refuse(400, $problems);
// The sign-ups per requester (section 5), in every mode since Maintenance task 4 (Jim's decision J3; before it, only while
// requirevalidemail was on): at most signup_hourly an hour from one address (lib/abuse_limits.php). It is asked first, right
// after the form's own checks (maintenance task 84). From here every sign-up counts once, however it ends: its row is
// written now, with account 0, and an account it makes takes that row's place below.
$wait = resurrection_signup_wait();
if ($wait > 0) {
    resurrection_account_mail_log('signup', 'limited');
    resurrection_limit_retry_after($wait);
    $refuse(429, [], resurrection_getting_in_text(resurrection_signup_limited_message($wait)));
}
$try = resurrection_signup_count();
$name = Input::string($_POST, 'name');
$email = Input::string($_POST, 'email');
if (getsetting('blockdupeemail', 0) && $email !== '') {
    $duplicate = db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE emailaddress=?', true, [$email]);
    if (db_num_rows($duplicate)) $refuse(400, [], $unsaid());
}
$sex = (int)Input::string($_POST, 'sex');
$args = ['name' => $name, 'email' => $email, 'sex' => $sex];
$checked = modulehook('check-create', $args);
if ($checked['blockaccount'] ?? false) {
    // The module's own reason, as in 1.1.2 (its create.php:154-158): text with its color codes, never HTML.
    $msg = is_string($checked['msg'] ?? null) ? (string)preg_replace('/\A(?:`n|\s)+|(?:`n|\s)+\z/', '', $checked['msg']) : '';
    $refuse(400, [], trim(full_sanitize($msg)) === '' ? $unsaid() : resurrection_appoencode_closed($msg));
}
try { $id = resurrection_create_account($name, Input::string($_POST, 'pass1'), $email, $sex, $verify, resurrection_invitation_account($invited)); }
catch (RuntimeException $error) {
    // Someone else took the name since it was looked up, or the reason is not known here: the host's log has where it was.
    if (resurrection_login_taken($name)) $refuse(400, ['name' => 'taken']);
    \Resurrection\Http\FailureLog::record($error);
    $refuse(400, [], $unsaid());
}
unset($_POST['pass1'], $_POST['pass2'], $_REQUEST['pass1'], $_REQUEST['pass2']);
$args['acctid'] = $id;
modulehook('process-create', $args);
savesetting('newestplayer', $id);
resurrection_signup_uncount($try);
invalidatedatacache('newest');
resurrection_account_mail_log('signup', 'counted', $id);
if ($verify) {
    $days = (int)getsetting('expiretrashacct', 1);
    page_header('Check Your Inbox');
    rawoutput('<p>Check your inbox for a link to confirm your address. You can sign in once it is confirmed.'
        . ($days > 0 ? ' Unconfirmed accounts are removed after ' . $days . ($days === 1 ? ' day.' : ' days.') : '') . ' Check your spam folder too.</p>');
    resurrection_account_send_then(static function () use ($id): void { resurrection_account_verify_send($id); }, 0.0);
    addnav('Login', 'index.php');
    page_footer();
}
if (resurrection_game_full(resurrection_online_count())) {
    resurrection_getting_in_say('Your character is made. The game is full right now, so log in when some players have left.', 'Log In', 'home.php');
}
// Straight into the game (Maintenance task 50): the sign-in login.php makes (lib/sign_in.php), with the account read again,
// so that what a module changed above is what signs in. Whatever goes wrong now, the character is made.
$visitor = $session;
try {
    $rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
    if (count($rows) === 1 && !resurrection_sign_in_held($rows[0])) resurrection_sign_in($rows[0]);
} catch (Throwable $error) {
    \Resurrection\Http\FailureLog::record($error);
    resurrection_sign_in_undo($id, $visitor);
}
resurrection_getting_in_say('Your character is made. Log in to start.', 'Log In', 'home.php');
