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
		// The account editor sends both, whatever the staff member touched. With neither changed the hat stays as it is, one
		// worth less than today's starting price too (maintenance task 89).
		if (haberdasher_as_stored($args, (int)httpget('userid'))) break;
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

/** Whether what the account editor sends of a player's hat is what is stored of it, a preference never stored its default, 0. */
function haberdasher_as_stored(array $sent, int $id): bool {
	foreach (['hatgold', 'hatsize'] as $name) {
		$stored = (string)get_module_pref($name, 'haberdasher', $id);
		if ((string)($sent[$name] ?? '') !== ($stored === '' ? '0' : $stored)) return false;
	}
	return true;
}

/**
 * 2.6's size for a hat worth $gold: 0 below the starting price, else one more for each multiple of the multiplier. A worth
 * that is exactly a step is that step's size: 2.6 divided two logarithms, which lands a hair under the whole number there
 * (1,100 gold at 1,000 and 1.1 was size 1, and 1,210 size 2; maintenance task 66).
 */
function haberdasher_rawsizecalc($gold, ?array $settings = null){
	$settings ??= haberdasher_settings();
	$base=$settings['sizebase'];
	$start=$settings['lowesthat'];
	if (!is_numeric($gold) || $gold < $start) return 0;
	return (int)floor(log($gold / $start) / log($base) + 1e-11) + 1;
}

/**
 * The least gold that buys a hat (the starting price) or improves one worth $worth: the smallest whole amount that reaches
 * the percentage (maintenance task 66; 2.6 compared with a fraction a float holds a hair high: 7 percent of 1,100 refused 77).
 *
 * @param array{improvemin:int,lowesthat:int,sizebase:float,spendall:bool,losepercent:int,perpage:int} $settings
 */
function haberdasher_least(string $kind, int $worth, array $settings): int {
	return $kind === 'buy' ? $settings['lowesthat'] : intdiv($worth * $settings['improvemin'] + 99, 100);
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
		$least = haberdasher_least($kind, $worth, $settings);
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
		$had = $size;
		$size = haberdasher_sizecalc($id, $settings);
		// A purchase never makes a hat smaller (maintenance task 66b): where the starting price or the multiplier was raised
		// after the hat was made, its new worth can give a smaller size, and it keeps the one it has.
		if ($size < $had) {
			$size = $had;
			set_module_pref("hatsize", $size, "haberdasher", $id);
		}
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

/**
 * One of Deimos' lines: translated in the module's namespace, its values in place, its colors dropped but for his name's,
 * so that it stands in the page's text color (maintenance task 66).
 *
 * @param list<mixed> $values
 */
function haberdasher_line(string $said, array $values = []): string {
	$words = (string)preg_replace('/`\$(Deimos\'?)`7/', "\x01\$1\x02", (string)translate($said));
	$words = str_replace(["\x01", "\x02"], ['`$', '`0'], resurrection_village_plain($words));
	if ($values !== []) $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $values);
	return holidayize($words, 'output');
}

/**
 * The customer list's rows: a place, a portrait, a name and the size, the player's own marked by account (2.6 marked a
 * matching name).
 *
 * @param array{total:int,page:int,offset:int,rows:list<array<string,mixed>>} $list haberdasher_listing()'s
 */
function haberdasher_rows(array $list): string {
	$rows = [];
	foreach ($list['rows'] as $n => $row) {
		$rows[] = resurrection_player_row(['acctid'=>$row['userid'], 'name'=>$row['name'], 'race'=>$row['race'],
			'line'=>[resurrection_shop_format('Size %s', [number_format((float)$row['hatsize'])])], 'rank'=>$list['offset'] + $n + 1]);
	}
	return resurrection_player_rows($rows, $list['offset'] + 1);
}

/** The line where nobody has a hat, 2.6's. */
function haberdasher_nobody(): string {
	return "<p class='rz-people-note'>" . resurrection_appoencode_closed(haberdasher_line("`i`7Nobody has yet bought one of `\$Deimos'`7 fine hats. Why not be the first?`i")) . '</p>';
}

/** Deimos' words for a press that bought nothing, and what is wrong: [over the box, under the box]. */
function haberdasher_said(array $purchase): array {
	$kind = $purchase['kind'];
	if ($purchase['result'] === 'nogold') return [[resurrection_shop_words("`\$Deimos`7 stares at you blankly, as you don't have any gold, then walks off to do more important things.")], ''];
	if ($purchase['result'] === 'toomuch') {
		return [[resurrection_shop_words("`\$Deimos`7 stares at you blankly, as you don't have that much gold, then walks off to do more important things.")],
			(string)translate_inline("That's more gold than you have.")];
	}
	$why = $kind === 'buy' ? resurrection_shop_words("`7You need to spend at least `^%s`7 gold on a hat.", [$purchase['starting']])
		: resurrection_shop_words("`7You need to improve your hat by at least %s percent.", [$purchase['improvemin']]);
	return [[resurrection_shop_words("`\$Deimos`7 looks at you pointedly and says, \"`\$I thought we went over this,`7\" then walks off to do more important things.`n`n")], $why];
}

