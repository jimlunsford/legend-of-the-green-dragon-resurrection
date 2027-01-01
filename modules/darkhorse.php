<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

function darkhorse_getmoduleinfo(){
	$info = array(
		"name"=>"Dark Horse Tavern",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
		"settings"=>array(
			"Dark Horse Tavern Settings,title",
			"tavernname"=>"Name of the tavern|Dark Horse Tavern",
		),
		"prefs-mounts"=>array(
			"Dark Horse Tavern Mount Preferences,title",
			"findtavern"=>"Can this mount find the tavern,bool|0",
		),
	);
	return $info;
}

function darkhorse_tavernmount() {
    require_once 'lib/darkhorse_entry.php';
    try { resurrection_darkhorse_mount_context(); return true; }
    catch (DomainException $error) { return false; }
}

function darkhorse_install(){
    module_addeventhook('forest', 'bundled:darkhorse-without-tavern-mount');
    module_addeventhook('travel', 'bundled:darkhorse-without-tavern-mount');
	$sql = "DESCRIBE " . db_prefix("mounts");
	$result = db_query($sql);
	while($row = db_fetch_assoc($result)) {
		if ($row['Field'] == "tavern") {
			debug("Migrating tavern for all mounts");
			$sql = "INSERT INTO " . db_prefix("module_objprefs") . " (modulename,objtype,setting,objid,value) SELECT 'darkhorse','mounts','findtavern',mountid,tavern FROM " . db_prefix("mounts");
			db_query($sql);
			debug("Dropping tavern field from mounts table");
			$sql = "ALTER TABLE " . db_prefix("mounts") . " DROP tavern";
			db_query($sql);
		}
	}
	module_addhook("forest");
	module_addhook("mountfeatures");
	module_addhook("moderate");
	return true;
}

function darkhorse_uninstall(){
	return true;
}

function darkhorse_dohook($hookname,$args){
	switch($hookname) {
	case "moderate":
		$args['darkhorse'] = get_module_setting("tavernname");
		break;
	case "mountfeatures":
		$tavern = get_module_objpref("mounts", $args['id'], "findtavern");
		$args['features']['Darkhorse']=$tavern;
		break;
	case "forest":
		if(darkhorse_tavernmount()) {
			// add the nav
			addnav("Other");
			$iname = get_module_setting("tavernname");
			require_once("lib/mountname.php");
			list($name, $lcname) = getmountname();
			$ride = "runmodule.php?module=darkhorse&op=enter";
			addnav(array("D?Take %s`0 to %s", $lcname, $iname), $ride);
			// The row is the press (maintenance task 65), bound to the rider and the mount.
			require_once 'lib/darkhorse_entry.php';
			resurrection_nav_press($ride, 'darkhorse-enter', resurrection_darkhorse_mount_context());
		}
		break;
	}
	return $args;
}

function darkhorse_checkday(){
    global $session;
	// Reset special-in just in case checkday kicks in.
	$session['user']['specialinc']="";
	checkday();
	// And now set it back.
	$session['user']['specialinc']="module:darkhorse";
}

function darkhorse_bartender($from){
    // Internal event-dispatch marker is not a player form field.
    unset($_POST['i_am_a_hack']);
	require_once 'lib/darkhorse_view.php';
	try { $what = \Resurrection\Http\Input::choice($_GET, 'what', ['', 'colors', 'enemies'], ''); }
    catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid request. Nothing was changed.'); }
	if ($what==="colors") darkhorse_colors($from);
	else darkhorse_ask($from, $what==="");
	resurrection_tavern_back($from."op=tavern");
}

