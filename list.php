<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/player_row.php");

tlschema("list");

page_header("List Warriors");
$loggedin = !empty($session['user']['loggedin']);
if ($loggedin) {
	checkday();
	if ($session['user']['alive']) {
		villagenav();
	} else {
		// The dead come here from the Shades (maintenance task 62).
		addnav("S?Return to the Shades", "shades.php");
	}
}else{
	// A visitor's one way out (maintenance task 57): beside the title, or in the menu of an older template.
	addnav("Login Screen","index.php");
	resurrection_way_out("index.php","Login Screen");
}
// A clan's player, one who has only applied among them, as before.
$clanid = $loggedin ? (int)$session['user']['clanid'] : 0;

$playersperpage=50;

$sql = "SELECT count(acctid) AS c FROM " . db_prefix("accounts") . " WHERE locked=0";
$result = db_query($sql);
$row = db_fetch_assoc($result);
$totalplayers = (int)$row['c'];
$pages = max(1, (int)ceil($totalplayers / $playersperpage));

// Request values are checked here and every query below is bound; 1.1.2 pasted the search into SQL with addslashes().
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'search', 'clan'], '');
	$page = isset($_GET['page']) ? \Resurrection\Http\Input::integer($_GET, 'page', 0, 0) : "";
	$n = $op == "search" ? \Resurrection\Http\Input::string($_POST, 'name') : '';
	if (!mb_check_encoding($n, 'UTF-8') || strlen($n) > 255) throw new InvalidArgumentException('Invalid name.');
} catch (InvalidArgumentException $error) {
	// In the game's frame with the way back to the list (Phase 6 task 27, no dead ends).
	resurrection_refuse_page(400, 'Invalid list request.', 'List Warriors', 'Invalid list request.', ['Return to the list', 'list.php']);
}

// Order the list by level, dragonkills, name so that the ordering is total!
// Without this, some users would show up on multiple pages and some users
// wouldn't show up
// The online and clan lists select hitpoints too: 1.1.2 left it out of both but read it for the Alive column, a notice
// under PHP 5 and a 500 now. With it, a dead player online is unconscious or in the Shades, as on the full list.
$select = "SELECT acctid,name,login,alive,hitpoints,location,race,level,laston,loggedin FROM " . db_prefix("accounts") . " WHERE locked=0";
$order = "ORDER BY level DESC, dragonkills DESC, login ASC";
$online = "AND loggedin=1 AND laston>'".date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))."'";

// The views (maintenance task 57, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The warriors"). Who is online is
// read on each of them, so that a view's number is the number of its rows.
$players = db_query_cached("$select $online $order","list.php-warsonline");
$views = array("list.php" => sprintf_translate("Online Now (%s)", number_format(count($players))));
$current = "list.php";
$note = "";
$links = array();
if ($clanid > 0) {
	$clan = db_query("$select $online AND clanid=? $order", true, array($clanid));
	$views["list.php?op=clan"] = sprintf_translate("My Clan (%s)", number_format(count($clan)));
}
$views["list.php?page=1"] = sprintf_translate("Everyone (%s)", number_format($totalplayers));
$empty = translate_inline("Nobody is online right now.");
if ($op=="search"){
	// 1.1.2's pattern, one wildcard between characters; split by character, not byte, so the pattern stays UTF-8.
	$search="%";
	foreach (mb_str_split($n, 1, 'UTF-8') as $character){
		$search .= str_replace("\\", "\\\\", $character)."%";
	}
	$players = db_query("$select AND name LIKE ? $order", true, array($search));
	$current = "";
	$empty = translate_inline("Nobody has a name like that.");
}elseif ($op=="clan" && $clanid>0){
	$players = $clan;
	$current = "list.php?op=clan";
	$note = translate_inline("The members of your clan who are online now.");
	$empty = translate_inline("Nobody in your clan is online right now.");
	if ($session['user']['alive']) $links[] = array("clan.php", translate_inline("Clan Hall"));
}elseif ($op=="" && $page!==""){
	$page = min(max(1, $page), $pages);
	$players = db_query("$select $order LIMIT ?,?", true, array(($page-1)*$playersperpage, $playersperpage));
	$current = "list.php?page=1";
	if ($page > 1) $links[] = array("list.php?page=".($page-1), sprintf_translate("Previous %s", $playersperpage));
	if ($pages > 1) $links[] = array(null, sprintf_translate("Page %s of %s", $page, number_format($pages)));
	if ($page < $pages) $links[] = array("list.php?page=".($page+1), sprintf_translate("Next %s", $playersperpage));
}
resurrection_translator_loose();

if ($loggedin){
	// 1.1.2's words, whose colon stood before the box; the label stands over it now.
	$search = rtrim(translate_inline("Search by name: "), ": ");
	$search2 = translate_inline("Search");
	// Phase 6 task 8 (S5): the search text is the input's label. What was searched for stays in the box.
	rawoutput("<form action='list.php?op=search' method='POST' class='rz-find'><div class='rz-field'><label for='rz-list-name'>".resurrection_plain_text($search)."</label><input name='name' id='rz-list-name' value='".htmlspecialchars($n, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'></div><input type='submit' class='button' value='".resurrection_plain_text($search2)."'></form>");
	addnav("","list.php?op=search");
	// The Clan Hall is a link under My Clan; the page allows it wherever it did.
	if ($clanid>0 && $session['user']['alive']) addnav("","clan.php");
}
$html = "";
foreach ($views as $link=>$words) {
	addnav("",$link);
	$html .= "<a href='".htmlspecialchars($link, ENT_QUOTES, 'UTF-8')."'".($link === $current ? " aria-current='page'" : "").">".resurrection_plain_text($words)."</a>";
}
rawoutput("<nav class='rz-views' aria-label='".resurrection_plain_text(translate_inline("Which warriors"))."'>$html</nav>");

$max = db_num_rows($players);
if ($max>getsetting("maxlistsize", 100)) {
	output("`\$Too many names match that search.  Showing only the first %s.`0`n", getsetting("maxlistsize", 100));
	$max = getsetting("maxlistsize", 100);
}
if ($note !== "") rawoutput("<p class='rz-people-note'>".resurrection_plain_text($note)."</p>");

$rows = array();
foreach (array_slice($players, 0, (int)$max) as $row) {
	if ($row['alive'] == true) {
		$where = $row['location'];
	} else if ($row['hitpoints'] > 0) {
		$where = translate_inline("unconscious");
	} else {
		$where = translate_inline("in the Shades");
	}
	$line = array(resurrection_player_level($row['level'], $row['race']), (string)$where);
	// Everyone, and whom a search found: online now, or when they were last on.
	if ($op=="search" || $current=="list.php?page=1") {
		$there = date("U") - strtotime($row['laston']) < getsetting("LOGINTIMEOUT",900) && $row['loggedin'];
		$line[] = $there ? translate_inline("online now") : sprintf_translate("last on: %s", relativedate($row['laston']));
	}
	$rows[] = resurrection_player_row(array('acctid'=>$row['acctid'], 'name'=>$row['name'], 'race'=>$row['race'], 'line'=>$line,
		'dead'=>!$row['alive'] && $row['hitpoints'] <= 0, 'link'=>$loggedin ? resurrection_page_address((int)$row['acctid']) : null,
		'do'=>$loggedin ? resurrection_player_mail((string)$row['login'], (string)$row['name']) : ''));
}
resurrection_translator_loose();
rawoutput($rows === array() ? "<p class='rz-people-note'>".resurrection_plain_text($empty)."</p>" : resurrection_player_rows($rows));
rawoutput(resurrection_player_links($links));
page_footer();
?>