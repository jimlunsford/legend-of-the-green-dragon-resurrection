<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/names.php");
require_once("lib/lodge_view.php");

tlschema("lodge");

addcommentary();

$op = httpget('op');
if ($op == "") checkday();

$pointsavailable =
	$session['user']['donation']-$session['user']['donationspent'];
$entry = ($session['user']['donation'] > 0) || ($session['user']['superuser'] & SU_EDIT_COMMENTS);
if ($pointsavailable < 0) $pointsavailable = 0; // something weird.

page_header("JCP's Hunter Lodge");
// The guard's door has no menu (maintenance task 66b): "Points" would lead to the page itself, and its own "Invite" button
// invites friends. With no reward there is no button, so the menu keeps "Invite Friends".
$door = ($op=="" || $op=="points") && !$entry;
// Inside, while The Lodge's Book sells there (maintenance task 87), the page has no menu either: its links are in the page.
// With that module off everything here is as it was.
$shelf = $op=="" && $entry && injectmodule('lodgebook', false);
if ($door ? (int)getsetting('refereraward', 25) <= 0 : !$shelf)
	addnav("Invite Friends", "referral.php");
if ($op != "" && $entry)
	addnav("L?Back to the Lodge", "lodge.php");
if (!$door && !$shelf)
	addnav("Points","lodge.php?op=points");
villagenav();


if ($door){
	// The door (maintenance task 66), for a player with no point, at its Points page too.
	resurrection_lodge_door();
}else if ($shelf){
	resurrection_lodge_inside(lodgebook_shelf());
}else if ($op==""){
	output("`b`c`!The Hunter's Lodge`0`c`b");
	output("`7You follow a narrow path away from the stables and come across a rustic Hunter's Lodge.");
	output("A guard stops you at the door and asks to see your membership card.`n`n");

	output("Upon showing it to him, he says, `3\"Very good %s, welcome to the J. C. Petersen Hunting Lodge.", translate_inline($session['user']['sex']?"ma'am":"sir"));
	output("You have earned `^%s`3 points and have `^%s`3 points available to spend,\"`7 and admits you in.`n`n", $session['user']['donation'], $pointsavailable);
	output("You enter a room dominated by a large fireplace at the far end.");
	output("The wood-panelled walls are covered with weapons, shields, and mounted hunting trophies, including the heads of several dragons that seem to move in the flickering light.`n`n");
	output("Many high-backed leather chairs fill the room.");
	output("In the chair closest to the fire sits J. C. Petersen, reading a heavy tome entitled \"Alchemy Today.\"`n`n");
	output("As you approach, a large hunting dog at his feet raises her head and looks at you.");
	output("Sensing that you belong, she lays down and goes back to sleep.`n`n");
	commentdisplay("Nearby some other rugged hunters talk:`n", "hunterlodge","Talk quietly",25);
	addnav("Use Points");
	modulehook("lodge");
}else if ($op=="points"){
	// Maintenance task 5 (Jim's decision J4): 1.1.2 offered 100 contributor points for each dollar donated, asked for
	// donations and named PayPal, though this game takes no payment. Points are granted by the server's staff
	// (donators.php) and earned by referrals; the text says so, with no amount and no payment service.
	resurrection_lodge_member_points((int)$pointsavailable, (int)$session['user']['donation']);
}

page_footer();
?>
