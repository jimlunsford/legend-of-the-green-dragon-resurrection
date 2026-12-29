<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/installer/bundled_modules.php';

/*
 * What the module manager (modules.php) checks, does and says it will do: which modules and states a press may be for, the lock, the run, and
 * what a question tells of an uninstall. Its pages are lib/module_pages.php's since maintenance task 78b, which also took the lines a press
 * printed ("Performing ...") for one line on the list.
 */

/** The module manager's single-module operations; "mass" applies one of them to the boxes ticked in a list. */
const RESURRECTION_MODULE_OPS = ['install', 'uninstall', 'activate', 'deactivate', 'reinstall'];
/** The buttons each list offers: an installed category, or the uninstalled list. */
const RESURRECTION_MODULE_CATEGORY_BUTTONS = ['activate', 'deactivate', 'reinstall', 'uninstall'];
const RESURRECTION_MODULE_UNINSTALLED_BUTTONS = ['install'];

/** The code of the refusal of a press that only one of the game's own modules can have. */
const RESURRECTION_MODULE_NOT_BUNDLED = 1;

/** A module name as the lifecycle API accepts it. */
function resurrection_module_name(mixed $module): string {
    if (!is_string($module) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) throw new InvalidArgumentException('Invalid module name.', RESURRECTION_MODULE_NOT_BUNDLED);
    return $module;
}

/** Only the shipped modules can be installed or run from here; archive-only files are never loaded. */
function resurrection_module_bundled(string $module): bool {
    return in_array($module, resurrection_bundled_modules(), true) && is_file('modules/' . $module . '.php');
}

/**
 * A module's install state: null when it is not installed.
 * @return array<string, mixed>|null
 */
