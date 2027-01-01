<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The pages of Settings (configuration.php), maintenance task 78 (docs/UI-DESIGN-SPEC.md, "Settings" and the two sections after it): the
 * find and the ten groups, one group, and the question before a save that deletes data, moves the game day or changes what every page
 * sends. What a setting is, what a save takes and what it does are lib/game_settings.php's; the parts are lib/staff_parts.php's. Every
 * page works with no script; assets/ui/showform.js counts what is changed and not saved.
 */

require_once __DIR__ . '/typed_editor.php';
require_once __DIR__ . '/configuration_descriptors.php';
require_once __DIR__ . '/game_settings.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/admin_authority.php';

/** The way on from a refusal that belongs to no group. */
const RESURRECTION_SETTINGS_WAY = ['Back to Settings', 'configuration.php'];

/** The most letters of what is sought. */
const RESURRECTION_SETTINGS_FIND_LENGTH = 200;

/** The most letters of a setting's value in a row, and in a line about a change. */
const RESURRECTION_SETTINGS_WORDS = 60;

/** The address of a group's page. */
function resurrection_settings_group_address(string $group): string {
    return 'configuration.php?group=' . $group;
}

/**
 * The way back to a group, by its name.
 * @return array{0: string, 1: string}
 */
function resurrection_settings_group_way(string $group): array {
    return ['Back to ' . resurrection_game_settings_groups()[$group], resurrection_settings_group_address($group)];
}

/** Every page of Settings allows each group's page, its save and the answer to its question, so that two open in two tabs both save. */
function resurrection_settings_allowed(): void {
    foreach (array_keys(resurrection_game_settings_groups()) as $group) {
        foreach ([resurrection_settings_group_address($group), 'configuration.php?op=save&group=' . $group, 'configuration.php?op=confirm&group=' . $group] as $address) addnav('', $address);
    }
}

/**
 * Settings: the page, a find, a group, a group's save and the answer to its question. It ends the page.
 *
 * What a group's form showed is kept in the session, and its one-use token is bound to it, so that a save goes on only with what was
 * changed on it, and two groups open in two tabs both save. The token is looked at first and spent when the settings are saved: a save that is
 * refused, or asked about, leaves the form good.
 */
function resurrection_settings_page(string $op): never {
    require_once __DIR__ . '/superusernav.php';
    tlschema('configuration');
    // Every answer, a refusal too, is in the staff's frame.
    superusernav();
    if (!in_array($op, ['', 'find', 'save', 'confirm'], true)) resurrection_refuse_page(400, 'Invalid request.', 'Not Now', "That isn't an address of Settings. Nothing was changed.", RESURRECTION_SETTINGS_WAY);
    $group = $_GET['group'] ?? null;
    $groups = resurrection_game_settings_groups();
    if ($group !== null && (!is_string($group) || !isset($groups[$group]))) {
        resurrection_refuse_page(404, 'Settings group not found.', 'Not Now', "That isn't one of the groups of settings. Nothing was changed.", RESURRECTION_SETTINGS_WAY);
    }
    try { $layout = resurrection_core_layout(); }
    catch (DomainException $error) {
        \Resurrection\Http\FailureLog::record($error);
        resurrection_refuse_page(500, 'Settings cannot be shown.', 'Not Now', "How many new days a real day has is stored as something the game can't use, so Settings can't be shown. Nothing was changed.", ['Back to Staff Home', 'superuser.php']);
    }
    $schema = resurrection_game_settings_schema($layout);
    resurrection_settings_allowed();
    if ($op === 'find') resurrection_settings_sought();
    if ($op === 'save' || $op === 'confirm') resurrection_settings_answer($op, $group, $schema);
    if ($group === null) resurrection_settings_home($layout, $schema);
    $set = $_GET['set'] ?? '';
    if ($set !== '' && !in_array($set, resurrection_game_settings_keys($layout, $group), true)) {
        resurrection_refuse_page(404, 'Setting not found.', 'Not Now', "That setting isn't on this page. Nothing was changed.", resurrection_settings_group_way($group));
    }
    resurrection_settings_group_page($group, $layout, $schema, $set);
}

