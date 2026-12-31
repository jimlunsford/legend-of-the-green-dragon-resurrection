<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

check_su_access(0xFFFFFFFF &~ SU_DOESNT_GIVE_GROTTO);
addcommentary();
tlschema("superuser");

require_once("lib/superusernav.php");
superusernav();

$op = httpget('op');
if ($op=="keepalive"){
	// A session keepalive. It writes only the admin's own laston, a server value that every page view writes in
	// saveuser() (1.1.2 too), so it stays a GET without CSRF. The query is bound, and the page refreshes itself:
	// 1.1.2 echoed the raw request URI into the refresh tag.
	db_query("UPDATE " . db_prefix("accounts") . " SET laston=? WHERE acctid=?", true, [date("Y-m-d H:i:s"), (int)$session['user']['acctid']]);
	echo '<html><meta http-equiv="Refresh" content="30;url=superuser.php?op=keepalive"></html><body>'.date("Y-m-d H:i:s")."</body></html>";
	exit();
}elseif ($op=="newsdelete"){
	// 1.1.2 deleted on a GET link with newsid pasted into SQL, for any staff flag that enters the grotto. news.php shows
	// the Del button only to comment moderators, so that flag guards the delete. It is a POST with CSRF and a one-use
	// intent bound to the news line as it was shown, and it returns only to the news page.
	require_once("lib/admin_tools.php");
	require_once("lib/return_links.php");
	check_su_access(SU_EDIT_COMMENTS);
	resurrection_tool_post(['confirmed']);
	$newsid = filter_var(httpget('newsid'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>4294967295]]);
	// Its way out, on each of its pages: the news page it was pressed on, the day and the page of it.
	$return = resurrection_news_return(httpget('return'));
	if ($newsid === false) resurrection_refuse_page(400, 'Invalid request.', "Daily News", "That is no line of news. Nothing was changed.", ["Daily News", $return]);
	$rows = db_query("SELECT * FROM " . db_prefix("news") . " WHERE newsid=?", true, [$newsid]);
	if (count($rows) !== 1) resurrection_refuse_page(404, 'This news line no longer exists.', "Daily News", "This news line no longer exists.", ["Daily News", $return]);
	resurrection_consume_action('news-delete-' . $newsid, resurrection_news_delete_context($rows[0]));
	// Maintenance task 20: Del asks on a page from the server first (its intent, spent above, is issued again for the
	// answer); Cancel goes back to the news page it was pressed on.
	if (!array_key_exists('confirmed', $_POST)) {
		page_header("Daily News");
		resurrection_staff_way_out($return, translate_inline("Daily News"));
	}
	require_once("lib/admin_table.php");
	resurrection_staff_question("superuser.php?op=newsdelete&newsid=$newsid&return=" . URLEncode((string)httpget('return')), "Daily News", translate_inline("Delete This News Line?"),
		sprintf_translate("%s (%s)", resurrection_news_line_text($rows[0]), (string)$rows[0]['newsdate']),
		[translate_inline("It is deleted for good: nobody sees it in the Daily News again.")],
		translate_inline("Delete the news line"), $return, ['news-delete-' . $newsid, resurrection_news_delete_context($rows[0])]);
	resurrection_tool_transaction(function () use ($newsid, $rows) {
		$locked = db_query("SELECT * FROM " . db_prefix("news") . " WHERE newsid=? FOR UPDATE", true, [$newsid]);
		if (count($locked) !== 1 || resurrection_news_delete_context($locked[0]) !== resurrection_news_delete_context($rows[0])) throw new DomainException('News changed.');
		db_query("DELETE FROM " . db_prefix("news") . " WHERE newsid=?", true, [$newsid]);
	}, 'the news');
	redirect($return);
}

if ($op == "tlinks") {
	// Maintenance task 17: the translator's T links switch (lib/translator_switch.php), a POST with its token, shown on a
	// translator's Staff home; it comes back here.
	require_once("lib/translator_switch.php");
	resurrection_translator_switch_handle("superuser.php");
}

if ($op == "chat") {
	// The staff chat, on its own page since maintenance task 14 (Jim's decision of 2026-12-02), reached from Staff Home. The same
	// section ("superuser"), the same lines and the same posting rules (addcommentary(), above); the comment form posts back to
	// this address. In the shell it is Staff Home's page. Since maintenance task 74 the talk stands first, then the Grotto's story
	// in the text color: its lines are looked up with 1.1.2's marks, so that a host's translation is found.
	page_header("Staff Chat");
	resurrection_staff_way_out("superuser.php", translate_inline("Staff Home"));
	require_once("lib/staff_parts.php");
	$talks = resurrection_talk_place("", "superuser", "Engage in idle conversation with other gods:", 25);
	$story = translate_inline("`^You duck into a secret cave that few know about. ");
	if ($session['user']['sex']){
		$story .= translate_inline("Inside you are greeted by the sight of numerous muscular bare-chested men who wave palm fronds at you and offer to feed you grapes as you lounge on Greco-Roman couches draped with silk.`n`n");
	}else{
		$story .= translate_inline("Inside you are greeted by the sight of numerous scantily clad buxom women who wave palm fronds at you and offer to feed you grapes as you lounge on Greco-Roman couches draped with silk.`n`n");
	}
	rawoutput("<p class='rz-scave'>" . resurrection_admin_text(trim((string)full_sanitize($story))) . "</p>" . ($talks ? resurrection_staff_note(translate_inline("Only staff read this.")) : ""));
	page_footer();
}

// The page the shell's Staff Home entry opens (Maintenance task 13; 1.1.2's "Superuser Grotto"), titled as the entry: what waits
// for staff, what the server needs and what changed lately (lib/staff_home.php), each only for staff whose flags open the page
// it comes from. The page only reads what the game stores: it connects nowhere.
page_header("Staff Home");
require_once("lib/staff_home.php");
resurrection_staff_home_render();
// Maintenance task 13: the Grotto's links (Actions, Editors, Mechanics and Module Configurations) are the staff
// shell's side navigation (lib/staff_shell.php), on every staff page, under the names of the pages they open. The
// superuser hook still runs here, as the Grotto ran it; its links are the navigation's Module editors, and what it
// prints stays on this page.
resurrection_staff_shell_module_links(true);

page_footer();
?>