function resurrection_module_state(string $module): ?array {
    $rows = db_query('SELECT modulename,active,version,installdate,filemoddate FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    return $rows[0] ?? null;
}

/**
 * A module's install state from its whole row, as resurrection_module_state() reads it.
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function resurrection_module_state_of(array $row): array {
    return ['modulename' => $row['modulename'], 'active' => $row['active'], 'version' => $row['version'], 'installdate' => $row['installdate'], 'filemoddate' => $row['filemoddate']];
}

/**
 * Whether $op may run on the module in this state: an unknown or non-bundled name is a bad request (only an installed
 * module that is not bundled may still be deactivated), and the wrong install state for the operation is a conflict.
 * @param array<string, mixed>|null $state
 */
function resurrection_module_allowed(string $op, string $module, ?array $state): void {
    if (!resurrection_module_bundled($module) && ($op !== 'deactivate' || $state === null)) throw new InvalidArgumentException('Not a bundled module.', RESURRECTION_MODULE_NOT_BUNDLED);
    if (($op === 'install') !== ($state === null)) throw new DomainException('Module state changed.');
}

/**
 * The states a form was shown with.
 * @param array<string, mixed> $states
 */
function resurrection_module_context(string $op, string $target, array $states): string {
    ksort($states);
    return hash('sha256', json_encode([$op, $target, $states], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The modules a mass form lists: an installed category's rows, or the bundled modules not installed.
 * @return array<string, array<string, mixed>|null>
 */
function resurrection_module_list(string $cat): array {
    $states = [];
    if ($cat !== '') {
        foreach (db_query('SELECT modulename,active,version,installdate,filemoddate FROM ' . db_prefix('modules') . ' WHERE category=?', true, [$cat]) as $row) {
            $states[$row['modulename']] = $row;
        }
    } else {
        $installed = array_column(db_query('SELECT modulename FROM ' . db_prefix('modules')), 'modulename');
        foreach (resurrection_bundled_modules() as $module) {
            if (!in_array($module, $installed, true) && is_file('modules/' . $module . '.php')) $states[$module] = null;
        }
    }
    ksort($states);
    return $states;
}

/** One manager request at a time, so a form's state is checked and acted on without another request between. */
function resurrection_module_lock(): void {
    $rows = db_query('SELECT GET_LOCK(?, 10) AS held', true, ['resurrection-module-manager']);
    if ((string)($rows[0]['held'] ?? '') !== '1') throw new RuntimeException('Module manager busy.');
}

function resurrection_module_unlock(): void {
    db_query('SELECT RELEASE_LOCK(?) AS released', true, ['resurrection-module-manager']);
}

/**
 * Only the named query parameters, each a plain string.
 * @param list<string> $allowed
 */
function resurrection_module_query(array $allowed): void {
    foreach ($_GET as $key => $value) {
        if (!in_array($key, $allowed, true) || !is_string($value)) throw new InvalidArgumentException('Unexpected parameter.');
    }
}

/** The list's operations that ask first on a page from the server (maintenance task 18), as the row's own buttons do. */
const RESURRECTION_MODULE_MASS_ASKS_FIRST = ['deactivate', 'uninstall'];

/**
 * A mass request's shape: one button of the list's own, and a list of distinct module names. The third value is true
 * when the request is the answer to the question Deactivate and Uninstall ask first (its form adds `confirmed`, 1);
 * the list's own form never sends it.
 * @return array{0: string, 1: list<string>, 2: bool}
 */
function resurrection_module_mass_request(string $cat): array {
    $buttons = $cat === '' ? RESURRECTION_MODULE_UNINSTALLED_BUTTONS : RESURRECTION_MODULE_CATEGORY_BUTTONS;
    $pressed = array_values(array_intersect(array_keys($_POST), $buttons));
    if (count($pressed) !== 1 || !is_string($_POST[$pressed[0]])) throw new InvalidArgumentException('Choose one operation.');
    $fields = ['csrf_token', 'action_token', 'module', $pressed[0]];
    if (in_array($pressed[0], RESURRECTION_MODULE_MASS_ASKS_FIRST, true)) $fields[] = 'confirmed';
    if (array_diff(array_keys($_POST), $fields) !== []) throw new InvalidArgumentException('Unexpected field.');
    $confirmed = array_key_exists('confirmed', $_POST);
    if ($confirmed && ($_POST['confirmed'] ?? null) !== '1') throw new InvalidArgumentException('Unexpected field.');
    $posted = $_POST['module'] ?? [];
    if (!is_array($posted) || !array_is_list($posted)) throw new InvalidArgumentException('Invalid module list.');
    $modules = array_map('resurrection_module_name', $posted);
    if (count(array_unique($modules)) !== count($modules)) throw new InvalidArgumentException('Repeated module.');
    return [$pressed[0], $modules, $confirmed];
}

/**
 * The one-use intent of a bulk question's answer: bound to the operation, the list and the chosen modules' states as the
 * question showed them, so a module that changed since makes the answer stale (409) before anything changes.
 * @param list<string> $modules
 * @param array<string, array<string, mixed>|null> $shown
 * @return array{0: string, 1: string}
 */
function resurrection_module_mass_answer_intent(string $op, string $cat, array $modules, array $shown): array {
    return ['module-mass-' . $op . '-' . $cat, resurrection_module_context('mass-' . $op, $cat, array_intersect_key($shown, array_flip($modules)))];
}

/**
 * Every ticked box must be a module the (unchanged) list showed that the operation may run on; one that is not refuses
 * the whole request before anything changes.
 * @param list<string> $modules
 * @param array<string, array<string, mixed>|null> $shown
 */
function resurrection_module_mass_allowed(string $op, array $modules, array $shown): void {
    foreach ($modules as $module) {
        if (!array_key_exists($module, $shown)) throw new InvalidArgumentException('Module not in this list.');
        resurrection_module_allowed($op, $module, $shown[$module]);
    }
}

/**
 * Runs one operation, and says what came of it. What the module prints meanwhile, and its messages for staff with the debug flag, are
 * dropped: the press answers with a line of its own (lib/module_pages.php).
 *
 * - 'done';
 * - 'already': it was so, and nothing was changed;
 * - 'needs': what the module needs isn't there (resurrection_module_unmet()), and nothing was changed;
 * - 'file': its file could not be loaded, and nothing was changed;
 * - 'step': its own install or uninstall step failed, and it is installed and off;
 * - 'entry': its uninstall step ran and its rows could not be deleted, and it is installed and off.
 *
 * A failure that changed nothing is thrown on.
 */
function resurrection_module_run(string $op, string $module): string {
    global $output, $nestedtags, $dbinfo;
    $printed = [$output, $nestedtags];
    $before = resurrection_module_state($module);
    ob_start();
    try {
        if ($op === 'uninstall') {
            $stopped = null;
            if (uninstall_module($module, $stopped)) return 'done';
            return $stopped ?? 'file';
        }
        $did = match ($op) {
            'install' => install_module($module),
            'reinstall' => install_module($module, true),
            'activate' => activate_module($module),
            default => deactivate_module($module),
        };
        if ($did) return 'done';
        if ($op === 'deactivate') return (int)($before['active'] ?? 0) === 1 ? 'file' : 'already';
        if (!injectmodule($module, true)) return 'file';
        if (resurrection_module_unmet(get_module_info($module)['requires'] ?? []) !== []) return 'needs';
        return in_array($op, ['install', 'reinstall'], true) ? 'step' : 'already';
    } catch (Throwable $error) {
        if ($dbinfo['connection']->inTransaction()) $dbinfo['connection']->rollBack();
        // An install that stopped after the module's entry was written has changed something: it is installed, and off.
        if (!in_array($op, ['install', 'reinstall'], true) || resurrection_module_state($module) === $before) throw $error;
        \Resurrection\Http\FailureLog::record($error);
        return 'step';
    } finally {
        ob_end_clean();
        [$output, $nestedtags] = $printed;
    }
}

/** What a page calls a module: its name with no color codes and no line break, or its file's where it has none. */
function resurrection_module_named(string $formalname, string $module): string {
    $name = trim((string)preg_replace('/\s+/u', ' ', mb_scrub((string)full_sanitize(preg_replace('#<br\s*/?>|`n#i', ' ', $formalname) ?? ''), 'UTF-8')));
    return $name === '' ? $module : $name;
}

/** The name of a module that is installed, or of one that isn't by its file. */
function resurrection_module_name_now(string $module): string {
    $rows = db_query('SELECT formalname FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module]);
    if ($rows === [] && resurrection_module_bundled($module)) return resurrection_module_named((string)(get_module_info($module)['name'] ?? ''), $module);
    return resurrection_module_named((string)($rows[0]['formalname'] ?? ''), $module);
}

/**
 * What a module needs, each other module it names (its getmoduleinfo()'s 'requires', name => "version|who made it") with whether that is
 * there: [what it is, the version it has to have at least, how it is here ('' for as it has to be)], both in plain words.
 * @param mixed $requires
 * @return list<array{0: string, 1: string}>
 */
function resurrection_module_needs(mixed $requires): array {
    $needs = [];
    foreach (is_array($requires) ? $requires : [] as $key => $descriptor) {
        $name = (string)$key;
        [$version, $by] = array_pad(explode('|', is_string($descriptor) ? $descriptor : '', 2), 2, '');
        $row = preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name) === 1 ? db_query('SELECT formalname,version,active FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$name])[0] ?? null : null;
        $here = match (true) {
            $row === null => (string)translate_inline("which isn't installed"),
            module_compare_versions($row['version'], $version) < 0 => (string)sprintf_translate('and %s is here', (string)$row['version']),
            (int)$row['active'] !== 1 => (string)translate_inline('which is turned off'),
            !module_check_requirements([$key => $descriptor]) => (string)translate_inline("which can't run now"),
            default => '',
        };
        // A module that isn't here is called what the one that needs it says of it.
        $needs[] = [trim(($row === null ? resurrection_module_named($by, $name) : resurrection_module_named((string)$row['formalname'], $name)) . ' ' . $version), $here];
    }
    return $needs;
}

/**
 * What a module needs that isn't there: "Multiple Cities 1.0, which is turned off".
 * @param mixed $requires
 * @return list<string>
 */
function resurrection_module_unmet(mixed $requires): array {
    return array_values(array_map(static fn (array $need): string => $need[0] . ', ' . $need[1], array_filter(resurrection_module_needs($requires), static fn (array $need): bool => $need[1] !== '')));
}

/*
 * Maintenance task 17 (docs/history/maintenance/MAINT17-20261203.md, "Modules"): the Modules page's words. A count names one module in the
 * singular; Turn Off and Uninstall ask first (until maintenance task 78b "Deactivate" and "Activate" stood for turning off and on), and
 * Uninstall's question says exactly what is lost: what uninstall_module() (lib/modules.php) deletes for every module, with how many rows each holds now, and what
 * the module's own uninstall step does (each bundled module's below, read from its file).
 */

/** "1 module", "N modules". */
function resurrection_module_count(int $count): string {
    return number_format($count) . ($count === 1 ? ' module' : ' modules');
}

/**
 * What each bundled module's own uninstall step (MODULE_uninstall() in its file) changes, beyond what every uninstall
 * deletes. ModuleUninstallStepsTest checks that every bundled module is named here.
 */
const RESURRECTION_MODULE_UNINSTALL_STEPS = [
    'cedrikspotions' => '', 'crazyaudrey' => '', 'darkhorse' => '', 'fairy' => '', 'findgem' => '', 'findgold' => '',
    'foilwench' => '', 'gallery' => '', 'game_dice' => '', 'game_fivesix' => '', 'game_stones' => '', 'glowingstream' => '', 'goldmine' => '',
    'haberdasher' => '', 'lodgebook' => '', 'lovers' => '', 'outhouse' => '', 'sethsong' => '',
    'cities' => 'cities', 'criersboard' => 'criersboard', 'dag' => 'bounties', 'drinks' => 'drinks',
    'racedwarf' => 'race:Dwarf', 'raceelf' => 'race:Elf', 'racehuman' => 'race:Human', 'racetroll' => 'race:Troll',
    'specialtydarkarts' => 'specialty:DA', 'specialtymysticpower' => 'specialty:MP', 'specialtythiefskills' => 'specialty:TS',
];

/** A table's row count, or null when the table is not there (a module's own table before it is installed). */
function resurrection_module_table_count(string $table): ?int {
    $exists = db_query('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix($table)]);
    if ((int)($exists[0]['n'] ?? 0) === 0) return null;
    return (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_identifier(db_prefix($table)), true)[0]['n'] ?? 0);
}

/**
 * Uninstall's question for one module, in plain words: [the question, what is deleted (lines), what its own step does
 * (lines), what stays].
 * @return array{0: string, 1: list<string>, 2: list<string>, 3: string}
 */
function resurrection_module_uninstall_losses(string $module): array {
    $count = static fn (string $sql, array $parameters = []): int => (int)(db_query($sql, true, $parameters)[0]['n'] ?? 0);
    $settings = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_settings') . ' WHERE modulename=?', [$module]);
    $prefs = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=?', [$module]);
    $players = $count('SELECT COUNT(DISTINCT userid) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=?', [$module]);
    $objprefs = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_objprefs') . ' WHERE modulename=?', [$module]);
    $hooks = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_hooks') . ' WHERE modulename=?', [$module])
        + $count('SELECT COUNT(*) AS n FROM ' . db_prefix('module_event_hooks') . ' WHERE modulename=?', [$module]);
    $plural = static fn (int $n, string $one, string $many): string => number_format($n) . ' ' . ($n === 1 ? $one : $many);
    $deleted = [
        'Its settings: ' . $plural($settings, 'stored value', 'stored values') . '.',
        'Every player\'s preferences for it: ' . $plural($prefs, 'value', 'values') . ' for ' . $plural($players, 'account', 'accounts') . '.',
        'Its preferences on mounts, creatures and other things: ' . $plural($objprefs, 'value', 'values') . '.',
        'Its ' . $plural($hooks, 'hook', 'hooks') . ' and its entry in this list.',
    ];
    $step = RESURRECTION_MODULE_UNINSTALL_STEPS[$module] ?? '';
    $own = [];
    if ($step === 'bounties') {
        $n = resurrection_module_table_count('bounty');
        $own[] = 'Its own uninstall step deletes the bounty table: every bounty, open or closed' . ($n === null ? '' : ' (' . number_format($n) . ' now)') . '.';
    } elseif ($step === 'drinks') {
        $n = resurrection_module_table_count('drinks');
        $own[] = 'Its own uninstall step deletes the drinks table: every drink in the Drink Editor' . ($n === null ? '' : ' (' . number_format($n) . ' now)') . ', and every drink\'s preferences.';
    } elseif ($step === 'criersboard') {
        // criersboard_uninstall() (modules/criersboard.php, maintenance tasks 39 to 41) drops the board's six tables.
        $n = resurrection_module_table_count('criersboard');
        $follows = resurrection_module_table_count('criersboard_follows');
        $blocks = resurrection_module_table_count('criersboard_blocks');
        $open = resurrection_module_table_count('criersboard_reports') === null ? null : $count('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_reports') . ' WHERE closed=0');
        $audit = resurrection_module_table_count('criersboard_audit') === null ? null : $count('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard_audit') . ' WHERE moderator<>0');
        $own[] = 'Its own uninstall step deletes its six tables: every notice and reply on the board' . ($n === null ? '' : ' (' . number_format($n) . ' now)')
            . ', every follow' . ($follows === null ? '' : ' (' . number_format($follows) . ' now)') . ', every block' . ($blocks === null ? '' : ' (' . number_format($blocks) . ' now)')
            . ', every report' . ($open === null ? '' : ' (' . number_format($open) . ' open now)') . ', the audit with every removal by staff' . ($audit === null ? '' : ' (' . number_format($audit) . ' now)')
            . ', and the times its limit counts.';
    } elseif (str_starts_with($step, 'race:')) {
        $race = substr($step, 5);
        $n = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE race=?', [$race]);
        $village = (string)(db_query('SELECT value FROM ' . db_prefix('module_settings') . ' WHERE modulename=? AND setting=?', true, [$module, 'villagename'])[0]['value'] ?? '');
        $own[] = 'Its own uninstall step makes every ' . $race . ' choose a race again (' . $plural($n, 'account', 'accounts') . ' now).';
        if ($village !== '') {
            $own[] = 'Anyone in its village, ' . full_sanitize($village) . ', is moved to ' . full_sanitize((string)getsetting('villagename', LOCATION_FIELDS)) . '.';
            if ($module === 'racedwarf') $own[] = 'Companions offered only in ' . full_sanitize($village) . ' are offered everywhere.';
        }
    } elseif ($step === 'cities') {
        // cities_uninstall() (modules/cities.php, maintenance task 28): everyone not in the inn goes to the capital.
        $capital = (string)getsetting('villagename', LOCATION_FIELDS);
        $n = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location!=? AND location!=?',
            [$capital, (string)getsetting('innname', LOCATION_INN)]);
        $own[] = 'Its own uninstall step moves every character who is not in the inn to ' . full_sanitize($capital)
            . ' (' . $plural($n, 'account', 'accounts') . ' elsewhere now).';
    } elseif (str_starts_with($step, 'specialty:')) {
        $n = $count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE specialty=?', [substr($step, 10)]);
        $own[] = 'Its own uninstall step clears this specialty from every player who has it (' . $plural($n, 'account', 'accounts')
            . ' now); each chooses again at their next new day.';
    } elseif (resurrection_module_bundled($module)) {
        $own[] = 'Its own uninstall step changes nothing else.';
    }
    return [(string)sprintf_translate('Uninstall %s?', resurrection_module_name_now($module)), $deleted, $own,
        'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, turn it off instead.'];
}

/**
 * A question's lines for an operation other than Uninstall, for one module or several.
 *
 * @return list<string>
 */
function resurrection_module_question_lines(string $op, bool $one = true): array {
    return match ($op) {
        'deactivate' => $one ? ['Players stop seeing it at once: its pages, its events and its links are gone until it is turned on again.', 'Its settings and every player\'s preferences for it are kept.']
            : ['Players stop seeing them at once: their pages, their events and their links are gone until they are turned on again.', 'Their settings and every player\'s preferences for them are kept.'],
        'activate' => ['Players see it at once: its pages, its events and its links.'],
        'reinstall' => ['Its install step runs again and registers its hooks again. Its settings and every player\'s preferences for it are kept, and it is left off.'],
        default => ['It is installed with its default settings and left off; turn it on to let players see it.'],
    };
}
