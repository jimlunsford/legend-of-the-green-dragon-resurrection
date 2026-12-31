<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The pages of Modules (modules.php), maintenance task 78b (docs/UI-DESIGN-SPEC.md, "Modules"): the lists "Show" offers, the modules not
 * installed, the question before a press that asks, and what a press answers. What a press may be for, what it does and what an uninstall
 * loses are lib/module_manager.php's; the parts are lib/staff_parts.php's; a module's own settings are lib/module_settings_page.php's.
 * Every page works with no script.
 */

require_once __DIR__ . '/module_manager.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/admin_authority.php';

/** The parts of an address that say which list it is: a kind, the ones not installed, and an order. */
const RESURRECTION_MODULE_LIST_WORDS = ['cat', 'show', 'sortby', 'order', 'sorting'];

/** The orders of the installed modules, and of those that aren't, as the headings of the lists had them until maintenance task 78b. */
const RESURRECTION_MODULE_ORDERS = ['category', 'formalname', 'active', 'moduleauthor', 'installdate'];
const RESURRECTION_MODULE_FILE_ORDERS = ['shortname', 'name', 'author', 'category'];

/**
 * Which list an address is for. 'kind' is 'all', 'cat' (one kind, 'cat') or 'out' (not installed); 'sort' the order and 'turned' whether its
 * order= is set, which each order reads its own way, as before; 'query' what says so in an address, '' for every module by its kind.
 * @param array<array-key, mixed> $from an address's parts
 * @return array{kind: string, cat: string, sort: string, turned: bool, query: string}
 * @throws InvalidArgumentException an order there is not
 */
function resurrection_module_list_asked(array $from): array {
    $cat = \Resurrection\Http\Input::string($from, 'cat');
    $kind = $cat !== '' ? 'cat' : (\Resurrection\Http\Input::string($from, 'show') === 'uninstalled' ? 'out' : 'all');
    $given = \Resurrection\Http\Input::string($from, 'order');
    $turned = $given !== '' && $given !== '0';
    $usual = ['all' => 'category', 'cat' => 'installdate', 'out' => 'shortname'][$kind];
    $sort = $kind === 'out' ? \Resurrection\Http\Input::choice($from, 'sorting', RESURRECTION_MODULE_FILE_ORDERS, $usual) : \Resurrection\Http\Input::choice($from, 'sortby', RESURRECTION_MODULE_ORDERS, $usual);
    // A kind by its kinds is a kind as it always came.
    if ($kind === 'cat' && $sort === 'category') $sort = $usual;
    $words = $kind === 'cat' ? ['cat' => $cat] : ($kind === 'out' ? ['show' => 'uninstalled'] : []);
    if ($sort !== $usual || $turned) $words += [$kind === 'out' ? 'sorting' : 'sortby' => $sort, 'order' => $turned ? '1' : '0'];
    return ['kind' => $kind, 'cat' => $cat, 'sort' => $sort, 'turned' => $turned, 'query' => http_build_query($words, '', '&', PHP_QUERY_RFC3986)];
}

/**
 * An address of Modules: a list's own, or, with $words, one that comes back to it.
 * @param array<string, string> $words
 */
function resurrection_module_address(string $list, array $words = []): string {
    $query = implode('&', array_filter([http_build_query($words, '', '&', PHP_QUERY_RFC3986), $list], static fn (string $part): bool => $part !== ''));
    return 'modules.php' . ($query === '' ? '' : '?' . $query);
}

/**
 * The way back to the list a press came from.
 * @return array{0: string, 1: string}
 */
function resurrection_module_way(string $list): array {
    return ['Back to Modules', resurrection_module_address($list)];
}

/**
 * Modules: which list its address asks for, for its caller to read and draw (resurrection_module_list_page()). A choice of one, a question and a
 * press end the page here. A kind nobody has any more is every module, as before.
 * @return array{kind: string, cat: string, sort: string, turned: bool, query: string}
 */
