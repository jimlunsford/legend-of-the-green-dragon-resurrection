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
Mottos and Links to block a motto and clear links. Its preferences: "motto" (the text, or the blocked marker while staff have
blocked it), "mottoblocked" ("1"), "link1" to "link5" (https addresses) and "profiletime" (when the profile last changed,
for the staff list's order).

Since maintenance task 67 (docs/history/maintenance/MAINT67-20261227.md) no page of the gallery has a menu: the gallery shows the face the
player shows and the two ways in, the wall its frames, and the rolls their rows. A page's presses share one token, bound to
the account and to the prices it shows (gallery_bound()).
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/shop_view.php");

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
	module_addhook("bioactions");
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
	case "bioactions":
		// The player's own page offers the editing page as a button, where other modules' buttons stand; nobody else's does.
		if (!empty($session['user']['loggedin']) && (int)($args['acctid'] ?? 0) === (int)$session['user']['acctid']) {
			$url = 'runmodule.php?module=gallery&op=profile';
			addnav('', $url);
			rawoutput("<a class='" . resurrection_button_class() . "' href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>"
				. resurrection_plain_text((string)translate_inline('Edit Your Motto and Links')) . "</a>");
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
		// The staff pages ask this hook of every module, one that is off too, whose page then does not open: no link to it.
		if (($session['user']['superuser'] & SU_EDIT_COMMENTS) && is_module_active('gallery')) {
			addnav("Module Configurations");
			// admin=true lets runmodule.php run the page while the module is off. Named as its page is (page_header).
			addnav("Mottos and Links", "runmodule.php?module=gallery&op=profiles&admin=true");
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
 * $listed, with a press from a page (maintenance task 67), is what the page showed: each title's price by its titleid
 * (gallery_bound()). A title the page did not show is refused ("stale"), and one whose price is another now ("repriced").
 *
 * @param array<int|string, mixed>|null $listed
 * @return array{result:string,price:int,name:string}
 */
function gallery_buy_title(int $titleid, ?array $listed = null): array {
	require_once 'lib/player_mutation.php';
	require_once 'lib/names.php';
	return resurrection_player_mutation(function () use ($titleid, $listed): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		$settings = gallery_lock($id)['settings'];
		$price = $settings['titleprice'];
		$result = ['price'=>$price, 'name'=>''];
		if ((string)$session['user']['ctitle'] !== '') return ['result'=>'custom'] + $result;
		$title = null;
		foreach (gallery_rolls($session['user']) as $roll) if ($roll['titleid'] === $titleid) $title = $roll['title'];
		if ($title === null) throw gallery_refusal('You did not buy a title: that title is not on your rolls. Nothing was changed.');
		if ($listed !== null) {
			if (!array_key_exists($titleid, $listed)) return ['result'=>'stale'] + $result;
			if ($listed[$titleid] !== $price) return ['result'=>'repriced'] + $result;
		}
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
 * $listed, with a press from a page (maintenance task 67), is what the page had a button or a price for: each key with the
 * price it showed, or null for one it offered to show (gallery_bound()). A portrait the page did not offer is refused
 * ("stale"), and a purchase at another price than the page's ("repriced").
 *
 * @param array<string, mixed>|null $listed
 * @return array{result:string,price:int,name:string}
 */
function gallery_choose(string $key, ?array $listed = null): array {
	require_once 'lib/player_mutation.php';
	$read = gallery_key($key);
	if ($read === null) throw gallery_refusal('There is no such portrait on the wall. Nothing was changed.');
	$kit = gallery_kit();
	if (($read[0] === 'c' && !isset($kit['creature'][$read[1]])) || ($read[0] === 'm' && !isset($kit['master'][$read[1]]))) {
		throw gallery_refusal('There is no such portrait on the wall. Nothing was changed.');
	}
	return resurrection_player_mutation(function () use ($key, $read, $listed): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		['settings'=>$settings, 'prefs'=>$prefs] = gallery_lock($id);
		$offered = $listed === null || array_key_exists($key, $listed);
		if ($key === gallery_own_race()) {
			if (!$offered) return ['result'=>'stale', 'price'=>0, 'name'=>''];
			if (isset($prefs['shown'])) set_module_pref('shown', '', 'gallery', $id);
			return ['result'=>'ownrace', 'price'=>0, 'name'=>gallery_name($read)];
		}
		if (!gallery_unlocked($read, $prefs, $session['user'])) {
			return ['result'=>$read[0] === 'd' ? 'dragonlocked' : 'locked', 'price'=>0, 'name'=>''];
		}
		if (!$offered) return ['result'=>'stale', 'price'=>0, 'name'=>''];
		$price = gallery_price($read, $settings);
		$name = gallery_name($read);
		if (($prefs['o:' . $key] ?? '') === '1') {
			set_module_pref('shown', $key, 'gallery', $id);
			return ['result'=>'owned', 'price'=>0, 'name'=>$name];
		}
		if ($listed !== null && $listed[$key] !== $price) {
			// The page offered to show it, not to sell it, or said another price.
			return ['result'=>$listed[$key] === null ? 'stale' : 'repriced', 'price'=>$price, 'name'=>$name];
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

// ---------------------------------------------------------------------------------------------------------------------
// The pages (maintenance task 67, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The gallery", "The wall",
// "The rolls" and "Motto and links"). The markup is this module's, not the template's, so that a host's own copy of an
// older template has it too.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One of Odile's lines, translated in the module's namespace with its values in place: its colors dropped but for her
 * name's, so that it stands in the page's text color.
 *
 * @param list<mixed> $values
 */
function gallery_line(string $said, array $values = []): string {
	$words = (string)preg_replace('/`\^(Odile[^`]*)`7/', "\x01\$1\x02", (string)translate($said));
	$words = str_replace(["\x01", "\x02"], ['`^', '`0'], resurrection_village_plain($words));
	if ($values !== []) $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $values);
	return resurrection_shop_trim(holidayize($words, 'output'));
}

/**
 * Lines of the story as one block, after what the translator adds; nothing with none.
 *
 * @param list<string> $lines gallery_line()'s
 */
function gallery_story(array $lines): string {
	$buttons = (string)tlbutton_clear();
	$words = resurrection_shop_trim(implode('`n`n', array_filter($lines, static fn (string $line): bool => $line !== '')));
	return $words === '' ? '' : '<div class="rz-shop-story">' . $buttons . resurrection_appoencode_closed($words) . '</div>';
}

/** What a page's one token is bound to: the account, and what the page showed with its prices. */
function gallery_bound(array $listed): string {
	global $session;
	return json_encode(['gallery', (string)$session['user']['acctid'], (object)$listed], JSON_THROW_ON_ERROR);
}

/**
 * What the page this session's token of $scope was drawn on showed, as gallery_bound() was given it. The token and the
 * account are checked with it when it is spent.
 *
 * @return array<int|string, mixed>
 */
function gallery_listed(string $scope): array {
	$context = $_SESSION['actions'][$scope]['context'] ?? null;
	$read = is_string($context) ? json_decode($context, true) : null;
	return is_array($read) && is_array($read[2] ?? null) ? $read[2] : [];
}

/** A button that is a press: the page's token, its hidden field, what it says and what a screen reader hears. */
function gallery_form(string $url, string $fields, string $name, string $value, string $face, string $label): string {
	addnav('', $url);
	return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="rz-buy">' . $fields
		. '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">'
		. '<button type="submit" class="' . resurrection_button_class() . '"' . resurrection_button_once() . ' aria-label="'
		. htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $face . '</button></form>';
}

/**
 * A portrait's picture, or the unknown one; empty alt, its name stands beside it.
 *
 * @param array{string, string} $key
 */
function gallery_picture(array $key): string {
	require_once __DIR__ . '/../src/Ui/Art.php';
	// Art gives no picture without an alt text; the page's is empty, the name being under it.
	$name = gallery_name($key);
	$art = match ($key[0]) {
		'c' => \Resurrection\Ui\Art::creature($key[1], $name),
		'm' => \Resurrection\Ui\Art::master($key[1], $name),
		'r' => \Resurrection\Ui\Art::portrait($key[1], $name),
		'd' => \Resurrection\Ui\Art::dragon($name),
		default => null,
	};
	// A picture that is missing keeps its frame, empty, so that the frames stand in line.
	if ($art === null) return '<span class="rz-frame-blank"></span>';
	return '<img src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="' . $art['width'] . '" height="' . $art['height'] . '" loading="lazy">';
}

/** The portrait keys the player owns or may show: their own race, and each one bought, in the wall's order. */
function gallery_yours(array $prefs, array $player, ?string $own): array {
	$keys = [];
	foreach (array_keys(gallery_groups()) as $group) {
		foreach (gallery_group_keys($group) as $key) {
			if ($key === $own || (($prefs['o:' . $key] ?? '') === '1' && gallery_unlocked((array)gallery_key($key), $prefs, $player))) $keys[] = $key;
		}
	}
	return $keys;
}

/** The front page: the face the player shows, the two ways in and Odile's story. */
function gallery_front(array $settings): void {
	global $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	$user = $session['user'];
	$uid = (int)$user['acctid'];
	$own = gallery_own_race();
	$shown = gallery_shown($uid);
	// Their own race's face is their own, whether or not it is recorded as bought.
	$key = $shown === null ? null : ['race'=>'r:' . $shown[1], 'creature'=>'c:' . $shown[1], 'master'=>'m:' . $shown[1], 'dragon'=>'d'][$shown[0]];
	$name = $key === null || $key === $own ? (string)translate_inline('Your own') : gallery_name((array)gallery_key($key));
	$art = resurrection_player_portrait() ?? \Resurrection\Ui\Art::portrait('', (string)translate_inline('unknown', 'race'));
	$face = $art === null ? '' : '<img class="rz-master-portrait" src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="'
		. htmlspecialchars($art['alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" width="' . $art['width'] . '" height="' . $art['height'] . '">';
	$kit = gallery_kit();
	$all = count($kit['creature']) + count($kit['master']) + 5;
	rawoutput('<div class="rz-master rz-face">' . $face . '<div class="rz-master-text"><h2>' . resurrection_plain_text((string)translate_inline('The Face You Show')) . '</h2>'
		. '<p class="rz-master-need">' . resurrection_plain_text(resurrection_shop_format('%s. It stands beside your name wherever you talk, fight or make a list.', [$name])) . '</p>'
		. '<p class="rz-hint">' . resurrection_plain_text(resurrection_shop_format('You own %s of %s portraits.', [number_format(gallery_owned_count($uid, $own)), number_format($all)])) . '</p></div></div>');
	$rolls = (string)$user['ctitle'] !== '' || (int)$user['dragonkills'] < 1 ? [] : gallery_rolls($user);
	rawoutput('<div class="rz-face-ways">' . resurrection_next_links([
		['runmodule.php?module=gallery&op=wall', 'W', (string)translate_inline('Choose a Portrait'), (string)translate_inline('Anyone you have beaten')],
		['runmodule.php?module=gallery&op=rolls', 'R', (string)translate_inline('Choose a Title'), $rolls === [] ? (string)translate_inline('None to take back yet') : resurrection_shop_format('%s gold', [number_format($settings['titleprice'])])],
	]) . '</div>');
	rawoutput(gallery_story([
		gallery_line("`7A small bell above the door gives a polite cough as you step into `^Thornquill's Gallery`7. Portraits crowd every wall: a Small Purple Mouse in a gilt frame far too grand for it, Four and Twenty Blackbirds who clearly refused to sit still, and Mireraband, looking faintly embarrassed to be hung at all. In the place of honor, a velvet curtain hangs over something very large, and very green.`n`n`^Odile Thornquill`7 looks up from her easel. Her smock wears every color the forest has, her spectacles are pushed up into hair that's mostly silver and partly blue, and a herald's tabard shows under the paint, as if she'd dressed for two jobs and kept both.`n`n`&\"Sit, sit,\"`7 she says, already squinting at your jaw. `&\"A likeness for the wall, or a name for the rolls?\"`0"),
	]));
}

/**
 * The wall group a request asks for: the list's choice ("" the race walls and the player's own level together), or the
 * address's group=. Null for one there is not.
 */
function gallery_wall_group(mixed $asked): ?string {
	if (!is_string($asked) || $asked === '') return '';
	return $asked === 'yours' || isset(gallery_groups()[$asked]) ? $asked : null;
}

/** The player's own level as a kit level, the nearest where the kit has none. */
function gallery_level(array $player): int {
	$levels = array_map(static fn (array $creature): int => $creature['level'], gallery_kit()['creature']);
	return max(min($levels), min(max($levels), (int)($player['level'] ?? 0)));
}

/**
 * The wall: the list of walls, a frame for each portrait of the one chosen, empty outlines for what is not beaten yet, and
 * under them Odile's lines. $said is what a press's answer has said already, "locked", "dragonlocked" or "nogold".
 */
function gallery_wall_page(string $group, array $settings, string $said = ''): void {
	global $session;
	$user = $session['user'];
	$uid = (int)$user['acctid'];
	$prefs = gallery_prefs($uid);
	$own = gallery_own_race();
	$shown = ($prefs['o:' . ($prefs['shown'] ?? '')] ?? '') === '1' ? (string)$prefs['shown'] : (string)$own;
	$unlocked = static fn (string $key): bool => $key === $own || gallery_unlocked((array)gallery_key($key), $prefs, $user);
	$beaten = static fn (array $keys): int => count(array_filter($keys, $unlocked));
	$level = gallery_level($user);
	$yours = gallery_yours($prefs, $user, $own);

	// The walls to choose from, with how many of each the player has beaten.
	$choices = [''=>resurrection_shop_format('Races and Level %s', [$level])];
	if (gallery_owned_count($uid, $own) >= 2) $choices['yours'] = (string)translate_inline('Yours');
	$masters = gallery_group_keys('masters');
	$choices['masters'] = resurrection_shop_format('Masters, %s of %s', [number_format($beaten($masters)), number_format(count($masters))]);
	foreach (array_keys(gallery_groups()) as $name) {
		if (preg_match('/\Alevel([0-9]+)\z/', $name, $match) !== 1) continue;
		$keys = gallery_group_keys($name);
		$choices[$name] = resurrection_shop_format('Level %s Creatures, %s of %s', [(int)$match[1], number_format($beaten($keys)), number_format(count($keys))]);
	}
	$choices['dragon'] = (string)translate_inline('The Green Dragon');
	// An address can ask for what the list does not offer, the races alone or "Yours" with one portrait: the list shows it.
	if (!isset($choices[$group])) $choices = [$group=>(string)translate_inline($group === 'yours' ? 'Yours' : 'Races')] + $choices;

	$url = 'runmodule.php?module=gallery&op=wall';
	addnav('', $url);
	$options = '';
	foreach ($choices as $value=>$words) {
		$options .= '<option value="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '"' . ((string)$value === $group ? ' selected' : '') . '>' . resurrection_plain_text($words) . '</option>';
	}
	rawoutput(tlbutton_clear() . '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="rz-find rz-wallpick"><div class="rz-field"><label for="rz-wall">'
		. resurrection_plain_text((string)translate_inline('Show')) . '</label><select id="rz-wall" name="group">' . $options . '</select></div><button type="submit" class="button">'
		. resurrection_plain_text((string)translate_inline('Show')) . '</button></form>');

	// The groups of frames, each a heading and its keys.
	$groups = match (true) {
		$group === '' => [[(string)translate_inline('Races'), gallery_group_keys('races')], [resurrection_shop_format('Level %s Creatures', [$level]), gallery_group_keys('level' . $level)]],
		$group === 'yours' => [[(string)translate_inline('Yours'), $yours]],
		$group === 'races' => [[(string)translate_inline('Races'), gallery_group_keys('races')]],
		$group === 'masters' => [[(string)translate_inline('Masters'), $masters]],
		$group === 'dragon' => [],
		default => [[resurrection_shop_format('Level %s Creatures', [(int)substr($group, 5)]), gallery_group_keys($group)]],
	};

	// One token for the page's presses, bound to the prices it shows: what each frame offers, and at what price.
	$listed = [];
	$each = $group === 'dragon' ? [['d']] : array_column($groups, 1);
	foreach ($each as $keys) {
		foreach ($keys as $key) {
			if (!$unlocked($key)) continue;
			$listed[$key] = $key === $own || ($prefs['o:' . $key] ?? '') === '1' ? null : gallery_price((array)gallery_key($key), $settings);
		}
	}
	$fields = resurrection_action_fields('gallery-paint', gallery_bound($listed));
	$paint = 'runmodule.php?module=gallery&op=paint' . ($group === '' ? '' : '&group=' . $group);
	$gold = (int)$user['gold'];
	$dear = false;
	$frame = static function (string $key) use ($listed, $shown, $gold, $fields, $paint, &$dear): string {
		$read = (array)gallery_key($key);
		$name = gallery_name($read);
		$price = $listed[$key];
		$on = $key === $shown;
		if ($on) {
			$end = '<span class="rz-frame-state">' . resurrection_plain_text((string)translate_inline('On your wall')) . '</span>';
		} elseif ($price === null) {
			$verb = (string)translate_inline('Show This');
			$end = gallery_form($paint, $fields, 'portrait', $key, resurrection_shop_face($verb, ''), $verb . ': ' . $name);
		} elseif ($price > $gold) {
			$dear = true;
			$end = resurrection_shop_short(resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($price)])), resurrection_shop_missing($price - $gold, 0, false));
		} else {
			$verb = (string)translate_inline('Buy');
			$amount = resurrection_shop_format('%s gold', [number_format($price)]);
			$end = gallery_form($paint, $fields, 'portrait', $key, resurrection_shop_face($verb, resurrection_plain_text($amount)), resurrection_shop_label($verb, $name, $amount));
		}
		return '<li class="rz-frame-card' . ($on ? ' rz-frame-on' : '') . '">' . gallery_picture($read) . '<b>' . resurrection_shop_name($name) . '</b>' . $end . '</li>';
	};

	$lockedline = '';
	if ($group === 'dragon') {
		rawoutput(resurrection_shop_head((string)translate_inline('The Green Dragon')));
		if (!$unlocked('d')) {
			if ($said !== 'dragonlocked') rawoutput(gallery_story([gallery_line("`7Odile's hand settles on the curtain and stays there. `&\"Not that one. Not yet.\"`0")]));
		} else {
			if (($prefs['o:d'] ?? '') !== '1') {
				rawoutput(gallery_story([gallery_line("`7Odile draws back the velvet curtain. The Green Dragon glares out of the largest frame in town, every scale picked out in green and gold.`n`n`&\"Only for those who've seen it close,\"`7 she says. `&\"%s gold. I had to imagine the breath.\"`0", [number_format($settings['dragonprice'])])]));
			}
			rawoutput('<ul class="rz-frames rz-frames-one">' . $frame('d') . '</ul>');
		}
	}
	foreach ($groups as [$heading, $keys]) {
		$known = array_values(array_filter($keys, $unlocked));
		$more = count($keys) - count($known);
		rawoutput(resurrection_shop_head($heading));
		if ($known !== []) rawoutput('<ul class="rz-frames">' . implode('', array_map($frame, $known)) . '</ul>');
		if ($more === 0) continue;
		// Nothing of what is not beaten is in the page: an empty outline each, and how many.
		rawoutput(resurrection_shop_head(resurrection_shop_format('%s More to Beat', [number_format($more)]))
			. '<ul class="rz-outlines" aria-hidden="true">' . str_repeat('<li></li>', $more) . '</ul>');
		if ($lockedline === '' && $said !== 'locked') {
			$lockedline = gallery_story([gallery_line("`&\"Haven't seen you best one of those,\"`7 Odile says, tapping an empty frame. `&\"Bring me the deed, and I'll bring the paint.\"`0")]);
			rawoutput($lockedline);
		}
	}
	$lines = [gallery_line("`7Odile waves a brush at the walls. `&\"Everything you've beaten, I can paint. Everything you haven't, I won't. I don't paint from rumor.\"`0")];
	if ($dear && $said !== 'nogold') $lines[] = gallery_line("`7Odile looks at your purse, then at you, then back at the purse. `&\"Paint costs, friend. Come back when that's heavier.\"`0");
	rawoutput(gallery_story($lines));
}

/** The rolls: a row for each title the player can take back, and under them Odile's line; with none, her line alone. */
function gallery_rolls_page(array $settings): void {
	global $session;
	$user = $session['user'];
	if ((string)$user['ctitle'] !== '') {
		rawoutput(gallery_story([gallery_line("`&\"The staff have written your name in their own hand,\"`7 Odile says. `&\"I won't write over it.\"`0")]));
		return;
	}
	$rolls = (int)$user['dragonkills'] < 1 ? [] : gallery_rolls($user);
	if ($rolls === []) {
		rawoutput(gallery_story([gallery_line("`&\"Nothing on the rolls yet but what you're already called,\"`7 Odile says, not unkindly. `&\"Go and see the dragon. Come back with a story.\"`0")]));
		return;
	}
	$price = $settings['titleprice'];
	$gold = (int)$user['gold'];
	$listed = [];
	foreach ($rolls as $roll) $listed[$roll['titleid']] = $price;
	$fields = resurrection_action_fields('gallery-proclaim', gallery_bound($listed));
	$amount = resurrection_shop_format('%s gold', [number_format($price)]);
	$rows = [];
	foreach ($rolls as $roll) {
		$title = resurrection_shop_name($roll['title']);
		$verb = (string)translate_inline('Read It Out');
		$rows[] = resurrection_shop_row(['name'=>$title, 'far'=>$price > $gold,
			'line'=>resurrection_plain_text($roll['dk'] === 0 ? (string)translate_inline('What you were called at the start')
				: ($roll['dk'] === 1 ? (string)translate_inline('After 1 dragon kill') : resurrection_shop_format('After %s dragon kills', [number_format($roll['dk'])]))),
			'side'=>$price > $gold
				? resurrection_shop_short(resurrection_plain_text($amount), resurrection_shop_missing($price - $gold, 0, false))
				: gallery_form('runmodule.php?module=gallery&op=proclaim', $fields, 'titleid', (string)$roll['titleid'], resurrection_shop_face($verb, resurrection_plain_text($amount)), resurrection_shop_label($verb, $roll['title'], $amount))]);
	}
	rawoutput('<p class="rz-lead">' . resurrection_plain_text((string)translate_inline("Take back a title you've earned. It's yours until your next dragon kill.")) . '</p>' . resurrection_shop_rows($rows));
	rawoutput(gallery_story([gallery_line("`7Odile unrolls a long scroll across the counter. Every title you've ever earned is written there in a careful hand.`n`n`&\"The rolls remember what you've done,\"`7 she says. `&\"The town forgets. For %s gold I'll read one out at the gate, and it's yours again until the dragon next sees you.\"`0", [number_format($price)])]));
}

/** What a press on the wall or the rolls got, over that page: a headline, Odile's words whole and the gold paid. */
function gallery_answer(string $op, array $result): void {
	$paid = $result['result'] === 'bought' && $result['price'] > 0 ? [['gold', "\u{2212}" . number_format($result['price']), (string)translate_inline('gold')]] : [];
	$lost = false;
	if ($op === 'proclaim') {
		if ($result['result'] === 'nogold') {
			$lost = true;
			$headline = (string)translate_inline('Not Enough Gold');
			$words = gallery_line("`7Odile looks at your purse, then at you, then back at the purse. `&\"Paint costs, friend. Come back when that's heavier.\"`0");
		} else {
			$headline = resurrection_shop_format('You Are %s', [trim((string)full_sanitize($result['name']))]);
			$words = resurrection_shop_words("`7Odile dips her quill, adds a flourish beside your name and blows on the ink. `&\"Hear ye,\"`7 she announces to no one in particular. `&\"%s.\"`7 Somewhere outside, a dog barks its approval.`0", [$result['name']]);
		}
		resurrection_shop_answer($headline, [$words], $paid, $lost);
		return;
	}
	switch ($result['result']) {
	case 'ownrace':
		$headline = (string)translate_inline('Your Own Face Again');
		$words = resurrection_shop_words("`&\"Your own face is free,\"`7 Odile says. `&\"I'd be a poor painter if I charged you for that.\"`0");
		break;
	case 'owned':
		$headline = resurrection_shop_format('Now Showing: %s', [$result['name']]);
		$words = resurrection_shop_words("`&\"You've got that one already,\"`7 Odile says. `&\"Hang it, wear it, show it off. I won't paint it twice.\"`0");
		break;
	case 'locked':
		$lost = true;
		$headline = (string)translate_inline('Not Beaten Yet');
		$words = gallery_line("`&\"Haven't seen you best one of those,\"`7 Odile says, tapping an empty frame. `&\"Bring me the deed, and I'll bring the paint.\"`0");
		break;
	case 'dragonlocked':
		$lost = true;
		$headline = (string)translate_inline('Not Yet');
		$words = gallery_line("`7Odile's hand settles on the curtain and stays there. `&\"Not that one. Not yet.\"`0");
		break;
	case 'nogold':
		$lost = true;
		$headline = (string)translate_inline('Not Enough Gold');
		$words = gallery_line("`7Odile looks at your purse, then at you, then back at the purse. `&\"Paint costs, friend. Come back when that's heavier.\"`0");
		break;
	default:
		$headline = resurrection_shop_format('%s, Yours for Good', [$result['name']]);
		// Named mid-sentence: "the Green Dragon", as the kit's "The Green Dragon" reads there.
		$words = resurrection_shop_words("`7Odile works fast, tongue between her teeth, and turns the canvas around. It's %s, unmistakably, and somehow it looks a little like you too.`n`n`&\"Yours,\"`7 she says. `&\"For good. Paint doesn't care about dragons.\"`0",
			[(string)preg_replace('/\AThe /', 'the ', $result['name'])]);
	}
	resurrection_shop_answer($headline, [$words], $paid, $lost);
}

/** A page of the gallery under its title, with its way out beside it: the front page's to the village, the others' to it. */
function gallery_open(string $title, ?string $way = null, string $label = ''): void {
	page_header($title);
	if ($way !== null) resurrection_way_out($way, $label);
}

/**
 * A press on the wall or the rolls (maintenance task 67): the one token of the page it was on, the purchase, and that page
 * as things are now under what came of it. A form sent again gets the page its first press gave.
 */
function gallery_press(string $op, array $settings): void {
	global $session;
	$scope = 'gallery-' . $op;
	$did = $op === 'proclaim' ? "You did not buy a title" : "You did not buy a portrait";
	resurrection_require_post();
	resurrection_fight_form_again();
	$listed = gallery_listed($scope);
	resurrection_shop_consume($scope, gallery_bound($listed), static function (): void {});
	try {
		if ($op === 'proclaim') {
			$titleid = \Resurrection\Http\Input::integer($_POST, 'titleid', 0, 1);
			if ($titleid === 0) throw new InvalidArgumentException('No title.');
			$result = gallery_buy_title($titleid, $listed);
		} else {
			$key = $_POST['portrait'] ?? '';
			$result = gallery_choose(is_string($key) ? $key : '', $listed);
		}
	} catch (InvalidArgumentException $error) {
		gallery_refuse(400, $did . ": no such title. Nothing was changed.", "runmodule.php?module=gallery&op=rolls");
	} catch (DomainException $error) {
		gallery_refuse(409, $error->getCode() === 3100 ? $error->getMessage() : $did . ". Nothing was changed.");
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		gallery_refuse(500, $did . ". Nothing was changed.");
	}
	if ($result['result'] === 'stale') resurrection_refuse_action(409, 'Expired or repeated action.');
	if ($result['result'] === 'repriced') {
		$line = resurrection_shop_format('The price is %s gold now. Nothing was changed.', [number_format($result['price'])]);
		resurrection_shop_refuse((string)translate_inline("Thornquill's Gallery"), [$line], empty($session['user']['alive']) ? null : [(string)translate_inline('Return to the gallery'), 'runmodule.php?module=gallery']);
	}
	if ($op === 'proclaim') {
		gallery_open("The Rolls", 'runmodule.php?module=gallery', 'Gallery');
		// The staff's own title sells nothing: the page says so, as it did before the press.
		if ($result['result'] !== 'custom') gallery_answer($op, $result);
		gallery_rolls_page($settings);
		return;
	}
	gallery_open("The Wall", 'runmodule.php?module=gallery', 'Gallery');
	gallery_answer($op, $result);
	gallery_wall_page(gallery_wall_group(httpget('group')) ?? '', $settings, in_array($result['result'], ['locked', 'dragonlocked', 'nogold'], true) ? $result['result'] : '');
}

// ---------------------------------------------------------------------------------------------------------------------
// The profile page (maintenance task 32): honors, a motto and links.
// ---------------------------------------------------------------------------------------------------------------------

/** The motto's length, a link's, and how many links a player may have. */
const GALLERY_MOTTO_LENGTH = 60;
const GALLERY_LINK_LENGTH = 200;
const GALLERY_LINK_COUNT = 5;
/** The id of the first reason on a refused page of the editing form. */
const GALLERY_WHY = 'rz-gallery-why';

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
	require_once 'lib/censor.php';
	if (resurrection_filter_changes($link)) return "is not allowed";
	return null;
}

/** The sentence that refuses a link: which one, why (gallery_link_error()), and that nothing changed. */
function gallery_link_refusal(int $n, string $why): string {
	return sprintf("Link %s %s. Nothing was changed.", $n, $why);
}

/**
 * What is wrong with each box of a save as it was posted, by its field, in the words its check has, so that each stands
 * under its own box (maintenance task 67); gallery_profile_input() stops at the first.
 *
 * @param array<array-key, mixed> $post
 * @return array<string, string>
 */
function gallery_profile_errors(array $post): array {
	$errors = [];
	if (is_string($post['motto'] ?? null)) {
		try { gallery_clean_motto($post['motto']); }
		catch (InvalidArgumentException $error) { $errors['motto'] = $error->getMessage(); }
	}
	for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) {
		$link = is_string($post['link' . $n] ?? null) ? trim($post['link' . $n]) : '';
		$why = $link === '' ? null : gallery_link_error($link);
		if ($why !== null) $errors['link' . $n] = gallery_link_refusal($n, $why);
	}
	return $errors;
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
		if ($why !== null) throw gallery_invalid(gallery_link_refusal($n, $why));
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

/**
 * The player's own pages: the editing page (op=profile) and its save (op=saveprofile, a POST with the form token and a
 * one-use action token). Both are the signed-in player's, whatever their state. A save that is refused for what was typed
 * answers with the page again (maintenance task 67): its status, what was typed and what is wrong under its own box.
 */
function gallery_profile_page(string $op): void {
	global $session;
	require_once 'lib/player_mutation.php';
	$uid = (int)$session['user']['acctid'];
	$back = 'runmodule.php?module=gallery&op=profile';
	$label = 'Return to your profile';
	$did = "You did not save your profile";
	$saved = false;
	$typed = null;
	$errors = [];
	if ($op === 'saveprofile') {
		resurrection_consume_action('gallery-profile', (string)$uid);
		try {
			gallery_save_profile(gallery_profile_input());
			$saved = true;
		} catch (InvalidArgumentException $error) {
			if ($error->getCode() !== 3101) gallery_refuse(400, $did . ": that request cannot be read. Nothing was changed.", $back, $label);
			http_response_code(400);
			$typed = $_POST;
			$errors = gallery_profile_errors($_POST);
		} catch (DomainException $error) {
			if ($error->getCode() !== 3100) gallery_refuse(409, $did . ". Nothing was changed.", $back, $label);
			http_response_code(409);
			$typed = $_POST;
			// The one the save gives: a blocked motto, or links that are not open yet.
			$errors[gallery_profile(gallery_prefs($uid))['blocked'] && isset($_POST['motto']) ? 'motto' : 'links'] = $error->getMessage();
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			gallery_refuse(500, $did . ". Nothing was changed.", $back, $label);
		}
		if ($typed !== null) {
			header('Cache-Control: no-store');
			// Signing in again leads to the page, not to the save.
			$session['user']['restorepage'] = $back;
		}
	}
	gallery_open("Motto and Links", 'bio.php?char=' . $uid, 'Your Page');
	resurrection_page_without_picture();
	gallery_profile_form($uid, $saved, $typed, $errors);
	page_footer();
}

/**
 * The motto and the five links, each in its box, with what the player typed where a save was refused. The form's address
 * ends in the id of the first reason, so that a phone opens a refused page there (maintenance task 67).
 *
 * @param array<array-key, mixed>|null $typed
 * @param array<string, string> $errors by field: "motto", "links" or "link1" to "link5"
 */
function gallery_profile_form(int $uid, bool $saved, ?array $typed, array $errors): void {
	global $session;
	$profile = gallery_profile(gallery_prefs($uid));
	$linklevel = gallery_linklevel();
	$open = gallery_links_open($session['user'], $linklevel);
	$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$value = static fn (string $field, string $stored): string => is_string($typed[$field] ?? null) ? $typed[$field] : $stored;
	// The first reason's own id, which the form's address ends in: only a refused page has it, so a refused page opens there.
	$first = null;
	$why = static function (string $field) use ($errors, &$first): array {
		if (!isset($errors[$field])) return ['', ''];
		$id = $first === null ? ($first = GALLERY_WHY) : GALLERY_WHY . '-' . $field;
		return [$id, '<p class="rz-bet-why" id="' . $id . '">' . resurrection_plain_text((string)translate_inline($errors[$field])) . '</p>'];
	};
	$box = static function (string $field, string $id, string $text, int $length, string $help, string $mode = '') use ($why, $value, $escape, $profile): array {
		[$at, $said] = $why($field);
		$described = trim($at . ' ' . $help);
		return [$said, '<input type="text" id="' . $id . '" name="' . $field . '" value="' . $escape($value($field, $text)) . '" maxlength="' . $length . '" autocomplete="off"' . ($mode === '' ? '' : ' inputmode="' . $mode . '" autocapitalize="off" spellcheck="false"')
			. ($at === '' ? '' : ' aria-invalid="true"') . ($described === '' ? '' : ' aria-describedby="' . $described . '"') . '>'];
	};
	if ($saved) {
		resurrection_done_note((string)translate_inline("`7Your motto and links are saved.`0"));
	}
	$mottoplace = '';
	if ($profile['blocked']) {
		[, $said] = $why('motto');
		$mottoplace = '<div class="rz-field"><p class="rz-blocked">' . resurrection_appoencode_closed(resurrection_shop_words("`\$Your motto has been blocked by the administrators, so you cannot change it.`0")) . '</p>' . $said . '</div>';
	} else {
		[$said, $input] = $box('motto', 'gallery-motto', $profile['motto'], GALLERY_MOTTO_LENGTH, 'gallery-motto-help');
		$mottoplace = '<div class="rz-field"><label for="gallery-motto">' . resurrection_plain_text((string)translate_inline('Your motto')) . '</label>' . $input . $said
			. '<p class="rz-help" id="gallery-motto-help">' . resurrection_plain_text(resurrection_shop_format('Stands on your page, under your own words. Up to %s letters, color marks counted.', [GALLERY_MOTTO_LENGTH])) . '</p></div>';
	}
	if ($open) {
		$boxes = '';
		for ($n = 1; $n <= GALLERY_LINK_COUNT; $n++) {
			[$said, $input] = $box('link' . $n, 'gallery-link' . $n, $profile['links'][$n], GALLERY_LINK_LENGTH, 'gallery-links-help', 'url');
			$boxes .= '<label for="gallery-link' . $n . '"><span class="rz-sr">' . resurrection_plain_text((string)translate_inline('Link')) . ' </span>' . $n . '</label>' . $input . $said;
		}
		$links = '<fieldset class="rz-links"><legend>' . resurrection_plain_text((string)translate_inline('Your links')) . '</legend><p class="rz-help" id="gallery-links-help">'
			. resurrection_plain_text((string)translate_inline('Up to five, each starting with https. Empty means none.')) . '</p>' . $boxes . '</fieldset>';
	} else {
		// With no box for them, what is wrong with the links stands under this line.
		$said = '';
		foreach (['links', 'link1', 'link2', 'link3', 'link4', 'link5'] as $field) $said .= $why($field)[1];
		$links = '<p class="rz-blocked">' . resurrection_appoencode_closed(resurrection_shop_trim(resurrection_shop_words("`7Links open at level %s.`0`n`n", [$linklevel]))) . '</p>' . $said;
	}
	$html = '<div class="rz-paperform rz-motto">';
	if ($profile['blocked'] && !$open) {
		rawoutput($html . $mottoplace . $links . '</div>');
		return;
	}
	$url = 'runmodule.php?module=gallery&op=saveprofile';
	addnav('', $url);
	rawoutput($html . '<form method="POST" action="' . $escape($url . '#' . GALLERY_WHY) . '">' . resurrection_action_fields('gallery-profile', (string)$uid)
		. $mottoplace . $links . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>'
		. resurrection_plain_text((string)translate_inline('Save')) . '</button></div></form></div>');
}

/**
 * A staff form's one-use action context: bound to the account and to the profile as it was shown.
 *
 * @param array{motto:string, blocked:bool, links: array<int, string>, time:string} $profile
 */
function gallery_staff_context(string $op, int $id, array $profile): string {
	return hash('sha256', json_encode([$op, (string)$id, $profile['motto'], $profile['blocked'], $profile['links']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The way back to the staff's page of mottos and links from a refusal of its own (maintenance task 76). */
const GALLERY_STAFF_WAY = ['Back to Mottos and Links', 'runmodule.php?module=gallery&op=profiles&admin=true'];

/**
 * One staff button of a row (resurrection_staff_press()): a POST with the form token and an action token for this account, op
 * and profile state.
 *
 * @param array{motto:string, blocked:bool, links: array<int, string>, time:string} $profile
 */
function gallery_staff_press(string $op, int $id, array $profile, string $label, string $name): string {
	return resurrection_staff_press($label, 'runmodule.php?module=gallery&op=' . $op . '&userid=' . $id . '&admin=true',
		resurrection_action_fields('gallery-profile-' . $op . '-' . $id, gallery_staff_context($op, $id, $profile)), $name);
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
 * Block, unblock or clear for one account, and what was done, in one line: a POST with the form token and an action token bound
 * to the profile shown. Block and Clear ask first on a page from the server, because the motto is replaced and the links are
 * not kept. The notice and the preferences commit together (resurrection_admin_mutation()); a repeated or stale form is
 * refused, on the small page with the way back to the list.
 */
function gallery_staff_act(string $op, int $id): string {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the profile moderation form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', GALLERY_STAFF_WAY);
	try {
		resurrection_admin_fields($op === 'unblock' ? [] : ['confirmed']);
		$account = resurrection_admin_account($id, 'acctid,name');
		if ($account === null) throw new OutOfBoundsException('Account not found.');
		$profile = gallery_profile(gallery_prefs($id));
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', GALLERY_STAFF_WAY); }
	resurrection_require_post();
	try { \Resurrection\Security\ActionToken::consume($_SESSION, 'gallery-profile-' . $op . '-' . $id, gallery_staff_context($op, $id, $profile), $_POST['action_token'] ?? null); }
	catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', GALLERY_STAFF_WAY); }
	try {
		gallery_staff_plan($op, $profile);
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', GALLERY_STAFF_WAY); }
	if ($op !== 'unblock') {
		if (!array_key_exists('confirmed', $_POST)) {
			page_header('Mottos and Links');
			resurrection_staff_way_out('bios.php', (string)translate_inline('Bios'));
		}
		$lines = $op === 'block'
			? [sprintf_translate('Its text, "%s", is replaced by "Blocked for inappropriate usage" and is not kept: unblocking leaves the motto empty.', full_sanitize($profile['motto'])),
				translate_inline('The player is sent a mail saying so, and cannot set a motto until it is unblocked.')]
			: [sprintf_translate('Their links, %s, are removed and are not kept.', implode(', ', array_filter($profile['links']))),
				translate_inline('The player is sent a mail saying so, and can add new links.')];
		resurrection_staff_question('runmodule.php?module=gallery&op=' . $op . '&userid=' . $id . '&admin=true', 'Mottos and Links',
			translate_inline($op === 'block' ? 'Block This Motto?' : 'Clear These Links?'), full_sanitize((string)$account['name']), $lines,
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
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the profile list', GALLERY_STAFF_WAY); }
	return (string)sprintf_translate(['block'=>"%s's motto is blocked. A letter tells them so.", 'unblock'=>'%s can set a motto again. A letter tells them so.', 'clearlinks'=>"%s's links are cleared. A letter tells them so."][$op],
		full_sanitize((string)$account['name']));
}

/**
 * The staff's Mottos and Links (op=profiles; "Profiles" until maintenance task 76, approved by Jim on 2026-12-22) and its
 * actions (SU_EDIT_COMMENTS): the players with a motto or links, latest first (at most 100), and the blocked mottos below, in
 * the rows of Bios, which is its way out. An action's answer is the page again, by a 303, with one line on what was done.
 */
function gallery_staff_page(string $op): void {
	check_su_access(SU_EDIT_COMMENTS);
	foreach (['admin_authority', 'account_list', 'superusernav', 'what_happened'] as $file) require_once 'lib/' . $file . '.php';
	superusernav();
	if ($op !== 'profiles') {
		try {
			$id = \Resurrection\Http\Input::integer($_GET, 'userid', 0, 1);
			if ($id < 1 || $id > RESURRECTION_ADMIN_MAX_ID) throw new InvalidArgumentException('Invalid account.');
		} catch (InvalidArgumentException $error) {
			resurrection_refuse_page(400, 'Invalid profile request.', 'Not Now', "That isn't a profile this page can change. Nothing was changed.", GALLERY_STAFF_WAY);
		}
		resurrection_done_note_keep(gallery_staff_act($op, $id));
		resurrection_done_go(GALLERY_STAFF_WAY[1]);
	}
	page_header("Mottos and Links");
	resurrection_staff_way_out('bios.php', (string)translate_inline('Bios'));
	$showing = db_query('SELECT a.acctid,a.name,a.race FROM ' . db_prefix('accounts') . ' AS a LEFT JOIN ' . db_prefix('module_userprefs') . ' AS t ON t.userid=a.acctid AND t.modulename=? AND t.setting=? '
		. 'WHERE EXISTS (SELECT 1 FROM ' . db_prefix('module_userprefs') . ' AS c WHERE c.userid=a.acctid AND c.modulename=? AND c.value<>? AND (c.setting IN (?,?,?,?,?) OR (c.setting=? AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('module_userprefs') . ' AS b WHERE b.userid=a.acctid AND b.modulename=? AND b.setting=? AND b.value=?)))) '
		. 'ORDER BY COALESCE(t.value,?) DESC, a.acctid DESC LIMIT 100', true,
		['gallery', 'profiletime', 'gallery', '', 'link1', 'link2', 'link3', 'link4', 'link5', 'motto', 'gallery', 'mottoblocked', '1', '']);
	$blocked = db_query('SELECT a.acctid,a.name,a.race FROM ' . db_prefix('accounts') . ' AS a JOIN ' . db_prefix('module_userprefs') . ' AS k ON k.userid=a.acctid AND k.modulename=? AND k.setting=? AND k.value=? LEFT JOIN ' . db_prefix('module_userprefs') . ' AS t ON t.userid=a.acctid AND t.modulename=? AND t.setting=? '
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
	$t = static fn (string $text): string => (string)translate_inline($text);
	$portraits = resurrection_account_portraits(array_values(array_column(array_merge($showing, $blocked), null, 'acctid')));
	$rows = static function (array $players, bool $off) use ($profiles, $portraits, $t): string {
		return resurrection_staff_rows(array_map(static function (array $row) use ($profiles, $portraits, $off, $t): string {
			$id = (int)$row['acctid'];
			$name = trim((string)full_sanitize((string)$row['name']));
			$profile = $profiles[$id];
			$links = array_values(array_filter($profile['links']));
			$motto = $off || ($profile['motto'] !== '' && !$profile['blocked']);
			$acts = $off ? gallery_staff_press('unblock', $id, $profile, $t("Unblock"), $name)
				: ($motto ? gallery_staff_press('block', $id, $profile, $t("Block Motto"), $name) : '') . ($links !== [] ? gallery_staff_press('clearlinks', $id, $profile, $t("Clear Links"), $name) : '');
			return resurrection_staff_row(['picture' => $portraits[$id] ?? '', 'name' => $name, 'line' => [...($motto ? [trim((string)full_sanitize($profile['motto']))] : []), ...($off ? [] : $links)], 'act' => $acts]);
		}, $players));
	};
	rawoutput(resurrection_staff_note($t("The mottos and links players put on their page, newest first. Block Motto takes a motto off it and stops a new one. Clear Links takes the links off, and they can add new ones."))
		. ($showing === [] ? resurrection_staff_note($t("Nobody has written one.")) : $rows($showing, false))
		. resurrection_staff_heading($t("Blocked"))
		. ($blocked === [] ? resurrection_staff_note($t("Nobody.")) : $rows($blocked, true)));
	page_footer();
}

function gallery_run(){
	global $session;
	require_once 'lib/player_mutation.php';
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
	if ($op == "leave") {
		// Straight to the village, where Odile's line stands over the map (maintenance task 67).
		require_once 'lib/village_map.php';
		resurrection_village_leave("`7As you leave, Odile is already sketching your jaw from memory, and getting it slightly wrong.`0", 'module-gallery');
	}
	if ($op == "proclaim" || $op == "paint") {
		gallery_press($op, $settings);
	} elseif ($op == "rolls") {
		gallery_open("The Rolls", 'runmodule.php?module=gallery', 'Gallery');
		gallery_rolls_page($settings);
	} elseif ($op == "wall") {
		// The list's choice, a form that changes nothing as the warriors' list's search is, or the address's group.
		$group = gallery_wall_group(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ($_POST['group'] ?? '') : httpget('group'));
		if ($group === null) gallery_refuse(400, "There is no such wall in Thornquill's Gallery. Nothing was changed.", "runmodule.php?module=gallery&op=wall");
		gallery_open("The Wall", 'runmodule.php?module=gallery', 'Gallery');
		gallery_wall_page($group, $settings);
	} else {
		gallery_open("Thornquill's Gallery");
		// A player with no race yet would be sent to the new day, which asks for one; the gallery opens for them instead, with
		// the unknown face (maintenance task 67). The village, which leads here, still sends them.
		if (!in_array((string)$session['user']['race'], ['', '0', RACE_UNKNOWN], true)) checkday();
		// The way to the village, which the frame shows beside the title; the Shades for the dead.
		if (empty($session['user']['alive'])) villagenav();
		else addnav(array("V?Return to %s", $session['user']['location']), "runmodule.php?module=gallery&op=leave");
		gallery_front($settings);
	}
	page_footer();
}
?>
