<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/dhms.php");
require_once("lib/http.php");

tlschema("referers");

check_su_access(SU_EDIT_CONFIG);

require_once("lib/admin_tools.php");
require_once("lib/staff_parts.php");

// 1.1.2's housekeeping, kept: every view deletes the addresses not seen for `expirecontent` days. Daily maintenance deletes
// them too, and those not seen for a month (lib/retention.php), and so does tracking a new one, now and then
// (lib/referer_tracking.php). Only server values reach it, bound; 1.1.2 also ran an undefined query when the setting was 0.
$expire = (int)getsetting("expirecontent",180);
if ($expire > 0) db_query("DELETE FROM " . db_prefix("referers") . " WHERE last<?", true, [date("Y-m-d H:i:s",strtotime("-".$expire." days"))]);
$op = httpget('op');

// A referring URL's site, for http:// and https:// alike (maintenance task 18): resurrection_referer_site() in
// lib/referer_tracking.php, the rule tracking uses, so sorting them again groups each address as it was counted.
require_once("lib/referer_tracking.php");

$sorted = $op=="rebuild" && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($sorted) {
	// 1.1.2 rebuilt every site on a GET link, writing with addslashes(). GET now asks; the POST, with CSRF and a one-use
	// intent, rewrites every site with bound values in one transaction.
	resurrection_tool_post(['confirmed']);
	if (($_POST['confirmed'] ?? '1') !== '1') resurrection_refuse_page(400, 'Invalid request.', "Referring Sites", 'That answer is not one the question offered. Nothing was changed.', ["Referring Sites", "referers.php"]);
	resurrection_consume_action('referers-rebuild', 'rebuild');
	resurrection_tool_transaction(function () {
		$rows = db_query("SELECT refererid,uri FROM " . db_prefix("referers") . " ORDER BY refererid FOR UPDATE", true);
		foreach ($rows as $row) {
			db_query("UPDATE " . db_prefix("referers") . " SET site=? WHERE refererid=?", true, [resurrection_referer_site((string)$row['uri']), (int)$row['refererid']]);
		}
	}, 'the referers');
}
require_once("lib/superusernav.php");
superusernav();
addnav("",$_SERVER['REQUEST_URI']);
// The order comes from the six the page offers only (1.1.2 pasted `sort` into ORDER BY). On the list of sites, "by site and
// address" sorts by the site: the list groups by site, and MySQL 8.4 refuses an ungrouped column there.
$orders = [''=>['count DESC','count DESC'], 'count DESC'=>['count DESC','count DESC'], 'count'=>['count','count'],
	'uri'=>['site','uri'], 'uri DESC'=>['site DESC','uri DESC'], 'last'=>['last','last'], 'last DESC'=>['last DESC','last DESC']];
$sort = httpget('sort');
if ($sort === false) $sort = "";
if (!is_string($sort) || !isset($orders[$sort])) { http_response_code(400); exit('Invalid sort.'); }
[$order, $siteorder] = $orders[$sort];
$words = ['count DESC'=>translate_inline('Most visits first'), 'count'=>translate_inline('Fewest visits first'), 'last DESC'=>translate_inline('Most recently seen first'),
	'last'=>translate_inline('Least recently seen first'), 'uri'=>translate_inline('By site and address'), 'uri DESC'=>translate_inline('By site and address, Z to A')];
$chosen = $sort === '' ? 'count DESC' : $sort;
$list = $chosen === 'count DESC' ? "referers.php" : "referers.php?sort=" . URLEncode($chosen);
$now = time();
// An age in words (1.1.2 printed "0d0h6m39s"), with "ago": resurrection_readable_age(), which the Game Log uses too.
$age = static fn (string $last): string => resurrection_readable_age((float)($now - (int)strtotime($last)));
$visits = static fn (int $n): string => sprintf($n === 1 ? translate_inline("%s visit") : translate_inline("%s visits"), number_format($n));

