<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * One module's settings (configuration.php?op=modulesettings), maintenance task 78b (docs/UI-DESIGN-SPEC.md, "One module's settings"): the
 * form as the module declares it, drawn and saved as a group of Settings is. A save stores, logs and tells modules only what was changed on
 * the page: play itself changes some of a module's settings (Crazy Audrey's profit, the dice game's pot), and a value that changed meanwhile
 * and wasn't touched stays as it is. What a value may be and what a save does are lib/game_settings.php's and lib/typed_editor.php's.
 */

require_once __DIR__ . '/typed_editor.php';
require_once __DIR__ . '/game_settings.php';
require_once __DIR__ . '/settings_pages.php';
require_once __DIR__ . '/module_pages.php';

/** The page's words for a module's settings in the session and in a form's token. */
function resurrection_module_settings_group(string $module): string {
    return 'module-' . $module;
}

/**
 * The page's address, or its save's, with the list of Modules it was opened from.
 */
function resurrection_module_settings_address(string $module, string $list, bool $save = false): string {
    return 'configuration.php?op=modulesettings&module=' . rawurlencode($module) . ($save ? '&save=1' : '') . ($list === '' ? '' : '&' . $list);
}

/** Whether the signed-in account may open Modules. */
function resurrection_module_settings_manager(): bool {
    global $session;
    return ((int)($session['user']['superuser'] ?? 0) & SU_MANAGE_MODULES) !== 0;
}

/**
 * What a module declares on its settings page, in its order: a heading, a note, and a setting. A setting's label is the module's own, with
 * what it fills in ("How drunk before %s won't serve you?") and no color codes; a heading that begins with the module's name has it no more
 * ("Cedrik's Potion Shop - Costs"), and one heading alone is left out.
 * @param array<int|string, mixed> $layout
 * @param array<string, array<string, mixed>> $schema
 * @return array{items: list<array{kind: string, key: string, text: string}>, schema: array<string, array<string, mixed>>}
 */
function resurrection_module_settings_items(array $layout, array $schema, string $name): array {
    $items = [];
    foreach ($layout as $key => $declaration) {
        $filled = is_array($declaration) ? array_values(array_slice($declaration, 1)) : [];
        $form = explode('|', (string)(is_array($declaration) ? $declaration[0] ?? '' : $declaration), 2)[0];
        if (is_string($key)) {
            if (!isset($schema[$key])) continue;
            $label = resurrection_module_settings_words($schema[$key]['label'], $filled);
            $schema[$key]['label'] = $label === '' ? $key : $label;
            if (isset($schema[$key]['options'])) $schema[$key]['options'] = array_map(static fn (mixed $words): string => resurrection_module_settings_words((string)$words, []), $schema[$key]['options']);
            $items[] = ['kind' => 'set', 'key' => $key, 'text' => $schema[$key]['label']];
        } elseif (preg_match('/,\s*(title|note)\s*\z/', $form, $found) === 1) {
            $text = resurrection_module_settings_words(substr($form, 0, -strlen($found[0])), $filled);
            if ($found[1] === 'title') $text = (string)preg_replace('/\A' . preg_quote($name, '/') . '\s*[-:]\s*(?=\S)/u', '', $text);
            if ($text !== '') $items[] = ['kind' => $found[1] === 'title' ? 'heading' : 'note', 'key' => '', 'text' => $text];
        }
    }
    if (count(array_filter($items, static fn (array $item): bool => $item['kind'] === 'heading')) < 2) $items = array_values(array_filter($items, static fn (array $item): bool => $item['kind'] !== 'heading'));
    return ['items' => $items, 'schema' => $schema];
}

/**
 * A module's words, with what they fill in, on one line and without color codes.
 * @param list<mixed> $filled
 */
function resurrection_module_settings_words(string $text, array $filled): string {
    if ($filled !== []) $text = \Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $text), array_map(static fn (mixed $value): string => is_scalar($value) ? (string)$value : '', $filled));
    return resurrection_module_named((string)$text, '');
}

/**
 * A setting's help: the range the module declares, and nothing of one it doesn't. A top that is PHP's own is no top to name
 * (maintenance task 89b).
 * @param array<string, mixed> $descriptor
 */
function resurrection_module_settings_help(array $descriptor): string {
    if (!in_array($descriptor['type'], ['int', 'range', 'floatrange'], true) || (int)$descriptor['min'] === -2147483647) return '';
    return (string)((int)$descriptor['max'] === 2147483647 ? sprintf_translate('%s or more.', (string)$descriptor['min']) : sprintf_translate('From %s to %s.', (string)$descriptor['min'], (string)$descriptor['max']));
}

