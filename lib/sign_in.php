<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
/**
 * Signing an account in (Maintenance task 50): the one way a player's session starts. login.php calls it for a name and
 * password it has checked, create.php for the character it has just made. Until this task the code was login.php's own.
 * The caller has proved who the visitor is and gives the account's whole row as the database holds it now.
 */
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/checkban.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/stored_record.php';

/** A stored part of the character ($part, lib/stored_record.php) cannot be read, so the account is not signed in. login.php answers with that part's page. */
final class ResurrectionSignInState extends RuntimeException {
    public function __construct(public readonly string $part) { parent::__construct('A stored part of the character cannot be read: ' . $part . '. Nobody was signed in.'); }
}

/**
 * Signs $account in and sends the player to the village: both ban checks (a ban answers for itself and ends the
 * request), the stored state read before the sign-in is recorded, a new authversion (resurrection_begin_login(), which
 * refuses a locked account and ends every earlier session), a new session id and form token, and the check-login and
 * player-login hooks. An exception means the player is not signed in; resurrection_sign_in_undo() leaves nothing of it.
 *
 * @param array<string, mixed> $account
 */
function resurrection_sign_in(#[\SensitiveParameter] array $account): never {
    global $session, $baseaccount;
    checkban($account['login']);
    checkban();
    // Every stored part a page reads, before the login is recorded: what would stop the first page stops the sign-in.
    try { $stored = resurrection_stored_record($account); }
    catch (ResurrectionDamagedRecord $error) { throw new ResurrectionSignInState($error->part); }
    $version = resurrection_begin_login((int)$account['acctid'], $account['password']);
    resurrection_rotate_session();
    // A new sign-in holds no earlier action token. The kept page's actions are issued afresh once, on its first
    // replay (badnav.php; Phase 6 task 9).
    unset($_SESSION['actions']);
    $_SESSION['kept_page_reissue'] = true;
    $_SESSION['auth_version'] = $version;
    // The player's last page before this sign-in (Maintenance task 55), in the clock of a comment's date, for as long as this
    // session lasts: where the talk says "New since you were here" (resurrection_comment_since(), lib/commentary.php).
    $_SESSION['last_visit'] = $account['laston'];
    unset($account['password']);
    $session['user'] = $account;
    $baseaccount = $account;
    $session['user']['prefs'] = $stored['prefs'];
    $session['user']['dragonpoints'] = $stored['dragonpoints'];
    $session['bufflist'] = $stored['bufflist'];
    $session['allowednavs'] = $stored['allowednavs'];
    modulehook('check-login');
    $session['loggedin'] = true;
    $session['user']['loggedin'] = true;
    $session['lasthit'] = time();
    $session['sentnotice'] = 0;
    $_SESSION['auth_privileges'] = (int)$account['superuser'];
    invalidatedatacache('charlisthomepage');
    invalidatedatacache('list.php-warsonline');
    modulehook('player-login');
    header('Location: village.php', true, 303);
    exit();
}

/**
 * Whether an account's row holds it back from signing in, as resurrection_sign_in_check() (lib/accounts.php) refuses it:
 * locked, or an address still to be confirmed. The password is the caller's to check.
 *
 * @param array<string, mixed> $account
 */
function resurrection_sign_in_held(array $account): bool {
    if ((int)$account['locked'] !== 0) return true;
    if ($account['emailvalidation'] === '') return false;
    return $account['emailvalidation'] !== 'rz-pending' || resurrection_account_pending_blocked();
}

/**
 * After resurrection_sign_in() threw, however far it came: no session is left, the account is not marked as playing, and
 * the rest of this request is a visitor's, with $visitor, the game's session as it was before.
 *
 * @param array<string, mixed> $visitor
 */
function resurrection_sign_in_undo(int $acctid, array $visitor): void {
    global $session, $baseaccount;
    resurrection_end_session();
    $session = $visitor;
    $_SESSION['session'] =& $session;
    $baseaccount = [];
    try { db_query('UPDATE ' . db_prefix('accounts') . ' SET loggedin=0,authversion=authversion+1 WHERE acctid=? AND loggedin=1', true, [$acctid]); }
    catch (RuntimeException $error) { \Resurrection\Http\FailureLog::record($error); }
}
