<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/nltoappon.php");
require_once("lib/http.php");
require_once("lib/motd.php");

tlschema("motd");

$op = httpget('op');
$id = httpget('id');

// A form here that is too old, a comment's included (Maintenance task 50): refused in this page's own frame.
resurrection_form_refusal(static fn (): never => resurrection_motd_refuse(403, 'Invalid form submission.', RESURRECTION_OLD_FORM));
addcommentary();
// A page of the game, in its frame, since maintenance task 70 (paper_header()); a window until then. (1.1.2: "LoGD Message of
// the Day (MoTD)"; "Message of the day" from maintenance task 16 to 71.)
paper_header("Message of the Day");

if ($session['user']['superuser'] & SU_POST_MOTD) {
	// The two links as named buttons, at the same addresses (1.1.2: " [ Add MoTD | Add Poll ]").
	$addm = translate_inline("Add a message");
	$addp = translate_inline("Add a poll");
	rawoutput("<div class='rz-motd-admin rz-motd-add'><a href='motd.php?op=add' class='button'>" . htmlspecialchars($addm, ENT_QUOTES, 'UTF-8')
		. "</a><a href='motd.php?op=addpoll' class='button'>" . htmlspecialchars($addp, ENT_QUOTES, 'UTF-8') . "</a></div>");
}

if ($op=="vote"){
	motd_vote();
}
if ($op == "add" || $op == "addpoll" || $op == "del")  {
	if ($session['user']['superuser'] & SU_POST_MOTD) {
		if ($op == "add") motd_form($id);
		elseif ($op == "addpoll") motd_poll_form($id);
		elseif ($op == "del") motd_del($id);
	} else {
		motd_refuse();
	}
}
if ($op=="") {
	$count = max(0, (int)getsetting("motditems", 5));
	$m = httpget("month");
	if ($m === false) $m = '';
	if ($m !== '' && !resurrection_motd_month($m)) resurrection_motd_refuse(400, 'Invalid month.', "That isn't a month of the archives.");
	$result = array();
	if ($m === ''){
		$sql = "SELECT " . db_prefix("motd") . ".*,name AS motdauthorname FROM " . db_prefix("motd") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("accounts") . ".acctid = " . db_prefix("motd") . ".motdauthor ORDER BY motddate DESC limit 0,?";
		$result = db_query($sql, true, array($count));
	} elseif ($m >= '1000-01' && $m < '9999-12') {
		// The whole month, as the archive list counts it. 1.1.2 compared with "{$m}-31", which strict SQL
		// refuses for a 30-day month (error 1525) and which left out the 31st after midnight. A year the
		// database has no dates for has no message.
		$sql = "SELECT " . db_prefix("motd") . ".*,name AS motdauthorname FROM " . db_prefix("motd") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("accounts") . ".acctid = " . db_prefix("motd") . ".motdauthor WHERE motddate >= ? AND motddate < ? ORDER BY motddate DESC";
		$result = db_query_cached($sql,"motd-$m", 900, ["{$m}-01 00:00:00", date("Y-m-d H:i:s", strtotime("+1 month", strtotime("{$m}-01 00:00:00")))]);
	}
	// Every month that has a message, the newest one too (maintenance task 71): 1.1.2 left that one out, and what it had beyond the
	// newest few could not be opened.
	$months = array_values(array_filter(array_column(db_query("SELECT DISTINCT mid(motddate,1,7) AS d FROM ".db_prefix("motd")." ORDER BY d DESC"), 'd'), 'resurrection_motd_month'));
	if ($m !== '' && $months !== array()) resurrection_motd_months($months, $m);
	$shown = 0;
	while ($row = db_fetch_assoc($result)) {
		$shown++;
		if ($row['motdauthorname']=="")
			$row['motdauthorname']="`@Green Dragon Staff`0";
		if ($row['motdtype']==0){
			motditem($row['motdtitle'], $row['motdbody'],
					$row['motdauthorname'], $row['motddate'],
					$row['motditem']);
		}else{
			pollitem($row['motditem'], $row['motdtitle'], $row['motdbody'],
					$row['motdauthorname'],$row['motddate'],
					true, $m);
		}
	}
	if ($months === array()) rawoutput("<p class='rz-people-note'>".resurrection_plain_text(translate_inline("The staff haven't written a message yet."))."</p>");
	elseif ($m === '') resurrection_motd_months($months, '');
	else {
		if ($shown === 0) rawoutput("<p class='rz-people-note'>".resurrection_plain_text(translate_inline("No message from that month."))."</p>");
		rawoutput("<ul class='rz-also rz-people-links'><li><a href='motd.php'>".resurrection_plain_text(translate_inline("The Newest Messages"))."</a></li></ul>");
	}

	resurrection_talk_place("Commentary", "motd", "Interject your own commentary?");
}

$session['needtoviewmotd']=false;

$sql = "SELECT motddate FROM " . db_prefix("motd") ." ORDER BY motditem DESC LIMIT 1";
$result = db_query_cached($sql, "motddate");
$row = db_fetch_assoc($result);
// With no MoTD at all, PHP 5 read null here; PHP 8 stopped the page.
$session['user']['lastmotd']=$row['motddate'] ?? null;

paper_footer();
?>