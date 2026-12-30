<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// addnews ready
// translator ready
// mail ready
require_once("lib/taunt.php");
require_once("lib/e_rand.php");
require_once("lib/pageparts.php");
require_once("lib/output.php");
require_once("lib/battle_view.php");

/**
 * A win over $enemies: what it brings, and its words. Maintenance task 53: they are the answer (lib/what_happened.php), a
 * heading for each foe with its own last words under it, every other line in its order, then what the win brought, large:
 * the gold, the fight's experience in total and a gem, which 1.1.2 said in a line each. It is the fight's result on a page
 * with a battle screen, and a box of its own on any other.
 */
function forestvictory($enemies,$denyflawless=false){
	global $session, $options;
	resurrection_outcome_begin();
	$gains = array();
	$diddamage = false;
	$creaturelevel = 0;
	$gold = 0;
	$exp = 0;
	$expbonus = 0;
	$count = 0;
	$totalbackup = 0;
	foreach ($enemies as $index=>$badguy) {
		if (getsetting("dropmingold",0)){
			$badguy['creaturegold']= e_rand(round($badguy['creaturegold']/4), round(3*$badguy['creaturegold']/4));
		}else{
			$badguy['creaturegold']=e_rand(0,$badguy['creaturegold']);
		}
		$gold += $badguy['creaturegold'];
		tlschema("battle");
		// Its own last words, or none: 1.1.2 repeated the foe before's for a foe that has none.
		$msg = isset($badguy['creaturelose']) ? translate_inline($badguy['creaturelose']) : "";
		tlschema();
		resurrection_outcome_heading(sprintf_translate("You Have Slain %s!",$badguy['creaturename']));
		if ($msg != "") output_notl("`b`&%s`0`b`n",$msg);
		$count++;
		// If any creature did damage, we have no flawless fight. Easy as that.
		if ($badguy['diddamage'] == 1) {
			$diddamage = true;
		}
		$creaturelevel = max($creaturelevel, $badguy['creaturelevel']);
		if (!$denyflawless && isset($badguy['denyflawless']) && $badguy['denyflawless']>"") {
			$denyflawless = $badguy['denyflawless'];
		}
		$expbonus += round(($badguy['creatureexp'] * (1 + .25 * ($badguy['creaturelevel']-$session['user']['level']))) - $badguy['creatureexp'],0);
	}
	$multibonus = $count>1?1:0;
	$expbonus += $session['user']['dragonkills'] * $session['user']['level'] * $multibonus;
	$totalexp = 0;
	foreach ($options['experience'] as $index=>$experience) {
		$totalexp += $experience;
	}
	// We now have the total experience which should have been gained during the fight.
	// Now we will calculate the average exp per enemy.
	$exp = round($totalexp / $count);
	$gold = e_rand(round($gold/$count),round($gold/$count)*round(($count+1)*pow(1.2, $count-1),0));
	$expbonus = round ($expbonus/$count,0);

	if ($gold) {
		$gains[] = array("gold","+".number_format($gold),translate_inline("gold"));
		debuglog("received gold for slaying a monster.",false,false,"forestwin",$badguy['creaturegold']);
	}
	// No gem hunters allowed!
	$args = modulehook("alter-gemchance", array("chance"=>getsetting("forestgemchance", 25)));
	$gemchances = $args['chance'];
	$foundgem = false;
	if ($session['user']['level'] < 15 && e_rand(1,$gemchances) == 1) {
		$foundgem = true;
		output("`&You find A GEM!`n`#");
		// The aqua it opens was for 1.1.2's line about the experience, which stood here until maintenance task 53: it ends.
		output_notl("`0");
		$session['user']['gems']++;
		debuglog("found gem when slaying a monster.",false,false,"forestwingem",1);
	}
	if (getsetting("instantexp",false) == true) {
		$expgained = 0;
		foreach ($options['experiencegained'] as $index=>$experience) {
			$expgained += $experience;
		}

		$diff = $expgained - $exp;
		$expbonus += $diff;
		if (floor($exp + $expbonus) < 0) {
			$expbonus = -$exp+1;
		}
		if ($expbonus>0){
			$expbonus = round($expbonus * pow(1+(getsetting("addexp", 5)/100), $count-1),0);
			resurrection_battle_say("`#***Because of the difficult nature of this fight, you are awarded an additional `^%s`# experience! `n",$expbonus);
		} elseif ($expbonus<0){
			resurrection_battle_say("`#***Because of the simplistic nature of this fight, you are penalized `^%s`# experience! `n",abs($expbonus));
		}
		$session['user']['experience']+=$expbonus;
		// Each foe's part was paid as it fell; with the rest, what the fight changed the account by.
		$total = $expgained+$expbonus;
	} else {
		if (floor($exp + $expbonus) < 0) {
			$expbonus = -$exp+1;
		}
		if ($expbonus>0){
			$expbonus = round($expbonus * pow(1+(getsetting("addexp", 5)/100), $count-1),0);
			resurrection_battle_say("`#***Because of the difficult nature of this fight, you are awarded an additional `^%s`# experience! `n(%s + %s = %s) ",$expbonus,$exp,abs($expbonus),$exp+$expbonus);
		} elseif ($expbonus<0){
			resurrection_battle_say("`#***Because of the simplistic nature of this fight, you are penalized `^%s`# experience! `n(%s - %s = %s) ",abs($expbonus),$exp,abs($expbonus),$exp+$expbonus);
		}
		// The sum ends its line, as "You receive ... total experience!" after it did.
		if ($expbonus!=0) output_notl("`n`0");
		$session['user']['experience']+=($exp+$expbonus);
		$total = $exp+$expbonus;
	}
	$gains[] = array("experience","+".number_format($total),translate_inline("experience"));
	if ($foundgem) $gains[] = array("gems","+1",translate_inline("gem"));
	$session['user']['gold']+=$gold;
	// Increase the level for each enemy by one half, so flawless fights can be achieved for
	// fighting multiple low-level critters
	if (!$creaturelevel)
		$creaturelevel = $badguy['creaturelevel'];
	else
		$creaturelevel+=(0.5*($count-1));

	if (!$diddamage) {
		output("`c`b`&~~ Flawless Fight! ~~`0`b`c");
		if ($denyflawless){
			resurrection_battle_say("`c`\$%s`0`c", translate_inline($denyflawless));
		}elseif ($session['user']['level']<=$creaturelevel){
			// Maintenance task 27 (docs/CHANGES-FROM-1.1.2.md; Jim, 2026-12-19): once this fight's experience has
			// brought the player to what the master needs to be challenged, below level 15 (the test of
			// resurrection_levelready_html(), lib/pageparts.php, but for the day's challenge: that line goes once it is
			// spent, since maintenance task 84, and this rule holds all the same), a flawless win gives no extra turn. A
			// character keeps its dragon point stats after a Dragon kill, so at level 1 it won nearly every fight without
			// a scratch, and the turn back made its forest fights unlimited.
			require_once __DIR__ . '/experience.php';
			$level = (int)$session['user']['level'];
			if ($level >= 1 && $level < 15 && (float)$session['user']['experience'] >= (float)exp_for_next_level($level, (int)$session['user']['dragonkills'])) {
				resurrection_battle_say("`c`b`\$Your master is waiting. A flawless fight yields no extra turn until you have trained.`0`b`c`n");
			}else{
				resurrection_battle_say("`c`b`\$You receive an extra turn!`0`b`c`n");
				$session['user']['turns']++;
			}
		}else{
			resurrection_battle_say("`c`\$A more difficult fight would have yielded an extra turn.`0`c`n");
		}
	}
	if ($session['user']['hitpoints'] <= 0) {
		output("With your dying breath you spy a small stand of mushrooms off to the side.");
		output("You recognize them as some of the ones that the healer had drying in the hut and taking a chance, cram a handful into your mouth.");
		output("Even raw they have some restorative properties.`n");
		$session['user']['hitpoints'] = 1;
	}
	resurrection_outcome_end($gains,false);
}

