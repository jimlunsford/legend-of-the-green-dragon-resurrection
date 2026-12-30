<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
Resurrection (maintenance task 28, docs/history/maintenance/MAINT28-20261220.md): the archive's Multiple Cities 1.0 by Eric Stevens, file
sha256 61cb3afe1d7035c19bc49da109b2c8c25d80bed601dd7ae1dfa9c50e1f2ff4d9, brought to docs/MODULE-AUTHOR-GUIDE.md's rules.
Its text, names, credit, hooks, settings, defaults and version are 1.0's, but for two FAQ lines that sent players to
surfaces this game does not have (Jim's decision of 2026-12-20). What changed, and why, is in docs/CHANGES-FROM-1.1.2.md:
setting out is a POST with the form token and a one-use action token, paid once and recorded as a journey whose
destination and road (safer to or from the capital, else more dangerous) the server keeps; the road's fight is its own
route, held to the forest's rules, its rounds POSTs; travel events run on the road as in the forest; superuser travel
needs the Edit Users flag; the uninstall step's query takes bound values; and a character with no home city the game
can reach is not kept from the capital's forest, trainer and shops (Jim's decision of 2026-12-20).
Maintenance task 42 (docs/history/maintenance/MAINT42-20261222.md; Jim's decision of 2026-12-21): the clan halls are in
the capital and the home village only. 1.0's block of "clans.php", a page that does not exist, names clan.php, and one
hook 1.0 did not have, villagenav, blocks the warrior list's link to it.
Maintenance task 44 (docs/history/maintenance/MAINT44-20261222.md): the module answers the scene hook, a second hook
1.0 did not have, on its own pages only: its travel page's scene (the City Gates), or the road's on the road.
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");
// RESURRECTION_CITIES_ROAD, the road's address: every travel event's links, and the page a GET of it shows
// (cities_road_page()).
require_once("lib/event_security.php");

function cities_getmoduleinfo(){
	$info = array(
		"name"=>"Multiple Cities",
		"version"=>"1.0",
		"author"=>"Eric Stevens",
		"category"=>"Village",
		"download"=>"core_module",
		"allowanonymous"=>true,
		"override_forced_nav"=>true,
		"settings"=>array(
			"Cities Settings,title",
			"allowance"=>"Daily Travel Allowance,int|3",
			"coward"=>"Penalise Cowardice for running away?,bool|1",
			"travelspecialchance"=>"Chance for a special during travel,int|7",
			"safechance"=>"Chance to be waylaid on a safe trip,range,1,100,1|50",
			"dangerchance"=>"Chance to be waylaid on a dangerous trip,range,1,100,1|66",
		),
		"prefs"=>array(
			"Cities User Preferences,title",
			"traveltoday"=>"How many times did they travel today?,int|0",
			"homecity"=>"User's current home city.|",
		),
		"prefs-mounts"=>array(
			"Cities Mount Preferences,title",
			"extratravel"=>"How many free travels does this mount give?,int|0",
		),
		"prefs-drinks"=>array(
			"Cities Drink Preferences,title",
			"servedcapital"=>"Is this drink served in the capital?,bool|1",
		),
	);
	return $info;
}

function cities_install(){
	module_addhook("villagetext");
	module_addhook("villagenav");
	module_addhook("village");
	module_addhook("travel");
	module_addhook("count-travels");
	module_addhook("cities-usetravel");
	module_addhook("validatesettings");
	module_addhook("newday");
	module_addhook("charstats");
	module_addhook("mountfeatures");
	module_addhook("faq-toc");
	module_addhook("drinks-check");
	module_addhook("stablelocs");
	module_addhook("camplocs");
	module_addhook("master-autochallenge");
	module_addhook("scene");
	return true;
}

function cities_uninstall(){
	// Everyone not in the inn goes back to the capital, the one village left once the cities are gone. 1.0's query
	// escaped the names into its text; here they are bound values. Its line for the player's own session named
	// $session without declaring it global, so the uninstalling staff member's own location was never moved.
	global $session;
	$city = getsetting("villagename", LOCATION_FIELDS);
	$inn = getsetting("innname", LOCATION_INN);
	db_query("UPDATE " . db_prefix("accounts") . " SET location=? WHERE location!=?", true, [$city, $inn]);
	if (isset($session['user']['location']) && $session['user']['location'] != $inn) $session['user']['location']=$city;
	return true;
}

/**
 * Whether the signed-in character has a home city the game can reach: one a module names as a place
 * (validlocation, the capital included). A character with none (no active race module gives one) is never kept from the
 * capital's forest, trainer and shops (Jim's decision of 2026-12-20).
 */
function cities_home_reachable(): bool {
	$home = (string)get_module_pref("homecity", "cities");
	if ($home === '') return false;
	return isset(cities_places()[$home]);
}

/**
 * The places a character can travel to, as village.php reads them: the capital and every place a module adds through
 * validlocation (each active race module's village).
 *
 * @return array<string,mixed>
 */
function cities_places(): array {
	$places = [getsetting("villagename", LOCATION_FIELDS)=>"village"];
	$places = modulehook("validlocation", $places);
	return is_array($places) ? $places : [];
}

/**
 * Whether this request's page is a road page: false, the travel page, until a road page says so. page_footer() asks the
 * scene hook after the page's own code has run, so the road's functions say it (maintenance task 44).
 */
function cities_road_scene(?bool $road = null): bool {
	static $said = false;
	if ($road !== null) $said = $road;
	return $said;
}

function cities_dohook($hookname,$args){
	global $session;
	// The scene, before anything of the player is read: the hook is asked on every player page, home.php's signed out.
	if ($hookname === 'scene') {
		if (($args['script'] ?? '') === 'runmodule.php' && ($_GET['module'] ?? '') === 'cities') {
			$args['scene'] = cities_road_scene() ? 'road' : 'travel';
		}
		return $args;
	}
	$city = getsetting("villagename", LOCATION_FIELDS);
	$home = $session['user']['location']==get_module_pref("homecity");
	$capital = $session['user']['location']==$city;
	switch($hookname){
	case "validatesettings":
		// The game's settings form no longer runs this hook (docs/MODULE-AUTHOR-GUIDE.md): it refuses a save with the
		// danger chance below the safe chance itself (resurrection_settings_pairs(), lib/typed_editor.php).
		if ($args['dangerchance'] < $args['safechance']) {
			$args['validation_error'] = "Danger chance must be equal to or greater than the safe chance.";
		}
		break;
	case "faq-toc":
		// A topic of the help's own list (lib/petition/petition_faq.php, maintenance task 72).
		$args['topics'][] = array("runmodule.php?module=cities&op=faq", translate_inline("Travel and the Other Villages"), translate_inline("How to get about, and what it costs."));
		break;
	case "drinks-check":
		if ($session['user']['location'] == $city) {
			$val = get_module_objpref("drinks", $args['drinkid'], "servedcapital");
			$args['allowdrink'] = $val;
		}
		break;
	case "count-travels":
		global $playermount;
		// A caller that starts from nothing (cities-usetravel's array()) gets 0 to add to: PHP before 8 read the missing
		// keys as 0 with a notice, and PHP 8 warns.
		$args['available'] = ($args['available'] ?? 0) + get_module_setting("allowance");
		if ($playermount && isset($playermount['mountid'])) {
			$id = $playermount['mountid'];
			$extra = get_module_objpref("mounts", $id, "extratravel");
			$args['available'] += $extra;
		}
		$args['used'] = ($args['used'] ?? 0) + get_module_pref("traveltoday");
		break;
	case "cities-usetravel":
		global $session;
		$info = modulehook("count-travels",array());
		if ($info['used'] < $info['available']){
			set_module_pref("traveltoday",get_module_pref("traveltoday")+1);
			if (isset($args['traveltext'])) output($args['traveltext']);
			$args['success']=true;
			$args['type']='travel';
		}elseif ($session['user']['turns'] >0){
			$session['user']['turns']--;
			if (isset($args['foresttext'])) output($args['foresttext']);
			$args['success']=true;
			$args['type']='forest';
		}else{
			if (isset($args['nonetext'])) output($args['nonetext']);
			$args['success']=false;
			$args['type']='none';
		}
		$args['nocollapse'] = 1;
		return $args;
		break;
	case "master-autochallenge":
		global $session;
		// A character with no home city the game can reach is not truant from a home they do not have (Jim's decision 4).
		if (cities_home_reachable() && get_module_pref("homecity")!=$session['user']['location']){
			$info = modulehook("cities-usetravel",
				array(
					"foresttext"=>array("`n`n`^Startled to find your master in %s`^, your heart skips a beat, costing a forest fight from shock.", $session['user']['location']),
					"traveltext"=>array("`n`n`%Surprised at finding your master in %s`%, you feel a little less inclined to be gallivanting around the countryside today.", $session['user']['location']),
					)
				);
			if ($info['success']){
				if ($info['type']=="travel") debuglog("Lost a travel because of being truant from master.");
				elseif ($info['type']=="forest") debuglog("Lost a forest fight because of being truant from master.");
				else debuglog("Lost something, not sure just what, because of being truant from master.");
			}
		}
		break;
	case "mountfeatures":
		$extra = get_module_objpref("mounts", $args['id'], "extratravel");
		$args['features']['Travel']=$extra;
		break;
	case "newday":
		if ($args['resurrection'] != 'true') {
			set_module_pref("traveltoday",0);
		}
		// 1.0 also set paidcost to 0 here, and its Continue links skipped the payment anyway, so a journey paid before
		// the new day went on free after it. The journey is the one record of that payment now (cities_journey()), so
		// the new day leaves it: its Continue still costs nothing.
		break;
	case "villagetext":
		if ($session['user']['location'] == $city){
			// The city needs a name still, but at least now it's a bit
			// more descriptive
			// Let's do this a different way so that things which this
			// module (or any other) resets don't get resurrected.
			$args['text'] = array("`Q`b`c%s, the Capital City`b`cAll around you, the people of the city of %s move about their business.  No one seems to pay much attention to you as they all seem absorbed in their own lives and problems.  Along various streets you see many different types of shops, each with a sign out front proclaiming the business done therein.  Off to one side, you see a very curious looking rock which attracts your eye with its strange shape and color.  People are constantly entering and leaving via the city gates to a variety of destinations.`n",$city,$city);
			$args['schemas']['text'] = "module-cities";
			$args['clock']="`n`QThe clock on the inn reads `^%s.`0`n";
			$args['schemas']['clock'] = "module-cities";
			if (is_module_active("calendar")) {
				$args['calendar']="`n`QYou hear a townsperson say that today is `^%1\$s`Q, `^%3\$s %2\$s`Q, `^%4\$s`Q.`n";
				$args['schemas']['calendar'] = "module-cities";
			}
			$args['title']=array("%s, the Capital City",$city);
			$args['schemas']['title'] = "module-cities";
			$args['fightnav']="Combat Avenue";
			$args['schemas']['fightnav'] = "module-cities";
			$args['marketnav']="Store Street";
			$args['schemas']['marketnav'] = "module-cities";
			$args['tavernnav']="Ale Alley";
			$args['schemas']['tavernnav'] = "module-cities";
			$args['newestplayer']="";
			$args['schemas']['newestplayer'] = "module-cities";
		}
		if ($home){
			//in home city.
			blocknav("inn.php");
			blocknav("stables.php");
			blocknav("rock.php");
			blocknav("hof.php");
			blocknav("mercenarycamp.php");
		}elseif ($capital){
			//in capital city.
			// A character with no home city the game can reach keeps the forest, the trainer and the shops here: they
			// are found nowhere else (Jim's decision of 2026-12-20). 1.0 blocked them for every visitor.
			if (cities_home_reachable()) {
				blocknav("forest.php");
				blocknav("train.php");
				blocknav("weapons.php");
				blocknav("armor.php");
			}
		}else{
			//in another city.
			blocknav("train.php");
			blocknav("inn.php");
			blocknav("stables.php");
			blocknav("rock.php");
			blocknav("clan.php");
			blocknav("hof.php");
			blocknav("mercenarycamp.php");
		}
		break;
	case "villagenav":
		// lib/villagenav.php runs this before the warrior list (list.php) adds its Clan Hall link: in a village that is
		// neither the capital nor home there are no halls. A location that is no place, such as the inn, blocks nothing.
		if (!$capital && !$home && array_key_exists($session['user']['location'], cities_places())) {
			blocknav("clan.php");
		}
		break;
	case "charstats":
		if ($session['user']['alive']){
			addcharstat("Personal Info");
			addcharstat("Home City", resurrection_charpanel_name(get_module_pref("homecity")));
			$args = modulehook("count-travels", array('available'=>0,'used'=>0));
			$free = max(0, $args['available'] - $args['used']);
			// Under Home City, in the one card (Maintenance task 47; until then in a card of its own, Extra Info).
			addcharstat("Free Travel", $free);
		}
		break;
	case "village":
		if ($capital) {
			tlschema($args['schemas']['fightnav']);
			addnav($args['fightnav']);
			tlschema();
			addnav("H?Healer's Hut","healer.php?return=village.php");
		}
		tlschema($args['schemas']['gatenav']);
		addnav($args['gatenav']);
		tlschema();
		addnav("Travel","runmodule.php?module=cities&op=travel");
		// A village ends the journey, as it ended 1.0's paid trip: the next trip is paid again.
		if (get_module_pref("paidcost") > 0) set_module_pref("paidcost", 0);
		if ((string)get_module_pref("destination") !== '') set_module_pref("destination", '');
		break;
	case "travel":
		addnav("Safer Travel");
		$hotkey = "C";
		if ($session['user']['location']!=$city){
			addnav(array("%s?Go to %s", $hotkey, $city),"runmodule.php?module=cities&op=travel&city=".urlencode($city));
		}
		addnav("More Dangerous Travel");
		if ($session['user']['superuser'] & SU_EDIT_USERS){
			addnav("Superuser");
			addnav(array("%s?Go to %s", $hotkey, $city),"runmodule.php?module=cities&op=travel&city=".urlencode($city)."&su=1");
		}
		break;
	case "stablelocs":
		$args[$city] = sprintf_translate("The City of %s", $city);
		break;
	case "camplocs":
		$args[$city] = sprintf_translate("The City of %s", $city);
		break;
	}
	return $args;
}

function cities_dangerscale($danger) {
	global $session;
	$dlevel = ($danger ?
			get_module_setting("dangerchance", "cities"):
			get_module_setting("safechance", "cities"));
	if ($session['user']['dragonkills'] <= 1) $dlevel = round(.50*$dlevel, 0);
	elseif ($session['user']['dragonkills'] <= 30) {
		$scalef = 50/29;
		$scale = (($session['user']['dragonkills']-1)*$scalef + 50)/100;
		$dlevel = round($scale*$dlevel, 0);
	} // otherwise, dlevel is unscaled.
	return $dlevel;
}

/**
 * The journey the player paid for and has not finished: its destination, or '' with none. A journey begins when the
 * trip is paid (cities_set_out()) and ends on arrival, at a defeat or an escape, and in a village (the village hook).
 */
function cities_journey(): string {
	if ((int)get_module_pref("paidcost", "cities") < 1) return '';
	return (string)get_module_pref("destination", "cities");
}

function cities_journey_end(): void {
	set_module_pref("paidcost", 0, "cities");
	set_module_pref("destination", '', "cities");
}

/** Whether a journey to $to from where the player stands is the more dangerous road: neither end is the capital. */
function cities_dangerous(string $to): bool {
	global $session;
	$capital = getsetting("villagename", LOCATION_FIELDS);
	return $session['user']['location'] != $capital && $to != $capital;
}

/**
 * The stored road fight, held to the forest's rules for a fight (\Resurrection\Game\ForestCombatState, with the road's
 * type, "travel"), with the player alive, in no event, and the buffs and companions it reads valid. Anything else is a
 * DomainException: a fight another route stored, or one this route cannot continue, waits for the user editor's repair
 * (the host guide, section 12).
 *
 * @return array<string,mixed>
 */
function cities_fight_state(): array {
	global $session, $companions;
	require_once 'src/Game/ForestCombatState.php';
	require_once 'src/Game/BuffState.php';
	require_once 'src/Game/CompanionState.php';
	if (empty($session['loggedin']) || empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 ||
		$session['user']['specialinc'] !== '' || $session['user']['badguy'] === '') throw new DomainException('Road fight unavailable.');
	\Resurrection\Game\BuffState::collection($session['bufflist'], $session['user']);
	\Resurrection\Game\CompanionState::collection($companions);
	return \Resurrection\Game\ForestCombatState::read($session['user']['badguy'], 'travel');
}

/** Whether a road fight is stored that this route continues. */
function cities_has_fight(): bool {
	try { cities_fight_state(); }
	catch (Throwable) { return false; }
	return true;
}

/** The module's own stored values for the player and its declared settings, as the forms' contexts read them. */
function cities_stored(bool $lock = false): array {
	global $session;
	$id = (int)$session['user']['acctid'];
	$prefs = $lock
		? db_query("SELECT setting,value FROM " . db_prefix("module_userprefs") . " WHERE modulename=? AND userid=? ORDER BY setting FOR UPDATE", true, ['cities', $id])
		: db_query("SELECT setting,value FROM " . db_prefix("module_userprefs") . " WHERE modulename=? AND userid=? ORDER BY setting", true, ['cities', $id]);
	if ($lock) unset($GLOBALS['module_prefs'][$id]['cities']);
	$settings = [];
	foreach (['allowance','coward','travelspecialchance','safechance','dangerchance'] as $key) $settings[$key] = (string)get_module_setting($key, "cities");
	return [$prefs, $settings];
}

/**
 * The context a road fight's forms are bound to (as resurrection_forest_context() binds the forest's): the fight, the
 * player, the buffs and companions in their order, the battle settings, and the module's stored values.
 */
function cities_fight_context(bool $lock = false): string {
	global $session, $companions;
	require_once 'lib/forest_combat.php';
	$combat = cities_fight_state();
	restore_buff_fields();
	try {
		$buffs = [];
		foreach ($session['bufflist'] as $id=>$buff) { unset($buff['fields_calculated'], $buff['tempstats_calculated']); $buffs[] = [$id, $buff]; }
		$ordered = [];
		foreach ($companions as $id=>$companion) $ordered[] = [$id, $companion];
		$player = [];
		foreach (['acctid','hitpoints','maxhitpoints','attack','defense','level','alive','specialinc','location',
			'gold','gems','experience','turns','dragonkills','dragonpoints','seendragon','specialty','lasthit'] as $key) $player[$key] = is_array($session['user'][$key]) ? $session['user'][$key] : (string)$session['user'][$key];
		$settings = [];
		foreach (['enablecompanions'=>true,'instantexp'=>false,'dropmingold'=>0,'forestgemchance'=>25,'forestexploss'=>10,
			'addexp'=>5,'maxattacks'=>4,'autofight'=>0,'autofightfull'=>0] as $key=>$default) $settings[$key] = (string)getsetting($key, $default);
		return hash('sha256', json_encode(resurrection_forest_canonical(['travel-fight', $combat, $player, $buffs, $ordered, $settings, cities_stored($lock)]), JSON_THROW_ON_ERROR));
	} finally {
		calculate_buff_fields();
	}
}

/**
 * The context a trip's forms are bound to: what the form does ($action, "travel" or "continue"), where to, whether as a
 * superuser, and the player's and the module's stored state that decide what it costs and which road it takes.
 */
function cities_travel_context(string $action, string $to, bool $su, bool $lock = false): string {
	global $session, $playermount;
	$player = [];
	foreach (['acctid','location','turns','alive','hitpoints','specialinc','badguy','superuser','hashorse','dragonkills','level'] as $key) $player[$key] = (string)$session['user'][$key];
	return hash('sha256', json_encode([$action, $to, $su, $player, (string)($playermount['mountid'] ?? ''), cities_stored($lock)], JSON_THROW_ON_ERROR));
}

/** The scope of a trip's press: one for each village, and another for the staff's free trip there (maintenance task 66). */
function cities_travel_scope(string $to, bool $su): string {
	return 'cities-travel-' . ($su ? 'su-' : '') . hash('sha256', $to);
}

/**
 * A road form, made last, bound by $bound (resurrection_combat_bound(), maintenance task 89): its action is $url (the road's op by
 * default); a fight's joins the battle screen's $group, and one that follows a win ('next') stands under its result.
 *
 * @param callable(): ?string $bound
 */
function cities_form(string $scope, string $label, callable $bound, string $url, string $fields = '', string $group = '', bool $primary = false): void {
	require_once 'lib/specialty_combat.php';
	addnav('', $url);
	$html = resurrection_combat_made($url, 'cities-' . $scope, $bound, $fields, '<button class="' . resurrection_button_class($primary) . '"' . resurrection_battle_attributes($group, $scope) . '>' .
		htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button>');
	if ($group === '') rawoutput($html);
	elseif ($group === 'next') resurrection_battle_next(resurrection_template_part('next', array('ways'=>$html)));
	else resurrection_battle_action($group, $html);
}

/** The stored road fight's forms: Fight and Run, automatic fighting where the settings allow it, the special abilities. */
function cities_fight_forms(): void {
	require_once 'lib/specialty_combat.php';
	$bound = resurrection_combat_bound(static fn (): string => cities_fight_context());
	tlschema("fightnav");
	cities_form('fight', translate_inline("Fight"), $bound, RESURRECTION_CITIES_ROAD . 'op=fight', '', 'main', true);
	cities_form('run', translate_inline("Run"), $bound, RESURRECTION_CITIES_ROAD . 'op=run', '', 'main');
	if (getsetting('autofight', 0)) {
		foreach (['five'=>'For 5 Rounds', 'ten'=>'For 10 Rounds'] as $rounds=>$label) {
			cities_form('fight', translate_inline($label), $bound, RESURRECTION_CITIES_ROAD . 'op=fight', '<input type="hidden" name="rounds" value="' . $rounds . '">', 'auto');
		}
		if (getsetting('autofightfull', 0) == 1) {
			cities_form('fight', translate_inline('Until current enemy dies'), $bound, RESURRECTION_CITIES_ROAD . 'op=fight', '<input type="hidden" name="rounds" value="full">', 'auto');
		}
	}
	tlschema();
	resurrection_combat_forms('travel', RESURRECTION_CITIES_ROAD . 'op=specialty');
}

/** The Continue your journey form, free: the journey was paid when it began. $group is cities_form()'s. */
function cities_continue_form(string $to, string $group = ''): void {
	require_once 'lib/specialty_combat.php';
	tlschema("module-cities");
	cities_form('continue', translate_inline("Continue your journey"), resurrection_combat_bound(static fn (): string => cities_travel_context('continue', $to, false)), RESURRECTION_CITIES_ROAD . 'op=continue', '', $group, true);
	tlschema();
}

/**
 * The way out of a refused road page: back to the stored road fight while one waits, the road while a journey goes on,
 * else the travel page (its GET only shows it, and shows the fight or the road again when one of those waits); the
 * Shades for the dead.
 *
 * @return array{0:string,1:string}|null
 */
function cities_way(): ?array {
	global $session;
	if (empty($session['user']['alive'])) return null;
	if (cities_has_fight()) return ['Return to the fight', RESURRECTION_CITIES_ROAD . 'op=fight'];
	if (cities_journey() !== '') return ['Return to the road', RESURRECTION_CITIES_ROAD . 'op=continue'];
	return ['Travel', RESURRECTION_CITIES_ROAD . 'op=travel'];
}

/** A refused road request in the game's frame, with the road's one way out (cities_way()). */
function cities_refuse(int $status, string $message, string $title = "Travel"): never {
	resurrection_refuse_page($status, $message, $title, $message, cities_way());
}

/** A refusal whose message the player is shown (cities_run()); any other DomainException gets the general one. */
function cities_refusal(string $message): DomainException {
	return new DomainException($message, 2800);
}

/**
 * The road after the trip is paid, or on a free Continue: 1.0's roll, scaled by Dragon kills (cities_dangerscale()), on
 * the journey's own road. Waylaid: a travel event or a fight, whose first round runs now as 1.0's did. Gold or a gem is paid
 * here, with the trip; any other event waits for the road's page, which draws it (maintenance task 64), as for the forest's
 * search. Else the player arrives. Runs inside the trip's transaction. Returns what happened: "arrived", "event", "found",
 * "fight", "won" or "lost".
 */
function cities_road(string $to): string {
	global $session;
	$dlevel = cities_dangerscale(cities_dangerous($to));
	if (e_rand(0,100) < $dlevel){
		//they've been waylaid.
		if (module_events("travel", get_module_setting("travelspecialchance", "cities"), RESURRECTION_CITIES_ROAD, true) != 0) {
			return $session['user']['specialinc'] !== '' ? 'event' : 'found';
		}
		$args = array("soberval"=>0.9,
				"sobermsg"=>"`&Facing your bloodthirsty opponent, the adrenaline rush helps to sober you up slightly.", "schema"=>"module-cities");
		modulehook("soberup", $args);
		require_once("lib/forestoutcomes.php");
		$rows = db_query("SELECT * FROM " . db_prefix("creatures") . " WHERE creaturelevel = ? AND forest = 1 ORDER BY rand(?) LIMIT 1", true, [(int)$session['user']['level'], e_rand()]);
		restore_buff_fields();
		if (count($rows) == 0) {
			// There is nothing in the database to challenge you,
			// let's give you a doppleganger.
			$badguy = array();
			$badguy['creaturename']=
				"An evil doppleganger of ".$session['user']['name'];
			$badguy['creatureweapon']=$session['user']['weapon'];
			$badguy['creaturelevel']=$session['user']['level'];
			$badguy['creaturegold']=0;
			$badguy['creatureexp'] =
				round($session['user']['experience']/10, 0);
			$badguy['creaturehealth']=$session['user']['maxhitpoints'];
			$badguy['creatureattack']=$session['user']['attack'];
			$badguy['creaturedefense']=$session['user']['defense'];
		} else {
			$badguy = buffbadguy($rows[0]);
		}
		calculate_buff_fields();
		$badguy['playerstarthp']=$session['user']['hitpoints'];
		$badguy['diddamage']=0;
		// The battle screen's foe card shows the foe's hitpoints against this starting value (Phase 5 task 10).
		$badguy['creaturemaxhealth']=$badguy['creaturehealth'];
		// The road's own fight, which only this route continues (1.0 marked the foe 'travel' for the same reason).
		$session['user']['badguy']=createstring(array("enemies"=>array($badguy), "options"=>array("type"=>"travel", "encounter"=>bin2hex(random_bytes(16)))));
		return cities_battle(['module'=>'cities', 'op'=>'travel'], $to);
	}
	//they arrive with no further scathing.
	$session['user']['location']=$to;
	cities_journey_end();
	return 'arrived';
}

/**
 * One turn of the road's fight (battle.php with $get as its request), inside the round's transaction, and its outcome:
 * 1.0's forest victory without the flawless fight's extra turn, or its forest defeat "travelling to" the destination.
 * Returns "won", "lost" or "fight".
 *
 * @param array<string,string> $get
 */
function cities_battle(array $get, string $to): string {
	global $session, $options, $newenemies, $companions;
	try {
		$_GET = $get;
		$victory = false; $defeat = false;
		require __DIR__ . '/../battle.php';
		/** @var bool $victory */
		/** @var bool $defeat */
		require_once("lib/forestoutcomes.php");
		if ($victory){
			forestvictory($newenemies,"This fight would have yielded an extra turn except it was during travel.");
			$session['user']['badguy']='';
			return 'won';
		}elseif ($defeat){
			forestdefeat($newenemies,array("travelling to %s",$to !== '' ? $to : $session['user']['location']),false);
			$session['user']['badguy']='';
			cities_journey_end();
			return 'lost';
		}
		cities_fight_state();
		return 'fight';
	} finally {
		restore_buff_fields();
	}
}

/**
 * The page after a trip's or a fight's request, by what happened. A win's and a loss's are the forest's (maintenance task
 * 53): after a win the journey's own form stands where the searches would, over the round's lines. An event answers with the
 * road, whose GET draws it, and gold or a gem with what was found over that form (maintenance task 64). $heard is what the
 * trip printed before it.
 */
function cities_outcome(string $result, string $to, string $heard = ''): never {
	global $session;
	if ($result === 'arrived') redirect("village.php");
	cities_road_scene(true);
	if ($result === 'event') resurrection_event_opens(rtrim(RESURRECTION_CITIES_ROAD, '&'), $heard);
	if ($result === 'found') {
		page_header("Travel");
		resurrection_event_found_page($heard);
		cities_event_over();
	}
	page_header("You've been waylaid!");
	if ($result === 'fight') {
		cities_fight_forms();
	} elseif ($result === 'won') {
		// What follows the fight's result: the form in its own place, a developer's list of events after the screen.
		resurrection_battle_close();
		$journey = cities_journey();
		if ($journey !== '') cities_continue_form($journey, 'next');
		else cities_travel_navs();
		module_display_events("travel", rtrim(RESURRECTION_CITIES_ROAD, '&'));
	}
	// A defeat's page is forestdefeat()'s, with its two ways on.
	page_footer(); exit;
}

/**
 * What follows an event that has ended on the road, and the page's end: the journey goes on, free, or with none the travel
 * page. After a bundled event the journey's form is the gold button where the forest has its searches, made last, so that its
 * first press works whatever else the page changed, and the long tale of what happened stands under it.
 */
function cities_event_over(): never {
	global $session;
	require_once 'lib/battle_view.php';
	$journey = cities_journey();
	$tale = resurrection_event_tale();
	if ($journey !== '' && !empty($session['user']['alive']) && $session['user']['badguy'] === '') {
		if ($tale === null) cities_continue_form($journey);
		else resurrection_battle_next(cities_continue_way($journey));
	} elseif (!empty($session['user']['alive'])) cities_travel_navs();
	else villagenav();
	if ($tale !== null) rawoutput($tale);
	module_display_events("travel", rtrim(RESURRECTION_CITIES_ROAD, '&'));
	page_footer(); exit;
}

/**
 * "Continue your journey" as the one gold button across the page, made last of the player as the page saves them, so that
 * its first press works whatever else the page changed.
 */
function cities_continue_way(string $journey): string {
	require_once __DIR__ . '/../lib/shop_view.php';
	$url = RESURRECTION_CITIES_ROAD . 'op=continue';
	tlschema("module-cities");
	$words = resurrection_next_words(translate_inline("Continue your journey"));
	tlschema();
	return resurrection_template_part('next', array('ways'=>resurrection_made_last(static function () use ($url): void {
		addnav('', $url);
		resurrection_hold_key('C');
	}, static function () use ($url, $words, $journey): string {
		return resurrection_next_form($url, resurrection_action_fields('cities-continue',
			resurrection_shop_as_saved(static fn (): string => cities_travel_context('continue', $journey, false))), $words, 'C', true);
	})));
}

/** The navs of a page with no journey left: the travel page and the village. */
function cities_travel_navs(): void {
	tlschema("module-cities");
	addnav("Travel", RESURRECTION_CITIES_ROAD . "op=travel");
	tlschema();
	villagenav();
}

/**
 * The travel page (maintenance task 66, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Travel"): what there is to
 * travel with, a row for each village the travel hook links, with who lives there, how safe the road is and "Set Out", then
 * 1.0's story, whole. What pre-travel prints stands over the rows. Shows nothing it would refuse. The hooks count-travels,
 * collapse{, }collapse, pre-travel and travel run as before, in that order.
 */
function cities_travel_page(): never {
	global $session;
	require_once __DIR__ . '/../lib/shop_view.php';
	require_once __DIR__ . '/../lib/graveyard_view.php';
	require_once __DIR__ . '/../lib/commentary.php';
	resurrection_checkday_on_rollover();
	$args = modulehook("count-travels", array('available'=>0,'used'=>0));
	$free = max(0, $args['available'] - $args['used']);
	page_header("The Road from %s", $session['user']['location']);
	$story = resurrection_village_heard(static function (): void {
		modulehook("collapse{", array("name"=>"traveldesc"));
		rawoutput(resurrection_dead_story([
			resurrection_dead_line("`%Travelling the world can be a dangerous occupation."),
			resurrection_dead_line("Although other villages might offer things not found in your current one, getting from village to village is no easy task, and might subject you to various dangerous creatures or brigands."),
			resurrection_dead_line("Be sure you're willing to take on the adventure before you set out, as not everyone arrives at their destination intact."),
			resurrection_dead_line("Also, pay attention to the signs, some roads are safer than others.`n"),
		], 'rz-shop-story rz-story-after'));
		modulehook("}collapse");
	});
	addnav("Forget about it");
	villagenav();
	$heard = resurrection_village_heard(static function (): void { modulehook("pre-travel"); });
	$turns = (int)$session['user']['turns'];
	$none = $turns <= 0 && $free == 0;
	if ($none) {
		// this line rewritten so as not to clash with the hitch module.
		$lead = resurrection_appoencode_closed(resurrection_shop_trim(resurrection_dead_line("`nYou don't feel as if you could face the prospect of walking to another city today, it's far too exhausting.`n")));
	} elseif ($free > 0) {
		$trips = $free == 1 ? (string)translate_inline('1 free trip') : resurrection_shop_format('%s free trips', [number_format($free)]);
		$lead = resurrection_dead_html('You have %s left today. Something may stop you on any road.', ['<b>' . resurrection_plain_text($trips) . '</b>']);
	} else {
		$lead = resurrection_dead_html('No free trips left today. Setting out takes 1 turn, and you have %s.', ['<b>' . number_format($turns) . '</b>']);
	}
	rawoutput('<p class="rz-lead">' . $lead . '</p>' . resurrection_dead_module($heard));
	if (($session['user']['superuser']&SU_EDIT_USERS) || !$none) {
		addnav("Travel");
		$said = resurrection_village_heard(static function (): void { modulehook("travel"); });
		cities_travel_roads(!$none, $free > 0);
		rawoutput(resurrection_dead_module($said));
	}
	rawoutput($story);
	module_display_events("travel", rtrim(RESURRECTION_CITIES_ROAD, '&'));
	page_footer(); exit;
}

/** The address every trip's link begins with: the travel hook's "Go to" links, of this module and of others. */
const RESURRECTION_CITIES_GO = 'runmodule.php?module=cities&op=travel&city=';

/**
 * The trips the travel hook linked, as rows: each link is taken out of the menu and made a press that pays
 * (resurrection_nav_press()), its row the link's own nav. The staff's free trip stays in the menu, a press too; no link
 * leads to where the player stands. A module's other links stay in the menu. With $rows false (no trip and no turn) only
 * the staff's trips are kept. $free says what a trip costs now.
 */
function cities_travel_roads(bool $rows, bool $free): void {
	global $navbysection, $session;
	$roads = []; $staff = [];
	foreach ($navbysection as $section => $navs) {
		foreach ($navs as $place => $nav) {
			if (!is_array($nav) || !is_string($nav[1] ?? null) || !str_starts_with($nav[1], RESURRECTION_CITIES_GO)) continue;
			parse_str((string)parse_url($nav[1], PHP_URL_QUERY), $query);
			$to = is_string($query['city'] ?? null) ? $query['city'] : '';
			if ($to === (string)$session['user']['location']) { unset($navbysection[$section][$place]); continue; }
			if (($query['su'] ?? '') === '1') { $staff[] = [$nav[1], $to]; continue; }
			unset($navbysection[$section][$place]);
			if ($rows) $roads[] = [$nav, $to];
		}
	}
	$places = cities_places();
	$made = new \ArrayObject();
	rawoutput(resurrection_made_last(static function () use ($roads, $staff, $made): void {
		// A first read writes a preference's default: read the ones the trips' tokens are bound to before they are made.
		get_module_pref('traveltoday', 'cities');
		get_module_pref('homecity', 'cities');
		foreach ($staff as [$link, $to]) {
			resurrection_nav_press($link, cities_travel_scope($to, true),
				resurrection_shop_as_saved(static fn (): string => cities_travel_context('travel', $to, true)));
		}
		foreach ($roads as [$nav, $to]) {
			unset($nav['translate']);
			// Its token is bound below, of the player as the page saves them.
			resurrection_nav_press($nav[1], cities_travel_scope($to, false), '');
			$GLOBALS['resurrection_nav_made'] = null;
			if (private_addnav(...array_values($nav)) === false || $GLOBALS['resurrection_nav_made'] === null) continue;
			$made->append([$to, $GLOBALS['resurrection_nav_made']]);
		}
	}, static function () use ($made, $places, $free): string {
		$items = '';
		tlschema('module-cities');
		$cost = (string)translate_inline($free ? 'a free trip' : '1 turn');
		foreach ($made as [$to, $link]) {
			try {
				$bound = resurrection_shop_as_saved(static fn (): string => cities_travel_context('travel', $to, false));
			} catch (Throwable $error) {
				// The rest of the page stands without it.
				\Resurrection\Http\FailureLog::record($error);
				continue;
			}
			$link['press'] = resurrection_action_fields(cities_travel_scope($to, false), $bound);
			$items .= cities_road_row($to, $places[$to] ?? null, $link, $cost);
		}
		tlschema();
		return $items === '' ? '' : '<ul class="rz-people rz-roads">' . $items . '</ul>';
	}));
}

/**
 * One village's row: who lives there, with their race's portrait, how safe the road is and "Set Out". The capital's is a
 * human's; a race of a host's is named by its own word, with the unknown portrait; a place with no race has no such line.
 *
 * @param array<string, mixed> $made what private_addnav() left of the trip's link
 */
function cities_road_row(string $to, mixed $kind, array $made, string $cost): string {
	require_once __DIR__ . '/../src/Ui/Art.php';
	$race = ''; $who = '';
	if ($to === (string)getsetting("villagename", LOCATION_FIELDS)) {
		[$race, $who] = ['Human', (string)translate_inline('The capital')];
	} elseif (is_string($kind) && str_starts_with($kind, 'village-') && strlen($kind) > 8) {
		$race = substr($kind, 8);
		$said = ['Elf'=>'The elves', 'Dwarf'=>'The dwarves', 'Troll'=>'The trolls', 'Human'=>'The humans'][$race] ?? null;
		$who = $said !== null ? (string)translate_inline($said) : full_sanitize((string)translate_inline($race, 'race'));
	}
	$art = \Resurrection\Ui\Art::portrait($race, $to);
	// The name stands beside it, so the picture says nothing of its own.
	$portrait = $art === null ? '<span class="rz-who-none" aria-hidden="true"></span>'
		: '<img src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="' . $art['width'] . '" height="' . $art['height'] . '" loading="lazy">';
	$dangerous = cities_dangerous($to);
	$road = (string)translate_inline($dangerous ? 'A dangerous road' : 'A safer road');
	$key = $made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>';
	// A screen reader hears what the press does, where to and what it costs.
	$words = $key . resurrection_plain_text((string)translate_inline('Set Out')) . '<span class="rz-sr"> '
		. resurrection_plain_text(resurrection_shop_format('to %s, %s', [full_sanitize($to), $cost])) . '</span>';
	return '<li class="rz-who">' . $portrait . '<div class="rz-who-text"><span class="rz-who-name"><b>' . resurrection_comment_markup($to) . '</b></span> <small>'
		. ($who === '' ? '' : '<span>' . resurrection_plain_text($who) . '</span> ')
		. '<span class="' . ($dangerous ? 'rz-risk' : 'rz-safe') . '">' . resurrection_plain_text($road) . '</span></small></div>'
		. $made['button'] . resurrection_nav_tag($made, $words, resurrection_button_class()) . '</li>';
}

/**
 * What a GET of the road shows: the stored road fight while one waits; else the journey's Continue while one goes on;
 * else the travel page. A GET changes nothing.
 */
function cities_road_page(): never {
	global $session;
	if (cities_has_fight()) {
		cities_road_scene(true);
		$state = cities_fight_state();
		page_header("You've been waylaid!");
		require_once 'lib/extended-battle.php';
		$GLOBALS['enemycounter'] = count($state['enemies']);
		$GLOBALS['options'] = $state['options'];
		show_enemies(autosettarget($state['enemies']));
		cities_fight_forms();
		page_footer(); exit;
	}
	if ($session['user']['badguy'] !== '' && !empty($session['user']['alive'])) {
		// A fight this route cannot continue: the forest's, the Dragon's, another route's, or one no route reads now. Its
		// way out is the village: the road would refuse it again.
		resurrection_refuse_page(409, "You cannot travel now: you are in the middle of a fight. Nothing was changed.", "Travel",
			"You cannot travel now: you are in the middle of a fight. Nothing was changed.");
	}
	$journey = cities_journey();
	if ($journey !== '' && !empty($session['user']['alive'])) {
		// The journey's page (maintenance task 66): where it goes, the one gold button, and nothing else to press.
		require_once __DIR__ . '/../lib/graveyard_view.php';
		cities_road_scene(true);
		page_header("The Road to %s", $journey);
		rawoutput(resurrection_dead_story([resurrection_dead_line("`%You are on the road to %s.`0`n`n", [$journey])], 'rz-shop-story rz-story-after'));
		rawoutput(cities_continue_way($journey));
		module_display_events("travel", rtrim(RESURRECTION_CITIES_ROAD, '&'));
		page_footer(); exit;
	}
	cities_travel_page();
}

/** The destination a trip names ($_GET['city']), checked: a place the game knows, not where the player stands. */
function cities_destination(): string {
	global $session;
	try { $to = \Resurrection\Http\Input::string($_GET, 'city'); }
	catch (InvalidArgumentException) { cities_refuse(400, "You did not set out: there is no such place to travel to. Nothing was changed."); }
	if (!isset(cities_places()[$to])) cities_refuse(400, "You did not set out: there is no such place to travel to. Nothing was changed.");
	if ($to == $session['user']['location']) cities_refuse(409, sprintf("You did not set out: you are already in %s. Nothing was changed.", full_sanitize($to)));
	return $to;
}

/**
 * Setting out for $to: a GET of the village's address shows the travel page (maintenance task 66; until then a page with one
 * button), and the POST of its "Set Out" pays and takes the road, once. A free travel is used first, then a forest fight, as
 * 1.0 paid; with neither it is refused. A superuser's trip (su=1, the Edit Users flag only) is 1.0's: free, never waylaid.
 */
function cities_set_out(): never {
	global $session;
	resurrection_fight_form_again();
	$to = cities_destination();
	$su = httpget('su') === '1';
	if ($su && !($session['user']['superuser'] & SU_EDIT_USERS)) cities_refuse(403, "You did not set out: only staff who can edit users travel as a superuser. Nothing was changed.");
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
		resurrection_checkday_on_rollover();
		if (cities_has_fight() || $session['user']['badguy'] !== '' || cities_journey() !== '') cities_road_page();
		cities_travel_page();
	}
	// A trip posted after the game day rolled over is refused before its action is spent: the travel page begins the
	// new day, whose travels and forest fights pay for it (resurrection_checkday_on_rollover()).
	if (resurrection_day_rolled_over()) {
		resurrection_require_post();
		resurrection_refuse_page(409, "You did not set out: a new day has begun. Nothing was changed.", "Travel",
			"You did not set out: a new day has begun. Nothing was changed.", ['Travel', RESURRECTION_CITIES_ROAD . 'op=travel']);
	}
	$context = cities_travel_context('travel', $to, $su);
	resurrection_consume_action(cities_travel_scope($to, $su), $context, true);
	if (array_diff(array_keys($_GET), ['module','op','city','d','su','c']) !== [] ||
		array_diff(array_keys($_POST), ['csrf_token','action_token']) !== []) cities_refuse(400, "You did not set out: the request was not one this page sends. Nothing was changed.");
	page_header("Travel");
	$printed = (string)$GLOBALS['output'];
	try {
		$result = resurrection_player_mutation(function () use ($to, $su, $context): string {
			global $session;
			$active = db_query("SELECT active FROM " . db_prefix("modules") . " WHERE modulename=? FOR UPDATE", true, ['cities']);
			if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('Cities is off.');
			if (cities_travel_context('travel', $to, $su, true) !== $context) throw new DomainException('Trip changed.');
			if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0) throw new DomainException('Not alive.');
			if ($session['user']['badguy'] !== '') throw cities_refusal("You did not set out: finish your fight first. Nothing was changed.");
			$journey = cities_journey();
			if ($journey !== '') throw cities_refusal(sprintf("You did not set out: you are already on the road to %s. Nothing was changed.", full_sanitize($journey)));
			if ($su) {
				// 1.0's superuser trip: free, and never waylaid.
				$session['user']['location'] = $to;
				return 'arrived';
			}
			$args = modulehook("count-travels", array('available'=>0,'used'=>0));
			$free = max(0, $args['available'] - $args['used']);
			if ($free > 0) {
				// Only increment travel used if they are still within
				// their allowance.
				set_module_pref("traveltoday", get_module_pref("traveltoday", "cities")+1, "cities");
			}elseif ($session['user']['turns']>0){
				$session['user']['turns']--;
			}else{
				throw cities_refusal("You did not set out: you have no free travel and no forest fight left today. Nothing was changed.");
			}
			set_module_pref("paidcost", 1, "cities");
			set_module_pref("destination", $to, "cities");
			return cities_road($to);
		});
	} catch (DomainException $error) {
		cities_refuse(409, $error->getCode() === 2800 ? $error->getMessage() : "You did not set out. Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		cities_refuse(500, "You did not set out. Nothing was changed.");
	}
	cities_outcome($result, $to, cities_event_heard($result, $printed));
}

/** Continue your journey: the road again to the journey's own destination, free. */
function cities_continue(): never {
	global $session;
	resurrection_fight_form_again();
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') cities_road_page();
	cities_road_scene(true);
	$to = cities_journey();
	$context = cities_travel_context('continue', $to, false);
	resurrection_consume_action('cities-continue', $context, true);
	if (array_diff(array_keys($_GET), ['module','op','c']) !== [] ||
		array_diff(array_keys($_POST), ['csrf_token','action_token']) !== []) cities_refuse(400, "You did not go on: the request was not one this page sends. Nothing was changed.");
	page_header("Travel");
	$printed = (string)$GLOBALS['output'];
	try {
		$result = resurrection_player_mutation(function () use ($to, $context): string {
			global $session;
			$active = db_query("SELECT active FROM " . db_prefix("modules") . " WHERE modulename=? FOR UPDATE", true, ['cities']);
			if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('Cities is off.');
			if (cities_travel_context('continue', $to, false, true) !== $context) throw new DomainException('Journey changed.');
			if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0) throw new DomainException('Not alive.');
			if ($session['user']['badguy'] !== '') throw cities_refusal("You did not go on: finish your fight first. Nothing was changed.");
			if ($to === '' || cities_journey() !== $to) throw cities_refusal("You did not go on: you are not on a journey. Nothing was changed.");
			if (!isset(cities_places()[$to])) {
				// The destination is no place now (its race module was turned off): the journey ends where it began.
				cities_journey_end();
				return 'ended';
			}
			return cities_road($to);
		});
	} catch (DomainException $error) {
		cities_refuse(409, $error->getCode() === 2800 ? $error->getMessage() : "You did not go on. Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		cities_refuse(500, "You did not go on. Nothing was changed.");
	}
	if ($result === 'ended') {
		output("`%%s is no place to travel to any more. You turn back.`0", full_sanitize($to));
		cities_travel_navs();
		page_footer(); exit;
	}
	cities_outcome($result, $to, cities_event_heard($result, $printed));
}

/** What the trip printed before it met an event, taken out of the page: it stands on top of the event's. */
function cities_event_heard(string $result, string $printed): string {
	return $result === 'event' || $result === 'found' ? resurrection_event_since($printed) : '';
}

/** A round of the road's fight (op fight or run): the POST fights; a GET shows the fight. */
function cities_round(string $op): never {
	global $session;
	resurrection_fight_form_again();
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') cities_road_page();
	cities_road_scene(true);
	try { $context = cities_fight_context(); }
	catch (Throwable) {
		resurrection_require_post();
		cities_refuse(409, "There is no fight on the road. Nothing was changed.");
	}
	resurrection_consume_action('cities-' . $op, $context, true);
	try {
		if (array_diff(array_keys($_GET), ['module','op','c']) !== [] ||
			array_diff(array_keys($_POST), ['csrf_token','action_token','rounds']) !== []) throw new InvalidArgumentException();
		$rounds = \Resurrection\Http\Input::choice($_POST, 'rounds', ['','five','ten','full'], '');
		if (($rounds !== '' && ($op !== 'fight' || !getsetting('autofight', 0))) ||
			($rounds === 'full' && getsetting('autofightfull', 0) != 1)) throw new InvalidArgumentException();
	} catch (InvalidArgumentException) {
		cities_refuse(400, "That is not a move in this fight. Nothing was changed.", "You've been waylaid!");
	}
	$to = cities_journey();
	page_header("You've been waylaid!");
	try {
		$result = resurrection_player_mutation(function () use ($op, $rounds, $context, $to): string {
			global $session, $companions;
			if (cities_fight_context(true) !== $context) throw new DomainException('Fight changed.');
			if ($op == "run" && e_rand(1, 5) < 3) {
				// They managed to get away.
				unsuspend_buffs();
				foreach ($companions as $key=>$companion) if (!empty($companion['expireafterfight'])) unset($companions[$key]);
				$session['user']['badguy'] = '';
				cities_journey_end();
				output("You set off running through the forest at a breakneck pace heading back the way you came.`n`n");
				$coward = get_module_setting("coward", "cities");
				if ($coward) {
					modulehook("cities-usetravel",
					array(
						"foresttext"=>array("In your terror, you lose your way and become lost, losing time for a forest fight.`n`n", $session['user']['location']),
						"traveltext"=>array("In your terror, you lose your way and become lost, losing precious travel time.`n`n", $session['user']['location']),
						)
					);
				}
				output("After running for what seems like hours, you finally arrive back at %s.", $session['user']['location']);
				return 'escaped';
			}
			return cities_battle(['module'=>'cities', 'op'=>$op, 'auto'=>$rounds], $to);
		});
	} catch (DomainException) {
		cities_refuse(409, "The fight did not go on. Nothing was changed.", "You've been waylaid!");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		cities_refuse(500, "The fight did not go on. Nothing was changed.", "You've been waylaid!");
	}
	if ($result === 'escaped') {
		page_header("Escape");
		addnav(array("Enter %s",$session['user']['location']), "village.php");
		page_footer(); exit;
	}
	cities_outcome($result, $to);
}

/**
 * A special ability in the road's fight: the POST runs it as the fight's round, as the forest's does
 * (resurrection_forest_specialty()); a GET shows the fight.
 */
function cities_specialty(): never {
	global $session;
	resurrection_fight_form_again();
	require_once 'lib/specialty_combat.php';
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') cities_road_page();
	cities_road_scene(true);
	$to = cities_journey();
	page_header("You've been waylaid!");
	try {
		$specialty = resurrection_combat_specialty(false, 'travel');
		$context = resurrection_combat_context($specialty);
		resurrection_consume_action('travel-specialty', $context, true);
		if (array_diff(array_keys($_POST), ['csrf_token','action_token','level']) !== [] ||
			array_diff(array_keys($_GET), ['module','op','c']) !== []) throw new InvalidArgumentException();
		$level = \Resurrection\Http\Input::choice($_POST, 'level', ['1','2','3','5'], '');
		if ($level === '') throw new InvalidArgumentException();
		$result = resurrection_player_mutation(function () use ($context, $level, $to): string {
			global $session;
			$locked = resurrection_combat_specialty(true, 'travel');
			if (resurrection_combat_context($locked) !== $context || $locked['skill'] < (int)$level || $locked['uses'] < (int)$level) throw new DomainException();
			// The specialty's handler receives only the server's identity and the typed level.
			$GLOBALS['module_prefs'] = [];
			return cities_battle(['module'=>'cities', 'op'=>'fight', 'skill'=>$session['user']['specialty'], 'l'=>$level], $to);
		});
	} catch (InvalidArgumentException) {
		cities_refuse(400, "That is not a move in this fight. Nothing was changed.", "You've been waylaid!");
	} catch (DomainException) {
		cities_refuse(409, "The fight did not go on. Nothing was changed.", "You've been waylaid!");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		cities_refuse(500, "The fight did not go on. Nothing was changed.", "You've been waylaid!");
	}
	cities_outcome($result, $to);
}

function cities_run(){
	global $session;
	$op = httpget("op");
	if ($op == "faq") {
		// Its part of the help is a page for anyone, signed in or not, outside forced navigation, and never an event's page
		// (1.0 ran a pending event first, so the FAQ link from the petition page could show the event instead).
		cities_faq();
	}
	require_once("lib/forcednavigation.php");
	do_forced_nav(false, false);
	require_once 'lib/player_mutation.php';

	// I really don't like this being out here, but it has to be since
	// events can define their own op=.... and we might need to handle them
	// otherwise things break.
	require_once("lib/events.php");
	require_once("lib/event_view.php");
	// While an event waits, the form of the trip that met it, sent again, gets the same answer (maintenance task 64).
	resurrection_event_opened_again(rtrim(RESURRECTION_CITIES_ROAD, '&'));
	if ($session['user']['specialinc'] != "" || httpget("eventhandler")){
		// An event runs on the road: its pages are drawn by handle_event(), so the road is said first.
		cities_road_scene(true);
		$in_event = handle_event("travel", RESURRECTION_CITIES_ROAD, "Travel");
		if ($in_event) cities_event_over();
		cities_road_scene(false);
	}

	if ($op == "travel") {
		if (!array_key_exists('city', $_GET)) {
			if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
				resurrection_require_post();
				cities_refuse(400, "That is not a request the travel page sends. Nothing was changed.");
			}
			if (cities_has_fight() || $session['user']['badguy'] !== '' || cities_journey() !== '') cities_road_page();
			cities_travel_page();
		}
		cities_set_out();
	}
	if ($op == "fight" || $op == "run") cities_round($op);
	if ($op == "specialty") cities_specialty();
	if ($op == "continue") cities_continue();
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
		resurrection_require_post();
		if ($op === 'leave' || $op === 'leaveleave') {
			// The Dark Horse Tavern met on the road, left: the same press sent again gets the page it gave (maintenance task 65).
			resurrection_fight_form_again();
			resurrection_refuse_action(409, 'Expired or repeated action.', cities_way());
		}
		if (resurrection_event_choice($op)) {
			// An event's choice when none waits: sent again it gets the page its first press gave, else the way back to the road.
			resurrection_fight_form_again();
			resurrection_refuse_action(409, 'Expired or repeated action.', cities_way());
		}
		cities_refuse(400, "That is not a request the travel page sends. Nothing was changed.");
	}
	cities_road_page();
}

