<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// addnews ready
// mail ready
// translator ready

require_once("lib/http.php");
require_once __DIR__ . '/src/Security/PreferenceState.php';

require_once("lib/villagenav.php");
require_once("common.php");

tlschema("prefs");
require_once 'lib/accounts.php';
require_once 'lib/charcleanup.php';
require_once 'lib/player_mutation.php';
// Every refusal here answers in the game's frame with the way back to the preferences (Phase 6 task 27, no dead ends).
require_once 'lib/prefs_email.php';
if ($_POST || httpget('op') === 'suicide' || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') { resurrection_require_post(); }
foreach ($_POST as $key => $value) {
    if (!is_string($value)) resurrection_prefs_refuse(400, 'Invalid preference.');
}
// Validate every module namespace before any preference or account write.
// Visibility in showform is not permission to write an arbitrary internal preference.
foreach ($_POST as $field => $value) {
    if (strpos($field, '___') === false) continue;
    $parts = explode('___', $field);
    if (count($parts) !== 2 || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $parts[0]) ||
        !preg_match('/\A(?:user_|check_)[A-Za-z0-9_]+\z/', $parts[1])) {
        resurrection_prefs_refuse(400, 'Invalid preference namespace.');
    }
    [$prefModule, $prefName] = $parts;
    if (!injectmodule($prefModule, false)) resurrection_prefs_refuse(403, 'Preference module unavailable.');
    $prefInfo = get_module_info($prefModule);
    if (!array_key_exists($prefName, $prefInfo['prefs'] ?? [])) {
        resurrection_prefs_refuse(400, 'Unknown user preference.');
    }
    // None of the 28 bundled modules exposes user_/check_ preferences. Keep
    // future modules fail-closed until their value descriptor has a typed parser.
    resurrection_prefs_refuse(400, 'Unsupported user preference descriptor.');
}
// 1.1.2's Skin preference posted here and set the template cookie; the skins and the preference are gone (Phase 5
// task 15). A page rendered before that change posts a form that names no part, which is refused as too old (below).

require_once("lib/sanitize.php");
require_once("lib/prefs_view.php");

$op = httpget('op');

if ($op=="suicide" && getsetting("selfdelete",0)!=0) {
	page_header("Preferences");
	resurrection_page_without_picture();
	addnav(\Resurrection\Ui\WayOut::LEAVE);
	addnav('Preferences', 'prefs.php');
	resurrection_way_out('prefs.php', 'Preferences');
	$userid = (int)$session['user']['acctid'];
	require_once("lib/admin_authority.php");
	// One-use intent bound to this account; the cleanup, the account row and the news line commit together.
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== []) resurrection_prefs_refuse(400, 'Invalid request.');
	resurrection_consume_action('prefs-suicide', resurrection_suicide_context($session['user']));
	// Maintenance task 21: deleting one's own character cannot be undone, so it asks on a page from the server first (1.1.2
	// asked in the browser). The question says what is deleted and what is kept, as docs/HOST-GUIDE.md section 7 ("What
	// deleting a character removes") states it; its answer carries the same intent, issued again. "Keep Playing" returns here.
	resurrection_prefs_ask("prefs.php?op=suicide&userid=$userid");
	try {
		resurrection_admin_mutation(function () use ($userid) {
			global $session;
			resurrection_char_delete($userid, CHAR_DELETE_SUICIDE);
			addnews("`#%s quietly passed from this world.",$session['user']['name']);
		}, $userid);
	} catch (ResurrectionCharacterDeletionVetoed $error) {
		resurrection_prefs_refuse(409, 'Your character was not deleted.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error); resurrection_prefs_refuse(500, 'Nothing was changed. Return to your preferences and try again.');
	}
	invalidatedatacache("charlisthomepage");
	invalidatedatacache("list.php-warsonline");
	resurrection_end_session();
	header('Location: index.php', true, 303);
	exit();
}

checkday();
$languages = resurrection_prefs_languages(getsetting("serverlanguages","en,English,de,Deutsch,fr,Français,dk,Danish,es,Español,it,Italian"));
// The address (Phase 6 task 13c, S11 section 4.2) has forms and ops of its own; every other part names itself. A part that is
// saved ends the request with a redirect, before the page's header, so that nothing but its own fields changes.
$refused = null;
if (in_array($op, ['verifyemail', 'changeemail', 'dismissverify'], true)) $refused = resurrection_prefs_email_op($op);
elseif (($_POST['part'] ?? '') === 'module' && preg_grep('/___/', array_keys($_POST)) !== []) {
	// What a module's part sends, once it has passed the checks above.
	foreach ($_POST as $field => $val) {
		if (strpos($field, '___') === false) continue;
		[$prefModule, $prefName] = explode('___', $field);
		modulehook("notifyuserprefchange", array("name"=>$prefName, "old"=>(string)get_module_pref($prefName, $prefModule), "new"=>$val));
		set_module_pref($prefName, $val, $prefModule);
	}
	resurrection_done_note_keep(translate_inline("Settings Saved"));
	resurrection_prefs_back();
} elseif ($_POST) $refused = resurrection_prefs_save($_POST, $languages);

page_header("Preferences");
resurrection_page_without_picture();
if ($refused !== null) resurrection_prefs_answer($refused['status']);
villagenav();
// What the modules add, with what the player has set of it.
$modules = resurrection_prefs_modules();
$foundmodules = array_values(array_unique(array_column($modules, 'module')));
$mdata = array();
if ($foundmodules!=array()) {
	$sql = "SELECT * FROM " . db_prefix("module_userprefs") . " WHERE modulename IN ('".implode("','",$foundmodules)."') AND (setting LIKE 'user_%' OR setting LIKE 'check_%') AND userid='".$session['user']['acctid']."'";
	$result1 = db_query($sql);
	while($row1 = db_fetch_assoc($result1)) {
		$mdata[$row1['modulename']."___".$row1['setting']] = $row1['value'];
	}
}
resurrection_prefs_page($refused, $languages, $modules, $mdata, (bool)$session['user']['alive'] && getsetting("selfdelete",0)!=0);
page_footer();