/** A press of the find: it answers with the address that has what was sought, which can be opened again and gone back to. */
function resurrection_settings_sought(): never {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', RESURRECTION_SETTINGS_WAY);
    resurrection_require_post();
    try { $find = resurrection_settings_words(\Resurrection\Http\Input::string($_POST, 'find')); }
    catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'Settings', RESURRECTION_SETTINGS_WAY); }
    resurrection_done_go('configuration.php' . ($find === '' ? '' : '?find=' . rawurlencode($find)));
}

/** What is sought, on one line and not too long. */
function resurrection_settings_words(string $find): string {
    return mb_substr(trim((string)preg_replace('/[\s\p{Cc}]+/u', ' ', mb_scrub($find, 'UTF-8'))), 0, RESURRECTION_SETTINGS_FIND_LENGTH, 'UTF-8');
}

// ---------------------------------------------------------------------------------------------------------------------
// Settings.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Rows that are each the way in: a name, and lines under it, the last of them in the color of a warning where $row says so.
 * @param list<array{name: string, href: string, lines: list<string>, bad?: bool}> $rows
 */
function resurrection_settings_rows(array $rows): string {
    $out = '';
    foreach ($rows as $row) {
        addnav('', $row['href']);
        $out .= '<li><a href="' . resurrection_admin_text($row['href']) . '"><b>' . resurrection_admin_text($row['name']) . '</b>';
        foreach ($row['lines'] as $line) $out .= '<small' . (empty($row['bad']) ? '' : ' class="rz-risk"') . '>' . resurrection_admin_text($line) . '</small>';
        $out .= '</a></li>';
    }
    return '<ul class="rz-topics">' . $out . '</ul>';
}

/** How many things need attention: "1 thing needs you", "2 things need you". */
function resurrection_settings_needs(int $count): string {
    return $count === 1 ? (string)translate_inline('1 thing needs you') : (string)sprintf_translate('%s things need you', number_format($count));
}

/**
 * One fact for each group's row, from what is stored.
 * @param array<string, string> $shown the values the game uses
 * @return array<string, string>
 */
function resurrection_settings_facts(array $shown): array {
    $count = static fn (int $n, string $one, string $many): string => (string)sprintf_translate($n === 1 ? $one : $many, number_format($n));
    $held = static fn (string $key): int => (int)resurrection_bounded_setting($key, $shown[$key]);
    $plain = static fn (string $key): string => resurrection_staff_first_words($shown[$key]);
    $good = (string)translate_inline('All good');
    // The languages come in pairs, a code and its name.
    $languages = array_filter(explode(',', $shown['serverlanguages']), static fn (string $part, int $place): bool => $place % 2 === 1 && trim($part) !== '', ARRAY_FILTER_USE_BOTH);
    return [
        'server' => $good, 'security' => $good,
        'accounts' => $shown['allowcreation'] === '1' ? (string)sprintf_translate('Open, %s an hour from one address', number_format($held('signup_hourly'))) : (string)translate_inline('Closed to new players'),
        'chat' => $count($held('oldmail'), $shown['soap'] === '1' ? 'Rude words filtered, mail kept %s day' : 'Rude words not filtered, mail kept %s day', $shown['soap'] === '1' ? 'Rude words filtered, mail kept %s days' : 'Rude words not filtered, mail kept %s days'),
        'names' => implode(', ', array_filter([$plain('villagename'), $plain('innname')], static fn (string $name): bool => $name !== '')),
        'day' => $count((int)$shown['daysperday'], '%s new day a day', '%s new days a day'),
        'play' => $count((int)$shown['turns'], '%s forest fight a day', '%s forest fights a day'),
        'economy' => (string)sprintf_translate('Bank interest %s%% to %s%%', (string)(float)$shown['mininterest'], (string)(float)$shown['maxinterest']),
        'housekeeping' => (string)translate_inline('What gets deleted, and when'),
        'languages' => implode(', ', array_map(static fn (string $name): string => resurrection_staff_first_words($name), $languages)),
    ];
}

/**
 * Settings: the find, then a row for each group, or for each setting that has the words sought, and three lines that open.
 * @param array<int|string, mixed> $layout
 * @param array<string, array<string, mixed>> $schema
 */
