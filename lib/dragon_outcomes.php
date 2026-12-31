<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/graveyard_view.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/tabledescriptor.php';
// Historical Dragon scaling and reset calculations, called only inside the
// Dragon controller's locked player transaction. No independent HTTP endpoint.
if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'dragon_outcomes.php') {
    http_response_code(404); exit;
}
function resurrection_dragon_create(): void {
    global $session, $badguy;
	$badguy = array(
		"creaturename"=>translate_inline("`@The Green Dragon`0"),
		"creaturelevel"=>18,
		"creatureweapon"=>translate_inline("Great Flaming Maw"),
		"creatureattack"=>45,
		"creaturedefense"=>25,
		"creaturehealth"=>300,
		"diddamage"=>0, 
		"type"=>"dragon");

	//toughen up each consecutive dragon.
	// First, find out how each dragonpoint has been spent and count those
	// used on attack and defense.
	// Coded by JT, based on collaboration with MightyE
	$points = 0;
	restore_buff_fields();
	reset($session['user']['dragonpoints']);
	while(list($key,$val)=resurrection_array_next($session['user']['dragonpoints'])){
		if ($val=="at" || $val == "de") $points++;
	}

	// Now, add points for hitpoint buffs that have been done by the dragon
	// or by potions!
	$points += (int)(($session['user']['maxhitpoints'] - 150)/5);

	$points = round($points*.75,0);

	$atkflux = e_rand(0, $points);
	$defflux = e_rand(0,$points-$atkflux);

	$hpflux = ($points - ($atkflux+$defflux)) * 5;
	debug("DEBUG: $points modification points total.`0`n");
	debug("DEBUG: +$atkflux allocated to attack.`n");
	debug("DEBUG: +$defflux allocated to defense.`n");
	debug("DEBUG: +". ($hpflux/5) . "*5 to hitpoints.`0`n");
	calculate_buff_fields();
	$badguy['creatureattack']+=$atkflux;
	$badguy['creaturedefense']+=$defflux;
	$badguy['creaturehealth']+=$hpflux;

	$badguy = modulehook("buffdragon", $badguy);
	// The battle screen's foe card shows the Dragon's hitpoints against this starting value (Phase 5 task 10).
	$badguy['creaturemaxhealth']=$badguy['creaturehealth'];

	$session['user']['badguy']=createstring($badguy);

}
/**
 * The kill: what it keeps, takes and gives, the titles, the news and the debug log, as 1.1.2 had them, inside the caller's
 * locked transaction. Its words are gathered for the speech page (resurrection_dragon_speech_page(), lib/dragon_view.php;
 * maintenance task 63): the tale in two halves with what the reset's hooks print between them, what dragonkilltext prints,
 * the extras' and charm's lines, what dragonkill prints, and what the kill gave and you keep, read from the account.
 *
 * @return array<string, mixed>
 */
