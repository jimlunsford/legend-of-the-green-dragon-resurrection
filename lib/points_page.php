<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Contributor points (donators.php; maintenance task 77; docs/UI-DESIGN-SPEC.md, "Contributor points"), made of the staff's parts
 * (lib/staff_parts.php): the form with who has points under it, and the page of who a name fits. How points are given and taken, the
 * letter and the debug log are lib/admin_authority.php's.
 */

require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/account_page.php';
require_once __DIR__ . '/what_happened.php';

/** How many of those with the most points the page shows. */
const RESURRECTION_POINTS_MOST = 25;

/** An address of the page, with the page it was opened from as its links name it, from the root (resurrection_donation_return()). */
function resurrection_points_address(string $op, string $return): string {
    $parts = array_filter([$op, $return === '' ? '' : 'ret=' . rawurlencode('/' . $return)], static fn (string $part): bool => $part !== '');
    return 'donators.php' . ($parts === [] ? '' : '?' . implode('&', $parts));
}

/** The title, and the way out: the account or the petition the page was opened from, by its name. */
function resurrection_points_header(string $return): void {
    page_header('Contributor Points');
    if ($return === '') return;
    parse_str((string)parse_url($return, PHP_URL_QUERY), $query);
    $number = static fn (string $key): int => is_string($query[$key] ?? null) && preg_match('/\A[1-9][0-9]{0,9}\z/', $query[$key]) === 1 ? (int)$query[$key] : 0;
    if (str_starts_with($return, 'viewpetition.php')) {
        if ($number('id') > 0) resurrection_staff_way_out($return, (string)sprintf_translate('Petition %s', $number('id')));
        return;
    }
    $row = $number('userid') === 0 || $number('userid') > RESURRECTION_ADMIN_MAX_ID ? null : resurrection_admin_account($number('userid'), 'login,name,title,ctitle');
    if ($row !== null) resurrection_staff_way_out($return, resurrection_account_short_name($row));
}

/** "1 point", "5 points". */
function resurrection_points_count(int $points): string {
    return (string)($points === 1 ? translate_inline('1 point') : sprintf_translate('%s points', number_format($points)));
}

/**
 * What an account has: "50 points, none spent", "3 points, 1 spent", "No points".
 * @param array<string, mixed> $row
 */
function resurrection_points_has(array $row): string {
    $spent = (int)$row['donationspent'];
    if ((int)$row['donation'] === 0 && $spent === 0) return (string)translate_inline('No points');
    return resurrection_points_count((int)$row['donation']) . ', ' . ($spent === 0 ? translate_inline('none spent') : sprintf_translate('%s spent', number_format($spent)));
}

/** "Give 5 Points", "Take 1 Point". */
function resurrection_points_press(int $points): string {
    $many = number_format(abs($points));
    return (string)(abs($points) === 1 ? ($points > 0 ? translate_inline('Give 1 Point') : translate_inline('Take 1 Point')) : sprintf_translate($points > 0 ? 'Give %s Points' : 'Take %s Points', $many));
}

/**
 * The page: the form with what was typed, and what is wrong beside its box, then who has the most points.
 * @param array{name: string, amt: string, reason: string, txnid: string} $typed
 * @param array<string, string> $wrong by the field, plain and not translated; 'txnid' is the transaction's, which has no box
 */
