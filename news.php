<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/news_line.php");
require_once("lib/player_row.php");

tlschema("news");

modulehook("news-intercept",array());

if ((int)getsetting("expirecontent",180)>0){
	$sql = "DELETE FROM " . db_prefix("news") . " WHERE newsdate<'".date("Y-m-d H:i:s",strtotime("-".getsetting("expirecontent",180)." days"))."'";
	//echo $sql;
	db_query($sql);
}

if ($session['user']['loggedin']) checkday();
$newsperpage=50;
$loggedin = !empty($session['user']['loggedin']);
$dead = $loggedin && !$session['user']['alive'];
$moderator = (bool)($session['user']['superuser'] & SU_EDIT_COMMENTS);

// The day (Maintenance task 71): as many days back as `offset` says, from today to the oldest day with a stored line. Past
// either end it is the day at that end, and one that is no number is today.
$today = new DateTimeImmutable(date("Y-m-d"), new DateTimeZone("UTC"));
$row = db_query("SELECT MIN(newsdate) AS oldest FROM " . db_prefix("news"))[0] ?? array();
$oldest = is_string($row['oldest'] ?? null) ? new DateTimeImmutable($row['oldest'], new DateTimeZone("UTC")) : $today;
$farthest = $oldest < $today ? (int)$oldest->diff($today)->days : 0;
$offset = httpget('offset');
if (!is_string($offset) || !preg_match('/\A(-?)[0-9]+\z/', $offset, $sign) || $sign[1] !== '') $offset = 0;
// More digits than any number of days has are past the oldest day, whatever they are.
else $offset = strlen(ltrim($offset, '0')) > 9 ? $farthest : min($farthest, (int)$offset);
$day = $today->modify("-$offset days");
// Bound: the day and the page come from the request (as integers).
$sql = "SELECT count(newsid) AS c FROM " . db_prefix("news") . " WHERE newsdate=?";
$result = db_query($sql, true, array($day->format("Y-m-d")));
$row = db_fetch_assoc($result);
$pages = max(1, (int)ceil((int)$row['c'] / $newsperpage));
// A page below 1 is page 1 (1.1.2 gave a database error for a negative page), and one past the end is the last.
$page = min($pages, max(1, (int)httpget('page')));
$sql = "SELECT * FROM " . db_prefix("news") . " WHERE newsdate=? ORDER BY newsid DESC LIMIT ?,?";
$result = db_query($sql, true, array($day->format("Y-m-d"), ($page-1)*$newsperpage, $newsperpage));
page_header("Daily News");

if ($dead) {
	$words = translate_inline($session['user']['sex'] == 1 ? "`!`bYou're dead, Jane!`b`0" : "`!`bYou're dead, Jim!`b`0", "nav");
	rawoutput("<p class='rz-newsdead'>".resurrection_plain_text($words)."</p>");
}

// One row: the day before, while an older line is stored, the day itself, and the day after, up to today.
$near = static function (int $other) use ($today): string {
	$link = "news.php?offset=$other";
	if (is_blocked($link)) return "";
	addnav("", $link);
	$there = $today->modify("-$other days");
	return "<a href='$link' class='button' aria-label='".resurrection_plain_text(resurrection_news_day_words($there, true))."'>".resurrection_plain_text(translate_inline($there->format("l"), "datetime"))."</a>";
};
rawoutput("<nav class='rz-daynav' aria-label='".resurrection_plain_text(translate_inline("Day"))."'><span>".($offset < $farthest ? $near($offset+1) : "")."</span><h2><time datetime='".$day->format("Y-m-d")."'>"
	.resurrection_plain_text(resurrection_news_day_words($day, true))."</time></h2><span>".($offset > 0 ? $near($offset-1) : "")."</span></nav>");