function resurrection_module_page(): array {
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $list = '';
    try {
        $asked = resurrection_module_list_asked($_GET);
        $list = $asked['query'];
        $op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'mass', ...RESURRECTION_MODULE_OPS], '');
        // A form posts back only to the address built from these; nothing else rides along.
        if ($op !== '') resurrection_module_query(['op', ...($op === 'mass' ? [] : ['module']), ...RESURRECTION_MODULE_LIST_WORDS]);
    } catch (InvalidArgumentException) {
        resurrection_refuse_page(400, 'Invalid module request.', 'Not Now', "That isn't an address of Modules. Nothing was changed.", resurrection_module_way($list));
    }
    if ($op === '') {
        if ($post) resurrection_module_chosen();
        return $asked['kind'] === 'cat' && db_query('SELECT 1 FROM ' . db_prefix('modules') . ' WHERE category=? LIMIT 1', true, [$asked['cat']]) === [] ? resurrection_module_list_asked([]) : $asked;
    }
    if ($op === 'mass') resurrection_module_several($asked, $post);
    resurrection_module_one($op, $list, $post);
}

/** "Show": the address it stands for, when it is one of the choices. */
function resurrection_module_chosen(): never {
    resurrection_require_post();
    $chosen = $_POST['list'] ?? null;
    if (!is_string($chosen) || !in_array($chosen, resurrection_module_choices_addresses(resurrection_module_choices()), true)) {
        resurrection_refuse_page(400, 'Invalid module request.', 'Not Now', "That isn't a list this page has. Nothing was changed.", resurrection_module_way(''));
    }
    resurrection_done_go($chosen);
}

// ---------------------------------------------------------------------------------------------------------------------
// The lists.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What "Show" offers: every module in four orders, each kind there is, and the ones not installed, each at its address. $asked is a list
 * that is none of them, an order the headings of the old lists had: it stands first.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string}|null $asked
 * @return list<array{0: string, 1: string|list<array{0: string, 1: string}>}>
 */
function resurrection_module_choices(?array $asked = null): array {
    $status = get_module_install_status();
    $kinds = $status['installedcategories'];
    ksort($kinds);
    $counted = static fn (string $name, int $count): string => $name . ' (' . number_format($count) . ')';
    $options = [[resurrection_module_address(''), (string)sprintf_translate('All %s, by kind', number_format((int)array_sum($kinds)))],
        [resurrection_module_address('sortby=formalname&order=1'), (string)translate_inline('All, by name')], [resurrection_module_address('sortby=active&order=1'), (string)translate_inline('Turned off first')],
        [resurrection_module_address('sortby=installdate&order=0'), (string)translate_inline('Newest first')]];
    $each = [];
    foreach ($kinds as $kind => $count) $each[] = [resurrection_module_address(http_build_query(['cat' => (string)$kind], '', '&', PHP_QUERY_RFC3986)), $counted(resurrection_module_named((string)$kind, (string)$kind), (int)$count)];
    if ($each !== []) $options[] = [(string)translate_inline('One Kind'), $each];
    $options[] = [resurrection_module_address('show=uninstalled'), $counted((string)translate_inline('Not installed'), (int)$status['uninstcount'])];
    if ($asked !== null && !in_array(resurrection_module_address($asked['query']), resurrection_module_choices_addresses($options), true)) {
        array_unshift($options, [resurrection_module_address($asked['query']), resurrection_module_order_said($asked)]);
    }
    return $options;
}

/**
 * The addresses "Show" offers.
 * @param list<array{0: string, 1: string|list<array{0: string, 1: string}>}> $options
 * @return list<string>
 */
function resurrection_module_choices_addresses(array $options): array {
    $addresses = [];
    foreach ($options as [$address, $words]) array_push($addresses, ...(is_string($words) ? [$address] : array_column($words, 0)));
    return $addresses;
}

/**
 * An order "Show" does not offer, in words.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 */
