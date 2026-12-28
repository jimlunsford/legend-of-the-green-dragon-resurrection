<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
//addnews ready
// mail ready
require_once("common.php");
require_once("lib/showform.php");
require_once("lib/datetime.php");
require_once("lib/http.php");
require_once("lib/sanitize.php");
require_once("lib/names.php");
require_once("lib/account_list.php");
require_once("lib/staff_shell.php");
require_once("lib/user_editor.php");
require_once("lib/account_page.php");
require_once("lib/superusernav.php");

tlschema("user");
check_su_access(SU_EDIT_USERS);

$op = httpget('op');
// The ban pages go through this file too. They are what they were before maintenance task 75, a plain refusal of an address too.
$banpage = is_string($op) && resurrection_staff_shell_ban_op($op);
$refuse = static function (string $plain, string $said) use ($banpage): never {
	if ($banpage) { http_response_code(400); exit($plain); }
	resurrection_account_refuse(400, $plain, $said);
};
try { $userid = \Resurrection\Http\Input::integer($_GET, 'userid'); }
catch (InvalidArgumentException $error) { $refuse('Invalid account ID.', "That isn't an account's number."); }
if (in_array($op, ['savemodule', 'special', 'save', 'del', 'saveban', 'delban'], true)) {
    resurrection_require_post();
}

if ($op == "lasthit") {
	// Try and keep user editor and captcha from breaking each other.
	$_POST['i_am_a_hack'] = 'true';
}

// The list's order comes with its form, a POST, or in the address; what is sought too.
$sort = httpget('sort');
if (!$banpage && httppost('sort') !== false) $sort = httppost('sort');
// Only a petition ID is carried into the editor's links; anything else is dropped.
$petition=resurrection_user_editor_petition(httpget("returnpetition"));
$returnpetition="";
if ($petition != "") $returnpetition = "&returnpetition=$petition";

// Maintenance task 15: the list opens on every account, most recently on first (1.1.2 sorted by account ID), in pages.
$order = RESURRECTION_ACCOUNT_LIST_ORDER;
if ($sort !== false && !is_string($sort)) $refuse('Invalid account ordering.', "That isn't an order this list has.");
if ($sort!="") $order = "$sort";
$query = httppost('q');
if ($query === false) $query = httpget('q');
try { $listpage = max(1, \Resurrection\Http\Input::integer($_GET, 'page', 1, 1)); }
// A page number that is not one is refused in the game's frame, with the way back to the list (no dead ends).
catch (InvalidArgumentException $error) { resurrection_refuse_page(400, 'Invalid account page.', 'Accounts', 'Invalid account page.', ['Return to Accounts', 'user.php']); }

$m = httpget("module");
if ($m !== false && $m !== '' && (!is_string($m) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $m))) $refuse('Invalid module.', "That isn't a module's name.");
if ($m) $m = "&module=$m&subop=module";
else $m = "";

// What a save, a press or a deletion on this request said, for the page that answers it.
$done = "";
$modulerefused = "";
$refused = null;

if ($banpage) {
	// Titled as its entry in the staff shell's navigation (maintenance task 13).
	page_header("Bans");
	resurrection_account_back_link();
	superusernav();
	addnav("Bans");
	addnav("Add a ban","user.php?op=setupban");
	addnav("List/Remove bans","user.php?op=removeban");
	resurrection_user_editor_userinfo((int)$userid, (int)$session['user']['superuser']);
	require("lib/user/user_$op.php");
	page_footer();
}

superusernav();
switch ($op) {
	case "lasthit":
		page_header("Accounts");
		require("lib/user/user_lasthit.php");
		break;
	case "edit":
	case "save":
	case "special":
	case "savemodule":
		$userinfo = resurrection_user_editor_userinfo((int)$userid, (int)$session['user']['superuser']);
		if ($op != "edit") require("lib/user/user_$op.php");
		require("lib/user/user_edit.php");
		break;
	case "del":
		require("lib/user/user_del.php");
		// Maintenance task 15: then the list, from its first page (1.1.2 showed the search box alone).
		$query = "";
		$sort = false;
		$order = RESURRECTION_ACCOUNT_LIST_ORDER;
		$listpage = 1;
		require("lib/user/user_.php");
		break;
	case "debuglog":
		require("lib/user/user_debuglog.php");
		break;
	case "repair":
		// Stored state that fails its schema: each failing value and its one fixed repair (lib/stored_state_repair.php).
		require_once("lib/stored_state_repair.php");
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
			$field = httpget('field');
			$done = resurrection_repair_field((int)$userid, is_string($field) ? $field : '', $returnpetition);
		}
		resurrection_repair_page((int)$userid, $returnpetition, $done);
		break;
	case "":
	case "search":
		require("lib/user/user_.php");
		break;
	default:
		// No page of the game's; a module may still print one in the header's or the footer's hook.
		page_header("Accounts");
		resurrection_staff_way_out("user.php", translate_inline("Accounts"));
		break;
}
page_footer();

function show_bitfield($val){
	$out = "";
	$v = 1;
	for ($i=0; $i < 32; $i++){
		$out.= (int)$val & (int)$v?"1":"0";
		$v *= 2;
	}
	return($out);
}
?>
