<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Account Mail, the staff's page (configuration.php?op=accountmail; Phase 6 task 13a, docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md,
 * section 2.5), for SU_EDIT_CONFIG, as drawn for maintenance task 78b (docs/UI-DESIGN-SPEC.md, "Account Mail"): how it stands, the four steps
 * that turn it on, the test mail (to the signed-in administrator's own address only) among them, and how it is doing, with whether staff
 * accounts may recover their password by mail (task 13b, decision 3). Every change is a POST with the CSRF token and a one-use action token,
 * and answers with a 303 to the page and one line. The page holds no secret: the test mail's link goes only into the mail. What the
 * conditions are, and what a test mail is, are lib/account_mail.php's.
 */
require_once __DIR__ . '/account_mail.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/game_settings.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/../src/Mail/MailTransport.php';

/** The way back from a refusal. */
const RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY = ['Back to Account Mail', 'configuration.php?op=accountmail'];

/** The five presses. */
const RESURRECTION_ACCOUNT_MAIL_ADMIN_PRESSES = ['accountmail_test', 'accountmail_on', 'accountmail_off', 'accountmail_staff_on', 'accountmail_staff_off'];

/** The action tokens' context: the account acting and the state the page showed (the switch and the staff switch). */
function resurrection_account_mail_admin_context(int $acctid, bool $switch, bool $staff): string {
    return $acctid . ':' . ($switch ? 'on' : 'off') . ':staff-' . ($staff ? 'on' : 'off');
}

/** Account Mail: the page, or one of its presses. It ends the page. */
function resurrection_account_mail_admin_page(string $op): never {
    global $session;
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    header('Cache-Control: no-store');
    foreach (RESURRECTION_ACCOUNT_MAIL_ADMIN_PRESSES as $press) addnav('', 'configuration.php?op=' . $press);
    addnav('', RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY[1]);
    $acctid = (int)$session['user']['acctid'];
    if ($op !== 'accountmail') resurrection_account_mail_admin_press($op, $acctid);
    page_header('Account Mail');
    resurrection_account_mail_admin_render($acctid, time());
    page_footer();
    exit;
}

/** A press: checked, done, and answered by a 303 to the page, whose top has one line on what happened. */
function resurrection_account_mail_admin_press(string $op, int $acctid): never {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY);
    resurrection_require_post();
    try {
        resurrection_admin_fields();
        \Resurrection\Security\ActionToken::consume($_SESSION, 'account-mail', resurrection_account_mail_admin_context($acctid, resurrection_account_mail_switch(), resurrection_account_mail_staff_allowed()), $_POST['action_token'] ?? null);
    } catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY);
    } catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'Account Mail', RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY); }
    try { $said = resurrection_account_mail_admin_handle($op, $acctid); }
    catch (Throwable $error) { resurrection_admin_failure($error, 'Account Mail', RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY); }
    resurrection_done_note_keep((string)translate_inline($said));
    resurrection_done_go(RESURRECTION_ACCOUNT_MAIL_ADMIN_WAY[1]);
}

/** Does what a press asks for (the caller has checked it), and returns the line that says what happened. */
function resurrection_account_mail_admin_handle(string $op, int $acctid): string {
    if ($op === 'accountmail_staff_on' || $op === 'accountmail_staff_off') {
        $allowed = $op === 'accountmail_staff_on';
        savesetting('account_mail_staff', $allowed ? '1' : '0');
        gamelog($allowed ? 'Allowed password recovery by mail for staff accounts' : 'Excluded staff accounts from password recovery by mail', 'settings');
        return $allowed ? 'Staff can get back in by mail.' : "Staff can't get back in by mail any more.";
    }
    if ($op === 'accountmail_test') {
        return match (resurrection_account_mail_test_send($acctid)) {
            'sent' => 'A test is on its way to you. Open it and press Confirm on the page its link shows.',
            'refused' => 'The mail program refused the test. Nothing was sent. The host guide says what to look at, under Mail.',
            'no-address' => 'Nothing was sent. Your account has no valid email: add one in Preferences first.',
            'not-ready' => 'Nothing was sent. Give the game its address and mail a real sender first.',
            'limited' => 'Nothing was sent. At most 5 tests go out in an hour, and 5 account mails a day to one address. Try again later.',
            default => 'Nothing was sent.',
        };
    }
    if ($op === 'accountmail_on') {
        if (!resurrection_account_mail_turn_on()) return "Nothing was changed. Account mail can't be turned on until the first three are done.";
        gamelog('Turned on account mail', 'settings');
        return 'Account mail is on.';
    }
    resurrection_account_mail_turn_off();
    gamelog('Turned off account mail', 'settings');
    return 'Account mail is off.';
}

