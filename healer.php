<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
// addnews ready
// translator ready
// mail ready
require_once("common.php");
require_once("lib/forest.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/service_authority.php");
require_once("lib/battle_view.php");

tlschema("healer");

$config = \Resurrection\Security\ScalarState::read($session['user']['donationconfig']);

// The op, the potion size and the return target are checked before anything runs. 1.1.2 offered "Return whence
// you came" to any URL the request named, which issued that URL as an allowed navigation.
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'buy', 'companion'], '');
	$return = resurrection_healer_return();
	$pct = $op == "buy" ? resurrection_healer_percent() : 0;
} catch (InvalidArgumentException $error) { resurrection_service_failure($error, 'the healer'); }
// A potion's or a companion's form sent again gets the page its first press gave: it is charged once (maintenance task 54). One
// with a field no button sends goes on to the checks below, in their order.
if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) === []) resurrection_fight_form_again();
$returnline = $return>""?"&return=$return":"";
// Only a button's protected POST heals, at the server's price; a GET, whatever its op, is the healer's page. The URL's
// compcost is never read.
$posted = resurrection_service_posted();

page_header("Healer's Hut");

// The hook says once what it makes of the healer's prices, for every price on this page.
$cost = resurrection_healer_cost($alterpct);

// What was just done, at the top of the page (maintenance task 54): a potion, a companion's, or too little gold for it.
$answered = $posted && $op != "";
$healed = false;
if ($op=="buy" && $posted) {
	// The potion is sold on the account's own hit points, and its button said so.
	restore_buff_fields();
	$figures = resurrection_healer_figures($pct, resurrection_healer_price($alterpct));
	calculate_buff_fields();
	$context = resurrection_healer_potion_context($pct, $cost, $figures);
	try {
		resurrection_service_fields();
		resurrection_consume_action("healer-buy-$pct", $context, true);
		[$newcost, $diff] = resurrection_player_mutation(fn () => resurrection_healer_potion($pct));
	} catch (Throwable $error) { resurrection_service_failure($error, 'the healer'); }
	$healed = $diff !== null;
	if ($healed) {
		if($newcost){
			$words = translate_inline("With a grimace, you up-end the potion the creature hands you, and despite the foul flavor, you feel a warmth spreading through your veins as your muscles knit back together.")
				." ".translate_inline("Staggering some, you hand it your gold and are ready to be out of here.");
		}else{
			$words = translate_inline("With a grimace, you up-end the potion the creature hands you, and despite the foul flavor, you feel a warmth spreading through your veins.")
				." ".translate_inline("Staggering some you are ready to be out of here.");
		}
		resurrection_answer(translate_inline("You Are Healed"), [$words], [["hitpoints", "+".number_format($diff),
			sprintf_translate("hit points, %s of %s", number_format((int)$session['user']['hitpoints']), number_format((int)$session['user']['maxhitpoints']))]]);
	}
}elseif ($op=="companion"){
	try {
		$name = resurrection_companion_key();
		$newcost = resurrection_companion_heal_cost($companions[$name]);
		if ($newcost === null) throw new DomainException('Nothing to heal.');
		if ($posted) {
			$context = resurrection_service_context('healer-companion', $name, [$newcost]);
			$before = $companions[$name]['hitpoints'];
			resurrection_service_fields();
			resurrection_consume_action(resurrection_healer_companion_scope($name), $context, true);
			$healed = resurrection_player_mutation(fn () => resurrection_companion_heal($name, false)) !== null;
		}
	} catch (Throwable $error) { resurrection_service_failure($error, 'the healer'); }
	if ($healed) {
		$companion = $companions[$name];
		resurrection_answer(sprintf_translate("%s Is Healed", $companion['name']), [
			sprintf_translate("With a grimace, %s`0 up-ends the potion from the creature.", $companion['name']),
			sprintf_translate("Muscles knit back together, cuts close and bruises fade. %s`0 is ready to battle once again!", $companion['name']),
			translate_inline("You hand the creature your gold and are ready to be out of here."),
		], [["hitpoints", "+".number_format($companion['hitpoints'] - $before),
			sprintf_translate("hit points, %s of %s", number_format($companion['hitpoints']), number_format($companion['maxhitpoints']))]]);
	}
}
if ($answered && !$healed) {
	resurrection_answer(translate_inline("Not Enough Gold"), [
		translate_inline("The old creature pierces you with a gaze hard and cruel.")
			." ".translate_inline("Your lightning quick reflexes enable you to dodge the blow from its gnarled staff.")
			." ".translate_inline("Perhaps you should get some more money before you attempt to engage in local commerce."),
		sprintf_translate("You recall that the creature had asked for `b`\$%s`0`b gold.", $newcost),
	], [], true);
}
if ($answered) {
	resurrection_answer_opens();
} else {
	checkday();
}

