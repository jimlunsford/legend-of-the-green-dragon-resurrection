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

// Moderation (maintenance task 99; lib/moderation_list.php): Reported, Everything Said (op=said), Players' Pages (op=pages) and the Record (op=audit).
tlschema("moderate");

addcommentary();

$op = httpget("op");
// The record asks for its own flag and no other (maintenance task 89); everything else here for the moderation flag.
check_su_access($op=="audit" ? SU_AUDIT_MODERATION : SU_EDIT_COMMENTS);

require_once("lib/superusernav.php");
superusernav();

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

// What a press of a row names, "line:12", "page:3"; each page of refusals has the way back to the tab it was pressed on.
$pressed = static function (array $kinds, array $way): array {
	resurrection_require_post();
	$what = $_POST['what'] ?? null;
	if (!is_string($what) || preg_match('/\A([a-z]+):([1-9][0-9]{0,9})\z/', $what, $asked) !== 1 || !in_array($asked[1], $kinds, true) || (int)$asked[2] > RESURRECTION_ADMIN_MAX_ID) {
		resurrection_refuse_page(400, 'Invalid moderation request.', 'Not Now', 'That form holds something this page does not take. Nothing was changed.', $way);
	}
	return [$asked[1], (int)$asked[2]];
};
$number = static function (array $source, string $key, array $way): int {
	try { return min(1000000, \Resurrection\Http\Input::integer($source, $key, 1, 1)); }
	catch (InvalidArgumentException $error) { resurrection_refuse_page(400, 'Invalid moderation request.', 'Not Now', "That isn't a page there is here. Nothing was changed.", $way); }
};

if ($op=="audit"){
	// The moderation record (maintenance task 76; until then "Moderation audit", an admin table; a tab since maintenance task 99).
	$refuse = static function (string $plain, string $said): never {
		resurrection_refuse_page(400, $plain, 'Not Now', $said, ['Back to the Record', 'moderate.php?op=audit']);
	};
	try { $moderator = \Resurrection\Http\Input::integer($_GET, 'moderator', 0, 0); }
	catch (InvalidArgumentException $error) { $refuse('Invalid moderator.', "That isn't a record this page has. Nothing was changed."); }
	$address = 'moderate.php?op=audit' . ($moderator > 0 ? '&moderator=' . $moderator : '');
	if (httpget("subop")=="undelete") {
		[$kind, $id] = $pressed(['line', 'page'], ['Back to the Record', $address]);
		addnav("", "moderate.php?op=audit&subop=undelete" . ($moderator > 0 ? '&moderator=' . $moderator : ''));
		try { $done = $kind === 'line' ? resurrection_restore_comment_said($session, $_SESSION, 'POST', $id, $_POST['csrf_token'] ?? null) : resurrection_page_put_back($id); }
		catch (Throwable $error) { resurrection_admin_failure($error, 'the record', ['Back to the Record', $address]); }
		resurrection_done_note_keep(resurrection_moderation_returned($done, $kind === 'page'));
		resurrection_done_go($address);
	}
	$options = resurrection_moderation_records(resurrection_moderation_moderators());
	// "Show": the address it stands for, when it is one of the choices.
	if ($post && isset($_POST['show'])) {
		if (!is_string($_POST['show']) || !resurrection_moderation_chooses($options, $_POST['show'])) $refuse('Invalid moderator.', "That isn't a record this page has. Nothing was changed.");
		resurrection_done_go($_POST['show']);
	}
	page_header("Moderation");
	rawoutput(resurrection_moderation_tabs('audit'));
	resurrection_moderation_record($options, $address, resurrection_moderation_entries($moderator), $moderator);
	page_footer();
}

if ($op=="pages" || $op=="write"){
	// What players put on their own page, the motto, the words and the links together (maintenance task 99; Bios and Mottos and Links until then, bios.php).
	if ($op=="write") {
		$way = ["Back to Players' Pages", 'moderate.php?op=pages'];
		[$part, $player] = $pressed(['motto', 'words'], $way);
		try { $done = resurrection_page_let_write($part, $player); }
		catch (Throwable $error) { resurrection_admin_failure($error, "Players' Pages", $way); }
		resurrection_done_note_keep((string)sprintf_translate($done['result'] === 'already' ? 'They can write there already: nothing stops %s.'
			: ($part === 'motto' ? '%s can write a motto again. A letter tells them so.' : '%s can write words on their page again. A letter tells them so.'), trim((string)full_sanitize($done['name']))));
		resurrection_done_go($way[1]);
	}
	page_header("Moderation");
	rawoutput(resurrection_moderation_tabs('pages'));
	resurrection_moderation_pages();
	page_footer();
}

