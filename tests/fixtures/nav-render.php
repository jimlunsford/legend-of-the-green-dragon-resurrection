<?php
/**
 * Renders a page's navs with the game's own nav code (addnav(), buildnavs() and private_addnav() in lib/output.php,
 * templatereplace() and loadtemplate()) and none of its database: the functions that read the database or the
 * translation tables are replaced by the stand-ins below. Used by tests/unit/NavigationTest.php (Phase 5 task 6), in
 * its own PHP process, from the root of the tree under test.
 *
 * Reads JSON on stdin: {"translator": false, "translations": {"Text": "Translated"},
 * "navs": [["Heading"], ["Label", "link.php"], ["Label", "link.php", false, true, "550x300"], ...]}; each entry is the
 * arguments of one addnav() call. Prints JSON: the built navs, the access keys used, the key map the page emits (when
 * the code has one) with the {script} that carries it, the nav column's wrapping parts, and the allowed navs.
 *
 * With "leave": true (maintenance task 47, tests/unit/WayOutTest.php) the navs are built as a signed-in player's page
 * builds them, the ways out apart: also takes "location" (the player's), "block" (links to blocknav()) and "wayout"
 * ([link, label] for resurrection_way_out()), and also prints the way out beside the title.
 *
 * With "small": true (maintenance task 48, tests/unit/WhatHappenedTest.php) the navs are the small page's: "before" is what
 * a module gave the page first, and "bigway" prints its wide button.
 *
 * With "map": true (maintenance task 56, tests/unit/NavigationTest.php) the page asked for its navs as a map, as the village
 * does: "map" then prints what buildnavs() handed over.
 *
 * With "presses": [[link, scope, context], ...] (maintenance task 64) those links are presses (resurrection_nav_press()): the
 * session has nothing in it, and "actions" prints the tokens it then holds. With "navitem" the template's part
 * for a nav is that one, as a host's older template or the safe frame has it, and with "waypart" the part for the way out
 * beside the title (maintenance task 65).
 *
 * The navs are a signed-in player's, whose links carry the counter; with "visitor": true (maintenance task 88) a visitor's.
 */
$input = json_decode((string)stream_get_contents(STDIN), true);

$session = ['loggedin' => !($input['visitor'] ?? false), 'counter' => 7, 'allowednavs' => [], 'user' => ['superuser' => 0, 'location' => (string)($input['location'] ?? '')]];
$translations = $input['translations'] ?? [];
$translator = (bool)($input['translator'] ?? false);

function translate($indata, $namespace = false) { global $translations; return is_string($indata) && isset($translations[$indata]) ? $translations[$indata] : $indata; }
function translate_inline($in, $namespace = false) { return translate($in, $namespace); }
function sprintf_translate() { $args = func_get_args(); $format = translate((string)array_shift($args)); return vsprintf($format, $args); }
function tlschema($schema = false) {}
/** The translator's button, as tlbutton_pop() returns it for a translator: one per translated text. */
function tlbutton_pop() { global $translator; return $translator ? "<a href='translatortool.php' class='t-button'>T</a>" : ''; }
function holidayize($text, $type = 'unknown') { return $text; }
/** A fresh install's character set; any other setting its default. */
function getsetting($name, $default) { return $name === 'charset' ? 'UTF-8' : $default; }
function modulehook($name, $args = [], $allowinactive = false, $only = false) { return $args; }

require 'lib/output.php';
require 'lib/template.php';
require 'lib/pageparts.php';

// The one template, templates/resurrection.htm (Phase 5 task 15: the old skins this fixture also rendered are gone).
$template = loadtemplate();
foreach ($input['before'] ?? [] as $args) { call_user_func_array('addnav', $args); }
$bigway = null;
if ($input['small'] ?? false) { resurrection_small_page(); }
foreach ($input['navs'] as $args) {
    call_user_func_array('addnav', $args);
}
foreach ($input['block'] ?? [] as $link) { blocknav($link); }
$_SESSION = [];
foreach ($input['presses'] ?? [] as $press) { resurrection_nav_press(...$press); }
if (isset($input['navitem'])) { $template['navitem'] = $input['navitem']; }
if (isset($input['waypart'])) { $template['wayout'] = $input['waypart']; }
foreach ($input['blockcat'] ?? [] as $heading) { blocknavcat($heading); }
if ($input['map'] ?? false) { $GLOBALS['resurrection_nav_map'] = []; }
$wayout = null;
if ($input['small'] ?? false) {
    resurrection_small_page_way();
    $leave = [];
    $html = buildnavs($leave);
    [$html, $bigway] = resurrection_small_page_out($html, $leave);
} elseif ($input['leave'] ?? false) {
    if (isset($input['wayout'])) { resurrection_way_out(...$input['wayout']); }
    $leave = [];
    $html = buildnavs($leave);
    [$html, $wayout] = resurrection_wayout_menu($html, $leave, trim((string)($input['navad'] ?? '')) !== '');
} else {
    $html = buildnavs();
}
echo json_encode([
    'html' => $html,
    'wayout' => $wayout,
    'bigway' => $bigway,
    'map' => $GLOBALS['resurrection_nav_map'] ?? null,
    'accesskeys' => array_map('strval', array_keys($accesskeys)),
    'keys' => function_exists('resurrection_nav_keys') ? resurrection_nav_keys() : null,
    'script' => function_exists('resurrection_nav_script') ? resurrection_nav_script() : null,
    'column' => function_exists('resurrection_nav_column') ? resurrection_nav_column($html, (string)($input['navad'] ?? '')) : null,
    'allowednavs' => array_keys($session['allowednavs']),
    'actions' => $_SESSION['actions'] ?? [],
    'output' => $output ?? '',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
