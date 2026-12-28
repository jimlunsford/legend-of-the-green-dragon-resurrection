<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/Passwords.php';

/** Whether a text has a login's shape: 3 to 25 letters and digits, starting with a letter. */
function resurrection_login_valid(string $login): bool {
    return preg_match('/\A[A-Za-z][A-Za-z0-9]{2,24}\z/', $login) === 1;
}

/** Whether an account may hold this address; none at all is one it may. */
function resurrection_account_email_valid(string $email): bool {
    return $email === '' || (strlen($email) <= 128 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false);
}

function resurrection_validate_account(string $login, string $email): void {
    if (!resurrection_login_valid($login)) {
        throw new InvalidArgumentException('Use 3 to 25 letters and digits, starting with a letter.');
    }
    if (!resurrection_account_email_valid($email)) {
        throw new InvalidArgumentException('Invalid email address.');
    }
}

/** Whether an account has this login, in any letter case (the accounts table's unique key and its collation). */
function resurrection_login_taken(string $login): bool {
    return db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE login=?', true, [$login]) !== [];
}

/**
 * Everything a sign-up's fields hold that has to change, found in one pass (Maintenance task 50): the field's name in the
 * form => why. name: 'shape', 'word' (the language filter refuses it) or 'taken'; pass1: 'short' or 'long'; pass2:
 * 'differs'; email: 'missing' or 'invalid'; sex: 'none'. In the form's order, one reason a field; empty when nothing has
 * to change. An address another account has is not among them: the page never names that at the field.
 *
 * @param array<array-key, mixed> $post what the form sent
 * @param bool $needed whether the game needs an address
 * @param bool $confirmed whether a link to confirm it is mailed there, so that it must be one mail can go to
 * @return array<string, string>
 */
function resurrection_signup_problems(#[\SensitiveParameter] array $post, bool $needed, bool $confirmed): array {
    require_once __DIR__ . '/account_mail.php';
    $text = static fn (string $field): string => is_string($post[$field] ?? null) ? $post[$field] : '';
    $problems = [];
    $name = $text('name');
    if (!resurrection_login_valid($name)) $problems['name'] = 'shape';
    elseif (soap($name) !== $name) $problems['name'] = 'word';
    elseif (resurrection_login_taken($name)) $problems['name'] = 'taken';
    $broken = \Resurrection\Security\Passwords::broken($text('pass1'));
    if ($broken !== null) $problems['pass1'] = $broken;
    if (!hash_equals($text('pass1'), $text('pass2'))) $problems['pass2'] = 'differs';
    $email = $text('email');
    if (isset($post['email']) && !is_string($post['email'])) $problems['email'] = 'invalid';
    elseif ($email === '') { if ($needed) $problems['email'] = 'missing'; }
    elseif (!resurrection_account_email_valid($email) || ($confirmed && !resurrection_mail_address_valid($email))) $problems['email'] = 'invalid';
    if (!in_array($post['sex'] ?? null, ['0', '1'], true)) $problems['sex'] = 'none';
    return $problems;
}

/**
 * Caller owns the transaction; passwords arrive already hashed by the shared policy. $pending makes a sign-up that must
 * confirm its address before it can sign in (Phase 6 task 13c, S11 section 4.1): emailvalidation holds the marker
 * 'rz-pending' (lib/account_verify.php), never a token. $referer is the account of the player who invited this one, 0 for
 * nobody (Maintenance task 50; 1.1.2's create.php:177-184): lib/training_outcomes.php rewards them.
 */