function resurrection_settings_home(array $layout, array $schema): never {
    $find = $_GET['find'] ?? '';
    $find = is_string($find) ? resurrection_settings_words($find) : '';
    page_header('Settings');
    // The form carries the CSRF token: "under" is a part of it.
    rawoutput('<div class="rz-ssettings">' . resurrection_staff_find('configuration.php?op=find', ['post' => true, 'box' => ['name' => 'find', 'label' => (string)translate_inline('Find a setting, such as mail or day'), 'value' => $find, 'most' => RESURRECTION_SETTINGS_FIND_LENGTH],
        'button' => (string)translate_inline('Find'), 'clear' => $find === '' ? null : [(string)translate_inline('Show Every Group'), 'configuration.php'], 'under' => resurrection_csrf_field()]));
    $shown = resurrection_game_settings_shown($schema, resurrection_settings_values('core'));
    if ($find !== '') {
        $rows = resurrection_settings_found($find, $layout, $schema, $shown);
        rawoutput($rows === [] ? resurrection_staff_note((string)translate_inline('Nothing has those words.')) : resurrection_settings_rows($rows));
    } else {
        $lines = resurrection_game_settings_checklist();
        $items = resurrection_game_settings_items($layout);
        $facts = resurrection_settings_facts($shown);
        $rows = [];
        foreach (resurrection_game_settings_groups() as $group => $name) {
            $keys = array_column($items[$group], 'key');
            $needs = count(array_filter($lines, static fn (array $line): bool => !$line['ok'] && $line['set'] !== '' && in_array($line['set'], $keys, true)));
            $rows[] = ['name' => (string)translate_inline($name), 'href' => resurrection_settings_group_address($group), 'lines' => [$needs > 0 ? resurrection_settings_needs($needs) : $facts[$group]], 'bad' => $needs > 0];
        }
        rawoutput(resurrection_settings_rows($rows) . resurrection_settings_foot($lines));
    }
    rawoutput('</div>');
    page_footer();
    exit;
}

/**
 * The settings that have every word sought in their label, their help or their key, whatever the capitals: a row each, with what it is
 * set to, its group and its key.
 * @param array<int|string, mixed> $layout
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $shown
 * @return list<array{name: string, href: string, lines: list<string>}>
 */
function resurrection_settings_found(string $find, array $layout, array $schema, array $shown): array {
    $words = explode(' ', $find);
    $locked = resurrection_editor_locked($layout);
    $rows = [];
    foreach (resurrection_game_settings_groups() as $group => $name) {
        foreach (resurrection_game_settings_items($layout)[$group] as ['kind' => $kind, 'key' => $key, 'text' => $label]) {
            if ($kind !== 'set') continue;
            $help = isset($locked[$key]) ? resurrection_editor_locked_reason($key) : resurrection_game_settings_help_line($key, $schema[$key]);
            foreach ($words as $word) if (mb_stripos($label . "\n" . $help . "\n" . $key, $word, 0, 'UTF-8') === false) continue 2;
            $value = isset($locked[$key]) ? (resurrection_locked_settings()[$key] === '1' ? 'Yes' : 'No') : resurrection_game_settings_display($schema[$key], $shown[$key]);
            $rows[] = ['name' => $label, 'href' => resurrection_game_settings_address($group, $key),
                'lines' => [resurrection_staff_first_words($value, RESURRECTION_SETTINGS_WORDS, true), translate_inline($name) . ' · ' . $key]];
        }
    }
    return $rows;
}

/**
 * The three lines that open under the groups: the setup checklist, the update check and the modules' settings. The first two stand open
 * while something in them needs attention, or a newer release is out.
 * @param list<array{title: string, ok: bool, reason: string, label: string, href: string, set: string, need: array{0: string, 1: list<string>}, works: list<string>}> $lines
 */