// What there is to heal. A potion heals the account's own hit points, so what a buff lends the most of them is none of it.
$over = !$answered && $session['user']['hitpoints'] > $session['user']['maxhitpoints'];
if ($over) $session['user']['hitpoints'] = $session['user']['maxhitpoints'];
$playerheal = $session['user']['hitpoints'] < $session['user']['maxhitpoints'];
// After a potion the hook is asked once more, for the new prices.
if ($healed && $playerheal) {
	calculate_buff_fields();
	resurrection_healer_cost($alterpct);
	restore_buff_fields();
}
$offers = [];
if ($playerheal) {
	restore_buff_fields();
	$offers = resurrection_healer_offers($alterpct);
	if (!$answered) calculate_buff_fields();
}
$hurt = resurrection_healer_companions();
$something = $offers !== [] || $hurt !== [];

// What to do next: the potions and the companions, or with nothing to heal the forest's searches, or the village the
// player came from.
if ($something) {
	resurrection_healer_forms($alterpct, $returnline, $offers, $hurt);
}elseif ($return==""){
	// This is the healer's hut: the forest's menu has no link to it here.
	blocknav("healer.php");
	forest(true);
}else{
	resurrection_battle_next(resurrection_next_way());
	villagenav();
}

if (!$answered){
	output("You duck into the small smoke-filled grass hut.");
	output("The pungent aroma makes you cough, attracting the attention of a grizzled old person that does a remarkable job of reminding you of a rock, which probably explains why you didn't notice them until now.");
	output("Couldn't be your failure as a warrior.");
	output("Nope, definitely not.`n`n");
	if ($over){
		output("The old creature glances at you, then in a whirlwind of movement that catches you completely off guard, brings its gnarled staff squarely in contact with the back of your head.");
		output("You gasp as you collapse to the ground.`n`n");
		output("Slowly you open your eyes and realize the beast is emptying the last drops of a clay vial down your throat.`n`n");
		output("\"`6No charge for that potion.`0\" is all it has to say.");
		output("You feel a strong urge to leave as quickly as you can.");
	}elseif($offers !== []){
		output("\"`6See you, I do.  Before you did see me, I think, hmm?`0\" the old thing remarks.");
		output("\"`6Know you, I do; healing you seek.  Willing to heal am I, but only if willing to pay are you.`0\"`n`n");
		output("\"`5Uh, um.  How much?`0\" you ask, ready to be rid of the smelly old thing.`n`n");
		output("The old being thumps your ribs with a gnarly staff.  \"`6For you... `$`b%s`b`6 gold pieces for a complete heal!!`0\" it says as it bends over and pulls a clay vial from behind a pile of skulls sitting in the corner.", $offers[100][0]);
		output("The view of the thing bending over to remove the vial almost does enough mental damage to require a larger potion.");
		output("\"`6I also have some, erm... 'bargain' potions available,`0\" it says as it gestures at a pile of dusty, cracked vials.");
		output("\"`6They'll heal a certain percent of your `idamage`i.`0\"");
	}else{
		output("The old creature grunts as it looks your way. \"`6Need a potion, you do not.  Wonder why you bother me, I do.`0\" says the hideous thing.");
		output("The aroma of its breath makes you wish you hadn't come in here in the first place.  You think you had best leave.");
	}
}
// The healer's own potions are in the page; what a module sells beside them is in the menu.
if ($playerheal) {
	addnav("Potions");
	modulehook('potion');
}
if ($something) {
	tlschema("nav");
	addnav("`bReturn`b");
	if ($return=="") addnav("F?Back to the Forest", "forest.php");
	villagenav();
	tlschema();
}
output_notl("`0");
page_footer();
?>