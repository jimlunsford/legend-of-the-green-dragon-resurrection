<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/CommentSnapshot.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/moderation_list.php");
require_once("lib/admin_authority.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

tlschema("moderate");

addcommentary();

$op = httpget("op");
// The record asks for its own flag and no other (maintenance task 89); everything else here for the moderation flag.
check_su_access($op=="audit" ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);

require_once("lib/superusernav.php");
superusernav();

if ($op=="audit"){
	// The moderation record (maintenance task 76; until then "Moderation audit", an admin table).
	$refuse = static function (string $plain, string $said): never {
		resurrection_refuse_page(400, $plain, 'Not Now', $said, ['Back to the Record', 'moderate.php?op=audit']);
	};
	try { $moderator = \Resurrection\Http\Input::integer($_GET, 'moderator', 0, 0); }
	catch (InvalidArgumentException $error) { $refuse('Invalid moderator.', "That isn't a record this page has. Nothing was changed."); }
	$address = 'moderate.php?op=audit' . ($moderator > 0 ? '&moderator=' . $moderator : '');
	if (httpget("subop")=="undelete") {
		resurrection_require_post();
		try { $ids = resurrection_comment_ids($_POST['mod'] ?? []); }
		catch (InvalidArgumentException $error) { $refuse('Invalid moderation request.', "That form holds something this page does not take. Nothing was put back."); }
		addnav("", "moderate.php?op=audit&subop=undelete" . ($moderator > 0 ? '&moderator=' . $moderator : ''));
		resurrection_done_note_keep($ids === [] ? (string)translate_inline("Nothing was ticked, so nothing was put back.")
			: resurrection_moderation_returned(resurrection_restore_comments($session, $_SESSION, 'POST', $ids, $_POST['csrf_token'] ?? null)));
		resurrection_done_go($address);
	}
	$moderators = [];
	$result = db_query("SELECT DISTINCT acctid, name FROM ".db_prefix("accounts").
		" INNER JOIN ".db_prefix("moderatedcomments").
		" ON acctid=moderator ORDER BY name");
	while ($row = db_fetch_assoc($result)) $moderators[] = $row;
	$options = resurrection_moderation_records($moderators);
	// "Show": the address it stands for, when it is one of the choices.
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['show'])) {
		if (!is_string($_POST['show']) || !resurrection_moderation_chooses($options, $_POST['show'])) $refuse('Invalid moderator.', "That isn't a record this page has. Nothing was changed.");
		resurrection_done_go($_POST['show']);
	}
	$limit = "75";
	$where = "1=1 ";
	if ($moderator > 0) $where.='AND moderator=? ';
	$sql = "SELECT name, ".db_prefix("moderatedcomments").
		".* FROM ".db_prefix("moderatedcomments")." LEFT JOIN ".
		db_prefix("accounts").
		" ON acctid=moderator WHERE $where ORDER BY moddate DESC, modid DESC LIMIT $limit";
	$rows = [];
	$result = db_query($sql, true, $moderator > 0 ? [$moderator] : []);
	while ($row = db_fetch_assoc($result)) $rows[] = $row;
	// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
	page_header("Moderation Record");
	resurrection_moderation_record($options, $address, $rows, $moderator);
	page_footer();
}

// The clan halls this staff member moderates: every one with the flag, else an officer's own while the setting is on.
$halls = [];
if ($session['user']['superuser'] & SU_MODERATE_CLANS){
	$result = db_query("SELECT clanid,clanname,clanshort FROM " . db_prefix("clans") . " ORDER BY clanid");
	while ($row=db_fetch_assoc($result)) $halls[] = $row;
} elseif (getsetting("officermoderate", 0)) {
	// the CLAN_OFFICER requirement was chosen so that moderators couldn't
	// just get accepted as a member to any random clan and then proceed to
	// wreak havoc.
	// although this isn't really a big deal on most servers, the choice was
	// made so that staff won't have to have another issue to take into
	// consideration when choosing moderators.  the issue is moot in most
	// cases, as players that are trusted with moderator powers are also
	// often trusted with at least the rank of officer in their respective
	// clans.
	if (($session['user']['clanid'] != 0) &&
			($session['user']['clanrank'] >= CLAN_OFFICER)) {
		$sql = "SELECT clanid,clanname,clanshort FROM " . db_prefix("clans") . " WHERE clanid='" . $session['user']['clanid'] . "'";
		$result = db_query($sql);
		if ($row=db_fetch_assoc($result)) $halls[] = $row;
	}
}
$places = resurrection_moderation_places($halls);

