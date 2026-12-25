<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
/*
Deimos'  Haberdashery
Author:  Red Yates aka Deimos
Date:    8/10/2004
Version: 2.6 (3/14/2005)

A hat store for users to spend excess gold on hats.
The hats serve no game purpose and are completely a luxury.

Version 1.5:
First Public Release

Version 1.6:
Removed Hatsize userpref, instead always calculating size on the fly.

Version 2.0:
Added Customer Listing (Hall of Fame style).
And an option for depreciating of hats on DK (defaults to off).

Version 2.1:
Some fixes and translator and addnews ready, courtesy of Kendaer.

Version 2.2:
Added option for chosing which villages for the Haberdashery
to show in, with much assist from Saucy and Kendaer
This requires .9.8-prerelease.4 or up!

Version 2.25: Minor typo/color fixes, and improved translation friendliness.
Version 2.3:
Fixed some loopholes on hats going under the starting size.
From now on such hats disappear, especially from the hat list.
Changed village nav to D instead of H (to not conflict with Healer)

Version 2.31:
Fixed the last fix.

Version 2.4:
Changed improvemin setting into a range, changed increments
in improvemin and losepersent to 1.
Suggest that improvemin be higher than losepersent, by 10%.
Tried to make use of a new hook to dynamically change hatsize
when hatgold is edited in user editor.
Kendaer fixed this, using an existing hook. Yay Kendaer.

Version 2.41:
Changed hattypes into an array/array_rand.

Version 2.5:
At some point I started using a hatsize pref again, now it's fully
utilitzed, and it is only recalculated when hatgold could have changed.

Version 2.6:
Removed option to have the Haberdashery in any city, because Deimos loves the bustle of the capital.

*/