/** What a purchase got: the answer over the page, a headline with the new size, Deimos' words whole and the gold spent. */
function haberdasher_bought(array $purchase): void {
	if ($purchase['kind'] === 'buy') {
		$lines = [
			implode("\n", [
				resurrection_shop_words("`\$Deimos`7 quickly and skillfully fashions you a hat as you try and follow what he is doing."),
				resurrection_shop_words("When he is done he hands the hat to you and watches you don it."),
				resurrection_shop_words("\"`\$Wonderful hat, if I do say so myself. Which I do."),
				resurrection_shop_words("You'll surely have some bragging rights with a hat like that,`7\" he says, mostly to himself.`n`n"),
			]),
			resurrection_shop_words("You pay `\$Deimos`7 his `^%s `7gold and are now the proud owner of a size `@%s `7hat.", [$purchase['amount'], $purchase['size']]),
		];
	} else {
		$lines = [
			implode("\n", [
				resurrection_shop_words("`\$Deimos`7 takes your hat and sets to work quickly and skillfully improving it."),
				resurrection_shop_words("In what seems to be a lot less time than it should take, your hat is ready to be donned again."),
				resurrection_shop_words("`\$Deimos`7 hands your hat back to you, better than ever."),
				resurrection_shop_words("\"`\$I didn't think I could improve on my own work, but here I am, doing it again,`7\" he comments, mostly to himself.`n`n"),
			]),
			resurrection_shop_words("You pay `\$Deimos`7 his `^%s `7gold. You now have a size `@%s `7hat, worth `^%s`7 gold!", [$purchase['amount'], $purchase['size'], $purchase['worth']]),
		];
	}
	resurrection_shop_answer(resurrection_shop_format('A Size %s Hat', [number_format($purchase['size'])]), $lines,
		[['gold', "\u{2212}" . number_format($purchase['amount']), (string)translate_inline('gold')]]);
}

/**
 * The haberdashery on one page (maintenance task 66, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The hats"):
 * what a press got, what the player has, the box and its button, the grandest hats and the way to the whole list, then
 * Deimos' story whole, the first page's and the buying or upgrading page's. $why is what was wrong with what was typed
 * ($typed), under the box.
 *
 * @param array{improvemin:int,lowesthat:int,sizebase:float,spendall:bool,losepercent:int,perpage:int} $settings
 * @param array<string,mixed>|null $purchase haberdasher_purchase()'s, with its kind
 */
