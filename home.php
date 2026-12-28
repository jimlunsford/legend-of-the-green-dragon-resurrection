<?php
// index.php runs this page at the game's folder (Maintenance task 88), and has defined the constant then.
if (!defined('RESURRECTION_ENTRY')) define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/account_mail.php");
require_once("lib/getting_in.php");
// 1.1.2's skin chooser posted here and set the template cookie; the skins and the chooser are gone (Phase 5 task 15).

if (!isset($session['loggedin'])) $session['loggedin']=false;
if ($session['loggedin']){
	redirect("badnav.php");
}

tlschema("home");

$op = httpget('op');

// The heading, and the tab's own title, which still names the game for a search result (Maintenance task 49).
resurrection_tab_title(resurrection_game_name());
page_header('Welcome to Resurrection');
rawoutput(resurrection_getting_in_lead());

// An invitation that came through "Look around first" goes on to both links to create.php.
$invited = resurrection_invitation_login(httpget('r'));
$signup = (bool)getsetting('allowcreation', 1);

clearnav();
addnav("New Here?");
if ($signup) addnav("Create a character", "create.php" . ($invited === null ? "" : "?r=" . rawurlencode($invited)));
addnav("Game Functions");
addnav("List Warriors","list.php");
addnav("Daily News", "news.php");
addnav("Other Info");
addnav("About Resurrection","about.php");
addnav("Its Settings", "about.php?op=setup");

modulehook("index", array());

if (abs(getsetting("OnlineCountLast",0) - strtotime("now")) > 60){
	$sql="SELECT count(acctid) as onlinecount FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>'".date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))."'";
	$result = db_query($sql);
	$onlinecount = db_fetch_assoc($result);
	$onlinecount = $onlinecount ['onlinecount'];
	savesetting("OnlineCount",$onlinecount);
	savesetting("OnlineCountLast",strtotime("now"));
}else{
	$onlinecount = getsetting("OnlineCount",0);
}
$full = resurrection_game_full((int)$onlinecount);

// The two ways in: a new character, and the sign-in form.
if (!$signup) {
	$waynew = resurrection_getting_in_part('waynewclosed', array(
		'title'=>resurrection_getting_in_text(translate_inline("New Here?")),
		'text'=>resurrection_getting_in_text(translate_inline("New characters can't be made right now.")),
	));
} else {
	$waynew = resurrection_getting_in_part('waynew', array(
		'title'=>resurrection_getting_in_text(translate_inline("New Here?")),
		'text'=>resurrection_getting_in_text(translate_inline((int)getsetting('requirevalidemail', 0) === 1
			? "Pick a name and a password, then confirm your email address."
			: "Pick a name and a password. You'll be in the village in a minute.")),
		'button'=>resurrection_getting_in_button($invited),
	));
}
rawoutput("<div class='rz-ways'>".$waynew."<div class='rz-way-in'><h2>".resurrection_getting_in_text(translate_inline("Already Playing?"))."</h2>");