/*
Resurrection (maintenance task 26, docs/history/maintenance/MAINT26-20261219.md): the archive's version 2.6, file sha256
596c28b48243cdd6b0dff4d00e12e549105da8958b1bba36444886f3430bd194, brought to docs/MODULE-AUTHOR-GUIDE.md's rules. Its
text, names, credit, settings, defaults and hat sizes are 2.6's. What changed, and why, is in docs/CHANGES-FROM-1.1.2.md:
buying and upgrading are POSTs with the form token and a one-use action token, each one transaction; the amount is a
whole number (0 or nothing only where "spend all" is on); the customer list's query takes bound values; the list fits a
phone's width with no inline presentation; and three settings are declared so the settings form can read and bound
them (the multiplier was a "float", which the form refuses).
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");

function haberdasher_getmoduleinfo(){
	$info = array(
		"name"=>"Deimos' Haberdashery",
		"author"=>"`\$Red Yates",
		"version"=>"2.6",
		"category"=>"Village",
		"download"=>"core_module",
		"settings"=>array(
			"Haberdasher Settings,title",
			"improvemin"=>"Minimum percent to improve hat,range,0,100,1|10",
			// Resurrection: bounded from 1 (a price of 0 or less breaks the size, a logarithm of the price).
			"lowesthat"=>"Price for size 1 hat,int,1,2147483647|1000",
			// Resurrection: 2.6 declared "float", a type the settings form refuses; above 1, or every size divides by 0.
			"sizebase"=>"Hatsize multiplier: each level is the previous level times this,floatrange,1.01,10,.01|1.1",
			"spendall"=>"Users can spend all their gold on their hat,bool|0",
			"losepercent"=>"Percent of hat worth lost on DK (0 for off),range,0,100,1|0",
			// Resurrection: bounded from 1 (0 had the list's pages loop for ever). The space before "int" is 2.6's.
			"perpage"=>"Players to show per page in Deimos' Customer List, int,1,2147483647|50",
			),
		"prefs"=>array(
			"Haberdasher User Preferences,title",
			"hatgold"=>"Player's hat is worth,int|0",
			"hatsize"=>"Player's hat is size,int|0",
			"Editing the size directly won't work as it's immediately recalculated based on worth.,note"
			)
		);
	return $info;
}

function haberdasher_install(){
	module_addhook("village");
	module_addhook("biostat");
	module_addhook("dragonkilltext");
	module_addhook("validateprefs");
	return true;
}

function haberdasher_uninstall(){
	return true;
}

function haberdasher_dohook($hookname, $args){
	global $session;
	switch($hookname){
	case "village":
		if ($session['user']['location'] == getsetting("villagename", LOCATION_FIELDS)){
			tlschema($args['schemas']['marketnav']);
			addnav($args["marketnav"]);
			tlschema();
			addnav("D?Deimos' Haberdashery","runmodule.php?module=haberdasher");
		}
		break;
	case "biostat":
		// Only a size the game can read is shown.
		$hatsize = haberdasher_stored_size((int)$args['acctid']);
		if ($hatsize){
			resurrection_bio_number("Hat size", (string)$hatsize);
		}
		break;
	case "dragonkilltext":
		// Inside the Dragon's own transaction (lib/dragon_outcomes.php), where a refusal would undo the kill for every
		// player. A hat is a luxury and 2.6 never refused a kill: settings or a worth the game cannot read leave the hat
		// exactly as it is, the failure is logged (its class, file and line, no player value), and the kill goes on.
		// The worth is read only where some of it is lost (with 0 percent, 2.6 left it alone).
		$id = (int)$session['user']['acctid'];
		try {
			$settings = haberdasher_settings();
			$hatgold = $settings['losepercent'] > 0 ? haberdasher_worth($id) : 0;
		} catch (DomainException $error) {
			\Resurrection\Http\FailureLog::record($error);
			break;
		}
		$losepercent=$settings['losepercent'];
		if ($losepercent > 0){
			if ($hatgold > 0){
				$losepercent/=100;
				$loseamount=floor($hatgold*$losepercent);
				$hatgold-=$loseamount;
				if ($hatgold <= $settings['lowesthat']) {
					output("`n`nYou find a hat nearby, but it's too badly burnt to be worth wearing.");
					$hatgold = 0;
				}else{
					output("`n`nYou find a hat nearby, somewhat burnt, but still wearable.");
				}
				set_module_pref("hatgold",(int)$hatgold,"haberdasher",$id);
				haberdasher_sizecalc($id, $settings);
			}
		}
		break;
	case "validateprefs":
		if (isset($args['hatsize'])){
			if (is_numeric($args['hatsize'])){
				if (isset($args['hatgold'])) {
					try {
						$hatsize = haberdasher_rawsizecalc($args['hatgold'], haberdasher_settings());
					} catch (DomainException $error) {
						$args['validation_error'] = "Deimos' Haberdashery's settings cannot be read, so the hat was not changed.";
						break;
					}
					// The user editor stores what this returns as text (resurrection_user_module_save()).
					if ($hatsize == 0) {
						$args['hatgold'] = "0";
					}
					$args['hatsize'] = (string)$hatsize;
				}
			}
		}
		break;
	}
	return $args;
}

/**
 * The haberdashery's settings, each checked against its declaration (resurrection_settings_rules()), read with locks
 * for a purchase. A stored value the declaration refuses closes the shop: DomainException.
 *
 * @return array{improvemin:int,lowesthat:int,sizebase:float,spendall:bool,losepercent:int,perpage:int}
 */
function haberdasher_settings(bool $lock = false): array {
	require_once 'lib/typed_editor.php';
	$schema = \Resurrection\Http\SettingDescriptor::declare(haberdasher_getmoduleinfo()['settings']);
	$values = resurrection_settings_values('haberdasher', $lock);
	try {
		resurrection_settings_rules('haberdasher', $schema, $values);
	} catch (InvalidArgumentException $error) {
		throw new DomainException('Invalid haberdasher settings.', 0, $error);
	}
	$value = static fn (string $key): string => (string)($values[$key] ?? $schema[$key]['default']);
	return [
		'improvemin'=>(int)$value('improvemin'),
		'lowesthat'=>(int)$value('lowesthat'),
		'sizebase'=>(float)$value('sizebase'),
		'spendall'=>$value('spendall') === '1',
		'losepercent'=>(int)$value('losepercent'),
		'perpage'=>(int)$value('perpage'),
	];
}