function resurrection_points_form(array $typed, string $return, array $wrong = []): void {
    resurrection_points_header($return);
    $labels = ['name' => (string)translate_inline('Who'), 'amt' => (string)translate_inline('How many'), 'reason' => (string)translate_inline('What for')];
    $wrong = array_map(static fn (string $why): string => (string)translate_inline($why), $wrong);
    $boxes = array_intersect_key($labels, $wrong);
    if ($boxes !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was given or taken. Look at:'), array_map(static fn (string $field): array => [$labels[$field], 'donation-' . $field], array_keys($boxes))));
    if (isset($wrong['txnid'])) rawoutput(resurrection_staff_refused($wrong['txnid']));
    $box = static fn (string $field, string $help, string $more = ''): string => resurrection_staff_box(['id' => 'donation-' . $field, 'name' => $field, 'label' => $labels[$field], 'help' => $help, 'value' => $typed[$field],
        'wrong' => $wrong[$field] ?? '', 'more' => 'autocomplete="off"' . $more]);
    $action = resurrection_points_address('op=add1', $return);
    addnav('', $action);
    rawoutput('<form method="POST" action="' . resurrection_admin_text($action) . '">'
        . $box('name', (string)translate_inline('Part of a name is enough. You see who it is before it counts.'), ' maxlength="255"')
        . $box('amt', (string)translate_inline('A minus takes points away.'), ' maxlength="8"')
        . $box('reason', (string)translate_inline('The player reads it in a letter.'))
        . '<input type="hidden" name="txnid" value="' . resurrection_admin_text($typed['txnid']) . '">'
        . ($typed['txnid'] === '' ? '' : resurrection_staff_note((string)sprintf_translate('For transaction: %s', $typed['txnid'])))
        . resurrection_staff_save((string)translate_inline('Next')) . '</form>');

    $rows = db_query('SELECT acctid,login,name,race,donation,donationspent FROM ' . db_prefix('accounts') . ' WHERE donation>0 ORDER BY donation DESC, login LIMIT ' . RESURRECTION_POINTS_MOST);
    $portraits = resurrection_account_portraits($rows);
    rawoutput(resurrection_staff_heading((string)translate_inline('Who Has Points')) . ($rows === [] ? resurrection_staff_note((string)translate_inline('Nobody has any.'))
        : resurrection_staff_rows(array_map(static fn (array $row): string => resurrection_staff_row(['picture' => $portraits[(int)$row['acctid']] ?? '', 'name' => resurrection_account_name($row), 'line' => resurrection_points_has($row),
            'act' => [(string)translate_inline('Give More'), resurrection_points_address('op=add1&name=' . rawurlencode((string)$row['login']), $return)]]), $rows))));
}

/**
 * Who the name fits: the points and what they are for over a row each, with what they have and the press that gives or takes, bound
 * to that account, what it has now and what was typed.
 * @param non-empty-list<array<string, mixed>> $rows
 * @param array{name: string, amt: string, reason: string, txnid: string} $typed
 * @param array<string, mixed>|null $payment
 */
function resurrection_points_matches(array $rows, int $points, array $typed, ?array $payment, string $return): void {
    resurrection_points_header($return);
    $press = resurrection_points_press($points);
    rawoutput(resurrection_staff_heading($press) . resurrection_staff_note((string)(trim($typed['reason']) === '' ? translate_inline('No reason is given.') : sprintf_translate('What for: %s', $typed['reason'])))
        . ($typed['txnid'] === '' ? '' : resurrection_staff_note((string)sprintf_translate('For transaction: %s', $typed['txnid']))));
    $portraits = resurrection_account_portraits($rows);
    $hidden = '';
    foreach (['amt' => (string)$points, 'reason' => $typed['reason'], 'txnid' => $typed['txnid']] as $key => $value) $hidden .= '<input type="hidden" name="' . $key . '" value="' . resurrection_admin_text($value) . '">';
    $list = [];
    foreach ($rows as $row) {
        $id = (int)$row['acctid'];
        $name = resurrection_account_name($row);
        $shown = ['picture' => $portraits[$id] ?? '', 'name' => $name, 'line' => resurrection_points_has($row)];
        // A transaction gives what its hook makes of the points, which only the giving knows.
        if (resurrection_donation_balance_fits($row, $typed['txnid'] !== '' ? 0 : $points)) {
            $shown['act'] = resurrection_staff_press($press, resurrection_points_address('op=add2&id=' . $id, $return),
                resurrection_action_fields('donation-add-' . $id, resurrection_donation_context($row, $points, $typed['reason'], $typed['txnid'], $payment)) . $hidden, $name);
        } else {
            $shown['line'] .= '.';
            $shown['state'] = [(string)($points < 0 ? translate_inline("They don't have that many.") : translate_inline("They can't hold that many.")), false, true];
        }
        $list[] = resurrection_staff_row($shown);
    }
    rawoutput(resurrection_staff_rows($list));
    if (count($rows) === RESURRECTION_DONATION_MATCHES) rawoutput(resurrection_staff_note((string)sprintf_translate('Only the first %s are here. Type more of the name.', number_format(RESURRECTION_DONATION_MATCHES))));
    // Back to the form with what was typed.
    $fields = '';
    foreach ($typed as $key => $value) $fields .= '<input type="hidden" name="' . $key . '" value="' . resurrection_admin_text($value) . '">';
    rawoutput(resurrection_staff_acts([resurrection_staff_press((string)translate_inline('Change It'), resurrection_points_address('', $return), $fields)]));
}

/** What was done, in one line. */
function resurrection_points_said(string $name, int $points, int $balance): string {
    $many = number_format(abs($points));
    $left = number_format($balance);
    return (string)match (true) {
        $points === 1 => sprintf_translate('%s has 1 more contributor point, %s in all.', $name, $left),
        $points > 1 => sprintf_translate('%s has %s more contributor points, %s in all.', $name, $many, $left),
        $points === -1 => sprintf_translate('1 contributor point was taken from %s, who has %s left.', $name, $left),
        default => sprintf_translate('%s contributor points were taken from %s, who has %s left.', $many, $name, $left),
    };
}
