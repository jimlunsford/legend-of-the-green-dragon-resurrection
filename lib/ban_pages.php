<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The bans and adding one (user.php?op=removeban, setupban, saveban, delban; maintenance task 77; docs/UI-DESIGN-SPEC.md, "Bans" and
 * "Adding a ban"), made of the staff's parts (lib/staff_parts.php). Which bans are in force, whom one stops, what a form may hold and
 * what is stored are lib/ban_admin.php's; whom no ban stops is lib/checkban.php's.
 */

require_once __DIR__ . '/ban_admin.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/account_page.php';
require_once __DIR__ . '/player_row.php';
require_once __DIR__ . '/what_happened.php';

/** The way back to the list, on every refusal of a ban page. */
const RESURRECTION_BANS_WAY = ['Back to Bans', 'user.php?op=removeban'];

/** Accounts each part of "Who Else Is Near" names before it says how many more there are. */
const RESURRECTION_BAN_NEAR_SHOWN = 25;

/**
 * What a ban matches, a sentence for each: "The address 198.51.100.", "One browser, 0123456789abcdef0123456789abcdef".
 * @return list<string>
 */
function resurrection_ban_matches(string $ipfilter, string $uniqueid): array {
    $what = [];
    if ($ipfilter !== '') $what[] = (string)sprintf_translate('The address %s', $ipfilter);
    if ($uniqueid !== '') $what[] = (string)sprintf_translate('One browser, %s', $uniqueid);
    return $what;
}

/** A day in words, its year when it is another: "December 30", "January 11, 2027". */
function resurrection_ban_day(int $day, int $now): string {
    return translate_inline(date('F', $day), 'datetime') . date(' j', $day) . (date('Y', $day) === date('Y', $now) ? '' : date(', Y', $day));
}

/** When a ban ends, for its row: "Ends today", "Ends tomorrow", "Ends in 2 days", "For good". */
function resurrection_ban_ends(?int $until, int $now): string {
    if ($until === null) return (string)translate_inline('For good');
    $days = (int)round(((int)strtotime(date('Y-m-d', $until)) - (int)strtotime(date('Y-m-d', $now))) / 86400);
    return (string)($days <= 0 ? translate_inline('Ends today') : ($days === 1 ? translate_inline('Ends tomorrow') : sprintf_translate('Ends in %s days', number_format($days))));
}

/**
 * Whom a ban stops, by name: "Farmboy Grub", "Farmboy Grub and 3 more"; '' for nobody.
 * @param array{accounts: list<array{acctid: mixed, name: mixed}>, total: int, ...} $stops
 */
function resurrection_ban_stopped(array $stops): string {
    if ($stops['accounts'] === []) return '';
    $first = trim((string)full_sanitize((string)$stops['accounts'][0]['name']));
    return $stops['total'] === 1 ? $first : (string)sprintf_translate('%s and %s more', $first, number_format($stops['total'] - 1));
}

/**
 * Who is matched and let in all the same, a sentence for each kind; "more" where the ban stops somebody else.
 * @param array{total: int, staff: int, override: int, ...} $stops
 * @return list<string>
 */
