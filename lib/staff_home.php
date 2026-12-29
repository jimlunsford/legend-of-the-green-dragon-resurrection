<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Staff Home (superuser.php; maintenance task 14, docs/history/maintenance/MAINT14-20261203.md; as drawn since task 74,
 * docs/UI-DESIGN-SPEC.md, "Staff Home"). Each part only for staff whose flags open the page it comes from (the flag that
 * page's own check_su_access() asks for):
 *
 * - the update notice (lib/update_check.php: Edit Game Configurations or a megauser);
 * - "Waiting for You", a row each: petitions (Handle Petitions), the pages a module offers for moderation (Moderate
 *   Comments), bans ending this week (Edit Users), what was said today (Moderate Comments) and the staff chat (everyone here);
 * - "The Server Needs These" (Edit Game Configurations): what the checklist in Settings finds wrong
 *   (resurrection_game_settings_checklist(), the one place that decides it), then a line on what works and one on what is off
 *   by choice, with the number of accounts for staff who also have Edit Users;
 * - "Changed Lately" (Edit Game Configurations): the game log's last ten entries, as the log shows them;
 * - the translator's part, and what a module's superuser hook prints (superuser.php).
 *
 * Every query is a read, small and indexed (the settings the page has loaded, petitions by status, bans by banexpire,
 * commentary by postdate and by section, the game log by its key). Nothing is written: the settings are read as stored (never
 * through getsetting(), which stores a default it does not find), with the default the game's own code reads where no row is
 * stored. The page makes no outgoing connection (it only reads what daily maintenance stored) and shows no secret.
 */

require_once __DIR__ . '/configuration_descriptors.php';
require_once __DIR__ . '/game_settings.php';
require_once __DIR__ . '/gamelog_view.php';
require_once __DIR__ . '/staff_parts.php';

/** How many game log entries Changed Lately shows. */
const RESURRECTION_STAFF_HOME_LOG_LINES = 10;

/** Whether the signed-in account has a staff flag (a flag of the page the part comes from). */
function resurrection_staff_home_can(int $flag): bool {
    global $session;
    return (((int)($session['user']['superuser'] ?? 0)) & $flag) !== 0;
}

/** A stored setting's value, or the default the game's code reads where no row is stored; never writes. */
function resurrection_staff_home_setting(string $name): string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    if (isset($settings[$name])) return (string)$settings[$name];
    return (string)(resurrection_core_defaults()[$name] ?? '');
}

/** A length of time in words, to the minute below a day and to the hour above: "1 day 6 hours", "12 minutes". */
function resurrection_staff_home_duration(int $seconds): string {
    $seconds = max(0, $seconds);
    if ($seconds < 60) return 'less than a minute';
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $plural = static fn (int $n, string $unit): string => $n . ' ' . $unit . ($n === 1 ? '' : 's');
    $parts = [];
    if ($days > 0) $parts[] = $plural($days, 'day');
    if ($hours > 0) $parts[] = $plural($hours, 'hour');
    if ($minutes > 0 && $days === 0) $parts[] = $plural($minutes, 'minute');
    return implode(' ', $parts);
}

/** A count with its noun: "1 petition", "3 petitions". */
function resurrection_staff_home_count(int $count, string $one, string $many): string {
    return number_format($count) . ' ' . ($count === 1 ? $one : $many);
}

/**
 * Waiting for You: a row for each thing the account's flags let it see to, in resurrection_staff_row()'s words. A number that
 * is 0 has no button, but for a page a module offers, which can always be opened.
 * @return list<array{name: string, line: string, number?: int, act?: array{0: string, 1: string}}>
 */