if ($op=="keep" || $op=="takedown"){
	// A press of a row, of Reported or of Players' Pages, and back to that tab.
	$pages = ($_POST['tab'] ?? '') === 'pages';
	$page = $pages ? 1 : $number($_POST, 'page', ['Back to Moderation', 'moderate.php']);
	$address = $pages ? 'moderate.php?op=pages' : resurrection_moderation_reported_address($page);
	$way = [$pages ? "Back to Players' Pages" : 'Back to Moderation', $address];
	[$kind, $id] = $pressed(['line', 'page'], $way);
	addnav("", "moderate.php?op=$op");
	if ($op=="keep") {
		try { $kept = resurrection_reported_keep($kind, $id); }
		catch (ResurrectionCommentNotTheirs) { resurrection_comment_refuse_place($way); }
		catch (Throwable $error) { resurrection_admin_failure($error, 'Moderation', $way); }
		resurrection_done_note_keep((string)translate_inline($kept ? 'Kept. Its reports are closed.' : "It isn't reported any more. Nothing was changed."));
		resurrection_done_go($address);
	}
	try { $sent = resurrection_take_down_asked($_POST); }
	catch (InvalidArgumentException $error) { resurrection_refuse_page(400, 'Invalid moderation request.', 'Not Now', 'That form holds something this page does not take. Nothing was taken down.', $way); }
	// A form without a reason isn't one of this page's: it is asked for one, as an empty one is.
	if (!$sent['sent']) $sent = ['sent' => true, 'why' => ''] + $sent;
	if ($sent['ban']) check_su_access(SU_EDIT_USERS);
	$wrong = resurrection_take_down_wrong($sent['why']);
	if ($wrong !== '') $sent['wrong']['why'] = $wrong;
	if ($kind === 'page' && $sent['parts'] === []) $sent['wrong']['parts'] = 'Tick what to take down.';
	if ($kind === 'line' && $sent['wrong'] !== []) {
		// A line that isn't this staff member's isn't shown to them, and one that is gone has nothing to ask about.
		$line = resurrection_moderation_line($id);
		if ($line === null) { resurrection_done_note_keep((string)translate_inline('Nothing was taken down: that line was gone already.')); resurrection_done_go($address); }
		if (!resurrection_comment_theirs($session['user'], (string)$line['section'])) resurrection_comment_refuse_place($way);
	}
	if ($sent['wrong'] === []) {
		try {
			if ($kind === 'line') $said = resurrection_moderation_taken(resurrection_moderate_comments($session, [$id], trim($sent['why']), $sent['ban']), $sent['ban']);
			else {
				$done = resurrection_page_take_down($id, $sent['parts'], trim($sent['why']), $sent['seen']);
				$said = trim(translate_inline('Taken down.') . ' ' . ($done['told'] ? sprintf_translate('A letter tells %s why.', trim((string)full_sanitize($done['name']))) : ''));
			}
			resurrection_done_note_keep($said);
			resurrection_done_go($address);
		} catch (ResurrectionCommentNotTheirs) { resurrection_comment_refuse_place($way); }
		catch (ResurrectionPageChanged) {
			// Somebody else on the staff saw to it meanwhile, or nothing is there any more: there is nothing to ask again.
			$gone = resurrection_page_parts(resurrection_pages_stand([$id])[$id]) === [];
			if ($gone || (!$pages && !resurrection_reported_there('page', $id))) {
				resurrection_done_note_keep((string)translate_inline($gone ? 'Nothing was taken down: there is nothing on their page any more.' : "Nothing was taken down: their page isn't reported any more."));
				resurrection_done_go($address);
			}
			$sent['wrong']['parts'] = 'Their page changed since you opened this. Look at it again.';
		}
		catch (Throwable $error) { resurrection_admin_failure($error, 'Moderation', $way); }
	}
	http_response_code(400);
	header('Cache-Control: no-store');
	// The page is the list again: its forms and a later sign-in go by its own address, not the refused one's.
	$session['user']['restorepage'] = $REQUEST_URI = $address;
	page_header("Moderation");
	rawoutput(resurrection_moderation_tabs($pages ? 'pages' : ''));
	$refused = ['what' => $kind . ':' . $id, 'sent' => $sent];
	if ($pages) resurrection_moderation_pages($refused);
	else resurrection_moderation_reported($page, $refused);
	page_footer();
}