/** What a player's hat is worth: a whole number of gold from 0. Anything else stored is refused (DomainException). */
function haberdasher_worth(int $id): int {
	$raw = get_module_pref("hatgold", "haberdasher", $id);
	if ($raw === null || $raw === '') return 0;
	if (!is_int($raw) && !is_string($raw)) throw new DomainException('Invalid hat worth.');
	$worth = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0, 'max_range'=>2147483647]]);
	if ($worth === false) throw new DomainException('Invalid hat worth.');
	return $worth;
}

/**
 * The size stored for a player's hat, a whole number from 0. When what is stored is not one: 0 for the bio page, which
 * then shows no hat, or with $strict a refusal (DomainException), as for the worth.
 */
function haberdasher_stored_size(int $id, bool $strict = false): int {
	$raw = get_module_pref("hatsize", "haberdasher", $id);
	if ($raw === null || $raw === '') return 0;
	$size = (is_int($raw) || is_string($raw)) ? filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]) : false;
	if ($size === false && $strict) throw new DomainException('Invalid hat size.');
	return $size === false ? 0 : $size;
}

/** 2.6's size for a hat worth $gold: 0 below the starting price, else one more for each multiple of the multiplier. */
function haberdasher_rawsizecalc($gold, ?array $settings = null){
	$settings ??= haberdasher_settings();
	$base=$settings['sizebase'];
	$start=$settings['lowesthat'];
	if (!is_numeric($gold) || $gold < $start) return 0;
	return (int)floor((log($gold)-log($start))/log($base))+1;
}

function haberdasher_sizecalc($id, ?array $settings = null){
	$total=haberdasher_worth((int)$id);
	$hatsize = haberdasher_rawsizecalc($total, $settings);
	if ($hatsize == 0) {
		set_module_pref("hatgold",0,"haberdasher",$id);
	}
	set_module_pref("hatsize",$hatsize,"haberdasher",$id);
	return $hatsize;
}

/** A refusal whose message the player is shown (haberdasher_run()); any other DomainException gets the general one. */
function haberdasher_refusal(string $message): DomainException {
	return new DomainException($message, 2600);
}

/**
 * The gold the player typed ($post['amount']): a whole number from 1, or, where "spend all" is on, 0 or nothing, which
 * mean all of it (returned as 0). Anything else is refused: InvalidArgumentException.
 *
 * @param array<array-key,mixed> $post
 */
function haberdasher_amount(array $post, bool $spendall): int {
	$raw = $post['amount'] ?? '';
	if (!is_string($raw)) throw new InvalidArgumentException('Invalid hat amount.');
	if ($raw === '') {
		if ($spendall) return 0;
		throw new InvalidArgumentException('No hat amount.');
	}
	$amount = \Resurrection\Http\Input::integer(['amount'=>$raw], 'amount', 0, $spendall ? 0 : 1);
	return $amount;
}

/**
 * Buys ($kind "buy") or upgrades ($kind "upgrade") the signed-in player's hat with $amount gold (0: all of it, where
 * "spend all" is on), in one transaction with the account, the module's settings and the player's hat locked: the gold
 * is taken and the hat set together, or nothing is. 2.6's refusals change nothing and are told in the story: "nogold",
 * "toomuch" and "toolittle". A refusal of the request itself is a DomainException.
 *
 * @return array{result:string,amount:int,size:int,worth:int,starting:int,improvemin:int}
 */