function resurrection_module_order_said(array $asked): string {
    $turned = $asked['turned'];
    $order = (string)translate_inline(match ($asked['sort']) {
        'active' => $turned ? 'turned off first' : 'turned on first',
        'installdate' => $turned ? 'oldest first' : 'newest first',
        'formalname' => $turned ? 'by name' : 'by name, Z to A',
        'moduleauthor' => $turned ? 'by author' : 'by author, Z to A',
        'name' => $turned ? 'by name, Z to A' : 'by name',
        'author' => $turned ? 'by author, Z to A' : 'by author',
        'shortname' => $turned ? 'by file, Z to A' : 'by file',
        default => $turned ? 'by kind, Z to A' : 'by kind',
    });
    return ($asked['kind'] === 'cat' ? resurrection_module_named($asked['cat'], $asked['cat']) : (string)translate_inline($asked['kind'] === 'out' ? 'Not installed' : 'All')) . ', ' . $order;
}

/**
 * A list's page: "Show", then its rows. It ends the page.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 * @param list<array<string, mixed>> $rows the modules rows of the list, in its order; none for the ones not installed
 */
function resurrection_module_list_page(array $asked, array $rows): never {
    global $REQUEST_URI;
    page_header('Modules');
    addnav('', $REQUEST_URI);
    rawoutput('<div class="rz-smodules">' . resurrection_staff_find('modules.php', ['post' => true, 'choice' => ['name' => 'list', 'label' => (string)translate_inline('Show'),
        'options' => resurrection_module_choices($asked), 'chosen' => resurrection_module_address($asked['query'])], 'button' => (string)translate_inline('Show'), 'under' => resurrection_csrf_field()]));
    rawoutput(($asked['kind'] === 'out' ? resurrection_module_files_list($asked) : resurrection_module_installed_list($asked, $rows)) . '</div>');
    page_footer();
    exit;
}

/**
 * The installed modules, under their kinds where they are in that order, and, at the foot of one kind's, several at once.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 * @param list<array<string, mixed>> $rows
 */
function resurrection_module_installed_list(array $asked, array $rows): string {
    $one = $asked['kind'] === 'cat';
    if ($rows === []) return resurrection_staff_note((string)translate_inline('No module is installed.'));
    $kinds = [];
    $boxes = [];
    foreach ($rows as $row) {
        $kinds[$one || $asked['sort'] === 'category' ? (string)$row['category'] : ''][] = resurrection_module_row($row, $asked['query']);
        $boxes[] = [(string)$row['modulename'], resurrection_module_named((string)$row['formalname'], (string)$row['modulename']), (string)translate_inline((int)$row['active'] === 1 ? 'On' : 'Off')];
    }
    $out = '';
    foreach ($kinds as $kind => $its) $out .= ((string)$kind === '' ? '' : resurrection_staff_heading(resurrection_module_named((string)$kind, (string)$kind))) . resurrection_staff_rows($its);
    return $out . ($one ? resurrection_module_several_line($asked, $boxes) : '');
}

/** Who made a module, as sentences: 1.1.2's authors have a <br> between them, and color codes. */
function resurrection_module_author(string $author): string {
    $said = array_filter(array_map(static fn (string $part): string => rtrim(resurrection_module_named($part, ''), ' .'), preg_split('#<br\s*/?>|`n#i', $author) ?: []), static fn (string $part): bool => $part !== '');
    return $said === [] ? '' : implode('. ', $said) . '.';
}

/**
 * An installed module's row: its name and version, who made it, whether it is on and what it says of itself. For staff who may change
 * settings the row is the way in to its own. The rest is under "More", which ends with its file, when it was installed and by whom.
 * @param array<string, mixed> $row the modules row
 */