// What went wrong with a sign-in or a session, in its own words, over the form.
if ($op=="timeout"){
	$session['message'].= translate_inline(" Your session has timed out, you must log in again.`n");
}
if (!isset($_COOKIE['lgi'])){
	$session['message'].=translate_inline("It appears that you may be blocking cookies from this site.  At least session cookies must be enabled in order to use this site.`n");
	$session['message'].=translate_inline("`b`#If you are not sure what cookies are, please <a href='http://en.wikipedia.org/wiki/WWW_browser_cookie'>read this article</a> about them, and how to enable them.`b`n");
}
// Password recovery by mail (Phase 6 task 13b): a link to it, only while account mail is on; after a failed sign-in,
// beside the "login incorrect" message, else under the form.
$forgot = resurrection_account_mail_on() && !$full;
$failed = !empty($session['login_incorrect']);
if (!$full) unset($session['login_incorrect']);
$message = preg_replace('/\A(?:`n|\s)+|(?:`n|\s)+\z/', '', (string)($session['message'] ?? ''));
if ($message !== '') {
	rawoutput("<div class='rz-signin-error' role='alert'>");
	output_notl("%s`0", $message, true);
	if ($forgot && $failed) {
		rawoutput("<p class='rz-login-forgot'>".translate_inline("Forgot your password?")." <a href='account.php?op=forgot'>".translate_inline("Ask for a link by email")."</a></p>");
	}
	rawoutput("</div>");
}
if (!$full) {
	$uname = resurrection_getting_in_text(translate_inline("Character name"));
	$pass = resurrection_getting_in_text(translate_inline("Password"));
	$butt = resurrection_getting_in_text(translate_inline("Log In"));
	rawoutput("<form action='login.php' method='POST'>".resurrection_csrf_field('sign-in').templatereplace("login",array("username"=>$uname,"password"=>$pass,"button"=>$butt))."</form>");
	if ($forgot && !($failed && $message !== '')) {
		rawoutput("<p class='rz-login-forgot'><a href='account.php?op=forgot'>".translate_inline("Forgot your password?")."</a></p>");
	}
	if ($forgot) addnav("","account.php?op=forgot");
	addnav("","login.php");
} else {
	// Once (Maintenance task 50), then what to do, in the page's own color.
	rawoutput(templatereplace("loginfull",array())."<p>");
	output("Please wait until some users have logged out.");
	rawoutput("</p>");
}

// The host's own text (Game Settings' login banner), only when it is not the fresh install's default.
$msg = (string)getsetting("loginbanner","Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.");
if (trim($msg) !== '' && $msg !== 'Welcome to the realm. Sign in to continue your adventure, or create a character to begin one.') {
	rawoutput("<div class='rz-login-banner'>");
	output_notl("%s`0", $msg);
	rawoutput("</div>");
}
rawoutput("</div></div>");

resurrection_home_forest();
resurrection_home_right_now();
$session['message']="";

page_footer();