function haberdasher_purchase(string $kind, int $amount): array {
	require_once 'lib/player_mutation.php';
	if (!in_array($kind, ['buy', 'upgrade'], true) || $amount < 0) throw new InvalidArgumentException('Invalid hat purchase.');
	return resurrection_player_mutation(function () use ($kind, $amount): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, ['haberdasher']);
		if (count($active) !== 1 || (int)$active[0]['active'] !== 1 || empty($session['user']['alive'])) throw new DomainException('The haberdashery is closed.');
		$settings = haberdasher_settings(true);
		db_query('SELECT setting FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? FOR UPDATE', true, ['haberdasher', $id]);
		unset($GLOBALS['module_prefs'][$id]['haberdasher']);
		$worth = haberdasher_worth($id);
		$size = haberdasher_stored_size($id, true);
		if ($kind === 'buy' && $size >= 1) throw haberdasher_refusal('You did not buy a hat: you already have one. Nothing was changed.');
		if ($kind === 'upgrade' && $size < 1) throw haberdasher_refusal('You did not upgrade your hat: you do not have one. Nothing was changed.');
		if ($amount === 0 && !$settings['spendall']) throw new DomainException('No hat amount.');
		$gold = (int)$session['user']['gold'];
		if ($amount === 0) $amount = $gold;
		$result = ['amount'=>$amount, 'size'=>$size, 'worth'=>$worth, 'starting'=>$settings['lowesthat'], 'improvemin'=>$settings['improvemin']];
		$least = $kind === 'buy' ? $settings['lowesthat'] : $worth * ($settings['improvemin'] / 100);
		if ($gold == 0) return ['result'=>'nogold'] + $result;
		if ($amount > $gold) return ['result'=>'toomuch'] + $result;
		if ($amount < $least) return ['result'=>'toolittle'] + $result;
		if ($kind === 'buy') {
			$newworth = $amount;
		} else {
			$newworth = $worth + $amount;
			if ($newworth > 2147483647) throw haberdasher_refusal('You did not upgrade your hat: a hat can be worth at most 2147483647 gold. Nothing was changed.');
			// 2.6 took the gold and threw the hat away when it stayed below the starting price (raised since it was bought).
			if ($newworth < $settings['lowesthat']) throw haberdasher_refusal(sprintf('You did not upgrade your hat: it would still be worth less than %s gold, the price of the basic model. Nothing was changed.', $settings['lowesthat']));
		}
		$session['user']['gold'] -= $amount;
		debuglog($kind === 'buy' ? "spent $amount gold buying a hat." : "spent $amount gold upgrading their hat.");
		set_module_pref("hatgold", $newworth, "haberdasher", $id);
		$size = haberdasher_sizecalc($id, $settings);
		return ['result'=>$kind === 'buy' ? 'bought' : 'upgraded', 'size'=>$size, 'worth'=>haberdasher_worth($id)] + $result;
	});
}

/**
 * One page of Deimos' Customer List, biggest hats first: the number of hats over size 0, the page shown (a page past
 * the last shows the last), its first row's offset and its rows.
 *
 * @return array{total:int,page:int,offset:int,rows:list<array<string,mixed>>}
 */
function haberdasher_listing(int $page, int $perpage): array {
	if ($page < 1 || $perpage < 1) throw new InvalidArgumentException('Invalid customer list page.');
	$count = db_query("SELECT COUNT(*) AS c FROM " . db_prefix("module_userprefs") . " WHERE modulename=? and value>0 and setting=?", true, ['haberdasher', 'hatsize']);
	$total = (int)($count[0]['c'] ?? 0);
	$page = min($page, max(1, intdiv($total + $perpage - 1, $perpage)));
	$offset = ($page - 1) * $perpage;
	$rows = db_query("SELECT prefs.userid, (prefs.value+0) AS hatsize, users.name, users.sex, users.race FROM ".db_prefix("module_userprefs")." AS prefs, ".db_prefix("accounts")." AS users WHERE prefs.setting=? AND prefs.value>0 AND prefs.modulename=? AND prefs.userid=users.acctid ORDER BY (prefs.value+0) DESC, prefs.userid ASC LIMIT ?,?",
		true, ['hatsize', 'haberdasher', $offset, $perpage]);
	return ['total'=>$total, 'page'=>$page, 'offset'=>$offset, 'rows'=>array_values($rows)];
}

/**
 * A refused request in the game's frame, with one way out: $url, a haberdashery page whose GET only shows it (its own
 * page by default), or with null the village; the Shades for the dead.
 */
function haberdasher_refuse(int $status, string $message, ?string $url = 'runmodule.php?module=haberdasher'): never {
	global $session;
	$way = ($url === null || empty($session['user']['alive'])) ? null : ['H?Return to Haberdashery', $url];
	resurrection_refuse_page($status, $message, "Deimos' Haberdashery", $message, $way);
}

