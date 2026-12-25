<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Seth: one try, or the married visit (maintenance task 61: the lines are returned, not printed, and lovers.php shows them
 * in its answer). The rolls, their order and what each does are 1.1.2's; the seven tries' numbers are lovers_tries()'s.
 *
 * @return array{won: bool, words: list<string>, charm: string|null, tired: string|null} whether it went well, the lines, the
 *         line for a charm point gained or lost, and the line for forest fights lost
 */
function lovers_seth(?int $choice = null): array {
	global $session;
	$partner = get_partner(); // Entry and locked daily authority are checked by lovers_run().
	$told = ['won'=>true, 'words'=>[], 'charm'=>null, 'tired'=>null];

	if ($session['user']['marriedto']==INT_MAX){
		if (e_rand(1,4)==1){
			switch(e_rand(1,4)){
			case 1:
				$msg = translate_inline("being too busy tuning his lute,");
				break;
			case 2:
				$msg = translate_inline("\"that time of month,\"");
				break;
			case 3:
				$msg = translate_inline("\"a little cold...  *cough cough* see?\"");
				break;
			case 4:
				$msg = translate_inline("wanting you to fetch him a beer,");
				break;
			}
			$told['words'][] = resurrection_shop_words("You head over to snuggle up to %s`0 and kiss him about the face and neck, but he grumbles something about %s and with a comment like that, you storm away from him!", [$partner,$msg]);
			$told['won'] = false;
			// The visit counts, and charm stays at 0 where there is none to lose (the database refuses less).
			if ($session['user']['charm']>0){
				$session['user']['charm']--;
				$told['charm'] = resurrection_shop_words("`n`n`^You LOSE a charm point!");
			}
		}else{
			$told['words'][] = resurrection_shop_words("You and %s`0 take some time to yourselves, and you leave the inn, positively glowing!", [$partner]);
			apply_buff('lover',lovers_getbuff());
			$session['user']['charm']++;
			$told['charm'] = resurrection_shop_words("`n`n`^You gain a charm point!");
		}
	}else{
		$try = lovers_tries()[$choice];
		$c = $session['user']['charm'];
		switch($choice){
		case 1:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("%s`0 grins a big toothy grin.", [$partner]);
				$told['words'][] = resurrection_shop_words("My, isn't the dimple in his chin cute??");
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("%s`0 raises an eyebrow at you, and asks if you have something in your eye.", [$partner]);
				$told['won'] = false;
			}
			break;
		case 2:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("%s`0 smiles at you and says, \"`^My, what pretty eyes you have.`0\"", [$partner]);
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("%s`0 smiles, and waves... to the person standing behind you.", [$partner]);
				$told['won'] = false;
			}
			break;
		case 3:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("%s`0 bends over and retrieves your hanky, while you admire his firm posterior.", [$partner]);
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("%s`0 bends over and retrieves your hanky, wipes his nose with it, and gives it back.", [$partner]);
				$told['won'] = false;
			}
			break;
		case 4:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("%s`0 places his arm around your waist, and escorts you to the bar where he buys you one of the Inn's fine swills.", [$partner]);
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("%s`0 apologizes, \"`^I'm sorry m'lady, I have no money to spare,`0\" as he turns out his moth-riddled pocket.", [$partner]);
				$told['won'] = false;
				if ($c>0 && $c<$try['below']) $c--;
			}
			break;
		case 5:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("You walk up to %s`0, grab him by the shirt, pull him to his feet, and plant a firm, long kiss right on his handsome lips.", [$partner]);
				$told['words'][] = resurrection_shop_words("He collapses after, hair a bit disheveled, and short on breath.");
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("You duck down to kiss %s`0 on the lips, but just as you do so, he bends over to tie his shoe.", [$partner]);
				$told['won'] = false;
				if ($c>0 && $c<$try['below']) $c--;
			}
			break;
		case 6:
			if (e_rand($c,$try['asks'])>=$try['asks']){
				$told['words'][] = resurrection_shop_words("Standing at the base of the stairs, you make a come-hither gesture at %s`0.", [$partner]);
				$told['words'][] = resurrection_shop_words("He follows you like a puppydog.");
				if ($session['user']['turns']>0){
					$told['tired'] = resurrection_shop_words("You feel exhausted!");
					$session['user']['turns']-=$try['fights'];
					if ($session['user']['turns']<0)
						$session['user']['turns']=0;
				}
				addnews("`@%s`@ and %s`@ were seen heading up the stairs in the inn together.`0",$session['user']['name'],$partner);
				if ($c<$try['cap']) $c++;
			}else{
				$told['words'][] = resurrection_shop_words("\"`^I'm sorry m'lady, but I have a show in 5 minutes`0\"");
				$told['won'] = false;
				if ($c>0 && $c<$try['below']) $c--;
			}
			break;
		case 7:
			$told['words'][] = resurrection_shop_words("Walking up to %s`0, you simply demand that he marry you.`n`n", [$partner]);
			$told['words'][] = resurrection_shop_words("He looks at you for a few seconds.`n`n");
			if ($c>=$try['asks']){
				$told['words'][] = resurrection_shop_words("\"`^Of course my love!`0\" he says.");
				$told['words'][] = resurrection_shop_words("The next weeks are a blur as you plan the most wonderous wedding, paid for entirely by %s`0, and head on off to the deep forest for your honeymoon.", [$partner]);
				addnews("`&%s`& and %s`& are joined today in joyous matrimony!!!",$session['user']['name'],$partner);
				$session['user']['marriedto']=INT_MAX;
				apply_buff('lover',lovers_getbuff());
			}else{
				$told['words'][] = resurrection_shop_words("%s`0 says, \"`^I'm sorry, apparently I've given you the wrong impression, I think we should just be friends.`0\"", [$partner]);
				$told['tired'] = resurrection_shop_words("Depressed, you have no more desire to fight in the forest today.");
				$told['won'] = false;
				$session['user']['turns']=0;
				debuglog("lost all turns after being rejected for marriage.");
			}
			break;
		}//end switch
		if ($c > $session['user']['charm'])
			$told['charm'] = resurrection_shop_words("`n`n`^You gain a charm point!");
		if ($c < $session['user']['charm'])
			$told['charm'] = resurrection_shop_words("`n`n`\$You LOSE a charm point!");
		$session['user']['charm']=$c;
	}
	set_module_pref("seenlover", 1, "lovers");
	return $told;
}
?>