$html = "";
while ($row = db_fetch_assoc($result)) {
	// A stored line whose arguments fail the schema is skipped; a comment moderator is told so, and can delete it.
	$line = resurrection_news_line($row);
	if ($line === null && !$moderator) continue;
	$line ??= array('html'=>"<div class='rz-newsline rz-newsunread'>".resurrection_plain_text(translate_inline("This line can't be read. Only the staff see it."))."</div>\n", 'plain'=>trim((string)full_sanitize((string)$row['newstext'])));
	$html .= "<li>";
	$html .= "<div class='rz-newswords'>".$line['html']."</div>";
	if ($moderator){
		// 1.1.2's Del link deleted on a GET. It is a protected POST bound to this news line (superuser.php), which asks first.
		require_once("lib/admin_tools.php");
		$delurl = "superuser.php?op=newsdelete&newsid=".(int)$row['newsid']."&return=".URLEncode($_SERVER['REQUEST_URI']);
		$html .= "<form method='POST' action='".htmlspecialchars($delurl, ENT_QUOTES, 'UTF-8')."' class='rz-newsdelete'>".resurrection_action_fields('news-delete-'.(int)$row['newsid'], resurrection_news_delete_context($row))
			."<button type='submit' class='button' aria-label='".resurrection_plain_text(sprintf_translate("Delete: %s", resurrection_news_first_words($line['plain'])))."'>".resurrection_plain_text(translate_inline("Delete"))."</button></form>";
		addnav("",$delurl);
	}
	$html .= "</li>\n";
}
rawoutput($html === "" ? "<p class='rz-people-note'>".resurrection_plain_text(trim(translate_inline("`1`b`c Nothing of note happened this day.  All in all a boring day. `c`b`0")))."</p>"
	: "<ul class='rz-newslist'>$html</ul>");
if ($pages > 1) {
	$links = array();
	if ($page > 1) $links[] = array("news.php?offset=$offset&page=".($page-1), sprintf_translate("Previous %s", $newsperpage));
	$links[] = array(null, sprintf_translate("Page %s of %s", number_format($page), number_format($pages)));
	if ($page < $pages) $links[] = array("news.php?offset=$offset&page=".($page+1), sprintf_translate("Next %s", $newsperpage));
	rawoutput(resurrection_player_links($links));
}

// The newest message's title; the message itself, or its poll, is a press away.
$sql2 = "SELECT " . db_prefix("motd") . ".*,name AS motdauthorname FROM " . db_prefix("motd") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("accounts") . ".acctid = " . db_prefix("motd") . ".motdauthor ORDER BY motddate DESC LIMIT 1";
$result2 = db_query_cached($sql2, "lastmotd");
if ($row = db_fetch_assoc($result2)) {
	$words = trim((string)full_sanitize((string)$row['motdtitle']));
	if ($words === "") $words = translate_inline("Message of the Day");
	rawoutput("<p class='rz-motdline'>".resurrection_plain_text(translate_inline("From the staff:"))." <a href='motd.php'>".resurrection_plain_text($words)."</a></p>");
}

// What else the page leads to: quiet links at its foot. The staff's keep a menu, as on the Shades.
// Where a host has translated the menu's words, those show.
$say = static function (string $menu, string $words, string $schema): string {
	$menus = (string)translate_inline($menu, $schema);
	return preg_replace('/\A.\?/su', '', $menus === $menu ? (string)translate_inline($words, $schema) : $menus);
};
$links = array();
if ($dead) $links[] = array("graveyard.php", $say("G?The Graveyard", "The Graveyard", "nav"));
if ($loggedin) $links[] = array("prefs.php", $say("Preferences", "Preferences", "news"));
$links[] = array("about.php", $say("About this game", "About This Game", "news"));
if ($dead) $links[] = array("login.php?op=logout", $say("Log out", "Log Out", "nav"));
rawoutput("<div class='rz-newsfoot'>".resurrection_player_links($links)."</div>");

if (!$loggedin) {
	resurrection_way_out("home.php", "Home");
} else if (!$dead){
	villagenav();
}else{
	// Beside the title, the way back (maintenance task 62).
	tlschema("nav");
	resurrection_way_out("shades.php","The Shades");
	tlschema();
	require_once("lib/extended-battle.php");
	suspend_companions("allowinshades", true);
}

tlschema("nav");
if ($session['user']['superuser'] & SU_EDIT_COMMENTS){
	addnav("Superuser");
	addnav(",?Moderation","moderate.php");
}
if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
	addnav("Superuser");
	addnav("X?Staff Home","superuser.php");
}
if ($session['user']['superuser'] & SU_INFINITE_DAYS){
	addnav("Superuser");
	addnav("/?New Day","newday.php");
}
tlschema();

addnav("","news.php");

page_footer();
?>