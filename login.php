<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
require_once __DIR__ . '/src/Security/NavigationState.php';
require_once __DIR__ . '/src/Security/PreferenceState.php';
require_once __DIR__ . '/src/Game/BuffState.php';
require_once __DIR__ . '/src/Game/DragonPointState.php';
// Authentication boundary; game hooks and navigation remain procedural.
define('ALLOW_ANONYMOUS', true);
define('OVERRIDE_FORCED_NAV', true);
require_once 'common.php';
require_once 'lib/accounts.php';
require_once 'lib/checkban.php';
require_once 'lib/web_security.php';

use Resurrection\Http\Input;

try {
    $op = Input::choice($_GET, 'op', ['', 'logout'], '');
    if ($op === 'logout') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            if (!empty($session['loggedin'])) {
                // A signed-in player's page (Maintenance task 48): what happens to them, one wide button, and the ways to
                // make it safer first. The form is the one below.
                require_once 'lib/inn_economy.php';
                page_header('Log Out');
                resurrection_page_without_picture();
                addnav('Return to the game', 'badnav.php');
                $alive = !empty($session['user']['alive']);
                $gold = (int)$session['user']['gold'];
                // A new player is safe from the others by the rule pvpwarning() warns with (lib/pvpwarning.php).
                $protected = $session['user']['age'] <= getsetting('pvpimmunity', 5) && $session['user']['dragonkills'] == 0
                    && $session['user']['pk'] == 0 && $session['user']['experience'] <= getsetting('pvpminexp', 1500);
                rawoutput('<div class="rz-small">');
                if (!$alive) {
                    output("You're among the shades until the next day.");
                } else {
                    output("You'll sleep in the fields until you come back.");
                    if (getsetting('pvp', 1)) {
                        if ($protected) output("New players can't be attacked yet, so you're safe there.");
                        elseif ($gold > 0) output('Other players can attack you there and take your gold. You carry %s.', number_format($gold));
                        else output('Other players can attack you there.');
                    }
                }
                $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $links = '';
                // The quiet links: only a page the player's last page still allows, at that very entry, so that a press works
                // and this page allows nothing of its own.
                try { $allowed = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs'] ?? ''); }
                catch (DomainException $error) { $allowed = []; }
                $stored = static function (string $page) use ($allowed): ?string {
                    foreach (array_keys(array_filter($allowed)) as $entry) {
                        if (preg_match('/\A' . preg_quote($page, '/') . '(?:\?c=[0-9]+-[0-9]{6})?\z/', (string)$entry)) return (string)$entry;
                    }
                    return null;
                };
                $inn = $stored('inn.php');
                $bank = $gold > 0 ? $stored('bank.php') : null;
                if ($inn !== null) {
                    $links .= '<li><a href="' . $escape($inn) . '">' . $escape(!empty($session['user']['boughtroomtoday']) ? translate_inline('Go to Your Room')
                        : sprintf_translate('Get a Room, %s Gold', number_format(resurrection_inn_room_prices((int)$session['user']['level'])['expense']))) . '</a></li>';
                }
                if ($bank !== null) $links .= '<li><a href="' . $escape($bank) . '">' . $escape(translate_inline('Put Gold in the Bank')) . '</a></li>';
                rawoutput('</div><form class="rz-next" action="login.php?op=logout" method="POST">' . resurrection_csrf_field('sign-out')
                    . '<button type="submit" class="' . resurrection_button_class(true) . '"><span class="rz-two"><b>' . $escape(translate_inline('Log Out')) . '</b>'
                    . ($alive ? '<small>' . $escape(translate_inline('Sleep in the fields')) . '</small>' : '') . '</span></button></form>'
                    . ($links === '' ? '' : '<ul class="rz-also">' . $links . '</ul>'));
                page_footer(false);
            }
            page_header('Log out');
            rawoutput('<form action="login.php?op=logout" method="POST">' . resurrection_csrf_field('sign-out') . '<input class="button" type="submit" value="Log out"></form>');
            // Not kept (Phase 6 task 9): after signing in again, badnav.php shows the page the player left, as 1.1.2
            // did (its logout had no page of its own), not this one.
            page_footer(false);
        }
        resurrection_require_post('sign-out');
        if ($session['loggedin']) {
            modulehook('player-logout');
            db_query('UPDATE ' . db_prefix('accounts') . ' SET loggedin=0,authversion=authversion+1 WHERE acctid=?', true, [(int)$session['user']['acctid']]);
            invalidatedatacache('charlisthomepage');
            invalidatedatacache('list.php-warsonline');
        }
        resurrection_end_session();
        header('Location: index.php', true, 303);
        exit();
    }
    resurrection_require_post('sign-in');
    $name = Input::string($_POST, 'name');
    $password = Input::string($_POST, 'password');
    // Sign-in throttling (Phase 6 task 18, F4; lib/signin_throttle.php): over any limit, one message, no password
    // checked, and a signin_throttled row of its own. 1.1.2 had no throttle: after 10 failures in a day from one
    // address on existing accounts it banned the address and mailed the admins.
    require_once 'lib/signin_throttle.php';
    $wait = resurrection_signin_throttled($name);
    if ($wait !== null) {
        unset($password, $_POST['password']);
        resurrection_signin_record(RESURRECTION_SIGNIN_THROTTLED, $name);
        // The message is carried to the sign-in page, so this request keeps a session (Maintenance task 2).
        resurrection_session_keep();
        $session['message'] = '`4' . resurrection_signin_throttle_message($wait) . '`0';
        $session['login_incorrect'] = true;
        header('Location: index.php', true, 303);
        exit();
    }
    $check = resurrection_sign_in_check($name, $password);
    unset($password, $_POST['password']);
    $account = $check['account'];
    if (!$account && $check['pending'] !== null) {
        // A sign-up that has not confirmed its address, with the right password, while account mail is on (Phase 6
        // task 13c, S11 section 4.1): "Confirm your email address first", with a way to send the link again behind a
        // 10-minute grant from this sign-in. A wrong password never gets here.
        require_once 'lib/account_verify.php';
        resurrection_account_resend_grant_store($check['pending']);
        header('Location: account.php?op=resend', true, 303);
        exit();
    }
    if (!$account) {
        // Fixed event vocabulary only, never a request/session serialization: the word, the requester key and the
        // sign-in name's key, the same whether or not an account has the name (Phase 6 task 18).
        resurrection_signin_record(RESURRECTION_SIGNIN_FAILED, $name);
        // The message is carried to the sign-in page, so this request keeps a session (Maintenance task 2).
        resurrection_session_keep();
        $session['message'] = '`4Error, your login was incorrect`0';
        // home.php links to password recovery beside this message while account mail is on (Phase 6 task 13b).
        $session['login_incorrect'] = true;
        header('Location: index.php', true, 303);
        exit();
    }
    checkban($account['login']);
    checkban();
    // Read the stored preference and navigation state before the login is recorded.
    try { $prefs = \Resurrection\Security\PreferenceState::read($account['prefs']); }
    catch (DomainException $error) { http_response_code(409); exit('Invalid stored preference state. You were not logged in.'); }
    try {
        $allowednavs = \Resurrection\Security\NavigationState::read($account['allowednavs']);
        \Resurrection\Security\NavigationState::restorePage($account['restorepage']);
    } catch (DomainException $error) { http_response_code(409); exit('Invalid stored navigation state. You were not logged in.'); }
    try { $bufflist = \Resurrection\Game\BuffState::read($account['bufflist'], $account); }
    catch (DomainException $error) { http_response_code(409); exit('Invalid stored buff state. You were not logged in.'); }
    try { $dragonpoints = \Resurrection\Game\DragonPointState::history($account['dragonpoints']); }
    catch (DomainException $error) { http_response_code(409); exit('Invalid stored Dragon Point state. You were not logged in.'); }
    $version = resurrection_begin_login((int)$account['acctid'], $account['password']);
    resurrection_rotate_session();
    // A new sign-in holds no earlier action token. The kept page's actions are issued afresh once, on its first
    // replay (badnav.php; Phase 6 task 9).
    unset($_SESSION['actions']);
    $_SESSION['kept_page_reissue'] = true;
    $_SESSION['auth_version'] = $version;
    unset($account['password']);
    $session['user'] = $account;
    $baseaccount = $account;
    $session['user']['prefs'] = $prefs;
    $session['user']['dragonpoints'] = $dragonpoints;
    $session['bufflist'] = $bufflist;
    $session['allowednavs'] = $allowednavs;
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
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    exit('Invalid account request.');
}
