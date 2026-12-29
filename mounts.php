<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
require_once __DIR__ . '/src/Game/BuffState.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/mount_companion_editor.php");

$op = httpget('op');

if ($op=="xml") {
	// The owner lookup (the list's owner count). 1.1.2 answered it before the editor's SU_EDIT_MOUNTS check, so
	// only forced navigation stood in front of it, and pasted the id into the SQL. It is the editor's own lookup:
	// it needs the editor's flag and a mount ID.
	check_su_access(SU_EDIT_MOUNTS);
	try {
		$id = resurrection_content_id($_GET, 'id');
	} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the mount editor'); }
	header("Content-Type: text/xml");
	$r = db_query("select name from " . db_prefix("accounts") . " where hashorse=?", true, [$id]);
	echo("<xml>");
	while($row = db_fetch_assoc($r)) {
		echo("<name name=\"");
		echo(urlencode(appoencode("`0{$row['name']}")));
		echo("\"/>");
	}
	if (db_num_rows($r) == 0) {
		echo("<name name=\"" . translate_inline("NONE") . "\"/>");
	}
	echo("</xml>");
	exit();
}


check_su_access(SU_EDIT_MOUNTS);

tlschema("mounts");

require_once("lib/mount_pages.php");
require_once("lib/superusernav.php");
superusernav();

// Mounts (maintenance task 81): the list, the pages and the saves are lib/mount_pages.php's, on lib/editor_pages.php. A GET only displays.
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del', 'give', 'activate', 'deactivate'], '');
	// The list and a new mount's form need no mount; a save without one adds (1.1.2's add form posts id=).
	$id = resurrection_content_id($_GET, 'id', in_array($op, ['', 'add', 'save'], true));
	$subop = \Resurrection\Http\Input::choice($_GET, 'subop', ['', 'module'], '');
	$module = \Resurrection\Http\Input::string($_GET, $subop === '' ? 'open' : 'module');
	if ($subop !== '' && ($id === 0 || !in_array($op, ['', 'edit', 'save'], true))) throw new InvalidArgumentException('Invalid address.');
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the mount editor', RESURRECTION_MOUNT_WAY); }

// A module's settings for a mount had a page of their own: they are lines of the mount's.
if ($subop !== '') resurrection_object_settings_moved('mounts', $id, $module, RESURRECTION_MOUNT_WAY);
$editor = new ResurrectionMountEditor($module);
match ($op) {
	'activate', 'deactivate' => resurrection_mount_turn($id, $op === 'activate'),
	'del' => resurrection_mount_removed($id),
	'give' => resurrection_mount_given($id),
	'save' => $editor->save(),
	'add' => $editor->add(),
	'edit' => $editor->open($id),
	default => resurrection_mount_list(),
};
?>
