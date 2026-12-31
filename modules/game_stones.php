<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Game/StonesState.php';
// addnews ready
// mail ready
// translator ready
function game_stones_getmoduleinfo(){
	$info = array(
		"name"=>"Stones Game for DarkHorse",
		"author"=>"Eric Stevens",
		"version"=>"1.1",
		"category"=>"Darkhorse Game",
		"download"=>"core_module",
	);
	return $info;
}

function game_stones_install(){
	global $session;
	debug("Adding Hooks");
	module_addhook("darkhorsegame");
	return true;
}

function game_stones_uninstall(){
	output("Uninstalling this module.`n");
	return true;
}

function game_stones_dohook($hookname, $args){
	if ($hookname=="darkhorsegame"){
		$_SESSION['darkhorse_return'] = $args['return'];
		$ret = urlencode($args['return']);
		addnav("S?Play Stones Game",
				"runmodule.php?module=game_stones&ret=$ret");
	}
	return $args;
}

/** Whether nothing is left to draw: the bag is empty, or a pile has passed eight. */
function game_stones_done(array $stones): bool {
    return $stones['red'] + $stones['blue'] === 0 || $stones['player'] > 8 || $stones['oldman'] > 8;
}

function game_stones_run(){
    global $session;
    require_once 'lib/darkhorse_game.php';
    require_once 'lib/darkhorse_view.php';
    require_once 'src/Game/StonesGame.php';
    // Return locations are application-owned. Never reflect a submitted URL.
    $return = $_SESSION['darkhorse_return'] ?? '';
    if (!in_array($return, RESURRECTION_DARKHORSE_RETURNS, true) || ($session['user']['specialinc'] ?? '') !== 'module:darkhorse') {
        resurrection_darkhorse_refuse(403, 'Game unavailable. Nothing was changed.');
    }
    if (empty($session['loggedin']) || !is_module_active('darkhorse')) {
        resurrection_darkhorse_refuse(403, 'Game unavailable. Nothing was changed.');
    }
    $encoded = (string)$session['user']['specialmisc'];
    $context = hash('sha256', $encoded);
    try {
        $wager = \Resurrection\Game\DarkHorseState::read($encoded, (int)$session['user']['acctid']);
        // Another game's bet on the table is asked about; a form of this game's is refused.
        if (resurrection_darkhorse_bet($wager) && $wager['game'] !== 'game_stones') {
            if ($_SERVER['REQUEST_METHOD'] === 'GET') resurrection_tavern_question_page($wager);
            throw new DomainException('Wrong game.');
        }
        // A side chosen with no bet, which the code before maintenance task 65 stored, is no wager.
        if (($wager['stage'] ?? '') === 'choose') $wager = [];
        $stones = resurrection_darkhorse_bet($wager) ? \Resurrection\Game\StonesState::decode($wager['data']) : [];
    } catch (DomainException $error) {
        // Not the game's own page, whose GET reads the same state and would refuse it again: the Main Room.
        resurrection_darkhorse_refuse(409, 'Invalid Stones state. Nothing was changed.');
    }
    $url = 'runmodule.php?module=game_stones';
    // What this press drew and settled, or why the old man takes no bet.
    $played = null; $problem = null; $side = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        resurrection_dead_consume('game_stones', $context, ['Return to the game', $url], 'A Game of Stones');
        try {
            $action = \Resurrection\Http\Input::choice($_POST, 'action', ['choose','draw','settle'], '');
            if (array_diff(array_keys($_POST), ['action','csrf_token','action_token', ...($action === 'choose' ? ['side','bet'] : [])]) !== []) throw new DomainException('Unknown field.');
            $bet = 0;
            if ($action === 'choose') {
                if ($stones !== []) throw new DomainException('A bet is on the table.');
                $side = \Resurrection\Http\Input::choice($_POST, 'side', ['likepair','unlikepair'], '');
                if ($side === '') throw new InvalidArgumentException('Side required.');
                $problem = resurrection_tavern_bet_problem($_POST['bet'] ?? null, (int)$session['user']['gold']);
                if ($problem === null) $bet = \Resurrection\Http\Input::integer($_POST, 'bet', 0, 1);
            }
            if ($problem === null) {
                $played = resurrection_player_mutation(function () use ($stones, $wager, $action, $side, $bet) {
                    global $session;
                    $owner = (int)$session['user']['acctid'];
                    $gold = (int)$session['user']['gold'];
                    if ($action === 'choose') {
                        // One press: the side, the bet and the first pair, as three steps of the game.
                        $result = \Resurrection\Game\StonesGame::act([], $gold, 'choose', $side, 0, 'e_rand');
                        $result = \Resurrection\Game\StonesGame::act($result['state'], $result['gold'], 'bet', '', $bet, 'e_rand');
                        $result = \Resurrection\Game\StonesGame::act($result['state'], $result['gold'], 'draw', '', 0, 'e_rand');
                        $wager = \Resurrection\Game\DarkHorseState::start($wager, $owner, 'game_stones', $bet, \Resurrection\Game\StonesState::encode($result['state']));
                    } else {
                        $result = \Resurrection\Game\StonesGame::act($stones, $gold, $action, '', 0, 'e_rand');
                    }
                    $pair = $result['drawn'];
                    $shown = $action === 'settle' ? $stones : $result['state'];
                    // The last pair ends the game at once: it is drawn and settled together.
                    if (!$result['settled'] && game_stones_done($result['state'])) $result = \Resurrection\Game\StonesGame::act($result['state'], $result['gold'], 'settle', '', 0, 'e_rand');
                    $wager['data'] = \Resurrection\Game\StonesState::encode($result['state']);
                    if ($result['settled']) {
                        $wager['active']=false; $wager['settled']=true; $wager['stage']='complete';
                        $wager['result']=$result['change'] > 0 ? 'win' : ($result['change'] < 0 ? 'loss' : 'tie');
                    }
                    $session['user']['specialmisc'] = \Resurrection\Game\DarkHorseState::write($wager, $owner);
                    $session['user']['gold'] = $result['gold'];
                    return ['shown' => $shown, 'pair' => $pair, 'settled' => $result['settled'], 'change' => $result['change'], 'bet' => (int)$wager['wager']];
                });
                $stones = $played['settled'] ? [] : $played['shown'];
            }
        } catch (InvalidArgumentException|DomainException $error) {
            resurrection_darkhorse_game_refuse(400, 'Invalid Stones action. Nothing was changed.', 'game_stones', 'A Game of Stones');
        } catch (RuntimeException $error) { resurrection_darkhorse_game_refuse(503, 'Game temporarily unavailable. Nothing was changed.', 'game_stones', 'A Game of Stones'); }
        if ($problem !== null) http_response_code(400);
    } elseif (isset($_GET['side']) || isset($_GET['bet']) || isset($_GET['action'])) {
        resurrection_darkhorse_game_refuse(403, 'Use the game form. Nothing was changed.', 'game_stones', 'A Game of Stones');
    }
    resurrection_tavern_game_page('A Game of Stones', $return, $url);
    if ($problem !== null) game_stones_opening($url, $problem, is_string($_POST['bet'] ?? null) ? $_POST['bet'] : '', $side);
    elseif ($played !== null && $played['settled']) game_stones_end($url, $played);
    elseif ($stones !== []) game_stones_playing($url, $stones, $played['pair'] ?? []);
    else game_stones_opening($url, null, '', '');
    resurrection_tavern_other_games($return);
    page_footer();
}

