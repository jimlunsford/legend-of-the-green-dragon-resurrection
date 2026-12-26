<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// mail ready
// translator ready
function game_dice_getmoduleinfo(){
	$info = array(
		"name"=>"Dice Game for DarkHorse",
		"author"=>"Eric Stevens",
		"version"=>"1.1",
		"category"=>"Darkhorse Game",
		"download"=>"core_module",
	);
	return $info;
}

function game_dice_install(){
	global $session;
	debug("Adding Hooks");
	module_addhook("darkhorsegame");
	return true;
}

function game_dice_uninstall(){
	output("Uninstalling this module.`n");
	return true;
}

function game_dice_dohook($hookname, $args){
	if ($hookname=="darkhorsegame"){
		$_SESSION['darkhorse_return'] = $args['return'];
		$ret = urlencode($args['return']);
		addnav("D?Play Dice Game",
				"runmodule.php?module=game_dice&ret=$ret");
	}
	return $args;
}

function game_dice_run(){
    global $session;
    require_once 'lib/darkhorse_game.php';
    require_once 'lib/darkhorse_view.php';
    $state=resurrection_darkhorse_game('game_dice');
    $url='runmodule.php?module=game_dice';
    // A bet the old man cannot take ('ask', 'purse' or 'room'), and the old man's rolls of this press.
    $problem=null; $thrown=[];
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        resurrection_dead_consume('game_dice',hash('sha256',(string)$session['user']['specialmisc']),['Return to the game',$url],'A Game of Dice');
        try {
            if (array_diff(array_keys($_POST),['action','bet','csrf_token','action_token'])!==[]) throw new DomainException('Unknown field.');
            $action=\Resurrection\Http\Input::choice($_POST,'action',['bet','pass','keep'],'');
            if ($action==='bet' && !($state['active'] ?? false)) $problem=resurrection_tavern_bet_problem($_POST['bet'] ?? null,(int)$session['user']['gold']);
            if ($problem===null) {
                $bet=\Resurrection\Http\Input::integer($_POST,'bet',0,1);
                [$state,$thrown]=resurrection_player_mutation(function () use ($state,$action,$bet) {
                    global $session;
                    $owner=(int)$session['user']['acctid'];
                    // Each die he throws, in order, as DiceGame asks for them: it gives back only the last.
                    $thrown=[];
                    $die=static function (int $low, int $high) use (&$thrown): int { $roll=(int)e_rand($low,$high); $thrown[]=$roll; return $roll; };
                    if ($action==='bet') {
                        if ($bet<1 || $bet>(int)$session['user']['gold'] || $bet>2147483647-(int)$session['user']['gold']) throw new DomainException('Invalid wager.');
                        $dice=['roll'=>\Resurrection\Game\DiceGame::roll($die),'tries'=>1,'opponent'=>0];
                        $state=\Resurrection\Game\DarkHorseState::start($state,$owner,'game_dice',$bet,json_encode($dice,JSON_THROW_ON_ERROR));
                        $session['user']['gold']-=$bet;
                    } else {
                        if (!($state['active'] ?? false) || $state['game']!=='game_dice' || $bet!==0) throw new DomainException('No active dice wager.');
                        $dice=\Resurrection\Game\DiceGame::act(\Resurrection\Game\DiceGame::decode($state['data']),$action,$die);
                        $state['data']=json_encode($dice,JSON_THROW_ON_ERROR);
                        if ($action==='keep') {
                            $comparison=$dice['roll']<=>$dice['opponent'];
                            $session['user']['gold']+=($comparison+1)*$state['wager'];
                            $state['stage']='complete'; $state['active']=false; $state['settled']=true;
                            $state['result']=$comparison>0 ? 'win' : ($comparison<0 ? 'loss' : 'tie');
                            debuglog('settled dice wager of '.$state['wager'].' gold: '.$state['result']);
                        }
                    }
                    $session['user']['specialmisc']=\Resurrection\Game\DarkHorseState::write($state,$owner);
                    return [$state,$action==='keep' ? $thrown : []];
                });
            }
        } catch (DomainException|InvalidArgumentException $error) { resurrection_darkhorse_game_refuse(400, 'Invalid dice action. Nothing was changed.', 'game_dice', 'A Game of Dice'); }
        catch (RuntimeException $error) { resurrection_darkhorse_game_refuse(503, 'Game temporarily unavailable. Nothing was changed.', 'game_dice', 'A Game of Dice'); }
        if ($problem!==null) http_response_code(400);
    } elseif (array_intersect(array_keys($_GET),['bet','try','what','action'])!==[]) {
        resurrection_darkhorse_game_refuse(403, 'Use the game form. Nothing was changed.', 'game_dice', 'A Game of Dice');
    }
    $return=resurrection_tavern_return();
    resurrection_tavern_game_page('A Game of Dice',$return,$url);
    if ($problem!==null) game_dice_opening($url,$problem,is_string($_POST['bet'] ?? null) ? $_POST['bet'] : '');
    elseif (($state['game'] ?? '')==='game_dice' && $state['active']) game_dice_playing($url,$state);
    elseif (($state['game'] ?? '')==='game_dice' && $state['stage']==='complete') game_dice_end($url,$state,$thrown);
    else game_dice_opening($url,null,'');
    resurrection_tavern_other_games($return);
    page_footer();
}

