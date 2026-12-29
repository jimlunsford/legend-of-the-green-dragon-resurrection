<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
// Maintenance task 80: the list, one piece of armor's page and what a save writes are lib/equipment_pages.php's, for this editor and its twin.
require_once("lib/equipment_pages.php");

check_su_access(SU_EDIT_EQUIPMENT);

tlschema("armor");

require_once("lib/superusernav.php");
superusernav();

$set = 0;
$id = 0;
try {
	$set = resurrection_content_level();
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add', 'edit', 'save', 'del'], '');
	if ($op === 'edit' || $op === 'del') $id = resurrection_content_id($_GET, 'id');
	// The choice of a set is posted, and answers with the set's own address.
	if ($op === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_done_go(resurrection_equipment_address('armoreditor.php', resurrection_equipment_set_asked($_POST)));
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the armor editor', resurrection_equipment_way('armor', $set)); }

resurrection_equipment_page('armor', $op, $set, $id);