function resurrection_module_row(array $row, string $list): string {
    global $session;
    $module = (string)$row['modulename'];
    $name = resurrection_module_named((string)$row['formalname'], $module);
    $on = (int)$row['active'] === 1;
    $bundled = resurrection_module_bundled($module);
    $state = [$module => resurrection_module_state_of($row)];
    $to = static fn (string $op): string => resurrection_module_address($list, ['op' => $op, 'module' => $module]);
    $press = static fn (string $op, string $label): string => resurrection_staff_press($label, $to($op), resurrection_action_fields("module-$op-$module", resurrection_module_context($op, $module, $state)), $name);
    $more = [];
    if ($on) $more[] = resurrection_staff_button((string)translate_inline('Turn Off'), $to('deactivate'), $name);
    elseif ($bundled) $more[] = $press('activate', (string)translate_inline('Turn On'));
    // A module that is not bundled can only be turned off: running its code to uninstall or reinstall it is refused.
    if ($bundled) array_push($more, $press('reinstall', (string)translate_inline('Reinstall')), resurrection_staff_button((string)translate_inline('Uninstall'), $to('uninstall'), $name, true));
    $ago = resurrection_staff_ago((string)$row['installdate'], time());
    $by = resurrection_module_named((string)$row['installedby'], '');
    $more[] = "<p class='rz-smore-line'>" . resurrection_admin_text((string)$row['filename'] . '. ' . ($ago === '' ? '' : ($by === '' ? sprintf_translate('Installed %s.', $ago) : sprintf_translate('Installed %s by %s.', $ago, $by)))) . '</p>';
    $lines = [resurrection_module_author((string)$row['moduleauthor'])];
    if (($says = resurrection_module_named((string)($row['description'] ?? ''), '')) !== '') $lines[] = $says;
    if (!$bundled) $lines[] = (string)translate_inline("Not one of the game's own modules: it can only be turned off.");
    $said = ['name' => trim($name . ' ' . (string)$row['version']), 'about' => $name, 'line' => $lines, 'state' => [(string)translate_inline($on ? 'On' : 'Off'), $on, true], 'more' => $more];
    if (((int)$session['user']['superuser'] & SU_EDIT_CONFIG) !== 0 && str_contains((string)$row['infokeys'], '|settings|')) {
        $settings = 'configuration.php?op=modulesettings&module=' . rawurlencode($module) . ($list === '' ? '' : '&' . $list);
        $said += ['in' => true, 'href' => $settings, 'act' => [(string)translate_inline('Settings'), $settings]];
    }
    return resurrection_staff_row($said);
}

/**
 * The modules that are files only: a row each, with what it needs and "Install", or why it can't be installed; then several at once. Only the
 * game's own modules are ever loaded: any other file in modules/ is named without running it (1.1.2 ran every file here to list it).
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 */
function resurrection_module_files_list(array $asked): string {
    $files = [];
    foreach (get_module_install_status()['uninstalledmodules'] as $module) {
        $module = (string)$module;
        $info = ['name' => $module . '.php', 'version' => '', 'author' => '', 'category' => '', 'why' => (string)translate_inline("Not one of the game's own modules, so it can't be installed.")];
        if (resurrection_module_bundled($module)) {
            $source = strtolower((string)file_get_contents('modules/' . $module . '.php'));
            $whole = array_filter(['_getmoduleinfo', '_install', '_uninstall'], static fn (string $part): bool => !str_contains($source, strtolower($module) . $part)) === [];
            $info = $whole ? get_module_info($module) : ['why' => (string)translate_inline("Its file isn't whole: a part every module has is missing, so it can't be installed.")] + $info;
        }
        if ($info !== []) $files[] = ['shortname' => $module] + $info;
    }
    usort($files, static fn (array $a, array $b): int => ($asked['turned'] ? -1 : 1) * (strcmp((string)full_sanitize((string)$a[$asked['sort']]), (string)full_sanitize((string)$b[$asked['sort']])) ?: strcmp($a['shortname'], $b['shortname'])));
    if ($files === []) return resurrection_staff_note((string)translate_inline('Every module is installed.'));
    $rows = [];
    $boxes = [];
    foreach ($files as $info) {
        $module = $info['shortname'];
        $name = resurrection_module_named((string)$info['name'], $module);
        $lines = array_values(array_filter([resurrection_module_author((string)$info['author']), resurrection_module_named((string)($info['description'] ?? ''), ''), $info['why'] ?? ''], static fn (string $line): bool => $line !== ''));
        foreach (resurrection_module_needs($info['requires'] ?? []) as [$need, $here]) $lines[] = (string)sprintf_translate($here === '' ? 'Needs %s, which is on.' : 'Needs %s, %s.', $need, $here);
        $row = ['name' => trim($name . ' ' . (string)$info['version']), 'about' => $name, 'line' => $lines];
        if (!isset($info['why'])) {
            $row['act'] = resurrection_staff_press((string)translate_inline('Install'), resurrection_module_address($asked['query'], ['op' => 'install', 'module' => $module]),
                resurrection_action_fields("module-install-$module", resurrection_module_context('install', $module, [$module => null])), $name);
            $boxes[] = [$module, $name, ''];
        }
        $rows[] = resurrection_staff_row($row);
    }
    return resurrection_staff_heading((string)translate_inline('Not Installed')) . resurrection_staff_rows($rows) . resurrection_module_several_line($asked, $boxes);
}

