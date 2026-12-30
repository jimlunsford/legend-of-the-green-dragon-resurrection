<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/admin_authority.php");
require_once("lib/points_page.php");
require_once("lib/superusernav.php");

check_su_access(SU_EDIT_DONATIONS);

tlschema("donation");

// Maintenance task 6: the staff's points page names contributor points, as the Hunter's Lodge does (maintenance task 5);
// 1.1.2 called it "Donator's Page" and its form "Add Donation Points". How points work is unchanged.
superusernav();

$way = ['Back to Contributor Points', 'donators.php'];
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'add1', 'add2'], '');
	$return = resurrection_donation_return(\Resurrection\Http\Input::string($_GET, 'ret'));
	$way[1] = resurrection_points_address('', $return);
	$id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
	if ($id > RESURRECTION_ADMIN_MAX_ID || ($op === 'add2' && $id === 0)) throw new InvalidArgumentException('Invalid account.');
	// The form values: POSTed by the form and the presses after it, or filled in by a link (an account's, a petition's, "Give More").
	$values = array();
	foreach (['name', 'amt', 'reason', 'txnid'] as $key) {
		$value = \Resurrection\Http\Input::string($_POST, $key);
		if ($value == "" && $op !== 'add2') $value = \Resurrection\Http\Input::string($_GET, $key);
		if (!mb_check_encoding($value, 'UTF-8')) throw new InvalidArgumentException('Invalid text.');
		$values[$key] = $value;
	}
} catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'the contributor points page', $way); }

if ($op === 'add2') {
	// 1.1.2 credited on this GET link, with the account ID, points and transaction pasted into SQL.
	// Only the protected form of a row on the page before credits, once.
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the contributor points form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', $way);
	resurrection_require_post();
	addnav('', resurrection_points_address("op=add2&id=$id", $return));
	['reason' => $reason, 'txnid' => $txnid] = $values;
	try {
		resurrection_admin_fields(['amt', 'reason', 'txnid']);
		$points = resurrection_donation_amount($values['amt']);
		if ($points === null) throw new InvalidArgumentException('Invalid points.');
		$row = resurrection_admin_account($id, 'acctid,name,donation,donationspent');
		if ($row === null) throw new OutOfBoundsException('Account not found.');
		// A transaction credit settles exactly one unprocessed payment log row.
		$payment = $txnid > "" ? resurrection_donation_payment($txnid) : null;
		if ($txnid > "" && $payment === null) {
			$known = db_query('SELECT payid FROM ' . db_prefix('paylog') . ' WHERE txnid=?', true, [$txnid]);
			if ($known === []) resurrection_refuse_page(404, 'Transaction not found.', 'Not Now', "That transaction isn't here. Nothing was changed.", $way);
			throw new DomainException('Transaction already processed.');
		}
		// Removing more points than the account holds, or adding past the column's limit, writes nothing.
		if ($txnid == "" && !resurrection_donation_balance_fits($row, $points)) {
			resurrection_refuse_page(400, 'Points out of range.', 'Not Now', $points < 0 ? "They don't have that many points now. Nothing was changed." : "They can't hold that many points. Nothing was changed.", $way);
		}
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the contributor points page', $way); }
	try { \Resurrection\Security\ActionToken::consume($_SESSION, 'donation-add-' . $id, resurrection_donation_context($row, $points, $reason, $txnid, $payment), $_POST['action_token'] ?? null); }
	catch (DomainException $error) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
	try { $credit = resurrection_donation_credit($row, $points, $reason, $txnid, $payment); }
	catch (Throwable $error) { resurrection_admin_failure($error, 'the contributor points page', $way); }
	resurrection_done_note_keep(resurrection_points_said(trim((string)full_sanitize((string)$credit['name'])), $credit['points'], $credit['balance']));
	resurrection_done_go($way[1]);
}

// With a page to go back to, 1.1.2's confirmation links left the transaction out.
if ($return !== '') $values['txnid'] = '';
$wrong = array();
if ($op === 'add1' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
	$points = resurrection_donation_amount(trim($values['amt']));
	if ($points === null) $wrong['amt'] = 'Use a whole number other than 0, from -9999999 to 9999999, with no commas.';
	$payment = $values['txnid'] > "" ? resurrection_donation_payment($values['txnid']) : null;
	if ($values['txnid'] > "" && $payment === null) $wrong['txnid'] = 'That transaction is unknown or has already been processed.';
	$rows = trim($values['name']) === '' ? [] : resurrection_donation_search(trim($values['name']));
	if ($rows === []) $wrong = ['name' => trim($values['name']) === '' ? 'Say who it is.' : 'Nobody has that name.'] + $wrong;
	if ($wrong === []) {
		resurrection_points_matches($rows, $points, $values, $payment, $return);
		page_footer();
	}
	// The form again with what was typed, and why. A later sign-in goes by the page's own address.
	http_response_code(400);
	header('Cache-Control: no-store');
	addnav('', $way[1]);
	$session['user']['restorepage'] = $REQUEST_URI = $way[1];
}
resurrection_points_form($values, $return, $wrong);
page_footer();
?>
