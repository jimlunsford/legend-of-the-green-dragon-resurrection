<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/*Five Sixes tavern game
  version 1.7
  - Added periods at the end of News announcements
  version 1.6
  - Fixed newday reset
  version 1.5
  - Added win function for rolling 3 sixes
  - Included winner list for 4 and 3 sixes on the entry page
 */
function game_fivesix_getmoduleinfo(){
	$info = array(
		"name"=>"Five Sixes Dice Game",
		"author"=>"`4Talisman",
		"version"=>"1.7",
		"category"=>"Darkhorse Game",
		"download"=>"core_module",
		"settings"=>array(
			"Five Sixes Dice Game,title",
			"cost"=>"Cost to play,int|5",
			"dailyuses"=>"Plays per  day (0=unlimited),int|10",
			"jackpot"=>"Gold in the pot,int|100",
			"maxjackpot"=>"Maximum Payout,int|5000",
			"lastwin5"=>"Last jackpot winner|Nobody...yet",
			"lastpot5"=>"Last Jackpot Won,int|0",
			"lastwin4"=>"Last winner of 4 sixes|Nobody...yet",
			"lastpot4"=>"Last Jackpot Won,int|0",
			"lastwin3"=>"Last winner of 3 sixes|Nobody...yet",
			"lastpot3"=>"Last Jackpot Won,int|0",
		),
		"prefs"=>array(
			"Five Sixes Dice, title",
			"playstoday"=>"Times played today,int|0",
		)
	);
	return $info;
}

function game_fivesix_install(){
	global $session;
	module_addhook("darkhorsegame");
	module_addhook("newday");
	return true;
}

function game_fivesix_uninstall(){
	return true;
}

function game_fivesix_dohook($hookname, $args){

	global $session;
	switch($hookname){
	case "newday":
		set_module_pref("playstoday",0);
		break;

	case "darkhorsegame":
		$_SESSION['darkhorse_return'] = $args['return'];
		$ret = urlencode($args['return']);
		addnav("Play Sixes Dice Game",
				"runmodule.php?module=game_fivesix&ret=$ret&what=play");
	}
	return $args;
}