function resurrection_ban_let_in(array $stops): array {
    $said = [];
    foreach (['staff' => [['1 is on the staff, and no ban stops them.', '%s are on the staff, and no ban stops them.'], ['1 more is on the staff, and no ban stops them.', '%s more are on the staff, and no ban stops them.']],
        'override' => [['1 is never stopped by a ban: their account says so.', '%s are never stopped by a ban: their accounts say so.'], ['1 more is never stopped by a ban: their account says so.', '%s more are never stopped by a ban: their accounts say so.']]] as $why => $words) {
        $count = $stops[$why];
        if ($count === 0) continue;
        [$one, $many] = $words[$stops['total'] === 0 ? 0 : 1];
        $said[] = (string)($count === 1 ? translate_inline($one) : sprintf_translate($many, number_format($count)));
    }
    return $said;
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The list's page: every ban in force, or those that end within a span; the soonest first, and for good last.
 * @param list<array<string, mixed>> $bans the bans rows, in that order
 */
function resurrection_ban_list(string $duration, array $bans): void {
    page_header('Bans');
    resurrection_staff_title_act('user.php?op=setupban', (string)translate_inline('Add a Ban'));
    $chosen = $duration === 'forever' ? '' : $duration;
    $options = [['', (string)translate_inline('Every Ban')]];
    foreach (RESURRECTION_BAN_LIST_DURATIONS as $span) $options[] = [$span, (string)sprintf_translate('Ending within %s', translate_inline($span))];
    rawoutput(resurrection_staff_find('user.php?op=removeban', ['post' => true, 'choice' => ['name' => 'duration', 'label' => (string)translate_inline('Show'), 'options' => $options, 'chosen' => $chosen], 'button' => (string)translate_inline('Show')]));
    $now = time();
    $rows = array_map(static fn (array $row): string => resurrection_ban_list_row($row, $now), $bans);
    rawoutput($rows === [] ? resurrection_staff_note((string)($chosen === '' ? translate_inline('No ban is in force.') : translate_inline('No ban in force ends within this span.'))) : resurrection_staff_rows($rows));
    rawoutput(resurrection_staff_note(translate_inline('A ban stops an address or a computer, and everyone who uses it.') . ' ' . translate_inline("It stops them at the login: whoever is in the game stays until they log out.")));
}

/**
 * A ban's row: whom it stops, why, who set it and when it ends; "Lift", which asks first; and the rest under "More".
 * @param array<string, mixed> $row
 */
function resurrection_ban_list_row(array $row, int $now): string {
    $ipfilter = (string)$row['ipfilter'];
    $uniqueid = (string)$row['uniqueid'];
    $stops = resurrection_ban_stops($ipfilter, $uniqueid);
    $who = resurrection_ban_stopped($stops);
    $matches = resurrection_ban_matches($ipfilter, $uniqueid);
    // The list of names as XML (1.1.2's "Click to show users") still answers at its address, which the list allows.
    addnav('', 'user.php?op=removeban&subop=xml&ip=' . rawurlencode($ipfilter) . '&id=' . rawurlencode($uniqueid));
    $reason = trim((string)full_sanitize((string)$row['banreason']));
    $by = trim((string)full_sanitize((string)$row['banner']));
    $until = resurrection_ban_holds_until($row['banexpire'] === null ? null : (string)$row['banexpire']);
    $more = [];
    foreach ($stops['accounts'] as $account) $more[] = resurrection_staff_button(trim((string)full_sanitize((string)$account['name'])), 'user.php?op=edit&userid=' . (int)$account['acctid']);
    $lines = [];
    if ($stops['total'] > count($stops['accounts'])) $lines[] = (string)sprintf_translate('And %s more.', number_format($stops['total'] - count($stops['accounts'])));
    array_push($lines, ...resurrection_ban_let_in($stops), ...array_map(static fn (string $what): string => str_ends_with($what, '.') ? $what : $what . '.', $matches));
    $lines[] = (string)($until === null ? translate_inline('It has no last day.') : sprintf_translate('Its last day is %s.', resurrection_ban_day($until, $now)));
    $hit = resurrection_staff_ago($row['lasthit'] === null ? null : (string)$row['lasthit'], $now);
    $lines[] = (string)($hit === '' ? translate_inline("It hasn't stopped anybody yet.") : sprintf_translate('It last stopped somebody %s.', $hit));
    foreach ($lines as $line) $more[] = "<p class='rz-smore-line'>" . resurrection_admin_text($line) . '</p>';
    // A screen reader hears what the ban is on where there is nobody to name.
    $about = $who === '' ? implode(', ', $matches) : $who;
    return resurrection_staff_row(['name' => $who === '' ? (string)translate_inline('Nobody Yet') : $who, 'about' => $about,
        'line' => implode(' ', array_filter([$reason === '' ? (string)translate_inline('No reason.') : '"' . $reason . '"', $by === '' ? '' : (string)sprintf_translate('Set by %s.', $by)], static fn (string $part): bool => $part !== '')),
        'state' => [resurrection_ban_ends($until, $now), $until !== null, true],
        'act' => resurrection_staff_press((string)translate_inline('Lift'), 'user.php?op=delban', resurrection_csrf_field() . '<input type="hidden" name="ipfilter" value="' . resurrection_admin_text($ipfilter) . '"><input type="hidden" name="uniqueid" value="' . resurrection_admin_text($uniqueid) . '">', $about),
        'more' => $more]);
}

/**
 * "Lift" asks on a page from the server first (maintenance task 20), naming what the bans are on and whom they stop; its answer,
 * confirmed=1 with a fresh CSRF token, returns here.
 * @param non-empty-list<array<string, mixed>> $bans every ban on that address and browser: they go together
 */
function resurrection_ban_ask(string $ipfilter, string $uniqueid, array $bans): void {
    if (!array_key_exists('confirmed', $_POST)) page_header('Bans');
    $now = time();
    $count = count($bans);
    $lines = $count === 1 ? [] : [(string)($count === 2 ? translate_inline('2 bans stand on it, and both go.') : sprintf_translate('%s bans stand on it, and all of them go.', number_format($count)))];
    foreach (array_slice($bans, 0, RESURRECTION_BAN_STOPPED_SHOWN) as $ban) {
        $until = resurrection_ban_holds_until($ban['banexpire'] === null ? null : (string)$ban['banexpire']);
        $its = [(string)sprintf_translate('Reason: %s', full_sanitize((string)$ban['banreason'])), (string)($until === null ? translate_inline('It is permanent.') : sprintf_translate('It holds through %s.', resurrection_ban_day($until, $now)))];
        array_push($lines, ...($count === 1 ? $its : [implode(' · ', $its)]));
    }
    $stops = resurrection_ban_stops($ipfilter, $uniqueid);
    $lines[] = (string)match ($stops['total']) {
        0 => translate_inline('It stops no account now.'),
        1 => translate_inline('It stops 1 account, which can sign in again at once.'),
        default => sprintf_translate('It stops %s accounts, which can sign in again at once.', number_format($stops['total'])),
    };
    $lines[] = (string)($count === 1 ? translate_inline('The ban is deleted, with its reason and end date: to ban again, add a new ban.') : translate_inline('The bans are deleted, with their reasons and end dates: to ban again, add a new ban.'));
    resurrection_staff_question('user.php?op=delban', 'Bans', (string)($count === 1 ? translate_inline('Lift this ban?') : translate_inline('Lift these bans?')), implode(', ', resurrection_ban_matches($ipfilter, $uniqueid)), $lines,
        (string)($count === 1 ? translate_inline('Lift the ban') : translate_inline('Lift the bans')), RESURRECTION_BANS_WAY[1], null, ['ipfilter' => $ipfilter, 'uniqueid' => $uniqueid]);
}

/** What "Lift" did, in one line. */
function resurrection_ban_lifted(string $ipfilter, string $uniqueid, int $count): string {
    $what = implode(', ', resurrection_ban_matches($ipfilter, $uniqueid));
    return (string)match ($count) {
        0 => translate_inline('That ban was gone already. Nothing was changed.'),
        1 => sprintf_translate('The ban is lifted: %s', $what),
        default => sprintf_translate('%s bans are lifted: %s', number_format($count), $what),
    };
}

// ---------------------------------------------------------------------------------------------------------------------
// Adding one.
// ---------------------------------------------------------------------------------------------------------------------

/** What saving a ban did, in one line: whom it stops, the account it was made from first ($userid, 0 for none), and until when. */
function resurrection_ban_saved(string $type, string $value, ?string $expire, int $userid = 0): string {
    $stops = resurrection_ban_stops($type === 'ip' ? $value : '', $type === 'id' ? $value : '', $userid);
    $who = resurrection_ban_stopped($stops);
    $day = $expire === null ? '' : resurrection_ban_day((int)strtotime($expire), time());
    if ($who !== '') {
        [$until, $good] = $stops['total'] === 1 ? ['%s is banned through %s.', '%s is banned for good.'] : ['%s are banned through %s.', '%s are banned for good.'];
        return (string)($day === '' ? sprintf_translate($good, $who) : sprintf_translate($until, $who, $day));
    }
    return implode(' ', [(string)($day === '' ? translate_inline('The ban is set for good. It stops nobody yet.') : sprintf_translate('The ban is set through %s. It stops nobody yet.', $day)), ...resurrection_ban_let_in($stops)]);
}

/**
 * The form's page, for an account when it has a number: its address and its browser are in the boxes, and who else is near under
 * them. $sent is a ban that was refused (resurrection_ban_posted()): the form as it was sent, and why beside each box.
 * @param array{type: string, ip: string, id: string, duration: string, reason: string, wrong: array<string, string>}|null $sent
 */
function resurrection_ban_form(int $userid, string $reason, ?array $sent = null): void {
    $row = $userid === 0 ? null : resurrection_admin_account($userid, 'acctid,login,name,title,ctitle,lastip,uniqueid,banoverride,superuser');
    if ($row === null) {
        page_header('Add a Ban');
        resurrection_staff_way_out(RESURRECTION_BANS_WAY[1], (string)translate_inline('Bans'));
    } else {
        resurrection_staff_name_header('Ban %s', resurrection_account_name($row));
        resurrection_staff_way_out('user.php?op=edit&userid=' . $userid, (string)translate_inline('Their Account'));
    }
    $wrong = array_map(static fn (string $why): string => (string)translate_inline($why), $sent['wrong'] ?? []);
    $labels = ['ip' => (string)translate_inline('The address'), 'id' => (string)translate_inline('The browser'), 'duration' => (string)translate_inline('How many days'), 'reason' => (string)translate_inline('Why')];
    $ids = ['ip' => 'ip', 'id' => 'ban-id', 'duration' => 'duration', 'reason' => 'ban-reason'];
    if ($wrong !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nobody was banned. Look at:'), array_map(static fn (string $field): array => [$labels[$field], $ids[$field]], array_keys($wrong))));
    $exempt = $row === null ? '' : resurrection_ban_exempt($row);
    if ($exempt !== '') {
        rawoutput(resurrection_staff_warning((string)sprintf_translate('No ban stops %s.', resurrection_account_short_name($row)), (string)($exempt === 'staff' ? translate_inline('They are on the staff.') : translate_inline('Their account says a ban never stops them.'))
            . ' ' . translate_inline('It still stops everybody else it matches.')));
    }
    $lastip = (string)($row['lastip'] ?? '');
    $browser = (string)($row['uniqueid'] ?? '');
    $ranges = resurrection_ban_ranges($lastip);
    // A home has the start of an address with colons; its machines have the end, and change it.
    $address = str_contains($lastip, ':') && !str_contains($lastip, '.') ? $ranges[0] : $lastip;
    $start = (string)translate_inline('The start of one, such as 192.0.2., stops the whole range.');
    if ($address !== $lastip) $start = (string)sprintf_translate(substr_count($address, ':') === 4 && !str_contains($address, '::') ? "The first four groups of %s, one home's. The start of one stops the whole range." : "The start of %s, one home's. The start of one stops the whole range.", $lastip);
    $typed = $sent ?? ['type' => $address === '' && $browser !== '' ? 'id' : 'ip', 'ip' => $address, 'id' => $browser, 'duration' => '14', 'reason' => $reason];
    $action = 'user.php?op=saveban' . ($row === null ? '' : '&userid=' . $userid);
    addnav('', $action);
    $box = static fn (string $field, string $help, string $more, string $class = ''): string => resurrection_staff_box(['id' => $ids[$field], 'name' => $field, 'label' => $labels[$field], 'help' => $help, 'value' => $typed[$field], 'wrong' => $wrong[$field] ?? '', 'more' => $more]
        + ($class === '' ? [] : ['class' => $class]));
    rawoutput('<form method="POST" action="' . resurrection_admin_text($action) . '" class="rz-sban">' . resurrection_ban_fields()
        . resurrection_staff_kinds((string)translate_inline('What to stop'), 'type', [['ip', 'ipradio', (string)translate_inline('An address'), (string)translate_inline('Everyone who comes from it, a whole house or school too')],
            ['id', 'ban-type-id', (string)translate_inline('A browser'), (string)translate_inline('One browser, whoever uses it. Clearing its cookies gets around it')]], $typed['type'])
        . $box('ip', $start, 'maxlength="' . RESURRECTION_BAN_ADDRESS_LENGTH . '" autocomplete="off" autocapitalize="none" spellcheck="false"', 'rz-sban-address')
        . $box('id', (string)translate_inline("Its number, which stands in an account's Stored Records."), 'maxlength="' . RESURRECTION_BAN_BROWSER_LENGTH . '" autocomplete="off" autocapitalize="none" spellcheck="false"', 'rz-sban-browser')
        . $box('duration', (string)translate_inline('0 means for good.'), 'inputmode="numeric" autocomplete="off"')
        . $box('reason', (string)translate_inline('The player sees it.'), 'maxlength="255"')
        . resurrection_staff_save((string)translate_inline('Ban')) . '</form>');
    if ($row !== null) rawoutput(resurrection_staff_fold((string)translate_inline('Who Else Is Near'), (string)translate_inline('The same browser, or an address that starts the same'), resurrection_ban_near($row, $ranges)));
}

/**
 * "Who Else Is Near" an account: the accounts with its browser, then those whose address starts as its own does, each range without
 * whom a narrower one has already. "Use This" puts the range or the browser in the form, by the page's script; without it the ranges
 * can be read and typed.
 * @param array<string, mixed> $row
 * @param list<string> $ranges
 */
function resurrection_ban_near(array $row, array $ranges): string {
    $id = (int)$row['acctid'];
    $browser = (string)$row['uniqueid'];
    $groups = [];
    if ($browser === '') $out = resurrection_staff_note((string)translate_inline('There is no browser on record for them, so nobody else can have the same one.'));
    else {
        $out = '';
        $groups[] = [(string)translate_inline('The Same Browser'), ['ban-id', $browser, 'ban-type-id'], resurrection_ban_same_browser($browser, $id)];
    }
    $narrower = '';
    foreach ($ranges as $range) {
        $groups[] = [(string)sprintf_translate($range === (string)$row['lastip'] ? 'The Address %s' : 'Addresses That Start %s', $range), ['ip', $range, 'ipradio'], resurrection_ban_same_start($range, $narrower, $id)];
        $narrower = $range;
    }
    $now = time();
    foreach ($groups as [$title, [$box, $value, $radio], [$accounts, $total]]) {
        $use = (string)translate_inline('Use This');
        $out .= "<div class='rz-snear'><h3>" . resurrection_admin_text($title) . '</h3><button type="button" class="button" data-rz-fill="' . $box . '" data-rz-fill-value="' . resurrection_admin_text($value) . '" data-rz-fill-check="' . $radio
            . '" aria-label="' . resurrection_admin_text($use . ': ' . $title) . '" hidden data-rz-scripted>' . resurrection_admin_text($use) . '</button></div>';
        $portraits = resurrection_account_portraits($accounts);
        $out .= $accounts === [] ? resurrection_staff_note((string)translate_inline('Nobody else.')) : resurrection_staff_rows(array_map(static function (array $account) use ($portraits, $now): string {
            $exempt = resurrection_ban_exempt($account);
            $last = resurrection_account_last_on($account['laston'] === null ? null : (string)$account['laston'], $now);
            return resurrection_staff_row(['picture' => $portraits[(int)$account['acctid']] ?? '', 'name' => resurrection_account_name($account), 'href' => 'user.php?op=edit&userid=' . (int)$account['acctid'], 'in' => true,
                'line' => array_values(array_filter([$last === translate_inline('never on') ? sprintf_translate('%s, never on', (string)$account['lastip']) : sprintf_translate('%s, last on %s', (string)$account['lastip'], $last),
                    $exempt === '' ? '' : ($exempt === 'staff' ? translate_inline('On the staff: no ban stops them.') : translate_inline('No ban stops them.'))], static fn (string $line): bool => $line !== ''))]);
        }, $accounts));
        if ($total > count($accounts)) $out .= resurrection_staff_note((string)sprintf_translate('And %s more.', number_format($total - count($accounts))));
    }
    return $out;
}

/**
 * The accounts that have a browser, but one: the first of them by their address, and how many there are.
 * @return array{0: list<array<string, mixed>>, 1: int}
 */
function resurrection_ban_same_browser(string $browser, int $but): array {
    $rows = db_query('SELECT acctid,login,name,race,lastip,laston,banoverride,superuser FROM ' . db_prefix('accounts') . ' WHERE uniqueid=? AND acctid<>? ORDER BY lastip,login LIMIT ?', true, [$browser, $but, RESURRECTION_BAN_NEAR_SHOWN]);
    return [$rows, count($rows) < RESURRECTION_BAN_NEAR_SHOWN ? count($rows) : (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE uniqueid=? AND acctid<>?', true, [$browser, $but])[0]['n']];
}

/**
 * The accounts whose last address starts as given, but one, and but those of a narrower start ('' for none).
 * @return array{0: list<array<string, mixed>>, 1: int}
 */
function resurrection_ban_same_start(string $start, string $narrower, int $but): array {
    $bound = [resurrection_ban_like_prefix($start), $narrower === '' ? '' : resurrection_ban_like_prefix($narrower), $but];
    $rows = db_query('SELECT acctid,login,name,race,lastip,laston,banoverride,superuser FROM ' . db_prefix('accounts') . " WHERE lastip LIKE ? ESCAPE '|' AND NOT (lastip LIKE ? ESCAPE '|') AND acctid<>? ORDER BY lastip,login LIMIT ?", true, [...$bound, RESURRECTION_BAN_NEAR_SHOWN]);
    return [$rows, count($rows) < RESURRECTION_BAN_NEAR_SHOWN ? count($rows)
        : (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . " WHERE lastip LIKE ? ESCAPE '|' AND NOT (lastip LIKE ? ESCAPE '|') AND acctid<>?", true, $bound)[0]['n']];
}
