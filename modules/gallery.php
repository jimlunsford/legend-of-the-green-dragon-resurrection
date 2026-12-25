<?php
// Thornquill's Gallery, a module for Legend of the Green Dragon: Resurrection.
// Copyright (c) 2026 Jim Lunsford.
// A Phoenix 2:33 LLC Project.
//
// You may use, change and share this module under either of these licenses, as you choose:
// - the GNU Affero General Public License, version 3 or (at your option) any later version, with the additional permission below; or
// - Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of Legend of the Green Dragon 1.1.2.
//
// Additional permission under GNU AGPL version 3 section 7: If you modify this module, or any covered work, by combining it with Legend of the Green Dragon 1.1.2 or a work based on it, such as Legend of the Green Dragon: Resurrection (or a modified version of either), containing parts covered by the terms of Creative Commons Attribution-NonCommercial-ShareAlike 2.0, Jim Lunsford grants you additional permission to convey the resulting work and to run it so that users interact with it over a network.
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
Resurrection (maintenance task 31, docs/history/maintenance/MAINT31-20261220.md): a shop on Market Street in the capital,
beside Deimos' Haberdashery, kept by Odile Thornquill, limner and keeper of the herald's rolls. It is cosmetic only:
nothing it sells changes a stat, a fight, a reward or a turn.

- The rolls: a dragon kill title the player earned before (a title of the titles table at a kill count below theirs, in
  their gender), shown until their next dragon kill, which gives them that kill's title (lib/dragon_outcomes.php).
- The wall: the game's own portraits (assets/portraits/, its kit assets/portraits/creature/kit.json), each unlocked by a
  deed and then bought and kept for good: a creature once beaten (recorded from the day the gallery is installed), a
  master once beaten or passed, the Green Dragon after a dragon kill, and any race from the start. One owned portrait is
  shown in place of the race portrait, through the playerportrait hook (lib/pageparts.php).

Storage is module preferences only: "u:c:<creatureid>" and "u:m:<masterid>" for a recorded unlock, "o:<key>" for an
owned portrait, and "shown" for the portrait shown (a key: "r:<race>", "c:<creatureid>", "m:<masterid>" or "d").

