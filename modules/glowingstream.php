<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//addnews ready
// mail ready
// translator ready
function glowingstream_getmoduleinfo(){
	$info = array(
		"name"=>"Glowing Stream",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
	);
	return $info;
}
debug("glowingstream");
function glowingstream_install(){
	module_addeventhook("forest", "return 100;");
	module_addeventhook("travel", "return 100;");
	return true;
}

function glowingstream_uninstall(){
	return true;
}

function glowingstream_dohook($hookname,$args){
	return $args;
}

function glowingstream_runevent($type,$link)
{
	global $session;
	require_once("lib/event_view.php");
	$session['user']['specialinc']="module:glowingstream";

	$op = httpget('op');
	if ($op=="" || $op=="search"){
		resurrection_event_asks([
			resurrection_dead_line("`#You discover a small stream of faintly glowing water that babbles over round pure white stones."),
			resurrection_dead_line("You can sense a magical power in the water."),
			resurrection_dead_line("Drinking this water may yield untold powers, or it may result in crippling disability."),
			resurrection_dead_line("Do you wish to take a drink?"),
		], [
			['drink', "Drink", "", 'D'],
			['nodrink', "Don't Drink", "", 'O'],
		]);
	}elseif ($op=="drink"){
		$session['user']['specialinc']="";
		$rand = e_rand(1,10);
		$tale = [
			resurrection_dead_line("`#Knowing that the water could yield deadly results, you decide to take your chances."),
			resurrection_dead_line("Kneeling down at the edge of the stream, you take a long hard draught from the cold stream."),
			resurrection_dead_line("You feel a warmth growing out from your chest...`n"),
		];
		switch ($rand){
		case 1:
			$tale[] = resurrection_dead_line("`iIt is followed by a dreadful clammy cold`i.");
			$tale[] = resurrection_dead_line("You stagger and claw at your breast as you feel what you imagine to be the hand of the reaper placing its unbreakable grip on your heart.`n`n");
			$tale[] = resurrection_dead_line("You collapse by the edge of the stream, only just now noticing that the stones you observed before were actually the bleached skulls of other adventurers as unfortunate as you.`n`n");
			$tale[] = resurrection_dead_line("Darkness creeps in around the edges of your vision as you lay staring up through the trees.");
			$tale[] = resurrection_dead_line("Your breath comes shallower and less and less frequently as warm sunshine splashes on your face, in sharp contrast to the void taking residence in your heart.`n`n");
			$session['user']['alive']=false;
			$session['user']['hitpoints']=0;
			addnews("%s encountered strange powers in the forest, and was not seen again.",$session['user']['name']);
			resurrection_event_ends((string)translate_inline("You Have Died"), [
				resurrection_dead_line("`^You have died due to the foul power of the stream.`n"),
				resurrection_dead_line("As the woodland creatures know the danger of this place, none are here to scavenge from your corpse, thus you may keep your gold.`n"),
				resurrection_dead_line("The life lesson learned here balances any experience you would have lost.`n"),
				resurrection_dead_line("You may continue playing again tomorrow."),
				resurrection_event_tomorrow(),
			], true, $tale);
			break;
		case 2:
			$tale[] = resurrection_dead_line("`iIt is followed by a dreadful clammy cold`i.");
			$tale[] = resurrection_dead_line("You stagger and claw at your breast as you feel what you imagine to be the hand of the reaper placing its unbreakable grip on your heart.`n`n");
			$tale[] = resurrection_dead_line("You collapse by the edge of the stream, only just now noticing that the stones you observed before were actually the bleached skulls of other adventurers as unfortunate as you.`n`n");
			$tale[] = resurrection_dead_line("Darkness creeps in around the edges of your vision as you lay staring up through the trees.");
			$tale[] = resurrection_dead_line("Your breath comes shallower and less and less frequently as warm sunshine splashes on your face, in sharp contrast to the void taking residence in your heart.`n`n");
			$tale[] = resurrection_dead_line("As you exhale your last breath, you distantly hear a tiny giggle.");
			$tale[] = resurrection_dead_line("You find the strength to open your eyes, and find yourself staring at a tiny fairy who, flying just above your face is inadvertently sprinkling its fairy dust all over you, granting you the power to crawl once again to your feet.");
			$tale[] = resurrection_dead_line("The lurch to your feet startles the tiny creature, and before you have a chance to thank it, it flits off.`n`n");
			if ($session['user']['turns']>0) $session['user']['turns']--;
			if ($session['user']['hitpoints'] >
					($session['user']['maxhitpoints']*.1))
				$session['user']['hitpoints'] =
					round($session['user']['maxhitpoints']*.1,0);
			if ($session['user']['hitpoints'] < 1)
				$session['user']['hitpoints'] = 1;
			resurrection_event_ends((string)translate_inline("You Narrowly Avoid Death"), [
				resurrection_dead_line("`^You narrowly avoid death, you lose a forest fight, and most of your hitpoints."),
			], true, $tale);
			break;
		case 3:
			$tale[] = resurrection_dead_line("You feel INVIGORATED!`n`n");
			$tale[] = resurrection_dead_line("`^Your hitpoints have been restored to full, and you feel the energy for another turn in the forest.");
			if ($session['user']['hitpoints'] <
					$session['user']['maxhitpoints'])
				$session['user']['hitpoints'] =
					$session['user']['maxhitpoints'];
			$session['user']['turns']++;
			resurrection_event_ends((string)translate_inline("You Feel Invigorated!"), $tale);
			break;
		case 4:
			$tale[] = resurrection_dead_line("You feel PERCEPTIVE!`n`n");
			$tale[] = resurrection_dead_line("You notice something glittering under one of the pebbles that line the stream.`n`n");
			$tale[] = resurrection_dead_line("`^You find a `%GEM`^!");
			$session['user']['gems']++;
			debuglog("found 1 gem by the stream");
			resurrection_event_ends((string)translate_inline("You Feel Perceptive!"), $tale);
			break;
		case 5:
		case 6:
		case 7:
			$tale[] = resurrection_dead_line("You feel ENERGETIC!`n`n");
			$tale[] = resurrection_dead_line("`^You receive an extra forest fight!");
			$session['user']['turns']++;
			resurrection_event_ends((string)translate_inline("You Feel Energetic!"), $tale);
			break;
		default:
			$tale[] = resurrection_dead_line("You feel HEALTHY!`n`n");
			$tale[] = resurrection_dead_line("`^Your hitpoints have been restored to full.");
			if ($session['user']['hitpoints'] <
					$session['user']['maxhitpoints'])
				$session['user']['hitpoints'] =
					$session['user']['maxhitpoints'];
			resurrection_event_ends((string)translate_inline("You Feel Healthy!"), $tale);
		}
	}else{
		$session['user']['specialinc']="";
		resurrection_event_ends((string)translate_inline("You Let It Be"), [
			resurrection_dead_line("`#Fearing the dreadful power in the water, you decide to let it be, and return to the forest.`0"),
		]);
	}
}

function glowingstream_run(){
}
?>
