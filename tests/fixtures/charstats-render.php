<?php
/**
 * Renders the character panel with the game's own code (charstats(), addcharstat(), getcharstats() and the template
 * parts in lib/pageparts.php, appoencode() in lib/output.php, check_temp_stat() in lib/tempstat.php) and none of its
 * database: the functions that read the database, the settings, the modules or the translation tables are replaced by
 * the stand-ins below. Used by tests/unit/CharacterPanelTest.php (Phase 5 task 7), in its own PHP process, from the
 * root of the tree under test.
 *
 * Reads JSON on stdin: {"user": {...account fields...}, "bufflist": {...}, "companions": {...},
 * "mount": {"mountname": ...}, "tempstats": {"attack": 2}, "translations": {"Text": "Translated"},
 * "specialties": {"MP": "Mystical Powers"}, "module": [["addcharstat", "Label"], ["addcharstat", "Label", "value"],
 * ["setcharstat", "Section", "Label", "value"]]}. The "module" calls run in the charstats hook, as a module's would.
 * A module call ["addtocharstat", "Section", "Label", "more"] reads the row, adds to it and writes it back. With
 * "homecity": "Name" Multiple Cities' own charstats case runs (modules/cities.php), with that home city (maintenance
 * task 86); "seen" in the answer is the rows as a module reads them, and getcharstats()'s output.
 * With "online": ["`^Name", ...] (maintenance task 47) it is the signed-out list instead, those accounts playing; with
 * "onlinelist": {"handled": true, "count": 2, "list": "..."} a module answers the onlinecharlist hook.
 * Prints JSON: the panel's HTML, anything printed while rendering it, and the hooks the panel called (after the template's).
 */
$input = json_decode((string)stream_get_contents(STDIN), true);

$translations = $input['translations'] ?? [];
$hooks = [];

function translate($indata, $namespace = false) { global $translations; return is_string($indata) && isset($translations[$indata]) ? $translations[$indata] : $indata; }
function translate_inline($in, $namespace = false) { return translate($in, $namespace); }
function sprintf_translate() {
    $args = func_get_args();
    if (is_array($args[0])) { $args[0] = call_user_func_array('sprintf_translate', $args[0]); }
    $format = translate(str_replace('`%', '`%%', (string)array_shift($args)));
    return vsprintf($format, $args);
}
function tlschema($schema = false) {}
function tlbutton_pop() { return ''; }
function holidayize($text, $type = 'unknown') { return $text; }
/** The charset is the fresh install's (lib/installer/fresh_install.php); every other setting its default. */
function getsetting($name, $default) { return $name === 'charset' ? 'UTF-8' : $default; }
function modulehook($name, $args = [], $allowinactive = false, $only = false) {
    global $input, $hooks;
    $hooks[] = $name;
    if ($name === 'charstats') {
        foreach ($input['module'] ?? [] as $call) {
            call_user_func_array((string)array_shift($call), $call);
        }
        if (isset($input['homecity'])) {
            require_once 'modules/cities.php';
            cities_dohook('charstats', []);
        }
    }
    if ($name === 'specialtynames') {
        foreach ($input['specialties'] ?? [] as $code => $specialty) { $args[$code] = translate_inline($specialty); }
    }
    // The portrait a module gave the player (maintenance task 57): "portrait": {"kind": "creature", "id": "285"}.
    if ($name === 'playerportrait' && isset($input['portrait'])) { $args = $input['portrait'] + $args; }
    if ($name === 'onlinecharlist' && isset($input['onlinelist'])) { $args = $input['onlinelist']; }
    return $args;
}
function get_module_pref($name, $module = false, $user = false) { global $input; return $input['homecity'] ?? ''; }
/** A module's read of a row, and its write of the same row with more after it. */
function addtocharstat($section, $label, $more) { setcharstat($section, $label, getcharstat($section, $label) . $more); }
/** The signed-out list's query and its stores: the accounts named in "online"; nothing kept. */
function datacache($name, $duration = 60) { return false; }
function updatedatacache($name, $data) { return false; }
function savesetting($name, $value) { global $saved; $saved[$name] = $value; return true; }
function db_prefix($table) { return $table; }
function db_query($sql, $die = true, $values = []) { global $input; return new ArrayIterator(array_map(fn (string $name) => ['name' => $name], $input['online'] ?? [])); }
function db_num_rows($result) { return count($result); }
function db_fetch_assoc($result) { $row = $result->current(); $result->next(); return $row ?? false; }
function db_free_result($result) { return true; }

require 'lib/constants.php';
require 'lib/output.php';
require 'lib/sanitize.php';
require 'lib/tempstat.php';
require 'lib/template.php';
require 'lib/pageparts.php';

$saved = [];
$session = isset($input['online']) || isset($input['onlinelist']) ? ['loggedin' => false, 'user' => ['loggedin' => false]]
    : ['loggedin' => true, 'user' => $input['user'], 'bufflist' => $input['bufflist'] ?? []];
$companions = $input['companions'] ?? [];
$playermount = $input['mount'] ?? [];
foreach ($input['tempstats'] ?? [] as $name => $value) {
    apply_temp_stat($name, $value);
}

// The one template, templates/resurrection.htm (Phase 5 task 15: the old skins this fixture also rendered are gone).
$template = loadtemplate();
$hooks = [];
ob_start();
$html = charstats();
$printed = (string)ob_get_clean();
$seen = $session['loggedin'] ? ['rows' => $charstat_info, 'stats' => getcharstats('')] : [];
echo json_encode(['html' => $html, 'output' => $printed . ($output ?? ''), 'hooks' => $hooks, 'saved' => $saved, 'seen' => $seen],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