Version 1.1 (maintenance task 32, docs/history/maintenance/MAINT32-20261220.md) adds the profile page: honors on the bio page
from what the game already records, and a motto and up to five links the player writes, the module's own, with the staff's
Profiles page to block a motto and clear links. Its preferences: "motto" (the text, or the blocked marker while staff have
blocked it), "mottoblocked" ("1"), "link1" to "link5" (https addresses) and "profiletime" (when the profile last changed,
for the staff list's order).
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");

function gallery_getmoduleinfo(){
	$info = array(
		"name"=>"Thornquill's Gallery",
		"author"=>"Jim Lunsford",
		"version"=>"1.1",
		"category"=>"Village",
		"description"=>"A shop on Market Street in the capital: earlier dragon kill titles and portraits from the game's own art, cosmetic only. Also the profile page: honors, a motto and links on the bio page.",
		"settings"=>array(
			"Thornquill's Gallery Settings,title",
			"titleprice"=>"Price of a title from the rolls,int,0,2147483647|5000",
			// The level's square times this: at most 6628035, so level 18 (the kit's highest) stays within 2147483647.
			"levelprice"=>"Price of a creature or master portrait: its level times its level times this,int,0,6628035|100",
			"raceprice"=>"Price of another race's portrait (the player's own is free),int,0,2147483647|1000",
			"dragonprice"=>"Price of the Green Dragon's portrait,int,0,2147483647|50000",
				"linklevel"=>"Level from which a player may add links to their profile (a player with a dragon kill always may),int,1,15|5",
			),
		);
	return $info;
}

function gallery_install(){
	module_addhook("village");
	module_addhook("battle-victory");
	module_addhook("playerportrait");
	module_addhook("biotop");
	module_addhook("biostat");
	module_addhook("bioinfo");
	module_addhook("superuser");
	// A module upgrade runs this again and keeps the settings, adding none: a game upgraded from 1.0 gets the setting
	// 1.1 declares (linklevel) with its default, as the fresh install writes it, and one already there is left alone.
	foreach (gallery_getmoduleinfo()['settings'] as $key => $descriptor) {
		$parts = explode('|', (string)$descriptor, 2);
		if (!is_string($key) || !isset($parts[1])) continue;
		db_query('INSERT INTO ' . db_prefix('module_settings') . ' (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting=VALUES(setting)', true, ['gallery', $key, $parts[1]]);
	}
	return true;
}

function gallery_uninstall(){
	// Every uninstall removes the module's settings and preferences; with the hook gone each player shows their race's
	// portrait again. A bought title stays until that player's next dragon kill.
	return true;
}

function gallery_dohook($hookname, $args){
	global $session;
	switch($hookname){
	case "village":
		if ($session['user']['location'] == getsetting("villagename", LOCATION_FIELDS)){
			tlschema($args['schemas']['marketnav']);
			addnav($args["marketnav"]);
			tlschema();
			addnav("y?Thornquill's Gallery","runmodule.php?module=gallery");
		}
		break;
	case "battle-victory":
		// Inside the fight's own transaction. Recording an unlock never changes or refuses a fight: a failure to read or
		// write the gallery's data is logged (its class, file and line, no player value), and the fight goes on.
		try {
			gallery_record_victory($args);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "playerportrait":
		// The portrait shown, if the player owns it: the account core names (acctid, a comment's author since maintenance
		// task 36), else the signed-in player. Core resolves the answer, and anything it cannot falls back to the race
		// portrait. A failure to read leaves the race portrait.
		try {
			$shown = gallery_shown(array_key_exists('acctid', $args) ? (int)$args['acctid'] : (int)($session['user']['acctid'] ?? 0));
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			break;
		}
		if ($shown !== null) {
			[$args['kind'], $args['id']] = $shown;
		}
		break;
	case "biotop":
		// The player's own bio page offers the editing page; nobody else's does.
		if (!empty($session['user']['loggedin']) && (int)($args['acctid'] ?? 0) === (int)$session['user']['acctid']) {
			addnav("Profile");
			addnav("Edit your motto and links", "runmodule.php?module=gallery&op=profile");
		}
		break;
	case "biostat":
		// The bio page never fails for a profile line: a failure to read is logged (no player value) and the page goes on.
		try {
			gallery_show_honors($args);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "bioinfo":
		try {
			gallery_show_profile($args);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "superuser":
		if ($session['user']['superuser'] & SU_EDIT_COMMENTS) {
			addnav("Module Configurations");
			// admin=true lets runmodule.php run the page while the module is off. Named as its page is (page_header).
			addnav("Profiles", "runmodule.php?module=gallery&op=profiles&admin=true");
		}
		break;
	}
	return $args;
}

/**
 * The kit's seeded creatures and masters, by id: name and level, the art's own (assets/portraits/creature/kit.json),
 * and the Green Dragon's name. A kit the game cannot read is refused (DomainException).
 *
 * @return array{creature: array<string, array{name: string, level: int}>, master: array<string, array{name: string, level: int}>, dragon: string}
 */
function gallery_kit(): array {
	static $kit = null;
	if ($kit !== null) return $kit;
	$raw = @file_get_contents(__DIR__ . '/../assets/portraits/creature/kit.json');
	$data = is_string($raw) ? json_decode($raw, true) : null;
	if (!is_array($data) || !is_array($data['creature'] ?? null) || !is_array($data['master'] ?? null)
		|| !is_string($data['special']['green-dragon']['name'] ?? null)) {
		throw new DomainException('Invalid portrait kit.');
	}
	$read = static function (array $entries): array {
		$out = [];
		foreach ($entries as $id => $entry) {
			$id = (string)$id;
			if (preg_match('/\A[1-9][0-9]{0,9}\z/', $id) !== 1 || !is_array($entry) || !is_string($entry['name'] ?? null)
				|| !is_int($entry['level'] ?? null) || $entry['level'] < 1) {
				throw new DomainException('Invalid portrait kit.');
			}
			$out[$id] = ['name'=>$entry['name'], 'level'=>$entry['level']];
		}
		return $out;
	};
	$kit = ['creature'=>$read($data['creature']), 'master'=>$read($data['master']), 'dragon'=>$data['special']['green-dragon']['name']];
	return $kit;
}

/** Records the unlock a won fight gives: a seeded creature (any fight but training, PvP and the dragon) or a master (training). */
function gallery_record_victory(array $badguy): void {
	global $session;
	$type = (string)($badguy['type'] ?? '');
	if (in_array($type, ['pvp', 'dragon'], true) || empty($session['user']['loggedin'])) return;
	$id = $badguy['creatureid'] ?? null;
	if (is_int($id)) $id = (string)$id;
	if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,9}\z/', $id) !== 1) return;
	$kit = gallery_kit();
	$kind = $type === 'train' ? 'm' : 'c';
	if (!isset($kit[$kind === 'm' ? 'master' : 'creature'][$id])) return;
	$user = (int)$session['user']['acctid'];
	set_module_pref("u:$kind:$id", '1', 'gallery', $user);
}

/**
 * The portrait the player shows, as [kind, id] for the playerportrait hook, or null for their race's: the "shown" key,
 * only while they own it. One query.
 *
 * @return array{string, string}|null
 */
function gallery_shown(int $id): ?array {
	if ($id < 1) return null;
	$rows = db_query("SELECT shown.value FROM " . db_prefix('module_userprefs') . " AS shown JOIN " . db_prefix('module_userprefs') . " AS owned ON owned.modulename=shown.modulename AND owned.userid=shown.userid AND owned.setting=CONCAT('o:', shown.value) WHERE shown.modulename=? AND shown.userid=? AND shown.setting=? AND owned.value=?",
		true, ['gallery', $id, 'shown', '1']);
	if (count($rows) !== 1) return null;
	$key = gallery_key((string)$rows[0]['value']);
	if ($key === null) return null;
	return [['r'=>'race', 'c'=>'creature', 'm'=>'master', 'd'=>'dragon'][$key[0]], $key[1]];
}

/**
 * A portrait's key read: ["r", race], ["c", creatureid], ["m", masterid] or ["d", ""], or null for anything else. The
 * race is one of the four with a portrait; the ids are whole numbers above 0 (the kit says which are seeded).
 *
 * @return array{string, string}|null
 */
function gallery_key(string $key): ?array {
	if ($key === 'd') return ['d', ''];
	if (preg_match('/\Ar:(human|elf|dwarf|troll)\z/', $key, $match) === 1) return ['r', $match[1]];
	if (preg_match('/\A([cm]):([1-9][0-9]{0,9})\z/', $key, $match) === 1) return [$match[1], $match[2]];
	return null;
}

/**
 * The gallery's settings as declared, each checked against its declaration (resurrection_settings_rules()), read with
 * locks for a purchase. A stored value the declaration refuses closes the shop: DomainException.
 *
 * @return array{0: array<string, array<string, mixed>>, 1: array<string, mixed>} the declarations and the values
 */
function gallery_setting_values(bool $lock = false): array {
	require_once 'lib/typed_editor.php';
	$schema = \Resurrection\Http\SettingDescriptor::declare(gallery_getmoduleinfo()['settings']);
	$values = resurrection_settings_values('gallery', $lock);
	try {
		resurrection_settings_rules('gallery', $schema, $values);
	} catch (InvalidArgumentException $error) {
		throw new DomainException('Invalid gallery settings.', 0, $error);
	}
	return [$schema, $values];
}

/**
 * The gallery's prices, read with locks for a purchase.
 *
 * @return array{titleprice:int,levelprice:int,raceprice:int,dragonprice:int}
 */
function gallery_settings(bool $lock = false): array {
	[$schema, $values] = gallery_setting_values($lock);
	$value = static fn (string $key): int => (int)($values[$key] ?? $schema[$key]['default']);
	return ['titleprice'=>$value('titleprice'), 'levelprice'=>$value('levelprice'), 'raceprice'=>$value('raceprice'), 'dragonprice'=>$value('dragonprice')];
}

/** The level from which a player may add links to their profile (maintenance task 32): the setting linklevel, 1 to 15. */
function gallery_linklevel(bool $lock = false): int {
	[$schema, $values] = gallery_setting_values($lock);
	return (int)($values['linklevel'] ?? $schema['linklevel']['default']);
}

/**
 * The player's gallery preferences as the database holds them ("u:…" unlocks, "o:…" owned portraits, "shown"), read
 * fresh, with a lock for a purchase.
 *
 * @return array<string, string>
 */
function gallery_prefs(int $id, bool $lock = false): array {
	$rows = $lock
		? db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? FOR UPDATE', true, ['gallery', $id])
		: db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=?', true, ['gallery', $id]);
	unset($GLOBALS['module_prefs'][$id]['gallery']);
	return array_column($rows, 'value', 'setting');
}

/**
 * How many creatures a player has unlocked and how many portraits they own: plain queries on the preferences.
 *
 * @return array{unlocked:int,owned:int}
 */
function gallery_counts(int $id): array {
	$count = static fn (string $like): int => (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? AND setting LIKE ? AND value=?', true, ['gallery', $id, $like, '1'])[0]['n'];
	return ['unlocked'=>$count('u:c:%'), 'owned'=>$count('o:%')];
}

/**
 * How many portraits a player owns, the honors' count (maintenance task 32): the "o:" records, plus their own race's,
 * which is always theirs and never recorded unless they bought it as another race once (counted once).
 */
function gallery_owned_count(int $id, ?string $ownrace): int {
	$owned = gallery_counts($id)['owned'];
	if ($ownrace === null) return $owned;
	$has = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? AND setting=? AND value=?', true, ['gallery', $id, 'o:' . $ownrace, '1']);
	return $owned + ((int)$has[0]['n'] === 0 ? 1 : 0);
}

/**
 * Whether the player has unlocked a portrait ($key read by gallery_key()): a race always; a creature by the gallery's
 * own record; a master by its record, a level in this cycle above the master's or a dragon kill; the Green Dragon by a
 * dragon kill. $player holds level and dragonkills.
 *
 * @param array{string, string} $key
 * @param array<string, string> $prefs
 * @param array<array-key, mixed> $player
 */
function gallery_unlocked(array $key, array $prefs, array $player): bool {
	$kit = gallery_kit();
	$kills = (int)($player['dragonkills'] ?? 0);
	return match ($key[0]) {
		'r' => true,
		'c' => isset($kit['creature'][$key[1]]) && ($prefs['u:c:' . $key[1]] ?? '') === '1',
		'm' => isset($kit['master'][$key[1]]) && (($prefs['u:m:' . $key[1]] ?? '') === '1' || $kills > 0
			|| (int)($player['level'] ?? 0) > $kit['master'][$key[1]]['level']),
		'd' => $kills > 0,
		default => false,
	};
}

/**
 * A portrait's price: a creature or master its kit level squared times levelprice, another race raceprice, the Green
 * Dragon dragonprice.
 *
 * @param array{string, string} $key
 * @param array{titleprice:int,levelprice:int,raceprice:int,dragonprice:int} $settings
 */
function gallery_price(array $key, array $settings): int {
	$kit = gallery_kit();
	return match ($key[0]) {
		'c' => $kit['creature'][$key[1]]['level'] ** 2 * $settings['levelprice'],
		'm' => $kit['master'][$key[1]]['level'] ** 2 * $settings['levelprice'],
		'r' => $settings['raceprice'],
		'd' => $settings['dragonprice'],
		default => throw new DomainException('Invalid portrait.'),
	};
}

/** What a portrait shows, as the story names it ($key read by gallery_key()). */
function gallery_name(array $key): string {
	$kit = gallery_kit();
	return match ($key[0]) {
		'c' => $kit['creature'][$key[1]]['name'],
		'm' => $kit['master'][$key[1]]['name'],
		'r' => translate_inline(ucfirst($key[1]), "race"),
		'd' => $kit['dragon'],
		default => '',
	};
}

/** A race as a portrait key, or null when it is not one of the four with a portrait. */
function gallery_race_key(string $race): ?string {
	$race = strtolower(trim($race));
	return in_array($race, ['human', 'elf', 'dwarf', 'troll'], true) ? 'r:' . $race : null;
}

/** The player's own race as a portrait key, or null when it is not one of the four with a portrait. */
function gallery_own_race(): ?string {
	global $session;
	return gallery_race_key((string)($session['user']['race'] ?? ''));
}

/** A refusal whose message the player is shown (gallery_run()); any other DomainException gets the general one. */
function gallery_refusal(string $message): DomainException {
	return new DomainException($message, 3100);
}

/**
 * Locks the module's row, the settings and the player's preferences for a purchase, inside its transaction. The shop is
 * closed (DomainException) when the module is off, the player is dead or a setting cannot be read.
 *
 * @return array{settings: array{titleprice:int,levelprice:int,raceprice:int,dragonprice:int}, prefs: array<string, string>}
 */
function gallery_lock(int $id): array {
	global $session;
	$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, ['gallery']);
	if (count($active) !== 1 || (int)$active[0]['active'] !== 1 || empty($session['user']['alive'])) throw new DomainException('The gallery is closed.');
	$settings = gallery_settings(true);
	return ['settings'=>$settings, 'prefs'=>gallery_prefs($id, true)];
}

/**
 * The titles on the player's rolls: every title of the titles table at a kill count below theirs, in their gender, but
 * the one they show now, each once (the first titleid that gives it), by kill count.
 *
 * @param array<array-key, mixed> $player
 * @return list<array{titleid:int,dk:int,title:string}>
 */
function gallery_rolls(array $player): array {
	$column = empty($player['sex']) ? 'male' : 'female';
	$rows = db_query('SELECT titleid,dk,male,female FROM ' . db_prefix('titles') . ' WHERE dk<? ORDER BY dk,titleid', true, [(int)($player['dragonkills'] ?? 0)]);
	$seen = [];
	$rolls = [];
	foreach ($rows as $row) {
		$title = (string)$row[$column];
		if ($title === '' || $title === (string)($player['title'] ?? '') || isset($seen[$title])) continue;
		$seen[$title] = true;
		$rolls[] = ['titleid'=>(int)$row['titleid'], 'dk'=>(int)$row['dk'], 'title'=>$title];
	}
	return $rolls;
}

/**
 * Buys a title from the rolls for the signed-in player, in one transaction with the account, the module's settings
 * and the player's preferences locked: the gold is taken and the title and name set together, or nothing is. The
 * story's refusals change nothing: "custom" (staff set a custom title) and "nogold". A refusal of the request itself is
 * a DomainException; one the player is told is gallery_refusal()'s.
 *
 * @return array{result:string,price:int,name:string}
 */
function gallery_buy_title(int $titleid): array {
	require_once 'lib/player_mutation.php';
	require_once 'lib/names.php';
	return resurrection_player_mutation(function () use ($titleid): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		$settings = gallery_lock($id)['settings'];
		$price = $settings['titleprice'];
		$result = ['price'=>$price, 'name'=>''];
		if ((string)$session['user']['ctitle'] !== '') return ['result'=>'custom'] + $result;
		$title = null;
		foreach (gallery_rolls($session['user']) as $roll) if ($roll['titleid'] === $titleid) $title = $roll['title'];
		if ($title === null) throw gallery_refusal('You did not buy a title: that title is not on your rolls. Nothing was changed.');
		$name = change_player_title($title);
		if (!resurrection_name_fits($name, $title)) throw gallery_refusal('You did not buy a title: your name with that title would be too long. Nothing was changed.');
		if ((int)$session['user']['gold'] < $price) return ['result'=>'nogold'] + $result;
		$session['user']['gold'] -= $price;
		$session['user']['title'] = $title;
		$session['user']['name'] = $name;
		debuglog("spent $price gold on a title from the rolls at Thornquill's Gallery.");
		return ['result'=>'bought', 'price'=>$price, 'name'=>$name];
	});
}

/**
 * Chooses a portrait ($key) for the signed-in player, in one transaction as gallery_buy_title(): the player's own race
 * shows their race again, free ("ownrace"); an owned one is hung, free ("owned"); an unlocked one is bought with gold
 * on hand and hung ("bought", or "nogold"); a locked one sells nothing ("locked", or "dragonlocked").
 *
 * @return array{result:string,price:int,name:string}
 */
function gallery_choose(string $key): array {
	require_once 'lib/player_mutation.php';
	$read = gallery_key($key);
	if ($read === null) throw gallery_refusal('There is no such portrait on the wall. Nothing was changed.');
	$kit = gallery_kit();
	if (($read[0] === 'c' && !isset($kit['creature'][$read[1]])) || ($read[0] === 'm' && !isset($kit['master'][$read[1]]))) {
		throw gallery_refusal('There is no such portrait on the wall. Nothing was changed.');
	}
	return resurrection_player_mutation(function () use ($key, $read): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		['settings'=>$settings, 'prefs'=>$prefs] = gallery_lock($id);
		if ($key === gallery_own_race()) {
			if (isset($prefs['shown'])) set_module_pref('shown', '', 'gallery', $id);
			return ['result'=>'ownrace', 'price'=>0, 'name'=>gallery_name($read)];
		}
		if (!gallery_unlocked($read, $prefs, $session['user'])) {
			return ['result'=>$read[0] === 'd' ? 'dragonlocked' : 'locked', 'price'=>0, 'name'=>''];
		}
		$price = gallery_price($read, $settings);
		$name = gallery_name($read);
		if (($prefs['o:' . $key] ?? '') === '1') {
			set_module_pref('shown', $key, 'gallery', $id);
			return ['result'=>'owned', 'price'=>0, 'name'=>$name];
		}
		if ((int)$session['user']['gold'] < $price) return ['result'=>'nogold', 'price'=>$price, 'name'=>$name];
		$session['user']['gold'] -= $price;
		set_module_pref('o:' . $key, '1', 'gallery', $id);
		set_module_pref('shown', $key, 'gallery', $id);
		debuglog("spent $price gold on a portrait ($key) at Thornquill's Gallery.");
		return ['result'=>'bought', 'price'=>$price, 'name'=>$name];
	});
}

/**
 * The wall's groups, in order: races, masters, the creatures of each kit level, and the Green Dragon.
 *
 * @return array<string, string> group => nav label
 */
function gallery_groups(): array {
	$groups = ['races'=>'Races', 'masters'=>'Masters'];
	$levels = array_unique(array_column(gallery_kit()['creature'], 'level'));
	sort($levels);
	foreach ($levels as $level) $groups['level' . $level] = sprintf('Level %s Creatures', $level);
	$groups['dragon'] = 'The Green Dragon';
	return $groups;
}

/**
 * The portrait keys of a wall group, in order.
 *
 * @return list<string>
 */
function gallery_group_keys(string $group): array {
	$kit = gallery_kit();
	if ($group === 'races') return ['r:human', 'r:elf', 'r:dwarf', 'r:troll'];
	if ($group === 'dragon') return ['d'];
	$keys = [];
	if ($group === 'masters') {
		foreach ($kit['master'] as $id => $master) $keys[$master['level'] * 10000000000 + (int)$id] = 'm:' . $id;
	} elseif (preg_match('/\Alevel([1-9][0-9]?)\z/', $group, $match) === 1) {
		foreach ($kit['creature'] as $id => $creature) if ($creature['level'] === (int)$match[1]) $keys[(int)$id] = 'c:' . $id;
	}
	ksort($keys);
	return array_values($keys);
}

/**
 * A refused request in the game's frame, with one way out: $url, a gallery page whose GET only shows it (its own page by
 * default), or with null the village; the Shades for the dead.
 */
function gallery_refuse(int $status, string $message, ?string $url = 'runmodule.php?module=gallery', string $label = 'y?Return to the gallery'): never {
	global $session;
	$way = ($url === null || empty($session['user']['alive'])) ? null : [$label, $url];
	resurrection_refuse_page($status, $message, "Thornquill's Gallery", $message, $way);
}

/** A POST form of one button: its action, the form token, the action token and its hidden fields. */
function gallery_button(string $url, string $scope, array $fields, string $button): void {
	global $session;
	addnav("", $url);
	rawoutput("<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST'" . resurrection_presentation("inline-form") . ">");
	rawoutput(resurrection_action_fields($scope, (string)$session['user']['acctid']));
	foreach ($fields as $name => $value) {
		rawoutput("<input type='hidden' name='" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . "'>");
	}
	rawoutput("<input type='submit' class='" . resurrection_button_class() . "' value='" . htmlspecialchars($button, ENT_QUOTES, 'UTF-8') . "'>");
	rawoutput("</form>");
}

/** A portrait's picture, drawn half size, with its name as the alt text; nothing when the file is missing. */
function gallery_picture(array $key, string $name): void {
	require_once __DIR__ . '/../src/Ui/Art.php';
	$alt = trim(full_sanitize($name));
	$art = match ($key[0]) {
		'c' => \Resurrection\Ui\Art::creature($key[1], $alt),
		'm' => \Resurrection\Ui\Art::master($key[1], $alt),
		'r' => \Resurrection\Ui\Art::portrait($key[1], $alt),
		'd' => \Resurrection\Ui\Art::dragon($alt),
		default => null,
	};
	if ($art === null) return;
	rawoutput("<img src='" . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . "' alt='" . htmlspecialchars($art['alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
		. "' width='" . intdiv($art['width'], 2) . "' height='" . intdiv($art['height'], 2) . "'>");
}

/** The navs every gallery page offers: the rolls, the wall and the way back to the village (by the leaving line). */
function gallery_navs(): void {
	global $session;
	addnav("Thornquill's Gallery");
	addnav("R?The Rolls","runmodule.php?module=gallery&op=rolls");
	addnav("W?The Wall","runmodule.php?module=gallery&op=wall");
	addnav(array("V?Return to %s", $session['user']['location']), "runmodule.php?module=gallery&op=leave");
}

/** The wall's group navs. */
function gallery_group_navs(): void {
	addnav("The Wall");
	foreach (gallery_groups() as $group => $label) addnav($label, "runmodule.php?module=gallery&op=wall&group=$group");
}

/** One group of the wall: a frame for each portrait, empty while it is locked. */
function gallery_wall(string $group, array $settings): void {
	global $session;
	$id = (int)$session['user']['acctid'];
	$prefs = gallery_prefs($id);
	$own = gallery_own_race();
	$shown = $prefs['shown'] ?? '';
	if ($group === 'dragon') {
		$key = ['d', ''];
		if (!gallery_unlocked($key, $prefs, $session['user'])) {
			output("`7Odile's hand settles on the curtain and stays there. `&\"Not that one. Not yet.\"`0");
			return;
		}
		if (($prefs['o:d'] ?? '') !== '1') {
			output("`7Odile draws back the velvet curtain. The Green Dragon glares out of the largest frame in town, every scale picked out in green and gold.`n`n`&\"Only for those who've seen it close,\"`7 she says. `&\"%s gold. I had to imagine the breath.\"`0", $settings['dragonprice']);
		}
		output_notl("`n`n");
		gallery_picture($key, gallery_name($key));
		output_notl("`n");
		gallery_button("runmodule.php?module=gallery&op=paint", 'gallery-paint', ['portrait'=>'d'],
			($prefs['o:d'] ?? '') === '1' ? ($shown === 'd' ? translate_inline("On your wall") : translate_inline("Hang it")) : translate_inline("Buy it"));
		return;
	}
	rawoutput("<table border='0' cellpadding='2' cellspacing='1' align='center'" . resurrection_presentation("grid-fit") . ">");
	rawoutput("<tr class='trhead'><td>" . translate_inline("Frame") . "</td><td>" . translate_inline("Portrait") . "</td><td>"
		. translate_inline("Price") . "</td><td></td></tr>");
	foreach (gallery_group_keys($group) as $n => $key) {
		$read = (array)gallery_key($key);
		rawoutput("<tr class='" . ($n % 2 ? "trdark" : "trlight") . "'><td>");
		if (!gallery_unlocked($read, $prefs, $session['user'])) {
			// An empty frame: no picture and no name.
			output("`7An empty frame`0");
			rawoutput("</td><td></td><td></td><td>");
			gallery_button("runmodule.php?module=gallery&op=paint", 'gallery-paint', ['portrait'=>$key], translate_inline("Ask about it"));
			rawoutput("</td></tr>");
			continue;
		}
		$name = gallery_name($read);
		gallery_picture($read, $name);
		rawoutput("</td><td>");
		output_notl("`&%s`0", $name);
		rawoutput("</td><td>");
		$owned = ($prefs['o:' . $key] ?? '') === '1';
		if ($key === $own) {
			output("`@Your own face, free`0");
			$button = $shown === '' || $shown === $key ? translate_inline("On your wall") : translate_inline("Hang it");
		} elseif ($owned) {
			output("`@Yours`0");
			$button = $shown === $key ? translate_inline("On your wall") : translate_inline("Hang it");
		} else {
			output("`^%s`7 gold`0", gallery_price($read, $settings));
			$button = translate_inline("Buy it");
		}
		rawoutput("</td><td>");
		gallery_button("runmodule.php?module=gallery&op=paint", 'gallery-paint', ['portrait'=>$key], $button);
		rawoutput("</td></tr>");
	}
	rawoutput("</table>");
}

// ---------------------------------------------------------------------------------------------------------------------
// The profile page (maintenance task 32): honors, a motto and links.
// ---------------------------------------------------------------------------------------------------------------------

/** The motto's length, a link's, and how many links a player may have. */
const GALLERY_MOTTO_LENGTH = 60;
const GALLERY_LINK_LENGTH = 200;
const GALLERY_LINK_COUNT = 5;

/**
 * A profile as the preferences hold it: "motto" (the text, or the blocked marker while staff have blocked it),
 * "mottoblocked" ("1"), "link1" to "link5" and "profiletime".
 *
 * @param array<string, string> $prefs
 * @return array{motto:string, blocked:bool, links: array<int, string>, time:string}
 */
function gallery_profile(array $prefs): array {
	$links = [];
	for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) $links[$n] = (string)($prefs['link' . $n] ?? '');
	return ['motto'=>(string)($prefs['motto'] ?? ''), 'blocked'=>($prefs['mottoblocked'] ?? '') === '1', 'links'=>$links, 'time'=>(string)($prefs['profiletime'] ?? '')];
}

/** Whether a player may have links, and have them shown: at the link level, or with a dragon kill. */
function gallery_links_open(array $player, int $linklevel): bool {
	return (int)($player['level'] ?? 0) >= $linklevel || (int)($player['dragonkills'] ?? 0) > 0;
}

/** Deletes one of the module's preferences for a player (set_module_pref() has no way to remove a row). */
function gallery_pref_clear(int $id, string $name): void {
	db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? AND setting=?', true, ['gallery', $id, $name]);
	unset($GLOBALS['module_prefs'][$id]['gallery']);
}

/** Writes a preference, or removes it when the value is empty. */
function gallery_pref_write(int $id, string $name, string $value): void {
	if ($value === '') gallery_pref_clear($id, $name);
	else set_module_pref($name, $value, 'gallery', $id);
}

/**
 * Whether the word filter would change a text, by the filter's own lists, nasty_word_list() and good_word_list(),
 * matched the way soap() matches them (lib/censor.php), whoever asks: soap() lets a moderator's text through, and this
 * does not, so a moderator's links meet the check a player's do. With the filter off nothing changes.
 */
function gallery_filter_changes(string $text): bool {
	require_once 'lib/censor.php';
	require_once 'lib/sanitize.php';
	if (!getsetting("soap", 1)) return false;
	$output = full_sanitize($text);
	$exceptions = array_flip(good_word_list());
	foreach (nasty_word_list() as $word) {
		if (!is_string($word) || $word === '') continue;
		$times = (int)preg_match_all($word, $output, $matches);
		for ($x = 0; $x < $times; $x++) {
			$first = (string)$matches[0][$x];
			$second = (string)($matches[1][$x] ?? $first);
			$long = strlen($first) < strlen($second) ? $second : $first;
			if (!isset($exceptions[strtolower($long)])) return true;
		}
	}
	return false;
}

/** A refusal of what the player typed: its message is shown to them (gallery_profile_page()). */
function gallery_invalid(string $message): InvalidArgumentException {
	return new InvalidArgumentException($message, 3101);
}

/** A motto as it is stored: at most 60 characters after comment_sanitize(), counted with mb_strlen(). Empty clears it. */
function gallery_clean_motto(string $raw): string {
	require_once 'lib/sanitize.php';
	if (!mb_check_encoding($raw, 'UTF-8')) throw gallery_invalid("Your motto is not valid text. Nothing was changed.");
	$raw = trim($raw, ' ');
	if (preg_match('/[\x00-\x1f\x7f]/', $raw) === 1) throw gallery_invalid("Your motto cannot hold line breaks or control characters. Nothing was changed.");
	$motto = comment_sanitize($raw);
	if (mb_strlen($motto, 'UTF-8') > GALLERY_MOTTO_LENGTH) {
		throw gallery_invalid(sprintf("Your motto is too long: %s characters at most. Nothing was changed.", GALLERY_MOTTO_LENGTH));
	}
	return $motto;
}

/**
 * Why a link is refused, as the end of the sentence "Link 2 ...", or null when it is allowed: at most 200 characters, no
 * space or control character, FILTER_VALIDATE_URL, the https scheme, a host with a dot, no user name or password, and
 * the word filter would change nothing in it (an address cannot be rewritten, so one it would change is refused).
 */
function gallery_link_error(string $link): ?string {
	if (strlen($link) > GALLERY_LINK_LENGTH) return sprintf("is longer than %s characters", GALLERY_LINK_LENGTH);
	if (preg_match('/[\x00-\x20\x7f]/', $link) === 1) return "cannot hold spaces or control characters";
	if (filter_var($link, FILTER_VALIDATE_URL) === false) return "is not a valid address";
	$parts = parse_url($link);
	if (!is_array($parts) || !str_starts_with($link, 'https://') || ($parts['scheme'] ?? '') !== 'https') return "must start with https://";
	if (array_key_exists('user', $parts) || array_key_exists('pass', $parts)) return "cannot hold a user name or password";
	$host = (string)($parts['host'] ?? '');
	if ($host === '' || !str_contains($host, '.')) return "must have a host name with a dot in it";
	if (gallery_filter_changes($link)) return "is not allowed";
	return null;
}

/**
 * The editing page's posted fields, each only when posted: the motto and the five links, checked; any other field is
 * refused.
 *
 * @return array{motto: ?string, links: array<int, string>}
 */
function gallery_profile_input(): array {
	$names = ['csrf_token', 'action_token', 'motto'];
	for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) $names[] = 'link' . $n;
	if (array_diff(array_keys($_POST), $names) !== []) throw new InvalidArgumentException('Unexpected field.');
	$input = ['motto'=>null, 'links'=>[]];
	if (array_key_exists('motto', $_POST)) $input['motto'] = gallery_clean_motto(\Resurrection\Http\Input::string($_POST, 'motto'));
	for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) {
		if (!array_key_exists('link' . $n, $_POST)) continue;
		$link = trim(\Resurrection\Http\Input::string($_POST, 'link' . $n));
		$why = $link === '' ? null : gallery_link_error($link);
		if ($why !== null) throw gallery_invalid(sprintf("Link %s %s. Nothing was changed.", $n, $why));
		$input['links'][$n] = $link;
	}
	return $input;
}

