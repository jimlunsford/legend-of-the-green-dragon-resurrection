<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready

require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/http.php");
require_once("lib/admin_authority.php");
require_once("lib/petition_pages.php");
require_once("lib/superusernav.php");

tlschema("petition");

check_su_access(SU_EDIT_PETITIONS);
superusernav();

try {
	// op=del stays disabled, as in 1.1.2.
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'view', 'setstat', 'answer'], '');
	$id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
	if ($id > RESURRECTION_PETITION_MAX_ID || ($op !== '' && $id === 0)) throw new InvalidArgumentException('Invalid petition.');
	$requestedPage = \Resurrection\Http\Input::integer($_GET, 'page', 0, 1);
	$viewpageinfo = \Resurrection\Http\Input::integer($_GET, 'viewpageinfo', 0, 0);
	if ($viewpageinfo > 1) throw new InvalidArgumentException('Invalid details flag.');
} catch (InvalidArgumentException $error) {
	resurrection_refuse_page(400, 'Invalid petition request.', 'Not Now', "That isn't an address of the petitions. Nothing was changed.", RESURRECTION_PETITIONS_WAY);
}
$view = resurrection_petition_address($id);

if ($op === 'setstat' || $op === 'answer') {
	// A press on the list comes back to the page of it that it was made on; one on a petition, to the petition.
	$listed = $op === 'setstat' && $requestedPage > 0 ? "viewpetition.php?page=$requestedPage" : '';
	$way = $listed === '' ? ['Back to the Petition', $view] : ['Back to Petitions', $listed];
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the petition forms.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $way);
	resurrection_require_post();
	// A second press of the same form is answered in the game's frame.
	addnav('', "viewpetition.php?op=$op&id=$id" . ($listed === '' ? '' : "&page=$requestedPage"));
	$row = resurrection_petition_row($id);
	if ($row === null) {
		$written = $op === 'answer' && is_string($_POST['body'] ?? null) ? \Resurrection\Security\MailContent::readable($_POST['body']) : '';
		resurrection_petition_gone(trim($written) === '' ? [] : [['Message, not sent:', $written]]);
	}
}

if ($op === 'setstat') {
	try {
		$setstat = \Resurrection\Http\Input::integer($_POST, 'setstat', -1, 0);
		if (!isset(RESURRECTION_PETITION_STATUSES[$setstat])) throw new InvalidArgumentException('Invalid petition status.');
		$changed = resurrection_petition_set_status($id, $setstat, $way);
	} catch (OutOfBoundsException $error) { resurrection_petition_gone();
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the petition', $way); }
	resurrection_done_note_keep(resurrection_petition_said(resurrection_petition_name($row, resurrection_petition_read((string)$row['body'])), $setstat, $changed));
	resurrection_done_go($listed !== '' ? $listed : ($setstat === RESURRECTION_PETITION_CLOSED ? 'viewpetition.php' : $view));
}

if ($op === 'answer') {
	$answered = resurrection_petition_answer($row);
	if (is_string($answered)) {
		resurrection_done_note_keep($answered);
		resurrection_done_go($view);
	}
	http_response_code($answered[0]);
	header('Cache-Control: no-store');
	// The page is the petition's own again: its other forms, its notes' and a later sign-in go by its address, not the refused one's.
	$session['user']['restorepage'] = $REQUEST_URI = $view;
	$_SERVER['REQUEST_URI'] = '/' . $view;
	resurrection_petition_page(resurrection_petition_row($id) ?? $row, false, ['body' => is_string($_POST['body'] ?? null) ? \Resurrection\Security\MailContent::readable($_POST['body']) : '', 'wrong' => $answered[1]]);
	page_footer();
}

addcommentary();

// addcommentary() has already required POST, CSRF and a section this viewer was shown.
if (isset($_POST['insertcommentary']) && trim($_POST['insertcommentary'])!="" && $id > 0 && $_POST['section'] === "pet-$id") {
	/* Update the bug if someone adds comments as well */
	resurrection_petition_touch($id);
}

if ($op === 'view') {
	$row = resurrection_petition_row($id);
	if ($row === null) resurrection_petition_gone();
	resurrection_petition_page($row, $viewpageinfo === 1);
	page_footer();
}

// Historical retention runs on the list view; it is time-driven, bound and idempotent.
try { $expired = resurrection_petition_cleanup(); }
catch (Throwable $error) { $expired = null; }
$place = resurrection_petition_place($requestedPage);
// By the statuses' own order, a status nobody knows first, as NULL sorts; then the oldest.
$sort = "";
$sortparams = array();
foreach (array_keys(RESURRECTION_PETITION_STATUSES) as $pos => $status) {
	$sort .= " WHEN ? THEN ?";
	array_push($sortparams, $status, $pos);
}
$rows = db_query("SELECT " . RESURRECTION_PETITION_COLUMNS . " FROM " . db_prefix("petitions") . " p LEFT JOIN " . db_prefix("accounts") . " a ON a.acctid=p.author LEFT JOIN "
	. db_prefix("accounts") . " c ON c.acctid=p.closeuserid ORDER BY CASE p.status $sort END ASC, p.date ASC, p.petitionid ASC LIMIT ?,?", true,
	array_merge($sortparams, array($place['before'], RESURRECTION_PETITION_PAGE_SIZE)));
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Petitions");
resurrection_petition_list($place, $rows, $expired);
page_footer();
?>
