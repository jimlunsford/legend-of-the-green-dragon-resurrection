<?php
/**
 * The one line that says what a drink does (maintenance task 60, tests/unit/DrinkLineTest.php): drinks_line() of
 * modules/drinks/misc_functions.php, with the game's own functions and none of its database, in its own PHP process, from
 * the root of the tree under test: the translation is replaced by the stand-in below, which gives the English.
 *
 * Reads JSON on stdin, a list of drink rows, and prints the line of each.
 */
function translate_inline($in, $namespace = false) { return $in; }
require 'lib/shop_view.php';
require 'modules/drinks/misc_functions.php';

$rows = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
echo json_encode(array_map('drinks_line', $rows), JSON_THROW_ON_ERROR);
