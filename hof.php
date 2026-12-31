<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// New Hall of Fame features by anpera
// http://www.anpera.net/forum/viewforum.php?f=27

require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/player_row.php");

tlschema("hof");

$superusermask = SU_HIDE_FROM_LEADERBOARD;
$standardwhere = "(locked=0 AND (superuser & $superusermask) = 0)";

page_header("Hall of Fame");
checkday();

villagenav();
$playersperpage = 50;

// Request values are checked here and the page's rows are read with a bound LIMIT; 1.1.2 put the op and subop into
// navigation links unchecked and gave a database error for a negative page.
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'kills', 'money', 'gems', 'charm', 'tough', 'resurrects', 'days'], '');
	$subop = \Resurrection\Http\Input::choice($_GET, 'subop', ['', 'most', 'least'], '');
	$page = \Resurrection\Http\Input::integer($_GET, 'page', 0, 0);
} catch (InvalidArgumentException $error) {
	// In the game's frame with the way back to the Hall of Fame (Phase 6 task 27, no dead ends).
	resurrection_refuse_page(400, 'Invalid Hall of Fame request.', 'Hall of Fame', 'Invalid Hall of Fame request.', ['Return to the Hall of Fame', 'hof.php']);
}
if ($op == "") $op = "kills";
if ($subop == "") $subop = "most";

$sql = "SELECT count(acctid) AS c FROM " . db_prefix("accounts") . " WHERE $standardwhere";
$extra = "";
if ($op == "kills") {
	$extra = " AND dragonkills > 0";
} elseif ($op == "days") {
	$extra = " AND dragonkills > 0 AND bestdragonage > 0";
}
$result = db_query($sql.$extra);
$row = db_fetch_assoc($result);
$totalplayers = (int)$row['c'];

// A page after the last one is the last one.
$page = min(max(1, $page), max(1, (int)ceil($totalplayers / $playersperpage)));
$pageoffset = ($page-1)*$playersperpage;
$from = $pageoffset+1;
$limit = "?,?";
$limitparams = array($pageoffset, $playersperpage);

/** The seven rankings by the names their links had (maintenance task 57: one list to pick from, in place of nine links). */
$rankings = array("kills"=>"Dragon Kills", "money"=>"Gold", "gems"=>"Gems", "charm"=>"Charm", "tough"=>"Toughness", "resurrects"=>"Resurrections", "days"=>"Dragon Kill Speed");

/** A number's place in words, "7th", its four endings translated. */
function resurrection_hof_place(int $place): string {
	$ways = translate_inline(array("%sth", "%sst", "%snd", "%srd"));
	$end = in_array($place % 100, array(11, 12, 13), true) ? 0 : $place % 10;
	return (string)\Resurrection\Compatibility\LegacySprintf::format($ways[$end] ?? $ways[0], array(number_format($place)));
}

// The best first, or the worst; the fewest days are the best.
$order = ($subop == "least") === ($op == "days") ? "DESC" : "ASC";

// What each ranking orders by. Its list and the player's own place in it go by the same order, so that they agree.
$by = array("kills"=>"dragonkills", "gems"=>"gems", "charm"=>"charm", "tough"=>"maxhitpoints", "resurrects"=>"resurrections", "days"=>"bestdragonage");
$foot = false;
$none = "No players found.";
// Every row has the portrait and the page it leads to; the numbers are read only for a ranking that shows them.
$columns = "acctid, name, race";
if ($op=="money"){
	$columns .= ", (CAST(gold as signed)+goldinbank+round((((rand()*10)-5)/100)*(CAST(gold as signed)+goldinbank))) AS worth";
	$adverb = "richest";
	if ($subop == "least") $adverb = "poorest";
	$title = "The $adverb warriors in the land";
	$foot = "(Gold Amount is accurate to +/- 5%)";
} elseif ($op == "gems") {
	$columns .= ", level";
	if ($subop == "least") $adverb = "least";
	else $adverb = "most";
	$title = "The warriors with the $adverb gems in the land";
} elseif ($op=="charm"){
	$columns .= ", sex";
	$adverb = "most beautiful";
	if ($subop == "least") $adverb = "ugliest";
	$title = "The $adverb warriors in the land.";
} elseif ($op=="tough"){
	$columns .= ", level";
	$adverb = "toughest";
	if ($subop == "least") $adverb = "wimpiest";
	$title = "The $adverb warriors in the land";
} elseif ($op=="resurrects"){
	$columns .= ", level";
	$adverb = "most suicidal";
	if ($subop == "least") $adverb = "least suicidal";
	$title = "The $adverb warriors in the land";
} elseif ($op=="days") {
	$columns .= ", bestdragonage";
	$adverb = "fastest";
	if ($subop == "least") $adverb = "slowest";
	$title = "Heroes with the $adverb dragon kills in the land";
	$none = "There are no heroes in the land.";
} else {
	$columns .= ", dragonkills, level, dragonage, bestdragonage";
	$adverb = "most";
	if ($subop == "least") $adverb = "least";
	$title = "Heroes with the $adverb dragon kills in the land";
	$none = "There are no heroes in the land.";
}
$first = $by[$op] ?? "worth";
$ranked = db_query("SELECT $columns FROM " . db_prefix("accounts") . " WHERE $standardwhere$extra ORDER BY $first $order, level $order, experience $order, acctid $order LIMIT $limit", true, $limitparams);

