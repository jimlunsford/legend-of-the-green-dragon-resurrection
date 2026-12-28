<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Preferences' email address (Phase 6 task 13c, S11 section 4.2, F2, and the verify prompt), one of the page's parts since
 * maintenance task 73 (lib/prefs_view.php): the address and whether it is verified; while account mail is on, a button that
 * mails a link to verify it and a change (confirmed by a link to the new address); while it is off, a change taking effect at
 * once. Every change needs POST, CSRF and an action token, and a change the current password, which goes by sign-in's limits.
 * The verify prompt's Dismiss posts here too (POST, CSRF).
 *
 * The address is never part of another form and saveuser() never writes it (lib/saveuser.php).
 */
require_once __DIR__ . '/account_verify.php';
require_once __DIR__ . '/player_mutation.php';

/**
 * A Preferences refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way
 * out, back to the preferences (a GET of prefs.php only shows them).
 */
function resurrection_prefs_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'Preferences', $message, ['Return to your preferences', 'prefs.php']);
}

/** The action token context of the verify button: the account and the address it was shown for. */
function resurrection_prefs_verify_context(): string {
    global $session;
    return (int)$session['user']['acctid'] . ':' . resurrection_account_mail_address_key((string)$session['user']['emailaddress']);
}

/** The action token context of the change form: the account and its login generation. */
function resurrection_prefs_change_context(): string {
    global $session;
    return (int)$session['user']['acctid'] . ':' . (int)($_SESSION['auth_version'] ?? 0);
}

/**
 * Handle one of the part's POSTs. What is done goes back to the page, which says so (resurrection_prefs_email_saved()); what comes
 * back is a refusal, in today's words, with the address that was typed.
 *
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_email_op(string $op): array {
    global $session;
    // POST and CSRF for every one, even with an empty body.
    resurrection_require_post();
    $acctid = (int)$session['user']['acctid'];
    if ($op === 'dismissverify') {
        if (array_diff(array_keys($_POST), ['csrf_token']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
        $session['user']['prefs'][RESURRECTION_ACCOUNT_PROMPT_PREF] = resurrection_account_mail_address_key((string)$session['user']['emailaddress']);
        resurrection_prefs_go('email', 'email-dismissed');
    }
    if ($op === 'verifyemail') {
        if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
        $used = resurrection_prefs_spend('email', 'prefs-verify', resurrection_prefs_verify_context());
        if ($used !== null) return $used;
        $outcome = resurrection_account_verify_send($acctid);
        if ($outcome === 'sent') resurrection_prefs_go('email', 'email-verify');
        [$status, $why] = match ($outcome) {
            'limited' => [429, 'Too many links were sent for this account. Try again later.'],
            'verified' => [409, 'Your address is already verified.'],
            'no-address' => [409, 'Add an email address first.'],
            'off' => [409, 'Email verification is not available on this game.'],
            default => [500, 'The mail could not be sent. Try again later.'],
        };
        return resurrection_prefs_refused('email', $status, translate_inline($why));
    }
    $password = $_POST['emailpassword'] ?? '';
    unset($_POST['emailpassword'], $_REQUEST['emailpassword']);
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'newemail']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
    $new = trim((string)($_POST['newemail'] ?? ''));
    $typed = ['newemail' => \Resurrection\Security\MailContent::readable((string)($_POST['newemail'] ?? ''))];
    $used = resurrection_prefs_spend('email', 'prefs-email', resurrection_prefs_change_context(), $typed);
    if ($used !== null) return $used;
    try {
        $outcome = resurrection_account_mail_on() ? resurrection_account_email_change_request($acctid, $password, $new) : resurrection_account_email_change_now($acctid, $password, $new);
    } catch (ResurrectionSignInHeld $held) {
        return resurrection_prefs_held('email', $held, $typed);
    } finally {
        unset($password);
    }
    if ($outcome === 'changed') {
        $session['user']['emailaddress'] = $new;
        $session['user']['emailverified'] = '';
        resurrection_prefs_go('email', $new === '' ? 'email-removed' : 'email-changed');
    }
    if ($outcome === 'sent') resurrection_prefs_go('email', 'email-sent');
    [$status, $why, $field] = match ($outcome) {
        'password' => [400, 'Address change rejected. Check your current password.', 'emailpassword'],
        'invalid' => [400, 'That is not a valid email address.', 'newemail'],
        'same' => [400, 'That is already your address.', 'newemail'],
        'taken' => [400, 'That address cannot be used.', 'newemail'],
        'required' => [400, 'This game requires an email address.', 'newemail'],
        'limited' => [429, 'Too many address changes were asked for this account. Try again later.', ''],
        default => [500, 'The mail could not be sent. Try again later.', ''],
    };
    return resurrection_prefs_refused('email', $status, translate_inline($why), $field, $typed);
}

/** The line on what was done, by the name resurrection_prefs_go() kept; '' for none of the address's. */
function resurrection_prefs_email_saved(string $said): string {
    return match ($said) {
        'email-dismissed' => translate_inline('The reminder is hidden until your address changes.'),
        'email-verify' => translate_inline('A link to confirm your address is on its way to it. It works for 24 hours. Check your spam folder too.'),
        'email-sent' => translate_inline('A link to confirm the new address is on its way to it. Your address changes only when you open the link and confirm it.'),
        'email-removed' => translate_inline('Your email address has been removed.'),
        'email-changed' => translate_inline('Your email address has been changed. It is not verified.'),
        default => '',
    };
}