function resurrection_insert_account(string $login, #[\SensitiveParameter] string $hash, string $email, int $privileges = 0, int $sex = 0, bool $pending = false, int $referer = 0): int {
    resurrection_validate_account($login, $email);
    if (password_get_info($hash)['algo'] === null) { throw new InvalidArgumentException('A modern password hash is required.'); }
    $result = db_query('SELECT male,female FROM ' . db_prefix('titles') . ' WHERE dk=0 ORDER BY titleid LIMIT 1');
    $title = db_fetch_assoc($result);
    $title = $title ? $title[$sex === 1 ? 'female' : 'male'] : 'Farmboy';
    $now = date('Y-m-d H:i:s');
    $values = [
        'login' => $login, 'name' => $title . ' ' . $login, 'title' => $title,
        'password' => $hash, 'emailaddress' => $email, 'superuser' => $privileges,
        'sex' => $sex === 1 ? 1 : 0, 'location' => getsetting('villagename', LOCATION_FIELDS),
        'gold' => (int)getsetting('newplayerstartgold', 50),
        'laston' => $now, 'regdate' => $now, 'restorepage' => 'village.php',
        'bufflist' => serialize([]), 'dragonpoints' => serialize([]), 'prefs' => serialize([]),
        'companions' => serialize([]), 'allowednavs' => serialize(['village.php' => true]),
    ];
    if ($pending) $values['emailvalidation'] = 'rz-pending';
    if ($referer > 0) $values['referer'] = $referer;
    db_query('INSERT INTO ' . db_prefix('accounts') . ' (' . implode(',', array_map('db_identifier', array_keys($values))) .
        ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
    $id = db_insert_id();
    db_query('INSERT INTO ' . db_prefix('accounts_output') . ' (acctid,output) VALUES (?,?)', true, [$id, '']);
    return $id;
}

function resurrection_create_account(string $login, #[\SensitiveParameter] string $password, string $email = '', int $sex = 0, bool $pending = false, int $referer = 0): int {
    $hash = \Resurrection\Security\Passwords::hash($password);
    $db = $GLOBALS['dbinfo']['connection'];
    $db->beginTransaction();
    try {
        $id = resurrection_insert_account($login, $hash, $email, 0, $sex, $pending, $referer);
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** Returns the account only after verifying a submitted plaintext password.
 * @return array<string, mixed>|false
 */
function resurrection_authenticate(string $login, #[\SensitiveParameter] mixed $password): array|false {
    return resurrection_sign_in_check($login, $password)['account'];
}

/**
 * The sign-in check: the account only after verifying a submitted plaintext password, refusing a locked account and an
 * account whose emailvalidation is not empty. A pending sign-up (emailvalidation 'rz-pending', Phase 6 task 13c, S11
 * section 4.3) is refused only while account mail is effectively on; when it is, and the password is right, its id
 * comes back as 'pending', so that the sign-in page can say "Confirm your email address first". A wrong password, a
 * missing login and a locked account all come back the same: no account, no pending id.
 * @return array{account: array<string, mixed>|false, pending: int|null}
 */
function resurrection_sign_in_check(string $login, #[\SensitiveParameter] mixed $password): array {
    require_once __DIR__ . '/signin_throttle.php';
    $row = false;
    if (resurrection_signin_name_usable($login)) {
        $result = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE login=? LIMIT 1', true, [$login]);
        $row = db_fetch_assoc($result);
    }
    // Every sign-in checks a password (Phase 6 task 18, F4): a name no account has is checked against a fixed hash of
    // the same cost, and a locked account's own hash is checked too, so the time taken does not show which it was.
    // Until then only an existing login's password was checked.
    $verified = \Resurrection\Security\Passwords::verify($password, $row ? $row['password'] : RESURRECTION_SIGNIN_DUMMY_HASH);
    if (!$row || (int)$row['locked'] !== 0 || !$verified) { return ['account' => false, 'pending' => null]; }
    if ($row['emailvalidation'] !== '') {
        if ($row['emailvalidation'] !== 'rz-pending') { return ['account' => false, 'pending' => null]; }
        if (resurrection_account_pending_blocked()) { return ['account' => false, 'pending' => (int)$row['acctid']]; }
    }
    if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
        $hash = \Resurrection\Security\Passwords::hash($password);
        db_query('UPDATE ' . db_prefix('accounts') . ' SET password=? WHERE acctid=?', true, [$hash, (int)$row['acctid']]);
        $row['password'] = $hash;
    }
    return ['account' => $row, 'pending' => null];
}

/**
 * Whether a pending sign-up is held back from signing in: while account mail is effectively on (decision 4). Where the
 * game's settings cannot be read (a page that does not load them), it is held back.
 */
function resurrection_account_pending_blocked(): bool {
    if (!function_exists('getsetting') || !function_exists('db_query')) { return true; }
    require_once __DIR__ . '/account_mail.php';
    return resurrection_account_mail_on();
}

/**
 * Self-service changes require the current password; the caller rotates its session. The current password goes by sign-in's limits,
 * and a wrong one counts as a failed sign-in (maintenance task 73, resurrection_current_password()): over a limit nothing is
 * checked and ResurrectionSignInHeld is thrown.
 */
function resurrection_change_password(int $id, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $next): int {
    require_once __DIR__ . '/signin_throttle.php';
    $rows = db_query('SELECT login,password FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
    $account = db_fetch_assoc($rows);
    if (!$account || !resurrection_current_password($account, $current)) { throw new DomainException('Password change rejected.'); }
    $hash = \Resurrection\Security\Passwords::hash($next);
    $db = $GLOBALS['dbinfo']['connection'];
    $db->beginTransaction();
    try {
    db_query('UPDATE ' . db_prefix('accounts') . ' SET password=?,authversion=authversion+1 WHERE acctid=? AND password=?', true, [$hash, $id, $account['password']]);
    if (db_affected_rows() !== 1) { throw new DomainException('Password change rejected.'); }
    $rows = db_query('SELECT authversion FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
    $version = (int)db_fetch_assoc($rows)['authversion'];
    $db->commit();
    return $version;
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
}

/** Atomically establish a new login generation and revoke earlier sessions. */
function resurrection_begin_login(int $id, #[\SensitiveParameter] string $verifiedHash): int {
    $db = $GLOBALS['dbinfo']['connection'];
    $db->beginTransaction();
    try {
        db_query('UPDATE ' . db_prefix('accounts') . ' SET loggedin=1,laston=?,authversion=authversion+1 WHERE acctid=? AND password=? AND locked=0', true,
            [date('Y-m-d H:i:s'), $id, $verifiedHash]);
        if (db_affected_rows() !== 1) { throw new DomainException('Login state changed. Please sign in again.'); }
        $rows = db_query('SELECT authversion FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
        $version = (int)db_fetch_assoc($rows)['authversion'];
        $db->commit();
        return $version;
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
}