/**
 * Locks the module's row, its settings and the player's preferences for a profile save, inside its transaction. The page
 * is closed (DomainException) when the module is off or a setting cannot be read.
 *
 * @return array{linklevel:int, prefs: array<string, string>}
 */
function gallery_profile_lock(int $id): array {
	$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, ['gallery']);
	if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('The gallery is closed.');
	return ['linklevel'=>gallery_linklevel(true), 'prefs'=>gallery_prefs($id, true)];
}

/**
 * Saves the signed-in player's motto and links, in one transaction with the account, the module's row and settings and
 * the player's preferences locked. Only the fields posted change: an empty one removes it. A blocked motto saves
 * nothing (a posted motto field refuses the save), and links below the link level are refused.
 *
 * @param array{motto: ?string, links: array<int, string>} $input
 */
function gallery_save_profile(array $input): void {
	require_once 'lib/player_mutation.php';
	resurrection_player_mutation(function () use ($input): void {
		global $session;
		$id = (int)$session['user']['acctid'];
		['linklevel'=>$linklevel, 'prefs'=>$prefs] = gallery_profile_lock($id);
		$profile = gallery_profile($prefs);
		if ($input['motto'] !== null && $profile['blocked']) {
			throw gallery_refusal("You cannot modify your motto. It has been blocked by the administrators! Nothing was changed.");
		}
		if ($input['links'] !== [] && !gallery_links_open($session['user'], $linklevel)) {
			throw gallery_refusal(sprintf("Links open at level %s. Nothing was changed.", $linklevel));
		}
		$changed = false;
		if ($input['motto'] !== null && $input['motto'] !== $profile['motto']) {
			gallery_pref_write($id, 'motto', $input['motto']);
			$changed = true;
		}
		foreach ($input['links'] as $n => $link) {
			if ($link === $profile['links'][$n]) continue;
			gallery_pref_write($id, 'link' . $n, $link);
			$changed = true;
		}
		if ($changed) gallery_stamp_profile($id);
	});
}

