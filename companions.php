<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready

// hilarious copy of mounts.php
require_once("common.php");
require_once("lib/http.php");

check_su_access(SU_EDIT_MOUNTS);

tlschema("companions");

require_once("lib/companion_pages.php");
require_once("lib/superusernav.php");
superusernav();

// Companions (maintenance task 81): the list, the pages and the saves are lib/companion_pages.php's, on lib/editor_pages.php. A GET only displays.
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del', 'take', 'activate', 'deactivate'], '');
	// The list and a new companion's form need no companion; a save without one adds (1.1.2's add form posts id=).
	$id = resurrection_content_id($_GET, 'id', in_array($op, ['', 'add', 'save'], true));
	$subop = \Resurrection\Http\Input::choice($_GET, 'subop', ['', 'module'], '');
	$module = \Resurrection\Http\Input::string($_GET, $subop === '' ? 'open' : 'module');
	if ($subop !== '' && ($id === 0 || !in_array($op, ['', 'edit', 'save'], true))) throw new InvalidArgumentException('Invalid address.');
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the companion editor', RESURRECTION_COMPANION_WAY); }

// A module's settings for a companion had a page of their own: they are lines of the companion's.
if ($subop !== '') resurrection_object_settings_moved('companions', $id, $module, RESURRECTION_COMPANION_WAY);
$editor = new ResurrectionCompanionEditor($module);
match ($op) {
	'activate', 'deactivate' => resurrection_companion_turn($id, $op === 'activate'),
	'del' => resurrection_companion_removed($id),
	'take' => resurrection_companion_taken($id),
	'save' => $editor->save(),
	'add' => $editor->add(),
	'edit' => $editor->open($id),
	default => resurrection_companion_list(),
};
?>
