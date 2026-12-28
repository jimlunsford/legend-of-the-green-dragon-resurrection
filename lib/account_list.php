<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/staff_parts.php';
/*
 * Accounts (user.php), maintenance task 15: the list opens on every account, most recently on first, a page at a time; a
 * search pages through every match. Since maintenance task 75 it is the staff's list of rows (lib/staff_parts.php), each with
 * the player's portrait, and its find has the order beside the box.
 */

/** The list's order when no sort is chosen: the most recently on first (lib/lookup_user.php ends every order on the ID). */
const RESURRECTION_ACCOUNT_LIST_ORDER = 'laston DESC';

/**
 * Accounts a page. Fifty rows are one short query, a desktop list a few screens long, and on a phone about as far as
 * anyone scrolls before searching instead; 1.1.2 showed up to 100 and refused more.
 */
const RESURRECTION_ACCOUNT_PAGE_SIZE = 50;

/** The orders: the sort's value (lib/lookup_user.php's columns; '' is the one the list opens with) and what it is called. */
const RESURRECTION_ACCOUNT_SORTS = ['' => 'Last On', 'acctid' => 'Number', 'login' => 'Login', 'name' => 'Name', 'level' => 'Level',
    'laston' => 'Longest Away', 'gentimecount' => 'Pages Seen', 'lastip' => 'Network Address', 'uniqueid' => 'Browser', 'emailaddress' => 'Email'];

/**
 * An address of the list: the chosen sort, the search and the page, in that order, each only when it is set. Every
 * address the page prints is offered to the navigation check.
 */
function resurrection_account_list_link(string $sort, string $query, int $page): string {
    $parts = [];
    if ($sort !== '') $parts[] = 'sort=' . rawurlencode($sort);
    if ($query !== '') $parts[] = 'q=' . rawurlencode($query);
    if ($page > 1) $parts[] = 'page=' . $page;
    $link = 'user.php' . ($parts !== [] ? '?' . implode('&', $parts) : '');
    addnav('', $link);
    return $link;
}

/** The find, a POST: an email or a network address may be typed in it. $module is what the old module links carry. */
function resurrection_account_find(string $query, string $sort, string $module): string {
    $options = [];
    foreach (RESURRECTION_ACCOUNT_SORTS as $value => $words) $options[] = [(string)$value, translate_inline($words)];
    // An address may say the same order in another way, or one the choice has not: it stays chosen.
    $chosen = strcasecmp($sort, RESURRECTION_ACCOUNT_LIST_ORDER) === 0 ? '' : (string)preg_replace('/ ASC\z/i', '', $sort);
    if (!isset(RESURRECTION_ACCOUNT_SORTS[$chosen])) $options[] = [$chosen, translate_inline('Another Order')];
    return resurrection_staff_find('user.php?op=search' . $module, [
        'post' => true,
        'box' => ['name' => 'q', 'label' => translate_inline('Name, login, email or number'), 'value' => $query, 'most' => 255],
        'choice' => ['name' => 'sort', 'label' => translate_inline('Order'), 'options' => $options, 'chosen' => $chosen],
        'button' => translate_inline('Find'),
        'clear' => $query === '' ? null : [translate_inline('Clear'), 'user.php'],
    ]);
}

/** The way back to the list from the ban pages. */
function resurrection_account_back_link(): void {
    addnav('', 'user.php');
    rawoutput("<p class='rz-admin-back'><a href='user.php'>" . resurrection_admin_text(translate_inline('Back to Accounts')) . "</a></p>");
}

/** The line over the list: how many accounts there are, or match what, and which of them this page shows. */
function resurrection_account_list_summary(int $total, int $page, int $shown, string $query): string {
    $first = ($page - 1) * RESURRECTION_ACCOUNT_PAGE_SIZE + 1;
    $which = match (true) {
        $total === $shown => '',
        $shown === 1 => ' ' . sprintf_translate('This is number %s.', number_format($first)),
        default => ' ' . sprintf_translate('These are %s to %s.', number_format($first), number_format($first + $shown - 1)),
    };
    if ($query === '') {
        return ($total === 0 ? translate_inline('There are no accounts.') : ($total === 1 ? translate_inline('1 account, shown here.')
            : sprintf_translate($which === '' ? '%s accounts, all shown here.' : '%s accounts.', number_format($total)))) . $which;
    }
    return ($total === 0 ? sprintf_translate('No account matches "%s".', $query) : ($total === 1 ? sprintf_translate('1 account matches "%s".', $query)
        : sprintf_translate($which === '' ? '%s accounts match "%s", all shown here.' : '%s accounts match "%s".', number_format($total), $query))) . $which;
}

/**
 * Whether the player is on: signed in, and their last page within the time that signs a player out.
 * @param array<string, mixed> $row
 */
function resurrection_account_playing(array $row): bool {
    return !empty($row['loggedin']) && time() - (int)strtotime((string)$row['laston']) < (int)getsetting('LOGINTIMEOUT', 900);
}

/** When they were last on, by the server's days, to stand in a line: "today", "yesterday", "3 days ago", "never on". */
function resurrection_account_last_on(?string $laston, int $now): string {
    $when = $laston === null || $laston === '' || str_starts_with($laston, '0000') ? false : strtotime($laston);
    if ($when === false) return translate_inline('never on');
    $days = (int)round(((int)strtotime(date('Y-m-d', $now)) - (int)strtotime(date('Y-m-d', $when))) / 86400);
    return $days <= 0 ? translate_inline('today') : ($days === 1 ? translate_inline('yesterday') : sprintf_translate('%s days ago', number_format($days)));
}

