<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Violet: one try, or the married visit (maintenance task 61: the lines are returned, not printed, and lovers.php shows them
 * in its answer). The rolls, their order and what each does are 1.1.2's; the seven tries' numbers are lovers_tries()'s.
 *
 * @return array{won: bool, words: list<string>, charm: string|null, tired: string|null} whether it went well, the lines, the
 *         line for a charm point gained or lost, and the line for forest fights lost
 */
function lovers_violet(?int $choice = null): array {
	global $session;
	$partner = get_partner(); // Entry and locked daily authority are checked by lovers_run().
	$told = ['won'=>true, 'words'=>[], 'charm'=>null, 'tired'=>null];

	if ($session['user']['marriedto']==INT_MAX){
		if (e_rand(1, 4)==1){
			switch(e_rand(1,4)){
			case 1:
				$msg = translate_inline("being too busy serving these pigs,");
				break;
			case 2:
				$msg = translate_inline("\"that time of month,\"");
				break;
			case 3:
				$msg = translate_inline("\"a little cold...  *cough cough* see?\"");
				break;
			case 4:
				$msg = translate_inline("men all being pigs,");
				break;
			}
			$told['words'][] = resurrection_shop_words("You head over to cuddle %s`0 and kiss her about the face and neck, but she grumbles something about %s and with a comment like that, you storm away from her!`n`n", [$partner,$msg]);
			$told['won'] = false;
			// The visit counts, and charm stays at 0 where there is none to lose (the database refuses less).
			if ($session['user']['charm']>0){
				$session['user']['charm']--;
				$told['charm'] = resurrection_shop_words("`^You LOSE a charm point!");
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
					$told['words'][] = resurrection_shop_words("You wink at %s`0, and she gives you a warm smile in return.", [$partner]);
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("You wink at %s`0, but she pretends not to notice.", [$partner]);
					$told['won'] = false;
				}
				break;
			case 2:
				$told['words'][] = resurrection_shop_words("You stroll confidently across the room toward %s`0.", [$partner]);
				if (e_rand($c,$try['asks'])>=$try['asks']){
					$told['words'][] = resurrection_shop_words("Taking hold of her hand, you kiss it gently, your lips remaining for only a few seconds.");
					$told['words'][] = resurrection_shop_words("%s`0 blushes and tucks a strand of hair behind her ear as you walk away, then presses the back side of her hand longingly against her cheek while watching your retreat.", [$partner]);
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("You reach out to grab her hand, but %s`0 takes her hand back and asks if perhaps you'd like a drink.", [$partner]);
					$told['won'] = false;
				}
				break;
			case 3:
				$told['words'][] = resurrection_shop_words("Standing with your back against a wooden column, you wait for %s`0 to wander your way when you call her name.", [$partner]);
				if (e_rand($c,$try['asks'])>=$try['asks']){
					$told['words'][] = resurrection_shop_words("She approaches, a hint of a smile on her face.");
					$told['words'][] = resurrection_shop_words("You grab her chin, lift it slightly, and place a firm but quick kiss on her plump lips.");
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("She smiles and apologizes, insisting that she is simply too busy to take a moment from her work.");
					$told['won'] = false;
				}
				break;
			case 4:
				$told['words'][] = resurrection_shop_words("Sitting at a table, you wait for %s`0 to come your way.", [$partner]);
				if (e_rand($c,$try['asks'])>=$try['asks']){
					$told['words'][] = resurrection_shop_words("When she does so, you reach up and grab her firmly by the waist, pulling her down on to your lap.");
					$told['words'][] = resurrection_shop_words("She laughs and throws her arms around your neck in a warm hug before thumping you on the chest, standing up, and insisting that she really must get back to work.");
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("When she does so, you reach up to grab her by the waist, but she deftly dodges, careful not to spill the drink that she's carrying.");
					$told['won'] = false;
					if ($c>0 && $c<$try['below']) $c--;
				}
				break;
			case 5:
				$told['words'][] = resurrection_shop_words("Waiting for %s`0 to brush by you, you firmly palm her backside.", [$partner]);
				if (e_rand($c,$try['asks'])>=$try['asks']){
					$told['words'][] = resurrection_shop_words("She turns and gives you a warm, knowing smile.");
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("She turns and slaps you across the face. Hard.");
					$told['words'][] = resurrection_shop_words("Perhaps you should go a little slower.");
					$told['won'] = false;
					if ($c>0 && $c<$try['below']) $c--;
				}
				break;
			case 6:
				if (e_rand($c,$try['asks'])>=$try['asks']){
					$told['words'][] = resurrection_shop_words("Like a whirlwind, you sweep through the inn, grabbing %s`0, who throws her arms around your neck, and whisk her upstairs to her room there.", [$partner]);
					$told['words'][] = resurrection_shop_words("Not more than 10 minutes later you stroll down the stairs, smoking a pipe, and grinning from ear to ear.");
					if ($session['user']['turns']>0){
						$told['tired'] = resurrection_shop_words("You feel exhausted!  ");
						$session['user']['turns']-=$try['fights'];
						if ($session['user']['turns']<0) $session['user']['turns']=0;
					}
					addnews("`@%s`@ and %s`@ were seen heading up the stairs in the inn together.`0",$session['user']['name'],$partner);
					if ($c<$try['cap']) $c++;
				}else{
					$told['words'][] = resurrection_shop_words("Like a whirlwind, you sweep through the inn, and grab for %s`0.", [$partner]);
					$told['words'][] = resurrection_shop_words("She turns and slaps your face!");
					$told['words'][] = resurrection_shop_words("\"`%What sort of girl do you think I am, anyhow?`0\" she demands! ");
					$told['won'] = false;
					if ($c>0 && $c<$try['below']) $c--;
				}
				break;
			case 7:
				$told['words'][] = resurrection_shop_words("%s`0 is working feverishly to serve patrons of the inn.", [$partner]);
				$told['words'][] = resurrection_shop_words("You stroll up to her and take the mugs out of her hand, placing them on a nearby table.");
				$told['words'][] = resurrection_shop_words("Amidst her protests you kneel down on one knee, taking her hand in yours.");
				$told['words'][] = resurrection_shop_words("She quiets as you stare up at her and utter the question that you never thought you'd utter.");
				$told['words'][] = resurrection_shop_words("She stares at you and you immediately know the answer by the look on her face.`n`n");
				if ($c>=$try['asks']){
					$told['words'][] = resurrection_shop_words("It is a look of exceeding happiness.");
					$told['words'][] = resurrection_shop_words("\"`%Yes!`0\" she says, \"`%Yes, yes yes!!!`0\"");
					$told['words'][] = resurrection_shop_words("Her final confirmations are buried in a flurry of kisses about your face and neck.`n`n");
					$told['words'][] = resurrection_shop_words("The next days are a blur; you and %s`0 are married in the abbey down the street, in a gorgeous ceremony with many frilly girly things.", [$partner]);
					addnews("`&%s`& and %s`& are joined today in joyous matrimony!!!",$session['user']['name'],$partner);
					$session['user']['marriedto']=INT_MAX;
					apply_buff('lover',lovers_getbuff());
				}else{
					$told['words'][] = resurrection_shop_words("It is a look of sadness.");
					$told['words'][] = resurrection_shop_words("\"`%No`0,\" she says, \"`%I'm not yet ready to settle down`0.\"`n`n");
					$told['tired'] = resurrection_shop_words("Disheartened, you no longer possess the will to pursue any more forest adventures today.");
					$told['won'] = false;
					$session['user']['turns']=0;
					debuglog("lost all turns after being rejected for marriage.");
				}
		}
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