/** "Learn About Colors": what to do, the colors, the box, then the barman's own words whole, as Cedrik's page has them. */
function darkhorse_colors(string $from): void {
	try { $testtext = \Resurrection\Http\Input::string($_POST, 'testtext'); }
	catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid text. Nothing was changed.'); }
	if (strlen($testtext)>4096) resurrection_darkhorse_refuse(400, 'Text too long. Nothing was changed.');
	rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline('Put a mark before your words and they take its color. It works wherever you talk.')) . '</p>');
	// Every mark his lesson names, his three more than Cedrik's among them.
	rawoutput(resurrection_inn_color_tiles([...RESURRECTION_INN_COLORS, ')', 'q', 'Q']));
	rawoutput('<p class="rz-hint rz-inn-phone">' . resurrection_plain_text(translate_inline("On a phone it's among the symbols. On an iPhone, hold the apostrophe key.")) . '</p>');
	// His lesson is one text, whose last line, "You can practice below:", stands over the box.
	$lesson = (string)translate("He continues, \"`%To do colorsh, here'sh what you need to do.  Firsht, you ushe a &#0096; mark (found right above the tab key) followed by 1, 2, 3, 4, 5, 6, 7, !, @, #, $, %, ^, &, ), q or Q.  Each of thoshe correshpondsh with a color to look like this: `n`1&#0096;1 `2&#0096;2 `3&#0096;3 `4&#0096;4 `5&#0096;5 `6&#0096;6 `7&#0096;7 `n`!&#0096;! `@&#0096;@ `#&#0096;# `\$&#0096;\$ `%&#0096;% `^&#0096;^ `&&#0096;& `n `)&#0096;) `q&#0096;q `Q&#0096;Q `n`% got it?`0\"`n  You can practice below:");
	$last = strrpos($lesson, '`n');
	[$lesson, $label] = $last === false ? [$lesson, ''] : [substr($lesson, 0, $last), trim(substr($lesson, $last + 2))];
	rawoutput(resurrection_inn_color_box($from."op=bartender&what=colors", $testtext, $label === '' ? (string)translate_inline('You can practice below:') : $label, 'Try'));
	rawoutput(resurrection_focus_marker('input'));
	addnav("",$from."op=bartender&what=colors");
	$pieces = explode('`n', $lesson);
	$told = [];
	foreach ($pieces as $place => $piece) {
		$piece .= $place === count($pieces) - 1 ? '' : '`n';
		// The samples keep their colors: they are the lesson.
		$told[] = [$piece, preg_match('/`.&#0096;/', $piece) === 1 ? 'samples' : 'html'];
	}
	resurrection_inn_story(array_merge([
		resurrection_tavern_line("The old man leans on the bar."),
		resurrection_tavern_line("\"`%Sho you want to know about colorsh, do you?`0\" he asks.`n`n"),
		resurrection_tavern_line("You are about to answer when you realize the question was rhetorical.`n`n"),
	], $told, [resurrection_tavern_line("`0`n`nThese colors can be used in your name, and in any conversations you have.")]), '', 'rz-tale rz-cavetale rz-barlesson');
}

/** What a name's press is bound to: the account, and who stands on the page. */
function darkhorse_ask_context(): string {
	global $session;
	$asked = $_SESSION['darkhorse_asked'] ?? [];
	return 'information:'.hash('sha256', json_encode([(int)$session['user']['acctid'], array_values((array)($asked['logins'] ?? []))], JSON_THROW_ON_ERROR));
}

/**
 * Whom a search names, every letter typed in order with anything between, a % or a _ being that letter; "" names everyone.
 * One more than the most shown, so that the page knows there are more.
 *
 * @return list<array<string,mixed>>
 */
function darkhorse_search(string $name): array {
	require_once 'lib/bank_authority.php';
	try { $search = resurrection_bank_search_pattern($name); }
	catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid search. Nothing was changed.'); }
	return db_query("SELECT acctid,name,race,level,login FROM " . db_prefix("accounts") . " WHERE (locked=0 AND name LIKE ? ESCAPE '|') ORDER BY level DESC LIMIT 101", true, [$search]);
}

/**
 * "Ask About an Enemy": the box and whom it finds, what he knows of one, and his talk. A name's "Ask" is the press that
 * buys, once; a GET buys nothing. $greet: the barman's own page, with his greeting.
 */