function resurrection_settings_foot(array $lines): string {
    global $session;
    require_once __DIR__ . '/update_check.php';
    $needs = count(array_filter($lines, static fn (array $line): bool => !$line['ok']));
    $rows = [];
    foreach ($lines as $line) {
        $rows[] = resurrection_staff_row(['name' => $line['title'], 'line' => $line['reason'], 'state' => [(string)translate_inline($line['ok'] ? 'Passing' : 'Needs attention'), $line['ok'], true],
            // On this page the address of the updates is their line's own.
            'act' => str_starts_with($line['href'], '#') ? '<a class="button" href="' . resurrection_admin_text($line['href']) . '">' . resurrection_admin_text($line['label']) . '</a>' : [$line['label'], $line['href']]]);
    }
    [$said, $open] = resurrection_update_status_said();
    $modules = db_query('SELECT formalname,modulename,active,category FROM ' . db_prefix('modules') . ' WHERE infokeys LIKE ? ORDER BY category,formalname', true, ['%|settings|%']);
    $kinds = [];
    // A module that is turned off is opened only by staff who manage modules (lib/module_settings_page.php): for others its row says so and leads nowhere.
    $manager = ((int)$session['user']['superuser'] & SU_MANAGE_MODULES) !== 0;
    foreach ($modules as $module) {
        $name = trim((string)full_sanitize((string)$module['formalname']));
        $on = (int)$module['active'] === 1;
        $kinds[(string)$module['category']][] = resurrection_staff_row(['name' => $name === '' ? (string)$module['modulename'] : $name]
            + ($on || $manager ? ['in' => true, 'href' => 'configuration.php?op=modulesettings&module=' . $module['modulename']] : []) + ($on ? [] : ['line' => (string)translate_inline('Turned off')]));
    }
    $inside = '';
    foreach ($kinds as $kind => $its) $inside .= '<h3 class="rz-skind">' . resurrection_admin_text((string)sprintf_translate('%s Modules', $kind)) . '</h3>' . resurrection_staff_rows($its);
    return resurrection_staff_fold((string)translate_inline('Setup Checklist'), $needs === 0 ? (string)translate_inline('All good') : resurrection_settings_needs($needs), resurrection_staff_rows($rows), $needs > 0)
        . resurrection_staff_fold((string)translate_inline('Updates'), $said, resurrection_update_status_render(), $open, 'rz-update-title')
        . resurrection_staff_fold((string)translate_inline("The Modules' Settings"), count($modules) === 1 ? (string)translate_inline('1 module') : (string)sprintf_translate('%s modules', number_format(count($modules))),
            $inside === '' ? resurrection_staff_note((string)translate_inline('No module here has anything to set.')) : $inside);
}

// ---------------------------------------------------------------------------------------------------------------------
// One group.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A group's page: its settings, a line of the form each, under their headings, and one save. $set is the setting asked for. $changes are
 * the values sent that are not saved, shown in place of the stored ones, and $wrong what each is refused for.
 * @param array<int|string, mixed> $layout
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $changes
 * @param array<string, string> $wrong
 */