/** The old man's rules, as 1.1.2 had them. */
function game_stones_rules(): string {
    return resurrection_tavern_line("`3The old man explains his game, \"`7I have a bag with 6 red stones, and 10 blue stones in it.  You can choose between 'like pair' or 'unlike pair.'  I will then draw out pairs of stones two at a time.  If they are the same color as each other, they go to which ever of us is 'like pair,' and otherwise they go to which ever of us is 'unlike pair.'  Whoever has the most stones at the end will win.  If we have the same number, then it is a draw, and no one wins.`3\"");
}

/** The fields of a stones form: this wager's one-use token. */
function game_stones_fields(): string {
    global $session;
    return resurrection_action_fields('game_stones', hash('sha256', (string)$session['user']['specialmisc']));
}

/** The box for a bet and the two sides that send it, or with no gold his words in their place. */
function game_stones_box(string $url, string $typed, string $why): void {
    global $session;
    $gold = (int)$session['user']['gold'];
    if ($gold <= 0) { resurrection_tavern_empty(); return; }
    $like = resurrection_tavern_button('side', 'likepair', resurrection_next_words((string)translate_inline('Like Pairs'), (string)translate_inline('Same colors are yours')), 'L', true, 'rz-bet-have');
    $unlike = resurrection_tavern_button('side', 'unlikepair', resurrection_next_words((string)translate_inline('Unlike Pairs'), (string)translate_inline('Different colors are yours')), 'U', false, 'rz-bet-have');
    // The first submit button of a form is what Enter presses: a side is a choice, so Enter presses neither.
    resurrection_tavern_bet_box($url, game_stones_fields() . '<button type="submit" disabled hidden></button><input type="hidden" name="action" value="choose">',
        $typed, $why, $gold, '', '<div class="rz-fightbar rz-cavebar">' . $like . $unlike . '</div>');
}

/**
 * Before a bet: the box with its two sides, then his rules; or the box with what was wrong with a bet, the side pressed in 1.1.2's line, then
 * his words about the purse. The box comes first since maintenance task 89b: on a phone the rules took the first screen.
 */