if (array_key_exists('site', $_GET)) {
	// One site's addresses (maintenance task 74), up to 25 in the chosen order. The site goes bound into the queries, and the
	// name on the page is the stored one.
	$site = $_GET['site'];
	$found = is_string($site) && mb_check_encoding($site, 'UTF-8') ? db_query("SELECT site,COUNT(*) AS addresses FROM " . db_prefix("referers") . " WHERE site=? GROUP BY site", true, [$site]) : [];
	if ($found === []) resurrection_refuse_page(404, 'No such site.', "Referring Sites", "No address of that site is stored. It may have been removed since.", ["Referring Sites", $list]);
	page_header("Referring Sites");
	resurrection_staff_way_out($list, translate_inline("Referring Sites"));
	$stored = (int)$found[0]['addresses'];
	$rows = [];
	$old = $oldvisits = 0;
	foreach (db_query("SELECT count,last,uri,dest,ip FROM " . db_prefix("referers") . " WHERE site=? ORDER BY {$siteorder} LIMIT 25", true, [(string)$found[0]['site']]) as $row) {
		if ($now - (int)strtotime((string)$row['last']) > 604800) {
			$old++;
			$oldvisits += (int)$row['count'];
			continue;
		}
		$uri = (string)$row['uri'];
		$rows[] = resurrection_staff_row(['name' => $uri === '' ? translate_inline("No address") : mb_substr($uri, 0, 100, 'UTF-8') . (mb_strlen($uri, 'UTF-8') > 100 ? '...' : ''),
			'line' => [sprintf(translate_inline("Led to %s"), (string)$row['dest'] === '' ? translate_inline("no page that is known") : (string)$row['dest']),
				(string)$row['ip'] === '' ? sprintf(translate_inline("The last visit was %s."), $age((string)$row['last']))
					: sprintf(translate_inline("The last visit was %s, from %s."), $age((string)$row['last']), (string)$row['ip'])],
			'number' => (int)$row['count'], 'said' => $visits((int)$row['count'])]
			// Only http and https addresses are links.
			+ (preg_match('#\Ahttps?://#i', $uri) ? ['href' => $uri, 'away' => true] : []));
	}
	rawoutput(resurrection_staff_heading((string)$found[0]['site'] === '' ? translate_inline("No site") : (string)$found[0]['site'])
		. resurrection_staff_note(($stored > 25 ? sprintf(translate_inline("The first 25 of its %s addresses. %s."), number_format($stored), $words[$chosen])
			: sprintf($stored === 1 ? translate_inline("%s address. %s.") : translate_inline("%s addresses. %s."), number_format($stored), $words[$chosen])))
		. resurrection_staff_rows($rows));
	if ($old > 0) rawoutput(resurrection_staff_note(sprintf($old === 1 ? translate_inline("%s address not seen for a week, with %s, is not listed.") : translate_inline("%s addresses not seen for a week, with %s, are not listed."), number_format($old), $visits($oldvisits))));
	page_footer();
}

page_header("Referring Sites");
$stored = (int)(db_query("SELECT COUNT(*) AS n FROM " . db_prefix("referers"), true)[0]['n'] ?? 0);
if ($op=="rebuild" && !$sorted) {
	resurrection_staff_way_out("referers.php", translate_inline("Referring Sites"));
	resurrection_staff_question("referers.php?op=rebuild", "Referring Sites", $stored === 1 ? translate_inline("Sort the Address Again?") : translate_inline("Sort the Addresses Again?"),
		sprintf($stored === 1 ? translate_inline("%s stored address") : translate_inline("%s stored addresses"), number_format($stored)),
		[translate_inline("The site of each is worked out again, the part after http:// or https:// up to the first slash, and stored with it. No count, address, destination or date changes.")],
		translate_inline("Sort Them Again"), "referers.php", ['referers-rebuild', 'rebuild']);
}
if ($sorted) rawoutput("<p class='rz-settings-notice' role='status'>" . resurrection_admin_text($stored === 1 ? translate_inline("The one stored address was sorted again.") : sprintf(translate_inline("The %s stored addresses were sorted again."), number_format($stored))) . "</p>");
$options = [];
foreach ($words as $value => $text) {
	addnav('', "referers.php?sort=" . URLEncode($value));
	$options[] = [$value, $text];
}
rawoutput(resurrection_staff_find("referers.php", ['choice' => ['name' => 'sort', 'label' => translate_inline("Order"), 'options' => $options, 'chosen' => $chosen], 'button' => translate_inline("Show")]));
$rows = [];
$found = db_query("SELECT SUM(count) AS count, MAX(last) AS last,site,COUNT(*) AS addresses FROM " . db_prefix("referers") . " GROUP BY site ORDER BY $order LIMIT 101");
foreach (array_slice($found, 0, 100) as $row) {
	$addresses = (int)$row['addresses'];
	$rows[] = resurrection_staff_row(['name' => (string)$row['site'] === '' ? translate_inline("No site") : (string)$row['site'],
		'line' => sprintf($addresses === 1 ? translate_inline("%s address. The last visit was %s.") : translate_inline("%s addresses. The last visit was %s."), number_format($addresses), $age((string)$row['last'])),
		'number' => (int)$row['count'], 'said' => $visits((int)$row['count']), 'act' => [translate_inline("See"), "referers.php?site=" . rawurlencode((string)$row['site']) . ($chosen === 'count DESC' ? '' : "&sort=" . URLEncode($chosen))]]);
}
rawoutput($rows === [] ? resurrection_staff_note(translate_inline("No site has sent a player here yet."))
	: resurrection_staff_rows($rows) . resurrection_staff_note((count($found) > 100 ? translate_inline("The first 100 sites in this order.") . ' ' : '') . translate_inline("An address nobody has come from in a week is counted, not listed.")));
rawoutput(resurrection_staff_heading(translate_inline("Put Them Right")) . resurrection_staff_rows([resurrection_staff_row(['name' => translate_inline("Sort the Addresses Again"),
	'line' => translate_inline("Works out each one's site from scratch. No count changes."), 'act' => [translate_inline("Sort"), "referers.php?op=rebuild"]])]));
page_footer();
?>