function resurrection_settings_group_page(string $group, array $layout, array $schema, string $set = '', array $changes = [], array $wrong = [], string $note = ''): never {
    require_once __DIR__ . '/what_happened.php';
    $items = resurrection_game_settings_items($layout)[$group];
    $locked = resurrection_editor_locked($layout);
    $own = array_intersect_key($schema, array_flip(array_column($items, 'key')));
    $shown = resurrection_game_settings_shown($own, resurrection_settings_values('core'));
    page_header(resurrection_game_settings_groups()[$group]);
    resurrection_staff_way_out('configuration.php', (string)translate_inline('Settings'));
    if ($note !== '') resurrection_done_note($note);
    if ($wrong !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was saved. Look at:'), array_map(static fn (string $key): array => [$schema[$key]['label'], 'rz-set-' . $key], array_keys($wrong))));

    // What the checklist finds wrong with a setting stands beside it.
    $needs = [];
    foreach (resurrection_game_settings_checklist() as $line) if (!$line['ok'] && $line['set'] !== '') $needs[$line['set']] = $line['reason'];
    $save = 'configuration.php?op=save&group=' . $group;
    // Nothing in a line that is closed may stop the save without a word, so the browser checks nothing: the save does.
    rawoutput('<form method="POST" action="' . resurrection_admin_text($save) . '" class="rz-sform rz-ssettings" novalidate data-rz-changes data-rz-unsaved="' . resurrection_admin_text((string)translate_inline('Unsaved')) . '">'
        . resurrection_action_fields('settings-' . $group, resurrection_game_settings_remember($group, $own, $shown)));

    // A heading, and what stands under it until the next one. In Gameplay each is a line that opens.
    $parts = [['', '', 0, false]];
    foreach ($items as $item) {
        ['kind' => $kind, 'key' => $key, 'text' => $text] = $item;
        if ($kind === 'heading') { $parts[] = [$text, '', 0, false]; continue; }
        $place = count($parts) - 1;
        $parts[$place][1] .= match (true) {
            $kind === 'note' => '<p class="rz-snote rz-sset-note">' . resurrection_admin_text($text) . '</p>',
            $kind === 'read' => resurrection_staff_field(['id' => 'rz-read-' . $key, 'label' => $text, 'read' => true, 'control' => '<p class="rz-stored-value">' . resurrection_admin_text(resurrection_game_settings_viewonly($key)) . '</p>']),
            isset($locked[$key]) => resurrection_settings_locked_line($key, $locked[$key]),
            default => resurrection_settings_line($key, $schema[$key], $changes[$key] ?? $shown[$key], $shown[$key], $needs[$key] ?? '', $wrong[$key] ?? '', $key === $set),
        };
        if ($kind === 'set') $parts[$place][2]++;
        if ($key !== '' && ($key === $set || isset($wrong[$key]) || (isset($shown[$key]) && resurrection_game_settings_problem($schema[$key], $shown[$key]) !== null))) $parts[$place][3] = true;
    }
    foreach ($parts as [$heading, $inside, $count, $open]) {
        if ($heading === '') rawoutput($inside);
        elseif ($group === 'play') rawoutput(resurrection_staff_fold((string)translate_inline($heading), $count === 1 ? (string)translate_inline('1 setting') : (string)sprintf_translate('%s settings', (string)$count), $inside, $open));
        else rawoutput(resurrection_staff_heading((string)translate_inline($heading)) . $inside);
    }
    rawoutput(resurrection_staff_save((string)translate_inline('Save'), '', null, [(string)translate_inline('Nothing changed yet'), (string)translate_inline('1 change not saved'), (string)translate_inline('%s changes not saved')]) . '</form>' . resurrection_form_script());
    page_footer();
    exit;
}

/**
 * A setting's line. A stored value it cannot take is shown as it is, with a word beside the label and a line after the help, and kept.
 * $here puts the page at the line where the address has no place of its own.
 * @param array<string, mixed> $descriptor
 */
function resurrection_settings_line(string $key, array $descriptor, string $value, string $shown, string $needs, string $wrong, bool $here): string {
    $problem = resurrection_game_settings_problem($descriptor, $shown);
    $help = trim(resurrection_game_settings_help_line($key, $descriptor) . ($problem === null ? '' : ' ' . $problem[1]));
    return resurrection_staff_field(['id' => 'rz-set-' . $key, 'row' => 'rz-row-' . $key, 'class' => 'rz-sset' . (resurrection_game_settings_textbox($descriptor) ? ' rz-sfield-wide' : ''), 'label' => $descriptor['label'], 'help' => $help,
        'marks' => array_values(array_filter([$needs === '' ? '' : (string)translate_inline('Needs attention'), $problem[0] ?? ''], static fn (string $mark): bool => $mark !== '')), 'why' => $needs, 'wrong' => $wrong,
        'control' => resurrection_game_settings_control($key, $descriptor, $value, resurrection_staff_told('rz-set-' . $key, $help !== '', $needs !== '', $wrong !== '') . ($here ? ' autofocus' : ''), $shown)]);
}

/**
 * A setting the game holds at one value (Phase 6 task 7): the control is disabled and has no name, so a browser never sends it; the line
 * says why, and links the page that unlocks it.
 */
function resurrection_settings_locked_line(string $key, string $label): string {
    require_once __DIR__ . '/source_link.php';
    $link = '';
    if ($key === 'requirevalidemail') $link .= ' ' . resurrection_admin_link('Open the Account Mail page', 'configuration.php?op=accountmail') . '.';
    if (($doc = resurrection_editor_locked_doc($key)) !== null) $link .= ' See ' . resurrection_doc_link(...$doc) . '.';
    return resurrection_staff_field(['id' => 'rz-set-' . $key, 'row' => 'rz-row-' . $key, 'class' => 'rz-sset rz-slocked', 'label' => $label, 'help' => resurrection_editor_locked_reason($key), 'link' => $link,
        'marks' => ['Locked'], 'control' => '<select id="rz-set-' . resurrection_admin_text($key) . '" disabled' . resurrection_staff_told('rz-set-' . $key, true, false, false) . '><option selected>' . (resurrection_locked_settings()[$key] === '1' ? 'Yes' : 'No') . '</option></select>']);
}

// ---------------------------------------------------------------------------------------------------------------------
// A save and its question.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A group's form that was sent (op=save), or the answer to its question (op=confirm). Nothing changed, or saved: the group's page, by a
 * 303, with one line on it. Refused: 400, the form again with everything that was typed, and why beside each. A change that asks first
 * gets the question. A form that is too old, one that isn't the page's and a failure end in the small page, with the way back to the group.
 * @param array<string, array<string, mixed>> $schema
 */
function resurrection_settings_answer(string $op, ?string $group, array $schema): never {
    global $session, $REQUEST_URI;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        resurrection_refuse_page(405, 'Use the form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $group === null ? RESURRECTION_SETTINGS_WAY : resurrection_settings_group_way($group));
    }
    resurrection_require_post();
    // A form of the one page Settings was until task 78 has no group.
    if ($group === null) resurrection_refuse_action(409, 'Expired or repeated action.', RESURRECTION_SETTINGS_WAY);
    $way = resurrection_settings_group_way($group);
    $page = resurrection_settings_group_address($group);
    $own = array_intersect_key($schema, array_flip(resurrection_game_settings_keys(resurrection_core_layout(), $group)));
    // Without the form it was made from, a save cannot tell what changed: it is refused as an expired action.
    $shown = resurrection_game_settings_snapshot($group);
    if ($shown === []) resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    $context = resurrection_game_settings_context($group, $own, $shown);
    $sent = $_POST;
    try {
        $decision = $op === 'confirm' ? \Resurrection\Http\Input::choice($_POST, 'decision', ['confirm', 'cancel'], '') : 'confirm';
        if ($op === 'confirm') unset($sent['decision']);
        $changes = resurrection_game_settings_submitted($own, $shown, $sent);
        // Looked at before anything is done with it.
        $held = $_SESSION;
        \Resurrection\Security\ActionToken::consume($held, 'settings-' . $group . ($op === 'confirm' ? '-confirm' : ''), $op === 'confirm' ? resurrection_game_settings_confirm_context($context, $changes) : $context, $_POST['action_token'] ?? null);
    } catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'Settings', $way); }
    if ($op === 'confirm') unset($_SESSION['actions']['settings-' . $group . '-confirm']);

    $wrong = [];
    $note = '';
    if ($decision === 'cancel') $note = (string)translate_inline('Nothing was saved. What you typed is still here.');
    else {
        $saved = $replaced = [];
        if ($changes !== []) {
            try {
                $wrong = resurrection_game_settings_wrong($schema, resurrection_game_settings_shown($schema, resurrection_settings_values('core')), $changes);
                if ($wrong === [] && $op === 'save' && resurrection_game_settings_asks($changes) !== []) resurrection_settings_question($group, $own, $shown, $changes, $context);
                if ($wrong === []) ['saved' => $saved, 'wrong' => $wrong, 'replaced' => $replaced] = resurrection_game_settings_save($schema, $changes, 'core', $shown);
            } catch (Throwable $error) { resurrection_admin_failure($error, 'Settings', $way); }
        }
        if ($wrong === []) {
            // Saved: the form it came from is used.
            if ($changes !== []) unset($_SESSION['actions']['settings-' . $group]);
            resurrection_done_note_keep(resurrection_settings_saved($own, $saved, $replaced));
            resurrection_done_go($page);
        }
        http_response_code(400);
    }
    // The form again, with what was typed. A later sign-in goes by the group's own address.
    header('Cache-Control: no-store');
    $session['user']['restorepage'] = $REQUEST_URI = $page;
    resurrection_settings_group_page($group, resurrection_core_layout(), $schema, '', $changes, $wrong, $note);
}