// The place, from the choice (a POST, which answers with its address) or from the address. The page shows one it offers this
// staff member, and no other.
$choosing = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['area']);
try {
	$area = \Resurrection\Http\Input::string($choosing ? $_POST : $_GET, 'area');
	$page = \Resurrection\Http\Input::integer($_GET, 'comscroll');
	if ($area !== '' && !preg_match(RESURRECTION_MODERATION_AREA, $area)) throw new InvalidArgumentException('Invalid section.');
} catch (InvalidArgumentException $error) {
	resurrection_refuse_page(400, 'Invalid section.', 'Not Now', "That isn't a place this page can show. Nothing was changed.", ['Back to Moderation', 'moderate.php']);
}
if (!resurrection_moderation_offers($places, $area)) resurrection_comment_refuse_place(['Back to Moderation', 'moderate.php']);
if ($choosing) resurrection_done_go(resurrection_moderation_address($area));

$refused = null;
if ($op=="commentdelete"){
	resurrection_require_post();
	$address = resurrection_moderation_address($area, $page);
	$way = ['Back to Moderation', $address];
	try {
		$ids = resurrection_comment_ids($_POST['comment'] ?? []);
		$from = \Resurrection\Http\Input::integer($_POST, 'from', 0, 1);
		$reason = null;
		if (!empty($_POST['delnban'])) {
			check_su_access(SU_EDIT_USERS);
			// Maintenance task 15: Jim's default reason (2026-12-03), the same as the form's (lib/moderation_list.php).
			$reason = \Resurrection\Http\Input::string($_POST, 'reason', RESURRECTION_QUICK_BAN_REASON);
			if (!mb_check_encoding($reason, 'UTF-8')) throw new InvalidArgumentException('Invalid reason.');
		}
	} catch (InvalidArgumentException $error) {
		$many = is_array($_POST['comment'] ?? null) && count($_POST['comment']) > 100;
		resurrection_refuse_page(400, 'Invalid moderation request.', 'Not Now', $many ? 'That is more than 100 lines at once. Nothing was deleted.'
			: 'That form holds something this page does not take. Nothing was deleted.', $way);
	}
	addnav("", "moderate.php?op=commentdelete&area=$area&comscroll=$page");
	if ($ids === []) {
		resurrection_done_note_keep((string)translate_inline("Nothing was ticked, so nothing was deleted."));
		resurrection_done_go($address);
	}
	// Maintenance task 16: a reason box emptied is refused, as Add a ban refuses a blank reason: nothing is deleted,
	// nobody is banned, and the page says why, with the lines still ticked.
	$wrong = $reason === null ? '' : (trim($reason) === '' ? "Write a reason. A ban needs one." : (strlen($reason) > 255 ? "Too long. Use fewer letters." : ''));
	if ($wrong === '') {
		try { $done = resurrection_moderate_comments($session, $ids, $reason, static fn (string $section): bool => resurrection_moderation_shows($places, $section)); }
		catch (ResurrectionCommentNotTheirs) { resurrection_comment_refuse_place($way); }
		catch (Throwable $error) { resurrection_admin_failure($error, 'the moderation page', $way); }
		resurrection_done_note_keep(resurrection_moderation_deleted($done, $reason !== null));
		resurrection_done_go($address);
	}
	http_response_code(400);
	header('Cache-Control: no-store');
	$refused = ['ticked' => $ids, 'from' => $from > 0 ? $from : null, 'reason' => (string)$reason, 'wrong' => (string)translate_inline($wrong)];
	// The page is the list again: its forms and a later sign-in go by its own address, not the refused one's.
	$session['user']['restorepage'] = $REQUEST_URI = $address;
}

// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Moderation");
resurrection_moderation_page($places, $area, $page, $refused);
page_footer();
?>