function haberdasher_page(array $settings, ?array $purchase = null, string $why = '', ?string $typed = null): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	$hatsize = haberdasher_stored_size($uid, true);
	$worth = haberdasher_worth($uid);
	$has = $hatsize >= 1;
	$gold = (int)$session['user']['gold'];
	$kind = $has ? 'upgrade' : 'buy';
	$least = max(1, haberdasher_least($kind, $worth, $settings));
	// A hat worth less than the starting price (raised since it was made) needs what is missing too: haberdasher_purchase()
	// refuses less (maintenance task 66b). The size shown is the stored one, as in the list and on the bio page.
	if ($has) $least = max($least, $settings['lowesthat'] - $worth);

	page_header("Deimos' Haberdashery");
	$said = [];
	if ($purchase !== null && ($purchase['result'] === 'bought' || $purchase['result'] === 'upgraded')) {
		haberdasher_bought($purchase);
	} elseif ($purchase !== null) {
		[$said, $why] = haberdasher_said($purchase);
	}

	if ($has) {
		$lead = resurrection_dead_html('Your size %s hat is worth %s gold. Deimos wants at least %s gold to improve it.',
			[(string)$hatsize, '<b>' . number_format($worth) . '</b>', '<b>' . number_format($least) . '</b>']);
	} else {
		$lead = resurrection_dead_html("You don't have a hat. They start at %s, and more gold makes a grander one.",
			['<b>' . resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($settings['lowesthat'])])) . '</b>']);
	}
	rawoutput('<p class="rz-lead">' . $lead . '</p>');

	// Under the box only, where there is one.
	if ($gold < $least && $why !== '') { $said[] = $why; $why = ''; }
	if ($said !== []) rawoutput('<div class="rz-hat-said" role="status">' . resurrection_dead_story($said, 'rz-shop-story rz-story-after') . '</div>');

	if ($gold < $least) {
		rawoutput('<div class="rz-stead">' . resurrection_shop_short(resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($least)])),
			resurrection_shop_missing($least - $gold, 0, false)) . '</div>');
	} else {
		$url = 'runmodule.php?module=haberdasher&op=' . ($has ? 'upgraded' : 'bought');
		$key = $has ? 'U' : 'B';
		resurrection_hold_key($key);
		$button = '<button type="submit" class="' . resurrection_button_class(true) . '"' . resurrection_button_key($key) . resurrection_button_once() . '>'
			. resurrection_plain_text((string)translate_inline($has ? 'Improve Your Hat' : 'Buy a Hat')) . '</button>';
		$under = $settings['spendall'] ? '<p class="rz-hint">' . resurrection_appoencode_closed(haberdasher_line("`i`7Enter 0 or nothing to spend all your gold on your hat.`i")) . '</p>' : '';
		$label = trim(full_sanitize((string)translate("`7How much gold do you want to spend on your hat?`n")));
		resurrection_amount_box($url, resurrection_action_fields('haberdasher-' . $kind, (string)$uid), $typed ?? (string)$least, $why, $gold, $button, $under, $label, 'amount', 'rz-hat');
	}

	// The grandest hats in town, and the way to the whole list.
	$top = haberdasher_listing(1, 3);
	rawoutput(resurrection_shop_head((string)translate_inline('The Grandest Hats in Town')));
	rawoutput($top['rows'] === [] ? haberdasher_nobody() : '<div class="rz-hats-top">' . haberdasher_rows($top) . '</div>');
	$url = 'runmodule.php?module=haberdasher&op=listing';
	$words = (string)translate_inline('The Whole List');
	rawoutput(resurrection_dead_place($url, 'L', static fn (string $link, string $keys, string $badge): string =>
		'<ul class="rz-also rz-people-links rz-hats-more"><li><a href="' . $link . '"' . $keys . '>' . $badge . '<span>' . resurrection_plain_text($words) . '</span></a></li></ul>'));

	$hattypes=["rakish","stylish","dashing","snazzy","jaunty","dapper"];
	$hattype=$hattypes[array_rand($hattypes)];
	$lines = [
		haberdasher_line("`7You step into a respectable building, and see `\$Deimos`7 hard at work on a hat, as usual."),
		haberdasher_line("`7He himself wears a `\$%s red hat`7, which you take to be a good sign of his skill.`n`n", [$hattype]),
		haberdasher_line("`\$Deimos`7 notices your entrance and stands and doffs his hat to you and says, \"`\$Hi, I assume you're here about a hat."),
		haberdasher_line("Most people who come in here are, this being a haberdashery and all."),
		haberdasher_line("So, what can I do for you?`7\"`n`n"),
		$has ? haberdasher_line("`7You have a size `@%s `7hat.", [$hatsize]) : haberdasher_line("`7You currently do not have a hat."),
		'`n`n',
	];
	if ($has) {
		array_push($lines,
			haberdasher_line("`7You inform `\$Deimos`7 that you want a bigger hat.`n`n"),
			haberdasher_line("`\$Deimos`7 looks at you and your hat and says, \"`\$I suppose you're right."),
			haberdasher_line("Your hat, grand as it is, could stand some improving."),
			haberdasher_line("I'll tell you what, I'll do just that, just let me know how much to improve it."),
			haberdasher_line("Bear in mind, I won't keep doing this bit by bit, as I'm quite busy."),
			haberdasher_line("You'll have to spend at least %s percent of what you've already spent on your hat to make it worth my doing.`7\"`n`n", [$settings['improvemin']]),
			haberdasher_line("`7Your size `@%s `7hat is worth `^%s `7gold so far.`n`n", [$hatsize, $worth]));
	} else {
		array_push($lines,
			haberdasher_line("`7\"`3I think I'd like to buy a hat,`7\" you say.`n`n"),
			haberdasher_line("`\$Deimos`7 says, \"`\$Good plan. Everyone should have a hat, especially you.`7\"`n`n"),
			haberdasher_line("You ask him, \"`3What would a hat do?`7\""),
			haberdasher_line("You expect it'd look rather charming, or maybe help you defend yourself.`n`n"),
			haberdasher_line("`\$Deimos`7 gives you a look, then answers, \"`\$Why, it sits on your head, of course."),
			haberdasher_line("What else would it do?"),
			haberdasher_line("My hats are a luxury, you see."),
			haberdasher_line("Well, I suppose you could compare your hat to others, and see whose is the grandest."),
			haberdasher_line("Hats start at `^%s `\$gold, for the basic model.`7\"`n`n", [$settings['lowesthat']]));
	}
	rawoutput(resurrection_dead_story($lines, 'rz-shop-story rz-story-after'));
	villagenav();
}