/**
 * The line at the foot of a list that opens on a box for each module and the buttons for the ones that are ticked. The form's token is bound
 * to the whole list as it is shown.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 * @param list<array{0: string, 1: string, 2: string}> $boxes
 */
function resurrection_module_several_line(array $asked, array $boxes): string {
    if ($boxes === []) return '';
    $address = resurrection_module_address($asked['query'], ['op' => 'mass']);
    addnav('', $address);
    $buttons = '';
    foreach ($asked['kind'] === 'out' ? RESURRECTION_MODULE_UNINSTALLED_BUTTONS : RESURRECTION_MODULE_CATEGORY_BUTTONS as $op) {
        $buttons .= '<button type="submit" class="button' . ($op === 'uninstall' ? ' rz-button-danger' : '') . '" name="' . $op . '" value="1">' . resurrection_admin_text(resurrection_module_button($op)) . '</button>';
    }
    return resurrection_staff_fold((string)translate_inline('Several at Once'), resurrection_module_count(count($boxes)), '<form method="POST" action="' . resurrection_admin_text($address) . '">'
        . resurrection_action_fields('module-mass-' . $asked['cat'], resurrection_module_context('mass', $asked['cat'], resurrection_module_list($asked['cat'])))
        . resurrection_staff_ticks((string)translate_inline('Which modules'), 'module[]', $boxes) . resurrection_staff_acts([$buttons]) . '</form>');
}

/** What the button of an operation says. */
function resurrection_module_button(string $op): string {
    return (string)translate_inline(['activate' => 'Turn On', 'deactivate' => 'Turn Off', 'reinstall' => 'Reinstall', 'uninstall' => 'Uninstall'][$op] ?? 'Install');
}

// ---------------------------------------------------------------------------------------------------------------------
// A press, and its question.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One module's operation. A GET is its question, for every operation; "Turn Off" and "Uninstall" ask on a press too, and the answer, the
 * same POST with confirmed=1, does it. Each form's one-use token is bound to the module's state as it was shown.
 */
function resurrection_module_one(string $op, string $list, bool $post): never {
    $module = $_GET['module'] ?? '';
    try {
        $module = resurrection_module_name($module);
        $intent = ["module-$op-$module", ''];
        $url = resurrection_module_address($list, ['op' => $op, 'module' => $module]);
        if ($post) {
            resurrection_require_post();
            if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== []) throw new InvalidArgumentException('Unexpected field.');
            resurrection_module_lock();
        }
        $state = resurrection_module_state($module);
        resurrection_module_allowed($op, $module, $state);
        $intent[1] = resurrection_module_context($op, $module, [$module => $state]);
        if ($post) resurrection_module_spend($intent, $list);
        if (!$post || (in_array($op, RESURRECTION_MODULE_MASS_ASKS_FIRST, true) && !array_key_exists('confirmed', $_POST))) {
            if ($post) resurrection_module_unlock();
            resurrection_module_ask($op, [$module], $list, $url, $intent);
        }
        if (($_POST['confirmed'] ?? '1') !== '1') throw new InvalidArgumentException('Unexpected field.');
    } catch (Throwable $error) { resurrection_module_failure($error, $list); }
    resurrection_module_do($op, [$module], $list);
}