/**
 * The part: verifying the address, a change that waits, what a change needs and does, and what holds while account mail is off.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 * @return array{0: string, 1: string} what it is set to, and the part, HTML
 */
function resurrection_prefs_email_part(?array $refused): array {
    global $session;
    $acctid = (int)$session['user']['acctid'];
    $address = (string)$session['user']['emailaddress'];
    $verified = resurrection_account_address_verified($address, (string)($session['user']['emailverified'] ?? ''));
    $on = resurrection_account_mail_on();
    $set = match (true) {
        $address === '' => translate_inline('None'),
        !$on => $address,
        default => sprintf_translate($verified ? '%s, verified' : '%s, not verified', $address),
    };
    $form = static fn (string $op, string $fields): string => '<form class="rz-paperform" action="prefs.php?op=' . $op . '#' . RESURRECTION_PREFS_SAID . '" method="POST">' . $fields . '</form>';
    $line = static fn (string $text): string => '<p class="rz-prefs-line">' . resurrection_prefs_text($text) . '</p>';
    $html = '';
    $verify = $on && $address !== '' && !$verified;
    if ($on) {
        $pending = db_query('SELECT COUNT(*) AS n FROM ' . db_identifier(db_prefix('account_tokens')) . ' t JOIN ' . db_identifier(db_prefix('accounts'))
            . " a ON a.acctid=t.acctid AND a.authversion=t.authversion WHERE t.acctid=? AND t.purpose='email' AND t.used IS NULL AND t.expires>?", true, [$acctid, date('Y-m-d H:i:s')]);
        if ((int)($pending[0]['n'] ?? 0) > 0) $html .= $line('A change of address is waiting: open the link mailed to the new address to confirm it.');
        if ($verify) {
            $html .= $line('Password recovery by email works only for a verified address.')
                . $form('verifyemail', resurrection_action_fields('prefs-verify', resurrection_prefs_verify_context()) . resurrection_prefs_button(resurrection_prefs_text('Verify')));
            addnav('', 'prefs.php?op=verifyemail');
        }
        $help = resurrection_prefs_text('The address changes only when you open the link mailed to the new address and confirm it.')
            . ($verified ? ' ' . resurrection_prefs_text('A notice goes to your current address.') : '');
    } else {
        $html .= $line(RESURRECTION_ACCOUNT_RECOVERY_OFF_PREFS);
        $help = resurrection_prefs_text('The change takes effect at once.');
    }
    $typed = $refused !== null && $refused['part'] === 'email' ? $refused : null;
    $html .= $form('changeemail', resurrection_action_fields('prefs-email', resurrection_prefs_change_context())
        . '<div class="rz-field"><label for="rz-prefs-newemail">' . resurrection_prefs_text('New email address') . '</label><input type="email" value="' . resurrection_prefs_value($typed['typed']['newemail'] ?? '') . '" maxlength="128" autocomplete="email"' . ($on ? ' required' : '')
        . resurrection_prefs_box('newemail', 'rz-prefs-newemail', $typed, 'rz-prefs-newemail-help') . '><p class="rz-help" id="rz-prefs-newemail-help">' . $help . '</p></div>'
        . '<div class="rz-field"><label for="rz-prefs-emailpassword">' . resurrection_prefs_text('Current password') . '</label><input type="password" autocomplete="current-password" required'
        . resurrection_prefs_box('emailpassword', 'rz-prefs-emailpassword', $typed) . '></div>'
        . resurrection_prefs_button(resurrection_prefs_text('Change My Address'), !$verify));
    addnav('', 'prefs.php?op=changeemail');
    return [resurrection_prefs_value($set), $html];
}

/** What the part says while account mail is off (section 6). */
const RESURRECTION_ACCOUNT_RECOVERY_OFF_PREFS = 'Password recovery by email is not available on this game. Use Petition for Help to ask an administrator to reset your password.';