function resurrection_staff_home_queue(int $now): array {
    $rows = [];
    $row = static function (string $name, string $line, int $number, string $button, string $href, bool $always = false) use (&$rows): void {
        $rows[] = ['name' => $name, 'line' => $line, 'number' => $number] + ($number > 0 || $always ? ['act' => [$button, $href]] : []);
    };
    if (resurrection_staff_home_can(SU_EDIT_PETITIONS)) {
        $counts = [0 => 0, 1 => 0];
        foreach (db_query('SELECT status, COUNT(*) AS n, MIN(date) AS oldest FROM ' . db_prefix('petitions') . ' WHERE status IN (0,1) GROUP BY status') as $found) {
            $counts[(int)$found['status']] = (int)$found['n'];
            if ((int)$found['status'] === 0) $oldest = strtotime((string)$found['oldest']);
        }
        $line = $counts[0] === 0 ? translate_inline('None waiting.') : (empty($oldest) ? '' : sprintf(translate_inline('The oldest came %s ago.'), resurrection_staff_home_duration($now - $oldest)));
        if ($counts[1] > 0) $line = ltrim($line . ' ' . sprintf(translate_inline('%s being worked on.'), number_format($counts[1])));
        $row(translate_inline('Petitions'), $line, $counts[0], translate_inline('Open'), 'viewpetition.php');
    }
    if (resurrection_staff_home_can(SU_EDIT_COMMENTS)) {
        // Maintenance task 41: what players reported, on each page a module offers for moderation (the moderatepages hook).
        require_once __DIR__ . '/staff_shell.php';
        foreach (resurrection_moderate_pages() as $page) {
            $row($page['name'], $page['open'] > 0 ? translate_inline('Reported by players.') : translate_inline('Nothing reported.'), $page['open'], translate_inline('Open'), $page['link'], true);
        }
    }
    if (resurrection_staff_home_can(SU_EDIT_USERS)) {
        // Maintenance task 15: the Bans list's rule (lib/ban_admin.php): a ban is in force through its end date, as sign-in
        // treats it, so this count is the list's 1 week view.
        require_once __DIR__ . '/ban_admin.php';
        $found = db_query('SELECT COUNT(*) AS n, MIN(banexpire) AS soonest FROM ' . db_prefix('bans') . ' WHERE ' . RESURRECTION_BAN_IN_FORCE . ' AND banexpire IS NOT NULL AND banexpire<=?', true,
            [resurrection_ban_in_force_from($now), date('Y-m-d H:i:s', (int)strtotime('+1 week', $now))]);
        $count = (int)($found[0]['n'] ?? 0);
        $soonest = $count > 0 ? resurrection_ban_holds_until((string)$found[0]['soonest']) : false;
        $row(translate_inline('Bans Ending This Week'), $soonest !== false ? sprintf(translate_inline('The first ends in %s.'), resurrection_staff_home_duration($soonest - $now)) : translate_inline('None.'),
            $count, translate_inline('Open'), 'user.php?op=removeban&duration=1+week');
    }
    if (resurrection_staff_home_can(SU_EDIT_COMMENTS)) {
        $found = db_query('SELECT COUNT(*) AS n, COUNT(DISTINCT section) AS sections FROM ' . db_prefix('commentary') . ' WHERE postdate>=?', true,
            [date('Y-m-d 00:00:00', $now)]);
        $count = (int)($found[0]['n'] ?? 0);
        $places = (int)($found[0]['sections'] ?? 0);
        $row(translate_inline('Said Today'), match (true) {
            $count === 0 => translate_inline('Nothing yet.'),
            $places === 1 => translate_inline('In 1 place.'),
            default => sprintf(translate_inline('In %s places.'), number_format($places)),
        }, $count, translate_inline('Read'), 'moderate.php');
    }
    // The staff chat, for everyone who can open this page. Its last line is the last one the page shows: a locked account's are
    // not (viewcommentary()).
    $said = db_query('SELECT c.postdate FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts')
        . " a ON a.acctid=c.author WHERE c.section='superuser' AND (a.locked=0 OR a.locked IS NULL) ORDER BY c.commentid DESC LIMIT 1");
    $when = isset($said[0]['postdate']) ? strtotime((string)$said[0]['postdate']) : false;
    $rows[] = ['name' => translate_inline('Staff Chat'), 'act' => [translate_inline('Open'), 'superuser.php?op=chat'],
        'line' => $when === false ? translate_inline('Nobody has said anything yet.') : sprintf(translate_inline('The last line was said %s ago.'), resurrection_staff_home_duration($now - $when))];
    return $rows;
}