/**
 * Several modules' operation, from the boxes of a list. "Turn Off" and "Uninstall" ask first; the answer has a one-use token of its own, bound
 * to the modules as the question showed them.
 * @param array{kind: string, cat: string, sort: string, turned: bool, query: string} $asked
 */
function resurrection_module_several(array $asked, bool $post): never {
    $list = $asked['query'];
    $cat = $asked['cat'];
    if (!$post) resurrection_refuse_page(405, 'Use the form on the module manager.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', resurrection_module_way($list));
    // A list of modules not installed is one with no kind (until maintenance task 78b its address said nothing else).
    if ($cat === '' && $asked['kind'] !== 'out') $list = 'show=uninstalled';
    try {
        resurrection_require_post();
        resurrection_module_lock();
        // A list that changed is a conflict; a box the list did not offer is a bad request. Both before any change.
        [$op, $modules, $confirmed] = resurrection_module_mass_request($cat);
        $shown = resurrection_module_list($cat);
        $asks = in_array($op, RESURRECTION_MODULE_MASS_ASKS_FIRST, true) && $modules !== [];
        if ($confirmed && !$asks) throw new InvalidArgumentException('Unexpected field.');
        resurrection_module_spend($confirmed ? resurrection_module_mass_answer_intent($op, $cat, $modules, $shown) : ['module-mass-' . $cat, resurrection_module_context('mass', $cat, $shown)], $list);
        resurrection_module_mass_allowed($op, $modules, $shown);
        if ($asks && !$confirmed) {
            resurrection_module_unlock();
            resurrection_module_ask($op, $modules, $list, resurrection_module_address($list, ['op' => 'mass']), resurrection_module_mass_answer_intent($op, $cat, $modules, $shown), ['module[]' => $modules, $op => '1']);
        }
    } catch (Throwable $error) { resurrection_module_failure($error, $list); }
    if ($modules === []) {
        resurrection_module_unlock();
        resurrection_done_note_keep((string)translate_inline('Nothing was ticked. Nothing was changed.'));
        resurrection_module_go($list);
    }
    resurrection_module_do($op, $modules, $list);
}

/**
 * Spends a form's one-use token; a form that is too old is refused, with the way back to the list.
 * @param array{0: string, 1: string} $intent
 */
function resurrection_module_spend(array $intent, string $list): void {
    try { \Resurrection\Security\ActionToken::consume($_SESSION, $intent[0], $intent[1], $_POST['action_token'] ?? null); }
    catch (DomainException) {
        resurrection_module_unlock();
        resurrection_refuse_action(409, 'Expired or repeated action.', resurrection_module_way($list));
    }
}

/** The answer to a press that was refused or failed before anything was changed. The lock is let go first. */
function resurrection_module_failure(Throwable $error, string $list): never {
    try { resurrection_module_unlock(); } catch (Throwable) { /* The connection is gone, and the lock with it. */ }
    $way = resurrection_module_way($list);
    if ($error instanceof InvalidArgumentException && $error->getCode() === RESURRECTION_MODULE_NOT_BUNDLED) {
        resurrection_refuse_page(400, 'Invalid module request.', 'Not Now', "That isn't one of the game's own modules. Any other can only be turned off. Nothing was changed.", $way);
    }
    if ($error instanceof DomainException) resurrection_refuse_page(409, 'This module changed. Reload the module manager before acting.', 'Not Now', 'That module changed since you opened the page. Nothing was changed.', $way);
    resurrection_admin_failure($error, 'the module manager', $way);
}

/**
 * The question before an operation, on the asking card: each module by its name and its file, and what will happen, with what an uninstall
 * loses of each. Nothing is changed yet.
 * @param non-empty-list<string> $modules
 * @param array{0: string, 1: string} $intent
 * @param array<string, string|list<string>> $hidden
 */