function darkhorse_ask(string $from, bool $greet): void {
	global $session, $REQUEST_URI;
	try { $who = \Resurrection\Http\Input::string($_GET, 'who'); }
	catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid name. Nothing was changed.'); }
	if (strlen($who)>25) resurrection_darkhorse_refuse(400, 'Invalid name. Nothing was changed.');
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	$answer = null; $typed = ''; $people = []; $searched = false;
	if ($who !== '') {
		if ($post) {
			resurrection_dead_consume('darkhorse_information', darkhorse_ask_context(), ['Return to the barman', $from.'op=bartender'], 'Ask About an Enemy');
			if (array_diff(array_keys($_POST),['csrf_token','action_token'])!==[]) resurrection_darkhorse_refuse(400, 'Unknown field. Nothing was changed.');
			$answer = resurrection_player_mutation(function () use ($who) {
				global $session;
				if ($session['user']['gold']<100) return ['broke' => true];
				$sql = "SELECT name,acctid,alive,location,maxhitpoints,gold,sex,level,weapon,armor,attack,race,defense,charm FROM " . db_prefix("accounts") . " WHERE login=? AND locked=0";
				$result = db_query($sql, true, [$who]);
				if (db_num_rows($result)===0) return ['nobody' => true];
				$row = modulehook("adjuststats", db_fetch_assoc($result));
				$amt=$session['user']['charm'];
				if ($amt == $row['charm']) $look = "ash ugly ash you are.`n";
				else if ($amt-10 > $row['charm']) $look = "`bmuch`b uglier shan you!`n";
				else if ($amt > $row['charm']) $look = "uglier shan you.`n";
				else if ($amt+10 < $row['charm']) $look = "`bmuch`b more beautiful shan you!`n";
				else $look = "more beautiful shan you.`n";
				$session['user']['gold']-=100;
				debuglog("spent 100 gold to learn about an enemy");
				return ['row' => $row, 'look' => $look];
			});
			// The same form sent again reaches this page's answer.
			if (is_string($REQUEST_URI) && $REQUEST_URI !== '') addnav('', $REQUEST_URI);
			$asked = $_SESSION['darkhorse_asked'] ?? [];
			if (is_string($asked['name'] ?? null)) {
				$typed = $asked['name'];
				$people = darkhorse_search($typed);
				$searched = true;
			} else $people = darkhorse_named($who);
		} else {
			$people = darkhorse_named($who);
			if ($people === []) $answer = ['nobody' => true];
		}
	} elseif (httpget('subop') === 'search') {
		try { $typed = \Resurrection\Http\Input::string($_POST, 'name'); }
		catch (InvalidArgumentException $error) { resurrection_darkhorse_refuse(400, 'Invalid search. Nothing was changed.'); }
		if (mb_strlen($typed, 'UTF-8')>50) resurrection_darkhorse_refuse(400, 'Invalid search. Nothing was changed.');
		$people = darkhorse_search($typed);
		$searched = true;
		if ($people === []) $answer = ['nobody' => true];
	}
	$many = count($people) > 100;
	$people = array_slice($people, 0, 100);
	$_SESSION['darkhorse_asked'] = ['name' => $searched ? $typed : null, 'logins' => array_column($people, 'login')];

	if (isset($answer['row'])) {
		$row = $answer['row'];
		$name = str_replace("s", "sh", $row['name']);
		$name = str_replace("S", "Sh", $name);
		resurrection_tavern_known($row);
		resurrection_tavern_story([
			resurrection_tavern_line("\"`7Well... letsh shee what I know about %s`7,`0\" he says...`n`n", [$name]),
			resurrection_tavern_line("`n`^%s`7 ish alsho ", [$row['name']]),
			resurrection_tavern_line($answer['look']),
		]);
	} elseif (isset($answer['broke'])) {
		resurrection_tavern_story([resurrection_tavern_line("\"`7Well... letsh shee what I know about cheapshkates like you,`0\" he says...`n`n")]);
		$joke = '';
		foreach ([
			"`4`bName:`b`6 Get some money`n", "`4`bLevel:`b`6 You're too broke`n", "`4`bHitpoints:`b`6 Probably more than you`n",
			"`4`bGold:`b`6 Definately richer than you`n", "`4`bWeapon:`b`6 Something good enough to lay the smackdown on you`n",
			"`4`bArmor:`b`6 Probably something more fashionable than you`n", "`4`bAttack:`b`6 Eleventy billion`n", "`4`bDefense:`b`6 Super Duper`n",
		] as $said) $joke .= '<li>' . resurrection_appoencode_closed(resurrection_shop_trim(resurrection_tavern_line($said))) . '</li>';
		rawoutput('<ul class="rz-tavern-joke">' . $joke . '</ul>');
	} elseif (isset($answer['nobody'])) {
		resurrection_tavern_story([resurrection_tavern_line("\"`7Eh..?  I don't know anyone named that.`0\"")]);
	}
	$again = $answer !== null || $searched || $who !== '';
	resurrection_tavern_name_box($from."op=bartender&what=enemies&subop=search", $typed, isset($answer['row']) || isset($answer['broke']), !$again);
	if ($many) resurrection_tavern_story([resurrection_tavern_line("`n`n\"`7Hey, whatsh you think yoush doin'.  That'sh too many namesh to shay.  I'll jusht tell you 'bout shome of them.`0`n")]);
	resurrection_tavern_people($people, $from, darkhorse_ask_context());
	$talk = [];
	if ($greet && !$again) {
		$dname = translate_inline($session['user']['sex']?"lasshie":"shon");
		$talk = [
			resurrection_tavern_line("The grizzled old man behind the bar reminds you very much of a strip of beef jerky.`n`n"),
			resurrection_tavern_line("\"`7Shay, what can I do for you %s?`0\" inquires the toothless fellow.", [$dname]),
			resurrection_tavern_line("\"`7Don't shee the likesh of your short too offen 'round theshe partsh.`0\"`n`n"),
		];
	}
	$talk[] = resurrection_tavern_line("\"`7Sho, you want to learn about your enemiesh, do you?  Who do you want to know about?  Well?  Shpeak up!  It only costs `^100`7 gold per person for information.`0\"");
	resurrection_tavern_story($talk);
}

