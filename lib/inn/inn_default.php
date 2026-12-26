<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../inn_view.php';
if ($com=="" && !$comment && $op!="fleedragon") {
	if (module_events("inn", getsetting("innchance", 0)) != 0) {
		if (checknavs()) {
			page_footer();
		} else {
			$skipinndesc = true;
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			$op = "";
			httpset("op", "");
		}
	}
}

addnav("Things to do");
$args = modulehook("blockcommentarea", array("section"=>"inn"));
if (!isset($args['block']) || $args['block'] != 'yes') {
	addnav("Converse with Patrons","inn.php?op=converse");
}
addnav(array("B?Talk to %s`0 the Barkeep",$barkeep),"inn.php?op=bartender");

// Under "Other" while the keys are given out, then last under "Things to Do" (maintenance task 60).
addnav("Other");
addnav("Get a Room (Log Out)","inn.php?op=room");
rawoutput(resurrection_inn_menu());


if (!$skipinndesc) {
	// The story whole, in the page's text color; the lost charm point keeps its color (maintenance task 60).
	$lines = [];
	if ($op=="strolldown"){
		$lines[] = resurrection_shop_words("You stroll down the stairs of the inn, once again ready for adventure!`n");
	} elseif ($op=="fleedragon") {
		$lines[] = resurrection_shop_words("You pelt into the inn as if the Devil himself is at your heels.  Slowly you catch your breath and look around.`n");
		$lines[] = resurrection_shop_words("%s`0 catches your eye and then looks away in disgust at your cowardice!`n`n",[$partner]);
		// The charm point was taken by the protected flee in inn.php.
		$lines[] = [resurrection_shop_words("You `\$lose`0 a charm point.`n`n"), 'kept'];
	} else {
		$lines[] = resurrection_shop_words("You duck into a dim tavern that you know well.");
		$lines[] = resurrection_shop_words("The pungent aroma of pipe tobacco fills the air.`n");
	}

	$lines[] = resurrection_shop_words("You wave to several patrons that you know.");
	if ($session['user']['sex']) {
		$lines[] = resurrection_shop_words("You give a special wave and wink to %s`0 who is tuning his harp by the fire.",[$partner]);
	} else {
		$lines[] = resurrection_shop_words("You give a special wave and wink to %s`0 who is serving drinks to some locals.",[$partner]);
	}
	$lines[] = resurrection_shop_words("%s`0 the innkeep stands behind his counter, chatting with someone.",[$barkeep]);

	$chats = array(
		translate_inline("dragons"),
		translate_inline(getsetting("bard", "`^Seth")),
		translate_inline(getsetting("barmaid", "`%Violet")),
		translate_inline("`#MightyE"),
		translate_inline("fine drinks"),
		$partner,
	);
	$chats = modulehook("innchatter", $chats);
	$talk = $chats[e_rand(0, count($chats)-1)];
	$lines[] = resurrection_shop_words("You can't quite make out what he is saying, but it's something about %s`0.`n`n", [$talk]);
	// The time in bold, as the panel shows a figure.
	$lines[] = resurrection_shop_words("The clock on the mantle reads `6%s`0.`n", ['`b'.getgametime().'`b']);
	$heard = resurrection_village_heard(static function (): void { modulehook("inn-desc", array()); });
	resurrection_inn_story($lines, $heard);
}
modulehook("inn", array());
module_display_events("inn", "inn.php");
?>