function resurrection_module_ask(string $op, array $modules, string $list, string $url, array $intent, array $hidden = []): never {
    $count = count($modules);
    $names = array_combine($modules, array_map('resurrection_module_name_now', $modules));
    $asks = ['activate' => ['Turn On %s?', 'Turn On These %s Modules?'], 'deactivate' => ['Turn Off %s?', 'Turn Off These %s Modules?'], 'reinstall' => ['Reinstall %s?', 'Reinstall These %s Modules?'],
        'uninstall' => ['Uninstall %s?', 'Uninstall These %s Modules?'], 'install' => ['Install %s?', 'Install These %s Modules?']][$op];
    $question = (string)sprintf_translate($asks[$count === 1 ? 0 : 1], $count === 1 ? $names[$modules[0]] : number_format($count));
    $named = static fn (string $module): string => $names[$module] . ' (' . $module . ')';
    $own = [];
    if ($op === 'uninstall') {
        $lines = [];
        $said = '<p>' . resurrection_admin_text($count === 1 ? 'Uninstalling deletes, for good:' : 'Uninstalling deletes, for good, for each of them:') . '</p>';
        $stays = '';
        foreach ($modules as $module) {
            [, $deleted, $does, $stays] = resurrection_module_uninstall_losses($module);
            $its = [$deleted, ...$does];
            $said .= '<p class="rz-ask-name"><strong>' . resurrection_admin_text($named($module)) . '</strong></p>' . implode('', array_map('resurrection_staff_question_line', $its));
            $lines = ['Uninstalling deletes, for good:', ...$its, $stays];
        }
        if ($count > 1) {
            $own['said'] = $said . '<p>' . resurrection_admin_text('This cannot be undone: installing them again starts each with its default settings. To take them out of the game for a while and keep all of this, turn them off instead.') . '</p>';
        }
    } else {
        $lines = resurrection_module_question_lines($op, $count === 1);
        if ($count > 1) array_unshift($lines, array_map($named, $modules));
        if ($count > 1) $own['said'] = implode('', array_map('resurrection_staff_question_line', $lines));
    }
    page_header('Modules');
    addnav('', $url);
    resurrection_staff_way_out(resurrection_module_address($list), (string)translate_inline('Modules'));
    // The answer is this same address with confirmed=1, which its caller reads.
    unset($_POST['confirmed']);
    resurrection_staff_question($url, 'Modules', $question, $named($modules[0]), $lines, resurrection_module_button($op), resurrection_module_address($list), $intent, $hidden, false, $own + ['once' => true]);
    exit;
}

/**
 * Does it, one module after the other, under the lock, and answers: a 303 to the list with one line that says what happened. An install or an
 * uninstall that stops halfway stops the rest too, and is a page of its own.
 * @param non-empty-list<string> $modules
 */
function resurrection_module_do(string $op, array $modules, string $list): never {
    $names = array_combine($modules, array_map('resurrection_module_name_now', $modules));
    $did = [];
    $why = [];
    try {
        foreach ($modules as $module) {
            $did[$module] = resurrection_module_run($op, $module);
            if ($did[$module] === 'needs') $why[$module] = implode('; ', resurrection_module_unmet(get_module_info($module)['requires'] ?? []));
            if (in_array($did[$module], ['step', 'entry'], true)) resurrection_module_stopped($op, $module, $did, $names, $list);
        }
    } catch (Throwable $error) {
        if ($did === []) resurrection_module_failure($error, $list);
        resurrection_module_stopped($op, $module, $did, $names, $list, $error);
    }
    resurrection_module_unlock();
    resurrection_done_note_keep(resurrection_module_said($op, $did, $names, $why));
    resurrection_module_go($list);
}

/** The answer to a press that is done: a 303 to the list. The press's own address stays allowed, so that a second press is refused in the frame. */
function resurrection_module_go(string $list): never {
    global $REQUEST_URI;
    addnav('', $REQUEST_URI);
    resurrection_done_go(resurrection_module_address($list));
}

/**
 * What a press did, in one line: by the module's name, or how many there are now; then each that could not be done, and why.
 * @param non-empty-array<string, string> $did module => what came of it (resurrection_module_run())
 * @param array<string, string> $names
 * @param array<string, string> $why module => what it needs that isn't there
 */