/** One module's settings: the page, or a save. It ends the page. */
function resurrection_module_settings_page(): never {
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    $module = $_GET['module'] ?? null;
    $manager = resurrection_module_settings_manager();
    try { $list = $manager ? resurrection_module_list_asked($_GET)['query'] : ''; }
    catch (InvalidArgumentException) { $list = ''; }
    // The way out of the page, and on from a refusal: the list of Modules it was opened from, for staff who may open it.
    $out = $manager ? [resurrection_module_address($list), 'Modules'] : ['configuration.php', 'Settings'];
    $way = ['Back to ' . $out[1], $out[0]];
    $row = is_string($module) && preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module) === 1
        ? db_query('SELECT modulename,formalname,active FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, [$module])[0] ?? null : null;
    if ($row === null) resurrection_refuse_page(404, 'Unknown module.', 'Not Now', "That isn't one of the modules here. Nothing was changed.", $way);
    $module = (string)$row['modulename'];
    if (!injectmodule($module, true)) {
        if ((int)$row['active'] !== 1) resurrection_refuse_page(403, 'This module is turned off.', 'Not Now', "This module is turned off. Until it's on, only staff who manage modules can open its settings.", $way);
        resurrection_refuse_page(409, 'This module cannot run now.', 'Not Now', "This module can't run now: its file or something it needs isn't there. Nothing was changed.", $way);
    }
    $name = resurrection_module_named((string)$row['formalname'], $module);
    $layout = get_module_info($module)['settings'] ?? [];
    try {
        if (!is_array($layout)) throw new DomainException('Invalid declaration.');
        ['items' => $items, 'schema' => $schema] = resurrection_module_settings_items($layout, \Resurrection\Http\SettingDescriptor::declare($layout), $name);
    } catch (DomainException $error) {
        \Resurrection\Http\FailureLog::record($error);
        resurrection_refuse_page(500, 'These settings cannot be shown.', 'Not Now', "This module declares a setting that this page can't show. Nothing was changed. The PHP error log says why.", $way);
    }
    if ($schema === []) resurrection_refuse_page(404, 'This module has no settings.', 'Not Now', 'This module has nothing to set. Nothing was changed.', $way);
    $page = ['module' => $module, 'name' => $name, 'list' => $list, 'out' => $out, 'on' => (int)$row['active'] === 1, 'items' => $items, 'schema' => $schema];
    if (isset($_GET['save'])) resurrection_module_settings_save($page);
    resurrection_module_settings_form($page);
}

/**
 * The form: a line a setting, under the module's headings and with its notes where it has them, and one save. $changes are the values sent
 * that are not saved, shown in place of the stored ones, and $wrong what each is refused for.
 * @param array{module: string, name: string, list: string, out: array{0: string, 1: string}, on: bool, items: list<array{kind: string, key: string, text: string}>, schema: array<string, array<string, mixed>>} $page
 * @param array<string, string> $changes
 * @param array<string, string> $wrong
 */