/**
 * What a save did, in one line: the first setting it changed, and how many more; and what it replaced that somebody else
 * had changed since the page was opened (maintenance task 94), so that the later save wins and says so.
 * @param array<string, array<string, mixed>> $own
 * @param list<string> $saved
 * @param array<string, string> $replaced of the saved, the value somebody else had set, by setting
 */
function resurrection_settings_saved(array $own, array $saved, array $replaced = []): string {
    $first = $saved === [] ? '' : $own[$saved[0]]['label'];
    $said = (string)match (count($saved)) {
        0 => translate_inline('Nothing was changed.'),
        1 => sprintf_translate('Saved: %s.', $first),
        default => sprintf_translate('Saved: %s and %s more.', $first, (string)(count($saved) - 1)),
    };
    if ($replaced === []) return $said;
    $names = array_map(static fn (string $key): string => (string)$own[$key]['label'], array_keys($replaced));
    if (count($names) > 1) {
        $last = (string)array_pop($names);
        return $said . ' ' . sprintf_translate('Somebody else had changed %s since you opened this page.', (string)sprintf_translate('%s and %s', implode(', ', $names), $last));
    }
    $key = (string)array_key_first($replaced);
    $was = resurrection_staff_first_words(resurrection_game_settings_display($own[$key], $replaced[$key]), RESURRECTION_SETTINGS_WORDS, true);
    // "It" is the one setting the line names; among several saved, the one is named.
    return $said . ' ' . (count($saved) === 1 ? sprintf_translate('Somebody else had changed it to %s since you opened this page.', $was)
        : sprintf_translate('Somebody else had changed %s to %s since you opened this page.', $names[0], $was));
}

