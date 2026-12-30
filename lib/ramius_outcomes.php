<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Historical early-resurrection effects. Only included inside the Ramius mutation.
// Its page (lib/ramius_resurrection.php) takes what is printed in pieces and the numbers in $day, as the new day's does
// (maintenance task 62); the lines are the new day's, in the page's text color.
	rawoutput(resurrection_presentation("larger"));
	output("`c`b`#It is a New Day!`0`b`c");
	rawoutput(resurrection_presentation("larger-end"));
	$day['heading'] = resurrection_day_take();
	$resurrection = 'true';

	if ($session['user']['alive']!=true){
		$session['user']['resurrections']++;
		output("You are resurrected!  This is resurrection number %s.`n",$session['user']['resurrections']);
		$session['user']['alive']=true;
		invalidatedatacache("list.php-warsonline");
	}
	$session['user']['age']++;
	$session['user']['seenmaster']=0;
	output("You open your eyes to discover that a new day has been bestowed upon you. It is day number `^%s.`0",$session['user']['age']);
	output("You feel refreshed enough to take on the world!`n");
	$day['opening'] = resurrection_day_take();
	output("Turns for today set to `^%s`0.`n",$turnsperday);

	$turnstoday = "Base: $turnsperday";
	$args = modulehook("pre-newday",
			array("resurrection"=>$resurrection, "turnstoday"=>$turnstoday));
	$turnstoday = $args['turnstoday'];

	$nointerest = '';
	$interestrate = e_rand($mininterest*100,$maxinterest*100)/(float)100;
	if ($session['user']['turns']>getsetting("fightsforinterest",4) && $session['user']['goldinbank']>=0) {
		$interestrate=1;
		$nointerest = 'work';
		output("Today's interest rate: `^0% (Bankers in this village only give interest to those who work for it)`0.`n");
	} elseif (getsetting("maxgoldforinterest", 100000) && $session['user']['goldinbank']>=getsetting("maxgoldforinterest", 100000)) {
		$interestrate=1;
		$nointerest = 'limit';
		output("Today's interest rate: `^0%% (The bank will not pay interest on accounts equal or greater than %s to retain solvency)`0.`n", getsetting("maxgoldforinterest", 100000));
	}else{
		output("Today's interest rate: `^%s%%`0 `n",($interestrate-1)*100);
		// What the bank pays, rounded as it pays it (maintenance task 62; 1.1.2 cut the fraction off the line).
		$paid = \Resurrection\Game\NewDayState::interest($session['user']['goldinbank'], $interestrate) - (int)$session['user']['goldinbank'];
		if ($session['user']['goldinbank']>=0){
			output("Gold earned from interest: `^%s`0.`n",$paid);
		}else{
			output("Interest Accrued on Debt: `^%s`0 gold.`n",-$paid);
		}
	}

	//clear all standard buffs
    restore_buff_fields(); // Carry raw effects, not already-applied temporary stat flags.
	$tempbuf = $session['bufflist']; // Already hydrated and business-validated in common.php.
    reset($tempbuf); // Buff calculation may have exhausted the hydrated array cursor.
	$session['user']['bufflist']="";
	strip_all_buffs();
	tlschema("buffs");
	while(list($key,$val)=resurrection_array_next($tempbuf)){
		if (array_key_exists('survivenewday', $val) &&
				$val['survivenewday']==1){
			//$session['bufflist'][$key]=$val;
			if (array_key_exists('schema', $val) && $val['schema'])
				tlschema($val['schema']);
			apply_buff($key,$val);
			if (array_key_exists('newdaymessage', $val) &&
					$val['newdaymessage']) {
				output($val['newdaymessage']);
				output_notl("`n");
			}
			if (array_key_exists('schema', $val) && $val['schema'])
				tlschema();
		}
	}
	tlschema();

	output("Hitpoints have been restored to `^%s`0.`n",$session['user']['maxhitpoints']);

	reset($session['user']['dragonpoints']);
	$dkff=0;
	while(list($key,$val)=resurrection_array_next($session['user']['dragonpoints'])){
		if ($val=="ff"){
			$dkff++;
		}
	}
	if ($session['user']['hashorse']){
		$buff = \Resurrection\Security\ScalarState::read($playermount['mountbuff']);
		if (!isset($buff['schema']) || $buff['schema'] == "")
			$buff['schema']="mounts";
		apply_buff('mount',$buff);
	}
	if ($dkff>0) {
		output("`nYou gain `^%s`0 forest %s from spent dragon points!",
				$dkff, translate_inline($dkff == 1?"fight":"fights"));
	}
	$r1 = e_rand(-1,1);
	$r2 = e_rand(-1,1);
	$spirits = $r1+$r2;
	$spirits = -6;
    $resurrectionturns = \Resurrection\Game\RamiusState::adjustment(getsetting('resurrectionturns', -6), $turnsperday + $dkff);
    $session['user']['deathpower'] = \Resurrection\Game\NewDayState::integer($session['user']['deathpower']) - 100;
    $session['user']['restorepage'] = 'village.php?c=1';
    addnews("`&%s`& has been resurrected by %s`&.", $session['user']['name'], getsetting('deathoverlord', '`$Ramius'));

	$sp = array((-6)=>"Resurrected", (-2)=>"Very Low", (-1)=>"Low",
			(0)=>"Normal", 1=>"High", 2=>"Very High");
	$sp = translate_inline($sp);
	output("`nYou are in `^%s`0 spirits today!`n",$sp[$spirits]);
	if (abs($spirits)>0){
		if($resurrectionturns>0){
			$gain=translate_inline("gain");
		}else{
			$gain=translate_inline("lose");
		}
		$sff = abs($resurrectionturns);
		output("As a result, you `^%s %s forest %s`0 for today!`n",
				$gain, $sff, translate_inline($sff==1?"fight":"fights"));
	}

	$session['user']['laston'] = date("Y-m-d H:i:s");
	$bgold = $session['user']['goldinbank'];
	$session['user']['goldinbank'] = \Resurrection\Game\NewDayState::interest($bgold, $interestrate);
	$nbgold = $session['user']['goldinbank'] - $bgold;
	$day['bank'] = (int)$bgold === 0 ? null : ['before' => (int)$bgold, 'change' => (int)$nbgold, 'rate' => round(($interestrate-1)*100, 2),
		'none' => $nointerest, 'limit' => (int)getsetting("maxgoldforinterest", 100000)];
	$day['mount'] = '';

	if ($nbgold != 0) {
		debuglog(($nbgold >= 0 ? "earned " : "paid ") . abs($nbgold) . " gold in interest");
	}
	$turnstoday .= ", Spirits: $resurrectionturns, DK: $dkff";
	$session['user']['turns']=$turnsperday+$resurrectionturns+$dkff;
	$session['user']['hitpoints'] = $session['user']['maxhitpoints'];
	$session['user']['spirits'] = $spirits;
	if ($resurrection != "true")
		$session['user']['playerfights'] = $dailypvpfights;
	$session['user']['transferredtoday'] = 0;
	$session['user']['amountouttoday'] = 0;
	$session['user']['seendragon'] = 0;
	$session['user']['seenmaster'] = 0;
	$session['user']['fedmount'] = 0;
	if ($resurrection!="true"){
		$session['user']['soulpoints']=50 + 5 * $session['user']['level'];
		$session['user']['gravefights']=getsetting("gravefightsperday",10);
	}
	$session['user']['boughtroomtoday'] = 0;
	$session['user']['recentcomments']=$session['user']['lasthit'];
	$session['user']['lasthit'] = gmdate("Y-m-d H:i:s");
	if ($session['user']['hashorse']){
		$msg = $playermount['newday'];
		require_once("lib/substitute.php");
		// New Day has no combat target, but the legacy substitution helper reads it.
        $priorTarget = $GLOBALS['badguy'] ?? null;
        $GLOBALS['badguy'] = (is_array($priorTarget) ? $priorTarget : []) + ['creatureweapon'=>'','creaturename'=>''];
        try { $msg = substitute_array("`n".$msg."`0`n"); }
        finally { $GLOBALS['badguy'] = $priorTarget; }
		output($msg);
		require_once("lib/mountname.php");
		list($name, $lcname) = getmountname();
		$day['mount'] = $lcname;

		$mff = (int)$playermount['mountforestfights'];
		$session['user']['turns'] += $mff;
		$turnstoday.=", Mount: $mff";
		if ($mff > 0) {
			$state = translate_inline("gain");
			$color = "`^";
		} elseif ($mff < 0) {
			$state = translate_inline("lose");
			$color = "`$";
		}
		$mff = abs($mff);
		if ($mff != 0) {
			output("`nBecause of %s`0, you %s%s %s`0 forest %s for today!`n", $lcname, $color, $state, $mff, translate_inline($mff==1?'fight':'fights'));
		}
	}else{
		output("`nYou strap your `%%s`0 to your back and head out for some adventure.",$session['user']['weapon']);
	}
	if ($session['user']['hauntedby']>""){
		require_once("lib/haunt_authority.php");
		output("`n`nYou have been haunted by %s`0; as a result, you lose a forest fight!",resurrection_haunter_name((string)$session['user']['hauntedby']));
		$session['user']['turns']--;
		$session['user']['hauntedby']="";
		$turnstoday.=", Haunted: -1";
	}

	require_once("lib/extended-battle.php");
	unsuspend_companions("allowinshades");

    // Global maintenance is exclusively owned by cron.php and its advisory lock.
    // A legacy setting must never reopen maintenance from a player HTTP request.

	$args = modulehook("newday",
			array("resurrection"=>$resurrection, "turnstoday"=>$turnstoday));
	$turnstoday = $args['turnstoday'];
	$day['turnstoday'] = (string)$turnstoday;
	debuglog("New Day Turns: $turnstoday");
