<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
//Author: Lonny Luberts - 3/18/2005
//Heavily modified by JT Traub
require_once("common.php");
// Maintenance task 82: the list, one title's page, what a save writes and "Give" are lib/title_pages.php's.
require_once("lib/title_pages.php");

check_su_access(SU_EDIT_USERS);

tlschema("retitle");

require_once("lib/superusernav.php");
superusernav();

$id = 0;
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'delete', 'reset'], '');
	// A save without an ID, or of ID 0, adds a title, as in 1.1.2.
	if (in_array($op, ['edit', 'save', 'delete'], true)) $id = resurrection_content_id($_GET, 'id', $op === 'save');
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the title editor', RESURRECTION_TITLES_WAY); }

if ($op === 'delete') resurrection_title_delete();
if ($op === 'reset') resurrection_title_give();
if ($op !== '') {
	$editor = new ResurrectionTitleEditor();
	if ($op === 'save') $editor->save();
	if ($op === 'add') $editor->add();
	$editor->open($id);
}
resurrection_title_list();
page_footer();