function game_stones_opening(string $url, ?string $problem, string $typed, string $side): void {
    global $session;
    $gold = (int)$session['user']['gold'];
    $why = '';
    if ($problem !== null && $gold > 0) {
        $mine = translate_inline($side === 'likepair' ? 'Like' : 'Unlike');
        $theirs = translate_inline($side === 'likepair' ? 'unlike' : 'like');
        $asks = resurrection_tavern_line("`3\"`7%s pair for you, and %s pair for me it is then!  How much do you bet?`3\"", [$mine, $theirs]);
        $why = (string)full_sanitize($asks) . ($problem === 'room' ? ' ' . translate_inline("Your purse can't hold what you'd win.") : '');
    }
    game_stones_box($url, $typed, $why);
    if ($gold > 0 && $problem === null) resurrection_tavern_story([game_stones_rules()]);
    elseif ($gold > 0 && $problem === 'purse') resurrection_tavern_purse($typed, $gold);
}

/**
 * 1.1.2's four lines about the pair drawn, the piles and the bag.
 *
 * @param list<string> $pair
 * @return list<string>
 */
function game_stones_told(array $stones, array $pair): array {
    $names = ['red' => translate_inline("`\$red`3"), 'blue' => translate_inline("`!blue`3")];
    $lines = [];
    if ($pair !== []) {
        $yours = ($stones['side'] === 'likepair') === ($pair[0] === $pair[1]);
        $lines[] = resurrection_tavern_line("`3The old man reaches into his bag and withdraws two stones.");
        $lines[] = resurrection_tavern_line("They are %s and %s.  Your bet is `^%s`3.`n`n", [$names[$pair[0]], $names[$pair[1]], $stones['bet']]);
        $lines[] = resurrection_tavern_line("Since you are %s pairs, the old man places the stones in %s pile.`n`n",
            [translate_inline($stones['side'] === 'likepair' ? 'like' : 'unlike'), translate_inline($yours ? 'your' : 'his')]);
    }
    $lines[] = resurrection_tavern_line("You currently have `^%s`3 stones in your pile, and the old man has `^%s`3 stones in his.`n`n", [$stones['player'], $stones['oldman']]);
    $lines[] = resurrection_tavern_line("There are %s %s stones and %s %s stones in the bag yet.", [$stones['red'], $names['red'], $stones['blue'], $names['blue']]) . '`n`n';
    return $lines;
}

/**
 * A game in progress: the pair he drew with this press, the piles, the stake and one button. Opened again, the pair is not
 * stored and is not shown.
 *
 * @param list<string> $pair
 */
function game_stones_playing(string $url, array $stones, array $pair): void {
    if ($pair !== []) resurrection_tavern_pair($pair, ($stones['side'] === 'likepair') === ($pair[0] === $pair[1]));
    resurrection_tavern_piles((int)$stones['player'], (int)$stones['oldman'], (int)$stones['red'], (int)$stones['blue']);
    resurrection_tavern_stake((int)$stones['bet']);
    $done = game_stones_done($stones);
    resurrection_tavern_choices($url, game_stones_fields(), resurrection_tavern_button('action', $done ? 'settle' : 'draw',
        resurrection_next_words((string)translate_inline($done ? 'See Who Won' : 'Draw the Next Pair')), $done ? 'W' : 'D', true, 'rz-stake'));
    $told = game_stones_told($stones, $pair);
    $told[] = game_stones_rules();
    resurrection_tavern_story($told);
}

/**
 * A game's end: the last pair, the piles, the answer in 1.1.2's words with the number, the next bet, then what was said of
 * the pair.
 *
 * @param array<string,mixed> $played what this press drew and settled
 */
function game_stones_end(string $url, array $played): void {
    global $session;
    $stones = $played['shown'];
    $pair = $played['pair'];
    $bet = (int)$played['bet'];
    $change = (int)$played['change'];
    if ($pair !== []) resurrection_tavern_pair($pair, ($stones['side'] === 'likepair') === ($pair[0] === $pair[1]));
    resurrection_tavern_piles((int)$stones['player'], (int)$stones['oldman'], (int)$stones['red'], (int)$stones['blue']);
    if ($change > 0) {
        resurrection_tavern_answer((string)translate_inline('You Beat the Old Man!'),
            [resurrection_tavern_line("`3Having defeated the old man at his game, you claim your `^%s`3 gold.", [$change])], resurrection_tavern_gain($change));
    } elseif ($change < 0) {
        resurrection_tavern_answer((string)translate_inline('The Old Man Wins'),
            [resurrection_tavern_line("`3Having defeated you at his game, the old man claims your `^%s`3 gold.", [-$change])], resurrection_tavern_gain($change), true);
    } else {
        resurrection_tavern_answer((string)translate_inline('A Tie'), [resurrection_tavern_line("`3Having tied the old man, you call it a draw.")], [], false,
            (string)translate_inline('Your bet comes back'));
    }
    game_stones_box($url, $bet <= (int)$session['user']['gold'] ? (string)$bet : '', '');
    if ($pair !== []) resurrection_tavern_story(game_stones_told($stones, $pair));
}
?>