function game_fivesix_run(){
    global $session;
    require_once 'lib/darkhorse_game.php';
    require_once 'lib/darkhorse_view.php';
    $state=resurrection_darkhorse_game('game_fivesix');
    $url='runmodule.php?module=game_fivesix';
    // What this press rolled.
    $rolled=null;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        resurrection_dead_consume('game_fivesix',hash('sha256',(string)$session['user']['specialmisc']),['Return to the game',$url],'Five Sixes');
        try {
            if (array_diff(array_keys($_POST),['action','csrf_token','action_token'])!==[] ||
                \Resurrection\Http\Input::string($_POST,'action')!=='roll') throw new DomainException('Invalid roll.');
            $rolled=resurrection_player_mutation(function () use ($state) {
                global $session;
                // A real installed module row serializes players even if a setting row is missing.
                $module=db_query('SELECT active FROM '.db_prefix('modules').' WHERE modulename=? FOR UPDATE',true,['game_fivesix']);
                if (count($module)!==1 || !(int)$module[0]['active']) throw new DomainException('Game unavailable.');
                $rows=db_query('SELECT setting,value FROM '.db_prefix('module_settings').' WHERE modulename=? FOR UPDATE',true,['game_fivesix']);
                $settings=['cost'=>'5','dailyuses'=>'10','jackpot'=>'100','maxjackpot'=>'5000'];
                foreach ($rows as $row) $settings[$row['setting']]=$row['value'];
                foreach (['cost'=>1,'dailyuses'=>0,'jackpot'=>0,'maxjackpot'=>100] as $key=>$min) {
                    $value=filter_var($settings[$key] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>1073741823]]);
                    if ($value===false) throw new DomainException('Invalid game settings.');
                    $settings[$key]=$value;
                }
                $visits=filter_var(get_module_pref('playstoday'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483646]]);
                if ($visits===false) throw new DomainException('Invalid play count.');
                // The page shows why, in the button's place.
                if (($settings['dailyuses']!==0 && $visits >= $settings['dailyuses']) ||
                    (int)$session['user']['gold']<$settings['cost']) throw new DomainException('Cannot play.');
                $dice=[];
                for ($i=0;$i<5;$i++) $dice[]=\Resurrection\Game\DiceGame::roll('e_rand');
                $result=\Resurrection\Game\FiveSixGame::result($dice,$settings['jackpot'],$settings['cost'],$settings['maxjackpot']);
                $owner=(int)$session['user']['acctid'];
                $state=\Resurrection\Game\DarkHorseState::start($state,$owner,'game_fivesix',$settings['cost'],json_encode($dice,JSON_THROW_ON_ERROR));
                $session['user']['gold']-=$settings['cost'];
                set_module_pref('playstoday',$visits+1);
                set_module_setting('jackpot',$result['jackpot']);
                $session['user']['gold']+=$result['payout'];
                if ($result['sixes']>=3) {
                    set_module_setting('lastpot'.$result['sixes'],$result['payout']);
                    set_module_setting('lastwin'.$result['sixes'],$session['user']['name']);
                    addnews('%s won %s gold after rolling %s sixes in the %s.',$session['user']['name'],$result['payout'],$result['sixes'],get_module_setting('tavernname','darkhorse'));
                }
                debuglog('spent '.$settings['cost'].' gold and won '.$result['payout'].' gold at sixes');
                $state['active']=false; $state['settled']=true; $state['stage']='complete';
                $state['result']=$result['payout']>0 ? 'win' : 'loss';
                $session['user']['specialmisc']=\Resurrection\Game\DarkHorseState::write($state,$owner);
                return ['dice'=>$dice,'sixes'=>$result['sixes'],'payout'=>$result['payout'],'cost'=>$settings['cost'],
                    'full'=>$settings['jackpot']+$settings['cost']>$settings['maxjackpot']];
            });
        } catch (DomainException|InvalidArgumentException $error) {
            // Out of gold, or of the day's rolls: the game's page says which, with the same status.
            if ($error->getMessage()!=='Cannot play.') resurrection_darkhorse_game_refuse(400, 'Invalid or unavailable roll. Nothing was changed.', 'game_fivesix', 'Five Sixes');
            http_response_code(400);
        }
        catch (RuntimeException $error) { resurrection_darkhorse_game_refuse(503, 'Game temporarily unavailable. Nothing was changed.', 'game_fivesix', 'Five Sixes'); }
    } elseif (array_intersect(array_keys($_GET),['action','bet','try','result','jackpot'])!==[] || (isset($_GET['what']) && $_GET['what']!=='play')) {
        resurrection_darkhorse_game_refuse(403, 'Use the game form. Nothing was changed.', 'game_fivesix', 'Five Sixes');
    }
    $return=resurrection_tavern_return();
    resurrection_tavern_game_page('Five Sixes',$return,$url);
    if ($rolled!==null) game_fivesix_rolled($rolled);
    game_fivesix_pot($url);
    if ($rolled===null) game_fivesix_talk();
    resurrection_tavern_other_games($return);
    page_footer();
}

/** The pot, large, and "Roll the Dice" over its price; or why not: the day's rolls used up, or a purse that is short. */
function game_fivesix_pot(string $url): void {
    global $session;
    $cost=(int)get_module_setting('cost');
    $pot=(int)get_module_setting('jackpot');
    $most=(int)get_module_setting('dailyuses');
    $format=htmlspecialchars(full_sanitize((string)translate_inline('%s gold in the pot')),ENT_QUOTES,'UTF-8');
    rawoutput('<p class="rz-pot">'.(string)\Resurrection\Compatibility\LegacySprintf::format($format,['<b>'.number_format($pot).'</b>']).'</p>');
    if ($most!==0 && (int)get_module_pref('playstoday')>=$most) {
        resurrection_tavern_story([
            resurrection_tavern_line("`@The old man looks up at you and shakes his head slowly.`n"),
            resurrection_tavern_line("`%\"I think you've had enough for today.  Why don't you come back tomorrow?\""),
        ]);
    } elseif ((int)$session['user']['gold']<$cost) {
        rawoutput('<p class="rz-short rz-pot-short"><b>'.resurrection_plain_text(resurrection_shop_format('%s gold',[number_format($cost)])).'</b> <span>'
            .resurrection_plain_text(resurrection_shop_missing($cost-(int)$session['user']['gold'],0,false)).'</span></p>');
        resurrection_tavern_story([
            resurrection_tavern_line("`3The old man watches as nothing but moths and dust emerge from your coin purse.`n"),
            resurrection_tavern_line("He shakes his head at you then turns back to his ale as though you weren't there."),
        ]);
    } else {
        $words=resurrection_next_words((string)translate_inline('Roll the Dice'),resurrection_shop_format('%s gold',[number_format($cost)]));
        resurrection_tavern_choices($url,resurrection_action_fields('game_fivesix',hash('sha256',(string)$session['user']['specialmisc'])),
            resurrection_tavern_button('action','roll',$words,'R',true));
    }
}