function cities_faq() {
	global $session;
	require_once("lib/help_view.php");
	tlschema("faq");
	resurrection_help_header("Travel and the Other Villages");
	$asked = array();
	resurrection_help_ask($asked, "`^1. Why, oh why did you activate such a (choose one [wondrous, horrible]) feature?`n");
	resurrection_help_say($asked, "`@For kicks, of course. We like to mess with your head.`n");
	resurrection_help_say($asked, "But seriously, have you looked at the user list?  On lotgd.net, we've got over 6,000 people cramming themselves into the Village Square and trying to get their voices heard! Too much! Too much!`n");
	resurrection_help_say($asked, "In the interests of sanity, we've made more chat boards. And in the interests of game continuity, we've put them into separate villages with many cool new features.`n`n");
	resurrection_help_say($asked, "If you are a smaller server, this might not be right for you, but we think it works okay there too.`n`n");
	resurrection_help_ask($asked, "`^2. How do I go to other villages?`n");
	resurrection_help_say($asked, "`@Walk, skate, take the bus...`n");
	resurrection_help_say($asked, "Or press Travel on the village's map.`n`n");
	resurrection_help_ask($asked, "`^3. How does travelling work?`n");
	resurrection_help_say($asked, "`@Pretty well, actually. Thanks for asking.`n");
	resurrection_help_say($asked, "You get some number of  free travels per day (%s on this server) in which you can travel to any other village you want.", array(get_module_setting("allowance", "cities")));
	resurrection_help_say($asked, "Also, it is possible for the admin to give additional free travels with some mounts.");
	resurrection_help_say($asked, "After that, you use up one forest fight per travel.");
	resurrection_help_say($asked, "After that...well, we hope you like where you end up.");
	resurrection_help_say($asked, "Since all major economic transactions come through %s (the capital of the region), the roads to and from there have been fortified to protect against monsters from wandering onto them.", array(resurrection_setting_now("villagename")));
	resurrection_help_say($asked, "That was a while back though, and the precautions are no longer perfect.`n");
	resurrection_help_say($asked, "Travel between the other villages have no such precautions.`n");
	resurrection_help_say($asked, "In either case, you might want to heal yourself before travelling.");
	resurrection_help_say($asked, "You have been warned.`n`n");
	resurrection_help_ask($asked, "`^4. Where's (the Inn, the forest, my training master, etc.)?`n");
	resurrection_help_say($asked, "`@Look around. Do you see it? No? Then it's not here.`n");
	resurrection_help_say($asked, "The problem's usually:`n");
	resurrection_help_say($asked, "a) It's actually there, you just missed it the first time around.`n");
	resurrection_help_say($asked, "b) It's in another village, try travelling.`n");
	// 1.0's answer c) sent players to the network link on the login page, and its question 6 sent them to pay (the
	// Hunter's Lodge, or donating money): this game has no such link and takes no payment, so both are gone and what
	// followed moves up (Jim's decision of 2026-12-20).
	resurrection_help_say($asked, "c) Are you sure you didn't just see that feature in a dream?`n`n");
	resurrection_help_ask($asked, "`^5. I've used up my free travels and forest fights. How do I travel now?`n");
	resurrection_help_say($asked, "`@We hope you like where you've ended up, because you're stuck there until the next new day.`n`n");
	if (is_module_active("newbieisland")) {
		$newbieisland=get_module_setting("villagename", "newbieisland");
		if (($session['user']['location'] ?? '') == $newbieisland) {
			$newbieisland = translate_inline($newbieisland);
			resurrection_help_ask($asked, "`^6. I'm on %s.", array($newbieisland), false, "Why can't I see the Travel link or any of the other stuff this section talks about?`n");
			resurrection_help_say($asked, "`@You need at least 5 levels in search, or a Ring of Finding +2 to see any of this stuff.`n");
			resurrection_help_say($asked, "If you haven't figured it out by now, this second answer is always the real one.");
			resurrection_help_say($asked, "You'll only be able to see Travel once you leave %s.", array($newbieisland));
			resurrection_help_say($asked, "Feel free to skip the rest of this section and come back to it later.`n`n");
		}
	}
	rawoutput(resurrection_help_questions($asked));
	paper_footer();
}

?>
