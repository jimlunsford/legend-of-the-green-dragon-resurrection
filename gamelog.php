<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// Written by Christian Rutsch

// Maintenance task 17 (docs/history/maintenance/MAINT17-20261203.md, "The Game log"): the page only reads, and its category, its find and
// its date range are a GET form and GET links that work together, so it runs outside forced navigation as the other
// read-only staff tool with a GET form (untranslated.php) does: any address of the page can be typed, linked or
// bookmarked. Its flag check is unchanged. With a fight or an event open it answers with the page that was left (maintenance task 89).
define("OVERRIDE_FORCED_NAV", true);

require_once("common.php");
require_once("lib/http.php");
require_once("lib/gamelog_view.php");

check_su_access(SU_EDIT_CONFIG);
require_once("lib/staff_shell.php");
resurrection_staff_stay();

tlschema("gamelog");

// Titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Game Log");
require_once("lib/superusernav.php");
superusernav();

// Bound: 1.1.2 pasted `cat` into the WHERE clause and `start` into the LIMIT (a negative start was a database error).
// Every value is checked here (400 otherwise) and bound below (lib/gamelog_view.php).
$filters = resurrection_game_log_filters($_GET);
if ($filters === null) {
	http_response_code(400);
	exit('Invalid request.');
}
[$where, $parameters] = resurrection_game_log_where($filters);
$max = (int)(db_query("SELECT COUNT(*) AS c FROM " . db_prefix("gamelog") . " g" . $where, true, $parameters)[0]['c'] ?? 0);
$page = intdiv($filters['start'], RESURRECTION_GAME_LOG_PAGE) + 1;
$pages = max(1, (int)ceil($max / RESURRECTION_GAME_LOG_PAGE));

rawoutput(resurrection_game_log_form($filters));
rawoutput(resurrection_staff_note($max === 0 && $where === '' ? translate_inline('The game log is empty.') : resurrection_game_log_summary($filters, $max, $page, $pages)));

$rows = db_query("SELECT g.logid, g.date, g.category, g.message, g.who, a.name AS name FROM " . db_prefix("gamelog") . " g LEFT JOIN " . db_prefix("accounts")
	. " a ON g.who = a.acctid" . $where . " ORDER BY g.date DESC, g.logid DESC LIMIT ?, ?", true, [...$parameters, $filters['start'], RESURRECTION_GAME_LOG_PAGE]);
rawoutput(resurrection_staff_log(resurrection_game_log_entries($rows), time()));
// Past the last page "Newer" leads to it.
rawoutput(resurrection_admin_pager(min($page, $pages + 1), $pages, static fn (int $n): string => resurrection_game_log_url($filters, ['start' => ($n - 1) * RESURRECTION_GAME_LOG_PAGE]),
	translate_inline('Game log pages'), [translate_inline('Newer'), translate_inline('Older')]));

page_footer();

?>