/** The page: how it stands, the four steps and how it is doing. */
function resurrection_account_mail_admin_render(int $acctid, int $now): void {
    $status = resurrection_account_mail_status($now);
    $staff = resurrection_account_mail_staff_allowed();
    $context = resurrection_account_mail_admin_context($acctid, $status['switch'], $staff);
    $press = static fn (string $op, string $label, string $about): string => resurrection_staff_press($label, 'configuration.php?op=' . $op, resurrection_action_fields('account-mail', $context), $about, once: true);
    rawoutput(match (true) {
        $status['on'] => resurrection_staff_warning((string)translate_inline('On.'), (string)translate_inline('Players can get back in by email, and confirm the email of their account.'), true),
        $status['switch'] => resurrection_staff_warning((string)translate_inline('Nothing is being sent.'), (string)translate_inline('Account mail is turned on, but something it needs is missing.')),
        $status['blockers'] === [] => resurrection_staff_warning((string)translate_inline('Off.'), (string)translate_inline('Everything is ready.')),
        default => resurrection_staff_warning((string)translate_inline('Off.'), (string)translate_inline('Nobody can get back in by email until these four are done.')),
    });

    $said = static fn (bool $done): array => [(string)translate_inline($done ? 'Done' : 'To do'), $done, true];
    $settings = (string)translate_inline('Settings');
    $address = $status['base'] !== null;
    $steps = [['name' => (string)translate_inline('Give the game its address'), 'done' => $address, 'line' => match (true) {
        $address => (string)sprintf_translate('Settings has %s.', $status['serverurl']),
        $status['serverurl'] === '' => (string)translate_inline('Settings has none. Links in mail need https.'),
        default => (string)sprintf_translate('Settings has %s. Links in mail need https.', $status['serverurl']),
    }, 'act' => $address ? null : [$settings, resurrection_game_settings_address('server', 'serverurl')]]];
    $sender = !in_array('sender', $status['blockers'], true);
    $steps[] = ['name' => (string)translate_inline('Give mail a real sender'), 'done' => $sender, 'line' => match (true) {
        $sender => (string)sprintf_translate('Settings has %s.', $status['sender']),
        $status['sender'] === '' => (string)translate_inline('Settings has none.'),
        in_array(strtolower($status['sender']), RESURRECTION_ACCOUNT_MAIL_DEFAULT_SENDERS, true) => (string)translate_inline('Settings has the default one, which gets lost.'),
        default => (string)sprintf_translate("Settings has %s, which isn't a valid address.", $status['sender']),
    }, 'act' => $sender ? null : [$settings, resurrection_game_settings_address('server', 'gameadminemail')]];
    $own = resurrection_mail_address_valid(db_query('SELECT emailaddress FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$acctid])[0]['emailaddress'] ?? '');
    $name = (string)translate_inline('Send yourself a test');
    $steps[] = ['name' => $name, 'done' => $status['blockers'] === [], 'line' => resurrection_account_mail_admin_tested($status, $acctid, $own, $now),
        'act' => $own ? $press('accountmail_test', (string)translate_inline('Send'), $name) : [(string)translate_inline('Preferences'), 'prefs.php#rz-prefs-email']];
    $name = (string)translate_inline('Turn it on');
    $steps[] = match (true) {
        $status['switch'] => ['name' => $name, 'done' => true, 'line' => (string)translate_inline($status['on'] ? 'It is sent as players ask for it.' : 'Nothing goes out until the first three are done.'), 'act' => $press('accountmail_off', (string)translate_inline('Turn Off'), $name)],
        $status['blockers'] === [] => ['name' => $name, 'done' => false, 'line' => (string)translate_inline('Players can get back in by email then.'), 'act' => $press('accountmail_on', (string)translate_inline('Turn On'), $name)],
        default => ['name' => $name, 'done' => null, 'line' => (string)translate_inline('Opens when the first three are done.'), 'act' => null],
    };
    $rows = [];
    foreach ($steps as $place => $step) {
        $rows[] = resurrection_staff_row(['name' => $step['name'], 'picture' => resurrection_staff_number($place + 1, $step['done'] === true), 'line' => $step['line']]
            + ($step['done'] === null ? [] : ['state' => $said($step['done'])]) + ($step['act'] === null ? [] : ['act' => $step['act']]));
    }

    $refused = $status['refused'];
    $limit = (string)sprintf_translate($refused === 0 ? 'Up to %s an hour. None refused.' : 'Up to %s an hour. %s refused.', number_format($status['hourly']), number_format($refused));
    $name = (string)translate_inline('Staff can get back in by mail');
    rawoutput(resurrection_staff_rows($rows, true) . resurrection_staff_heading((string)translate_inline("How It's Doing")) . resurrection_staff_rows([
        resurrection_staff_row(['name' => (string)translate_inline('Sent in the last day'), 'line' => $limit, 'number' => $status['sent'], 'said' => (string)($status['sent'] === 1 ? translate_inline('1 account mail') : sprintf_translate('%s account mails', number_format($status['sent']))),
            'act' => [$settings, resurrection_game_settings_address('server', 'account_mail_hourly')]]),
        // Maintenance task 6: the transport the configuration file names, read-only here (changed only in that file).
        resurrection_staff_row(['name' => (string)translate_inline('How mail leaves the server'), 'line' => rtrim(\Resurrection\Mail\MailTransport::describe(), '.') . '.']),
        resurrection_staff_row(['name' => $name, 'line' => (string)translate_inline($staff ? 'Every other full administrator hears about it.' : 'An administrator resets their passwords, in Accounts.'),
            'state' => [(string)translate_inline($staff ? 'On' : 'Off'), $staff, true], 'act' => $press($staff ? 'accountmail_staff_off' : 'accountmail_staff_on', (string)translate_inline($staff ? 'Stop That' : 'Allow It'), $name)]),
    ]) . resurrection_staff_fold((string)translate_inline('What a Confirmed Test Proves'), (string)translate_inline("And what it doesn't"),
        resurrection_staff_note((string)translate_inline('A confirmed test mail proves that the mail transport accepted a message from this sender, that it reached one real inbox, and that its link reached this game over HTTPS. It does not prove that mail reaches every provider or keeps working: the counts above show refusals, and the game log has a line for each.'))));
}

/**
 * What there is to say of the test mail, in one line: who confirmed one, that one is out, that it was refused, or that what it proved is
 * another address or sender now.
 * @param array{switch: bool, on: bool, blockers: list<string>, base: ?string, serverurl: string, sender: string, proof: array{time: string, acctid: int, fp: string}|null, proof_login: string, last_test: array{date: string, result: string}|null, sent: int, refused: int, hourly: int} $status
 */
function resurrection_account_mail_admin_tested(array $status, int $acctid, bool $own, int $now): string {
    $confirmed = $status['proof'] === null ? '' : resurrection_staff_ago($status['proof']['time'] . ' UTC', $now);
    $by = $status['proof_login'] === '' ? (string)translate_inline('a removed account') : $status['proof_login'];
    if ($status['blockers'] === []) return (string)sprintf_translate('Confirmed %s by %s.', $confirmed, $by);
    $first = $own ? '' : ' ' . translate_inline('You need an email in Preferences first.');
    $last = $status['last_test'];
    $ago = $last === null ? '' : resurrection_staff_ago($last['date'], $now);
    if ($last !== null && $last['result'] === 'refused') return sprintf_translate('The mail program refused the last one, %s.', $ago) . $first;
    // The newest test mail is the only one that can be confirmed: not used, not a day old, and for the address and the sender there are now.
    $pending = json_decode(resurrection_account_mail_setting('account_mail_pending'), true);
    $token = $last !== null && is_array($pending) && is_int($pending['tokenid'] ?? null) ? db_query('SELECT acctid,expires,used FROM ' . db_prefix('account_tokens') . ' WHERE tokenid=?', true, [$pending['tokenid']])[0] ?? null : null;
    if ($token !== null && $token['used'] === null) {
        $sender = resurrection_account_mail_sender();
        if ((int)strtotime((string)$token['expires']) <= $now) return sprintf_translate('The last one, sent %s, is too old to confirm.', $ago) . $first;
        if ($status['base'] === null || $sender === null || !hash_equals(resurrection_account_mail_fingerprint($status['base'], $sender), (string)($pending['fp'] ?? ''))) {
            return sprintf_translate('The address or the sender has changed since the last one was sent, %s.', $ago) . $first;
        }
        if ((int)$token['acctid'] === $acctid) return (string)sprintf_translate('Sent %s. Open it and press Confirm.', $ago);
        return (string)sprintf_translate("Another administrator sent one %s, to their own address. It's theirs to open and confirm.", $ago);
    }
    if ($status['proof'] !== null) return sprintf_translate('Confirmed %s by %s, but the address or the sender has changed since.', $confirmed, $by) . $first;
    return $own ? (string)translate_inline('Open it and press Confirm.') : trim($first);
}
