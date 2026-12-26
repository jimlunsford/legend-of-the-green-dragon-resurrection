<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/pvpwarning.php");
require_once("lib/sanitize.php");
require_once("lib/pvplist.php");
require_once("lib/http.php");
require_once("lib/buffs.php");
require_once("lib/events.php");
require_once("lib/villagenav.php");
require_once("lib/inn_view.php");

tlschema("inn");

addcommentary();
$iname = getsetting("innname", LOCATION_INN);
$vname = getsetting("villagename", LOCATION_FIELDS);
$barkeep = getsetting('barkeep','`tCedrik');

$op = httpget('op');
require_once("lib/inn_economy.php");
try {
	$act = $op == "bartender" ? \Resurrection\Http\Input::choice($_GET, 'act', ['', 'bribe', 'listupstairs', 'colors', 'specialty'], '') : '';
} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid inn request.'); }
// A bribe's or a specialty's form sent again gets the page its first press gave (maintenance task 61), before anything of
// this request is read or forgotten: the answer the first press unlocked stays with the session as it left it. So does the
// flight from the Dragon (maintenance task 63), one press from her cave.
if (($act === 'bribe' || $act === 'specialty' || $op === 'fleedragon') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_fight_form_again();
// A bribe answers only the services offered on that answer; leaving them forfeits it.
if (!in_array($act, ['listupstairs', 'specialty'], true)) unset($_SESSION['inn_bribe']);
$fled = false;
if ($op == "fleedragon") {
	// Only the Dragon encounter the Forest displayed may be fled, once; GET shows the choice.
	// Its GET begins a due new day first, as 1.1.2's inn.php called checkday() before every op (Phase 6 task 26, the
	// sweep after R12). The new day ends the encounter, so the Continue back here finds no Dragon: that refusal keeps
	// its status and message, in the game's frame, with the way into the inn (the Shades for the dead); a POST too since
	// Phase 6 task 27 (no dead ends).
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') resurrection_checkday_on_rollover();
	if (!resurrection_inn_flee_offered()) resurrection_inn_refuse(409, 'There is no dragon to run from.');
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		try {
			resurrection_inn_fields();
			resurrection_inn_flee_consume();
			resurrection_player_mutation(function () use ($vname) {
				global $session;
				if (!resurrection_inn_flee_offered()) throw new DomainException('No dragon encounter.');
				// Correctly reset the location if they fleeing the dragon
				$session['user']['location'] = $vname;
				if ($session['user']['charm'] > 0) $session['user']['charm']--;
			});
		} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid inn request.', resurrection_inn_flee_way());
		} catch (DomainException $error) { resurrection_inn_refuse(409, 'There is no dragon to run from.', resurrection_inn_flee_way());
		} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_inn_refuse(500, 'You did not get away. Try again.', resurrection_inn_flee_way()); }
		unset($_SESSION['inn_flee']);
		$fled = true;
	}
}

// The inn's tables (maintenance task 55) are a place of their own: their title, their words in the page's text color, and
// one way out, the inn.
$tables = $op == "converse";
// The barkeep's page and the room have their own names (maintenance task 60); a bribe and what it buys keep the inn's.
$bar = $op == "bartender" && $act == "";
$room = $op == "room";
// A bribe and what it buys have their own names too, and one way out, back to him (maintenance task 61).
$asked = $op == "bartender" && $act != "";
if ($tables) page_header("The Common Room");
elseif ($bar) page_header(array("%s the Barkeep",sanitize($barkeep)));
elseif ($room) page_header("A Room for the Night");
elseif ($asked) page_header(['bribe'=>"Loosen His Tongue", 'listupstairs'=>"Who's Upstairs", 'colors'=>"Colors", 'specialty'=>"Switch Specialty"][$act]);
else page_header(array("%s",sanitize($iname)));
if ($op == "fleedragon" && !$fled) {
	output("Every instinct in your body wants to run, and run quickly, back to the warm inn.");
	resurrection_inn_form("inn.php?op=fleedragon", 'inn-fleedragon', resurrection_inn_flee_context(), resurrection_inn_button(translate_inline("Run away like a baby")));
	addnav("Enter the cave","dragon.php");
	page_footer();
}
$skipinndesc = handle_event("inn");

// The inn's own words stand in the page's text color (maintenance task 60), a bribe and what it buys too (task 61; until
// then in 1.1.2's violet). With no op, httpget() gives false.
$plain = $tables || $bar || $room || $asked || in_array((string)$op, ['', 'strolldown', 'fleedragon'], true);
if (!$skipinndesc) {
	checkday();
	if (!$plain) rawoutput(resurrection_presentation("violet"));
}

$subop = httpget('subop');

$com = httpget('comscroll');
$comment = httppost('insertcommentary');

require_once("lib/partner.php");
$partner = get_partner();
addnav("Other");
// From the barkeep and from a room the way out is the inn, and only the inn (maintenance task 60); from a bribe and what
// it buys, him, and only him (task 61).
if (!$bar && !$room && !$asked) villagenav();
if ($asked) addnav(array("Return to %s`0", $barkeep), "inn.php?op=bartender");
else addnav("I?Return to the Inn","inn.php");

switch ($op) {
	case "": case "strolldown": case "fleedragon":
		require("lib/inn/inn_default.php");
		blocknav("inn.php");
		break;
	case "converse":
		// The talk, then the line that leads to it (until maintenance task 55 it stood first), which a closed talk does not have.
		if (resurrection_talk_place("At the Next Table", "inn", "Add to the conversation?", 20)) {
			rawoutput("<div class='rz-daystory'>");
			output("You stroll over to a table, place your foot up on the bench and listen in on the conversation.");
			rawoutput("</div>");
		}
		blocknav("village.php");
		break;
	case "bartender":
		require("lib/inn/inn_bartender.php");
		break;
	case "room":
		require("lib/inn/inn_room.php");
		break;
}

if (!$skipinndesc && !$plain) rawoutput("</span>");

page_footer();
?>