/** The old man's rules, as 1.1.2 had them. */
function game_dice_rules(): string {
    return resurrection_tavern_line("`3\"`!You get to roll a die, and choose to keep or pass on the roll.  If you pass, you get up to two more chances to roll, for a total of three rolls.  Once you keep your roll (or on the third roll), I will do the same.  In the end, if my die is higher than yours, I win, if yours is higher, you win, and if they are a tie, neither of us wins, and we each keep our bet.`3\"`n`n");
}

/** The fields of the dice form: this wager's one-use token. */
function game_dice_fields(): string {
    global $session;
    return resurrection_action_fields('game_dice',hash('sha256',(string)$session['user']['specialmisc']));
}

/** The box for a bet and "Roll", or with no gold his words in its place. */
function game_dice_box(string $url, string $typed, string $why): void {
    global $session;
    $gold=(int)$session['user']['gold'];
    if ($gold<=0) { resurrection_tavern_empty(); return; }
    resurrection_tavern_bet_box($url,game_dice_fields(),$typed,$why,$gold,
        resurrection_tavern_button('action','bet',resurrection_next_words((string)translate_inline('Roll')),'R',true,'rz-bet-have'));
}

/** Before a bet: his rules and his question, then the box; or what was wrong with a bet, over it. */
function game_dice_opening(string $url, ?string $problem, string $typed): void {
    global $session;
    $gold=(int)$session['user']['gold'];
    $why='';
    if ($problem==='purse' && $gold>0) {
        resurrection_tavern_purse($typed,$gold);
        $why=(string)translate_inline('How much do you bet?');
    } elseif ($gold>0) {
        resurrection_tavern_story([
            game_dice_rules(),
            resurrection_tavern_line("`3\"`!How much would you bet young %s?`3\"",[translate_inline($session['user']['sex']?"lady":"man")]),
        ]);
        if ($problem!==null) $why=(string)translate_inline('How much do you bet?');
        if ($problem==='room') $why.=' '.translate_inline("Your purse can't hold what you'd win.");
    }
    game_dice_box($url,$typed,$why);
}

/** A game in progress: your die, his still to come, the stake, "Keep the 4" and "Roll Again", then 1.1.2's words. */
function game_dice_playing(string $url, array $state): void {
    $dice=\Resurrection\Game\DiceGame::decode($state['data']);
    $which=translate_inline(match ($dice['tries']) { 1 => 'first', 2 => 'second', default => 'third' });
    $of=translate_inline(match ($dice['tries']) { 1 => 'First roll of three', 2 => 'Second roll of three', default => 'Third roll of three' });
    resurrection_tavern_table(
        [resurrection_tavern_die($dice['roll'],'rz-die-mine'), resurrection_shop_format('You rolled %s',[$dice['roll']]), (string)$of],
        [resurrection_tavern_no_die(), (string)translate_inline('The old man'), (string)translate_inline('Waits for you')]);
    resurrection_tavern_stake((int)$state['wager']);
    $buttons=resurrection_tavern_button('action','keep',resurrection_next_words(resurrection_shop_format('Keep the %s',[$dice['roll']])),'K',true,'rz-stake');
    if ($dice['tries']<3) $buttons.=resurrection_tavern_button('action','pass',resurrection_next_words((string)translate_inline('Roll Again')),'R',false,'rz-stake');
    resurrection_tavern_choices($url,game_dice_fields(),$buttons);
    resurrection_tavern_story([
        resurrection_tavern_line("You roll your %s die, and it comes up as `b%s`b`n`n",[$which,$dice['roll']]),
        resurrection_tavern_line("`3You have bet `^%s`3.",[$state['wager']]),
        resurrection_tavern_line("What do you do?").'`n`n',
        game_dice_rules(),
    ]);
}

