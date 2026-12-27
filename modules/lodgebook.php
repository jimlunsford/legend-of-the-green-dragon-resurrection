<?php
// The Lodge's Book, a module for Legend of the Green Dragon: Resurrection.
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
Resurrection (maintenance task 87, docs/history/maintenance/MAINT87-20261226.md): what points buy at the Hunter's Lodge, and points for a slain dragon. It is cosmetic but for
a paid night, which is the inn's own room: nothing it sells changes a fight, a roll, a price in gold or a turn.

- A kill of the Green Dragon gives points (the setting killpoints), in the kill's own transaction. The upgrade step
  0015-lodgebook pays the kills from before.
- A name for the player's weapon, armor or mount, theirs for good. The weapon's and the armor's stands in the account's own
  weapon and armor, so that every page that prints them has it, and goes on the next one bought in that purchase's
  transaction (the hooks boughtweapon and boughtarmor). The mount's is put on $playermount as each page begins.
- Ten nights at the inn, paid for ahead: the room (lib/inn/inn_room.php) takes one as a third way to pay.

Since maintenance task 87b (docs/history/maintenance/MAINT87B-20261227.md) it also sells colors in the player's own name: the
letters stay, the inn's fourteen marks (RESURRECTION_INN_COLORS) go among them, and the result is written to accounts.name,
so that every page that shows the name in its colors has it, and it stays through a new title and with the module off.

The lodge's page shows the shelf (lib/lodge_view.php, resurrection_lodge_inside()); the pages here are the one to write a name on,
the one to pick a name's colors on, the one a purchase gives, and the staff's Lodge Names.

Storage is module preferences only: "weaponname", "armorname" and "mountname", the names; "weaponshop" and "armorshop", what
the shop calls the weapon or the armor that carries one; "nights", the nights left; "colorpaid", that colors were paid for, so
that the next are a change, and "colorname", the name in its colors as the lodge last wrote it (none while it is plain); and
"namedat", when a name last changed, for the staff list's order.
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/mountname.php");

/** The three things that get a name, each with the account's column and default where it has one (lib/all_tables.php). */
const LODGEBOOK_THINGS = ['weapon' => ['stat' => 'weapondmg', 'none' => 'Fists'], 'armor' => ['stat' => 'armordef', 'none' => 'T-Shirt'], 'mount' => null];
/** A name's length, in characters, and the nights one purchase pays for. */
const LODGEBOOK_NAME_LENGTH = 30;
const LODGEBOOK_NIGHTS = 10;
/** accounts.donation is int(11) unsigned. */
const LODGEBOOK_MAX_POINTS = 4294967295;
/** A name with its colors, as stored, marks counted: a title of 25, the space and the closing `0 still fit the 60 of accounts.name. */
const LODGEBOOK_COLOR_LENGTH = 32;
/** The marks a color may be, RESURRECTION_INN_COLORS, each with its color in words for a screen reader. */
const LODGEBOOK_COLOR_WORDS = ['1'=>'dark blue', '2'=>'dark green', '3'=>'dark cyan', '4'=>'dark red', '5'=>'dark magenta', '6'=>'dark yellow', '7'=>'gray',
	'!'=>'light blue', '@'=>'light green', '#'=>'light cyan', '$'=>'light red', '%'=>'light magenta', '^'=>'light yellow', '&'=>'white'];

function lodgebook_getmoduleinfo(){
	$info = array(
		"name"=>"The Lodge's Book",
		"author"=>"Jim Lunsford",
		"version"=>"1.0",
		"category"=>"Lodge",
		"description"=>"What points buy at the Hunter's Lodge: colors in a name, a name for a weapon, an armor or a mount, and nights at the inn paid for ahead. Also points for each dragon kill.",
		"settings"=>array(
			"The Lodge's Book Settings,title",
			"killpoints"=>"Points for each dragon kill (0 gives none),int,0,1000000|25",
			"colorprice"=>"Price in points of colors in a name (0 takes them off the shelf),int,0,1000000000|100",
			"weaponprice"=>"Price in points of a name for a weapon (0 takes it off the shelf),int,0,1000000000|50",
			"armorprice"=>"Price in points of a name for an armor (0 takes it off the shelf),int,0,1000000000|50",
			"mountprice"=>"Price in points of a name for a mount (0 takes it off the shelf),int,0,1000000000|50",
			"changeprice"=>"Price in points of changing a name or its colors later (0 makes a change free),int,0,1000000000|25",
			"nightsprice"=>"Price in points of ten nights at the inn (0 takes them off the shelf),int,0,1000000000|25",
		),
	);
	return $info;
}

function lodgebook_install(){
	module_addhook("dragonkill");
	module_addhook("pointsdesc");
	module_addhook("boughtweapon");
	module_addhook("boughtarmor");
	module_addhook("boughtmount");
	module_addhook("everyhit-loggedin");
	module_addhook("bio-mount");
	module_addhook("superuser");
	return true;
}

function lodgebook_uninstall(){
	// Every uninstall removes the module's settings and preferences. A name already on a weapon or an armor stays there until
	// the next one is bought; a name's colors are the account's name and stay, as points earned and spent do.
	return true;
}