/** The player of that login, if one he can tell of. @return list<array<string,mixed>> */
function darkhorse_named(string $login): array {
	return db_query("SELECT acctid,name,race,level,login FROM " . db_prefix("accounts") . " WHERE login=? AND locked=0", true, [$login]);
}

/** The old man: the question a bet asks, or a row for each game and his story. A POST walks away from the bet, once. */
function darkhorse_oldman(string $from, string $gameret): void {
	global $session, $REQUEST_URI;
	require_once 'lib/darkhorse_game.php';
	try {
		$wager = \Resurrection\Game\DarkHorseState::read((string)$session['user']['specialmisc'], (int)$session['user']['acctid']);
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
			resurrection_dead_consume('darkhorse_abandon', hash('sha256', (string)$session['user']['specialmisc']), ['Return to the old man', appendlink($gameret, 'op=oldman')], 'The Old Man');
			$game = \Resurrection\Http\Input::string($_POST, 'game');
			resurrection_player_mutation(function () use ($wager, $game) {
				global $session;
				$state = \Resurrection\Game\DarkHorseState::abandon($wager, (int)$session['user']['acctid'], $game);
				$session['user']['specialmisc'] = \Resurrection\Game\DarkHorseState::write($state, (int)$session['user']['acctid']);
			});
			$wager['active'] = false;
			// The same form sent again reaches this page's answer.
			if (is_string($REQUEST_URI) && $REQUEST_URI !== '') addnav('', $REQUEST_URI);
		}
		if (resurrection_darkhorse_bet($wager)) {
			resurrection_tavern_question($gameret, $wager);
			return;
		}
	} catch (DomainException|InvalidArgumentException $error) {
		resurrection_darkhorse_refuse(409, 'Invalid or inactive wager. Nothing was changed.');
	}
	darkhorse_checkday();
	addnav("Old Man");
	modulehook("darkhorsegame", array("return"=>$gameret));
	$c = navcount();
	rawoutput(resurrection_tavern_games());
	$lines = [
		resurrection_tavern_line("The old man looks up at you, his eyes sunken and hollow."),
		resurrection_tavern_line("His red eyes make it seem that he may have been crying recently so you ask him what is bothering him."),
		resurrection_tavern_line($session['user']['sex'] == SEX_MALE
			? "\"`7Aah, I met an adventurer in the woods, and figured I'd play a little game with her, but she won and took almost all of my money.`0\"`n`n"
			: "\"`7Aah, I met an adventurer in the woods, and figured I'd play a little game with him, but he won and took almost all of my money.`0\"`n`n"),
	];
	if ($c != 0) {
		$lines[] = resurrection_tavern_line("`0\"`7Say... why not do an old man a favor and let me try to win some of it back from you?");
		$lines[] = resurrection_tavern_line($c > 1 ? " I can play several games!`0\"" : " Shall we play a game?`0\"");
	}
	resurrection_tavern_story($lines);
	// Its own heading, or the way back would be pulled into the rows with the games.
	addnav("Other");
	resurrection_tavern_back($from."op=tavern");
}