/** What's in the Forest: the counts, five creatures and the Green Dragon. Every query is cached. */
function resurrection_home_forest(): void {
	$creatures = db_query_cached("SELECT COUNT(creatureid) AS c FROM " . db_prefix("creatures"), "home-creatures");
	$count = (int)(db_fetch_assoc($creatures)['c'] ?? 0);
	$masters = db_query_cached("SELECT COUNT(creatureid) AS c FROM " . db_prefix("masters"), "home-masters");
	$mastercount = (int)(db_fetch_assoc($masters)['c'] ?? 0);

	$wanted = array(234, 31, 43, 304, 103);
	$rows = db_query_cached("SELECT creatureid,creaturename,creaturelevel FROM " . db_prefix("creatures")
		. " WHERE creatureid IN (?,?,?,?,?)", "home-forest", 900, $wanted);
	$found = array();
	while ($row = db_fetch_assoc($rows)) $found[(int)$row['creatureid']] = $row;
	$foes = array();
	foreach ($wanted as $id) {
		if (!isset($found[$id])) continue;
		$name = trim(full_sanitize((string)$found[$id]['creaturename']));
		$foes[] = array((int)$found[$id]['creaturelevel'], $name, \Resurrection\Ui\Art::creature($id, $name));
	}
	// Weakest first, however the host has set their levels; the order above settles a tie.
	usort($foes, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
	$dragon = translate_inline("The Green Dragon");
	// The level resurrection_dragon_create() gives the dragon (lib/dragon_outcomes.php).
	$foes[] = array(18, $dragon, \Resurrection\Ui\Art::dragon($dragon));

	$list = "";
	foreach ($foes as list($level, $name, $art)) {
		if ($art === null) continue;
		$list .= resurrection_getting_in_part('foe', array(
			'src'=>htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8'),
			'width'=>(string)$art['width'],
			'height'=>(string)$art['height'],
			'level'=>resurrection_getting_in_text(sprintf(translate_inline("Level %s"), $level)),
			'name'=>resurrection_getting_in_text($name),
		));
	}
	rawoutput(resurrection_getting_in_part('forest', array(
		'title'=>resurrection_getting_in_text(translate_inline("What's in the Forest")),
		'count'=>resurrection_getting_in_text(sprintf(translate_inline("%s creatures, %s masters and one dragon."), $count, $mastercount)),
		'foes'=>$list,
	)));
}

/** Right Now in the village: the village's time, the time to the next day and the newest player, each by its setting. */
function resurrection_home_right_now(): void {
	$items = "";
	$item = static fn (string $icon, string $value, string $label): string => resurrection_getting_in_part('rightnowitem', array(
		'icon'=>$icon, 'label'=>resurrection_getting_in_text($label), 'value'=>$value));
	if (getsetting("homecurtime", 1)) {
		$clock = "<svg class='rz-icon' width='32' height='32' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8'"
			." stroke-linecap='round' stroke-linejoin='round' aria-hidden='true' focusable='false'><circle cx='12' cy='12' r='9'/><path d='M12 7v5l3.5 2'/></svg>";
		$items .= $item($clock, resurrection_getting_in_text(getgametime()), translate_inline("Village time"));
	}
	if (getsetting("homenewdaytime", 1)) {
		$details = gametimedetails();
		$seconds = max(0, (int)secondstonextgameday($details) - (int)strtotime($details['now']));
		$turns = \Resurrection\Ui\Art::icon('turns');
		$icon = $turns === null ? "" : "<img src='".htmlspecialchars($turns['src'], ENT_QUOTES, 'UTF-8')."' alt='' width='32' height='32'>";
		$items .= $item($icon, resurrection_getting_in_text(sprintf(translate_inline("%sh %sm"), intdiv($seconds, 3600), intdiv($seconds % 3600, 60))),
			translate_inline("Until next day"));
	}
	if (getsetting("homenewestplayer", 1)) {
		$newest = resurrection_home_newest_player();
		if ($newest !== null) {
			$art = $newest['art'];
			$face = $art === null ? "" : "<img class='rz-rightnow-face' src='".htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8')
				."' alt='' width='".(int)$art['width']."' height='".(int)$art['height']."' loading='lazy'>";
			$items .= $item($face, resurrection_getting_in_text($newest['name']), translate_inline("Newest player"));
		}
	}
	if ($items === "") return;
	rawoutput(resurrection_getting_in_part('rightnow', array(
		'title'=>resurrection_getting_in_text(sprintf(translate_inline("Right Now in %s"), getsetting("villagename", LOCATION_FIELDS))),
		'items'=>$items,
	)));
}

/**
 * The newest player's name and portrait, cached under a key of home's own, by the account: village.php keeps the name
 * alone under "newest", and neither page may read what the other wrote. A new newest player is a new key.
 *
 * @return array{name: string, art: array{src: string, alt: string, width: int, height: int}|null}|null
 */
function resurrection_home_newest_player(): ?array {
	$newplayer = (int)getsetting("newestplayer", 0);
	if ($newplayer <= 0) return null;
	$key = "home-newest-" . $newplayer;
	$newest = datacache($key, 300);
	if (!is_array($newest)) {
		$sql = "SELECT name,race FROM " . db_prefix("accounts") . " WHERE acctid='$newplayer'";
		$rows = db_query($sql);
		$row = db_fetch_assoc($rows);
		$name = trim(full_sanitize((string)($row['name'] ?? '')));
		// A deleted player is remembered as nobody, so a visitor cannot ask again and again.
		$newest = $name === '' ? array() : array('name'=>$name, 'art'=>resurrection_getting_in_portrait($newplayer, (string)$row['race'], $name));
		updatedatacache($key, $newest);
	}
	return $newest === array() ? null : $newest;
}
?>