function resurrection_module_said(string $op, array $did, array $names, array $why): string {
    $so = array_keys(array_filter($did, static fn (string $what): bool => in_array($what, ['done', 'already'], true)));
    $said = [];
    if ($so !== [] && !in_array('done', $did, true)) {
        $said[] = (string)(count($so) === 1 ? sprintf_translate($op === 'activate' ? '%s was on already. Nothing was changed.' : '%s was off already. Nothing was changed.', $names[$so[0]])
            : sprintf_translate($op === 'activate' ? '%s modules were on already. Nothing was changed.' : '%s modules were off already. Nothing was changed.', number_format(count($so))));
    } elseif ($so !== []) {
        $words = ['activate' => ['%s is on.', '%s modules are on.'],
            'deactivate' => ["%s is off. Its settings and every player's preferences for it are kept.", "%s modules are off. Their settings and every player's preferences for them are kept."],
            'install' => ["%s is installed. It's off until you turn it on.", "%s modules are installed. They're off until you turn them on."],
            'reinstall' => ["%s is installed again. It's off until you turn it on.", "%s modules are installed again. They're off until you turn them on."],
            'uninstall' => ['%s is uninstalled.', '%s modules are uninstalled.']][$op];
        $said[] = (string)(count($so) === 1 ? sprintf_translate($words[0], $names[$so[0]]) : sprintf_translate($words[1], number_format(count($so))));
    }
    $cannot = ['activate' => "%s can't be turned on", 'deactivate' => "%s can't be turned off", 'install' => "%s can't be installed", 'reinstall' => "%s can't be installed again", 'uninstall' => "%s can't be uninstalled"][$op];
    foreach (array_diff_key($did, array_flip($so)) as $module => $what) {
        $said[] = sprintf_translate($cannot, $names[$module]) . ($what === 'needs' ? sprintf_translate(': it needs %s.', $why[$module]) : translate_inline(': its file could not be loaded.'));
    }
    if ($so === []) $said[] = (string)translate_inline('Nothing was changed.');
    return implode(' ', $said);
}

/**
 * An install or an uninstall that stopped halfway: 500, on the small page, with what was kept and how the module is now; among several, also
 * what was done before it, and what was not begun. $error is a failure nothing has logged yet.
 * @param array<string, string> $did
 * @param array<string, string> $names
 */
function resurrection_module_stopped(string $op, string $module, array $did, array $names, string $list, ?Throwable $error = null): never {
    if ($error !== null) \Resurrection\Http\FailureLog::record($error);
    try { resurrection_module_unlock(); } catch (Throwable) { /* The connection is gone, and the lock with it. */ }
    $what = $did[$module] ?? '';
    $said = [(string)sprintf_translate(match (true) {
        $what === 'entry' => "%s: the module uninstall script ran, but deleting its entry, hooks, settings, user prefs and object prefs failed, so none of them were deleted. The module is still installed and is now off. Uninstall it again to finish.",
        $what === 'step' && $op === 'uninstall' => "%s: the module uninstall script failed. Its entry, hooks, settings, user prefs and object prefs were not deleted. The module is still installed and is now off.",
        $what === 'step' => "%s: the module's own install step failed. The module is installed and off. Reinstall it to finish, or uninstall it.",
        default => '%s: something went wrong. Nothing was changed for it.',
    }, $names[$module]), (string)translate_inline('The PHP error log says why.')];
    $before = array_values(array_intersect_key($names, array_diff_key($did, [$module => true])));
    $after = array_values(array_diff_key($names, $did, [$module => true]));
    if ($before !== []) $said[] = (string)sprintf_translate(['activate' => 'Turned on before it: %s.', 'deactivate' => 'Turned off before it: %s.', 'install' => 'Installed before it: %s.', 'reinstall' => 'Installed again before it: %s.',
        'uninstall' => 'Uninstalled before it: %s.'][$op], implode(', ', $before));
    if ($after !== []) $said[] = (string)sprintf_translate('Not begun: %s.', implode(', ', $after));
    resurrection_refuse_page(500, 'The module could not be finished. It is installed and off.', 'Not Now', resurrection_translator_together($said), resurrection_module_way($list));
}