/**
 * A loss against $enemies: what it takes, and its words. Maintenance task 53: they are the answer in the damage color,
 * headed by the foe that struck the last blow, with the gold and the experience it took, large, and when the player fights
 * again; then the two ways on, the Land of the Shades and the news, in the page itself. $finishpage ends the page here.
 */
function forestdefeat($enemies,$where="in the forest",$finishpage=true){
	global $session;
	$percent=getsetting('forestexploss',10);
	resurrection_outcome_begin();
	$names = array();
	$said = array();
	$killer = false;
	foreach ($enemies as $index=>$badguy) {
		$names[] = $badguy['creaturename'];
		if (isset($badguy['killedplayer']) && $badguy['killedplayer'] == true) $killer = $badguy;
		if (isset($badguy['creaturewin']) && $badguy['creaturewin'] > "") $said[] = translate_inline($badguy['creaturewin'],"battle");
	}
	if($killer) $badguy = $killer;
	elseif(!isset($badguy['creaturename'])) $badguy = $enemies[0];
	resurrection_outcome_heading(sprintf_translate("You Have Been Slain by %s",$badguy['creaturename']));
	foreach ($said as $msg) output_notl("`b`&%s`0`b`n",$msg);
	if (count($names) > 1) $lastname = array_pop($names);
	$enemystring = join(", ", $names);
	$and = translate_inline("and");
	if (isset($lastname) && $lastname > "") $enemystring = "$enemystring $and $lastname";
	// The taunt reads its foe from the global, which the fight left at the last of the list: here it is the foe the page and
	// the news name (maintenance task 84), and the global is given back as it was.
	$kept = array_key_exists('badguy', $GLOBALS) ? array($GLOBALS['badguy']) : array();
	$GLOBALS['badguy'] = $badguy;
	try {
		$taunt = select_taunt_array();
	} finally {
		if ($kept) $GLOBALS['badguy'] = $kept[0];
		else unset($GLOBALS['badguy']);
	}
	if (is_array($where)) {
		$where=sprintf_translate($where);
	} else {
		$where=translate_inline($where);
	}
	addnews("`%%s`5 has been slain %s by %s.`n%s",$session['user']['name'],$where,$badguy['creaturename'],$taunt);
	$session['user']['alive']=false;
	debuglog("lost gold when they were slain $where",false,false,"forestlose",-$session['user']['gold']);
	$losses = array();
	if ($session['user']['gold'] > 0) $losses[] = array("gold","\u{2212}".number_format($session['user']['gold']),translate_inline("gold"));
	$session['user']['gold']=0;
	$session['user']['hitpoints']=0;
	$experience = $session['user']['experience'];
	$session['user']['experience']=round($session['user']['experience']*(1-($percent/100)),0);
	if ($experience > $session['user']['experience']) $losses[] = array("experience","\u{2212}".number_format($experience-$session['user']['experience']),translate_inline("experience"));
	resurrection_battle_say("`4All gold on hand has been lost!`n");
	resurrection_battle_say("`4%s %% of experience has been lost!`b`n",$percent);
	resurrection_battle_say("You may begin fighting again tomorrow.");
	// The time the page's footer shows (resurrection_newday_text()).
	resurrection_battle_say("That's in %sh %sm.",...resurrection_newday_left());
	resurrection_outcome_end($losses,true);
	resurrection_battle_next(resurrection_next_links(array(
		array("shades.php","L",translate_inline("Go to the Land of the Shades"),translate_inline("Earn favor while you wait")),
		array("news.php","D",translate_inline("Daily News"),""),
	)));
	if ($finishpage) page_footer();
}

