<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/debuglog.php';
require_once __DIR__ . '/bank_authority.php';

const RESURRECTION_ADMIN_MAX_ID = 4294967295;
/** accounts.donation is int(11) unsigned. */
const RESURRECTION_DONATION_MAX_BALANCE = 4294967295;
/** How many of the accounts a name fits the page shows. */
const RESURRECTION_DONATION_MATCHES = 100;
/** debuglog.value is float(9,2): every logged points value must fit it. */
const RESURRECTION_DONATION_MAX_POINTS = 9999999;
/** The 1.1.2 block marker and its far-future biotime sentinel. */
const RESURRECTION_BIO_BLOCKED = '`iBlocked for inappropriate usage`i';
const RESURRECTION_BIO_BLOCKED_TIME = '9999-12-31 23:59:59';

/**
 * One locked player transaction that also locks the target account and owns the systemmail
 * notification queue: notices are written with the transaction and external delivery runs after commit.
 */
function resurrection_admin_mutation(callable $action, int $target): mixed {
    if (isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested admin mutation.');
    $GLOBALS['mail_notifications'] = [];
    try {
        $result = resurrection_player_mutation($action, [$target]);
        $notifications = $GLOBALS['mail_notifications'];
    } finally { unset($GLOBALS['mail_notifications']); }
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
    return $result;
}

/**
 * The answer to a staff action that failed: its status by the kind of error, and nothing changed. With $way, [label, address],
 * it is the small page in the game's frame with that way on (maintenance task 75: Accounts and its repair); without one, plain
 * text, as before.
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_admin_failure(Throwable $error, string $page, ?array $way = null): never {
    if ($way !== null) {
        [$status, $plain, $said] = match (true) {
            $error instanceof InvalidArgumentException => [400, 'Invalid request.', 'That form holds something this page does not take. Nothing was changed.'],
            $error instanceof OutOfBoundsException => [404, 'Account not found.', "That account isn't here any more. Nothing was changed."],
            $error instanceof DomainException => [409, "This changed. Reload $page before acting.", 'Something here changed since you opened the page. Nothing was changed.'],
            default => [500, "Nothing was changed. Reload $page and try again.", 'Something went wrong. Nothing was changed. The PHP error log says why.'],
        };
        if ($status === 500) \Resurrection\Http\FailureLog::record($error);
        resurrection_refuse_page($status, $plain, 'Not Now', $said, $way);
    }
    if ($error instanceof InvalidArgumentException) { http_response_code(400); exit('Invalid request.'); }
    if ($error instanceof OutOfBoundsException) { http_response_code(404); exit('Account not found.'); }
    if ($error instanceof DomainException) { http_response_code(409); exit("This changed. Reload $page before acting."); }
    \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit("Nothing was changed. Reload $page and try again.");
}

/**
 * An action POST carries only the protected fields and the named form values.
 * @param list<string> $fields
 */
function resurrection_admin_fields(array $fields = []): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', ...$fields]) !== []) throw new InvalidArgumentException('Unexpected field.');
}

