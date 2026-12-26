<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../src/Security/ScalarState.php';
require_once __DIR__ . '/../inn_economy.php';
require_once __DIR__ . '/../inn_view.php';
$config = \Resurrection\Security\ScalarState::read($session['user']['donationconfig']);
$prices = resurrection_inn_room_prices((int)$session['user']['level']);
try {
	$pay = \Resurrection\Http\Input::choice($_GET, 'pay', ['', '1', '2'], '');
} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid room request.'); }
$roomtitle = (string)translate_inline('A Room for the Night');
// The room was not to be had: 1.1.2's "so that's how it is", at the top, over the room.
$answered = false;
if ($pay !== '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'){
	// Room rental, its debit and the logout are one protected, locked player mutation.
	try {
		resurrection_inn_fields();
	} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid room request.'); }
	// A scope of its own for each button, bound to the price it says (maintenance task 60).
	$price = resurrection_inn_room_cost($pay);
	$why = resurrection_inn_room_why($pay, $roomtitle, (string)$barkeep);
	resurrection_shop_consume('inn-room-'.$pay, resurrection_inn_room_bound($pay, $price), $why);
	try {
		$paid = resurrection_player_mutation(function () use ($pay, $iname, $price) {
			global $session;
			$prices = resurrection_inn_room_prices((int)$session['user']['level']);
			if (!$session['user']['boughtroomtoday']) {
				// 1.1.2 skipped the funds check for the bank; each path now checks its own balance.
				$balance = $pay === '2' ? 'goldinbank' : 'gold';
				$cost = $pay === '2' ? $prices['bank'] : $prices['expense'];
				if ($session['user'][$balance] < $cost) return false;
				// The price the button said is the price paid.
				if ((string)$cost !== $price) throw new DomainException('Room repriced.');
				$session['user'][$balance] -= $cost;
				$session['user']['boughtroomtoday'] = 1;
				debuglog("spent $cost gold on an inn room");
			}
			$session['user']['location'] = $iname;
			$session['user']['loggedin'] = 0;
			$session['user']['restorepage'] = "inn.php?op=strolldown";
			// Leaving through the inn ends this login like login.php does.
			$session['user']['authversion'] = (int)$session['user']['authversion'] + 1;
			return true;
		});
	} catch (DomainException $error) { resurrection_inn_refuse(409, 'Your situation changed. Return to the inn and ask again.');
	} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_inn_refuse(500, 'The room was not rented. Return to the inn and ask again.'); }
	if ($paid) {
		resurrection_end_session();
		header('Location: index.php', true, 303);
		exit();
	}
	$answered = true;
}elseif ($pay !== ''){
	// GET only displays: the room, and for a purse or an account that is short, what he says (maintenance task 60).
	$answered = !$session['user']['boughtroomtoday'] &&
		!($pay === '2' ? $session['user']['goldinbank'] >= $prices['bank'] : $session['user']['gold'] >= $prices['expense']);
}
if ($answered) {
	resurrection_shop_answer((string)translate_inline('Not Enough Gold'), resurrection_inn_room_short((string)$barkeep), [], true);
}
resurrection_inn_room_page($prices, (string)$barkeep);
?>