/** Marks the profile as changed now (the staff list's order); a profile with nothing on it, and not blocked, has no mark. */
function gallery_stamp_profile(int $id): void {
	$profile = gallery_profile(gallery_prefs($id, true));
	if ($profile['motto'] === '' && !$profile['blocked'] && array_filter($profile['links']) === []) gallery_pref_clear($id, 'profiletime');
	else set_module_pref('profiletime', date('Y-m-d H:i:s'), 'gallery', $id);
}

/** The honors lines of the bio page (the biostat hook), from what the game already records. */
function gallery_show_honors(array $target): void {
	$id = (int)($target['acctid'] ?? 0);
	if ($id < 1) return;
	$kills = (int)($target['dragonkills'] ?? 0);
	if ($kills > 0) {
		$best = (int)(db_query('SELECT bestdragonage FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$id])[0]['bestdragonage'] ?? 0);
		if ($best > 0) resurrection_bio_number("Fastest dragon kill", $best === 1 ? translate_inline("1 day") : sprintf_translate("%s days", number_format($best)));
	}
	$kit = gallery_kit();
	resurrection_bio_number("Creatures beaten", sprintf_translate("%s of %s", gallery_counts($id)['unlocked'], count($kit['creature'])));
	resurrection_bio_number("Portraits owned", sprintf_translate("%s of %s", gallery_owned_count($id, gallery_race_key((string)($target['race'] ?? ''))), count($kit['creature']) + count($kit['master']) + 5));
	$titles = db_query('SELECT COUNT(DISTINCT dk) AS n FROM ' . db_prefix('titles') . ' WHERE dk<=?', true, [$kills]);
	resurrection_bio_number("Titles reached", (string)(int)$titles[0]['n']);
}

/** The motto and links of the bio page (the bioinfo hook), after the bio. */
function gallery_show_profile(array $target): void {
	$id = (int)($target['acctid'] ?? 0);
	if ($id < 1) return;
	require_once 'lib/censor.php';
	$profile = gallery_profile(gallery_prefs($id));
	if ($profile['motto'] !== '') output("`^Motto: `@%s`n", soap($profile['motto']));
	if (!gallery_links_open($target, gallery_linklevel())) return;
	$links = array_filter($profile['links'], static fn (string $link): bool => $link !== '' && gallery_link_error($link) === null);
	if ($links === []) return;
	output("`^Links:`0`n");
	foreach ($links as $link) {
		rawoutput("<a href='" . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' rel='nofollow ugc noopener noreferrer'>"
			. htmlspecialchars(substr($link, strlen('https://')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a>");
		output_notl("`n");
	}
}

/** A labelled text field of the editing page. */
function gallery_profile_field(string $id, string $name, string $label, string $value, int $length): void {
	rawoutput("<p><label for='" . $id . "'>" . htmlspecialchars(translate_inline($label), ENT_QUOTES, 'UTF-8') . "</label> <input type='text' id='" . $id . "' name='" . $name
		. "' value='" . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' maxlength='" . $length . "' size='" . min(60, $length) . "' autocomplete='off'></p>");
}

/**
 * The player's own pages: the editing page (op=profile) and its save (op=saveprofile, a POST with the form token and a
 * one-use action token). Both are the signed-in player's, whatever their state.
 */
function gallery_profile_page(string $op): void {
	global $session;
	require_once 'lib/player_mutation.php';
	$uid = (int)$session['user']['acctid'];
	$back = 'runmodule.php?module=gallery&op=profile';
	$label = 'Return to your profile';
	$did = "You did not save your profile";
	$saved = false;
	if ($op === 'saveprofile') {
		resurrection_consume_action('gallery-profile', (string)$uid);
		try {
			gallery_save_profile(gallery_profile_input());
			$saved = true;
		} catch (InvalidArgumentException $error) {
			gallery_refuse(400, $error->getCode() === 3101 ? $error->getMessage() : $did . ": that request cannot be read. Nothing was changed.", $back, $label);
		} catch (DomainException $error) {
			gallery_refuse(409, $error->getCode() === 3100 ? $error->getMessage() : $did . ". Nothing was changed.", $back, $label);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			gallery_refuse(500, $did . ". Nothing was changed.", $back, $label);
		}
	}
	page_header("Your Motto and Links");
	output("`c`b`^Your Motto and Links`b`c`n");
	if ($saved) {
		output("`7Your motto and links are saved.`0");
	} else {
		$profile = gallery_profile(gallery_prefs($uid));
		$linklevel = gallery_linklevel();
		$open = gallery_links_open($session['user'], $linklevel);
		if ($profile['blocked']) output("`\$Your motto has been blocked by the administrators, so you cannot change it.`0`n`n");
		if ($open) output("`7You may have up to five links: each an https address of at most 200 characters. Leave a field empty to remove its link.`0`n`n");
		else output("`7Links open at level %s.`0`n`n", $linklevel);
		if (!$profile['blocked'] || $open) {
			$url = "runmodule.php?module=gallery&op=saveprofile";
			addnav("", $url);
			rawoutput("<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST'>");
			rawoutput(resurrection_action_fields('gallery-profile', (string)$uid));
			rawoutput("<div class='rz-form-section'>");
			if (!$profile['blocked']) gallery_profile_field('gallery-motto', 'motto', 'Motto (60 characters)', $profile['motto'], GALLERY_MOTTO_LENGTH);
			if ($open) {
				for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) gallery_profile_field('gallery-link' . $n, 'link' . $n, 'Link', $profile['links'][$n], GALLERY_LINK_LENGTH);
			}
			rawoutput("</div>");
			rawoutput("<input type='submit' class='" . resurrection_button_class(true) . "' value='" . htmlspecialchars(translate_inline("Save"), ENT_QUOTES, 'UTF-8') . "'>");
			rawoutput("</form>");
		}
	}
	addnav("Profile");
	if ($saved) addnav("Edit your motto and links", $back);
	addnav("Return to your bio", "bio.php?char=" . $uid);
	villagenav();
	page_footer();
}

/**
 * A staff form's one-use action context: bound to the account and to the profile as it was shown.
 *
 * @param array{motto:string, blocked:bool, links: array<int, string>, time:string} $profile
 */
function gallery_staff_context(string $op, int $id, array $profile): string {
	return hash('sha256', json_encode([$op, (string)$id, $profile['motto'], $profile['blocked'], $profile['links']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * One staff button: a POST with the form token and an action token for this account, op and profile state.
 *
 * @param array{motto:string, blocked:bool, links: array<int, string>, time:string} $profile
 */
function gallery_staff_form(string $op, int $id, array $profile, string $label, string $aria): void {
	$url = 'runmodule.php?module=gallery&op=' . $op . '&userid=' . $id . '&admin=true';
	addnav('', $url);
	rawoutput("<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'" . resurrection_presentation('inline-form') . ">"
		. resurrection_action_fields('gallery-profile-' . $op . '-' . $id, gallery_staff_context($op, $id, $profile))
		. "<button type='submit' class='button' aria-label='" . htmlspecialchars($aria, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>"
		. htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button></form>');
}

/**
 * What a staff action does, as the preferences it writes (an empty value removes one) and the notice the player is
 * mailed, or a DomainException when it does not apply to the profile as it is (a repeat, or a stale form).
 *
 * @param array{motto:string, blocked:bool, links: array<int, string>, time:string} $profile
 * @return array{subject: array<int,string>, message: array<int,string>, write: array<string, string>}
 */
function gallery_staff_plan(string $op, array $profile): array {
	require_once 'lib/admin_authority.php';
	if ($op === 'block') {
		if ($profile['blocked'] || $profile['motto'] === '') throw new DomainException('No motto to block.');
		return ['subject'=>["Your motto has been blocked"],
			'message'=>["The system administrators have decided that your motto is inappropriate, so it has been blocked.`n`nIf you wish to appeal this decision, you may do so with the petition link."],
			'write'=>['motto'=>RESURRECTION_BIO_BLOCKED, 'mottoblocked'=>'1']];
	}
	if ($op === 'unblock') {
		if (!$profile['blocked']) throw new DomainException('Motto not blocked.');
		return ['subject'=>["Your motto has been unblocked"],
			'message'=>["The system administrators have decided to unblock your motto.  You can once again enter a motto."],
			'write'=>['motto'=>'', 'mottoblocked'=>'']];
	}
	if (array_filter($profile['links']) === []) throw new DomainException('No links to clear.');
	return ['subject'=>["Your profile links have been cleared"],
		'message'=>["The system administrators have removed the links on your profile.`n`nIf you wish to appeal this decision, you may do so with the petition link."],
		'write'=>['link1'=>'', 'link2'=>'', 'link3'=>'', 'link4'=>'', 'link5'=>'']];
}

/**
 * Block, unblock or clear for one account: a POST with the form token and an action token bound to the profile shown. Block
 * and Clear ask first on a page from the server, because the motto is replaced and the links are not kept. The notice and
 * the preferences commit together (resurrection_admin_mutation()); a repeated or stale form is refused.
 */
function gallery_staff_act(string $op, int $id): void {
	require_once 'lib/admin_authority.php';
	require_once 'lib/admin_table.php';
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the profile moderation form.', 'Profiles', 'Use the profile moderation form.', ['Return to the profiles', 'runmodule.php?module=gallery&op=profiles&admin=true']);
	try {
		resurrection_admin_fields($op === 'unblock' ? [] : ['confirmed']);
		$account = resurrection_admin_account($id, 'acctid,name');
		if ($account === null) throw new OutOfBoundsException('Account not found.');
		$profile = gallery_profile(gallery_prefs($id));
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list'); }
	resurrection_consume_action('gallery-profile-' . $op . '-' . $id, gallery_staff_context($op, $id, $profile));
	try {
		gallery_staff_plan($op, $profile);
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list'); }
	if ($op !== 'unblock') {
		if (!array_key_exists('confirmed', $_POST)) {
			page_header('Profiles');
			require_once 'lib/superusernav.php';
			superusernav();
		}
		$lines = $op === 'block'
			? [sprintf_translate('Its text, "%s", is replaced by "Blocked for inappropriate usage" and is not kept: unblocking leaves the motto empty.', full_sanitize($profile['motto'])),
				translate_inline('The player is sent a mail saying so, and cannot set a motto until it is unblocked.')]
			: [sprintf_translate('Their links, %s, are removed and are not kept.', implode(', ', array_filter($profile['links']))),
				translate_inline('The player is sent a mail saying so, and can add new links.')];
		resurrection_staff_question('runmodule.php?module=gallery&op=' . $op . '&userid=' . $id . '&admin=true', 'Profiles',
			translate_inline($op === 'block' ? 'Block this motto?' : 'Clear these links?'), full_sanitize((string)$account['name']), $lines,
			translate_inline($op === 'block' ? 'Block the motto' : 'Clear the links'), 'runmodule.php?module=gallery&op=profiles&admin=true',
			['gallery-profile-' . $op . '-' . $id, gallery_staff_context($op, $id, $profile)]);
	}
	try {
		resurrection_admin_mutation(function () use ($op, $id, $profile): void {
			global $session;
			$locked = gallery_profile(gallery_prefs($id, true));
			if (gallery_staff_context($op, $id, $locked) !== gallery_staff_context($op, $id, $profile)) throw new DomainException('Profile changed.');
			$plan = gallery_staff_plan($op, $locked);
			if (!systemmail($id, $plan['subject'], $plan['message'])) throw new DomainException('Account no longer exists.');
			foreach ($plan['write'] as $name => $value) gallery_pref_write($id, $name, $value);
			gallery_stamp_profile($id);
			// The staff action's record, in the debug log with the notice and the preferences (as the user editor logs its changes).
			debuglog($session['user']['name'] . "`0 " . ['block'=>'blocked the motto', 'unblock'=>'unblocked the motto', 'clearlinks'=>'cleared the profile links'][$op], $id);
		}, $id);
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list'); }
}

/**
 * The staff's Profiles page and its actions (SU_EDIT_COMMENTS): the players with a motto or links, latest first (at most
 * 100), and the blocked mottos below, as bios.php lists bios.
 */
function gallery_staff_page(string $op): void {
	check_su_access(SU_EDIT_COMMENTS);
	require_once 'lib/admin_authority.php';
	if ($op !== 'profiles') {
		try {
			$id = \Resurrection\Http\Input::integer($_GET, 'userid', 0, 1);
			if ($id < 1 || $id > RESURRECTION_ADMIN_MAX_ID) throw new InvalidArgumentException('Invalid account.');
		} catch (InvalidArgumentException $error) {
			resurrection_refuse_page(400, 'Invalid profile request.', 'Profiles', 'Invalid profile request.', ['Return to the profiles', 'runmodule.php?module=gallery&op=profiles&admin=true']);
		}
		gallery_staff_act($op, $id);
	}
	page_header("Profiles");
	require_once 'lib/superusernav.php';
	superusernav();
	addnav("Moderation");
	addnav("Refresh", "runmodule.php?module=gallery&op=profiles&admin=true");
	$heading = static function (string $text): void {
		rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
	};
	$empty = static function (string $text): void {
		rawoutput("<p class='rz-empty'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
	};
	$showing = db_query('SELECT a.acctid,a.name FROM ' . db_prefix('accounts') . ' AS a LEFT JOIN ' . db_prefix('module_userprefs') . ' AS t ON t.userid=a.acctid AND t.modulename=? AND t.setting=? '
		. 'WHERE EXISTS (SELECT 1 FROM ' . db_prefix('module_userprefs') . ' AS c WHERE c.userid=a.acctid AND c.modulename=? AND c.value<>? AND (c.setting IN (?,?,?,?,?) OR (c.setting=? AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('module_userprefs') . ' AS b WHERE b.userid=a.acctid AND b.modulename=? AND b.setting=? AND b.value=?)))) '
		. 'ORDER BY COALESCE(t.value,?) DESC, a.acctid DESC LIMIT 100', true,
		['gallery', 'profiletime', 'gallery', '', 'link1', 'link2', 'link3', 'link4', 'link5', 'motto', 'gallery', 'mottoblocked', '1', '']);
	$blocked = db_query('SELECT a.acctid,a.name FROM ' . db_prefix('accounts') . ' AS a JOIN ' . db_prefix('module_userprefs') . ' AS k ON k.userid=a.acctid AND k.modulename=? AND k.setting=? AND k.value=? LEFT JOIN ' . db_prefix('module_userprefs') . ' AS t ON t.userid=a.acctid AND t.modulename=? AND t.setting=? '
		. 'ORDER BY COALESCE(t.value,?) DESC, a.acctid DESC LIMIT 100', true,
		['gallery', 'mottoblocked', '1', 'gallery', 'profiletime', '']);
	$all = array_values(array_unique(array_map('intval', array_merge(array_column($showing, 'acctid'), array_column($blocked, 'acctid')))));
	$profiles = [];
	if ($all !== []) {
		$rows = db_query('SELECT userid,setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid IN (' . implode(',', array_fill(0, count($all), '?')) . ')', true, array_merge(['gallery'], $all));
		$prefs = [];
		foreach ($rows as $row) $prefs[(int)$row['userid']][(string)$row['setting']] = (string)$row['value'];
		foreach ($all as $id) $profiles[$id] = gallery_profile($prefs[$id] ?? []);
	}
	$heading("Player profiles, latest first");
	if ($showing === []) $empty("No player has a motto or links on their profile.");
	else rawoutput("<ul class='rz-bios'>");
	foreach ($showing as $row) {
		$id = (int)$row['acctid'];
		$profile = $profiles[$id];
		$links = array_filter($profile['links']);
		$motto = $profile['motto'] !== '' && !$profile['blocked'];
		rawoutput("<li>");
		if ($motto) gallery_staff_form('block', $id, $profile, translate_inline("Block"), translate_inline("Block the motto"));
		if ($links !== []) gallery_staff_form('clearlinks', $id, $profile, translate_inline("Clear"), translate_inline("Clear the links"));
		output_notl(" `&%s`0", $row['name']);
		if ($motto) output_notl(": `^%s`0", $profile['motto']);
		if ($links !== []) output_notl(" `7(%s)`0", implode(", ", $links));
		rawoutput("</li>");
	}
	if ($showing !== []) rawoutput("</ul>");
	$heading("Blocked mottos");
	if ($blocked === []) $empty("No motto is blocked.");
	else rawoutput("<ul class='rz-bios'>");
	foreach ($blocked as $row) {
		$id = (int)$row['acctid'];
		rawoutput("<li>");
		gallery_staff_form('unblock', $id, $profiles[$id], translate_inline("Unblock"), translate_inline("Unblock the motto"));
		output_notl(" `&%s`0: `^%s`0", $row['name'], $profiles[$id]['motto']);
		rawoutput("</li>");
	}
	if ($blocked !== []) rawoutput("</ul>");
	page_footer();
}

function gallery_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	$uid = (int)$session['user']['acctid'];
	$op = httpget('op');
	try {
		$settings = gallery_settings();
		gallery_kit();
	} catch (DomainException $error) {
		gallery_refuse(409, "Thornquill's Gallery is closed. Nothing was changed.", null);
	}
	if ($op == "profile" || $op == "saveprofile") {
		gallery_profile_page($op);
		return;
	}
	if (in_array($op, ['profiles', 'block', 'unblock', 'clearlinks'], true)) {
		gallery_staff_page($op);
		return;
	}
	$result = null;
	if ($op == "proclaim" || $op == "paint") {
		resurrection_consume_action($op == "proclaim" ? 'gallery-proclaim' : 'gallery-paint', (string)$uid);
		$did = $op == "proclaim" ? "You did not buy a title" : "You did not buy a portrait";
		try {
			if ($op == "proclaim") {
				$titleid = \Resurrection\Http\Input::integer($_POST, 'titleid', 0, 1);
				if ($titleid === 0) throw new InvalidArgumentException('No title.');
				$result = gallery_buy_title($titleid);
			} else {
				$key = $_POST['portrait'] ?? '';
				$result = gallery_choose(is_string($key) ? $key : '');
			}
		} catch (InvalidArgumentException $error) {
			gallery_refuse(400, $did . ": no such title. Nothing was changed.", "runmodule.php?module=gallery&op=rolls");
		} catch (DomainException $error) {
			gallery_refuse(409, $error->getCode() === 3100 ? $error->getMessage() : $did . ". Nothing was changed.");
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			gallery_refuse(500, $did . ". Nothing was changed.");
		}
	}
	page_header("Thornquill's Gallery");
	output("`c`b`^Thornquill's Gallery`b`c`n");
	if ($op == "rolls") {
		if ((string)$session['user']['ctitle'] !== '') {
			output("`&\"The staff have written your name in their own hand,\"`7 Odile says. `&\"I won't write over it.\"`0");
		} elseif ((int)$session['user']['dragonkills'] < 1 || ($rolls = gallery_rolls($session['user'])) === []) {
			output("`&\"Nothing on the rolls yet but what you're already called,\"`7 Odile says, not unkindly. `&\"Go and see the dragon. Come back with a story.\"`0");
		} else {
			output("`7Odile unrolls a long scroll across the counter. Every title you've ever earned is written there in a careful hand.`n`n`&\"The rolls remember what you've done,\"`7 she says. `&\"The town forgets. For %s gold I'll read one out at the gate, and it's yours again until the dragon next sees you.\"`0`n`n", $settings['titleprice']);
			rawoutput("<table border='0' cellpadding='2' cellspacing='1' align='center'" . resurrection_presentation("grid-fit") . ">");
			rawoutput("<tr class='trhead'><td>" . translate_inline("Title") . "</td><td>" . translate_inline("Dragon kills") . "</td><td></td></tr>");
			foreach ($rolls as $n => $roll) {
				rawoutput("<tr class='" . ($n % 2 ? "trdark" : "trlight") . "'><td>");
				output_notl("`&%s`0", $roll['title']);
				rawoutput("</td><td>");
				output_notl("%s", $roll['dk']);
				rawoutput("</td><td>");
				gallery_button("runmodule.php?module=gallery&op=proclaim", 'gallery-proclaim', ['titleid'=>(string)$roll['titleid']], translate_inline("Read it out"));
				rawoutput("</td></tr>");
			}
			rawoutput("</table>");
		}
		gallery_navs();
	} elseif ($op == "proclaim") {
		if ($result['result'] == "custom") {
			output("`&\"The staff have written your name in their own hand,\"`7 Odile says. `&\"I won't write over it.\"`0");
		} elseif ($result['result'] == "nogold") {
			output("`7Odile looks at your purse, then at you, then back at the purse. `&\"Paint costs, friend. Come back when that's heavier.\"`0");
		} else {
			output("`7Odile dips her quill, adds a flourish beside your name and blows on the ink. `&\"Hear ye,\"`7 she announces to no one in particular. `&\"%s.\"`7 Somewhere outside, a dog barks its approval.`0", $result['name']);
		}
		gallery_navs();
	} elseif ($op == "wall") {
		$groups = gallery_groups();
		$group = httpget('group');
		if (!is_string($group) || $group === '') $group = 'races';
		if (!isset($groups[$group])) gallery_refuse(400, "There is no such wall in Thornquill's Gallery. Nothing was changed.", "runmodule.php?module=gallery&op=wall");
		output("`7Odile waves a brush at the walls. `&\"Everything you've beaten, I can paint. Everything you haven't, I won't. I don't paint from rumor.\"`0`n`n");
		output_notl("`c`b`^%s`b`c`n", translate_inline($groups[$group]));
		gallery_wall($group, $settings);
		gallery_navs();
		gallery_group_navs();
	} elseif ($op == "paint") {
		switch ($result['result']) {
		case "ownrace":
			output("`&\"Your own face is free,\"`7 Odile says. `&\"I'd be a poor painter if I charged you for that.\"`0");
			break;
		case "owned":
			output("`&\"You've got that one already,\"`7 Odile says. `&\"Hang it, wear it, show it off. I won't paint it twice.\"`0");
			break;
		case "locked":
			output("`&\"Haven't seen you best one of those,\"`7 Odile says, tapping an empty frame. `&\"Bring me the deed, and I'll bring the paint.\"`0");
			break;
		case "dragonlocked":
			output("`7Odile's hand settles on the curtain and stays there. `&\"Not that one. Not yet.\"`0");
			break;
		case "nogold":
			output("`7Odile looks at your purse, then at you, then back at the purse. `&\"Paint costs, friend. Come back when that's heavier.\"`0");
			break;
		default:
			// Named mid-sentence: "the Green Dragon", as the kit's "The Green Dragon" reads there.
			$name = preg_replace('/\AThe /', 'the ', $result['name']);
			output("`7Odile works fast, tongue between her teeth, and turns the canvas around. It's %s, unmistakably, and somehow it looks a little like you too.`n`n`&\"Yours,\"`7 she says. `&\"For good. Paint doesn't care about dragons.\"`0", $name);
		}
		gallery_navs();
		gallery_group_navs();
	} elseif ($op == "leave") {
		output("`7As you leave, Odile is already sketching your jaw from memory, and getting it slightly wrong.`0");
		villagenav();
	} else {
		checkday();
		output("`7A small bell above the door gives a polite cough as you step into `^Thornquill's Gallery`7. Portraits crowd every wall: a Small Purple Mouse in a gilt frame far too grand for it, Four and Twenty Blackbirds who clearly refused to sit still, and Mireraband, looking faintly embarrassed to be hung at all. In the place of honor, a velvet curtain hangs over something very large, and very green.`n`n`^Odile Thornquill`7 looks up from her easel. Her smock wears every color the forest has, her spectacles are pushed up into hair that's mostly silver and partly blue, and a herald's tabard shows under the paint, as if she'd dressed for two jobs and kept both.`n`n`&\"Sit, sit,\"`7 she says, already squinting at your jaw. `&\"A likeness for the wall, or a name for the rolls?\"`0");
		gallery_navs();
	}
	page_footer();
}
?>
