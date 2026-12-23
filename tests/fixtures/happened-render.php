<?php
/**
 * Shows the two parts of lib/what_happened.php with the game's own output code and none of its database (maintenance task
 * 48, tests/unit/WhatHappenedTest.php), in its own PHP process, from the root of the tree under test: the functions that
 * read the database or the translation tables are replaced by the stand-ins below.
 *
 * Reads JSON on stdin, a list of steps, and prints what each gave: ["session"] starts one, ["note", text],
 * ["keep", text], ["take"], ["refusal"] (the page is a refusal from here on), ["strip", page] and
 * ["answer", headline, lines, gains, lost].
 */
$session = ['loggedin' => false, 'user' => ['superuser' => 0]];
function translate($indata, $namespace = false) { return $indata; }
function translate_inline($in, $namespace = false) { return $in; }
function sprintf_translate() { $args = func_get_args(); return vsprintf((string)array_shift($args), $args); }
function tlschema($schema = false) {}
function tlbutton_pop() { return ''; }
function holidayize($text, $type = 'unknown') { return $text; }
function getsetting($name, $default) { return $name === 'charset' ? 'UTF-8' : $default; }
function modulehook($name, $args = [], $allowinactive = false, $only = false) { return $args; }
require 'lib/sanitize.php';
require 'lib/output.php';
require 'lib/pageparts.php';

$steps = json_decode((string)stream_get_contents(STDIN), true);
$results = [];
foreach ($steps as $step) {
    $output = '';
    $given = null;
    switch ($step[0]) {
        case 'session': session_save_path(sys_get_temp_dir()); $given = session_start(['use_cookies' => 0, 'cache_limiter' => '']); break;
        case 'note': resurrection_done_note($step[1]); break;
        case 'keep': resurrection_done_note_keep($step[1]); $given = $_SESSION['done_note'] ?? null; break;
        case 'take': $given = resurrection_done_note_take(); break;
        case 'refusal': define('RESURRECTION_REFUSAL_PRESENTATION', true); break;
        case 'strip': $given = resurrection_done_note_strip($step[1]); break;
        case 'answer': resurrection_answer(...array_slice($step, 1)); break;
    }
    $results[] = $given ?? trim($output);
}
$active = session_status() === PHP_SESSION_ACTIVE;
if ($active) { session_destroy(); }
echo json_encode(['results' => $results, 'session' => $active], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
