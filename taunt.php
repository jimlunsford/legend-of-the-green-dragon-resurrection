<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// mail ready
// translator ready
require_once("common.php");
// Maintenance task 82: the list, one taunt's page and what a save writes are lib/taunt_pages.php's.
require_once("lib/taunt_pages.php");

check_su_access(SU_EDIT_CREATURES);

tlschema("taunt");

require_once("lib/superusernav.php");
superusernav();

$q = '';
$tauntid = 0;
try {
	$q = resurrection_taunt_asked($_GET);
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'search', 'edit', 'save', 'del'], '');
	// An empty tauntid is a new taunt, as in 1.1.2; deleting needs one.
	if ($op === 'edit' || $op === 'save' || $op === 'del') $tauntid = resurrection_content_id($_GET, 'tauntid', $op !== 'del');
	// The find is posted, and answers with the address of what it finds.
	if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $q = resurrection_taunt_asked($_POST);
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the taunt editor', resurrection_taunt_way($q)); }

if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_done_go(resurrection_taunt_address($q));
if ($op === 'del') resurrection_taunt_delete($q);
if ($op === 'edit' || $op === 'save') {
	$editor = new ResurrectionTauntEditor($q);
	if ($op === 'save') $editor->save();
	if ($tauntid === 0) $editor->add();
	$editor->open($tauntid);
}
resurrection_taunt_list($q);
page_footer();
