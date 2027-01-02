<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * One account (user.php?op=edit), maintenance task 75 (docs/UI-DESIGN-SPEC.md, "Staff screens: one account"): who it is, one form
 * whose fields stand in ten lines that open with no script, what helps a player who is stuck, and the pages about them. The
 * fields, their checks and their writes are lib/user_editor.php's; the parts are lib/staff_parts.php's; showform() draws the
 * lines. A module's preferences, the account's record (its debug log) and its repair are pages under it.
 */

require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/user_editor.php';

/** The form's name in the ids of its controls (showform_control_id()). */
const RESURRECTION_ACCOUNT_FORM = 'account';

/**
 * The lines, in their order: the title of each and the fields it holds, in theirs. Every field stands in the group it had in the
 * ten tabs (resurrection_user_editor_layout()), but the race and the specialty, which are the character's, and the turns and
 * player fights left, which are today's. 'modules' holds links and no field.
 */
const RESURRECTION_ACCOUNT_LINES = [
    'account' => ['Account', ['acctid', 'login', 'newpassword', 'emailaddress', 'emailconfirmed', 'locked', 'banoverride', 'referer', 'refererawarded']],
    'character' => ['Character', ['name', 'title', 'ctitle', 'sex', 'race', 'specialty', 'age', 'dragonkills', 'dragonage', 'bestdragonage', 'pk', 'bio']],
    'numbers' => ['Numbers', ['level', 'experience', 'hitpoints', 'maxhitpoints', 'attack', 'defense', 'spirits', 'resurrections', 'location']],
    'gear' => ['Gold and Gear', ['gems', 'gold', 'goldinbank', 'transferredtoday', 'amountouttoday', 'weapon', 'weapondmg', 'weaponvalue', 'armor', 'armordef', 'armorvalue']],
    'today' => ['Today', ['turns', 'playerfights', 'charm', 'seendragon', 'seenmaster', 'hashorse', 'fedmount', 'boughtroomtoday', 'marriedto']],
    'dead' => ['While Dead', ['deathpower', 'gravefights', 'soulpoints']],
    'clan' => ['Clan', ['clanid', 'clanrank', 'clanjoindate']],
    'powers' => ['Staff Powers', ['superuser']],
    'modules' => ['Modules', []],
    'records' => ['Stored Records', ['regdate', 'laston', 'lasthit', 'lastmotd', 'lastip', 'uniqueid', 'gentime', 'gentimecount', 'allowednavs', 'dragonpoints', 'bufflist',
        'prefs', 'donationconfig', 'companions', 'badguy']],
];

/** The line each of the layout's ten titles became, in their order: what a module adds under one of them stands in it. */
const RESURRECTION_ACCOUNT_TITLES = ['account', 'character', 'numbers', 'dead', 'gear', 'today', 'clan', 'powers', 'records', 'records'];

/** The stored values the page shows that can fail to be read, beside those the repair checks. */
const RESURRECTION_ACCOUNT_STORED = ['allowednavs', 'dragonpoints', 'bufflist', 'prefs', 'donationconfig', 'companions', 'badguy'];

/**
 * A page of Accounts that is not there, or a request it does not take: the small page, in the staff's frame.
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_account_refuse(int $status, string $plain, string $said, ?array $way = null): never {
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    resurrection_refuse_page($status, $plain, 'Accounts', $said, $way ?? RESURRECTION_ACCOUNTS_WAY);
}

/**
 * An account's row, or the small page at 404 where there is none.
 * @return array<string, mixed>
 */
function resurrection_account_row_or_refuse(int $userid): array {
    $row = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$userid])[0] ?? null;
    if ($row === null) resurrection_account_refuse(404, 'Account not found.', "That account isn't here. It may have been deleted since.");
    return $row;
}

/**
 * The player's whole name, title and all, as plain text; the login where the name has no letter.
 * @param array<string, mixed> $row
 */
function resurrection_account_name(array $row): string {
    $name = trim((string)full_sanitize((string)$row['name']));
    return $name === '' ? (string)$row['login'] : $name;
}

/**
 * The player's name without its title, as plain text, as the staff speak of them: a title that the name only begins with stays (resurrection_shown_name(), maintenance task 101).
 * @param array<string, mixed> $row
 */
function resurrection_account_short_name(array $row): string {
    $name = resurrection_shown_name($row);
    return $name === '' ? resurrection_account_name($row) : $name;
}