function buffbadguy($badguy){
	global $session;
	static $dk = false;	// This will save us a lot of trouble when going through
						// this function more than once...
	if ($dk === false) {
		//make badguys get harder as you advance in dragon kills.
		$dk = 0;
		while(list($key, $val)=resurrection_array_next($session['user']['dragonpoints'])) {
			if ($val=="at" || $val=="de") $dk++;
		}
		$dk += (int)(($session['user']['maxhitpoints']-($session['user']['level']*10))/5);
		// How many of the dk points should actually be used.
		// We want to add .05 for every 100 dragonkills.
		$add = ($session['user']['dragonkills']/100)*.05;
		$dk = round($dk * (.25 + $add));
	}

	$expflux = round($badguy['creatureexp']/10,0);
	$expflux = e_rand(-$expflux,$expflux);
	$badguy['creatureexp']+=$expflux;

	$atkflux = e_rand(0, $dk);
	$defflux = e_rand(0, ($dk-$atkflux));

	$hpflux = ($dk - ($atkflux+$defflux)) * 5;
	$badguy['creatureattack']+=$atkflux;
	$badguy['creaturedefense']+=$defflux;
	$badguy['creaturehealth']+=$hpflux;

	if (getsetting("disablebonuses", 1)) {
		$bonus = 1 + .03*($atkflux+$defflux) + .001*$hpflux;
		$badguy['creaturegold'] = round($badguy['creaturegold']*$bonus, 0);
		$badguy['creatureexp'] = round($badguy['creatureexp']*$bonus, 0);
	}

	$badguy = modulehook("creatureencounter",$badguy);
	debug("DEBUG: $dk modification points total.");
	debug("DEBUG: +$atkflux allocated to attack.");
	debug("DEBUG: +$defflux allocated to defense.");
	debug("DEBUG: +".($hpflux/5)."*5 to hitpoints.");
	return modulehook("buffbadguy",$badguy);
}
?>