// The ranking to show: a form with GET, whose addresses are the ones its links had, each of them allowed.
$options = "";
foreach ($rankings as $which => $words) {
	addnav("", "hof.php?op=$which&subop=$subop&page=1");
	$options .= "<option value='$which'".($which === $op ? " selected" : "").">".resurrection_plain_text(translate_inline($words))."</option>";
}
rawoutput("<form action='hof.php' method='GET' class='rz-find'><div class='rz-field'><label for='rz-hof-by'>".resurrection_plain_text(translate_inline("Ranked by"))."</label><select name='op' id='rz-hof-by'>$options</select></div>"
	."<input type='hidden' name='subop' value='$subop'><input type='hidden' name='page' value='1'><button type='submit' class='button'>".resurrection_plain_text(translate_inline("Show"))."</button></form>");
rawoutput("<p class='rz-lead rz-fame-line'>".resurrection_plain_text(translate_inline($title))."</p>");

$rows = array();
$mine = 0;
$i = $from;
// A name leads to that player's page, whose way back is this page of this ranking (resurrection_bio_return()).
$ret = urlencode("hof.php?op=$op&subop=$subop&page=$page");
$unknown = translate_inline("Unknown");
while ($row = db_fetch_assoc($ranked)) {
	if (resurrection_player_is_me((int)$row['acctid'])) $mine = $i;
	switch ($op) {
	case "money":
		$line = array(number_format((float)$row['worth'])." ".translate_inline("gold"));
		break;
	case "charm":
		$line = array(translate_inline($row['sex'] ? "Female" : "Male"), resurrection_player_race($row['race']));
		break;
	case "resurrects":
		$line = array(resurrection_player_level($row['level']));
		break;
	case "days":
		$line = array(translate_inline("Best Days").": ".($row['bestdragonage'] ?: $unknown));
		break;
	case "gems":
	case "tough":
		$line = array(resurrection_player_level($row['level'], $row['race']));
		break;
	default:
		$line = array($row['dragonkills'] == 1 ? translate_inline("1 dragon kill") : sprintf_translate("%s dragon kills", number_format((int)$row['dragonkills'])),
			resurrection_player_level($row['level']), translate_inline("Days").": ".($row['dragonage'] ?: $unknown), translate_inline("Best Days").": ".($row['bestdragonage'] ?: $unknown));
	}
	$rows[] = resurrection_player_row(array('acctid'=>$row['acctid'], 'name'=>$row['name'], 'race'=>$row['race'], 'line'=>$line, 'rank'=>$i,
		'link'=>"bio.php?char=".$row['acctid']."&ret=$ret"));
	$i++;
}

// The player's own place: the number the list gives them, on this page or another. None for one who is not in it.
$listed = db_query("SELECT gold, goldinbank FROM ".db_prefix("accounts")." WHERE acctid=? AND $standardwhere$extra", true, array((int)$session['user']['acctid']));
if ($mine === 0 && $listed !== array()) {
	$before = $order === "DESC" ? ">" : "<";
	if ($op=="money") {
		// The others' gold is as near here as in the list, so that nobody's can be worked out from a place.
		$worth = "(goldinbank+CAST(gold as signed)+round((((rand()*10)-5)/100)*(goldinbank+CAST(gold as signed))))";
		$ahead = db_query("SELECT count(acctid) AS c FROM ".db_prefix("accounts")." WHERE $standardwhere AND acctid<>? AND $worth $before ?", true,
			array((int)$session['user']['acctid'], (int)$listed[0]['gold'] + (int)$listed[0]['goldinbank']));
	} else {
		$ahead = db_query("SELECT count(acctid) AS c FROM ".db_prefix("accounts")." WHERE $standardwhere$extra AND ($first, level, experience, acctid) $before (SELECT $first, level, experience, acctid FROM ".db_prefix("accounts")." WHERE acctid=?)", true,
			array((int)$session['user']['acctid']));
	}
	$mine = (int)$ahead[0]['c'] + 1;
}
if ($listed !== array()) {
	$said = sprintf_translate($op=="money" ? "You're around `b%s of %s`b." : "You're `b%s of %s`b.", resurrection_hof_place($mine), number_format($totalplayers));
	rawoutput("<p class='rz-lead rz-fame-mine'>".resurrection_appoencode_closed($said)."</p>");
}
resurrection_translator_loose();
rawoutput($rows === array() ? "<p class='rz-people-note'>".resurrection_plain_text(translate_inline($none))."</p>" : resurrection_player_rows($rows, $from));
if ($foot !== false) rawoutput("<p class='rz-people-note'>".resurrection_plain_text(translate_inline($foot))."</p>");
$links = array();
if ($page > 1) $links[] = array("hof.php?op=$op&subop=$subop&page=".($page-1), sprintf_translate("Previous %s", $playersperpage));
if ($page * $playersperpage < $totalplayers) $links[] = array("hof.php?op=$op&subop=$subop&page=".($page+1), sprintf_translate("Next %s", $playersperpage));
// The same page of the other end's list, as "Best" and "Worst" led there.
$links[] = $subop == "least" ? array("hof.php?op=$op&subop=most&page=$page", translate_inline("From the Top")) : array("hof.php?op=$op&subop=least&page=$page", translate_inline("From the Bottom"));
resurrection_translator_loose();
rawoutput(resurrection_player_links($links));
page_footer();
?>