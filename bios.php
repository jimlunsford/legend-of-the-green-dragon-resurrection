<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/admin_authority.php");
require_once("lib/account_list.php");
require_once("lib/what_happened.php");
require_once("lib/superusernav.php");
require_once("lib/village_map.php");

tlschema("bio");
check_su_access(SU_EDIT_COMMENTS);
superusernav();

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'block', 'unblock', 'mottos', 'blockmotto', 'unblockmotto', 'clearlinks'], '');
	$userid = \Resurrection\Http\Input::integer($_GET, 'userid', 0, 1);
	if ($userid > RESURRECTION_ADMIN_MAX_ID || (!in_array($op, ['', 'mottos'], true) && $userid === 0)) throw new InvalidArgumentException('Invalid account.');
} catch (InvalidArgumentException $error) {
	// Mottos and Links has its own (maintenance task 98).
	if (is_string($_GET['op'] ?? null) && isset(RESURRECTION_MOTTO_ACTS[$_GET['op']])) resurrection_refuse_page(400, 'Invalid profile request.', 'Not Now', "That isn't a profile this page can change. Nothing was changed.", RESURRECTION_MOTTOS_WAY);
	// In the game's frame with the way back to the bios (Phase 6 task 27, no dead ends).
	resurrection_refuse_page(400, 'Invalid bio request.', 'Not Now', "That isn't a bio this page can change. Nothing was changed.", ['Back to Bios', 'bios.php']);
}
// Mottos and Links, what players put on their page beside their own words: the gallery's until maintenance task 98, with the same rows, questions and letters.
if (isset(RESURRECTION_MOTTO_ACTS[$op])) {
	resurrection_done_note_keep(resurrection_motto_moderate($op, $userid));
	resurrection_done_go(RESURRECTION_MOTTOS_WAY[1]);
}
if ($op === 'mottos') {
	page_header("Mottos and Links");
	resurrection_staff_way_out('bios.php', (string)translate_inline('Bios'));
	rawoutput(resurrection_mottos_page());
	page_footer();
}
// 1.1.2 blocked and unblocked on these GET links, mailing before an unchecked UPDATE. Only the protected
// POST forms below act; the notice and the account write now commit together. The answer is this page again, by a 303, with
// one line on what was done (maintenance task 76).
if ($op != "") {
	resurrection_done_note_keep(resurrection_bio_moderate($op, $userid));
	resurrection_done_go('bios.php');
}
// Maintenance task 13: titled as its entry in the staff shell's navigation (lib/staff_shell.php).
page_header("Bios");
// Maintenance task 76, approved by Jim on 2026-12-22 (docs/UI-DESIGN-SPEC.md, "Bios"): the staff's rows. A bio is new when it was
// written after this staff member's last page before this sign-in, the time the talk goes by ($_SESSION['last_visit']).
$since = $_SESSION['last_visit'] ?? null;
// What the word filter says of a bio to a moderator (soap() prints it, and leaves the words whole): a line of its own in the row.
$filter = static function (string $bio): array {
	$said = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(resurrection_village_heard(static function () use ($bio): void { soap($bio); })), ENT_QUOTES, 'UTF-8')));
	return $said === '' ? [] : [$said];
};
$rows = static function (string $op, array $bios) use ($since, $filter): string {
	$portraits = resurrection_account_portraits($bios);
	return resurrection_staff_rows(array_map(static fn (array $row): string => resurrection_staff_row(['picture' => $portraits[(int)$row['acctid']] ?? '', 'name' => trim((string)full_sanitize((string)$row['name'])),
		'line' => [str_replace("\n", ' ', resurrection_staff_log_words((string)$row['bio'])), ...$filter((string)$row['bio'])], 'act' => resurrection_bio_press($op, $row, (string)translate_inline($op === 'block' ? "Block" : "Unblock"))]
		+ ($op === 'block' && is_string($since) && (string)$row['biotime'] > $since ? ['state' => [(string)translate_inline("New"), true]] : [])), $bios));
};
$written = db_query("SELECT name,acctid,bio,biotime,race FROM " . db_prefix("accounts") . " WHERE biotime<'9999-12-31' AND bio>'' ORDER BY biotime DESC LIMIT 100");
$blocked = db_query("SELECT name,acctid,bio,biotime,race FROM " . db_prefix("accounts") . " WHERE biotime>'9000-01-01' AND bio>'' ORDER BY biotime DESC LIMIT 100");
rawoutput(resurrection_staff_note((string)translate_inline("What players write about themselves, newest first. Block takes it off their page and stops a new one."))
	. ($written === [] ? resurrection_staff_note((string)translate_inline("Nobody has written one.")) : $rows('block', $written))
	. resurrection_staff_heading((string)translate_inline("Blocked"))
	. ($blocked === [] ? resurrection_staff_note((string)translate_inline("Nobody.")) : $rows('unblock', $blocked)));
page_footer();
?>
