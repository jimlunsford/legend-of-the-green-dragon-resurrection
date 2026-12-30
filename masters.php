<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// Initially written as a module by Chris Vorndran.
// Moved into core by JT Traub

require_once("common.php");
// Maintenance task 80: the list, one master's page and what a save writes are lib/master_pages.php's.
require_once("lib/master_pages.php");

check_su_access(SU_EDIT_CREATURES);

tlschema("masters");

require_once("lib/superusernav.php");
superusernav();

$id = 0;
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'edit', 'save', 'del'], '');
	// id 0 is a new master, as in 1.1.2; deleting needs one.
	if ($op !== '') $id = resurrection_content_id($_GET, 'id', $op !== 'del');
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the masters editor', RESURRECTION_MASTERS_WAY); }

if ($op === 'del') resurrection_master_delete();
if ($op !== '') {
	$editor = new ResurrectionMasterEditor();
	if ($op === 'save') $editor->save();
	if ($id === 0) $editor->add();
	$editor->open($id);
}
resurrection_master_list();
page_footer();
