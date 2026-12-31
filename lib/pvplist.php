<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

//put these outside the function since they're used by scripts outside of
//this function.
$pvptime = getsetting("pvptimeout",600);
$pvptimeout = date("Y-m-d H:i:s",strtotime("-$pvptime seconds"));

/**
 * One of the game's lines about a player fight, in a block of its own and in the page's text color: the color it begins with
 * goes, a number and a name keep theirs (maintenance task 57). $said and $values are as output() takes them.
 *
 * @param string|array<array-key, mixed> $said
 * @param list<mixed> $values
 */
function resurrection_pvp_words(string|array $said, array $values = [], string $class = 'rz-people-note'): void {
	require_once __DIR__ . '/village_map.php';
	$color = '';
	$words = resurrection_village_words($said, $values, $color);
	if ($words['words'] !== '') rawoutput('<p class="' . $class . '">' . $words['button'] . resurrection_nav_label(holidayize($words['words'], 'output')) . '</p>');
}

/** pvpwarning()'s warning for a new player, the same words without the two colors they begin with (maintenance task 57). What its hook prints stays as it is. */
function resurrection_pvp_warning(): void {
	require_once __DIR__ . '/village_map.php';
	require_once __DIR__ . '/pvpwarning.php';
	$heard = resurrection_village_heard(static function (): void { pvpwarning(); });
	$heard = (string)preg_replace("#\\A<span class='colLtRed'>([^<]*)</span><span class='colLtYellow'>([^<]*)#", '<span>$1</span><span>$2', $heard);
	if ($heard !== '') rawoutput('<div class="rz-people-note">' . $heard . '</div>');
}

/**
 * The players who can be attacked here, a row each (Maintenance task 57, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md,
 * "The player fight's list"; until then a table whose Attack was a link to a page with the button). The parameters are 1.1.2's:
 * where they sleep, and the address and the query of what attacks them. The game's own address is a form in the row that starts
 * the fight; a module's own page is a link, as it always was.
 */
function pvplist($location=false,$link=false,$extra=false,$sql=false){
	global $session,$pvptime,$pvptimeout;

	if ($location===false)
		$location = $session['user']['location'];
	if ($link===false) {
		$link = basename($_SERVER['SCRIPT_NAME']);
	}
	if ($extra === false) {
		$extra = "?act=attack";
	}

	$days = getsetting("pvpimmunity", 5);
	$exp = getsetting("pvpminexp", 1500);

	if ($sql === false) {
		$lev1 = $session['user']['level']-1;
		$lev2 = $session['user']['level']+2;
		$last = date("Y-m-d H:i:s",
				strtotime("-".getsetting("LOGINTIMEOUT", 900)." sec"));
		$id = $session['user']['acctid'];

		// Bound: 1.1.2 pasted these in, the location (stored text, such as the inn's name) with addslashes().
		$sql = "SELECT acctid, name, alive, location, sex, level, laston, " .
			"loggedin, login, pvpflag, clanshort, clanrank, dragonkills, " .
			db_prefix("accounts") . ".clanid, race FROM " .
			db_prefix("accounts") . " LEFT JOIN " .
			db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") . ".clanid WHERE (locked=0) " .
			"AND (slaydragon=0) AND " .
			"(age>? OR dragonkills>0 OR pk>0 OR experience>?) " .
			"AND (level>=? AND level<=?) AND (alive=1) " .
			"AND (laston<? OR loggedin=0) AND (acctid<>?) " .
			"ORDER BY location=? DESC, location, level DESC, " .
			"experience DESC, dragonkills DESC";
		$parameters = [(int)$days, (int)$exp, (int)$lev1, (int)$lev2, $last, (int)$id, (string)$location];
	}
	$result = db_query($sql, true, $parameters ?? []);

	$pvp = array();
	while($row = db_fetch_assoc($result)) {
		$pvp[] = $row;
	}

	$pvp = modulehook("pvpmodifytargets", $pvp);

	tlschema("pvp");
	require_once __DIR__ . '/player_row.php';
	require_once __DIR__ . '/pvp_combat.php';
	$loc_counts = array();
	$num = count($pvp);
	$here = array();
	foreach ($pvp as $row) {
		if (isset($row['invalid']) && $row['invalid']) continue;
		if (!isset($loc_counts[$row['location']]))
			$loc_counts[$row['location']] = 0;
		$loc_counts[$row['location']]++;
		if ($row['location'] == $location) $here[] = $row;
	}

	rawoutput('<div class="rz-slay">');
	// Without a player fight left nobody can be attacked, and 1.1.2's own line says so.
	$fights = $session['user']['playerfights'] > 0;
	if (!$fights) resurrection_pvp_words("`4Judging by how tired you are, you think you had best not engage in battle against other players right now.");
	$names = array();
	foreach ($here as $row) if ($fights && $row['pvpflag'] <= $pvptimeout) $names[(int)$row['acctid']] = full_sanitize((string)$row['name']);
	$own = $link === 'pvp.php' && ($extra === '?act=attack' || $extra === '?act=attack&inn=1');
	$attack = $own ? resurrection_pvp_attack_buttons($names, "$link$extra&name=", $extra === '?act=attack' ? '' : '1') : array();
	$rows = array();
	foreach ($here as $row) {
		$id = (int)$row['acctid'];
		if ($row['pvpflag'] > $pvptimeout) {
			$do = '<span class="rz-who-word">' . resurrection_plain_text(translate_inline("`i(Attacked too recently)`i")) . '</span>';
		} elseif (!$own && isset($names[$id])) {
			addnav("", "$link$extra&name=$id");
			$do = '<a class="button" href="' . htmlspecialchars("$link$extra&name=$id", ENT_QUOTES, 'UTF-8') . '">' . resurrection_plain_text(translate_inline("Attack")) . '</a>';
		} else $do = $attack[$id] ?? '';
		$rows[] = resurrection_player_row(array('acctid'=>$id, 'name'=>$row['name'], 'race'=>$row['race'] ?? '',
			'line'=>array(resurrection_player_level($row['level'], $row['race'] ?? false), sprintf_translate("asleep in %s", $row['location'])),
			'link'=>"bio.php?char=".$id."&ret=".urlencode($_SERVER['REQUEST_URI']), 'do'=>$do,
			'clanshort'=>$row['clanshort'] ?? '', 'clanrank'=>$row['clanrank'] ?? 0));
	}
	resurrection_translator_loose();
	if ($rows === array()) resurrection_pvp_words("`iThere are no available targets.`i");
	rawoutput(resurrection_player_rows($rows));

	if ($num != 0 && (!isset($loc_counts[$location]) ||
				$loc_counts[$location] != $num)) {
		resurrection_pvp_words("`n`n`&As you listen to different people around you talking, you glean the following additional information:`n");
		foreach ($loc_counts as $loc=>$count) {
			if ($loc == $location) continue;
			$args = modulehook("pvpcount", array('count'=>$count,'loc'=>$loc));
			if (isset($args['handled']) && $args['handled']) continue;
			resurrection_pvp_words($count == 1 ? "`&There is `^%s`& person sleeping in %s whom you might find interesting.`0`n"
				: "`&There are `^%s`& people sleeping in %s whom you might find interesting.`0`n", array($count, $loc));
		}
	}
	rawoutput('</div>');
	tlschema();
}
?>