/** The buy and upgrade pages' form (2.6's, with a label, the form token and an action token). */
function haberdasher_form(string $kind, string $button, bool $spendall): void {
	global $session;
	$url = $kind === 'buy' ? "runmodule.php?module=haberdasher&op=bought" : "runmodule.php?module=haberdasher&op=upgraded";
	resurrection_label_open('haberdasher-amount');
	output("`7How much gold do you want to spend on your hat?`n");
	resurrection_label_close();
	addnav("", $url);
	rawoutput("<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST'>");
	rawoutput(resurrection_action_fields('haberdasher-' . $kind, (string)$session['user']['acctid']));
	rawoutput("<input name='amount'" . resurrection_control_id('haberdasher-amount') . " inputmode='numeric'>");
	rawoutput("<input type='submit' class='" . resurrection_button_class(true) . "' value='" . htmlspecialchars($button, ENT_QUOTES, 'UTF-8') . "'>");
	rawoutput("</form>");
	if ($spendall) {
		output("`i`7Enter 0 or nothing to spend all your gold on your hat.`i");
	}
}

function haberdasher_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	$uid=$session['user']['acctid'];
	$op = httpget('op');
	try {
		$settings = haberdasher_settings();
		$hatsize = haberdasher_stored_size((int)$uid, true);
		haberdasher_worth((int)$uid);
	} catch (DomainException $error) {
		haberdasher_refuse(409, "Deimos' Haberdashery is closed. Nothing was changed.", null);
	}
	$purchase = null;
	if ($op == "bought" || $op == "upgraded") {
		$kind = $op == "bought" ? "buy" : "upgrade";
		$did = $kind == "buy" ? "You did not buy a hat" : "You did not upgrade your hat";
		resurrection_consume_action('haberdasher-' . $kind, (string)$uid);
		try {
			$amount = haberdasher_amount($_POST, $settings['spendall']);
		} catch (InvalidArgumentException $error) {
			$form = $kind == "buy" ? "runmodule.php?module=haberdasher&op=buy" : "runmodule.php?module=haberdasher&op=upgrade";
			haberdasher_refuse(400, $did . ($settings['spendall']
				? ": the gold to spend must be a whole number, or nothing to spend all your gold. Nothing was changed."
				: ": the gold to spend must be a whole number from 1. Nothing was changed."), $form);
		}
		try {
			$purchase = haberdasher_purchase($kind, $amount);
		} catch (DomainException | InvalidArgumentException $error) {
			haberdasher_refuse(409, $error->getCode() === 2600 ? $error->getMessage() : $did . ". Nothing was changed.");
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			haberdasher_refuse(500, $did . ". Nothing was changed.");
		}
	}
	$spendall=$settings['spendall'];
	$perpage = $settings['perpage'];
	page_header("Deimos' Haberdashery");
	output("`c`b`\$Deimos' Haberdashery`b`c");
	$starting=$settings['lowesthat'];
	if ($op=="buy") {
		output("`7\"`3I think I'd like to buy a hat,`7\" you say.`n`n");
		output("`\$Deimos`7 says, \"`\$Good plan. Everyone should have a hat, especially you.`7\"`n`n");
		output("You ask him, \"`3What would a hat do?`7\"");
		output("You expect it'd look rather charming, or maybe help you defend yourself.`n`n");
		output("`\$Deimos`7 gives you a look, then answers, \"`\$Why, it sits on your head, of course.");
		output("What else would it do?");
		output("My hats are a luxury, you see.");
		output("Well, I suppose you could compare your hat to others, and see whose is the grandest.");
		output("Hats start at `^%s `\$gold, for the basic model.`7\"`n`n", $starting);

		haberdasher_form('buy', translate_inline("Buy Hat"), $spendall);
		addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
		addnav("L?View Deimos' Customer List","runmodule.php?module=haberdasher&op=listing");
		villagenav();
	}elseif($op=="bought"){
		if ($purchase['result']=="nogold"){
			output("`\$Deimos`7 stares at you blankly, as you don't have any gold, then walks off to do more important things.");
		}elseif ($purchase['result']=="toomuch"){
			output("`\$Deimos`7 stares at you blankly, as you don't have that much gold, then walks off to do more important things.");
		}elseif($purchase['result']=="toolittle"){
			output("`\$Deimos`7 looks at you pointedly and says, \"`\$I thought we went over this,`7\" then walks off to do more important things.`n`n");
			output("`7You need to spend at least `^%s`7 gold on a hat.", $purchase['starting']);
		}else{
			output("`\$Deimos`7 quickly and skillfully fashions you a hat as you try and follow what he is doing.");
			output("When he is done he hands the hat to you and watches you don it.");
			output("\"`\$Wonderful hat, if I do say so myself. Which I do.");
			output("You'll surely have some bragging rights with a hat like that,`7\" he says, mostly to himself.`n`n");
			output("You pay `\$Deimos`7 his `^%s `7gold and are now the proud owner of a size `@%s `7hat.",$purchase['amount'], $purchase['size']);

			addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
			addnav("L?View Deimos' Customer List","runmodule.php?module=haberdasher&op=listing");
		}
		villagenav();
	}elseif($op=="upgrade"){
		output("`7You inform `\$Deimos`7 that you want a bigger hat.`n`n");
		output("`\$Deimos`7 looks at you and your hat and says, \"`\$I suppose you're right.");
		output("Your hat, grand as it is, could stand some improving.");
		output("I'll tell you what, I'll do just that, just let me know how much to improve it.");
		output("Bear in mind, I won't keep doing this bit by bit, as I'm quite busy.");
		$impmin = $settings['improvemin'];
		output("You'll have to spend at least %s percent of what you've already spent on your hat to make it worth my doing.`7\"`n`n", $impmin);
		// The size the hat's worth gives, as 2.6 showed it; a GET page stores nothing (2.6 stored it here).
		$worth = haberdasher_worth((int)$uid);
		$hatsize=haberdasher_rawsizecalc($worth, $settings);
		output("`7Your size `@%s `7hat is worth `^%s `7gold so far.`n`n", $hatsize, $worth);
		haberdasher_form('upgrade', translate_inline("Upgrade Hat"), $spendall);
		addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
		addnav("L?View Deimos' Customer List","runmodule.php?module=haberdasher&op=listing");
		villagenav();
	}elseif($op=="upgraded"){
		if ($purchase['result']=="nogold"){
			output("`\$Deimos`7 stares at you blankly, as you don't have any gold, then walks off to do more important things.");
		}elseif ($purchase['result']=="toomuch"){
			output("`\$Deimos`7 stares at you blankly, as you don't have that much gold, then walks off to do more important things.");
		}elseif ($purchase['result']=="toolittle"){
			output("`\$Deimos`7 looks at you pointedly and says, \"`\$I thought we went over this,`7\" then walks off to do more important things.`n`n");
			$impmin = $purchase['improvemin'];
			output("`7You need to improve your hat by at least %s percent.",$impmin);
		}else{
			output("`\$Deimos`7 takes your hat and sets to work quickly and skillfully improving it.");
			output("In what seems to be a lot less time than it should take, your hat is ready to be donned again.");
			output("`\$Deimos`7 hands your hat back to you, better than ever.");
			output("\"`\$I didn't think I could improve on my own work, but here I am, doing it again,`7\" he comments, mostly to himself.`n`n");
			$worth = $purchase['worth'];
			output("You pay `\$Deimos`7 his `^%s `7gold. You now have a size `@%s `7hat, worth `^%s`7 gold!", $purchase['amount'], $purchase['size'], $worth);

			addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
			addnav("L?View Deimos' Customer List","runmodule.php?module=haberdasher&op=listing");
		}
		villagenav();
	}elseif($op=="listing"){
		try {
			$page = \Resurrection\Http\Input::integer($_GET, 'page', 1, 1);
		} catch (InvalidArgumentException $error) {
			haberdasher_refuse(400, "There is no such page of Deimos' Customer List. Nothing was changed.", "runmodule.php?module=haberdasher&op=listing");
		}
		$list = haberdasher_listing($page, $perpage);
		$page = $list['page'];
		$pageoffset = $list['offset'];
		$listtotal = $list['total'];

		output("`7You take a look at `\$Deimos`7' customer listing, which is sitting on the counter.");
		output("Apparently `\$Deimos`7 is rather proud of his biggest customers.`n`n");

		output("`c`b`\$Deimos' Customer Listing`b`c`n");
		$count = count($list['rows']);

		$rank = translate_inline("Rank");
		$size = translate_inline("Size");
		$cust = translate_inline("Customer");
		$sex = translate_inline("Sex");
		$race = translate_inline("Race");
		rawoutput("<table border='0' cellpadding='2' cellspacing='1' align='center'" . resurrection_presentation("grid-fit") . ">");
		rawoutput("<tr class='trhead'><td>$rank</td><td>$size</td><td>$cust</td><td>$sex</td><td>$race</td></tr>");

		foreach ($list['rows'] as $n => $row) {
			$i = $pageoffset + $n;
			if ($row['name']==$session['user']['name']){
				rawoutput("<tr class='trhilight'><td>");
			} else {
				rawoutput("<tr class='".($i%2?"trdark":"trlight")."'><td>");
			}
			$j=$i+1;
			output_notl("$j.");
			rawoutput("</td><td align=\"center\">");
			output_notl("`@%s`0", $row['hatsize']);
			rawoutput("</td><td>");
			output_notl("`&%s`0", $row['name']);
			rawoutput("</td><td>");
			output_notl("%s`0",
					translate_inline($row['sex']?"`%Female":"`!Male"));
			rawoutput("</td><td>");
			output_notl("`#%s`0", translate_inline($row['race'], "race"));
			rawoutput("</td></tr>");
		}

		if ($count == 0) {
			rawoutput("<tr><td colspan='5'>");
			output("`i`7Nobody has yet bought one of `\$Deimos'`7 fine hats. Why not be the first?`i");
			rawoutput("</td></tr>");
		}

		rawoutput("</table>");
		addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
		villagenav();
		if ($listtotal>$perpage){
			// only show multipage navs if multiple pages are used.
			addnav("Pages");
			for ($p=0;$p<$listtotal;$p+=$perpage){
				$pnum = $p/$perpage+1;
				if ($pnum == $page) {
					addnav(array("`b`#Page %s`0 (%s-%s)`b", ($p/$perpage+1), ($p+1), min($p+$perpage,$listtotal)), "runmodule.php?module=haberdasher&op=listing&page=$pnum");
				} else {
					addnav(array("Page %s (%s-%s)", $pnum, ($p+1), min($p+$perpage,$listtotal)), "runmodule.php?module=haberdasher&op=listing&page=$pnum");
				}
			}
		}
	}else{
		checkday();
		output("`7You step into a respectable building, and see `\$Deimos`7 hard at work on a hat, as usual.");
		$hattypes=array("rakish","stylish","dashing","snazzy","jaunty","dapper");
		$n=array_rand($hattypes);
		$hattype=$hattypes[$n];
		output("`7He himself wears a `\$%s red hat`7, which you take to be a good sign of his skill.`n`n", $hattype);
		output("`\$Deimos`7 notices your entrance and stands and doffs his hat to you and says, \"`\$Hi, I assume you're here about a hat.");
		output("Most people who come in here are, this being a haberdashery and all.");
		output("So, what can I do for you?`7\"`n`n");
		if ($hatsize<1){
			output("`7You currently do not have a hat.");
			addnav("Buy a Hat","runmodule.php?module=haberdasher&op=buy");
		}else{
			output("`7You have a size `@%s `7hat.", $hatsize);
			addnav("Upgrade Your Hat","runmodule.php?module=haberdasher&op=upgrade");
		}
		addnav("L?View Deimos' Customer List","runmodule.php?module=haberdasher&op=listing");
		villagenav();
	}
	page_footer();
}
?>