/**
 * Deimos' Customer List, a page of it, its rows as every list of players has them and its pages as the warriors' list has
 * them.
 *
 * @param array{improvemin:int,lowesthat:int,sizebase:float,spendall:bool,losepercent:int,perpage:int} $settings
 */
function haberdasher_list_page(array $settings): void {
	try {
		$page = \Resurrection\Http\Input::integer($_GET, 'page', 1, 1);
	} catch (InvalidArgumentException $error) {
		haberdasher_refuse(400, "There is no such page of Deimos' Customer List. Nothing was changed.", "runmodule.php?module=haberdasher&op=listing");
	}
	$perpage = $settings['perpage'];
	$list = haberdasher_listing($page, $perpage);
	$page = $list['page'];
	page_header("Deimos' Haberdashery");
	rawoutput(resurrection_dead_story([
		haberdasher_line("`7You take a look at `\$Deimos`7' customer listing, which is sitting on the counter."),
		haberdasher_line("Apparently `\$Deimos`7 is rather proud of his biggest customers.`n`n"),
	]));
	rawoutput(resurrection_shop_head(trim(full_sanitize((string)translate("`c`b`\$Deimos' Customer Listing`b`c`n")))));
	rawoutput($list['rows'] === [] ? haberdasher_nobody() : haberdasher_rows($list));
	$pages = max(1, (int)ceil($list['total'] / $perpage));
	if ($pages > 1) {
		$links = [];
		$address = 'runmodule.php?module=haberdasher&op=listing&page=';
		if ($page > 1) $links[] = [$address . ($page - 1), sprintf_translate("Previous %s", $perpage)];
		$links[] = [null, sprintf_translate("Page %s of %s", $page, number_format($pages))];
		if ($page < $pages) $links[] = [$address . ($page + 1), sprintf_translate("Next %s", $perpage)];
		rawoutput(resurrection_player_links($links));
	}
	addnav("H?Return to Haberdashery","runmodule.php?module=haberdasher");
	// Beside the title a shorter name, so that the title stays whole on the narrowest phone.
	resurrection_way_out("runmodule.php?module=haberdasher", "The Shop");
	villagenav();
}

function haberdasher_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	require_once 'lib/shop_view.php';
	require_once 'lib/graveyard_view.php';
	require_once 'lib/player_row.php';
	$uid=$session['user']['acctid'];
	$op = httpget('op');
	try {
		$settings = haberdasher_settings();
		haberdasher_stored_size((int)$uid, true);
		haberdasher_worth((int)$uid);
	} catch (DomainException $error) {
		haberdasher_refuse(409, "Deimos' Haberdashery is closed. Nothing was changed.", null);
	}
	$purchase = null;
	$why = '';
	$typed = null;
	if ($op == "bought" || $op == "upgraded") {
		$kind = $op == "bought" ? "buy" : "upgrade";
		$did = $kind == "buy" ? "You did not buy a hat" : "You did not upgrade your hat";
		// Sent again, the same form gets the page its first press gave, with 409, as in the other shops.
		resurrection_consume_action('haberdasher-' . $kind, (string)$uid, true);
		$typed = is_string($_POST['amount'] ?? null) ? $_POST['amount'] : '';
		try {
			$amount = haberdasher_amount($_POST, $settings['spendall']);
		} catch (InvalidArgumentException $error) {
			// Answered on the shop's page, with the box and what was typed still in it.
			http_response_code(400);
			header('Cache-Control: no-store');
			$why = (string)translate_inline($did . ($settings['spendall']
				? ": the gold to spend must be a whole number, or nothing to spend all your gold. Nothing was changed."
				: ": the gold to spend must be a whole number from 1. Nothing was changed."));
		}
		if ($why === '') {
			try {
				$purchase = haberdasher_purchase($kind, $amount) + ['kind'=>$kind];
			} catch (DomainException | InvalidArgumentException $error) {
				haberdasher_refuse(409, $error->getCode() === 2600 ? $error->getMessage() : $did . ". Nothing was changed.");
			} catch (Throwable $error) {
				\Resurrection\Http\FailureLog::record($error);
				haberdasher_refuse(500, $did . ". Nothing was changed.");
			}
			if ($purchase['result'] === 'bought' || $purchase['result'] === 'upgraded') $typed = null;
		}
	}
	if ($op == "listing") {
		haberdasher_list_page($settings);
	} elseif ($op == "buy" || $op == "upgrade" || $op == "bought" || $op == "upgraded") {
		haberdasher_page($settings, $purchase, $why, $typed);
	} else {
		checkday();
		haberdasher_page($settings);
	}
	page_footer();
}
?>