/**
 * The header of a page under an account: its title, a text with a %s for the player's name, and the player's name as the way
 * out, to the account's own page. A petition's number stays with every address.
 * @param array<string, mixed> $row
 */
function resurrection_account_under(array $row, string $title, string $returnpetition): void {
    resurrection_staff_name_header($title, resurrection_account_short_name($row));
    resurrection_staff_way_out('user.php?op=edit&userid=' . (int)$row['acctid'] . $returnpetition, resurrection_account_short_name($row));
}

// ---------------------------------------------------------------------------------------------------------------------
// The lines.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The form's layout in its lines: each field where RESURRECTION_ACCOUNT_LINES has it. $own is the editor's layout, $given what the
 * modifyuserview hook made of it. A title a module added is a line of its own, after the others, with the fields under it; a
 * field it put under one of the editor's titles stands last in that title's line.
 * @param array<array-key, mixed> $own
 * @param array<array-key, mixed> $given
 * @return array<array-key, mixed>
 */
function resurrection_account_layout(array $own, array $given): array {
    $plain = static fn (mixed $declaration): string => (string)(is_array($declaration) ? $declaration[0] : $declaration);
    $title = static fn (mixed $declaration): bool => trim(explode(',', $plain($declaration))[1] ?? '') === 'title';
    $known = array_combine(array_map($plain, array_values(array_filter($own, $title))), RESURRECTION_ACCOUNT_TITLES);
    $added = $extra = [];
    $under = 'account';
    foreach ($given as $key => $declaration) {
        if ($title($declaration)) {
            $under = $known[$plain($declaration)] ?? $key;
            if (!isset($known[$plain($declaration)])) $added[$key] = $declaration;
        } elseif (!isset($own[$key]) || !is_string($key)) $extra[$under][$key] = $declaration;
    }
    $layout = [];
    foreach (RESURRECTION_ACCOUNT_LINES as $line => [$words, $fields]) {
        $layout['line-' . $line] = resurrection_user_editor_label($words) . ',title';
        foreach ($fields as $field) if (isset($given[$field])) $layout[$field] = $given[$field];
        $layout += $extra[$line] ?? [];
    }
    foreach ($added as $key => $declaration) $layout += [$key => $declaration] + ($extra[$key] ?? []);
    return $layout;
}

/**
 * What each line holds now, in a few words.
 * @param array<string, mixed> $row
 * @param array<array-key, mixed> $userinfo
 * @return array<string, string>
 */
function resurrection_account_said(array $row, array $userinfo, int $modules, int $broken): array {
    $count = static fn (int $n, string $one, string $many): string => sprintf_translate($n === 1 ? $one : $many, number_format($n));
    $clan = translate_inline('In no clan');
    if ((int)$row['clanid'] !== 0) {
        $name = db_query('SELECT clanname FROM ' . db_prefix('clans') . ' WHERE clanid=?', true, [(int)$row['clanid']])[0]['clanname'] ?? null;
        $rank = resurrection_user_editor_choices($userinfo['clanrank'])[(string)$row['clanrank']] ?? '';
        $clan = ($name === null ? translate_inline('A clan that is gone') : trim((string)full_sanitize((string)$name))) . ($rank === '' ? '' : ', ' . mb_strtolower(translate_inline($rank), 'UTF-8'));
    }
    $powers = (int)$row['superuser'] & resurrection_user_editor_offered_flags();
    $weapon = trim((string)full_sanitize((string)$row['weapon']));
    return [
        'account' => translate_inline('Login, password, email, locked'),
        'character' => translate_inline('Name, title, race, specialty'),
        'numbers' => translate_inline('Level, hit points, attack, defense'),
        'gear' => implode(', ', array_filter([$count((int)$row['gold'], '%s gold', '%s gold'), $count((int)$row['gems'], '%s gem', '%s gems'), $weapon], static fn (string $part): bool => $part !== '')),
        'today' => $count((int)$row['turns'], '%s forest fight', '%s forest fights') . ', ' . $count((int)$row['playerfights'], '%s player fight', '%s player fights'),
        'dead' => translate_inline('Soul points, favor, torments'),
        'clan' => $clan,
        'powers' => ($powers & SU_MEGAUSER) !== 0 ? translate_inline('Every power') : ($powers === 0 ? translate_inline('None') : $count(substr_count(decbin($powers), '1'), '%s power', '%s powers')),
        'modules' => $modules === 0 ? translate_inline('None with something to set') : sprintf_translate('%s with something to set', number_format($modules)),
        'records' => $broken === 0 ? translate_inline('For repairs only') : sprintf_translate("%s can't be read", number_format($broken)),
    ];
}

