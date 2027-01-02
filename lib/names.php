<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
require_once("lib/dbwrapper.php");

function get_player_title($old=false) {
	global $session;
	$title = "";
	if ($old === false) {
		$title = $session['user']['title'];
		if ($session['user']['ctitle']) $title = $session['user']['ctitle'];
	} else {
		$title = $old['title'];
		if ($old['ctitle']) $title = $old['ctitle'];
	}
	return $title;
}

function get_player_basename($old=false) {
	global $session;
	$name = "";
	$title = get_player_title($old);
	if ($old===false) {
		$name = $session['user']['name'];
	} else {
		$name = $old['name'];
	}
	if ($title) {
		$x = strpos($name, $title);
		if ($x !== false)
			$name = trim(substr($name,$x+strlen($title)));
	}

	return str_replace("`0", "", $name);
}

function change_player_name($newname, $old=false) {
	if ($newname == "")
		$newname = get_player_basename($old);

	$newname = str_replace("`0", "", $newname);

	$title = get_player_title($old);
	if ($title) {
		$x = strpos($newname, $title);
		if ($x === 0)
			$newname = trim(substr($newname, $x+strlen($title)));
		$newname =  $title . " " . $newname . "`0";
	}
	return $newname;
}

/**
 * Whether a name and title fit accounts.name and accounts.title, measured in characters as the user editor and the
 * title editor's rebuild measure them (the column sizes are read from the schema: 60 and 25 in a fresh install).
 */
function resurrection_name_fits(string $name, string $title): bool {
	static $limits = null;
	if ($limits === null) {
		$limits = ['name'=>60, 'title'=>25];
		$rows = db_query('SELECT COLUMN_NAME AS col, CHARACTER_MAXIMUM_LENGTH AS length FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME IN (?,?)',
			true, [db_prefix('accounts'), 'name', 'title']);
		foreach ($rows as $row) $limits[strtolower((string)$row['col'])] = (int)$row['length'];
	}
	return mb_strlen($name, 'UTF-8') <= $limits['name'] && mb_strlen($title, 'UTF-8') <= $limits['title'];
}

function change_player_ctitle($nctitle,$old=false) {
	global $session;
	if ($nctitle == "") {
		if ($old == false) {
			$nctitle = $session['user']['title'];
		} else {
			$nctitle = $old['title'];
		}
	}
	$newname = get_player_basename($old) . "`0";
	if ($nctitle) {
		$newname = $nctitle." ".$newname;
	}
	return $newname;
}

function change_player_title($ntitle, $old=false) {
	global $session;
	if ($old===false) {
		$ctitle = $session['user']['ctitle'];
	} else {
		$ctitle = $old['ctitle'];
	}

	$newname = get_player_basename($old) . "`0";
	if ($ctitle == "") {
		if ($ntitle != "") {
			$newname = $ntitle." ".$newname;
		}
	} else {
		$newname = $ctitle." ".$newname;
	}
	return $newname;
}

/**
 * accounts.name for a name written whole, its marks with it, for the player whose row $old is (the signed-in player without
 * one): the title they show, a space, the name and `0, or with no title the name and `0 (maintenance task 87b, the colors
 * The Lodge's Book sells). Unlike change_player_name(), a title the name's own letters begin with stays in them: a "Page"
 * named "Pageant" keeps all seven.
 *
 * @param array<string, mixed>|null $old
 */
function resurrection_colored_name(string $name, ?array $old=null): string {
	$title = (string)get_player_title($old ?? false);
	return ($title === '' ? '' : $title . ' ') . $name . '`0';
}

/**
 * A text without its color marks, as appoencode() draws it: a doubled mark is one that shows, and so does a mark before a letter that is no code's.
 */
function resurrection_name_plain(string $text): string {
	return trim((string)preg_replace('/`(?:(`)|[0-7~!@#$%^&)eEgGjJkKlLmMpPqQRTtVvxXyYbich])/', '$1', $text));
}

/**
 * A player's name as the game shows it, without the title and the colors (maintenance task 100: what "@Rowan" calls them by, lib/post_names.php). The title is the
 * one they show, and it is taken off the front of accounts.name alone, where a space and a name follow it. get_player_basename() looks for it anywhere, so that of
 * the "Page" named "Pageant", whose title was left out of the name, it gives "ant".
 *
 * @param array<string, mixed> $account its name, title and ctitle
 */
function resurrection_shown_name(array $account): string {
	$name = resurrection_name_plain((string)($account['name'] ?? ''));
	$title = resurrection_name_plain((string)get_player_title(['title' => (string)($account['title'] ?? ''), 'ctitle' => (string)($account['ctitle'] ?? '')]));
	if ($title === '' || !str_starts_with($name, $title)) return $name;
	$rest = substr($name, strlen($title));
	return preg_match('/\A\s+\S/u', $rest) === 1 ? trim($rest) : $name;
}

?>