/** The Server Needs These: a row for each thing the checklist finds wrong, or a line that says there is none; then what works, and what is off. */
function resurrection_staff_home_server(int $now): string {
    $rows = [];
    $works = [];
    $words = static fn (array $text): string => sprintf(translate_inline(array_shift($text)), ...$text);
    foreach (resurrection_game_settings_checklist($now) as $line) {
        if ($line['ok']) {
            if ($line['works'] !== []) $works[] = $words($line['works']);
            continue;
        }
        // The updates are a line on Settings itself, whose address there is only its anchor.
        $href = str_starts_with($line['href'], '#') ? 'configuration.php' . $line['href'] : $line['href'];
        $rows[] = resurrection_staff_row(['name' => $words([$line['need'][0]]), 'line' => $words($line['need'][1]), 'act' => [translate_inline('Fix'), $href]]);
    }
    $off = [];
    if (!resurrection_account_mail_switch()) $off[] = resurrection_admin_link(translate_inline('account mail'), 'configuration.php?op=accountmail');
    if (resurrection_staff_home_setting('webcron_enabled') === '1' && strlen(resurrection_staff_home_setting('webcron_secret_hash')) === 64) $works[] = translate_inline('web maintenance is on');
    else $off[] = resurrection_admin_link(translate_inline('web maintenance'), 'configuration.php?op=webcron');
    $signups = resurrection_staff_home_setting('allowcreation');
    if ($signups !== '0' && $signups !== '') array_unshift($works, translate_inline('sign-ups are open'));
    else $off[] = resurrection_admin_link(translate_inline('sign-ups'), resurrection_game_settings_address('accounts', 'allowcreation'));
    $line = $off === [] ? '' : sprintf(resurrection_admin_text(translate_inline('Off by choice: %s.')), implode(', ', $off));
    if (resurrection_staff_home_can(SU_EDIT_USERS)) {
        $accounts = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts'))[0]['n'] ?? 0);
        $line = ltrim($line . ' ' . resurrection_admin_link(sprintf($accounts === 1 ? translate_inline('%s account') : translate_inline('%s accounts'), number_format($accounts)), 'user.php') . '.');
    }
    return resurrection_staff_heading(translate_inline('The Server Needs These')) . ($rows === [] ? resurrection_staff_note(translate_inline('Nothing right now.')) : resurrection_staff_rows($rows))
        . ($works === [] ? '' : resurrection_staff_note(sprintf(translate_inline('Working: %s.'), implode(', ', $works))))
        . ($line === '' ? '' : "<p class='rz-snote rz-snote-links'>" . $line . '</p>');
}

/** Changed Lately: the game log's last entries, as the log shows them, with the way to it. */
function resurrection_staff_home_log(int $now): string {
    $entries = db_query('SELECT g.date, g.category, g.message, g.who, a.name FROM ' . db_prefix('gamelog') . ' g LEFT JOIN ' . db_prefix('accounts')
        . ' a ON g.who=a.acctid ORDER BY g.logid DESC LIMIT ' . RESURRECTION_STAFF_HOME_LOG_LINES);
    return resurrection_staff_heading(translate_inline('Changed Lately'), [translate_inline('Game Log'), 'gamelog.php'])
        . ($entries === [] ? resurrection_staff_note(translate_inline('The game log is empty.')) : resurrection_staff_log(resurrection_game_log_entries($entries), $now, 3));
}

/**
 * Maintenance task 17: what the translator flag opens, named (task 14's item 8: a translator saw only "Nothing here for
 * your staff flags"): Untranslated texts, with how many wait in the translator's language, and the translation tool,
 * which a T link beside each text opens while T links are on; then the switch that turns them on or off.
 */
function resurrection_staff_home_translator(): void {
    global $session;
    require_once __DIR__ . '/translator_switch.php';
    $h = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $language = (string)($session['user']['prefs']['language'] ?? '');
    $waiting = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('untranslated') . ' WHERE language=?', true, [$language])[0]['n'] ?? 0);
    rawoutput('<section class="rz-staffhome-translator">' . resurrection_staff_heading(translate_inline('Translation')) . '<p>Your translator flag opens two things:</p><ul class="rz-staffhome-opens">'
        . '<li>' . resurrection_admin_link('Untranslated texts', 'untranslated.php') . ': the texts the game has shown that have no translation in your language ('
        . $h(resurrection_staff_home_count($waiting, 'text waits', 'texts wait')) . '), to translate one at a time or by namespace.</li>'
        . '<li>The translation tool: a T link beside each text on every page opens it, to translate that text where it appears. The T links show only while they are on.</li></ul>'
        . resurrection_translator_switch_form('superuser.php') . '</section>');
}

/** Staff Home's body, for the signed-in staff member: what their flags allow. */
function resurrection_staff_home_render(?int $now = null): void {
    $now ??= time();
    $config = resurrection_staff_home_can(SU_EDIT_CONFIG);
    // The update notice first (Maintenance task 7), for staff it is meant for.
    require_once __DIR__ . '/update_check.php';
    resurrection_update_notice_output();
    $rows = resurrection_staff_home_queue($now);
    rawoutput(resurrection_staff_heading(translate_inline('Waiting for You')) . resurrection_staff_rows(array_map('resurrection_staff_row', $rows)));
    if ($config) rawoutput(resurrection_staff_home_server($now) . resurrection_staff_home_log($now));
    $translator = resurrection_staff_home_can(SU_IS_TRANSLATOR);
    if ($translator) resurrection_staff_home_translator();
    // The staff chat is everyone's: a flag that opens nothing else here is told so.
    if (!$config && !$translator && count($rows) === 1) {
        rawoutput(resurrection_staff_note(translate_inline('Nothing here for your staff flags: the pages this summary watches (petitions, accounts and bans, comments, and the game\'s settings) are not among the pages you can open. The navigation lists the ones you can.')));
    }
}