/** 1.1.2's talk before a roll: the game, its price, and who has won. */
function game_fivesix_talk(): void {
    $lines=[
        resurrection_tavern_line("`n`@So you'd like to try your hand to rolling five sixes, would you?`n"),
        resurrection_tavern_line("The game is quite simple, really - you roll five dice."),
        resurrection_tavern_line("If all five display sixes, you win the jackpot.`n`n"),
        resurrection_tavern_line("`^It only costs you %s gold to play, and the current jackpot is %s gold pieces.`n`n",[get_module_setting('cost'),get_module_setting('jackpot')]),
    ];
    $last5=(int)get_module_setting('lastpot5');
    $lines[]=$last5>=1 ? resurrection_tavern_line("`@The last jackpot, worth %s gold was won by %s.`n`n",[$last5,get_module_setting('lastwin5')])
        : resurrection_tavern_line("`@The jackpot has never been won - you could be the first!`n`n");
    if ((int)get_module_setting('lastpot4')>=1) {
        $lines[]=resurrection_tavern_line("%s`@, in a peerless display, won `^%s `@gold for rolling 4 sixes.`n`n",[get_module_setting('lastwin4'),get_module_setting('lastpot4')]);
    }
    if ((int)get_module_setting('lastpot3')>=1) {
        $lines[]=resurrection_tavern_line("If you need a loan, you might talk to %s`@, who won `^%s`@ gold for getting just three sixes.`n`n",[get_module_setting('lastwin3'),get_module_setting('lastpot3')]);
    }
    resurrection_tavern_story($lines);
}

/** The five dice, the answer with what he hands you or what you lost, and his words as 1.1.2 had them. */
function game_fivesix_rolled(array $rolled): void {
    $dice='';
    foreach ($rolled['dice'] as $die) $dice.=resurrection_tavern_die((int)$die, (int)$die===6 ? 'rz-die-six' : '');
    rawoutput('<div class="rz-fivedice">'.$dice.'</div>');
    $sixes=(int)$rolled['sixes'];
    $win=(int)$rolled['payout'];
    $headline=translate_inline(match ($sixes) { 5 => 'Five Sixes!', 4 => 'Four Sixes!', 3 => 'Three Sixes!', default => 'Not Enough!' });
    resurrection_tavern_answer((string)$headline,[],resurrection_tavern_gain($win>0 ? $win : -(int)$rolled['cost']),$win===0);
    $lines=[];
    if ($rolled['full']) $lines[]=resurrection_tavern_line("`n`@The old man slips your donation into his own change purse, muttering something about the pot being big enough already.`n`n");
    $lines[]=resurrection_tavern_line("`n`@You gather the dice in an old leather cup, shake them, and hold your breath as you spill them onto the table.`n");
    $lines[]=resurrection_tavern_line("Upon inspecting them, you see their values are `^%s %s %s %s `@and `^%s`@.`n`n",$rolled['dice']);
    if ($sixes===5) {
        $lines[]=resurrection_tavern_line("\"Congratulations!\", the old man exclaims.");
        $lines[]=resurrection_tavern_line("\"Tis rare for anybody to win this prize\"`n");
        $lines[]=resurrection_tavern_line("`^The old man hands you your winnings of %s gold",[$win]);
    } elseif ($sixes===4) {
        $lines[]=resurrection_tavern_line("`@The old man leans over the table to peer at your dice and looks thoughtful for a moment.`n");
        $lines[]=resurrection_tavern_line("\"Well now...four out of five sixes is darned close, my friend. I think your effort deserves %s gold in reward.\"`n`n",[$win]);
        $lines[]=resurrection_tavern_line("`^The old man hands you %s gold.",[$win]);
    } elseif ($sixes===3) {
        $lines[]=resurrection_tavern_line("`@The old man leans over the table to peer at your dice and cackles as he notes your results.`n");
        $lines[]=resurrection_tavern_line("\"Well now...three out of five sixes isn't a bad effort, my friend. I'll give ye %s gold for that try.\"`n`n",[$win]);
        $lines[]=resurrection_tavern_line("`^The old man hands you %s gold.",[$win]);
    } else {
        $lines[]=resurrection_tavern_line("The old man cackles.  You rolled %s %s...but that's not enough!`n`n",[$sixes,translate_inline($sixes===1 ? "six" : "sixes")]);
        $lines[]=resurrection_tavern_line("Disappointed, you walk away.");
    }
    resurrection_tavern_story($lines);
}
?>
