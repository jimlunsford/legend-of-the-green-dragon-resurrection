<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/checkban.php';

/**
 * 1.1.2's "Will Expire Within" spans, now one choice on the page (maintenance tasks 15 and 77). Any other duration in an address, and
 * "forever" (1.1.2's "all bans"), shows every ban in force.
 */
const RESURRECTION_BAN_LIST_DURATIONS = ['1 week', '2 weeks', '3 weeks', '4 weeks', '2 months', '3 months', '4 months',
    '5 months', '6 months', '1 year', '2 years', '4 years'];
/** The longest timed ban saveban accepts, in days. */
const RESURRECTION_BAN_MAX_DAYS = 36500;
/** What bans.ipfilter and bans.uniqueid hold. */
const RESURRECTION_BAN_ADDRESS_LENGTH = 40;
const RESURRECTION_BAN_BROWSER_LENGTH = 32;

/** The start of an address for LIKE ... ESCAPE '|': a stored % or _ matches only itself. */
function resurrection_ban_like_prefix(string $prefix): string {
    return strtr($prefix, ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
}

/**
 * A ban in force, by sign-in's rule (lib/checkban.php, unchanged): a permanent ban (no end date), or one whose end date
 * is today or later, so a ban holds through the whole of its end date. The Bans list, every span and Staff home's count
 * use this one rule (maintenance task 15; until then the list's 1 week view and Staff home's count disagreed about a
 * ban that ended earlier today, maintenance task 14's item 5). The bound value is today's date.
 */
const RESURRECTION_BAN_IN_FORCE = '(banexpire IS NULL OR banexpire>=?)';

/** The value RESURRECTION_BAN_IN_FORCE binds: today's date, as sign-in binds it. */
function resurrection_ban_in_force_from(int $now): string {
    return date('Y-m-d', $now);
}

/**
 * The bans list's filter: All (every ban in force, permanent ones included), or the bans in force that end within a
 * span from now (1.1.2's spans; a permanent ban ends within none). Returns the WHERE text and its bound values.
 * @return array{0: string, 1: list<string>}
 */
function resurrection_ban_list_where(string $duration, int $now): array {
    if ($duration === '' || $duration === 'forever') return [' WHERE ' . RESURRECTION_BAN_IN_FORCE, [resurrection_ban_in_force_from($now)]];
    return [' WHERE ' . RESURRECTION_BAN_IN_FORCE . ' AND banexpire IS NOT NULL AND banexpire<=?',
        [resurrection_ban_in_force_from($now), date('Y-m-d H:i:s', (int)strtotime('+' . $duration, $now))]];
}

/** When a ban stops holding: the end of its end date (sign-in's rule), or null for a permanent ban. */
function resurrection_ban_holds_until(?string $banexpire): ?int {
    if ($banexpire === null) return null;
    return (int)strtotime(date('Y-m-d', (int)strtotime($banexpire)) . ' 23:59:59');
}

/** How many of the accounts a ban stops its row names, before it says how many more there are. */
const RESURRECTION_BAN_STOPPED_SHOWN = 5;
const RESURRECTION_BAN_MATCH = " WHERE (? <> '' AND SUBSTRING(lastip,1,LENGTH(?))=?) OR (? <> '' AND uniqueid=?)";

/**
 * The accounts a ban stops, as sign-in matches them: an account whose last address starts with the ban's, or whose browser is the
 * ban's. One that no ban stops (resurrection_ban_exempt(), lib/checkban.php) is not among them, and is counted apart, by why. The
 * first few by login, the account $first before them all when it is one of them, and how many there are in all.
 * @return array{accounts: list<array{acctid: mixed, name: mixed}>, total: int, staff: int, override: int}
 */
function resurrection_ban_stops(string $ipfilter, string $uniqueid, int $first = 0): array {
    $bound = [$ipfilter, $ipfilter, $ipfilter, $uniqueid, $uniqueid];
    $many = ['' => 0, 'staff' => 0, 'override' => 0];
    // Few accounts have flags of their own, so a group for each is few rows, and the rule is asked, not written again.
    foreach (db_query('SELECT banoverride,superuser,COUNT(*) AS n FROM ' . db_prefix('accounts') . RESURRECTION_BAN_MATCH . ' GROUP BY banoverride,superuser', true, $bound) as $group) {
        $many[resurrection_ban_exempt($group)] += (int)$group['n'];
    }
    $accounts = [];
    if ($many[''] > 0) {
        // Whoever is let in may stand before the first few.
        $rows = db_query('SELECT acctid,name,banoverride,superuser FROM ' . db_prefix('accounts') . RESURRECTION_BAN_MATCH . ' ORDER BY acctid=? DESC,login LIMIT ?', true, [...$bound, $first, RESURRECTION_BAN_STOPPED_SHOWN + $many['staff'] + $many['override']]);
        foreach ($rows as $row) {
            if (resurrection_ban_exempt($row) === '' && count($accounts) < RESURRECTION_BAN_STOPPED_SHOWN) $accounts[] = ['acctid' => $row['acctid'], 'name' => $row['name']];
        }
    }
    return ['accounts' => $accounts, 'total' => $many[''], 'staff' => $many['staff'], 'override' => $many['override']];
}

/** The span the list's address or its choice names: a listed duration, "forever", or "" (every ban). */
function resurrection_ban_list_duration(mixed $duration): string {
    return is_string($duration) && ($duration === 'forever' || in_array($duration, RESURRECTION_BAN_LIST_DURATIONS, true)) ? $duration : '';
}

/** The address of the list of a span: today's own, as every link to it has been. */
function resurrection_ban_list_address(string $duration = ''): string {
    return 'user.php?op=removeban' . ($duration === '' || $duration === 'forever' ? '' : '&duration=' . str_replace(' ', '+', $duration));
}

/**
 * The starts of an address that stop more and more of what is near it, the narrowest first (maintenance task 77; 1.1.2 cut a letter at
 * a time). One with dots is cut at its dots: the whole, three parts, two. One with colons is cut at its colons, where a home has one
 * start and each of its machines, day by day, another end: four groups, then three. A "::" stands for groups that are nought, so a
 * cut never goes past one, and none is shorter; what has no group before it ("::1") is only itself.
 * @return list<string>
 */
function resurrection_ban_ranges(string $address): array {
    if ($address === '') return [];
    if (str_contains($address, '.')) {
        // With a "::ffff:" before them, the dots are an address with dots still.
        $at = strrpos($address, ':');
        $before = $at === false ? '' : substr($address, 0, $at + 1);
        $parts = explode('.', substr($address, strlen($before)));
        return count($parts) !== 4 ? [$address] : [$address, $before . $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.', $before . $parts[0] . '.' . $parts[1] . '.'];
    }
    if (!str_contains($address, ':') || str_starts_with($address, '::')) return [$address];
    $double = strpos($address, '::');
    $ranges = [];
    foreach ([4, 3] as $groups) {
        $end = 0;
        for ($group = 1; $group <= $groups; $group++) {
            $colon = strpos($address, ':', $end);
            if ($colon === false) return [$address];
            $end = $colon + 1;
            if ($colon === $double && $group < $groups) { $end++; break; }
        }
        $ranges[] = substr($address, 0, $end);
    }
    return array_values(array_unique($ranges));
}

/** The setupban form's one-use intent. */
function resurrection_ban_fields(): string {
    return resurrection_action_fields('user-ban', 'ban');
}

/**
 * The posted ban as it was typed, and what is wrong with it, by the box: an address or a browser, days, and a reason, which the
 * player sees at the login. Only the box that is chosen is looked at, not the other. A form with a field that is no text, or no
 * choice the page has, is refused whole.
 * @return array{type: string, ip: string, id: string, duration: string, reason: string, wrong: array<string, string>}
 */
function resurrection_ban_posted(): array {
    $sent = ['type' => \Resurrection\Http\Input::choice($_POST, 'type', ['ip', 'id'], '')];
    foreach (['ip', 'id', 'duration', 'reason'] as $field) $sent[$field] = \Resurrection\Http\Input::string($_POST, $field);
    $wrong = [];
    $type = $sent['type'];
    $value = resurrection_ban_value($sent);
    $cookie = is_string($_COOKIE['lgi'] ?? null) ? $_COOKIE['lgi'] : '';
    if ($type === 'ip') {
        if ($value === '') $wrong['ip'] = 'Write an address, or the start of one.';
        elseif (preg_match('/\A[0-9a-f.:]+\z/', $value) !== 1) $wrong['ip'] = 'An address has only digits, the letters a to f, dots and colons.';
        elseif (strlen($value) > RESURRECTION_BAN_ADDRESS_LENGTH) $wrong['ip'] = 'That is longer than any address.';
        elseif (str_starts_with(strtolower((string)($_SERVER['REMOTE_ADDR'] ?? '')), $value)) $wrong['ip'] = "You don't really want to ban yourself now do you?? That's your own address.";
    } elseif ($value === '') $wrong['id'] = "Write a browser's number.";
    elseif (strlen($value) > RESURRECTION_BAN_BROWSER_LENGTH || !mb_check_encoding($value, 'UTF-8')) $wrong['id'] = "That isn't a browser's number.";
    elseif ($value === $cookie) $wrong['id'] = "You don't really want to ban yourself now do you?? That's your own browser.";
    if (preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/', trim($sent['duration'])) !== 1 || (int)trim($sent['duration']) > RESURRECTION_BAN_MAX_DAYS) $wrong['duration'] = 'Use a whole number from 0 to 36500, with no commas.';
    if (!mb_check_encoding($sent['reason'], 'UTF-8')) $wrong['reason'] = "That couldn't be read. Type it again.";
    elseif (trim($sent['reason']) === '') $wrong['reason'] = 'Write a reason. A ban needs one.';
    elseif (strlen($sent['reason']) > 255) $wrong['reason'] = 'Too long. Use fewer letters.';
    return $sent + ['wrong' => $wrong];
}

/**
 * What the chosen box holds: an address in small letters, as the server has them.
 * @param array{type: string, ip: string, id: string, ...} $sent
 */
function resurrection_ban_value(array $sent): string {
    return $sent['type'] === 'ip' ? strtolower(trim($sent['ip'])) : trim($sent['id']);
}

/**
 * saveban: a ban with something wrong comes back as it was typed, before its form is used up, and nothing is stored. Else the row and
 * its debug log line are one transaction. $way is the way back of a form that was used already, or fails.
 * @param array{0: string, 1: string} $way
 * @return array{type: string, value: string, expire: string|null, ...}|array{type: string, ip: string, id: string, duration: string, reason: string, wrong: non-empty-array<string, string>}
 */
function resurrection_ban_save(array $way): array {
    try { $sent = resurrection_ban_posted(); }
    catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'the ban form', $way); }
    if ($sent['wrong'] !== []) return $sent;
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, 'user-ban', 'ban', $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
    $ban = ['type' => $sent['type'], 'value' => resurrection_ban_value($sent), 'reason' => $sent['reason']];
    $days = (int)trim($sent['duration']);
    $expire = $days === 0 ? null : date('Y-m-d', strtotime('+' . $days . ' days'));
    try {
        resurrection_player_mutation(function () use ($ban, $expire): void {
            global $session;
            db_query('INSERT INTO ' . db_prefix('bans') . ' (banner,' . ($ban['type'] === 'ip' ? 'ipfilter' : 'uniqueid') . ',banexpire,banreason) VALUES (?,?,?,?)', true,
                [resurrection_ban_banner((string)$session['user']['name']), $ban['value'], $expire, $ban['reason']]);
            // 1.1.2 logged the zero date for a permanent ban.
            debuglog('entered a ban: ' . ($ban['type'] === 'ip' ? 'IP: ' : 'ID: ') . $ban['value'] . ' Ends after: ' . ($expire ?? '0000-00-00') . '  Reason: "' . $ban['reason'] . '"');
        });
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the ban form', $way); }
    return ['type' => $ban['type'], 'value' => $ban['value'], 'expire' => $expire];
}

/** Who set a ban, as bans.banner holds it: 50 letters, where a name with its title and its colors has up to 60. */
function resurrection_ban_banner(string $name): string {
    return mb_strlen($name, 'UTF-8') <= 50 ? $name : mb_substr((string)full_sanitize($name), 0, 50, 'UTF-8');
}