function resurrection_dragon_complete(bool $flawless): array {
    global $session, $companions;
    // What the page printed already stays first.
    $page = resurrection_day_take();
    $before = ['dragonkills'=>(int)$session['user']['dragonkills'], 'charm'=>(int)$session['user']['charm'],
        'gems'=>(int)$session['user']['gems'], 'hashorse'=>(int)$session['user']['hashorse'], 'clanid'=>(int)$session['user']['clanid']];
	$tale = [
		resurrection_dead_line("`2Before you, the great dragon lies immobile, its heavy breathing like acid to your lungs."),
		resurrection_dead_line("You are covered, head to toe, with the foul creature's thick black blood."),
		resurrection_dead_line("The great beast begins to move its mouth.  You spring back, angry at yourself for having been fooled by its ploy of death, and watch for its huge tail to come sweeping your way."),
		resurrection_dead_line("But it does not."),
		resurrection_dead_line("Instead the dragon begins to speak.`n`n"),
		resurrection_dead_line("\"`^Why have you come here mortal?  What have I done to you?`2\" it says with obvious effort."),
		resurrection_dead_line("\"`^Always my kind are sought out to be destroyed.  Why?  Because of stories from distant lands that tell of dragons preying on the weak?  I tell you that these stories come only from misunderstanding of us, and not because we devour your children.`2\""),
		resurrection_dead_line("The beast pauses, breathing heavily before continuing, \"`^I will tell you a secret.  Behind me now are my eggs.  They will hatch, and the young will battle each other.  Only one will survive, but she will be the strongest.  She will quickly grow, and be as powerful as me.`2\""),
		resurrection_dead_line("Breath comes shorter and shallower for the great beast.`n`n"),
		resurrection_dead_line("\"`#Why do you tell me this?  Don't you know that I will destroy your eggs?`2\" you ask.`n`n"),
		resurrection_dead_line("\"`^No, you will not, for I know of one more secret that you do not.`2\"`n`n"),
		resurrection_dead_line("\"`#Pray tell oh mighty beast!`2\"`n`n"),
		resurrection_dead_line("The great beast pauses, gathering the last of its energy.  \"`^Your kind cannot tolerate the blood of my kind.  Even if you survive, you will be a feeble creature, barely able to hold a weapon, your mind blank of all that you have learned.  No, you are no threat to my children, for you are already dead!`2\"`n`n"),
		resurrection_dead_line("Realizing that already the edges of your vision are a little dim, you flee from the cave, bound to reach the healer's hut before it is too late."),
		resurrection_dead_line("Somewhere along the way you lose your weapon, and finally you trip on a stone in a shallow stream, sight now limited to only a small circle that seems to float around your head."),
		resurrection_dead_line("As you lay, staring up through the trees, you think that nearby you can hear the sounds of the village."),
		resurrection_dead_line("Your final thought is that although you defeated the dragon, you reflect on the irony that it defeated you.`n`n"),
		resurrection_dead_line("As your vision winks out, far away in the dragon's lair, an egg shuffles to its side, and a small crack appears in its thick leathery skin."),
	];

	if ($flawless) {
		$tale[] = resurrection_dead_line("`n`nYou fall forward, and remember at the last moment that you at least managed to grab some of the dragon's treasure, so maybe it wasn't all a total loss.");
	}
	strip_all_buffs();
	$sql = "DESCRIBE " . db_prefix("accounts");
	$result = db_query($sql);

	reset($session['user']['dragonpoints']);
	$dkpoints = 0;
	while(list($key,$val)=resurrection_array_next($session['user']['dragonpoints'])){
		if ($val=="hp") $dkpoints+=5;
	}

	restore_buff_fields();
	$hpgain = array(
			'total' => $session['user']['maxhitpoints'],
			'dkpoints' => $dkpoints,
			'extra' => $session['user']['maxhitpoints'] - $dkpoints -
					($session['user']['level']*10),
			'base' => $dkpoints + ($session['user']['level'] * 10),
			);
	$hpgain = modulehook("hprecalc", $hpgain);
	calculate_buff_fields();

	$nochange=array("acctid"=>1
				   ,"name"=>1
				   ,"sex"=>1
				   ,"password"=>1
                   ,"lastnewday"=>1 // Daily authority survives progression resets.
                   ,"authversion"=>1 // Login generation is security state, not a Dragon reset statistic.
				   ,"marriedto"=>1
				   ,"title"=>1
				   ,"login"=>1
				   ,"dragonkills"=>1
				   ,"locked"=>1
				   ,"loggedin"=>1
				   ,"superuser"=>1
				   ,"gems"=>1
				   ,"hashorse"=>1
				   ,"gentime"=>1
				   ,"gentimecount"=>1
				   ,"lastip"=>1
				   ,"uniqueid"=>1
				   ,"dragonpoints"=>1
				   ,"laston"=>1
				   ,"prefs"=>1
				   ,"lastmotd"=>1
				   ,"emailaddress"=>1
				   ,"emailvalidation"=>1
                   ,"emailverified"=>1 // The address the player verified (S11) survives progression resets.
				   ,"gensize"=>1
				   ,"bestdragonage"=>1
				   ,"dragonage"=>1
				   ,"donation"=>1
				   ,"donationspent"=>1
				   ,"donationconfig"=>1
				   ,"bio"=>1
				   ,"charm"=>1
				   ,"banoverride"=>1
				   ,"referer"=>1
				   ,"refererawarded"=>1
				   ,"ctitle"=>1
				   ,"beta"=>1
				   ,"clanid"=>1
				   ,"clanrank"=>1
				   ,"clanjoindate"=>1
				   ,"regdate"=>1);

	$nochange = modulehook("dk-preserve", $nochange);
	$session['user']['dragonkills']++;

	$session['user']['dragonage'] = $session['user']['age'];
	if ($session['user']['dragonage'] <  $session['user']['bestdragonage'] ||
			$session['user']['bestdragonage'] == 0) {
		$session['user']['bestdragonage'] = $session['user']['dragonage'];
	}
	$number=db_num_rows($result);
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		if (array_key_exists($row['Field'],$nochange) &&
				$nochange[$row['Field']]){
		}elseif($row['Field'] == "location"){
			$session['user'][$row['Field']] = getsetting("villagename", LOCATION_FIELDS);
		}else{
			// The default's value, not the report of it (maintenance task 93): DESCRIBE quotes a text column's empty default.
			$session['user'][$row['Field']] = descriptor_reported_default($row);
		}
	}
	$session['user']['gold'] = getsetting("newplayerstartgold",50);

	$newtitle = get_dk_title($session['user']['dragonkills'], $session['user']['sex']);

	$restartgold = $session['user']['gold'] +
		getsetting("newplayerstartgold", 50)*$session['user']['dragonkills'];
	$restartgems = 0;
	if ($restartgold > getsetting("maxrestartgold", 300)) {
		$restartgold = getsetting("maxrestartgold", 300);
		$restartgems = max(0,($session['user']['dragonkills'] -
				(getsetting("maxrestartgold", 300)/
				 getsetting("newplayerstartgold", 50)) - 1));
		if ($restartgems > getsetting("maxrestartgems", 10)) {
			$restartgems = getsetting("maxrestartgems", 10);
		}
	}
	$session['user']['gold'] = $restartgold;
	$session['user']['gems'] += $restartgems;

	if ($flawless) {
		$session['user']['gold'] += 3*getsetting("newplayerstartgold",50);
		$session['user']['gems'] += 1;
	}

	$session['user']['maxhitpoints'] = 10 + $hpgain['dkpoints'] +
		$hpgain['extra'];
	$session['user']['hitpoints']=$session['user']['maxhitpoints'];

	// Sanity check
	if ($session['user']['maxhitpoints'] < 1) {
		// Yes, this is a freaking hack.
		throw new DomainException('Invalid post-Dragon health.');
	}

	// Set the new title. A name that would not fit accounts.name keeps the old name and title, the title editor's
	// rule: 1.1.2's non-strict MySQL cut the name short, and strict SQL refused the whole dragon kill.
	$newname = change_player_title($newtitle);
	if (resurrection_name_fits($newname, $newtitle)) {
		$session['user']['title'] = $newtitle;
		$session['user']['name'] = $newname;
	}

	reset($session['user']['dragonpoints']);
	while(list($key,$val)=resurrection_array_next($session['user']['dragonpoints'])){
		if ($val=="at"){
			$session['user']['attack']++;
		}
		if ($val=="de"){
			$session['user']['defense']++;
		}
	}
	$session['user']['laston']=date("Y-m-d H:i:s",strtotime("-1 day"));
	$session['user']['slaydragon'] = 1;
	$companions = array();
	$session['user']['companions'] = array();

	// What a hook of the reset printed stands where it stood, between the two halves of the tale.
	$between = resurrection_day_take();
	$woke = [
		resurrection_dead_line("`n`nYou wake up in the midst of some trees.  Nearby you hear the sounds of a village."),
		resurrection_dead_line("Dimly you remember that you are a new warrior, and something of a dangerous Green Dragon that is plaguing the area.  You decide you would like to earn a name for yourself by perhaps some day confronting this vile creature."),
	];

	// allow explanative text as well.
	modulehook("dragonkilltext");
	$heard = resurrection_day_take();

	$regname = get_player_basename();
	if ($session['user']['dragonkills'] == 1) {
		addnews("`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# time!",$regname,$session['user']['title'],$session['user']['dragonkills']);
		$extras = resurrection_dead_line("`n`n`&Because you have slain the dragon %s time, you start with some extras.  You also keep additional permanent hitpoints you've earned.`n",[$session['user']['dragonkills']]);
	} else {
		addnews("`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# times!",$regname,$session['user']['title'],$session['user']['dragonkills']);
		$extras = resurrection_dead_line("`n`n`&Because you have slain the dragon %s times, you start with some extras.  You also keep additional permanent hitpoints you've earned.`n",[$session['user']['dragonkills']]);
	}
	$session['user']['charm']+=5;
	$charm = resurrection_dead_line("`^You gain FIVE charm points for having defeated the dragon!`n");
	debuglog("slew the dragon and starts with {$session['user']['gold']} gold and {$session['user']['gems']} gems");

	// Moved this hear to make some things easier.
	modulehook("dragonkill", array());
	$granted = resurrection_day_take();
	invalidatedatacache("list.php-warsonline");
    $session['user']['badguy'] = '';

    // What the kill gave and what you keep, read from the account after it and its hooks.
    $gems = (int)$session['user']['gems'];
    $kept = ['gems'=>min($before['gems'], $gems),
        'mount'=>(int)$session['user']['hashorse'] > 0 && (int)$session['user']['hashorse'] === $before['hashorse'],
        'clan'=>(int)$session['user']['clanid'] > 0 && (int)$session['user']['clanid'] === $before['clanid'] && (int)$session['user']['clanrank'] > CLAN_APPLICANT];
    $gained = ['points'=>(int)$session['user']['dragonkills'] - $before['dragonkills'], 'hitpoints'=>(int)$session['user']['maxhitpoints'],
        'gold'=>(int)$session['user']['gold'], 'charm'=>(int)$session['user']['charm'] - $before['charm'], 'gems'=>$gems - $before['gems']];
    $GLOBALS['output'] = $page;
    return ['flawless'=>$flawless, 'tale'=>$tale, 'between'=>resurrection_day_trim($between), 'woke'=>$woke, 'heard'=>resurrection_day_trim($heard),
        'lines'=>[resurrection_shop_trim($extras), resurrection_shop_trim($charm)], 'granted'=>resurrection_day_trim($granted), 'gained'=>$gained, 'kept'=>$kept];
}