/**
 * The players' portraits as mail shows them (resurrection_mail_portrait(), lib/mail_view.php), account => markup, with one
 * query for all of them. Thornquill's Gallery looks up one player at a time in its hook, so what its players show is read
 * here together, by its own rule and its own reader of a key; any other module's hook is asked for each player, as ever.
 * @param list<array<string, mixed>> $rows with acctid and race
 * @return array<int, string>
 */
function resurrection_account_portraits(array $rows): array {
    global $blocked_modules, $modulehook_queries;
    if ($rows === []) return [];
    require_once __DIR__ . '/mail_view.php';
    require_once __DIR__ . '/commentary.php';
    require_once __DIR__ . '/../src/Ui/Art.php';
    $ids = array_map(static fn (array $row): int => (int)$row['acctid'], $rows);
    $chosen = [];
    if (is_module_active('gallery') && injectmodule('gallery') && function_exists('gallery_key')) {
        foreach (db_query('SELECT shown.userid,shown.value FROM ' . db_prefix('module_userprefs') . ' AS shown JOIN ' . db_prefix('module_userprefs') . " AS owned ON owned.modulename=shown.modulename AND owned.userid=shown.userid AND owned.setting=CONCAT('o:', shown.value)"
            . " WHERE shown.modulename='gallery' AND shown.setting='shown' AND owned.value='1' AND FIND_IN_SET(shown.userid,?)>0", true, [implode(',', $ids)]) as $row) {
            $key = gallery_key((string)$row['value']);
            if ($key !== null) $chosen[(int)$row['userid']] = ['kind' => ['r' => 'race', 'c' => 'creature', 'm' => 'master', 'd' => 'dragon'][$key[0]], 'id' => $key[1]];
        }
    }
    // Which modules have the hook is looked up once, as for the hooks of every page (common.php), not once a player.
    if (!isset($modulehook_queries['playerportrait'])) {
        mass_module_prepare(['playerportrait']);
        $modulehook_queries['playerportrait'] ??= [];
    }
    $blocked = $blocked_modules;
    blockmodule('gallery');
    $portraits = [];
    foreach ($rows as $row) {
        $id = (int)$row['acctid'];
        [$race, $racename] = resurrection_charpanel_race((string)$row['race']);
        $answer = modulehook('playerportrait', ($chosen[$id] ?? ['kind' => 'race', 'id' => $race]) + ['acctid' => $id]);
        $art = resurrection_portrait_chosen($answer, $race, \Resurrection\Ui\Art::portraitName($race) === \Resurrection\Ui\Art::UNKNOWN ? '' : trim((string)full_sanitize($racename)));
        $portraits[$id] = $art === null ? resurrection_mail_no_picture()
            : '<img src="' . resurrection_admin_text($art['src']) . '" alt="" width="' . (int)$art['width'] . '" height="' . (int)$art['height'] . '" loading="lazy">';
    }
    $blocked_modules = $blocked;
    return $portraits;
}

/**
 * The value an order goes by, at the end of its rows: pages seen, the network address, the browser or the email; '' for the
 * others, which the line has already or needs no more of.
 * @param array<string, mixed> $row
 */
function resurrection_account_ordered_by(string $order, array $row): string {
    $value = static fn (string $column, string $none): string => (string)$row[$column] === '' ? translate_inline($none) : (string)$row[$column];
    return match (strtolower(explode(' ', $order)[0])) {
        'gentimecount' => sprintf_translate((int)$row['gentimecount'] === 1 ? '%s page seen' : '%s pages seen', number_format((int)$row['gentimecount'])),
        'lastip' => $value('lastip', 'No network address'),
        'uniqueid' => $value('uniqueid', 'No browser'),
        'emailaddress' => $value('emailaddress', 'No email'),
        default => '',
    };
}

/**
 * The list's rows: who, their level, login and when they were last on, and what can be done. Delete posts, bound to the
 * account it was shown for, and asks on a page first (lib/user/user_del.php).
 * @param list<array<string, mixed>> $rows lookup_user()'s
 */
function resurrection_account_rows(array $rows, string $order, string $module): string {
    $portraits = resurrection_account_portraits($rows);
    $now = time();
    $list = [];
    foreach ($rows as $row) {
        $id = (int)$row['acctid'];
        $name = trim((string)full_sanitize((string)$row['name']));
        if ($name === '') $name = (string)$row['login'];
        $on = resurrection_account_playing($row);
        $by = resurrection_account_ordered_by($order, $row);
        $line = $on ? sprintf_translate('Level %s, %s.', $row['level'], (string)$row['login'])
            : sprintf_translate('Level %s, %s, %s', $row['level'], (string)$row['login'], resurrection_account_last_on($row['laston'] === null ? null : (string)$row['laston'], $now));
        $edit = "user.php?op=edit&userid=$id$module";
        $list[] = resurrection_staff_row(['picture' => $portraits[$id] ?? '', 'name' => $name, 'href' => $edit, 'in' => true, 'line' => $by === '' ? $line : [$line, $by]]
            + ($on ? ['state' => [translate_inline('Playing now'), true]] : [])
            + ['act' => [translate_inline('Edit'), $edit], 'more' => [
                resurrection_staff_button(translate_inline('Ban'), "user.php?op=setupban&userid=$id", $name),
                resurrection_staff_button(translate_inline('Debug Log'), "user.php?op=debuglog&userid=$id", $name),
                resurrection_staff_press(translate_inline('Delete'), "user.php?op=del&userid=$id", resurrection_action_fields('user-delete-' . $id, resurrection_user_delete_context($row)), $name, '', true),
            ]]);
    }
    return resurrection_staff_rows($list);
}