function resurrection_module_settings_form(array $page, array $changes = [], array $wrong = []): never {
    ['module' => $module, 'list' => $list, 'schema' => $schema] = $page;
    $shown = resurrection_game_settings_shown($schema, resurrection_settings_values($module));
    resurrection_staff_name_header('%s', $page['name']);
    addnav('', resurrection_module_settings_address($module, $list));
    resurrection_staff_way_out($page['out'][0], (string)translate_inline($page['out'][1]));
    if ($wrong !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was saved. Look at:'), array_map(static fn (string $key): array => [$schema[$key]['label'], 'rz-set-' . $key], array_keys($wrong))));
    if (!$page['on']) rawoutput(resurrection_staff_warning((string)translate_inline('This module is turned off.'), (string)translate_inline("What you set here counts once it's on.")));
    $save = resurrection_module_settings_address($module, $list, true);
    addnav('', $save);
    $group = resurrection_module_settings_group($module);
    // The browser checks nothing: the save does, and says why beside each box.
    $out = '<form method="POST" action="' . resurrection_admin_text($save) . '" class="rz-sform rz-ssettings" novalidate data-rz-changes data-rz-unsaved="' . resurrection_admin_text((string)translate_inline('Unsaved')) . '">'
        . resurrection_action_fields('settings-' . $group, resurrection_game_settings_remember($group, $schema, $shown));
    foreach ($page['items'] as ['kind' => $kind, 'key' => $key, 'text' => $text]) {
        $out .= match ($kind) {
            'heading' => resurrection_staff_heading((string)translate_inline($text)),
            'note' => '<p class="rz-snote rz-sset-note">' . resurrection_admin_text((string)translate_inline($text)) . '</p>',
            default => resurrection_module_settings_line($key, $schema[$key], $changes[$key] ?? $shown[$key], $shown[$key], $wrong[$key] ?? ''),
        };
    }
    rawoutput($out . resurrection_staff_save((string)translate_inline('Save'), '', null, [(string)translate_inline('Nothing changed yet'), (string)translate_inline('1 change not saved'), (string)translate_inline('%s changes not saved')]) . '</form>' . resurrection_form_script());
    page_footer();
    exit;
}

/**
 * A setting's line. A stored value it cannot take is shown as it is, with a word beside the label and a line after the range, and kept.
 * @param array<string, mixed> $descriptor
 */
function resurrection_module_settings_line(string $key, array $descriptor, string $value, string $shown, string $wrong): string {
    $problem = resurrection_game_settings_problem($descriptor, $shown);
    $help = trim(resurrection_module_settings_help($descriptor) . ($problem === null ? '' : ' ' . $problem[1]));
    return resurrection_staff_field(['id' => 'rz-set-' . $key, 'row' => 'rz-row-' . $key, 'class' => 'rz-sset' . (resurrection_game_settings_textbox($descriptor) ? ' rz-sfield-wide' : ''), 'label' => $descriptor['label'], 'help' => $help,
        'marks' => $problem === null ? [] : [$problem[0]], 'wrong' => $wrong, 'control' => resurrection_game_settings_control($key, $descriptor, $value, resurrection_staff_told('rz-set-' . $key, $help !== '', false, $wrong !== ''), $shown)]);
}

/**
 * The form that was sent. Saved, or nothing changed: the page, by a 303, with one line on it. Refused: 400, the form again with everything
 * that was typed, and why beside each. A form that is too old, one that isn't the page's and a failure end in the small page.
 * @param array{module: string, name: string, list: string, out: array{0: string, 1: string}, on: bool, items: list<array{kind: string, key: string, text: string}>, schema: array<string, array<string, mixed>>} $page
 */
function resurrection_module_settings_save(array $page): never {
    global $session, $REQUEST_URI;
    ['module' => $module, 'schema' => $schema] = $page;
    $address = resurrection_module_settings_address($module, $page['list']);
    $group = resurrection_module_settings_group($module);
    $way = ['Back to ' . $page['name'], $address];
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $way);
    resurrection_require_post();
    // Without the form it was made from, a save cannot tell what changed: it is refused as an expired action.
    $shown = resurrection_game_settings_snapshot($group);
    if ($shown === []) resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    $saved = $replaced = [];
    try {
        $changes = resurrection_game_settings_submitted($schema, $shown, $_POST);
        // Looked at before anything is done with it, and spent when something is saved.
        $held = $_SESSION;
        \Resurrection\Security\ActionToken::consume($held, 'settings-' . $group, resurrection_game_settings_context($group, $schema, $shown), $_POST['action_token'] ?? null);
    } catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the module\'s settings', $way); }
    $wrong = [];
    if ($changes !== []) {
        try { ['saved' => $saved, 'wrong' => $wrong, 'replaced' => $replaced] = resurrection_game_settings_save($schema, $changes, $module, $shown); }
        catch (Throwable $error) {
            // A form whose save failed is spent too, as before maintenance task 78b.
            unset($_SESSION['actions']['settings-' . $group]);
            resurrection_admin_failure($error, 'the module\'s settings', $way);
        }
    }
    if ($wrong === []) {
        if ($changes !== []) unset($_SESSION['actions']['settings-' . $group]);
        resurrection_done_note_keep(resurrection_settings_saved($schema, $saved, $replaced));
        // The save's own address stays allowed, so that a second press is refused in the frame.
        addnav('', $REQUEST_URI);
        resurrection_done_go($address);
    }
    http_response_code(400);
    // The form again, with what was typed. A later sign-in goes by the page's own address.
    header('Cache-Control: no-store');
    $session['user']['restorepage'] = $REQUEST_URI = $address;
    resurrection_module_settings_form($page, $changes, $wrong);
}
