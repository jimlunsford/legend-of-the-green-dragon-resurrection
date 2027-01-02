<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The staff shell (Maintenance task 13, docs/history/maintenance/MAINT13-20261202.md; docs/UI-DESIGN-SPEC.md, "Staff screens"): the frame
 * every staff page renders in, in place of the player frame. The same template, templates/resurrection.htm, and the same
 * header and footer parts as a player page, checked by prepare_template() and replaced by the safe frame exactly as a
 * player page's are; what differs is what page_footer() puts in their tags:
 *
 * - the header: a Staff mark ({staffmark}) and the Mail control; no character panel, no race portrait, no MoTD or
 *   Petition for Help control and no petition badges (Petitions in the navigation says its count in words);
 * - the side navigation ({navstart}{nav}{navend}, from the staffnavstart and staffnavend parts): Staff Home, then
 *   Players, World, Game and Records, then Back to the Game, only the entries the account's flags allow, the current
 *   page's entry marked aria-current; on a phone it is a Menu at the top that opens with no script (details/summary);
 * - the page's own links (its addnav() links) under "This page" ({pagenav}), above the content, where it has any;
 * - the staff's own stylesheet, assets/ui/staff.css, in the head, which no other page links (maintenance task 74).
 *
 * A page is in the shell when it calls superusernav() for an account with a flag that gives the Grotto (as
 * superusernav() and village.php decide it). Every staff page calls superusernav(), so it is the one helper that turns
 * the shell on; page_footer() then offers every entry through private_addnav(), so every link the shell shows is a nav
 * the page allows, and nothing else is. Popups (popup_header()) never use it, and nor does anyone else: a player, even
 * one a module lets open an editor (the drinks' canedit preference), gets the player frame and the link
 * superusernav() gave such an account, Return to the Mundane, as before.
 *
 * Hotkeys: each entry keeps the key the Grotto gave its link at b2780d0, for this account's flags (the Grotto's links in
 * the Grotto's order, as private_addnav() picks keys, after its Return to the Mundane), and the entries the Grotto did
 * not have take one after them: Staff home takes G, the key of the Return to the Grotto link it replaces, where the
 * Grotto did not give G to Modules, and H otherwise. A page's own links keep theirs: they are given their keys first,
 * exactly as before (with G and M held for the two links superusernav() folds into the shell), and an entry whose key
 * one of them has shows no key on that page. So no two links on a page share a key.
 */

/** The Grotto's links at b2780d0, in its order, by the shell entry each became: [entry, text as the Grotto added it]. */
const RESURRECTION_STAFF_GROTTO = [
    ['back', 'M?Return to the Mundane'],
    ['petitions', 'Petition Viewer'], ['moderation', 'C?Recent Commentary'],
    ['donators', 'Contributor Points'], ['untranslated', 'U?Untranslated Texts'],
    ['accounts', 'User Editor'], ['titles', 'Title Editor'], ['creatures', 'E?Creature Editor'], ['mounts', 'Mount Editor'],
    ['companions', 'Companion Editor'], ['taunts', 'Taunt Editor'], ['masters', 'Master Editor'], ['loot', 'Loot Editor'],
    ['weapons', 'Weapon Editor'], ['armor', 'Armor Editor'], ['badwords', 'Nasty Word Editor'], ['modules', 'Manage Modules'],
    ['settings', 'Game Settings'], ['referers', 'Referring URLs'], ['stats', 'Stats'], ['gamelog', 'Gamelog Viewer'],
];

/**
 * The shell's entries in the navigation's order (the brief's and mockup B's, with each page its own entry): id =>
 * [section, label, address, flag]. The label is also the title of the page the entry opens (a page's title matches its
 * entry). A flag of 0 is any account in the shell. The Grotto's Module Configurations links come at the end of World,
 * as "Module editors" (resurrection_staff_shell_module_links()).
 *
 * Moderation is one entry for the moderation flag and the record's (maintenance task 99; Bios, Mottos and Links and Moderation Record were entries of their own until
 * then): who has the record's alone is led to it (resurrection_staff_shell_link()).
 */
const RESURRECTION_STAFF_ENTRIES = [
    'home' => ['', 'Staff Home', 'superuser.php', 0],
    'accounts' => ['Players', 'Accounts', 'user.php', SU_EDIT_USERS],
    'bans' => ['Players', 'Bans', 'user.php?op=removeban', SU_EDIT_USERS],
    'petitions' => ['Players', 'Petitions', 'viewpetition.php', SU_EDIT_PETITIONS],
    'moderation' => ['Players', 'Moderation', 'moderate.php', SU_EDIT_COMMENTS | SU_AUDIT_MODERATION],
    'donators' => ['Players', 'Contributor Points', 'donators.php', SU_EDIT_DONATIONS],
    'motd' => ['Players', 'Message of the Day', 'motd.php', SU_POST_MOTD],
    'creatures' => ['World', 'Creatures', 'creatures.php', SU_EDIT_CREATURES],
    'masters' => ['World', 'Masters', 'masters.php', SU_EDIT_CREATURES],
    'weapons' => ['World', 'Weapons', 'weaponeditor.php', SU_EDIT_EQUIPMENT],
    'armor' => ['World', 'Armor', 'armoreditor.php', SU_EDIT_EQUIPMENT],
    'loot' => ['World', 'Loot', 'looteditor.php', SU_EDIT_ITEMS],
    'mounts' => ['World', 'Mounts', 'mounts.php', SU_EDIT_MOUNTS],
    'companions' => ['World', 'Companions', 'companions.php', SU_EDIT_MOUNTS],
    'titles' => ['World', 'Titles', 'titleedit.php', SU_EDIT_USERS],
    'taunts' => ['World', 'Taunts', 'taunt.php', SU_EDIT_CREATURES],
    'badwords' => ['World', 'Rude Words', 'badword.php', SU_EDIT_COMMENTS],
    'settings' => ['Game', 'Settings', 'configuration.php', SU_EDIT_CONFIG],
    'modules' => ['Game', 'Modules', 'modules.php', SU_MANAGE_MODULES],
    'webcron' => ['Game', 'Web Maintenance', 'configuration.php?op=webcron', SU_EDIT_CONFIG],
    'accountmail' => ['Game', 'Account Mail', 'configuration.php?op=accountmail', SU_EDIT_CONFIG],
    'untranslated' => ['Game', 'Texts to Translate', 'untranslated.php', SU_IS_TRANSLATOR],
    'gamelog' => ['Records', 'Game Log', 'gamelog.php', SU_EDIT_CONFIG],
    'stats' => ['Records', 'Numbers', 'stats.php', SU_EDIT_CONFIG],
    'referers' => ['Records', 'Referring Sites', 'referers.php', SU_EDIT_CONFIG],
    'back' => ['', 'Back to the Game', 'village.php', 0],
];

/**
 * The entries the Grotto did not have, with the keys each would like, in order: they take their keys after the
 * Grotto's links and the module links. Staff home would like G (the folded Return to the Grotto's key), then H.
 */
const RESURRECTION_STAFF_NEW_KEYS = ['home' => 'GH', 'bans' => '', 'motd' => '', 'webcron' => '', 'accountmail' => ''];

/** The template parts the shell uses: a template that lacks one gets the safe frame's (src/Ui/SafeFrame.php). */
const RESURRECTION_STAFF_PARTS = ['staffmark', 'staffnavstart', 'staffnavend', 'staffnavhead', 'staffnavsub', 'staffback', 'pagenav', 'wayout'];

/**
 * The shell's state for this request: null until superusernav() turns it on. With $set, it is first set to $state: a
 * caller that changes it reads it, changes its copy and sets it back.
 *
 * @param array{fold: array<string, bool>, modules: list<array{0: string|list<mixed>, 1: string, 2: string, 3: bool, 4: string}>|null, keys: array<string, string>|null, moderate: list<array{name: string, link: string, audit: string, open: int}>|null}|null $state
 * @return array{fold: array<string, bool>, modules: list<array{0: string|list<mixed>, 1: string, 2: string, 3: bool, 4: string}>|null, keys: array<string, string>|null, moderate: list<array{name: string, link: string, audit: string, open: int}>|null}|null
 */
function resurrection_staff_shell_state(?array $state = null, bool $set = false): ?array {
    static $current = null;
    if ($set) $current = $state;
    return $current;
}

/** Whether the signed-in account has a flag that gives the Grotto, as superusernav() and village.php decide it. */
function resurrection_staff_shell_account(): bool {
    global $session;
    return !empty($session['loggedin']) && !empty($session['user']['loggedin'])
        && (((int)($session['user']['superuser'] ?? 0)) & ~SU_DOESNT_GIVE_GROTTO) !== 0;
}

/** Turns the shell on for this page (superusernav()), for an account in it; whether it is on. */
function resurrection_staff_shell_begin(): bool {
    if (resurrection_staff_shell_state() !== null) return true;
    if (!resurrection_staff_shell_account()) return false;
    resurrection_staff_shell_state(['fold' => ['home' => false, 'back' => false], 'modules' => null, 'keys' => null, 'moderate' => null], true);
    return true;
}

/** Whether this page renders in the shell. */
function resurrection_staff_shell_active(): bool {
    return resurrection_staff_shell_state() !== null && resurrection_staff_shell_account();
}

/**
 * Records that superusernav() folded one of its links into the shell: 'home' (Return to the Grotto, G) or 'back'
 * (Return to the Mundane, M). Its key stays held while the page's own links take theirs, as when it was a nav.
 */
function resurrection_staff_shell_fold(string $link): void {
    $state = resurrection_staff_shell_state();
    if ($state === null) return;
    $state['fold'][$link] = true;
    resurrection_staff_shell_state($state, true);
}

/** Whether the shell shows an entry: the account's flags allow it (Back to the Game: superusernav() folded its link). */
function resurrection_staff_shell_allows(string $id): bool {
    global $session;
    if (!isset(RESURRECTION_STAFF_ENTRIES[$id])) return false;
    $flag = RESURRECTION_STAFF_ENTRIES[$id][3];
    if ($id === 'loot' && !file_exists('looteditor.php')) return false;
    if ($id === 'gamelog' && !file_exists('gamelog.php')) return false;
    if ($id === 'back') {
        $state = resurrection_staff_shell_state();
        return $state === null || $state['fold']['back'];
    }
    return $flag === 0 || (((int)($session['user']['superuser'] ?? 0)) & $flag) !== 0;
}

/** Where an entry leads this account: Moderation to the record, where that is the one of its tabs they may open. */
function resurrection_staff_shell_link(string $id): string {
    global $session;
    return $id === 'moderation' && ((int)($session['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0 ? 'moderate.php?op=audit' : RESURRECTION_STAFF_ENTRIES[$id][2];
}

/**
 * How many things wait for this staff member in Moderation (maintenance task 99): what players reported of what is theirs to moderate (resurrection_reported_waiting()), and the open
 * reports on the modules' own pages, whose rows stand there too. 0 without the moderation flag.
 */
function resurrection_staff_reported(): int {
    global $session;
    if (((int)($session['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0) return 0;
    require_once __DIR__ . '/moderation_acts.php';
    return resurrection_reported_waiting()['n'] + array_sum(array_column(resurrection_moderate_pages(), 'open'));
}

/**
 * The Grotto's Module Configurations links (the `superuser` hook, inactive modules included, as the Grotto runs it):
 * [text as the module added it, address, the module's translation schema, popup, popup size]. The hook runs once a
 * page, and what it adds is taken for the shell: the page's own navs are left as they were. On every page but Staff
 * home what the hook prints, and any nav it allows without showing, is dropped; Staff home keeps both, as the Grotto
 * did ($keep).
 *
 * @return list<array{0: string|list<mixed>, 1: string, 2: string, 3: bool, 4: string}>
 */
function resurrection_staff_shell_module_links(bool $keep = false): array {
    global $navbysection, $navsection, $navschema, $output, $nestedtags, $session;
    $state = resurrection_staff_shell_state();
    if ($state !== null && $state['modules'] !== null) return $state['modules'];
    $saved = [$navbysection, $navsection, $output, $nestedtags ?? null, $session['allowednavs'] ?? []];
    $navbysection = [];
    $navsection = '';
    $links = [];
    try {
        modulehook('superuser', [], true);
        // The hook's modules call addnav(), which fills the global: read what they added from it.
        $added = $GLOBALS['navbysection'];
        foreach (is_array($added) ? $added : [] as $items) {
            if (!is_array($items)) continue;
            foreach ($items as $item) {
                if (!is_array($item) || !isset($item[0], $item[1]) || !is_string($item[1]) || $item[1] === '') continue;
                $text = $item[0];
                if (is_array($text)) $text = array_values($text);
                if (!is_string($text) && !(is_array($text) && isset($text[0]) && is_string($text[0]))) continue;
                $schemakey = is_array($text) ? $text[0] : $text;
                $links[] = [$text, $item[1], (string)($navschema[$schemakey] ?? 'superuser'), !empty($item[3]),
                    isset($item[4]) && is_string($item[4]) ? $item[4] : '500x300'];
            }
        }
    } finally {
        $printed = $output;
        $allowed = $session['allowednavs'] ?? [];
        [$navbysection, $navsection, $output, $nestedtags, $session['allowednavs']] = $saved;
        if ($keep) {
            $output = $printed;
            $session['allowednavs'] = $allowed;
        }
    }
    // Kept for the rest of the page, in the state as it is now.
    $state = resurrection_staff_shell_state();
    if ($state !== null) {
        $state['modules'] = $links;
        resurrection_staff_shell_state($state, true);
    }
    return $links;
}

/**
 * The moderation pages the active modules offer (maintenance task 41, the `moderatepages` hook): each a name, the
 * address of the module's own staff page, its audit's address ('' for none) and how many reports are open. A module adds
 * its page under its own name, $args['mymodule'] = ['name' =>, 'link' =>, 'audit' =>, 'open' =>], and an address counts
 * only when it is that module's own, runmodule.php?module=mymodule&...: a page without a name or with another address is
 * left out, another audit address is dropped. Moderation, the staff navigation (the count and the current
 * entry) and Staff home use it.
 *
 * The hook runs once a page, and only its answer counts: what it prints and any nav it adds is dropped. A hook that
 * throws is logged and offers nothing, and the page is whole.
 *
 * @return list<array{name: string, link: string, audit: string, open: int}>
 */
function resurrection_moderate_pages(): array {
    global $navbysection, $navsection, $output, $nestedtags, $session;
    $state = resurrection_staff_shell_state();
    if ($state !== null && $state['moderate'] !== null) return $state['moderate'];
    $saved = [$navbysection, $navsection, $output, $nestedtags ?? null, $session['allowednavs'] ?? []];
    $pages = [];
    try {
        foreach (modulehook('moderatepages', []) as $module => $page) {
            if (!is_string($module) || !is_array($page) || !is_string($page['name'] ?? null) || $page['name'] === '') continue;
            $own = static fn (mixed $link): bool => is_string($link) && preg_match('/\Arunmodule\.php\?module=' . preg_quote($module, '/') . '(?:&[A-Za-z0-9_=&-]*)?\z/', $link) === 1;
            if (!$own($page['link'] ?? null)) continue;
            $pages[] = ['name' => $page['name'], 'link' => $page['link'], 'audit' => $own($page['audit'] ?? null) ? $page['audit'] : '',
                'open' => is_int($page['open'] ?? null) ? max(0, $page['open']) : 0];
        }
    } catch (\Throwable $error) {
        \Resurrection\Http\FailureLog::record($error);
        $pages = [];
    } finally {
        [$navbysection, $navsection, $output, $nestedtags, $session['allowednavs']] = $saved;
    }
    // Kept for the rest of the page, in the state as it is now.
    $state = resurrection_staff_shell_state();
    if ($state !== null) {
        $state['moderate'] = $pages;
        resurrection_staff_shell_state($state, true);
    }
    return $pages;
}

/**
 * Whether a request is for a module's page: every value in the page's address is the request's.
 *
 * @param array<string, mixed> $get
 */
function resurrection_moderate_page_open(string $link, array $get): bool {
    if ($link === '') return false;
    parse_str((string)parse_url($link, PHP_URL_QUERY), $query);
    foreach ($query as $name => $value) {
        if (($get[$name] ?? null) !== $value) return false;
    }
    return true;
}

/**
 * A module link's text as its nav shows it: translated in the module's schema (unless the module added it with
 * addnav_notl()), its sprintf() arguments filled in. $tl: as a nav's label, with the translator's T link waiting for
 * the nav; otherwise only read, for the keys.
 *
 * @param array{0: string|list<mixed>, 1: string, 2: string, 3: bool, 4: string} $module
 */
function resurrection_staff_shell_module_text(array $module, bool $tl): string {
    global $notranslate;
    [$text, $link, $schema] = $module;
    $first = is_array($text) ? (string)$text[0] : $text;
    $translate = !(is_array($notranslate) && in_array([$text, $link], $notranslate));
    if ($translate) $first = $tl ? resurrection_staff_shell_label($first, $schema) : resurrection_staff_shell_translate($first, $schema);
    if (!is_array($text)) return $first;
    $arguments = array_slice($text, 1);
    try {
        return sprintf($first, ...$arguments);
    } catch (\Throwable $error) {
        return $first;
    }
}

/**
 * The key private_addnav() gives a nav's text, given the keys taken before it, and marks it taken: '' for none. The same
 * rules: an "X?" key when it is free (a space for no key), else the first letter or digit of the text that is free,
 * skipping tags, entities and colour codes.
 *
 * @param array<string, int> $taken
 */
function resurrection_staff_shell_pick_key(string $text, array &$taken): string {
    if (strlen($text) > 1 && $text[1] === '?') {
        $given = $text[0];
        $hchar = strtolower($given);
        $text = substr($text, 2);
        if ($hchar === ' ') return '';
        if (!isset($taken[$hchar])) { $taken[$hchar] = 1; return $given; }
    }
    $ignoreuntil = '';
    for ($i = 0; $i < strlen($text); $i++) {
        $char = substr($text, $i, 1);
        if ($ignoreuntil === $char) { $ignoreuntil = ''; continue; }
        $lower = strtolower($char);
        if (isset($taken[$lower]) || !str_contains('abcdefghijklmnopqrstuvwxyz0123456789', $lower) || $ignoreuntil !== '') {
            if ($char === '<') $ignoreuntil = '>';
            if ($char === '&') $ignoreuntil = ';';
            if ($char === '`') $ignoreuntil = substr($text, $i + 1, 1);
            continue;
        }
        $taken[$lower] = 1;
        return $char;
    }
    return '';
}

/**
 * Each entry's key for this account: the Grotto's links' keys as the Grotto gave them for these flags, then the
 * module links', then the new entries'. entry id (or "module:N") => key, '' for none.
 *
 * @return array<string, string>
 */
function resurrection_staff_shell_keys(): array {
    $state = resurrection_staff_shell_state();
    if ($state !== null && $state['keys'] !== null) return $state['keys'];
    $taken = [];
    $keys = [];
    foreach (RESURRECTION_STAFF_GROTTO as [$id, $text]) {
        // Return to the Mundane was always on the Grotto (superusernav()), so Back to the Game keeps its key.
        if ($id !== 'back' && !resurrection_staff_shell_allows($id)) continue;
        $keys[$id] = resurrection_staff_shell_pick_key(resurrection_staff_shell_translate($text, $id === 'back' ? 'nav' : 'superuser'), $taken);
    }
    foreach (resurrection_staff_shell_module_links() as $n => $module) {
        $keys['module:' . $n] = resurrection_staff_shell_pick_key(resurrection_staff_shell_module_text($module, false), $taken);
    }
    foreach (RESURRECTION_STAFF_NEW_KEYS as $id => $wants) {
        if (!resurrection_staff_shell_allows($id)) continue;
        $label = resurrection_staff_shell_translate(RESURRECTION_STAFF_ENTRIES[$id][1], 'nav');
        $keys[$id] = '';
        foreach (str_split($wants) as $want) {
            if (!isset($taken[strtolower($want)])) { $keys[$id] = resurrection_staff_shell_pick_key($want . '?' . $label, $taken); break; }
        }
        if ($keys[$id] === '') $keys[$id] = resurrection_staff_shell_pick_key($label, $taken);
    }
    // Kept for the rest of the page, in the state as it is now (the module links were kept in it meanwhile).
    $state = resurrection_staff_shell_state();
    if ($state !== null) {
        $state['keys'] = $keys;
        resurrection_staff_shell_state($state, true);
    }
    return $keys;
}

/**
 * A text's translation in a schema, read from the table translate() uses but without its side effects (no translator's
 * T link, no collected untranslated text): for working out keys.
 */
function resurrection_staff_shell_translate(string $text, string $schema): string {
    global $translation_table, $session;
    if (getsetting('enabletranslation', true) == false) return $text;
    if (!isset($translation_table[$schema]) || !is_array($translation_table[$schema])) {
        $translation_table[$schema] = translate_loadnamespace($schema, $session['tlanguage'] ?? false);
    }
    $out = $translation_table[$schema][$text] ?? $text;
    return is_string($out) ? $out : $text;
}

/** A label of the shell, translated (schema "nav" unless named); in translator mode its T link waits for the nav. */
function resurrection_staff_shell_label(string $text, string $schema = 'nav'): string {
    $out = translate($text, $schema);
    return is_string($out) ? $out : $text;
}

/**
 * The entry the current page belongs to: every staff page and op maps to exactly one (docs/history/maintenance/MAINT13-20261202.md, the
 * map). A module page is its module link's entry ("module:N"), or, for a page the moderatepages hook offers and for its record, Moderation
 * (maintenance task 41; the record's own entry until task 99); '' when none matches.
 *
 * @param array<string, mixed> $get
 */
function resurrection_staff_shell_current(string $script, array $get): string {
    $script = basename($script);
    $op = is_string($get['op'] ?? null) ? $get['op'] : '';
    $map = ['superuser.php' => 'home', 'viewpetition.php' => 'petitions', 'donators.php' => 'donators',
        'untranslated.php' => 'untranslated', 'titleedit.php' => 'titles', 'creatures.php' => 'creatures', 'taunt.php' => 'taunts',
        'masters.php' => 'masters', 'mounts.php' => 'mounts', 'companions.php' => 'companions', 'weaponeditor.php' => 'weapons',
        'armoreditor.php' => 'armor', 'badword.php' => 'badwords', 'modules.php' => 'modules', 'referers.php' => 'referers',
        'stats.php' => 'stats', 'gamelog.php' => 'gamelog', 'looteditor.php' => 'loot', 'motd.php' => 'motd'];
    if (isset($map[$script])) return $map[$script];
    if ($script === 'user.php') return resurrection_staff_shell_ban_op($op) ? 'bans' : 'accounts';
    if ($script === 'bios.php' || $script === 'moderate.php') return 'moderation';
    if ($script === 'configuration.php') {
        if (str_starts_with($op, 'webcron')) return 'webcron';
        if (str_starts_with($op, 'accountmail')) return 'accountmail';
        // A module's settings are opened from Modules, where the account may open that (maintenance task 78b).
        if ($op === 'modulesettings' && resurrection_staff_shell_allows('modules')) return 'modules';
        return 'settings';
    }
    if ($script === 'runmodule.php' && is_string($get['module'] ?? null)) {
        foreach (resurrection_moderate_pages() as $page) {
            if (resurrection_moderate_page_open($page['audit'], $get) || resurrection_moderate_page_open($page['link'], $get)) return 'moderation';
        }
        foreach (resurrection_staff_shell_module_links() as $n => [, $link]) {
            parse_str((string)parse_url($link, PHP_URL_QUERY), $query);
            if (($query['module'] ?? null) === $get['module']) return 'module:' . $n;
        }
    }
    return '';
}

/** Whether a user.php op is one of the ban pages (the Bans entry's): add a ban, list and lift bans. */
function resurrection_staff_shell_ban_op(string $op): bool {
    return in_array($op, ['setupban', 'saveban', 'removeban', 'delban'], true);
}

/** How many petitions wait for staff: the new ones (status 0), from the staff's cached petition counts. */
function resurrection_staff_shell_waiting(): int {
    $result = db_query_cached("SELECT count(petitionid) AS c,status FROM " . db_prefix("petitions") . " GROUP BY status", "petition_counts");
    $waiting = 0;
    while ($row = db_fetch_assoc($result)) {
        if ((int)$row['status'] === 0) $waiting = (int)$row['c'];
    }
    db_free_result($result);
    return $waiting;
}

/**
 * A template part of the shell's, from the template, or the safe frame's when the template has none.
 *
 * @param array<string, string> $vals
 */
function resurrection_staff_shell_part(string $name, array $vals = []): string {
    global $template;
    if (!isset($template[$name]) && in_array($name, RESURRECTION_STAFF_PARTS, true)) {
        require_once __DIR__ . '/../src/Ui/SafeFrame.php';
        $template[$name] = \Resurrection\Ui\SafeFrame::parts()[$name];
    }
    return templatereplace($name, $vals);
}

/**
 * One entry through private_addnav(), so the page allows it: its key when no link on the page has it yet ('' for none),
 * aria-current="page" on the current page's entry.
 */
function resurrection_staff_shell_item(string $label, string $link, string $key, bool $current, bool $popup = false, string $popsize = '500x300'): string {
    global $accesskeys, $notranslate;
    $free = $key !== '' && empty($accesskeys[strtolower($key)]);
    // private_addnav() shows a key its label lacks as "(X)" and finds it again by that capital: the same key.
    if ($free && !str_contains($label, $key)) $key = strtoupper($key);
    $text = ($free ? $key : ' ') . '?' . $label;
    if (!isset($notranslate) || !is_array($notranslate)) $notranslate = [];
    $notranslate[] = [$text, $link];
    $html = private_addnav($text, $link, false, $popup, $popsize);
    if (!is_string($html)) return '';
    if ($current) $html = preg_replace('/class="rz-navitem nav"/', 'class="rz-navitem nav" aria-current="page"', $html, 1) ?? $html;
    return $html;
}

/**
 * A section's heading, when the entries move into a new section.
 *
 * @param-out string $section
 */
function resurrection_staff_shell_heading(string $heading, ?string &$section): string {
    if ($heading === $section) return '';
    $section = $heading;
    if ($heading === '') return '';
    $title = resurrection_staff_shell_label($heading);
    return tlbutton_pop() . resurrection_staff_shell_part('staffnavhead', ['title' => $title]);
}

/**
 * The side navigation's contents: Staff home, the sections with the entries the account's flags allow (the module
 * links at the end of World, as "Module editors"), then Back to the Game. Run after the page's own links have their
 * keys.
 */
function resurrection_staff_shell_nav(): string {
    global $accesskeys, $SCRIPT_NAME;
    $state = resurrection_staff_shell_state();
    if ($state === null) return '';
    $keys = resurrection_staff_shell_keys();
    // The keys held for the folded links are free again, for the shell's entries.
    if ($state['fold']['home']) unset($accesskeys['g']);
    if ($state['fold']['back']) unset($accesskeys['m']);
    $current = resurrection_staff_shell_current((string)$SCRIPT_NAME, $_GET);
    $modules = resurrection_staff_shell_module_links();
    $out = '';
    $section = null;
    foreach (RESURRECTION_STAFF_ENTRIES as $id => [$heading, $label]) {
        if ($id === 'settings' && $modules !== []) {
            $out .= resurrection_staff_shell_heading('World', $section);
            $title = resurrection_staff_shell_label('Module editors');
            $out .= tlbutton_pop() . resurrection_staff_shell_part('staffnavsub', ['title' => $title]);
            foreach ($modules as $n => $module) {
                $out .= resurrection_staff_shell_item(resurrection_staff_shell_module_text($module, true), $module[1],
                    $keys['module:' . $n] ?? '', $current === 'module:' . $n, $module[3], $module[4]);
            }
        }
        if (!resurrection_staff_shell_allows($id)) continue;
        $link = resurrection_staff_shell_link($id);
        if ($id === 'back') {
            $item = resurrection_staff_shell_item(resurrection_staff_shell_label($label), $link, $keys['back'] ?? '', false);
            $out .= resurrection_staff_shell_part('staffback', ['item' => $item]);
            continue;
        }
        $out .= resurrection_staff_shell_heading($heading, $section);
        $shown = match (true) {
            $id === 'petitions' => sprintf(resurrection_staff_shell_label('Petitions, %s waiting'), resurrection_staff_shell_waiting()),
            // How many reports wait, the modules' too (maintenance task 41), for who may open them.
            $id === 'moderation' && $link === RESURRECTION_STAFF_ENTRIES['moderation'][2] => sprintf(resurrection_staff_shell_label('Moderation, %s reported'), resurrection_staff_reported()),
            default => resurrection_staff_shell_label($label),
        };
        $out .= resurrection_staff_shell_item($shown, $link, $keys[$id] ?? '', $current === $id);
    }
    return $out;
}

/**
 * The side navigation's frame ({navstart} and {navend}): the staffnavstart and staffnavend parts, the Menu's summary
 * and the navigation's name translated.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_staff_shell_column(): array {
    $charset = getsetting('charset', 'ISO-8859-1');
    $menu = resurrection_staff_shell_label('Menu');
    $name = resurrection_staff_shell_label('Staff');
    // A button's and a label's: their T's go into the line at the page's end (maintenance task 91; until then over "Staff Home").
    resurrection_translator_gather();
    return [
        resurrection_staff_shell_part('staffnavstart', [
            'menu' => htmlspecialchars(full_sanitize($menu), ENT_QUOTES | ENT_SUBSTITUTE, $charset),
            'label' => htmlspecialchars(full_sanitize($name), ENT_QUOTES | ENT_SUBSTITUTE, $charset),
        ]),
        resurrection_staff_shell_part('staffnavend'),
    ];
}

/**
 * The staff's stylesheet, for the head of a page in the shell alone (maintenance task 74): page_footer() puts it where the head's
 * scripts go, a tag every template must have, so a host's older template and the safe frame have it too.
 */
function resurrection_staff_shell_style(): string {
    return "\n" . '<link rel="stylesheet" href="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/staff.css') . "\">\n";
}

/**
 * This page's way out, beside its title (maintenance task 74): a page that belongs to another of the staff's. Call it after
 * page_header(). $label is plain text, already translated. A template without the place for it (a host's own copy of an older
 * one) has the link under "This page".
 */
function resurrection_staff_way_out(string $link, string $label): void {
    global $header;
    if (!resurrection_staff_shell_active() || !is_string($header) || !str_contains($header, '{wayout}')) {
        addnav_notl(' ?' . $label, $link);
        return;
    }
    addnav('', $link);
    // A brace in a player's name is no part of the template (maintenance task 75).
    $text = strtr(htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ['{' => '&#123;', '}' => '&#125;']);
    $header = str_replace(['{mainclass}', '{wayout}'], [' rz-main-way', resurrection_staff_shell_part('wayout',
        ['link' => htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'accesskey' => '', 'name' => $text, 'label' => $text])], $header);
}

/**
 * The page's own first press, a gold button beside its title (maintenance task 77: "Add a Ban"). Call it after page_header(), for a
 * page that has no way out of its own. $label is plain text, already translated. With a template that has no place for it, a host's
 * own copy of an older one, the button is the first thing on the page.
 */
function resurrection_staff_title_act(string $link, string $label): void {
    global $header;
    addnav('', $link);
    $button = static fn (string $class): string => '<a class="button rz-button-primary' . $class . '" href="' . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
    if (!resurrection_staff_shell_active() || !is_string($header) || !str_contains($header, '{wayout}')) {
        rawoutput("<div class='rz-letteracts'>" . $button('') . '</div>');
        return;
    }
    $header = str_replace(['{mainclass}', '{wayout}'], [' rz-main-way', $button(' rz-titleact')], $header);
}

/**
 * For a page of the staff's that opens from anywhere, outside forced navigation (the game log, the texts to translate), after its
 * flag check (maintenance task 89): with a fight or an event open it answers with the page that was left (badnav.php), and nothing
 * is changed, since the staff's frame has links that lead out of both.
 */
function resurrection_staff_stay(): void {
    global $session;
    if ((string)($session['user']['badguy'] ?? '') === '' && (string)($session['user']['specialinc'] ?? '') === '') return;
    header('Cache-Control: no-store');
    header('Location: badnav.php', true, 303);
    exit;
}

/**
 * page_header() for a page named for a player (maintenance task 75): the name goes in as text, its color codes out, never
 * translated, and a brace in it is no part of the template. $title is the page's title with a %s for the name.
 */
function resurrection_staff_name_header(string $title, string $name): void {
    global $header;
    $name = trim((string)full_sanitize($name));
    page_header($title, $name);
    $shown = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (strpbrk($shown, '{}') !== false) $header = str_replace($shown, strtr($shown, ['{' => '&#123;', '}' => '&#125;']), (string)$header);
}

/** The header's Staff mark ({staffmark}). */
function resurrection_staff_shell_mark(): string {
    $text = resurrection_staff_shell_label('Staff');
    return tlbutton_pop() . resurrection_staff_shell_part('staffmark', ['text' => htmlspecialchars(full_sanitize($text), ENT_QUOTES | ENT_SUBSTITUTE, getsetting('charset', 'ISO-8859-1'))]);
}

/**
 * The page's own links under "This page", above the content: the navs buildnavs() made, their section headings one
 * level below the title's. Nothing when the page has none.
 */
function resurrection_staff_shell_pagenav(string $builtnavs): string {
    if (trim($builtnavs) === '') return '';
    $builtnavs = preg_replace('#<h2 class="rz-navhead">(.*?)</h2>#s', '<h3 class="rz-navhead">$1</h3>', $builtnavs) ?? $builtnavs;
    $title = resurrection_staff_shell_label('This page');
    return tlbutton_pop() . resurrection_staff_shell_part('pagenav', ['title' => $title, 'navs' => $builtnavs]);
}