/**
 * A game's end: both dice, the answer with the old man's last words and the number, the next bet, then his rolls as 1.1.2
 * told them, where this press made them.
 *
 * @param list<int> $thrown the old man's dice in order, or none when the game is only opened again
 */
function game_dice_end(string $url, array $state, array $thrown): void {
    global $session;
    $dice=\Resurrection\Game\DiceGame::decode($state['data']);
    $rolls=count($thrown);
    $of=translate_inline(match ($dice['tries']) { 1 => 'First roll of three', 2 => 'Second roll of three', default => 'Third roll of three' });
    $taken=$rolls===0 ? '' : (string)translate_inline(match ($rolls) { 1 => 'In one roll', 2 => 'In two rolls', default => 'In three rolls' });
    resurrection_tavern_table(
        [resurrection_tavern_die($dice['roll'],'rz-die-mine'), resurrection_shop_format('You rolled %s',[$dice['roll']]), (string)$of],
        [resurrection_tavern_die($dice['opponent']), resurrection_shop_format('He rolled %s',[$dice['opponent']]), $taken]);
    $bet=(int)$state['wager'];
    if ($state['result']==='win') {
        resurrection_tavern_answer((string)translate_inline('You Beat the Old Man!'),
            [resurrection_tavern_line("`n\"`7Aaarrgh!!!  How could the likes of you beat me?!?!?`0\" shouts the old man as he gives you the gold he owes.")],
            resurrection_tavern_gain($bet));
    } elseif ($state['result']==='loss') {
        resurrection_tavern_answer((string)translate_inline('The Old Man Wins'),
            [resurrection_tavern_line("`n\"`7Yeehaw, I knew the likes of you would never stand up to the likes of me!`0\" exclaims the old man as you hand him your `^%s`0 gold.",[$bet])],
            resurrection_tavern_gain(-$bet), true);
    } else {
        resurrection_tavern_answer((string)translate_inline('A Tie'),
            [resurrection_tavern_line("`n\"`7Yah... well, looks as though we tied.`0\" he says.")],
            [], false, (string)translate_inline('Your bet comes back'));
    }
    game_dice_box($url, $bet<=(int)$session['user']['gold'] ? (string)$bet : '', '');
    if ($rolls>0) resurrection_tavern_story(game_dice_told($dice['roll'],$thrown));
}

/**
 * His rolls, a line each, as 1.1.2 told them.
 *
 * @param list<int> $thrown
 * @return list<string>
 */
function game_dice_told(int $mine, array $thrown): array {
    $stick="\"`7I think I'll stick with that roll!`0\" he says.`n";
    $told=[
        resurrection_tavern_line("Your final roll was `b%s`b, the old man will now try to beat it:`n`n",[$mine]),
        resurrection_tavern_line("The old man rolls a %s...`n",[$thrown[0]]),
    ];
    if ($thrown[0]>$mine || $thrown[0]==6) $told[]=resurrection_tavern_line($stick);
    elseif (isset($thrown[1])) {
        $told[]=resurrection_tavern_line("The old man rolls again and gets a %s...`n",[$thrown[1]]);
        if ($thrown[1]>=$mine) $told[]=resurrection_tavern_line($stick);
        elseif (isset($thrown[2])) $told[]=resurrection_tavern_line("The old man rolls his final roll and gets a %s...`n",[$thrown[2]]);
    }
    return $told;
}
?>