/**
 * The question before a save that changes one of the settings that ask first (RESURRECTION_CONFIRM_SETTINGS): each of those, from what to
 * what, with what it will do and its counts, then the save's other changes, a line each. Nothing is saved yet. "Save It" sends exactly these
 * back and saves them; "Go Back" gives the form again with them. Both are one form with a one-use intent bound to the form the save was
 * made from and to exactly these changes.
 * @param array<string, array<string, mixed>> $own
 * @param array<string, string> $shown the values the form showed
 * @param array<string, string> $changes
 */
function resurrection_settings_question(string $group, array $own, array $shown, array $changes, string $context): never {
    header('Cache-Control: no-store');
    $asks = resurrection_game_settings_asks($changes);
    $effects = resurrection_game_settings_effects($own, $shown, array_replace($shown, $changes), $asks);
    page_header('Settings');
    resurrection_staff_way_out(resurrection_settings_group_address($group), (string)translate_inline(resurrection_game_settings_groups()[$group]));
    $url = 'configuration.php?op=confirm&group=' . $group;
    $said = static fn (string $key): string => resurrection_admin_text((string)sprintf_translate('%s, from %s to %s', $own[$key]['label'],
        resurrection_staff_first_words(resurrection_game_settings_display($own[$key], $shown[$key]), RESURRECTION_SETTINGS_WORDS, true), resurrection_staff_first_words(resurrection_game_settings_display($own[$key], $changes[$key]), RESURRECTION_SETTINGS_WORDS, true)));
    $out = '';
    foreach ($asks as $key) {
        $out .= '<p class="rz-ask-name"><strong>' . $said($key) . '</strong></p>';
        foreach ($effects[$key] ?? [] as $line) $out .= '<p>' . resurrection_admin_text($line) . '</p>';
    }
    foreach ($effects['accounts'] ?? [] as $line) $out .= '<p>' . resurrection_admin_text($line) . '</p>';
    foreach (array_keys(array_diff_key($changes, array_flip($asks))) as $key) $out .= '<p class="rz-ask-also">' . $said($key) . '</p>';
    $fields = resurrection_action_fields('settings-' . $group . '-confirm', resurrection_game_settings_confirm_context($context, $changes));
    // Each change goes back as it came, its line breaks kept as character references.
    foreach ($changes as $key => $value) $fields .= '<input type="hidden" name="' . resurrection_admin_text($key) . '" value="' . str_replace(["\r", "\n"], ['&#13;', '&#10;'], resurrection_admin_text($value)) . '">';
    rawoutput('<section class="rz-ask" aria-labelledby="rz-settings-question"><h2 id="rz-settings-question">' . resurrection_admin_text((string)translate_inline(count($changes) === 1 ? 'Save This Change?' : 'Save These Changes?')) . '</h2>' . $out
        . '<p>' . resurrection_admin_text((string)translate_inline('Nothing is saved yet.')) . '</p><form class="rz-askbar" method="POST" action="' . resurrection_admin_text($url) . '">' . $fields
        . '<button type="submit" class="' . resurrection_button_class(true) . '" name="decision" value="confirm">' . resurrection_admin_text((string)translate_inline('Save It')) . '</button>'
        . '<button type="submit" class="button" name="decision" value="cancel">' . resurrection_admin_text((string)translate_inline('Go Back')) . '</button></form></section>');
    page_footer();
    exit;
}