function lodgebook_dohook($hookname, $args){
	global $session, $playermount;
	switch($hookname){
	case "dragonkill":
		// Inside the kill's own transaction: the points, the new life's bare hands and the kill commit together or not at all.
		lodgebook_kill();
		break;
	case "pointsdesc":
		// The lodge's door and its Points page list what is for sale. A setting that cannot be read lists nothing.
		try {
			$settings = lodgebook_settings();
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			break;
		}
		foreach (['color'=>"Colors in your name, %s.", 'weapon'=>"A name for your weapon, %s.", 'armor'=>"A name for your armor, %s.", 'mount'=>"A name for your mount, %s.", 'nights'=>"Ten nights at the inn, %s."] as $thing => $line) {
			if ($settings[$thing . 'price'] === 0) continue;
			$args['count']++;
			output($args['format'], sprintf_translate($line, number_format($settings[$thing . 'price'])), true);
		}
		break;
	case "boughtweapon":
	case "boughtarmor":
		// Inside the purchase's own transaction: a name goes on the new one, and a failure to write it undoes the purchase.
		lodgebook_carry(substr($hookname, 6));
		break;
	case "boughtmount":
		$playermount = resurrection_mount_named($playermount, lodgebook_prefs((int)$session['user']['acctid'])['mountname'] ?? '');
		break;
	case "everyhit-loggedin":
		// A haunting keeps 50 characters of the haunter's name (lib/graveyard/case_haunt3.php), which can cut a colored name
		// in the middle of a mark: the lone backtick left at its end would take the `0 the new day prints after it, and the
		// color would run on (maintenance task 87b).
		$haunted = (string)($session['user']['hauntedby'] ?? '');
		if ((strlen($haunted) - strlen(rtrim($haunted, '`'))) % 2 === 1) $session['user']['hauntedby'] = substr($haunted, 0, -1);
		// Every page's mount, as common.php has just loaded it. A failure to read leaves it without its name, never the page.
		if (empty($playermount['mountname'])) break;
		try {
			$playermount = resurrection_mount_named($playermount, lodgebook_prefs((int)$session['user']['acctid'])['mountname'] ?? '');
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "bio-mount":
		if (empty($args['mountname'])) break;
		try {
			$args = resurrection_mount_named($args, lodgebook_prefs((int)$args['acctid'])['mountname'] ?? '');
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "superuser":
		// The staff pages ask this hook of every module, one that is off too, whose page then does not open: no link to it.
		if (($session['user']['superuser'] & SU_EDIT_COMMENTS) && is_module_active('lodgebook')) {
			addnav("Module Configurations");
			// Named as its page is (page_header), with the address the staff navigation knows a module's staff page by.
			addnav("Lodge Names", "runmodule.php?module=lodgebook&op=names&admin=true");
		}
		break;
	}
	return $args;
}

// ---------------------------------------------------------------------------------------------------------------------
// Settings, preferences and what the player has.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The module's settings as declared, each checked against its declaration (resurrection_settings_rules()), read with locks
 * for a purchase. A stored value the declaration refuses closes the shelf: DomainException.
 *
 * @return array<string, int>
 */
function lodgebook_settings(bool $lock = false): array {
	require_once 'lib/typed_editor.php';
	$schema = \Resurrection\Http\SettingDescriptor::declare(lodgebook_getmoduleinfo()['settings']);
	$values = resurrection_settings_values('lodgebook', $lock);
	try {
		resurrection_settings_rules('lodgebook', $schema, $values);
	} catch (InvalidArgumentException $error) {
		throw new DomainException("Invalid settings of The Lodge's Book.", 0, $error);
	}
	$out = [];
	foreach (['killpoints', 'colorprice', 'weaponprice', 'armorprice', 'mountprice', 'changeprice', 'nightsprice'] as $key) $out[$key] = (int)($values[$key] ?? $schema[$key]['default']);
	return $out;
}

/**
 * The player's preferences of this module as the database holds them, read fresh, with a lock for a purchase.
 *
 * @return array<string, string>
 */
function lodgebook_prefs(int $id, bool $lock = false): array {
	$rows = $lock
		? db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? FOR UPDATE', true, ['lodgebook', $id])
		: db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=?', true, ['lodgebook', $id]);
	unset($GLOBALS['module_prefs'][$id]['lodgebook']);
	return array_map('strval', array_column($rows, 'value', 'setting'));
}

/** Writes a preference, or removes it when the value is empty. */
function lodgebook_pref_write(int $id, string $name, string $value): void {
	if ($value !== '') {
		set_module_pref($name, $value, 'lodgebook', $id);
		return;
	}
	db_query('DELETE FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? AND setting=?', true, ['lodgebook', $id, $name]);
	unset($GLOBALS['module_prefs'][$id]['lodgebook']);
}

/** The nights left. */
function lodgebook_nights(array $prefs): int {
	return max(0, (int)($prefs['nights'] ?? 0));
}

/** What the player has to spend. */
function lodgebook_points(array $user): int {
	return max(0, (int)($user['donation'] ?? 0) - (int)($user['donationspent'] ?? 0));
}

/** Whether an account has a weapon, an armor or a mount at all: bare hands and a T-shirt are the account's defaults, with no strength. */
function lodgebook_has(string $thing, array $user): bool {
	if ($thing === 'mount') return (int)($user['hashorse'] ?? 0) > 0;
	$what = LODGEBOOK_THINGS[$thing];
	$own = (string)($user[$thing] ?? '');
	return $own !== '' && !($own === $what['none'] && (int)($user[$what['stat']] ?? 0) === 0);
}

/** Whether the weapon or the armor an account has is the one that carries the name: named by the lodge, and neither lost nor renamed by the staff since. */
function lodgebook_carries(string $thing, array $user, array $prefs): bool {
	$name = $prefs[$thing . 'name'] ?? '';
	return $name !== '' && ($prefs[$thing . 'shop'] ?? '') !== '' && lodgebook_has($thing, $user) && (string)$user[$thing] === $name;
}

/** What a thing's name costs now: the first one's price, or a change's. Null where the thing is off the shelf. */
function lodgebook_price(string $thing, array $settings, array $prefs): ?int {
	if ($settings[$thing . 'price'] === 0) return null;
	return ($prefs[$thing . 'name'] ?? '') === '' ? $settings[$thing . 'price'] : $settings['changeprice'];
}

/** "50 points", "1 point", or "free" for a change that costs nothing. */
function lodgebook_cost(int $price): string {
	return $price === 0 ? (string)translate_inline('free') : resurrection_lodge_points($price);
}

// ---------------------------------------------------------------------------------------------------------------------
// What the game's own moments do.
// ---------------------------------------------------------------------------------------------------------------------

/** A dragon kill: the points, with a line on its page and one in the debug log. The weapon and the armor that carried a name are gone with the old life. */
function lodgebook_kill(): void {
	global $session;
	$id = (int)$session['user']['acctid'];
	foreach (['weaponshop', 'armorshop'] as $name) lodgebook_pref_write($id, $name, '');
	try {
		$points = lodgebook_settings()['killpoints'];
	} catch (DomainException $error) {
		// A setting that cannot be read pays nothing, and the kill goes on.
		\Resurrection\Http\FailureLog::record($error);
		return;
	}
	if ($points === 0) return;
	$session['user']['donation'] = min(LODGEBOOK_MAX_POINTS, (int)$session['user']['donation'] + $points);
	if ($points === 1) output("You get 1 point to spend at the Hunter's Lodge.");
	else output("You get %s points to spend at the Hunter's Lodge.", number_format($points));
	debuglog("got $points lodge points for slaying the dragon");
}

/** The weapon or the armor just bought gets the name, inside its purchase: the account's column, and beside it what the shop calls it. */
function lodgebook_carry(string $thing): void {
	global $session;
	$id = (int)$session['user']['acctid'];
	$name = lodgebook_prefs($id, true)[$thing . 'name'] ?? '';
	if ($name === '') return;
	lodgebook_pref_write($id, $thing . 'shop', (string)$session['user'][$thing]);
	$session['user'][$thing] = $name;
	output("It's %s now.", $name);
}

/** Takes one paid night, inside the room's transaction (lib/inn/inn_room.php), and says how many are left. */
function lodgebook_use_night(int $id): int {
	lodgebook_active();
	$nights = lodgebook_nights(lodgebook_prefs($id, true));
	if ($nights < 1) throw new DomainException('No night left.');
	lodgebook_pref_write($id, 'nights', $nights === 1 ? '' : (string)($nights - 1));
	return $nights - 1;
}

/** Locks the module's row for a purchase; one turned off meanwhile sells nothing. */
function lodgebook_active(): void {
	$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, ['lodgebook']);
	if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('The shelf is closed.');
}

// ---------------------------------------------------------------------------------------------------------------------
// A name.
// ---------------------------------------------------------------------------------------------------------------------

/** What is wrong with a name, said under the box; $name is what may be used of it. */
function lodgebook_refused(string $why): InvalidArgumentException {
	return new InvalidArgumentException($why, 8701);
}

/**
 * A name as it is stored: valid text, trimmed, its spaces single, 1 to 30 characters, a letter or a number among them.
 * Letters are any language's, with two marks at most on one, and beside letters, numbers and spaces only ' - . , ! ? and &.
 * The letters of mathematics, the letterlike signs and the letters and marks that show nothing are none. One the word filter
 * would change is refused. Throws lodgebook_refused(), its message translated.
 */
function lodgebook_name(string $typed): string {
	if (!mb_check_encoding($typed, 'UTF-8')) throw lodgebook_refused((string)translate_inline("That can't be read as text."));
	$name = trim((string)preg_replace('/ {2,}/', ' ', $typed), ' ');
	if ($name === '') throw lodgebook_refused((string)translate_inline('Write a name first.'));
	$length = mb_strlen($name, 'UTF-8');
	if ($length > LODGEBOOK_NAME_LENGTH) throw lodgebook_refused(sprintf_translate('That has %s letters. A name has %s at most.', number_format($length), LODGEBOOK_NAME_LENGTH));
	if (preg_match('/[\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2100}-\x{214F}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{1D400}-\x{1D7FF}\x{E0000}-\x{E0FFF}]/u', $name) === 1
		|| preg_match('/\A[\p{L}\p{Mn}\p{Mc}\p{Nd} \x27.,!?&-]+\z/u', $name) !== 1
		|| preg_match('/(?:\A|[^\p{L}\p{Mn}\p{Mc}])[\p{Mn}\p{Mc}]/u', $name) === 1) {
		throw lodgebook_refused((string)translate_inline("A name has only letters, numbers, spaces and ' - . , ! ? & in it."));
	}
	if (preg_match('/[\p{Mn}\p{Mc}]{3}/u', $name) === 1) throw lodgebook_refused((string)translate_inline('A letter can have two marks at most.'));
	if (preg_match('/[\p{L}\p{Nd}]/u', $name) !== 1) throw lodgebook_refused((string)translate_inline('A name needs a letter or a number in it.'));
	require_once 'lib/censor.php';
	if (resurrection_filter_changes($name)) throw lodgebook_refused((string)translate_inline("That name isn't allowed."));
	return $name;
}

/** Refuses a name the thing has already: the one it was given here, or what the weapon or the armor is called now. */
function lodgebook_new_name(string $thing, string $name, array $user, array $prefs): void {
	if ($name === ($prefs[$thing . 'name'] ?? '') || ($thing !== 'mount' && lodgebook_has($thing, $user) && $name === (string)$user[$thing])) {
		throw lodgebook_refused((string)translate_inline("That's its name already."));
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// Colors in the player's name (maintenance task 87b). What is bought is the player's own letters with the fourteen marks
// among them; the name in accounts.name is the title shown, a space, that and `0 (resurrection_colored_name()).
// ---------------------------------------------------------------------------------------------------------------------

/** What colors cost now: the first price, or a change's once paid for. Null where they are off the shelf. */
function lodgebook_color_price(array $settings, array $prefs): ?int {
	if ($settings['colorprice'] === 0) return null;
	return ($prefs['colorpaid'] ?? '') === '' ? $settings['colorprice'] : $settings['changeprice'];
}

/** Whether a name shows in any color. */
function lodgebook_in_color(string $name): bool {
	return str_contains(resurrection_appoencode_closed($name), "<span class='col");
}

/**
 * The letters of the player's name, without its title or any mark (maintenance task 87b): null where the page has nothing to
 * sell them. That is a name with no room for one mark; one with a backtick among its letters (a doubled one, or one before
 * what is no code, both of which show); one whose other codes show as something the letters don't (a line break, the
 * weapon's name); and one whose title does not stand in front of it, where writing the title there would add one.
 */
function lodgebook_letters(array $user): ?string {
	require_once 'lib/names.php';
	$title = (string)get_player_title($user);
	$name = (string)($user['name'] ?? '');
	if (!mb_check_encoding($name, 'UTF-8') || ($title !== '' && !str_starts_with($name, $title . ' '))) return null;
	$base = get_player_basename($user);
	$letters = full_sanitize($base);
	$shows = html_entity_decode(strip_tags(resurrection_appoencode_closed($base)), ENT_QUOTES | ENT_HTML401, getsetting('charset', 'ISO-8859-1'));
	if ($letters === '' || $letters !== $shows || str_contains($letters, '`') || mb_strlen($letters, 'UTF-8') + 2 > LODGEBOOK_COLOR_LENGTH) return null;
	return $letters;
}

/**
 * A name with its colors in its shortest form: a mark only where the color changes, none at the end and none before a space
 * only. `0 ends a color, and any other code stays where it is, so that two names that look the same read the same.
 */
function lodgebook_shortest(string $name): string {
	preg_match_all('/`.|./su', $name, $found);
	$out = '';
	$wanted = $shown = '';
	foreach ($found[0] as $piece) {
		if (strlen($piece) > 1 && $piece[0] === '`') {
			$mark = substr($piece, 1);
			if ($mark === '0') { $wanted = ''; continue; }
			if (isset(LODGEBOOK_COLOR_WORDS[$mark])) { $wanted = $mark; continue; }
		}
		if ($piece !== ' ' && $wanted !== $shown) {
			$out .= '`' . ($wanted === '' ? '0' : $wanted);
			$shown = $wanted;
		}
		$out .= $piece;
	}
	return $out;
}

/**
 * A name with its colors as it is stored, from what was typed: the player's own letters, in their order and case, with only
 * the fourteen marks, in the shortest form, 32 characters at most. What the player has already is refused too. Throws
 * lodgebook_refused(), its message translated.
 */
function lodgebook_colored(string $typed, array $user): string {
	require_once 'lib/inn_view.php';
	$letters = lodgebook_letters($user);
	if ($letters === null) throw lodgebook_refused((string)translate_inline('Your name has no room for a color.'));
	if (!mb_check_encoding($typed, 'UTF-8')) throw lodgebook_refused((string)translate_inline("That can't be read as text."));
	$typed = trim($typed, ' ');
	preg_match_all('/`(.?)/su', $typed, $marks);
	foreach ($marks[1] as $mark) {
		if (!in_array($mark, RESURRECTION_INN_COLORS, true)) throw lodgebook_refused(resurrection_shop_format("%s isn't one of the fourteen marks.", ['`' . $mark]));
	}
	if (full_sanitize($typed) !== $letters) throw lodgebook_refused(resurrection_shop_format("Only the colors can change. Your name's letters are %s.", [$letters]));
	$name = lodgebook_shortest($typed);
	$length = mb_strlen($name, 'UTF-8');
	if ($length > LODGEBOOK_COLOR_LENGTH) {
		throw lodgebook_refused(resurrection_shop_format('That takes %s characters with its marks, and %s fit. Use fewer marks.', [number_format($length), LODGEBOOK_COLOR_LENGTH]));
	}
	if (lodgebook_shortest(resurrection_colored_name($name, $user)) === lodgebook_shortest((string)$user['name'])) {
		throw lodgebook_refused((string)translate_inline("That's how it looks already."));
	}
	return $name;
}

/** The row for colors: the offer, or once bought the name in its colors, or that it is plain now. */
function lodgebook_color_row(int $price, array $prefs): string {
	global $session;
	$title = (string)translate_inline('Colors in Your Name');
	$letters = lodgebook_letters($session['user']);
	if ($letters === null) {
		return resurrection_shop_row(['name'=>resurrection_plain_text($title), 'line'=>resurrection_plain_text((string)translate_inline('Your name has no room for a color.')), 'side'=>'', 'far'=>true]);
	}
	$paid = ($prefs['colorpaid'] ?? '') !== '';
	$base = get_player_basename($session['user']);
	$colored = $paid && lodgebook_in_color($base);
	$line = $colored ? 'Your name, in color.' : ($paid ? 'Your name is plain now.' : 'Everyone sees them, in the talk, the lists and the news.');
	$verb = (string)translate_inline($paid ? 'Change Them' : 'Pick Them');
	$said = lodgebook_label($verb, $colored ? $letters : $title, $price);
	return resurrection_shop_row(['name'=>$colored ? resurrection_shop_name($base) : resurrection_plain_text($title), 'line'=>resurrection_plain_text((string)translate_inline($line)),
		'far'=>$price > lodgebook_points($session['user']),
		'side'=>lodgebook_side($price, static fn (): string => resurrection_shop_link(lodgebook_url('colors'), resurrection_shop_face($verb, resurrection_plain_text(lodgebook_cost($price))), $said))]);
}

// ---------------------------------------------------------------------------------------------------------------------
// The shelf.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The shelf's rows, in order: colors in the player's name, a name for the weapon, the armor and the mount, and ten nights at
 * the inn, each while it has a price. A setting that cannot be read leaves the shelf empty. One more thing for sale is one more row here, before or after
 * these, made with resurrection_shop_row(): lodgebook_side() gives its button, or its price and what is missing.
 *
 * @return list<string>
 */
function lodgebook_shelf(): array {
	global $session;
	require_once 'lib/lodge_view.php';
	try {
		$settings = lodgebook_settings();
		$prefs = lodgebook_prefs((int)$session['user']['acctid']);
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		return [];
	}
	tlschema('module-lodgebook');
	$rows = [];
	$price = lodgebook_color_price($settings, $prefs);
	if ($price !== null) $rows[] = lodgebook_color_row($price, $prefs);
	foreach (array_keys(LODGEBOOK_THINGS) as $thing) {
		$price = lodgebook_price($thing, $settings, $prefs);
		if ($price === null) continue;
		// "The same" is what the row over it has just said: a weapon in hand, without a name yet.
		$rows[] = lodgebook_row($thing, $price, $prefs, $settings['weaponprice'] > 0 && ($prefs['weaponname'] ?? '') === '' && lodgebook_has('weapon', $session['user']));
	}
	if ($settings['nightsprice'] > 0) $rows[] = lodgebook_nights_row($settings['nightsprice'], lodgebook_nights($prefs));
	tlschema();
	return $rows;
}

/** A row's end: $button where the points are there, else the price and what is missing. */
function lodgebook_side(int $price, callable $button): string {
	global $session;
	$short = $price - lodgebook_points($session['user']);
	if ($short <= 0) return $button();
	return resurrection_shop_short(resurrection_plain_text(lodgebook_cost($price)), resurrection_shop_format('%s short', [number_format($short)]));
}

/** The row for a name: before there is one what it does, and once there is one the name itself, with what the shop calls the thing. */
function lodgebook_row(string $thing, int $price, array $prefs, bool $same): string {
	global $session, $playermount;
	$name = $prefs[$thing . 'name'] ?? '';
	$has = lodgebook_has($thing, $session['user']);
	$own = $thing === 'mount' ? (string)($playermount['mountkind'] ?? $playermount['mountname'] ?? '') : (string)$session['user'][$thing];
	$has = $has && $own !== '';
	if ($name === '') {
		$title = (string)translate_inline(['weapon'=>'A Name for Your Weapon', 'armor'=>'A Name for Your Armor', 'mount'=>'A Name for Your Mount'][$thing]);
		$line = match ($thing) {
			'weapon' => $has ? 'Your %s gets a name of its own. So does every weapon after it.' : 'The next weapon you buy gets it. So does every one after it.',
			'armor' => !$has ? 'The next armor you buy gets it. So does every one after it.' : ($same ? 'The same for your %s, and all your armor after it.' : 'Your %s gets a name of its own. So does all your armor after it.'),
			default => $has ? 'Your %s answers to it, and so does any mount after it.' : 'The next mount you buy answers to it.',
		};
	} else {
		$title = $name;
		if ($thing !== 'mount') {
			$has = lodgebook_carries($thing, $session['user'], $prefs);
			$own = $prefs[$thing . 'shop'] ?? '';
		}
		$line = $has ? ['weapon'=>"Your weapon. In the shop it's called %s.", 'armor'=>"Your armor. In the shop it's called %s.", 'mount'=>"Your mount. In the stables it's called %s."][$thing]
			: ['weapon'=>'It waits for your next weapon.', 'armor'=>'It waits for your next armor.', 'mount'=>'It waits for your next mount.'][$thing];
	}
	$verb = (string)translate_inline($name === '' ? 'Name It' : 'Rename It');
	$words = resurrection_plain_text((string)translate_inline($line));
	if ($has) $words = str_replace('%s', resurrection_shop_name($own), $words);
	return resurrection_shop_row(['name'=>resurrection_plain_text($title), 'line'=>$words, 'far'=>$price > lodgebook_points($session['user']),
		'side'=>lodgebook_side($price, static fn (): string => resurrection_shop_link(lodgebook_url('name', $thing), resurrection_shop_face($verb, resurrection_plain_text(lodgebook_cost($price))),
			lodgebook_label($verb, $title, $price)))]);
}

/** The row for ten nights, one press from the lodge's page. */
function lodgebook_nights_row(int $price, int $nights): string {
	global $session;
	$title = (string)translate_inline('Ten Nights at the Inn');
	$line = $nights === 0 ? (string)translate_inline('Paid for ahead. You have none left.') : resurrection_shop_format('Paid for ahead. You have %s left.', [number_format($nights)]);
	$verb = (string)translate_inline('Buy');
	return resurrection_shop_row(['name'=>resurrection_plain_text($title), 'line'=>resurrection_plain_text($line), 'far'=>$price > lodgebook_points($session['user']),
		'side'=>lodgebook_side($price, static fn (): string => resurrection_shop_form(lodgebook_url('nights'), 'lodgebook-nights',
			static fn (): string => lodgebook_nights_bound($price, $nights), resurrection_shop_face($verb, resurrection_plain_text(lodgebook_cost($price))), lodgebook_label($verb, $title, $price)))]);
}

/** What a row's button says to a screen reader: what it does, for which row, and what it costs. */
function lodgebook_label(string $verb, string $title, int $price): string {
	return $verb . ': ' . $title . ', ' . lodgebook_cost($price);
}

/** This module's own addresses. */
function lodgebook_url(string $op, string $thing = ''): string {
	return 'runmodule.php?module=lodgebook&op=' . $op . ($thing === '' ? '' : '&thing=' . $thing);
}

// ---------------------------------------------------------------------------------------------------------------------
// A name to write.
// ---------------------------------------------------------------------------------------------------------------------

/** What the button that buys a name is bound to: the price it says, the name it says, the thing and the name it has now. */
function lodgebook_name_bound(string $thing, string $name, int $price, array $prefs): string {
	global $session;
	return resurrection_shop_context((string)$price, [(string)$session['user']['acctid'], $thing, $name, $prefs[$thing . 'name'] ?? '']);
}

/** What the button that buys ten nights is bound to: the price it says, and the nights left. */
function lodgebook_nights_bound(int $price, int $nights): string {
	global $session;
	return resurrection_shop_context((string)$price, [(string)$session['user']['acctid'], 'nights', $nights]);
}

/**
 * The one page for the three: what it costs, the box, how the name typed looks, and the button that buys that name. Two
 * forms: the box shows, and the button carries the name shown, so what is typed after it is not bought unseen.
 */
function lodgebook_name_page(string $thing, int $price, array $prefs): never {
	global $session, $playermount;
	$typed = '';
	$name = '';
	$why = '';
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		resurrection_require_post();
		if (array_diff(array_keys($_POST), ['csrf_token', 'name']) !== [] || !is_string($_POST['name'] ?? null)) lodgebook_refuse(400, "The lodge can't read that request. Nothing was changed.");
		$typed = $_POST['name'];
		try {
			$name = lodgebook_name($typed);
			lodgebook_new_name($thing, $name, $session['user'], $prefs);
			$typed = $name;
		} catch (InvalidArgumentException $error) {
			if ($error->getCode() !== 8701) throw $error;
			$name = '';
			$why = $error->getMessage();
			http_response_code(400);
		}
	}
	page_header(['weapon'=>'Name Your Weapon', 'armor'=>'Name Your Armor', 'mount'=>'Name Your Mount'][$thing]);
	resurrection_way_out('lodge.php', 'The Lodge');
	$url = lodgebook_url('name', $thing);
	addnav('', $url);
	$points = lodgebook_points($session['user']);
	$html = lodgebook_cost_line($price, $points);
	if ($price > $points) {
		// Nothing links here with too few points; opened by its address it says what is missing.
		$short = $price - $points;
		rawoutput($html . resurrection_shop_note(resurrection_plain_text(resurrection_shop_format($short === 1 ? 'You are %s point short.' : 'You are %s points short.', [number_format($short)])), 'rz-shop-said'));
		page_footer();
	}
	$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$html .= '<div class="rz-paperform rz-naming"><form id="rz-nameform" method="POST" action="' . $escape($url) . '">' . resurrection_csrf_field()
		. '<div class="rz-field"><label for="rz-name">' . resurrection_plain_text((string)translate_inline('Its name')) . '</label><input id="rz-name" name="name" type="text" autocomplete="off" maxlength="60" value="'
		. $escape(mb_substr(mb_scrub($typed, 'UTF-8'), 0, 60, 'UTF-8')) . '"' . ($why === '' ? '' : ' aria-invalid="true"') . ' aria-describedby="' . ($why === '' ? '' : 'rz-name-why ') . 'rz-name-help">'
		. ($why === '' ? '' : '<p class="rz-bet-why" id="rz-name-why">' . resurrection_plain_text($why) . '</p>')
		. '<p class="rz-help" id="rz-name-help">' . resurrection_plain_text(resurrection_shop_format('Up to %s letters. No colors.', [LODGEBOOK_NAME_LENGTH])) . '</p></div></form>';
	$show = static fn (string $words, bool $first): string => '<button type="submit" form="rz-nameform" class="' . resurrection_button_class($first) . ($first ? ' rz-button-big' : '') . '">'
		. resurrection_plain_text((string)translate_inline($words)) . '</button>';
	if ($name === '') {
		$html .= '<div class="rz-daybar rz-lodgebar">' . $show('Show Me', true) . '</div>';
	} else {
		$verb = resurrection_shop_format('Name It %s', [$name]);
		$note = lodgebook_cost($price);
		$html .= lodgebook_looks($thing, $name) . '<div class="rz-daybar rz-lodgebar">'
			. resurrection_shop_form(lodgebook_url('buy', $thing), 'lodgebook-name-' . $thing, static fn (): string => lodgebook_name_bound($thing, $name, $price, $prefs),
				resurrection_next_words($verb, $note), $verb . ', ' . $note, 'rz-button-primary rz-button-big', ['name'=>$name])
			. $show('Show Me Again', false) . '</div>';
	}
	rawoutput($html . '</div><p class="rz-hint">' . resurrection_plain_text(lodgebook_promise($thing)) . '</p>');
	page_footer();
	exit; // page_footer() always exits; this states it for the never return type.
}

/** A page's first line: what it costs and what the player has. */
function lodgebook_cost_line(int $price, int $points): string {
	$cost = $price === 0 ? resurrection_plain_text((string)translate_inline("It's free."))
		: resurrection_dead_html('It costs %s.', ['<b>' . resurrection_plain_text(resurrection_lodge_points($price)) . '</b>']);
	$have = $points === 0 ? (string)translate_inline('You have none.') : resurrection_shop_format('You have %s.', [number_format($points)]);
	return '<p class="rz-lead">' . $cost . ' ' . resurrection_plain_text($have) . '</p>';
}

/** How a name will look: a weapon's in a fight and beside the numbers, an armor's and a mount's beside the numbers. */
function lodgebook_looks(string $thing, string $name): string {
	global $session, $playermount;
	require_once 'lib/battle_view.php';
	$lines = [];
	if ($thing === 'weapon') $lines[] = ['In a fight', resurrection_battle_sub((int)$session['user']['level'], $name)];
	$shown = $name;
	if ($thing === 'mount' && lodgebook_has('mount', $session['user'])) $shown = full_sanitize((string)(resurrection_mount_named($playermount, $name)['mountname'] ?? $name));
	$lines[] = ['Beside your numbers', resurrection_plain_text((string)translate_inline(['weapon'=>'Weapon', 'armor'=>'Armor', 'mount'=>'Mount'][$thing])) . ': ' . htmlspecialchars($shown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')];
	$html = '<section class="rz-looks" role="status"><h2>' . resurrection_plain_text((string)translate_inline('How It Looks')) . '</h2><dl>';
	foreach ($lines as [$where, $words]) $html .= '<div><dt>' . resurrection_plain_text((string)translate_inline($where)) . '</dt><dd>' . $words . '</dd></div>';
	return $html . '</dl></section>';
}

/** What the player gets for good, under the buttons, and what a change costs later. */
function lodgebook_promise(string $thing): string {
	global $session;
	$has = lodgebook_has($thing, $session['user']);
	$line = match ($thing) {
		'weapon' => $has ? 'The name is yours for good. It goes on every weapon you own after this one, and through a dragon kill. Its strength stays the same.'
			: 'The name is yours for good. It goes on the next weapon you buy and every one after it, and through a dragon kill.',
		'armor' => $has ? 'The name is yours for good. It goes on all the armor you own after this one, and through a dragon kill. Its strength stays the same.'
			: 'The name is yours for good. It goes on the next armor you buy and every one after it, and through a dragon kill.',
		default => $has ? 'The name is yours for good. Every mount you own after this one answers to it, and through a dragon kill. Its strength stays the same.'
			: 'The name is yours for good. The next mount you buy answers to it, and every one after it, and through a dragon kill.',
	};
	$change = lodgebook_settings()['changeprice'];
	return translate_inline($line) . ' ' . ($change === 0 ? translate_inline('A new name later is free.') : resurrection_shop_format('A new name later costs %s.', [resurrection_lodge_points($change)]));
}

// ---------------------------------------------------------------------------------------------------------------------
// Colors to pick (maintenance task 87b).
// ---------------------------------------------------------------------------------------------------------------------

/** What the button that buys a name's colors is bound to: the price it says, the name shown, and the name and title now. */
function lodgebook_colors_bound(string $name, int $price): string {
	global $session;
	require_once 'lib/names.php';
	return resurrection_shop_context((string)$price, [(string)$session['user']['acctid'], 'colors', $name, (string)$session['user']['name'], (string)get_player_title($session['user'])]);
}

/**
 * The page: what it costs, how the name looks, a button for the name shown where it differs from the player's, a button for
 * each color of all of it, and closed until used a box for a color for each letter with the fourteen marks. A color's button
 * and "Show Me" only show; the button under How It Looks buys the name shown, not what is in the box since.
 */
function lodgebook_colors_page(int $price, array $prefs): never {
	global $session;
	require_once 'lib/inn_view.php';
	$user = $session['user'];
	$letters = lodgebook_letters($user);
	$now = $letters === null ? '' : lodgebook_shortest(get_player_basename($user));
	// The box begins with the marks it takes: another code a staff member gave the name would be refused as it stands.
	$typed = lodgebook_shortest((string)preg_replace_callback('/`./su', static fn (array $code): string => isset(LODGEBOOK_COLOR_WORDS[substr($code[0], 1)]) ? $code[0] : '', $now));
	$shown = null;
	$why = '';
	$used = false;
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
		resurrection_require_post();
		$fields = array_values(array_diff(array_keys($_POST), ['csrf_token']));
		$color = $_POST['color'] ?? null;
		if ($fields === ['name'] && is_string($_POST['name'])) {
			$used = true;
			$typed = $_POST['name'];
			if ($letters !== null) {
				try {
					$shown = $typed = lodgebook_colored($typed, $user);
				} catch (InvalidArgumentException $error) {
					if ($error->getCode() !== 8701) throw $error;
					$why = $error->getMessage();
					http_response_code(400);
				}
			}
		} elseif ($fields === ['color'] && is_string($color) && ($color === 'none' || in_array($color, RESURRECTION_INN_COLORS, true))) {
			if ($letters !== null) $shown = $typed = $color === 'none' ? $letters : lodgebook_shortest('`' . $color . $letters);
		} else {
			lodgebook_refuse(400, "The lodge can't read that request. Nothing was changed.");
		}
	}
	page_header('Colors in Your Name');
	resurrection_way_out('lodge.php', 'The Lodge');
	if ($letters === null) {
		rawoutput(resurrection_shop_note(resurrection_plain_text((string)translate_inline('Your name has no room for a color.')), 'rz-shop-said'));
		page_footer();
	}
	$url = lodgebook_url('colors');
	addnav('', $url);
	$points = lodgebook_points($user);
	$html = lodgebook_cost_line($price, $points);
	if ($price > $points) {
		// Nothing links here with too few points; opened by its address it says what is missing.
		$short = $price - $points;
		rawoutput($html . resurrection_shop_note(resurrection_plain_text(resurrection_shop_format($short === 1 ? 'You are %s point short.' : 'You are %s points short.', [number_format($short)])), 'rz-shop-said'));
		page_footer();
	}
	$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$look = $shown === null ? (string)$user['name'] : resurrection_colored_name($shown, $user);
	$html .= '<section class="rz-looks rz-colorlook" role="status"><h2>' . resurrection_plain_text((string)translate_inline('How It Looks')) . '</h2><p class="rz-looksname">' . resurrection_shop_name($look) . '</p></section>';
	if ($shown !== null && lodgebook_shortest($look) !== lodgebook_shortest((string)$user['name'])) {
		$verb = (string)translate_inline(str_contains($shown, '`') ? 'Color My Name' : 'Make My Name Plain');
		$note = lodgebook_cost($price);
		$html .= '<div class="rz-daybar rz-lodgebar">' . resurrection_shop_form(lodgebook_url('buy', 'colors'), 'lodgebook-colors', static fn (): string => lodgebook_colors_bound($shown, $price),
			resurrection_next_words($verb, $note), $verb . ', ' . $note, 'rz-button-primary rz-button-big', ['name'=>$shown]) . '</div>';
	}
	// Which button is the one shown: the name shown, or the player's own where nothing is.
	$is = $shown ?? $now;
	$swatch = static function (string $value, bool $pressed, string $said, string $face) use ($escape): string {
		return '<button type="submit" class="rz-swatch" name="color" value="' . $escape($value) . '" aria-pressed="' . ($pressed ? 'true' : 'false') . '"'
			. ($said === '' ? '' : ' aria-label="' . $escape($said) . '"') . '>' . $face . '</button>';
	};
	$swatches = '';
	foreach (RESURRECTION_INN_COLORS as $code) {
		$one = lodgebook_shortest('`' . $code . $letters);
		$swatches .= $swatch($code, $is === $one, resurrection_shop_format('%s in %s', [$letters, (string)translate_inline(LODGEBOOK_COLOR_WORDS[$code])]), resurrection_appoencode_closed($one));
	}
	if (lodgebook_in_color(get_player_basename($user))) $swatches .= $swatch('none', $is === $letters, '', resurrection_plain_text((string)translate_inline('No Color')));
	$length = mb_strlen($letters, 'UTF-8');
	// The buttons are as wide as the name needs: the longer it is, the fewer stand in a line.
	$size = $length <= 7 ? 'short' : ($length <= 13 ? 'mid' : 'long');
	$html .= '<form class="rz-swatches" method="POST" action="' . $escape($url) . '">' . resurrection_csrf_field() . '<fieldset><legend>'
		. resurrection_plain_text((string)translate_inline('One color for all of it')) . '</legend><div class="rz-swatchgrid rz-swatchgrid-' . $size . '">' . $swatches . '</div></fieldset></form>';
	$room = intdiv(LODGEBOOK_COLOR_LENGTH - $length, 2);
	$marked = $length - substr_count($letters, ' ');
	$help = translate_inline('Put a mark before a letter, and the letters after it take its color.') . ' '
		. ($room >= $marked ? translate_inline("There's room for one on every letter of your name.")
			: resurrection_shop_format($room === 1 ? "There's room for %s mark." : "There's room for %s marks.", [number_format($room)]));
	$html .= '<details class="rz-eachletter"' . ($used ? ' open' : '') . '><summary>' . resurrection_plain_text((string)translate_inline('Or a color for each letter')) . '</summary>'
		// The reason's own id ends the address: only a refused page has it, so on a phone a refused name opens there (maintenance
		// task 67).
		. '<div class="rz-paperform rz-naming"><form method="POST" action="' . $escape($url . '#rz-colorname-why') . '">' . resurrection_csrf_field()
		. '<div class="rz-field"><label for="rz-colorname">' . resurrection_plain_text((string)translate_inline('Your name')) . '</label><input id="rz-colorname" name="name" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="96" value="'
		. $escape(mb_substr(mb_scrub($typed, 'UTF-8'), 0, 96, 'UTF-8')) . '"' . ($why === '' ? '' : ' aria-invalid="true"') . ' aria-describedby="' . ($why === '' ? '' : 'rz-colorname-why ') . 'rz-colorname-help">'
		. ($why === '' ? '' : '<p class="rz-bet-why" id="rz-colorname-why">' . $escape($why) . '</p>')
		. '<p class="rz-help" id="rz-colorname-help">' . resurrection_plain_text($help) . '</p></div>'
		. '<button type="submit" class="' . resurrection_button_class() . ' rz-showme">' . resurrection_plain_text((string)translate_inline('Show Me')) . '</button></form>'
		. '<div class="rz-tiles-' . $size . '">' . resurrection_inn_color_tiles(RESURRECTION_INN_COLORS, $letters) . '</div></div></details>';
	$change = lodgebook_settings()['changeprice'];
	$promise = translate_inline('Only the colors change, never the letters. Your title keeps its own.') . ' '
		. ($change === 0 ? translate_inline('Changing the colors later is free.') : resurrection_shop_format('Changing the colors later costs %s.', [resurrection_lodge_points($change)]));
	rawoutput($html . '<p class="rz-hint">' . resurrection_plain_text($promise) . '</p>');
	page_footer();
	exit; // page_footer() always exits; this states it for the never return type.
}

// ---------------------------------------------------------------------------------------------------------------------
// A purchase.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Takes the price a button said, inside the purchase's transaction, with the module's row and its settings locked: the price
 * and the points are read again, and what is spent never passes what was earned.
 *
 * @param callable(array<string, int>): ?int $price what it costs by the settings as they are locked, null for what is off the shelf
 */
function lodgebook_pay(callable $price, int $said): void {
	global $session;
	if (empty($session['user']['alive'])) throw new DomainException('The lodge is closed.');
	lodgebook_active();
	if ($price(lodgebook_settings(true)) !== $said) throw new DomainException('Repriced.');
	if (lodgebook_points($session['user']) < $said) throw new DomainException('Too few points.');
	$session['user']['donationspent'] = (int)$session['user']['donationspent'] + $said;
}

/** Buys a name for the signed-in player: the points, the name, the thing it goes on and the debug log's line together, or nothing. */
function lodgebook_buy_name(string $thing, string $name, int $price): void {
	global $playermount;
	resurrection_player_mutation(function () use ($thing, $name, $price): void {
		global $session;
		$id = (int)$session['user']['acctid'];
		$prefs = [];
		lodgebook_pay(static function (array $settings) use ($thing, $id, &$prefs): ?int {
			$prefs = lodgebook_prefs($id, true);
			return lodgebook_price($thing, $settings, $prefs);
		}, $price);
		$user = $session['user'];
		lodgebook_new_name($thing, $name, $user, $prefs);
		$had = $prefs[$thing . 'name'] ?? '';
		if ($thing !== 'mount' && lodgebook_has($thing, $user)) {
			if (!lodgebook_carries($thing, $user, $prefs)) lodgebook_pref_write($id, $thing . 'shop', (string)$user[$thing]);
			$session['user'][$thing] = $name;
		}
		lodgebook_pref_write($id, $thing . 'name', $name);
		lodgebook_pref_write($id, 'namedat', date('Y-m-d H:i:s'));
		debuglog("spent $price lodge points on a name for their $thing, $name" . ($had === '' ? '' : ", in place of $had"));
	});
	if ($thing === 'mount') $playermount = resurrection_mount_named($playermount, $name);
}

/**
 * Buys a name's colors for the signed-in player, as lodgebook_buy_name(): the points, the name in the account and what the
 * lodge keeps of it together, or nothing. $name is as it is stored, checked again against the account as it is locked.
 */
function lodgebook_buy_colors(string $name, int $price): void {
	global $session;
	require_once 'lib/names.php';
	resurrection_player_mutation(function () use ($name, $price): void {
		global $session;
		$id = (int)$session['user']['acctid'];
		lodgebook_pay(static fn (array $settings): ?int => lodgebook_color_price($settings, lodgebook_prefs($id, true)), $price);
		if (lodgebook_colored($name, $session['user']) !== $name) throw new DomainException('Not a name as it is stored.');
		$new = resurrection_colored_name($name, $session['user']);
		if (!resurrection_name_fits($new, (string)get_player_title($session['user']))) throw new DomainException('The name would be too long.');
		$session['user']['name'] = $new;
		$colored = str_contains($name, '`');
		lodgebook_pref_write($id, 'colorpaid', '1');
		lodgebook_pref_write($id, 'colorname', $colored ? $name : '');
		lodgebook_pref_write($id, 'namedat', date('Y-m-d H:i:s'));
		debuglog("spent $price lodge points on " . ($colored ? 'colors in their name' : 'a plain name') . ", $name");
	});
	lodgebook_forget_lists((int)$session['user']['acctid']);
}

/**
 * Every cached list that holds a player's name, after the lodge changed one (lib/datacache.php; a game without usedatacache
 * has none): the warriors online, the home page's and the village's newest player, the players a village of one race names,
 * and the Message of the day's authors. The change is committed by then, so a cache that cannot be cleared is logged, and
 * the page still says what happened; the list is read again when its time is up.
 */
function lodgebook_forget_lists(int $id): void {
	try {
		invalidatedatacache('list.php-warsonline');
		invalidatedatacache('charlisthomepage');
		invalidatedatacache('home-newest-' . $id);
		massinvalidate('newest'); // "newest" and each "newest-<village>"
		invalidatedatacache('lastmotd');
		massinvalidate('motd');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
	}
}

/** Buys ten nights for the signed-in player, as lodgebook_buy_name(). */
function lodgebook_buy_nights(int $price): void {
	resurrection_player_mutation(function () use ($price): void {
		global $session;
		$id = (int)$session['user']['acctid'];
		lodgebook_pay(static fn (array $settings): ?int => $settings['nightsprice'] === 0 ? null : $settings['nightsprice'], $price);
		$nights = lodgebook_nights(lodgebook_prefs($id, true)) + LODGEBOOK_NIGHTS;
		lodgebook_pref_write($id, 'nights', (string)$nights);
		debuglog("spent $price lodge points on " . LODGEBOOK_NIGHTS . " nights at the inn, $nights left");
	});
}

/** A refused request in the game's frame, with one way out, the lodge; the Shades for the dead. $message is in English. */
function lodgebook_refuse(int $status, string $message): never {
	global $session;
	resurrection_refuse_page($status, $message, "JCP's Hunter Lodge", $message, empty($session['user']['alive']) ? null : ['Return to the lodge', 'lodge.php']);
}

/**
 * Ends a refused purchase with the reason that is true now, on the small page: it is not for sale any more, it costs something
 * else than the $said its button said, or points are missing. Returns when none is, and for a form that is not this session's.
 */
function lodgebook_reason(string $said, ?int $price): void {
	global $session;
	if ($said === '') return;
	if ($price === null) $line = (string)translate_inline("That isn't for sale any more. Nothing was changed.");
	elseif ((string)$price !== $said) $line = resurrection_shop_format('The price is %s now. Nothing was changed.', [resurrection_lodge_points($price)]);
	elseif ($price > lodgebook_points($session['user'])) {
		$short = $price - lodgebook_points($session['user']);
		$line = resurrection_shop_format($short === 1 ? 'You are %s point short. Nothing was changed.' : 'You are %s points short. Nothing was changed.', [number_format($short)]);
	} else return;
	resurrection_shop_refuse((string)translate_inline("JCP's Hunter Lodge", 'lodge'), [$line], empty($session['user']['alive']) ? null : [(string)translate_inline('Return to the lodge'), 'lodge.php']);
}

/** A purchase's press: the token, the purchase, and the lodge's page as it is now under what came of it. $thing is '' for the nights, 'colors' for a name's. */
function lodgebook_press(string $thing): never {
	global $session;
	require_once 'lib/inn_view.php';
	resurrection_require_post();
	resurrection_fight_form_again();
	$fields = $thing === '' ? ['csrf_token', 'action_token'] : ['csrf_token', 'action_token', 'name'];
	$name = $thing === '' ? '' : ($_POST['name'] ?? null);
	if (array_diff(array_keys($_POST), $fields) !== [] || !is_string($name)) lodgebook_refuse(400, "The lodge can't read that request. Nothing was changed.");
	$id = (int)$session['user']['acctid'];
	$scope = match ($thing) { '' => 'lodgebook-nights', 'colors' => 'lodgebook-colors', default => 'lodgebook-name-' . $thing };
	try {
		$settings = lodgebook_settings();
	} catch (DomainException) { lodgebook_refuse(409, 'The lodge sells nothing now. Nothing was changed.'); }
	$prefs = lodgebook_prefs($id);
	$price = lodgebook_press_price($thing, $settings, $prefs);
	// What this session's own form said, read before its token is spent.
	$said = resurrection_inn_own_token($scope) ? resurrection_shop_price_shown($scope) : '';
	$why = static function () use ($said, $price): void { lodgebook_reason($said, $price); };
	// The token holds the name its button said: another one posted with it is refused here.
	resurrection_shop_consume($scope, match ($thing) {
		'' => lodgebook_nights_bound((int)$price, lodgebook_nights($prefs)),
		'colors' => lodgebook_colors_bound($name, (int)$price),
		default => lodgebook_name_bound($thing, $name, (int)$price, $prefs),
	}, $why);
	try {
		if ($price === null) throw new DomainException('Not for sale.');
		if ($thing === '') lodgebook_buy_nights($price);
		elseif ($thing === 'colors') lodgebook_buy_colors($name, $price);
		else {
			// The name is checked again: the word filter's lists may be others by now.
			if (lodgebook_name($name) !== $name) throw new DomainException('Not a name as it is stored.');
			lodgebook_buy_name($thing, $name, $price);
		}
	} catch (InvalidArgumentException $error) {
		lodgebook_refuse(400, $error->getCode() === 8701 ? $error->getMessage() : "The lodge can't read that request. Nothing was changed.");
	} catch (DomainException) {
		try { $settings = lodgebook_settings(); } catch (DomainException) { lodgebook_refuse(409, 'The lodge sells nothing now. Nothing was changed.'); }
		$prefs = lodgebook_prefs($id);
		lodgebook_reason($said, lodgebook_press_price($thing, $settings, $prefs));
		lodgebook_refuse(409, 'Something changed meanwhile. Nothing was bought.');
	} catch (Throwable $error) {
		\Resurrection\Http\FailureLog::record($error);
		lodgebook_refuse(500, 'Nothing was bought. Return to the lodge and try again.');
	}
	lodgebook_lodge_page(static function () use ($thing, $name, $price): void { lodgebook_answer($thing, $name, $price); });
}

/** What the thing a press names costs now, null where it is off the shelf. */
function lodgebook_press_price(string $thing, array $settings, array $prefs): ?int {
	return match ($thing) {
		'' => $settings['nightsprice'] === 0 ? null : $settings['nightsprice'],
		'colors' => lodgebook_color_price($settings, $prefs),
		default => lodgebook_price($thing, $settings, $prefs),
	};
}

/** What a purchase brought, over the lodge's page. */
function lodgebook_answer(string $thing, string $name, int $price): void {
	global $session;
	if ($thing === 'colors') {
		$colored = str_contains($name, '`');
		$headline = (string)translate_inline($colored ? 'Your Name Is in Color Now' : 'Your Name Is Plain Again');
		$words = resurrection_shop_words($colored ? "`!J. C. Petersen`0 uncorks his inks and writes \"%s`0\" in the lodge's book. \"There,\" he says. \"Now they'll see you coming.\""
			: "`!J. C. Petersen`0 turns a page and writes \"%s`0\" in black. \"Suits you,\" he says.", [$name]);
	} elseif ($thing === '') {
		$headline = (string)translate_inline('Ten Nights, Paid');
		$words = resurrection_shop_words("`!J. C. Petersen`0 counts out ten wooden tokens, each burned with the sign of %s`0. \"Show %s`0 one of these,\" he says. \"He owes me.\"",
			[getsetting('innname', LOCATION_INN), getsetting('barkeep', '`tCedrik')]);
	} else {
		// A name bought for a thing the player does not have waits for the next one (maintenance task 87b).
		$headline = resurrection_shop_format((lodgebook_has($thing, $session['user'])
			? ['weapon'=>'Your Weapon Is Now %s', 'armor'=>'Your Armor Is Now %s', 'mount'=>'Your Mount Is Now %s']
			: ['weapon'=>'Your Next Weapon Will Be %s', 'armor'=>'Your Next Armor Will Be %s', 'mount'=>'Your Next Mount Will Be %s'])[$thing], [$name]);
		$words = resurrection_shop_words(['weapon'=>"`!J. C. Petersen`0 looks up from his tome. \"%s,\" he says, and writes it in the lodge's book. \"See that you live up to it.\"",
			'armor'=>"`!J. C. Petersen`0 looks up from his tome. \"%s,\" he says, and writes it in the lodge's book. \"May it always be between you and the teeth.\"",
			'mount'=>"`!J. C. Petersen`0 looks up from his tome. \"%s,\" he says, and writes it in the lodge's book. The hunting dog at his feet lifts an ear."][$thing], [$name]);
	}
	$gains = $price === 0 ? [] : [['', "\u{2212}" . number_format($price), (string)translate_inline($price === 1 ? 'point' : 'points')]];
	resurrection_shop_answer($headline, [$words], $gains);
}

/** The lodge's own page, under $answer where a press has one: its title, its way out, its shelf, its talk and its story. */
function lodgebook_lodge_page(?callable $answer = null): never {
	tlschema('lodge');
	page_header("JCP's Hunter Lodge");
	villagenav();
	tlschema();
	if ($answer !== null) $answer();
	resurrection_lodge_inside(lodgebook_shelf());
	page_footer();
	exit; // As above.
}

// ---------------------------------------------------------------------------------------------------------------------
// The staff's page.
// ---------------------------------------------------------------------------------------------------------------------

/** What a Clear button is bound to: the account, the thing and the name as they were shown. */
function lodgebook_staff_context(int $id, string $thing, string $name): string {
	return hash('sha256', json_encode(['clear', (string)$id, $thing, $name], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The address of the staff's page, and of Clear for one name. */
function lodgebook_staff_url(int $id = 0, string $thing = ''): string {
	return 'runmodule.php?module=lodgebook&op=' . ($id === 0 ? 'names' : 'clear&thing=' . $thing . '&userid=' . $id) . '&admin=true';
}

/**
 * Clear for one name: a POST with the form token and an action token bound to the name shown. It asks first on a page from the
 * server, because the name is not kept and the points do not come back. The preferences, the weapon or the armor that carries
 * the name, the notice and the debug log's line commit together (resurrection_admin_mutation()); a repeated or stale form is refused.
 */
function lodgebook_staff_clear(int $id, string $thing): void {
	require_once 'lib/admin_authority.php';
	require_once 'lib/admin_table.php';
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the Clear button.', 'Lodge Names', 'Use the Clear button.', ['Return to the names', lodgebook_staff_url()]);
	if ($thing === 'colors') {
		lodgebook_staff_clear_colors($id);
		return;
	}
	try {
		resurrection_admin_fields(['confirmed']);
		$account = resurrection_admin_account($id, 'acctid,name');
		if ($account === null) throw new OutOfBoundsException('Account not found.');
		$name = lodgebook_prefs($id)[$thing . 'name'] ?? '';
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the list of names'); }
	$scope = 'lodgebook-clear-' . $thing . '-' . $id;
	resurrection_consume_action($scope, lodgebook_staff_context($id, $thing, $name));
	if ($name === '') resurrection_admin_failure(new DomainException('No name to clear.'), 'the list of names');
	if (!array_key_exists('confirmed', $_POST)) {
		page_header('Lodge Names');
		require_once 'lib/superusernav.php';
		superusernav();
	}
	resurrection_staff_question(lodgebook_staff_url($id, $thing), 'Lodge Names',
		translate_inline(['weapon'=>"Clear this weapon's name?", 'armor'=>"Clear this armor's name?", 'mount'=>"Clear this mount's name?"][$thing]), full_sanitize((string)$account['name']),
		[sprintf_translate($thing === 'mount' ? 'The name "%s" is taken away and is not kept.' : 'The name "%s" is taken away and is not kept. What carries it gets the shop\'s name back.', $name),
			translate_inline('The points paid for it do not come back, and the next name costs the first price.'),
			translate_inline('The player is sent a mail saying so.')],
		translate_inline('Clear the name'), lodgebook_staff_url(), [$scope, lodgebook_staff_context($id, $thing, $name)]);
	try {
		resurrection_admin_mutation(function () use ($id, $thing, $name): void {
			global $session;
			$prefs = lodgebook_prefs($id, true);
			if (($prefs[$thing . 'name'] ?? '') !== $name) throw new DomainException('Name changed.');
			$carried = false;
			if ($thing !== 'mount') {
				$user = resurrection_admin_account($id, 'weapon,weapondmg,armor,armordef');
				if ($user !== null && lodgebook_carries($thing, $user, $prefs)) {
					$shop = $prefs[$thing . 'shop'];
					if ($thing === 'weapon') db_query('UPDATE ' . db_prefix('accounts') . ' SET weapon=? WHERE acctid=?', true, [$shop, $id]);
					else db_query('UPDATE ' . db_prefix('accounts') . ' SET armor=? WHERE acctid=?', true, [$shop, $id]);
					// A moderator clearing their own: the locked session write must carry the same value.
					if ($id === (int)$session['user']['acctid']) $session['user'][$thing] = $shop;
					$carried = true;
				}
				lodgebook_pref_write($id, $thing . 'shop', '');
			}
			lodgebook_pref_write($id, $thing . 'name', '');
			lodgebook_last_named($id, $thing, $prefs);
			// The shop's name is back only where something carried the name (maintenance task 87b).
			$notice = match ($thing) {
				'weapon' => ["The name of your weapon has been cleared", $carried ? "The system administrators have decided that the name you gave your weapon is inappropriate, so it has been taken away, and your weapon has the shop's name again. The points you paid don't come back, and another name costs the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."
					: "The system administrators have decided that the name you gave your weapon is inappropriate, so it has been taken away. The points you paid don't come back, and another name costs the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."],
				'armor' => ["The name of your armor has been cleared", $carried ? "The system administrators have decided that the name you gave your armor is inappropriate, so it has been taken away, and your armor has the shop's name again. The points you paid don't come back, and another name costs the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."
					: "The system administrators have decided that the name you gave your armor is inappropriate, so it has been taken away. The points you paid don't come back, and another name costs the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."],
				default => ["The name of your mount has been cleared", "The system administrators have decided that the name you gave your mount is inappropriate, so it has been taken away. The points you paid don't come back, and another name costs the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."],
			};
			if (!systemmail($id, [$notice[0]], [$notice[1]])) throw new DomainException('Account no longer exists.');
			debuglog($session['user']['name'] . "`0 cleared the lodge name of the $thing, $name", $id);
		}, $id);
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the list of names'); }
}

/** Whether the lodge's list still has a line for an account once $cleared is gone: without one, when a name last changed goes too. */
function lodgebook_last_named(int $id, string $cleared, array $prefs): void {
	$left = array_filter([...array_keys(LODGEBOOK_THINGS), 'color'], static fn (string $other): bool => $other !== $cleared && ($prefs[$other . 'name'] ?? '') !== '');
	if ($left === []) lodgebook_pref_write($id, 'namedat', '');
}

/** Whether an account's name is still the one the lodge wrote, whatever title stands in front of it now. */
function lodgebook_wears(array $user, string $written): bool {
	require_once 'lib/names.php';
	return get_player_basename($user) === $written;
}

/**
 * Clear for a name's colors, asked and done as lodgebook_staff_clear() (maintenance task 87b): the letters and the title
 * stay, the points do not come back and the next colors cost the first price. Where the name is no longer the one the lodge
 * wrote, only the lodge's own record goes.
 */
function lodgebook_staff_clear_colors(int $id): void {
	require_once 'lib/names.php';
	try {
		resurrection_admin_fields(['confirmed']);
		$account = resurrection_admin_account($id, 'acctid,name,title,ctitle');
		if ($account === null) throw new OutOfBoundsException('Account not found.');
		$written = lodgebook_prefs($id)['colorname'] ?? '';
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the list of names'); }
	$scope = 'lodgebook-clear-colors-' . $id;
	resurrection_consume_action($scope, lodgebook_staff_context($id, 'colors', $written));
	if ($written === '') resurrection_admin_failure(new DomainException('No colors to clear.'), 'the list of names');
	if (!array_key_exists('confirmed', $_POST)) {
		page_header('Lodge Names');
		require_once 'lib/superusernav.php';
		superusernav();
	}
	$letters = full_sanitize($written);
	resurrection_staff_question(lodgebook_staff_url($id, 'colors'), 'Lodge Names',
		translate_inline("Clear this name's colors?"), full_sanitize((string)$account['name']),
		[lodgebook_wears($account, $written) ? sprintf_translate('The colors of "%s" are taken away. The letters and the title stay.', $letters)
				: sprintf_translate('The name has been changed since the lodge colored it "%s", and it stays as it is. Only the lodge\'s record of the colors goes.', $letters),
			translate_inline('The points paid for them do not come back, and the next colors cost the first price.'),
			translate_inline('The player is sent a mail saying so.')],
		translate_inline('Clear the colors'), lodgebook_staff_url(), [$scope, lodgebook_staff_context($id, 'colors', $written)]);
	try {
		resurrection_admin_mutation(function () use ($id, $written): void {
			global $session;
			$prefs = lodgebook_prefs($id, true);
			if (($prefs['colorname'] ?? '') !== $written) throw new DomainException('Colors changed.');
			$user = resurrection_admin_account($id, 'name,title,ctitle');
			if ($user === null) throw new DomainException('Account no longer exists.');
			$worn = lodgebook_wears($user, $written);
			if ($worn) {
				$plain = resurrection_colored_name(full_sanitize($written), $user);
				db_query('UPDATE ' . db_prefix('accounts') . ' SET name=? WHERE acctid=?', true, [$plain, $id]);
				// A moderator clearing their own: the locked session write must carry the same value.
				if ($id === (int)$session['user']['acctid']) $session['user']['name'] = $plain;
			}
			lodgebook_pref_write($id, 'colorname', '');
			lodgebook_pref_write($id, 'colorpaid', '');
			lodgebook_last_named($id, 'color', $prefs);
			$notice = ["The colors in your name have been cleared", $worn ? "The system administrators have decided that the colors of your name are inappropriate, so they have been taken away, and your name is plain again. The points you paid don't come back, and other colors cost the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."
				: "The system administrators have decided that the colors you gave your name are inappropriate. Your name has been changed since, so it stays as it is. The points you paid don't come back, and other colors cost the first price.`n`nIf you wish to appeal this decision, you may do so with the petition link."];
			if (!systemmail($id, [$notice[0]], [$notice[1]])) throw new DomainException('Account no longer exists.');
			debuglog($session['user']['name'] . "`0 cleared the lodge colors of the name, $written", $id);
		}, $id);
	} catch (Throwable $error) { resurrection_admin_failure($error, 'the list of names'); }
	lodgebook_forget_lists($id);
}

/** The staff's Lodge Names (SU_EDIT_COMMENTS): the players who have colored or named something, the latest first, a hundred at most, and Clear at each. */
function lodgebook_staff_page(string $op): void {
	global $session, $playermount;
	check_su_access(SU_EDIT_COMMENTS);
	require_once 'lib/admin_authority.php';
	if ($op === 'clear') {
		try {
			$id = \Resurrection\Http\Input::integer($_GET, 'userid', 0, 1);
			$thing = \Resurrection\Http\Input::choice($_GET, 'thing', ['colors', ...array_keys(LODGEBOOK_THINGS)], '');
			if ($id < 1 || $id > RESURRECTION_ADMIN_MAX_ID) throw new InvalidArgumentException('Invalid account.');
		} catch (InvalidArgumentException $error) {
			resurrection_refuse_page(400, 'Invalid request for a name.', 'Lodge Names', 'Invalid request for a name.', ['Return to the names', lodgebook_staff_url()]);
		}
		lodgebook_staff_clear($id, $thing);
	}
	page_header('Lodge Names');
	require_once 'lib/superusernav.php';
	superusernav();
	addnav("Moderation");
	addnav("Refresh", lodgebook_staff_url());
	$rows = db_query('SELECT a.acctid,a.name FROM ' . db_prefix('accounts') . ' AS a LEFT JOIN ' . db_prefix('module_userprefs') . ' AS t ON t.userid=a.acctid AND t.modulename=? AND t.setting=? '
		. 'WHERE EXISTS (SELECT 1 FROM ' . db_prefix('module_userprefs') . ' AS n WHERE n.userid=a.acctid AND n.modulename=? AND n.value<>? AND n.setting IN (?,?,?,?)) '
		. 'ORDER BY COALESCE(t.value,?) DESC, a.acctid DESC LIMIT 100', true, ['lodgebook', 'namedat', 'lodgebook', '', 'colorname', 'weaponname', 'armorname', 'mountname', '']);
	rawoutput("<h3 class='rz-bios-heading'>" . resurrection_plain_text((string)translate_inline('Names players have given, latest first')) . "</h3>");
	if ($rows === []) {
		rawoutput("<p class='rz-empty'>" . resurrection_plain_text((string)translate_inline('No player has named a weapon, an armor or a mount.')) . "</p>");
		page_footer();
	}
	$labels = ['colors'=>translate_inline('Name colors'), 'weapon'=>translate_inline('Weapon'), 'armor'=>translate_inline('Armor'), 'mount'=>translate_inline('Mount')];
	$aria = ['colors'=>"Clear the name's colors", 'weapon'=>"Clear the weapon's name", 'armor'=>"Clear the armor's name", 'mount'=>"Clear the mount's name"];
	rawoutput("<ul class='rz-bios'>");
	foreach ($rows as $row) {
		$id = (int)$row['acctid'];
		$prefs = lodgebook_prefs($id);
		rawoutput("<li>");
		output_notl("`&%s`0", $row['name']);
		rawoutput("<ul class='rz-lodge-names'>");
		foreach ($labels as $thing => $label) {
			$name = $prefs[($thing === 'colors' ? 'color' : $thing) . 'name'] ?? '';
			if ($name === '') continue;
			$url = lodgebook_staff_url($id, $thing);
			addnav('', $url);
			rawoutput("<li><form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'" . resurrection_presentation('inline-form') . ">"
				. resurrection_action_fields('lodgebook-clear-' . $thing . '-' . $id, lodgebook_staff_context($id, $thing, $name))
				. "<button type='submit' class='button' aria-label='" . htmlspecialchars((string)translate_inline($aria[$thing]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>"
				. resurrection_plain_text((string)translate_inline('Clear')) . "</button></form> ");
			// A name's colors are shown as they are; the three names, which have none, in yellow.
			output_notl($thing === 'colors' ? "%s: %s`0" : "%s: `^%s`0", $label, $name);
			rawoutput("</li>");
		}
		rawoutput("</ul></li>");
	}
	rawoutput("</ul>");
	page_footer();
}

// ---------------------------------------------------------------------------------------------------------------------
// The module's pages.
// ---------------------------------------------------------------------------------------------------------------------

function lodgebook_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	require_once 'lib/lodge_view.php';
	require_once 'lib/commentary.php';
	$op = (string)httpget('op');
	if ($op === 'names' || $op === 'clear') {
		lodgebook_staff_page($op);
		return;
	}
	checkday();
	$entry = (int)$session['user']['donation'] > 0 || ($session['user']['superuser'] & SU_EDIT_COMMENTS);
	try {
		$thing = \Resurrection\Http\Input::choice($_GET, 'thing', ['', 'colors', ...array_keys(LODGEBOOK_THINGS)], '');
		if (!in_array($op, ['name', 'colors', 'buy', 'nights'], true) || ($thing === '') !== in_array($op, ['colors', 'nights'], true)
			|| ($thing === 'colors' && $op !== 'buy') || !$entry) throw new InvalidArgumentException('No such page.');
	} catch (InvalidArgumentException) { lodgebook_refuse(400, 'There is no such page in the lodge. Nothing was changed.'); }
	if (!is_module_active('lodgebook')) lodgebook_refuse(409, 'The lodge sells nothing now. Nothing was changed.');
	if ($op !== 'name' && $op !== 'colors') {
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') lodgebook_press($thing);
		// A purchase's address opened as a link shows the lodge, and buys nothing.
		lodgebook_lodge_page();
	}
	try {
		$settings = lodgebook_settings();
	} catch (DomainException) { lodgebook_refuse(409, 'The lodge sells nothing now. Nothing was changed.'); }
	$prefs = lodgebook_prefs((int)$session['user']['acctid']);
	$price = $op === 'colors' ? lodgebook_color_price($settings, $prefs) : lodgebook_price($thing, $settings, $prefs);
	if ($price === null) lodgebook_refuse(409, "That isn't for sale any more. Nothing was changed.");
	if ($op === 'colors') lodgebook_colors_page($price, $prefs);
	lodgebook_name_page($thing, $price, $prefs);
}
?>