/**
 * How many of the stored values cannot be read: those the page shows as unreadable, and those the repair finds broken.
 * @param array<string, mixed> $row
 */
function resurrection_account_broken(array $row): int {
    require_once __DIR__ . '/account_stored_values.php';
    require_once __DIR__ . '/stored_state_repair.php';
    $broken = resurrection_repair_failures($row);
    $values = resurrection_account_stored_values($row);
    foreach (RESURRECTION_ACCOUNT_STORED as $field) {
        if ($values[$field] === [resurrection_account_stored_unreadable((string)$row[$field])]) $broken[$field] = '';
    }
    return count($broken);
}

/**
 * The modules with something to set for a player, by name, each a link to its page; one that is off says so.
 * @return list<string> the rows
 */
function resurrection_account_modules(int $userid, string $returnpetition): array {
    $rows = [];
    foreach (db_query('SELECT formalname,modulename,active FROM ' . db_prefix('modules') . ' WHERE infokeys LIKE ? ORDER BY formalname,modulename', true, ['%|prefs|%']) as $module) {
        $name = trim((string)full_sanitize((string)$module['formalname']));
        $rows[] = resurrection_staff_row(['name' => $name === '' ? (string)$module['modulename'] : $name, 'in' => true,
            'href' => "user.php?op=edit&subop=module&userid=$userid$returnpetition&module=" . $module['modulename']]
            + ((int)$module['active'] === 1 ? [] : ['line' => translate_inline('Turned off')]));
    }
    return $rows;
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The account's page. $done is the line on what was just done. $refused is a save that was refused (resurrection_user_editor_save()):
 * the form with what was typed in it, made from the snapshot it was made from before.
 * @param array<array-key, mixed> $userinfo
 * @param array{said: string, wrong: array<string, string>, typed: array<string, string|int>, snapshot: array<string, mixed>|null}|null $refused
 */
function resurrection_account_page(int $userid, array $userinfo, string $petition, string $done = '', ?array $refused = null): void {
    global $session;
    require_once __DIR__ . '/account_stored_values.php';
    require_once __DIR__ . '/showform.php';
    require_once __DIR__ . '/dhms.php';
    require_once __DIR__ . '/player_row.php';
    require_once __DIR__ . '/what_happened.php';
    $row = resurrection_account_row_or_refuse($userid);
    $returnpetition = $petition === '' ? '' : "&returnpetition=$petition";
    $name = resurrection_account_short_name($row);
    resurrection_staff_name_header('%s', resurrection_account_name($row));
    if ($petition === '') resurrection_staff_way_out('user.php', translate_inline('Accounts'));
    else resurrection_staff_way_out("viewpetition.php?op=view&id=$petition", sprintf_translate('Petition %s', $petition));
    addnav('', "user.php?op=edit&userid=$userid$returnpetition");

    if ($done !== '') resurrection_done_note($done);
    if ($refused !== null) {
        $boxes = [];
        foreach (array_keys($refused['wrong']) as $field) $boxes[] = [resurrection_user_editor_name($userinfo[$field] ?? $field), showform_control_id(RESURRECTION_ACCOUNT_FORM, $field)];
        rawoutput(resurrection_staff_refused(translate_inline('Nothing was saved. Look at:'), $boxes));
    }
    $playing = resurrection_account_playing($row);
    rawoutput(resurrection_staff_who(resurrection_account_portraits([$row])[$userid] ?? '', resurrection_player_level($row['level'], $row['race']),
        $playing ? sprintf_translate('Number %s, last on now', $userid)
            : (resurrection_account_last_on($row['laston'] === null ? null : (string)$row['laston'], time()) === translate_inline('never on') ? sprintf_translate('Number %s, never on', $userid)
                : sprintf_translate('Number %s, last on %s', $userid, resurrection_account_last_on((string)$row['laston'], time())))));
    if ($playing) {
        rawoutput(resurrection_staff_warning(sprintf_translate('%s is playing right now.', $name),
            translate_inline('If something you change here has changed for them since you opened this page, nothing is saved, and the page says so.')));
    }

    // The form's intent is bound to the stored values it shows; a save writes only the fields changed here.
    $schema = resurrection_user_editor_schema($userinfo);
    $snapshot = $refused['snapshot'] ?? resurrection_user_editor_snapshot($schema, $row);
    $save = "user.php?op=save&userid=$userid$returnpetition";
    addnav('', $save);
    // Nothing in a line that is closed may stop the save without a word, so the browser checks nothing: the save does.
    rawoutput("<form action=\"" . resurrection_admin_text($save) . "\" method='POST' class='rz-sform' novalidate>" . resurrection_user_editor_fields($userid, $snapshot));
    $shown = $row;
    // Okay, munge the display name down to just the players name sans
    // title
    $shown['name'] = get_player_basename($row);
    // A NULL clan join date shows as an empty field, as it did when 1.1.2 stored the zero date.
    $shown['clanjoindate'] ??= '';
    /*careful using this hook! add only things with 'viewonly' in there, nothing will be saved if do otherwise! Example:
    do_hook of your module:
    array_push($args['userinfo'], "Some Stuff to have a look at,title");
    $args['userinfo']['test'] = "The truth!!!,viewonly";
    $args['user']['test'] = "Is out there???";
    */
    $given = modulehook('modifyuserview', ['userinfo' => $userinfo, 'user' => $shown]);
    // What the read-only rows show, from the stored row (the hook still sees the stored values). None of them posts.
    $values = resurrection_account_stored_values($shown) + $given['user'];
    $values['emailconfirmed'] = resurrection_account_email_status($shown);
    $values['refererawarded'] = translate_inline((int)$row['refererawarded'] ? 'Yes' : 'No');
    $values['gentime'] = resurrection_readable_duration((float)$row['gentime']);
    if ($refused !== null) $values = $refused['typed'] + resurrection_user_editor_displayed($schema, $snapshot) + $values;

    $modules = resurrection_account_modules($userid, $returnpetition);
    $broken = resurrection_account_broken($row);
    $said = resurrection_account_said($row, $userinfo, count($modules), $broken);
    $sections = [];
    foreach ($said as $line => $words) $sections['line-' . $line] = ['said' => $words, 'open' => $line === 'account' && $refused === null];
    $sections['line-modules']['before'] = $modules === [] ? resurrection_staff_note(translate_inline('No module here has anything to set for a player.')) : resurrection_staff_rows($modules);
    $sections['line-records']['open'] = $broken > 0;
    $sections['line-records']['before'] = resurrection_staff_note(translate_inline("Nothing here can be changed. A value that can't be read has one fix, on a page of its own."))
        . resurrection_staff_acts([resurrection_staff_button(translate_inline('Repair'), "user.php?op=repair&userid=$userid$returnpetition")]);
    showform(resurrection_account_layout($userinfo, $given['userinfo']), $values, true, false, false, ['form' => RESURRECTION_ACCOUNT_FORM, 'sections' => $sections, 'wrong' => $refused['wrong'] ?? []]);
    rawoutput(resurrection_staff_save(translate_inline('Save the Account')) . '</form>');

    // Each asks on a page of its own first (resurrection_user_special()). One intent for the three, as when they were one form.
    $fields = resurrection_action_fields('user-special-' . $userid, resurrection_user_special_context($row));
    $help = [];
    foreach ([['newday', translate_inline('Give a new day'), translate_inline('Their turns and daily events start over on their next page.'), translate_inline('Give')],
        ['fixnavs', translate_inline('Get them unstuck'), translate_inline('For a player on a page with no way out.'), translate_inline('Unstick')],
        ['clearvalidation', translate_inline('Let them in without confirming'), translate_inline('Their email stays unconfirmed.'), translate_inline('Allow')]] as [$field, $what, $line, $label]) {
        $help[] = resurrection_staff_row(['name' => $what, 'line' => $line, 'act' => resurrection_staff_press($label, "user.php?op=special&userid=$userid$returnpetition", $fields, $what, $field)]);
    }
    rawoutput(resurrection_staff_heading(translate_inline('Help Them')) . resurrection_staff_rows($help));

    // The address Contributor Points comes back to: this one, whatever the request that made it.
    $back = rawurlencode("/user.php?op=edit&userid=$userid$returnpetition");
    $acts = [resurrection_staff_button(translate_inline('Their Page'), resurrection_page_address($userid)),
        resurrection_staff_button(translate_inline('Debug Log'), "user.php?op=debuglog&userid=$userid$returnpetition")];
    if (resurrection_account_kept_page($userid) !== null) $acts[] = resurrection_staff_away(translate_inline('Last Page They Saw'), "user.php?op=lasthit&userid=$userid");
    if ((int)$session['user']['superuser'] & SU_EDIT_DONATIONS) $acts[] = resurrection_staff_button(translate_inline('Contributor Points'), 'donators.php?op=add1&name=' . rawurlencode((string)$row['login']) . "&ret=$back");
    $acts[] = resurrection_staff_button(translate_inline('Ban'), "user.php?op=setupban&userid=$userid");
    rawoutput(resurrection_staff_acts($acts));
}

/** The title of the page kept for the player, their last one, as plain text; null when none is kept. */
function resurrection_account_kept_page(int $userid): ?string {
    $kept = db_query('SELECT LENGTH(output) AS n, SUBSTRING(output,1,4000) AS head FROM ' . db_prefix('accounts_output') . ' WHERE acctid=?', true, [$userid])[0] ?? null;
    if ($kept === null || (int)$kept['n'] === 0) return null;
    $title = preg_match('#<title>(.*?)</title>#s', (string)$kept['head'], $found) === 1 ? trim(html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    return $title === '' ? translate_inline('A page with no title') : $title;
}

/**
 * A module's preferences for the player: the form and its save are what they were. $done and $refused are a save's answer
 * (resurrection_user_module_save()); a refused one shows what was typed, and why beside each refused box.
 * @param array{refused: string, wrong: array<string, string>, typed: array<string, string>}|null $refused
 */
function resurrection_account_module_page(int $userid, string $module, string $returnpetition, string $done = '', ?array $refused = null): void {
    require_once __DIR__ . '/showform.php';
    require_once __DIR__ . '/what_happened.php';
    $row = resurrection_account_row_or_refuse($userid);
    $name = resurrection_account_short_name($row);
    $installed = db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0] ?? null;
    $info = $installed === null ? [] : get_module_info($module);
    $title = trim((string)full_sanitize((string)($installed['formalname'] ?? '')));
    resurrection_staff_name_header('%s', $title === '' ? $module : $title);
    resurrection_staff_way_out("user.php?op=edit&userid=$userid$returnpetition", $name);
    if ($done !== '') resurrection_done_note($done);
    if ($refused !== null) {
        // Each box by the label the module's own settings page would give it: what it fills in, and no color code.
        require_once __DIR__ . '/module_settings_page.php';
        $named = $refused['wrong'] === [] ? [] : resurrection_module_settings_items($info['prefs'], \Resurrection\Http\SettingDescriptor::declare($info['prefs']), $title)['schema'];
        $boxes = [];
        foreach (array_keys($refused['wrong']) as $key) $boxes[] = [(string)($named[$key]['label'] ?? $key), showform_control_id('module', $key)];
        rawoutput(resurrection_staff_refused($refused['refused'], $boxes));
    }
    if (count($info['prefs'] ?? []) === 0) {
        rawoutput(resurrection_staff_note(sprintf_translate('This module has nothing to set for %s.', $name)));
        return;
    }
    rawoutput(resurrection_staff_note(sprintf_translate("What is set here is %s's alone.", $name)));
    $data = $layout = [];
    foreach ($info['prefs'] as $key => $value) {
        // Handle vals which are arrays.
        $parts = explode('|', (string)(is_array($value) ? $value[0] : $value));
        // Set up the defaults as well.
        if (isset($parts[1])) $data[$key] = $parts[1];
        $layout[$key] = is_array($value) ? [$parts[0]] + $value : $parts[0];
    }
    foreach (db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=?', true, [$module, $userid]) as $stored) $data[$stored['setting']] = $stored['value'];
    // What was typed stands in place of what is stored, scrubbed so that the page shows every box.
    foreach ($refused['typed'] ?? [] as $key => $value) $data[$key] = mb_scrub($value, 'UTF-8');
    $save = "user.php?op=savemodule&module=$module&userid=$userid$returnpetition";
    addnav('', $save);
    rawoutput("<form action=\"" . resurrection_admin_text($save) . "\" method='POST'>" . resurrection_user_module_fields($module, $userid));
    tlschema("module-$module");
    showform($layout, $data, false, false, false, $refused === null ? null : ['ids' => 'module', 'wrong' => $refused['wrong']]);
    tlschema();
    rawoutput('</form>');
}

// ---------------------------------------------------------------------------------------------------------------------
// The record: the account's debug log.
// ---------------------------------------------------------------------------------------------------------------------

/** Entries a page of the record. */
const RESURRECTION_ACCOUNT_RECORD_PAGE = 100;

/**
 * The record's page: the entries, each with what it counted, who made it when that is somebody else, and to whom, then the last
 * page the player saw. lib/user/user_debuglog.php reads them.
 * @param array<string, mixed> $row the account's
 * @param list<array<string, mixed>> $entries the page's, newest first, each with actorname and targetname
 */
function resurrection_account_record_page(array $row, int $start, int $total, array $entries, string $returnpetition): void {
    require_once __DIR__ . '/gamelog_view.php';
    $userid = (int)$row['acctid'];
    resurrection_account_under($row, "%s's Record", $returnpetition);
    $pages = max(1, (int)ceil($total / RESURRECTION_ACCOUNT_RECORD_PAGE));
    if ($total === 0) rawoutput(resurrection_staff_note(translate_inline('Nothing is in their record yet.')));
    elseif ($entries === []) rawoutput(resurrection_staff_note($total === 1 ? translate_inline('Their record has 1 entry; this page is past it.') : sprintf_translate('Their record has %s entries; this page is past the last of them.', number_format($total))));
    elseif ($total > count($entries)) rawoutput(resurrection_staff_note(count($entries) === 1 ? sprintf_translate('%s entries. This is number %s.', number_format($total), number_format($start + 1))
        : sprintf_translate('%s entries. These are %s to %s.', number_format($total), number_format($start + 1), number_format($start + count($entries)))));
    rawoutput(resurrection_staff_log(array_map(static function (array $entry) use ($userid): array {
        $who = static fn (string $side): string => trim((string)full_sanitize(resurrection_game_log_actor((int)$entry[$side], $entry[$side . 'name'] === null ? null : (string)$entry[$side . 'name'])));
        $field = trim((string)$entry['field']);
        $value = (float)$entry['value'];
        $under = [];
        if ($field !== '' || $value !== 0.0) $under[] = ($field === '' ? '' : $field . ', ') . rtrim(rtrim(number_format($value, 2), '0'), '.');
        if ((int)$entry['actor'] !== $userid) $under[] = sprintf_translate('by %s', $who('actor'));
        if ((int)$entry['target'] !== 0) $under[] = sprintf_translate('to %s', $who('target'));
        return ['date' => (string)$entry['date'], 'words' => (string)$entry['message'], 'who' => implode(' · ', $under), 'about' => ''];
    }, $entries), time()));
    rawoutput(resurrection_admin_pager(min(intdiv($start, RESURRECTION_ACCOUNT_RECORD_PAGE) + 1, $pages + 1), $pages,
        static fn (int $n): string => "user.php?op=debuglog&userid=$userid&start=" . (($n - 1) * RESURRECTION_ACCOUNT_RECORD_PAGE) . $returnpetition,
        translate_inline('Record pages'), [translate_inline('Newer'), translate_inline('Older')]));

    $kept = resurrection_account_kept_page($userid);
    rawoutput(resurrection_staff_heading(translate_inline('Last Page They Saw'), $kept === null ? null : [translate_inline('See It'), "user.php?op=lasthit&userid=$userid", true]));
    rawoutput(resurrection_staff_note($kept === null ? translate_inline('No page is kept for them.')
        : sprintf_translate('%s, %s. For when someone is stuck.', $kept, resurrection_account_when($row['laston'] === null ? null : (string)$row['laston'], time()))));
}

/** When they were last on, with the hour: "6:51 pm" today, "yesterday, 6:51 pm", "December 21, 6:51 pm", its year when it is another. */
function resurrection_account_when(?string $laston, int $now): string {
    $day = resurrection_account_last_on($laston, $now);
    if ($day === translate_inline('never on')) return $day;
    $when = (int)strtotime((string)$laston);
    $hour = date('g:i a', $when);
    if ($day === translate_inline('today')) return $hour;
    return ($day === translate_inline('yesterday') ? $day : translate_inline(date('F', $when), 'datetime') . date(' j', $when) . (date('Y', $when) === date('Y', $now) ? '' : date(', Y', $when))) . ', ' . $hour;
}