/** @return array<string, mixed>|null */
function resurrection_admin_account(int $id, string $columns): ?array {
    $rows = db_query('SELECT ' . $columns . ' FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * prefs.php's rule: a biotime past 9000-01-01 marks a blocked bio. NULL (never set, or unblocked) is not blocked.
 * @param array<string, mixed> $row
 */
function resurrection_bio_blocked(array $row): bool {
    return $row['biotime'] !== null && (string)$row['biotime'] > '9000-01-01';
}

/**
 * A block or unblock form is bound to the account and the bio state it was shown with.
 * @param array<string, mixed> $row
 */
function resurrection_bio_context(string $op, array $row): string {
    return hash('sha256', json_encode([$op, (string)$row['acctid'], (string)$row['bio'], $row['biotime']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The 1.1.2 "[Block]" / "[Unblock]" link, now a protected POST form: a row's button (resurrection_staff_press()).
 * @param array<string, mixed> $row
 */
function resurrection_bio_press(string $op, array $row, string $label): string {
    require_once __DIR__ . '/staff_parts.php';
    return resurrection_staff_press($label, 'bios.php?op=' . $op . '&userid=' . (int)$row['acctid'],
        resurrection_action_fields('bio-moderation-' . (int)$row['acctid'], resurrection_bio_context($op, $row)), trim((string)full_sanitize((string)$row['name'])));
}

/**
 * Block or unblock a bio, and say what was done, in one line. The notice and the account write commit together. A repeated or
 * stale form is refused, so a replay neither rewrites nor mails again; block applies only to an unblocked bio and unblock only
 * to a blocked one. Every refusal is the small page with the way back to the bios (maintenance task 76).
 */
function resurrection_bio_moderate(string $op, int $id): string {
    $way = ['Back to Bios', 'bios.php'];
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the bio moderation form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $way);
    try {
        resurrection_admin_fields($op === 'block' ? ['confirmed'] : []);
        $row = resurrection_admin_account($id, 'acctid,name,bio,biotime');
        if ($row === null) throw new OutOfBoundsException('Account not found.');
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the bio list', $way); }
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, 'bio-moderation-' . $id, resurrection_bio_context($op, $row), $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
    if ($op === 'block') {
        // Maintenance task 20: Block asks on a page from the server first, because the bio's text is replaced and the
        // player is mailed; Unblock (which only lets the player write a bio again) does not ask.
        if (!array_key_exists('confirmed', $_POST)) page_header('Bios');
        require_once __DIR__ . '/admin_table.php';
        resurrection_staff_question("bios.php?op=block&userid=$id", 'Bios', translate_inline('Block This Bio?'), full_sanitize((string)$row['name']),
            [sprintf_translate('Its text, "%s", is replaced by "Blocked for inappropriate usage" and is not kept: unblocking leaves the bio empty.', full_sanitize((string)$row['bio'])),
                translate_inline('The player is sent a mail saying so, and cannot write a bio until it is unblocked.')],
            translate_inline('Block the bio'), 'bios.php', ['bio-moderation-' . $id, resurrection_bio_context($op, $row)]);
    }
    try {
        resurrection_admin_mutation(function () use ($op, $id, $row) {
            global $session;
            $locked = db_query('SELECT acctid,bio,biotime FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id]);
            if (count($locked) !== 1 || resurrection_bio_context($op, $locked[0]) !== resurrection_bio_context($op, $row)) throw new DomainException('Bio changed.');
            if (resurrection_bio_blocked($row) === ($op === 'block')) throw new DomainException('Bio already in that state.');
            if ($op === 'block') {
                $bio = RESURRECTION_BIO_BLOCKED; $time = RESURRECTION_BIO_BLOCKED_TIME;
                $subj = array("Your bio has been blocked");
                $msg = array("The system administrators have decided that your bio entry is inappropriate, so it has been blocked.`n`nIf you wish to appeal this decision, you may do so with the petition link.");
            } else {
                // 1.1.2 wrote the zero date, which strict SQL refuses on MySQL 8.4 and MariaDB 11.4.
                // NULL is the fresh schema's "never set" biotime: not blocked, and prefs.php can set it again.
                $bio = ''; $time = null;
                $subj = array("Your bio has been unblocked");
                $msg = array("The system administrators have decided to unblock your bio.  You can once again enter a bio entry.");
            }
            if (!systemmail($id, $subj, $msg)) throw new DomainException('Account no longer exists.');
            db_query('UPDATE ' . db_prefix('accounts') . ' SET bio=?,biotime=? WHERE acctid=?', true, [$bio, $time, $id]);
            // A moderator acting on their own bio: the locked session write must carry the same values.
            if ($id === (int)$session['user']['acctid']) { $session['user']['bio'] = $bio; $session['user']['biotime'] = $time; }
        }, $id);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the bio list', $way); }
    return (string)sprintf_translate($op === 'block' ? "%s's bio is blocked. A letter tells them so." : '%s can write a bio again. A letter tells them so.', full_sanitize((string)$row['name']));
}

/** The way back to the staff's page of mottos and links from a refusal of its own (maintenance task 76). */
const RESURRECTION_MOTTOS_WAY = ['Back to Mottos and Links', 'bios.php?op=mottos'];

/** What is done on Mottos and Links, by its op in bios.php. */
const RESURRECTION_MOTTO_ACTS = ['blockmotto' => 'block', 'unblockmotto' => 'unblock', 'clearlinks' => 'clearlinks'];

/**
 * A staff form's one-use action context: bound to the account and to what stood on its page when it was shown.
 *
 * @param array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string} $page
 */
function resurrection_motto_context(string $act, int $id, array $page): string {
    return hash('sha256', json_encode([$act, (string)$id, $page['motto'], $page['blocked'], $page['links']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * One button of a row of Mottos and Links (resurrection_staff_press()): a POST with the form token and an action token for this account, this act and what stands
 * on its page.
 *
 * @param array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string} $page
 */
function resurrection_motto_press(string $op, int $id, array $page, string $label, string $name): string {
    require_once __DIR__ . '/staff_parts.php';
    $act = RESURRECTION_MOTTO_ACTS[$op];
    return resurrection_staff_press($label, 'bios.php?op=' . $op . '&userid=' . $id, resurrection_action_fields('page-' . $act . '-' . $id, resurrection_motto_context($act, $id, $page)), $name);
}

/**
 * What an act on a page does: the letter to the player, and what it writes of their page (resurrection_page_write()); a DomainException when it does not apply to
 * the page as it is (a repeat, or a stale form).
 *
 * @param array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string} $page
 * @return array{subject: list<string>, message: list<string>, write: array<string, string|int>}
 */
function resurrection_motto_plan(string $act, array $page): array {
    if ($act === 'block') {
        if ($page['blocked'] || $page['motto'] === '') throw new DomainException('No motto to block.');
        return ['subject' => ['Your motto has been blocked'],
            'message' => ['The system administrators have decided that your motto is inappropriate, so it has been blocked.`n`nIf you wish to appeal this decision, you may do so with the petition link.'],
            'write' => ['motto' => RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1]];
    }
    if ($act === 'unblock') {
        if (!$page['blocked']) throw new DomainException('Motto not blocked.');
        return ['subject' => ['Your motto has been unblocked'],
            'message' => ['The system administrators have decided to unblock your motto.  You can once again enter a motto.'],
            'write' => ['motto' => '', 'mottoblocked' => 0]];
    }
    if (array_filter($page['links'], static fn (string $link): bool => $link !== '') === []) throw new DomainException('No links to clear.');
    return ['subject' => ['Your profile links have been cleared'],
        'message' => ['The system administrators have removed the links on your profile.`n`nIf you wish to appeal this decision, you may do so with the petition link.'],
        'write' => ['link1' => '', 'link2' => '', 'link3' => '', 'link4' => '', 'link5' => '']];
}

/**
 * Block or unblock a motto, or clear the links of one account, and say what was done, in one line (Mottos and Links, Thornquill's Gallery's until maintenance task 98): a POST
 * with the form token and an action token bound to what was shown. Block and Clear ask first on a page from the server, because the motto is replaced and the
 * links are not kept. The notice and the page's row commit together (resurrection_admin_mutation()); a repeated or stale form is refused, on the small
 * page with the way back to the list.
 */
function resurrection_motto_moderate(string $op, int $id): string {
    require_once __DIR__ . '/player_page.php';
    $act = RESURRECTION_MOTTO_ACTS[$op];
    $way = RESURRECTION_MOTTOS_WAY;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the profile moderation form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $way);
    try {
        resurrection_admin_fields($act === 'unblock' ? [] : ['confirmed']);
        $account = resurrection_admin_account($id, 'acctid,name');
        if ($account === null) throw new OutOfBoundsException('Account not found.');
        $page = resurrection_page_kept($id);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', $way); }
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, 'page-' . $act . '-' . $id, resurrection_motto_context($act, $id, $page), $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
    try { resurrection_motto_plan($act, $page); }
    catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', $way); }
    if ($act !== 'unblock') {
        if (!array_key_exists('confirmed', $_POST)) {
            page_header('Mottos and Links');
            resurrection_staff_way_out('bios.php', (string)translate_inline('Bios'));
        }
        $lines = $act === 'block'
            ? [sprintf_translate('Its text, "%s", is replaced by "Blocked for inappropriate usage" and is not kept: unblocking leaves the motto empty.', full_sanitize($page['motto'])),
                translate_inline('The player is sent a mail saying so, and cannot set a motto until it is unblocked.')]
            : [sprintf_translate('Their links, %s, are removed and are not kept.', implode(', ', array_filter($page['links'], static fn (string $link): bool => $link !== ''))),
                translate_inline('The player is sent a mail saying so, and can add new links.')];
        require_once __DIR__ . '/admin_table.php';
        resurrection_staff_question('bios.php?op=' . $op . '&userid=' . $id, 'Mottos and Links', translate_inline($act === 'block' ? 'Block This Motto?' : 'Clear These Links?'), full_sanitize((string)$account['name']), $lines,
            translate_inline($act === 'block' ? 'Block the motto' : 'Clear the links'), RESURRECTION_MOTTOS_WAY[1], ['page-' . $act . '-' . $id, resurrection_motto_context($act, $id, $page)]);
    }
    try {
        resurrection_admin_mutation(static function () use ($act, $id, $page): void {
            global $session;
            $locked = resurrection_page_kept($id);
            if (resurrection_motto_context($act, $id, $locked) !== resurrection_motto_context($act, $id, $page)) throw new DomainException('Profile changed.');
            $plan = resurrection_motto_plan($act, $locked);
            if (!systemmail($id, $plan['subject'], $plan['message'])) throw new DomainException('Account no longer exists.');
            resurrection_page_write($id, $plan['write']);
            // The staff action's record, in the debug log with the notice and the page's row (as the user editor logs its changes).
            debuglog($session['user']['name'] . '`0 ' . ['block' => 'blocked the motto', 'unblock' => 'unblocked the motto', 'clearlinks' => 'cleared the profile links'][$act], $id);
        }, $id);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', $way); }
    return (string)sprintf_translate(['block' => "%s's motto is blocked. A letter tells them so.", 'unblock' => '%s can set a motto again. A letter tells them so.', 'clearlinks' => "%s's links are cleared. A letter tells them so."][$act],
        full_sanitize((string)$account['name']));
}

/**
 * Mottos and Links (bios.php?op=mottos, beside Bios, which is its way out): the players with a motto or links, latest first (at most 100), and the blocked
 * mottos below, in the rows of Bios.
 */
function resurrection_mottos_page(): string {
    require_once __DIR__ . '/player_page.php';
    $from = ' FROM ' . db_prefix('account_pages') . ' AS p JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=p.acctid WHERE ';
    $order = ' ORDER BY p.changed DESC, a.acctid DESC LIMIT 100';
    $showing = array_values(db_query('SELECT a.name,a.race,p.*' . $from . "((p.mottoblocked=0 AND p.motto<>'') OR p.link1<>'' OR p.link2<>'' OR p.link3<>'' OR p.link4<>'' OR p.link5<>'')" . $order, true));
    $blocked = array_values(db_query('SELECT a.name,a.race,p.*' . $from . 'p.mottoblocked=1' . $order, true));
    $t = static fn (string $text): string => (string)translate_inline($text);
    $portraits = resurrection_account_portraits(array_values(array_column(array_merge($showing, $blocked), null, 'acctid')));
    $rows = static function (array $players, bool $off) use ($portraits, $t): string {
        return resurrection_staff_rows(array_map(static function (array $row) use ($portraits, $off, $t): string {
            $id = (int)$row['acctid'];
            $name = trim((string)full_sanitize((string)$row['name']));
            $page = resurrection_page_read($row);
            $links = array_values(array_filter($page['links'], static fn (string $link): bool => $link !== ''));
            $motto = $off || ($page['motto'] !== '' && !$page['blocked']);
            $acts = $off ? resurrection_motto_press('unblockmotto', $id, $page, $t('Unblock'), $name)
                : ($motto ? resurrection_motto_press('blockmotto', $id, $page, $t('Block Motto'), $name) : '') . ($links !== [] ? resurrection_motto_press('clearlinks', $id, $page, $t('Clear Links'), $name) : '');
            return resurrection_staff_row(['picture' => $portraits[$id] ?? '', 'name' => $name, 'line' => [...($motto ? [trim((string)full_sanitize($page['motto']))] : []), ...($off ? [] : $links)], 'act' => $acts]);
        }, $players));
    };
    return resurrection_staff_note($t('The mottos and links players put on their page, newest first. Block Motto takes a motto off it and stops a new one. Clear Links takes the links off, and they can add new ones.'))
        . ($showing === [] ? resurrection_staff_note($t('Nobody has written one.')) : $rows($showing, false))
        . resurrection_staff_heading($t('Blocked'))
        . ($blocked === [] ? resurrection_staff_note($t('Nobody.')) : $rows($blocked, true));
}

/**
 * The points field: a whole number, not 0, whose magnitude the debug log can hold. Negative numbers remove
 * points, as 1.1.2's payment log offered for reversals. Null when it is not a valid amount.
 */
function resurrection_donation_amount(string $amt): ?int {
    if (!preg_match('/\A-?[1-9][0-9]{0,6}\z/', $amt)) return null;
    return (int)$amt;
}

/**
 * The payment log row a transaction credit settles: exactly one row with that ID, not yet processed.
 * @return array<string, mixed>|null
 */
function resurrection_donation_payment(string $txnid, bool $lock = false): ?array {
    $rows = db_query('SELECT payid,txnid,acctid,processed FROM ' . db_prefix('paylog') . ' WHERE txnid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$txnid]);
    if (count($rows) !== 1 || (int)$rows[0]['processed'] !== 0) return null;
    return $rows[0];
}

/**
 * An add-points form is bound to the account and its balance, the points, reason and transaction it
 * was shown with, and that transaction's payment log row.
 * @param array<string, mixed> $row
 * @param array<string, mixed>|null $payment
 */
function resurrection_donation_context(array $row, int $amt, string $reason, string $txnid, ?array $payment): string {
    $state = ['add2', (string)$row['acctid'], (string)$row['donation'], $amt, $reason, $txnid];
    if ($payment !== null) array_push($state, (string)$payment['payid'], (string)$payment['acctid'], (string)$payment['processed']);
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * @param array<string, mixed> $row
 */
function resurrection_donation_balance_fits(array $row, int $points): bool {
    $balance = (int)$row['donation'] + $points;
    return $balance >= 0 && $balance <= RESURRECTION_DONATION_MAX_BALANCE;
}

/**
 * The search for the account to credit: login or name, with 1.1.2's "%" between characters, through the
 * bank's recipient pattern (UTF-8 characters; typed % and _ match only themselves). A login typed whole comes first.
 * @return list<array<string, mixed>>
 */
function resurrection_donation_search(string $name): array {
    $pattern = resurrection_bank_search_pattern($name);
    return db_query('SELECT name,login,race,acctid,donation,donationspent FROM ' . db_prefix('accounts') . " WHERE login LIKE ? ESCAPE '|' OR name LIKE ? ESCAPE '|' ORDER BY login=? DESC, login LIMIT ?", true, [$pattern, $pattern, $name, RESURRECTION_DONATION_MATCHES]);
}

/**
 * The page this one was opened from, for its way out (1.1.2's "Return whence you came"): that page's address, its `c=` counter
 * removed and cut after the last slash. Only the two pages that link here are accepted, in their display forms (an account and a
 * petition, with no second `op`); anything else is none.
 */
function resurrection_donation_return(string $ret): string {
    $return = cmd_sanitize($ret);
    $return = substr($return, (int)strrpos($return, '/') + 1);
    return preg_match('/\A(?:user\.php\?op=edit|viewpetition\.php\?op=view)(?:&(?!op=)[A-Za-z0-9_]+=[A-Za-z0-9_.-]*)*\z/', $return) ? $return : '';
}

/**
 * What the player's letter says of points given or taken, and what for when the staff wrote it: the subject and the letter, each a
 * text and its values, translated for whoever reads it (systemmail()).
 * @return array{0: list<string>, 1: list<string>}
 */
function resurrection_donation_letter(int $points, string $reason): array {
    $one = abs($points) === 1;
    [$subject, $body] = $points > 0
        ? ($one ? ['A Contributor Point for You', '`2You have 1 more contributor point.'] : ['Contributor Points for You', '`2You have %s more contributor points.'])
        : ($one ? ['A Contributor Point Taken Away', '`21 contributor point was taken away.'] : ['Contributor Points Taken Away', '`2%s contributor points were taken away.']);
    $values = $one ? [] : [number_format(abs($points))];
    if (trim($reason) !== '') {
        $body .= '`n`nWhat for: %s';
        $values[] = $reason;
    }
    return [[$subject], [$body, ...$values]];
}

/**
 * Credit (or, with a negative amount, remove) donation points. The account write, the hooks and their
 * writes, the debug log, the payment log row and the notice commit together. Without a reason the debug log has "manual entry".
 * @param array<string, mixed> $row
 * @param array<string, mixed>|null $payment
 * @return array{name: mixed, points: int, balance: int}
 */
function resurrection_donation_credit(array $row, int $amt, string $reason, string $txnid, ?array $payment): array {
    $logged = trim($reason) === '' ? (string)translate_inline('manual entry') : $reason;
    return resurrection_admin_mutation(function () use ($row, $amt, $reason, $logged, $txnid, $payment) {
        global $session;
        $id = (int)$row['acctid'];
        $locked = db_query('SELECT acctid,name,donation FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id]);
        if (count($locked) !== 1 || (string)$locked[0]['donation'] !== (string)$row['donation']) throw new DomainException('Balance changed.');
        if ($txnid > "") {
            $locked_payment = resurrection_donation_payment($txnid, true);
            if ($payment === null || $locked_payment === null || (string)$locked_payment['payid'] !== (string)$payment['payid']) throw new DomainException('Transaction already processed.');
            $result = modulehook("donation_adjustments", array("points"=>$amt,"amount"=>$amt/100,"acctid"=>$id,"messages"=>array()));
            // MySQL rounded a fractional hook result into the integer column; payment.php rounded it explicitly.
            if (!is_numeric($result['points'] ?? null)) throw new UnexpectedValueException('Invalid adjusted points.');
            $points = (int)round((float)$result['points']);
            if (!is_array($result['messages'])) {
                $result['messages'] = array($result['messages']);
            }
            foreach ($result['messages'] as $message) {
                debuglog($message, false, $id, "donation", 0, false);
            }
        } else {
            $points = $amt;
        }
        if (abs($points) > RESURRECTION_DONATION_MAX_POINTS || !resurrection_donation_balance_fits($locked[0], $points)) throw new DomainException('Points out of range.');
        $balance = (int)$locked[0]['donation'] + $points;
        db_query('UPDATE ' . db_prefix('accounts') . ' SET donation=? WHERE acctid=?', true, [$balance, $id]);
        // 1.1.2 added the typed amount to the session and the adjusted points to the database; both now get the points.
        if ($id === (int)$session['user']['acctid']) $session['user']['donation'] = $balance;
        modulehook("donation", array("id"=>$id, "amt"=>$points, "manual"=>($txnid>""?false:true)));
        if ($txnid > "") {
            db_query('UPDATE ' . db_prefix('paylog') . ' SET acctid=?, processed=1 WHERE payid=?', true, [$id, (int)$payment['payid']]);
            debuglog("Received donator points for donating -- Credited manually [$logged]", false, $id, "donation", $points, false);
        } else {
            debuglog("Received donator points -- Manually assigned, not based on a known dollar donation [$logged]", false, $id, "donation", $amt, false);
            // 1.1.2 redirected a transaction credit to the payment log before this notice; only manual entries mail.
            if (!systemmail($id, ...resurrection_donation_letter($points, $reason))) throw new DomainException('Account no longer exists.');
        }
        return ['name' => $locked[0]['name'], 'points' => $points, 'balance' => $balance];
    }, (int)$row['acctid']);
}