/**
 * Leaving, from the room ('leave') or from outside ('leaveleave'): a POST leaves, once, and the page after it says so over
 * the forest's searches, or the road's way on. A GET keeps the way to press. A bet on the table is asked about first.
 */
function darkhorse_leaving(string $from, string $gameret, string $op): void {
	global $session;
	$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	$wager = resurrection_darkhorse_table();
	if ($wager !== []) {
		if ($post) http_response_code(409);
		resurrection_tavern_question($gameret, $wager);
		return;
	}
	if (!$post) {
		if ($op === 'leave') resurrection_tavern_room($from);
		else resurrection_tavern_outside($from, darkhorse_tavernmount());
		return;
	}
	$way = $op === 'leave' ? ['Return to the Main Room', appendlink($gameret, 'op=tavern')]
		: ($gameret === 'forest.php' ? ['Return to the forest', 'forest.php'] : ['Return to the road', $gameret]);
	resurrection_darkhorse_leave($from.'op='.$op, $way, resurrection_tavern_name());
	// Nothing of the player changes; the end is the events' (maintenance task 64), over what to do next.
	resurrection_event_begin($from);
	resurrection_event_counted(static function (): void {});
	if ($op === 'leave') {
		$lines = [
			resurrection_tavern_line("You duck out of the tavern, and wander into the thick foliage around you."),
			resurrection_tavern_line("That strange mist revisits you, making your mind buzz."),
			resurrection_tavern_line("The mist clears, and you find yourself again where you were before the mist first covered you."),
		];
		if(!darkhorse_tavernmount()) $lines[] = resurrection_tavern_line(" How exactly you got to the tavern is not exactly clear.");
		resurrection_event_ends((string)translate_inline('The Mist Clears'), $lines);
	} else resurrection_event_ends('', [resurrection_tavern_line("You decide that the tavern holds no appeal for you today.")]);
	resurrection_event_over();
	$session['user']['specialinc']="";
}

// The tavern met as a forest or road event, and its pages: each titled by resurrection_darkhorse_header() (lib/events.php).
function darkhorse_runevent($type, $link){
	global $session;
	$from = $link;
	$gameret = substr($link, 0, -1);
	$session['user']['specialinc']="module:darkhorse";
	require_once 'lib/darkhorse_view.php';
	// The way back, for the games and for a refusal (maintenance task 65: every page of the tavern's sets it).
	if (in_array($gameret, RESURRECTION_DARKHORSE_RETURNS, true)) $_SESSION['darkhorse_return'] = $gameret;

	$op = httpget('op');
	switch($op){
	case "":
	case "search":
		darkhorse_checkday();
		resurrection_tavern_outside($from, darkhorse_tavernmount());
		break;
	case "tavern":
		darkhorse_checkday();
		resurrection_tavern_room($from);
		break;
	case "tables":
		require_once("lib/commentary.php");
		addcommentary();
		// The talk, then the line that leads to it, as every place to talk has it, a period in place of its colon; a closed talk has no line.
		if (resurrection_talk_place("Etchings in the Table", "darkhorse", "Add your own etching")) {
			rawoutput("<div class='rz-daystory'>".resurrection_appoencode_closed((string)preg_replace('/:((?:`.|\s)*)\z/', '.', (string)translate("You examine the etchings in the table:`n`n")))."</div>");
		}
		resurrection_tavern_back($from."op=tavern");
		break;
	case "bartender":
		darkhorse_bartender($from);
		break;
	case "oldman":
		darkhorse_oldman($from, $gameret);
		break;
	case "leave":
	case "leaveleave":
		darkhorse_leaving($from, $gameret, $op);
		break;
	}
}

function darkhorse_run(){
    require_once 'lib/darkhorse_entry.php';
    if (($_GET['op'] ?? '')!=='enter') resurrection_darkhorse_refuse(400, 'Invalid tavern action. Nothing was changed.');
    $iname = (string)get_module_setting('tavernname');
    page_header('%s', $iname);
    if (resurrection_darkhorse_enter($iname)) {
        httpset('op','tavern');
        darkhorse_runevent('forest','forest.php?');
    }
    page_footer();
}
?>