if ($op!="said" && $op!="commentdelete" && !isset($_GET['area']) && !isset($_GET['comscroll']) && !($post && isset($_POST['area']))){
	// Reported, the first of the tabs (maintenance task 99).
	page_header("Moderation");
	rawoutput(resurrection_moderation_tabs(''));
	resurrection_moderation_reported($number($_GET, 'page', ['Back to Moderation', 'moderate.php']));
	page_footer();
}

// Everything Said: the clan halls this staff member moderates: every one with the flag, else an officer's own while the setting is on.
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
$choosing = $post && isset($_POST['area']);
try {
	$area = \Resurrection\Http\Input::string($choosing ? $_POST : $_GET, 'area');
	$page = \Resurrection\Http\Input::integer($_GET, 'comscroll');
	if ($area !== '' && !preg_match(RESURRECTION_MODERATION_AREA, $area)) throw new InvalidArgumentException('Invalid section.');
} catch (InvalidArgumentException $error) {
	resurrection_refuse_page(400, 'Invalid section.', 'Not Now', "That isn't a place this page can show. Nothing was changed.", ['Back to Moderation', 'moderate.php?op=said']);
}
if (!resurrection_moderation_offers($places, $area)) resurrection_comment_refuse_place(['Back to Moderation', 'moderate.php?op=said']);
if ($choosing) resurrection_done_go(resurrection_moderation_address($area));
// An address from before maintenance task 99, when this was all of the page: the same place, and the same page of it.
if ($op!="said" && $op!="commentdelete") resurrection_done_go(resurrection_moderation_address($area, $page));

$refused = null;
if ($op=="commentdelete"){
	resurrection_require_post();
	$address = resurrection_moderation_address($area, $page);
	$way = ['Back to Moderation', $address];
	try {
		$ids = resurrection_comment_ids($_POST['comment'] ?? []);
		$from = \Resurrection\Http\Input::integer($_POST, 'from', 0, 1);
		$why = \Resurrection\Http\Input::string($_POST, 'why');
		$ban = !empty($_POST['delnban']);
		if ($ban) check_su_access(SU_EDIT_USERS);
	} catch (InvalidArgumentException $error) {
		$many = is_array($_POST['comment'] ?? null) && count($_POST['comment']) > 100;
		resurrection_refuse_page(400, 'Invalid moderation request.', 'Not Now', $many ? 'That is more than 100 lines at once. Nothing was taken down.'
			: 'That form holds something this page does not take. Nothing was taken down.', $way);
	}
	addnav("", "moderate.php?op=commentdelete&area=$area&comscroll=$page");
	if ($ids === []) {
		resurrection_done_note_keep((string)translate_inline("Nothing was ticked, so nothing was taken down."));
		resurrection_done_go($address);
	}
	// Maintenance task 16: a reason box emptied is refused: nothing is taken down, nobody is banned, and the page says why, with the lines still
	// ticked. Every press asks for a reason since maintenance task 99, and a form from before, which has none for it, is asked for one so too.
	$wrong = resurrection_take_down_wrong($why);
	if ($wrong === '') {
		try { $done = resurrection_moderate_comments($session, $ids, trim($why), $ban, static fn (string $section): bool => resurrection_moderation_shows($places, $section)); }
		catch (ResurrectionCommentNotTheirs) { resurrection_comment_refuse_place($way); }
		catch (Throwable $error) { resurrection_admin_failure($error, 'the moderation page', $way); }
		resurrection_done_note_keep(resurrection_moderation_taken($done, $ban));
		resurrection_done_go($address);
	}
	http_response_code(400);
	header('Cache-Control: no-store');
	$refused = ['ticked' => $ids, 'from' => $from > 0 ? $from : null, 'why' => isset($_POST['why']) ? $why : (string)translate_inline(RESURRECTION_TAKE_DOWN_WHY), 'wrong' => $wrong];
	// The page is the list again: its forms and a later sign-in go by its own address, not the refused one's.
	$session['user']['restorepage'] = $REQUEST_URI = $address;
}

page_header("Moderation");
rawoutput(resurrection_moderation_tabs('said'));
resurrection_moderation_everything($places, $area, $page, $refused);
page_footer();
?>
