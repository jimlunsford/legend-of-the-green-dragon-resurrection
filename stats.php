<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/dhms.php");
require_once("lib/http.php");
require_once("lib/staff_parts.php");

tlschema("stats");

check_su_access(SU_EDIT_CONFIG);

// Maintenance task 74 (docs/UI-DESIGN-SPEC.md, "Numbers"): one page in place of 1.1.2's three views. Its addresses are
// 1.1.2's: the page itself, which op=stats and op=referers open too, and op=graph, every day.
page_header("Numbers");
require_once("lib/superusernav.php");
superusernav();

$accounts = static fn (int $n): string => sprintf($n === 1 ? translate_inline("%s account") : translate_inline("%s accounts"), number_format($n));

if (httpget("op") === "graph"){
	resurrection_staff_way_out("stats.php", translate_inline("Numbers"));
	rawoutput(resurrection_staff_heading(translate_inline("Last Here, Every Day"))
		. resurrection_staff_note(translate_inline("Each account counts once, on the day it was last here.") . " " . translate_inline("The last number on a line is the running total, the newest day first.")));
	// Days nobody was last here on are listed with 0, as in 1.1.2 (1.1.2 put DESC on the GROUP BY, which MySQL 8 refuses). Since
	// maintenance task 89 that is for the last 3 years: what is older stands in one line under them, an account with no date in
	// a line that counts those, and a date still to come has its line and no days before it, so that one wrong date is one line.
	$line = static function (string $name, int $count) use (&$total, $accounts): array {
		$total += $count;
		return array('name' => $name, 'number' => $count, 'said' => $accounts($count), 'last' => number_format($total));
	};
	$bars = array();
	$total = $before = $undated = 0;
	$other = $today = date("Y-m-d");
	$oldest = date("Y-m-d", strtotime("-3 years"));
	// The days between $other and $to, which nobody was last here on.
	$empty = static function (string $to) use (&$bars, &$other, $line): void {
		// Rounded: the day a clock goes back has 25 hours, and would give that day twice.
		$between = round((strtotime($other) - strtotime($to)) / 86400);
		for ($x = 1; $x < $between; $x++) $bars[] = $line(date("Y-m-d", strtotime("$other -$x days")), 0);
	};
	foreach (db_query("SELECT count(acctid) AS c, substring(laston,1,10) AS d FROM " . db_prefix("accounts") . " GROUP BY d ORDER BY d DESC") as $row) {
		$date = (string)$row['d'];
		if ($date === "" || $date === "0000-00-00") { $undated += (int)$row['c']; continue; }
		if ($date < $oldest) { $before += (int)$row['c']; continue; }
		if ($date <= $today) $empty($date);
		$bars[] = $line($date, (int)$row['c']);
		if ($date <= $today) $other = $date;
	}
	if ($before > 0) $empty(date("Y-m-d", strtotime("$oldest -1 day")));
	// Under the days, in a list of its own: they are measured against each other, and it holds many of them.
	$under = $before === 0 ? '' : resurrection_staff_bars(array($line(translate_inline("Before that"), $before)));
	rawoutput(($bars === array() && $under === '' ? resurrection_staff_note(translate_inline("No account has been here yet.")) : ($bars === array() ? '' : resurrection_staff_bars($bars)) . $under)
		. ($undated === 0 ? '' : resurrection_staff_note($undated === 1 ? translate_inline("1 account has no last-here date, so it isn't on any day.")
			: sprintf(translate_inline("%s accounts have no last-here date, so they aren't on any day."), number_format($undated)))));
	page_footer();
}

$row = db_query("SELECT sum(gentimecount) AS c, sum(gentime) AS t, sum(gensize) AS s, count(acctid) AS a FROM " . db_prefix("accounts"))[0];
$shown = (int)$row['c'];
// With no page shown yet there is no average (1.1.2 divided by zero).
$none = translate_inline("None yet");
rawoutput(resurrection_staff_tiles(array(
	array(translate_inline("Accounts"), number_format((int)$row['a'])),
	array(translate_inline("Pages shown"), number_format($shown)),
	array(translate_inline("To make a page"), $shown > 0 ? resurrection_readable_duration((float)$row['t'] / $shown) : $none),
	array(translate_inline("Size of a page"), $shown > 0 ? resurrection_readable_size((float)$row['s'] / $shown) : $none),
)) . resurrection_staff_note($shown > 0 ? sprintf(translate_inline("In all, %s to make them, and %s."), resurrection_readable_duration((float)$row['t']), resurrection_readable_size((float)$row['s']))
	: translate_inline("No page has been shown yet.")));

// The last 7 days, today first, those nobody was last here on among them.
$counts = array();
foreach (db_query("SELECT count(acctid) AS c, substring(laston,1,10) AS d FROM " . db_prefix("accounts") . " WHERE laston>=? AND laston<? GROUP BY d", true,
	array(date("Y-m-d 00:00:00", strtotime("-6 days")), date("Y-m-d 00:00:00", strtotime("+1 day")))) as $found) $counts[(string)$found['d']] = (int)$found['c'];
$bars = array();
for ($x = 0; $x < 7; $x++) {
	$when = strtotime("-$x days");
	$count = $counts[date("Y-m-d", $when)] ?? 0;
	$bars[] = array('name' => $x === 0 ? translate_inline("Today") : translate_inline(date("l", $when), "datetime"), 'number' => $count, 'said' => $accounts($count));
}
rawoutput(resurrection_staff_heading(translate_inline("Last Here, by Day"), array(translate_inline("Every Day"), "stats.php?op=graph")) . resurrection_staff_bars($bars)
	. resurrection_staff_note(translate_inline("Each account counts once, on the day it was last here.")));

// Who invited others (Refer a Friend), most first, and whom: those whose inviter has had the reward, and those not yet.
$rows = array();
foreach (db_query("SELECT count(*) AS c, acct.acctid,acct.name AS referer FROM " . db_prefix("accounts") . " INNER JOIN " . db_prefix("accounts") . " AS acct ON acct.acctid = " . db_prefix("accounts") . ".referer WHERE " . db_prefix("accounts") . ".referer>0 GROUP BY " . db_prefix("accounts") . ".referer ORDER BY c DESC") as $found) {
	$names = array(0 => array(), 1 => array());
	foreach (db_query("SELECT name,refererawarded FROM " . db_prefix("accounts") . " WHERE referer = ? ORDER BY acctid ASC", true, array((int)$found['acctid'])) as $brought) {
		$names[$brought['refererawarded'] ? 1 : 0][] = trim(full_sanitize((string)$brought['name']));
	}
	$lines = array();
	if ($names[1] !== array()) $lines[] = sprintf(translate_inline("Earned the reward: %s"), implode(", ", $names[1]));
	if ($names[0] !== array()) $lines[] = sprintf(translate_inline("Not yet: %s"), implode(", ", $names[0]));
	$rows[] = resurrection_staff_row(array('name' => trim(full_sanitize((string)$found['referer'])), 'line' => $lines, 'number' => (int)$found['c'], 'said' => sprintf((int)$found['c'] === 1 ? translate_inline("%s player") : translate_inline("%s players"), number_format((int)$found['c']))));
}
rawoutput(resurrection_staff_heading(translate_inline("Who Brings Players")) . ($rows === array() ? resurrection_staff_note(translate_inline("Nobody has brought anyone yet.")) : resurrection_staff_rows($rows)));
page_footer();
?>
