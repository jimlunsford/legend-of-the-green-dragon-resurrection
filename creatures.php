<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
// Maintenance task 80: the list, one creature's page and what a save writes are lib/creature_pages.php's.
require_once("lib/creature_pages.php");

check_su_access(SU_EDIT_CREATURES);

tlschema("creatures");

require_once("lib/superusernav.php");
superusernav();

$list = null;
$id = 0;
$copy = 0;
try {
	$list = resurrection_creature_list_asked($_GET);
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'search', 'add', 'edit', 'save', 'del'], '');
	$subop = \Resurrection\Http\Input::choice($_GET, 'subop', ['', 'module'], '');
	$module = \Resurrection\Http\Input::string($_GET, $subop === '' ? 'open' : 'module');
	// 1.1.2's "Creature properties" link on an add form has an empty creatureid: it shows the add form again.
	if ($op === 'edit' || $op === 'del') $id = resurrection_content_id($_GET, 'creatureid', $op === 'edit');
	// The old address of a module's settings for a creature names the creature, and nothing else of the form's.
	if ($subop !== '') {
		$id = resurrection_content_id($_GET, 'creatureid');
		if (!in_array($op, ['', 'edit', 'save'], true) || isset($_GET['objtype']) || isset($_GET['objid'])) throw new InvalidArgumentException('Invalid address.');
	}
	if ($op === 'add' || $op === 'save') $copy = resurrection_content_id($_GET, 'from', true);
	// The find is posted, and answers with the address of what it finds.
	if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $list = resurrection_creature_list_asked($_POST);
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the creature editor', resurrection_creature_way($list)); }

// A module's settings for a creature had a page of their own until maintenance task 94: they are lines of the creature's.
if ($subop !== '') resurrection_object_settings_moved('creatures', $id, $module, resurrection_creature_way($list));

if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_done_go(resurrection_creature_address($list));
if ($op === 'del') resurrection_creature_delete($list);
if ($op !== '' && $op !== 'search') {
	// An address that names no list, 1.1.2's own, goes back to the creature's level.
	$editor = new ResurrectionCreatureEditor(isset($_GET['level']) || $list['q'] !== '' ? $list : null, $copy, $module);
	if ($op === 'save') $editor->save();
	if ($id === 0) $editor->add();
	$editor->open($id);
}
resurrection_creature_list($list);
page_footer();
