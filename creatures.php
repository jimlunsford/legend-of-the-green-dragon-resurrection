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

// Creature object preferences are dispatched before the editor, as for mounts: an installed module, its declared
// preferences and typed values (lib/typed_editor.php). 1.1.2 wrote every posted key into the requested module.
if (($_GET['subop'] ?? '') === 'module') {
    require_once 'lib/typed_editor.php';
    try {
        $editorOp=\Resurrection\Http\Input::choice($_GET,'op',['edit','save'],'edit');
        $editorId=\Resurrection\Http\Input::integer($_GET,'creatureid',0,1);
        $editorModule=\Resurrection\Http\Input::string($_GET,'module');
        if (isset($_GET['objtype']) || isset($_GET['objid'])) throw new InvalidArgumentException();
        // In the staff shell, titled as its entry (Maintenance task 13).
        page_header('Creatures');
        require_once 'lib/superusernav.php';
        superusernav();
        resurrection_creature_module_way($editorId);
        resurrection_object_editor('creatures',$editorModule,$editorId,$editorOp==='save');
        page_footer();
    } catch (InvalidArgumentException|DomainException $error) { http_response_code(400); exit('Invalid or stale object preferences.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit('Preferences were not saved.'); }
    exit;
}

tlschema("creatures");

require_once("lib/superusernav.php");
superusernav();

$list = null;
$id = 0;
$copy = 0;
try {
	$list = resurrection_creature_list_asked($_GET);
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'search', 'add', 'edit', 'save', 'del'], '');
	// 1.1.2's "Creature properties" link on an add form has an empty creatureid: it shows the add form again.
	if ($op === 'edit' || $op === 'del') $id = resurrection_content_id($_GET, 'creatureid', $op === 'edit');
	if ($op === 'add' || $op === 'save') $copy = resurrection_content_id($_GET, 'from', true);
	// The find is posted, and answers with the address of what it finds.
	if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $list = resurrection_creature_list_asked($_POST);
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the creature editor', resurrection_creature_way($list)); }

if ($op === 'search' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_done_go(resurrection_creature_address($list));
if ($op === 'del') resurrection_creature_delete($list);
if ($op !== '' && $op !== 'search') {
	// An address that names no list, 1.1.2's own, goes back to the creature's level.
	$editor = new ResurrectionCreatureEditor(isset($_GET['level']) || $list['q'] !== '' ? $list : null, $copy);
	if ($op === 'save') $editor->save();
	if ($id === 0) $editor->add();
	$editor->open($id);
}
resurrection_creature_list($list);
page_footer();
