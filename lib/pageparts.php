<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../src/Security/KeptPage.php';
require_once __DIR__ . '/../src/Ui/AssetUrl.php';
require_once __DIR__ . '/../src/Ui/WayOut.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/public_pages.php';
/**
 * Library (supporting) functions for page output
 *		addnews ready
 *		translator ready
 *		mail ready
 *
 * @author core_module
 * @package defaultPackage
 *
 */

$nopopups = array();
$runheaders = array();
/**
 * Starts page output.  Inits the template and translator modules.
 *
 * @param array|string $title
 * Hooks provided:
 *		everyheader
 *		header-{scriptname}
 */
function page_header(){
	global $header,$SCRIPT_NAME,$session,$template, $runheaders, $nopopups, $resurrection_page_title;
	$nopopups["login.php"]=1;
	$nopopups["motd.php"]=1;
	$nopopups["index.php"]=1;
	$nopopups["create.php"]=1;
	$nopopups["about.php"]=1;
	$nopopups["mail.php"]=1;

	//in case this didn't already get called (such as on a database error)
	translator_setup();
	prepare_template();
	$script = substr($SCRIPT_NAME,0,strrpos($SCRIPT_NAME,"."));
	if ($script) {
		if (!array_key_exists($script,$runheaders))
			$runheaders[$script] = false;
		if (!$runheaders[$script]) {
			modulehook("everyheader", array('script'=>$script));
			if ($session['user']['loggedin']) {
				modulehook("everyheader-loggedin", array('script'=>$script));
			}
			$runheaders[$script] = true;
			// Torment owns its gameplay header hook inside the protected mutation.
            if ($script!=='graveyard' || (!defined('RESURRECTION_GRAVEYARD_COMBAT') && !defined('RESURRECTION_RAMIUS_PRESENTATION'))) modulehook("header-$script");
		}
	}

	$arguments = func_get_args();
	if (!$arguments || count($arguments) == 0) {
		$arguments = array("Legend of the Green Dragon");
	}
	$title = call_user_func_array("sprintf_translate", $arguments);
	$title = holidayize($title,'title');
	// A title that is plain text already keeps every letter of it (Maintenance task 89: a letter's subject, lib/mail_view.php).
	if (empty($GLOBALS['resurrection_plain_title'])) $title = sanitize($title);
	// The page's own title, the alt text of the fallback scene (Phase 5 task 5).
	$resurrection_page_title = $title;
	calculate_buff_fields();

	$header = $template['header'];
	// A page may name its tab apart from its heading (Maintenance task 49, resurrection_tab_title()).
	$tab = $GLOBALS['resurrection_tab_title'] ?? null;
	// A visitor's page has the game's name after its own title, for a search result (Maintenance task 88).
	if (resurrection_visitor_page()) {
		$own = $GLOBALS['resurrection_visitor_title'] = trim(full_sanitize(is_string($tab) && $tab !== "" ? $tab : $title));
		$header=str_replace("<title>{title}</title>","<title>".resurrection_head_text(resurrection_visitor_title($own))."</title>",$header);
	} elseif (is_string($tab) && $tab !== "") {
		$header=str_replace("<title>{title}</title>","<title>".htmlspecialchars(full_sanitize($tab),ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8")."</title>",$header);
	}
	$shown = htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");
	// And its braces are letters too, no place of the template's.
	if (!empty($GLOBALS['resurrection_plain_title'])) $shown = strtr($shown, array("{"=>"&#123;", "}"=>"&#125;"));
	$header=str_replace("{title}",$shown,$header);
	$header.=tlbutton_pop();
	// A refused template's notice, at the top of the content, for a superuser only (Phase 5 close-out).
	$header.=resurrection_template_notice();
}

/**
 * The browser tab's title for the page page_header() is about to make, where it is not the heading (Maintenance task 49:
 * home). Plain text, already translated; color codes are dropped. Every other page's two are one, but that a visitor's tab has
 * the game's name after it (Maintenance task 88).
 */
function resurrection_tab_title(string $title): void {
	$GLOBALS['resurrection_tab_title'] = $title;
}

/**
 * Whether the way out the page named (resurrection_way_out()) is its only link: nothing else in its menu, and nothing a
 * module put there. A signed-out page shows a way out only then (Maintenance task 49).
 */
function resurrection_named_way_alone(string $navad): bool {
	global $navbysection, $resurrection_way_out;
	$link = $resurrection_way_out['link'] ?? '';
	if ($link === '' || ($resurrection_way_out['label'] ?? '') === '' || is_blocked($link) || trim($navad) !== '') return false;
	foreach (is_array($navbysection) ? $navbysection : array() as $section=>$navs) {
		if (count_viable_navs($section) == 0) continue;
		foreach ($navs as $nav) {
			if (is_array($nav) && !in_array($nav[1] ?? '', array('', $link), true) && !is_blocked($nav[1])) return false;
		}
	}
	return true;
}

/**
 * Marks this request's page as an operator page (Phase 6 task 5a): the page the operator sees when the game cannot run
 * yet (not installed, its configuration file cannot be used, its database is not a completed install). The page keeps
 * the template's frame, checked by prepare_template() with the safe frame as the fallback, so the copyright line, the
 * license block and the Resurrection attribution line stay; it drops what cannot work without a running game: the
 * MoTD and Petition for Help links, the mail link, the staff's petition counts and the character panel (for a visitor
 * signed out, the Online Characters list).
 */
function resurrection_operator_frame(){
	$GLOBALS['resurrection_operator_frame'] = true;
}

/** Whether this request's page is an operator page (resurrection_operator_frame()). */
function resurrection_operator_frame_active(){
	return !empty($GLOBALS['resurrection_operator_frame']);
}

/** The markers around a page's secret part (resurrection_secret_output()). */
const RESURRECTION_SECRET_OPEN = '<!--rz-secret-->';
const RESURRECTION_SECRET_CLOSE = '<!--/rz-secret-->';

/** What a private part starts with that leaves nothing behind in the kept copy, not even the note (resurrection_private_output()). */
const RESURRECTION_SECRET_QUIET = '<!--rz-quiet-->';

/** What the kept copy of a page shows where its secret part was. */
const RESURRECTION_SECRET_NOTE = '<p class="rz-secret-note">A secret was shown here once. It is not kept, so it cannot be shown again.</p>';

/**
 * The one rule for a page that shows a secret once (Phase 6 task 5b, step 0): Game Settings' web maintenance address,
 * and the web setup page's token suggestion and maintenance address.
 *
 * 1.1.2 keeps each signed-in player's last rendered page in the database (accounts_output, written by saveuser() from
 * page_footer()): badnav.php shows it again, and the user editor shows it as the last page hit. A secret part printed
 * through this function is sent once and never kept:
 *
 * - the page is sent with Cache-Control: no-store;
 * - the copy page_footer() keeps has the part replaced by a fixed note (resurrection_secret_kept_copy());
 * - each secret named here is remembered for this request only, and if one is still in that copy (printed somewhere
 *   else on the page), only the note is kept.
 *
 * @param string $html the secret part of the page, already escaped
 * @param string ...$secrets every secret value in it
 */
function resurrection_secret_output(#[\SensitiveParameter] string $html, #[\SensitiveParameter] string ...$secrets): void {
	if (!headers_sent()) header('Cache-Control: no-store');
	resurrection_secret_register($secrets);
	rawoutput(RESURRECTION_SECRET_OPEN . $html . RESURRECTION_SECRET_CLOSE);
}

/**
 * A part of a page that is the player's alone and no secret (maintenance task 70: whom they follow or block, on the Crier's
 * Board). It goes by the rule above: sent once, never kept. But the player may always see it again, so where badnav.php would
 * show the kept copy without it, it opens the page again by its own address instead, once (resurrection_page_again_keep()).
 *
 * The page must print one wherever another player's page has one, with nothing in it if need be, so that the kept copies are
 * alike; and what its GET does must be right to do twice.
 *
 * A part that has something in it on few pages is $quiet (maintenance task 96: that the player blocks this one, and what a press
 * at a talk did): the kept copy has nothing in its place, since a note there would speak of a secret where mostly nothing was.
 */
function resurrection_private_output(#[\SensitiveParameter] string $html, bool $quiet = false): void {
	if ($quiet) $html = RESURRECTION_SECRET_QUIET . $html;
	if ($html === '') $html = '<!--rz-private-->';
	resurrection_private_parts(1);
	resurrection_secret_output($html, $html);
}

/** How many private parts this request's page printed; $add is one more. */
function resurrection_private_parts(int $add = 0): int {
	static $parts = 0;
	return $parts += $add;
}

/**
 * page_footer(), with the copy of the page it keeps: whether badnav.php may open this page again by its own address in place
 * of that copy. Only the answer to a GET, with a private part and no real secret. The address is kept in this session alone,
 * never in the copy, which staff can see: which page of a list the player was on may tell of what is in it.
 */
function resurrection_page_again_keep(string $kept): void {
	global $session, $REQUEST_URI;
	unset($_SESSION['page_again'], $_SESSION['page_opened']);
	$parts = resurrection_private_parts();
	if ($parts === 0 || count(resurrection_secret_register()) !== $parts || $kept === '' || defined('RESURRECTION_REFUSAL_PRESENTATION')
		|| ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !is_string($REQUEST_URI)) return;
	require_once __DIR__ . '/../src/Security/NavigationState.php';
	if (!\Resurrection\Security\NavigationState::validRestorePage($REQUEST_URI)) return;
	$_SESSION['page_again'] = array('account'=>(int)$session['user']['acctid'], 'address'=>$REQUEST_URI, 'copy'=>hash('sha256', $kept));
}

/**
 * badnav.php, with the kept copy it is about to show: opens the page again by its own address where it may
 * (resurrection_page_again_keep()), and ends the request; else returns. The address joins the links the player may follow
 * for that one opening, and nothing else does. It is forgotten before the page is opened, and the page's own footer writes
 * the next one, so an address that is refused, whose way is back here, finds the copy: it cannot go round in a circle. The
 * link is taken back then, unless the page itself allowed it.
 */
function resurrection_page_again(string $kept): void {
	global $session;
	$opened = $_SESSION['page_opened'] ?? null;
	unset($_SESSION['page_opened']);
	if (is_string($opened)) unset($session['allowednavs'][$opened]);
	$again = $_SESSION['page_again'] ?? null;
	unset($_SESSION['page_again']);
	if (!is_array($again) || ($again['account'] ?? null) !== (int)$session['user']['acctid'] || !is_string($again['address'] ?? null)
		|| !is_string($again['copy'] ?? null) || !hash_equals($again['copy'], hash('sha256', $kept))) return;
	if (empty($session['allowednavs'][$again['address']])) $_SESSION['page_opened'] = $again['address'];
	$session['allowednavs'][$again['address']] = true;
	saveuser();
	header('Cache-Control: no-store');
	header('Location: ' . $again['address'], true, 303);
	exit;
}

/**
 * The secrets this request's page shows, kept in memory for the request only (never in a global, the session or a
 * file). With $add, adds to them.
 *
 * @param list<string>|null $add
 * @return list<string>
 */
function resurrection_secret_register(#[\SensitiveParameter] ?array $add = null): array {
	static $secrets = [];
	foreach ($add ?? [] as $secret) {
		if ($secret !== '') $secrets[] = $secret;
	}
	return $secrets;
}

/** Whether this request's page showed a secret. */
function resurrection_secret_page(): bool {
	return resurrection_secret_register() !== [];
}

/**
 * The copy of the finished page that may be kept (accounts_output): the page itself unless it showed a secret; then
 * every secret part replaced by the note (a quiet private part by nothing), or the note alone when a secret is still
 * anywhere in the copy.
 */
function resurrection_secret_kept_copy(#[\SensitiveParameter] string $page): string {
	$secrets = resurrection_secret_register();
	if ($secrets === []) return $page;
	$quiet = preg_replace('/' . preg_quote(RESURRECTION_SECRET_OPEN . RESURRECTION_SECRET_QUIET, '/') . '.*?' . preg_quote(RESURRECTION_SECRET_CLOSE, '/') . '/s', '', $page);
	$copy = preg_replace('/' . preg_quote(RESURRECTION_SECRET_OPEN, '/') . '.*?' . preg_quote(RESURRECTION_SECRET_CLOSE, '/') . '/s', RESURRECTION_SECRET_NOTE, (string)$quiet);
	if (!is_string($quiet) || !is_string($copy)) return RESURRECTION_SECRET_NOTE;
	foreach ($secrets as $secret) {
		if (str_contains($copy, $secret)) return RESURRECTION_SECRET_NOTE;
	}
	return $copy;
}

/**
 * Returns an output formatted popup link based on JavaScript
 *
 * @param string $page The URL to open
 * @param string $size The size of the popup window (Default: 550x300)
 * @return string
 */
function popup($page,$size="550x300"){
	list($name, $features) = popup_window($page, $size);
	return "window.open('$page','$name','$features').focus()";
}

/**
 * A popup's window name and features, as popup() opens it: the page with everything but letters and digits removed,
 * and its size. The key map (resurrection_nav_keys()) carries them as data for assets/ui/keys.js (Phase 5 task 6).
 *
 * @return array{0: string, 1: string}
 */
function popup_window($page,$size="550x300"){
	//$s = split("x",$size);
	$s = explode("x",$size);
	return array(preg_replace("([^[:alnum:]])","",$page), "scrollbars=yes,resizable=yes,width={$s[0]},height={$s[1]}");
}

/**
 * Brings all the output elements together and terminates the rendering of the page.  Saves the current user info and updates the rendering statistics
 * Hooks provided:
 *	footer-{$script name}
 *	everyfooter
 *
 */
function page_footer($saveuser=true){
	global $output,$nestedtags,$header,$nav,$session,$REMOTE_ADDR,
		$REQUEST_URI,$pagestarttime,$quickkeys,$template,$y2,$z2,
		$logd_version,$copyright,$SCRIPT_NAME, $footer,
		$dbinfo;
	$z = $y2^$z2;
	$footer = $template['footer'];
	//page footer module hooks
	$script = substr($SCRIPT_NAME,0,strpos($SCRIPT_NAME,"."));
	$replacementbits = array();
	$replacementbits = modulehook("footer-$script",$replacementbits);
	if ($script == "runmodule" && (($module = httpget('module'))) > "") {
		// This modulehook allows you to hook directly into any module without
		// the need to hook into footer-runmodule and then checking for the
		// required module.
		modulehook("footer-$module",$replacementbits);
	}
	// Pass the script file down into the footer so we can do something if
	// we need to on certain pages (much like we do on the header.
	// Problem is 'script' is a valid replacement token, so.. use an
	// invalid one which we can then blow away.
	$replacementbits['__scriptfile__'] = $script;
	$replacementbits = modulehook("everyfooter",$replacementbits);
	if ($session['user']['loggedin']) {
		$replacementbits = modulehook("everyfooter-loggedin", $replacementbits);
	}
	unset($replacementbits['__scriptfile__']);
	// A paper (Maintenance task 70) runs the windows' hook too, and has no menu.
	$paper = resurrection_paper_active();
	if ($paper) {
		$replacementbits = array_merge_recursive($replacementbits, modulehook("footer-popup",array()));
		resurrection_paper_navs();
	}
	//output any template part replacements that above hooks need (eg,
	//advertising)
	reset($replacementbits);
	while (list($key,$val)=resurrection_array_next($replacementbits)){
		$header = str_replace("{".$key."}","{".$key."}".join("",$val),$header);
		$footer = str_replace("{".$key."}","{".$key."}".join("",$val),$footer);
	}

	// The staff shell (Maintenance task 13, lib/staff_shell.php): on a page that called superusernav() for an account
	// with the Grotto, the page's own links are built first, as before (the keys of the two links superusernav() folded
	// into the shell held for them, and their "Navigation" heading not shown), and go under "This page"; the side
	// navigation's entries follow, through the same nav code, so the page allows each of them.
	// The parts this page makes last (Maintenance task 53) name their addresses and their keys before any link gets one.
	$lastparts = resurrection_last_parts();
	foreach ($lastparts as $part) $part['ready']();
	// A fight's form that was used here keeps its own address (Maintenance task 52): sent again, it gets this same page.
	resurrection_fight_form_address();
	$operator = resurrection_operator_frame_active();
	$shell = !$operator && function_exists('resurrection_staff_shell_active') && resurrection_staff_shell_active();
	if ($shell) {
		global $accesskeys, $resurrection_nav_nobanner;
		$shellstate = resurrection_staff_shell_state();
		if ($shellstate['fold']['home']) $accesskeys['g'] = 1;
		if ($shellstate['fold']['back']) $accesskeys['m'] = 1;
		$resurrection_nav_nobanner = array('Navigation'=>true);
	}
	// A signed-in player's page (Maintenance task 47): the frame's own order, title, way out, picture, menu, story. Every
	// other page (signed out, staff, operator) keeps the frame it had. A template without one of the new tags (a host's
	// own copy of an older one) keeps what it stands for where it was.
	$player = !$operator && !$shell && !empty($session['loggedin']) && !empty($session['user']['loggedin'])
		&& resurrection_page_kind() === \Resurrection\Ui\Art::PLAYER;
	$navad = isset($replacementbits['navad']) ? join("", $replacementbits['navad']) : "";
	$wayout = "";
	$bigway = "";
	$placed = $GLOBALS['resurrection_placed_way'] ?? null;
	$small = resurrection_small_page_active() || is_array($placed);
	// The small page (Maintenance task 48): its way out is the wide button under its message, on every frame. A day's page
	// (Maintenance task 51) puts its own among its words.
	if ($small) resurrection_small_page_way();
	$framed = $player && strpos($header, "{wayout}") !== false && isset($template['wayout']);
	// The way to the player's own page (Maintenance task 94), for the character panel, the strip and the phone's header below.
	$GLOBALS['resurrection_own_page'] = null;
	if ($player) resurrection_own_page_way();
	if ($small) {
		// Anything else a module gave this page is still its menu.
		$leave = array();
		$builtnavs = buildnavs($leave);
		list($builtnavs, $bigway) = resurrection_small_page_out($builtnavs, $leave,
			resurrection_small_page_active() ? 'resurrection_big_link' : $placed['html']);
	} elseif ($framed) {
		$leave = array();
		$builtnavs = buildnavs($leave);
		list($builtnavs, $wayout) = resurrection_wayout_menu($builtnavs, $leave, trim($navad) != "");
	} elseif (!$operator && !$shell && empty($session['user']['loggedin']) && strpos($header, "{wayout}") !== false
			&& isset($template['wayout']) && resurrection_named_way_alone($navad)) {
		// A signed-out page that names its way out and has no other link (Maintenance task 49).
		$leave = array();
		$builtnavs = buildnavs($leave);
		list($builtnavs, $wayout) = resurrection_wayout_menu($builtnavs, $leave, false);
	} else {
		$builtnavs = buildnavs();
	}
	$pagenav = "";
	if ($shell) {
		$resurrection_nav_nobanner = array();
		$pagenav = resurrection_staff_shell_pagenav($builtnavs);
		$builtnavs = resurrection_staff_shell_nav();
		// A template without the {pagenav} tag still shows the page's own links: after the side navigation's entries.
		if (strpos($header, "{pagenav}") === false && strpos($footer, "{pagenav}") === false) {
			$builtnavs .= $pagenav;
			$pagenav = "";
		}
	}

	restore_buff_fields();
	calculate_buff_fields();

	tlschema("common");

	// An operator page (Phase 6 task 5a) shows no character panel and no online list: it reads no game data. Nor does a
	// staff page (Maintenance task 13): the shell has no character panel.
	$charstats = ($operator || $shell) ? "" : charstats();

	restore_buff_fields();

	if ($operator) {
		$row = false;
	} else {
		$sql = "SELECT motddate FROM " . db_prefix("motd") . " ORDER BY motditem DESC LIMIT 1";
		$result = db_query($sql);
		$row = db_fetch_assoc($result);
		db_free_result($result);
	}
	// 1.1.2 opened an unread MoTD in a popup window on every page load (from page_footer()). Popup blockers stop that,
	// and a phone has no popups: an unread MoTD now marks the header's MoTD link instead, on every page (Phase 5 task 4).
	resurrection_motd_mark($row);
	// {headscript}: the icons (Phase 6 task 17; 1.1.2 wrote one shortcut icon link here) and the page behaviors (Phase 6
	// task 3). 1.1.2 could also write an inline script here (its $headscript, which nothing in the game set after the MoTD
	// popup went in Phase 5 task 4); no page prints one now.
	// Between them, on a visitor's page, what a search engine reads (Maintenance task 88, lib/public_pages.php).
	// Between them, on a staff page, the staff's stylesheet (Maintenance task 74).
	$header = str_replace("{headscript}",resurrection_icon_links().resurrection_visitor_head().($shell ? resurrection_staff_shell_style() : "").resurrection_behaviors_script(),$header);

	$script = "";

	if (!isset($session['user']['name'])) $session['user']['name']="";
	if (!isset($session['user']['login'])) $session['user']['login']="";

	// A page with a battle screen (Phase 5 task 10): its cards, bar, lines and result in their order.
	$strip = function_exists('resurrection_battle_strip') && resurrection_battle_strip();
	if (function_exists('resurrection_battle_assemble')) resurrection_battle_assemble();
	//clean up unclosed output tags.
	while (list($key,$val)=resurrection_array_next($nestedtags)){
		if ($nestedtags[$key] === true) $output.="</$key>";

		unset($nestedtags[$key]);
	}
	if (resurrection_small_page_active()) $output = "<div class=\"rz-small\">".$output."</div>".$bigway;
	elseif (is_array($placed)) $output = str_replace(RESURRECTION_PLACED_WAY, $bigway, $output);
	// Everything on this page has changed what it changes: the parts made last, whose forms' tokens fit what is saved.
	foreach ($lastparts as $mark=>$part) $output = str_replace($mark, $part['html'](), $output);
	// The verify prompt (Phase 6 task 13c, S11): one line at the top of the content, on a signed-in page that links to
	// Preferences, while account mail is on and the player's address is not verified and not dismissed for. Never on
	// account.php (its quiet footer), a paper or an operator page.
	if (!$operator && !$paper && !defined('RESURRECTION_QUIET_FOOTER') && !empty($session['loggedin']) && is_array($session['user'] ?? null)) {
		$output = resurrection_verify_prompt_html() . $output;
	}
	// What the player just did on the page before (Maintenance task 48): one line at the top, once.
	if (!$operator && $saveuser === true) $output = resurrection_done_note_take() . $output;
	// The buttons that take a key (Maintenance task 52), now that every link has its own.
	$output = resurrection_button_keys($output);
	// The page's hotkeys (Phase 5 task 6): 1.1.2 wrote an inline key handler script here; the page now carries
	// its key map as data and loads the static assets/ui/keys.js, which does what that script did.
	$script.=resurrection_nav_script();

	// 1.1.2's PayPal buttons and LoGDnet registration are gone (payments and LoGDnet are disabled). The template
	// still carries {paypal} (a required tag), so it is emptied.
	$footer = str_replace('{paypal}', '', $footer);
	$header = str_replace('{paypal}', '', $header);

	//output the nav
	$footer = str_replace("{".($z)."}",$$z,$footer);
	// The nav column (Phase 5 task 6): a template with navstart and navend parts wraps the navs in them, and leaves
	// both out when the page has no nav to show (a forest fight), so the content takes the column's space.
	$navcolumn = $shell ? resurrection_staff_shell_column() : resurrection_nav_column($builtnavs, $navad);
	// The player's frame: what the template has between {navstart} and {navend} moves inside the page's main part, between
	// the picture and the story, and the story becomes what "Skip to content" lands on.
	$inmain = false;
	if ($player && strpos($header, "{pagemenu}") !== false) {
		$from = strpos($header, "{navstart}");
		$to = $from === false ? false : strpos($header, "{navend}", $from);
		if ($to !== false) {
			$to += strlen("{navend}");
			$menu = substr($header, $from, $to - $from);
			$header = str_replace("{pagemenu}", $menu, substr($header, 0, $from).substr($header, $to));
			$inmain = true;
		}
	}
	$storyid = $inmain && strpos($header, "{mainid}") !== false && strpos($header, "{storyid}") !== false;
	$header = str_replace(array("{mainclass}", "{mainid}", "{storyid}", "{wayout}"), array(
		$inmain ? " rz-main-player".($navcolumn[0] !== "" ? " rz-main-menu" : "").($strip ? " rz-main-fight" : "").(!empty($GLOBALS['resurrection_answer_opens']) ? " rz-main-answer" : "")
			: (!$player && $wayout !== "" ? " rz-main-way" : ""),
		$storyid ? "" : ' id="rz-content"', $storyid ? ' id="rz-content"' : "", $wayout), $header);
	$header=str_replace(array("{navstart}","{navend}"),$navcolumn,$header);
	$footer=str_replace(array("{navstart}","{navend}"),$navcolumn,$footer);
	$header=str_replace("{nav}",$builtnavs,$header);
	$footer=str_replace("{nav}",$builtnavs,$footer);
	//output the motd

	// An operator page has no MoTD, petition or mail link: none of them can work there (Phase 6 task 5a). A staff page
	// has the mail link only (Maintenance task 13): its MoTD is an entry of the side navigation.
	$header = str_replace("{motd}", ($operator || $shell) ? "" : motdlink(), $header);
	$footer = str_replace("{motd}", ($operator || $shell) ? "" : motdlink(), $footer);
	//output the mail link
	if (!$operator && isset($session['user']['acctid']) && $session['user']['acctid']>0 && $session['user']['loggedin']) {
		// The feed's button stands before it (Maintenance task 97), wherever Mail's is: a template without a place for it has both where Mail's was.
		$feedplace = strpos($header, "{feed}") !== false || strpos($footer, "{feed}") !== false;
		$header=str_replace(array("{feed}", "{mail}"),array(feedlink(), ($feedplace ? "" : feedlink()).maillink()),$header);
		$footer=str_replace(array("{feed}", "{mail}"),array(feedlink(), ($feedplace ? "" : feedlink()).maillink()),$footer);
	}else{
		$header=str_replace("{mail}","",$header);
		$footer=str_replace("{mail}","",$footer);
	}
	//output petition count

	$petitionlink = ($operator || $shell) ? "" : petitionlink();
	$header=str_replace("{petition}",$petitionlink,$header);
	$footer=str_replace("{petition}",$petitionlink,$footer);
	if (!$operator && ($session['user']['superuser'] & SU_EDIT_PETITIONS)){
		$sql = "SELECT count(petitionid) AS c,status FROM " . db_prefix("petitions") . " GROUP BY status";
		$result = db_query_cached($sql,"petition_counts");
		$petitions=array(0=>0,1=>0,2=>0,3=>0,4=>0,5=>0,6=>0,7=>0);
		while ($row = db_fetch_assoc($result)) {
			$petitions[(int)$row['status']] = $row['c'];
		}
		db_free_result($result);
		// The staff links and a badge per status (Phase 5 task 11). 1.1.2's "Petitions: 0|0|0..." line of colored
		// counts, kept for the 1.1.2 skins, went with them (Phase 5 task 15).
		if ($session['user']['superuser'] & SU_EDIT_USERS) addnav("", "user.php");
		addnav("", "viewpetition.php");
		// A staff page shows no badges: Petitions in its side navigation says how many wait, in words (Maintenance task 13).
		// On a paper its two links stand where the page the player left allows them.
		$pcount = $shell || ($paper && !resurrection_paper_staff_links()) ? "" : templatereplace("petitioncount", array("petitioncount"=>resurrection_petition_badges($petitions, ($session['user']['superuser'] & SU_EDIT_USERS) != 0)));
		$footer = str_replace("{petitiondisplay}", $pcount, $footer);
		$header = str_replace("{petitiondisplay}", $pcount, $header);
	} else {
		$footer = str_replace("{petitiondisplay}", "", $footer);
		$header = str_replace("{petitiondisplay}", "", $header);
	}
	//output character stats
	$footer=str_replace("{stats}",$charstats,$footer);
	$header=str_replace("{stats}",$charstats,$header);
	// The page's scene banner and the player's race portrait (Phase 5 task 5): through the template's scene and
	// portrait parts.
	$scene = ($shell || !empty($GLOBALS['resurrection_no_picture'])) ? "" : resurrection_scene_html();
	if ($inmain && strpos($header, "{pagescene}") !== false) {
		$header = str_replace("{pagescene}", $scene, $header);
		$scene = "";
	}
	$footer=str_replace("{scene}",$scene,$footer);
	$header=str_replace("{scene}",$scene,$header);
	$portrait = $shell ? "" : resurrection_portrait_html();
	$footer=str_replace("{portrait}",$portrait,$footer);
	$header=str_replace("{portrait}",$portrait,$header);
	// The phone layout (Phase 5 task 8): the compact character header and the bottom tab bar, through the template's
	// phonehead and tabbar parts.
	$header=str_replace("{phonehead}",$shell ? "" : resurrection_phonehead_html(),$header);
	// The strip under the header, for the widths where the character panel is not beside the page (Maintenance task 47).
	if ($player && strpos($header, "{strip}") !== false) {
		$header = str_replace("{strip}", resurrection_strip_html($navcolumn[0] !== ""), $header);
	}
	$footer=str_replace("{tabbar}",$shell ? "" : resurrection_tabbar_html($navcolumn[0] !== ""),$footer);
	// The staff shell's marks (Maintenance task 13): the body's class, the header's Staff mark and the page's own links.
	$staffmark = $shell ? resurrection_staff_shell_mark() : "";
	$header=str_replace(array("{bodyclass}", "{staffmark}", "{pagenav}"), array($shell ? " rz-staff" : "", $staffmark, $pagenav), $header);
	$footer=str_replace(array("{bodyclass}", "{staffmark}", "{pagenav}"), array($shell ? " rz-staff" : "", $staffmark, $pagenav), $footer);
	//do something -- I don't know what
	$header=str_replace("{script}",$script,$header);
	//output view PHP source link
	// 1.1.2 linked its source viewer, source.php, in a popup; it now links the public source (lib/source_link.php).
	require_once("lib/source_link.php");
	$sourcelink = resurrection_source_link();
	$footer=str_replace("{source}",$sourcelink,$footer);
	$header=str_replace("{source}",$sourcelink,$header);
	//output version
	// 1.1.2 showed "Version: $logd_version" here. Resurrection shows its own version and credits that base
	// (src/Version.php; $logd_version stays the base, as the about page shows it).
	require_once __DIR__ . '/../src/Version.php';
	$footer=str_replace("{version}", "Version: " . \Resurrection\Version::display(), $footer);
	// The footer's Credits link, only where about.php is a nav the page allows, and the time to the next new day
	// (Phase 5 task 4).
	$footer=str_replace("{credits}", creditslink(), $footer);
	// A page whose bytes must not depend on when or how fast it was made (account.php, Phase 6 task 13b: every
	// forgot-password response is the same page) shows no time to the next new day and no page-gen line.
	$quiet = defined('RESURRECTION_QUIET_FOOTER');
	$footer=str_replace("{newday}", $quiet ? '' : resurrection_newday_text(), $footer);
	//output page generation time
	$gentime = getmicrotime()-$pagestarttime;
	// A paper counts for nothing in the page statistics, and has no such line.
	if (!$paper) {
		$session['user']['gentime']+=$gentime;
		$session['user']['gentimecount']++;
	}
	// The line is for the staff (Maintenance task 47): an account with the Grotto. 1.1.2 showed it to everyone. A quiet page
	// shows it to no one.
	if ($quiet || $paper || !((int)($session['user']['superuser'] ?? 0) & ~SU_DOESNT_GIVE_GROTTO)) $footer=str_replace("{pagegen}", "", $footer);
	else $footer=str_replace("{pagegen}","Page gen: ".round($gentime,3)."s / ".$dbinfo['queriesthishit']." queries (".round($dbinfo['querytime'],3)."s), Ave: ".round($session['user']['gentime']/$session['user']['gentimecount'],3)."s - ".round($session['user']['gentime'],3)."/".round($session['user']['gentimecount'],3)."",$footer);

	// Nothing after this translates a text for the page.
	$output .= resurrection_translator_line();
	tlschema();

	//clean up spare {fields}s from header and footer (in case they're not used)
	$footer = preg_replace("/{[^} \t\n\r]*}/i","",$footer);
	$header = preg_replace("/{[^} \t\n\r]*}/i","",$header);

	//finalize output
	$output=$header.$output.$footer;
	if ($paper) resurrection_paper_end($output, $saveuser);
	$session['user']['gensize']+=strlen($output);
	// The kept copy of the page (accounts_output): never a secret the page showed once (Phase 6 task 5b, step 0), and
	// never this session's form tokens, only markers badnav.php fills from the session that shows it (Phase 6 task 9).
	$session['output']=resurrection_secret_kept_copy($output);
	// The setup page's frame has no session before a grant (Phase 6 task 5b): nothing to replace then.
	// Nor Mail's count and the MoTD's dot, which are the moment's (Maintenance task 70), nor the feed's number, which is the player's alone (task 97): a
	// marker stands for each.
	$session['output']=\Resurrection\Security\KeptPage::keep($session['output'], $_SESSION ?? [], resurrection_marks_shown());
	// Nor a done note (Maintenance task 48): what it says was done once.
	$session['output']=resurrection_done_note_strip($session['output']);
	// A page that is never kept (account.php, Phase 6 task 13a): saveuser() keeps nothing, the earlier copy stays.
	if (defined('RESURRECTION_NO_KEPT_PAGE')) $session['output']='';
	// The copy is always valid text, as saveuser() stores it (Maintenance task 85).
	$session['output']=mb_scrub($session['output'], 'UTF-8');
	// The page a fight's form gave, told by its own bytes (Maintenance task 52).
	if ($saveuser === true) resurrection_fight_form_page($session['output']);
	if ($saveuser === true && !defined('RESURRECTION_NO_KEPT_PAGE')) resurrection_page_again_keep($session['output']);
	// This session issued the page now kept, so a later replay never issues its actions afresh.
	unset($_SESSION['kept_page_reissue']);
	if ($saveuser === true) {
		saveuser();
	}
	unset($session['output']);
	//this somehow allows some frames to load before the user's navs say it can
	//session_write_close();
	echo $output;
	exit();
}

/**
 * The T's that stand beside no text (maintenance task 91): those of the texts the page has in its buttons, its labels and wherever
 * else it puts a text by itself, in one line at the end of its content that opens with no script, a row each with the T and the
 * text's first words as the page shows them. Nothing where there is none, and none while the T's are off. It is made when
 * nothing on the page is translated any more, its own name last.
 */
function resurrection_translator_line(): string {
	global $translatorloose;
	if (!resurrection_translator_links_on()) return "";
	resurrection_translator_gather();
	if ($translatorloose === array()) return "";
	$name = (string)translate("Texts in This Page's Buttons and Labels", "common");
	resurrection_translator_gather();
	require_once __DIR__ . '/staff_parts.php';
	$rows = "";
	foreach ($translatorloose as $link=>$words) {
		// A text that is all codes, such as a color's, by its codes.
		$said = resurrection_staff_first_words($words, 120);
		if ($said === "") $said = resurrection_staff_first_words($words, 120, true);
		$rows .= "<li>$link<span>" . htmlspecialchars($said, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</span></li>";
	}
	return "<div class='rz-folds rz-loose'><details class='rz-fold'><summary><b>" . resurrection_plain_text($name) . "</b> <span>" . number_format(count($translatorloose))
		. "</span></summary><ul>$rows</ul></details></div>\n";
}

/**
 * This page is the small page (Maintenance task 48): a refusal, or a place that is not there any more. It has no picture,
 * its message stands in a larger text, and its way out is one wide gold button under it: the nav the caller adds next, with
 * addnav() or villagenav(), whole. That nav is not also beside the title, and gets no menu of its own. It is the same nav it
 * would be in the menu: the same address and key, the same one entry in the navs the page allows.
 */
function resurrection_small_page(){
	global $navbysection, $resurrection_small_page;
	// What is there already (a module's header hook may have added a nav) is not the way out.
	$resurrection_small_page = array_map('count', is_array($navbysection) ? $navbysection : array());
	resurrection_page_without_picture();
}

/**
 * This page's picture is another place's than its script's (Maintenance task 51: a day begins in the village). $alt is
 * that place's name.
 */
function resurrection_page_scene(string $scene, string $alt): void {
	$GLOBALS['resurrection_page_scene'] = array($scene, $alt);
}

/** This page has no picture (Maintenance task 48): the small page, and logging out. */
function resurrection_page_without_picture(){
	$GLOBALS['resurrection_no_picture'] = true;
}

/** A paper that has its place's picture all the same (Maintenance task 97): the feed, which is The Crier's Board. Called after paper_header(). */
function resurrection_paper_picture(): void {
	$GLOBALS['resurrection_no_picture'] = false;
}

/** Whether this page is the small page. */
function resurrection_small_page_active(){
	return is_array($GLOBALS['resurrection_small_page'] ?? null);
}

/**
 * Answer an action that is done with a 303 to the page that shows it, so that a reload shows that page and never asks
 * for the action again (Maintenance task 51). As redirect(), but with that status, and the navs the request named itself
 * stay allowed beside $location: a form's own address, so that a second press of the form is refused in the game's frame.
 */
function resurrection_done_go(string $location): never {
	global $session;
	addnav("", $location);
	$session['output'] = "<a href=\"".htmlspecialchars($location, ENT_QUOTES, "UTF-8")."\">".translate_inline("Click here.", "badnav")."</a>";
	restore_buff_fields();
	saveuser();
	header("Location: ".$location, true, 303);
	exit;
}

/**
 * A part of the page that is made last (Maintenance task 53): print what this returns where the part goes. page_footer()
 * calls $ready before it gives any link its key, for the addresses the part needs (addnav('', $address)) and its keys
 * (resurrection_hold_key()), and $html, the part, once everything on the page, a hook's work too, has changed what it
 * changes: a form made there has a token that fits the player as the page saves them. A part whose place is no longer on
 * the page (a refusal drops what was printed) is never made.
 *
 * @param callable(): mixed $ready
 * @param callable(): string $html
 */
function resurrection_made_last(callable $ready, callable $html): string {
	global $resurrection_made_last;
	$resurrection_made_last[] = array('ready'=>$ready, 'html'=>$html);
	return "<!--rz-made-last-".array_key_last($resurrection_made_last)."-->";
}

/**
 * The parts to make last whose place is on the page, by the mark that holds it: in the page's words, or in the battle
 * screen until it is put together.
 *
 * @return array<string, array{ready: callable(): mixed, html: callable(): string}>
 */
function resurrection_last_parts(): array {
	global $output, $resurrection_battle, $resurrection_made_last;
	if (empty($resurrection_made_last)) return array();
	// The battle screen's words, and its buttons, each in its group (Maintenance task 62: the graveyard's forms) or on a foe's
	// card (Maintenance task 89: the forest's targets).
	$held = is_array($resurrection_battle) ? $resurrection_battle : array();
	$page = (string)$output.implode("", array_filter($held, 'is_string'));
	foreach (is_array($held['actions'] ?? null) ? $held['actions'] : array() as $buttons) $page .= implode("", $buttons);
	$page .= implode("", is_array($held['targets'] ?? null) ? $held['targets'] : array());
	$parts = array();
	foreach ($resurrection_made_last as $number=>$part) {
		if (strpos($page, "<!--rz-made-last-$number-->") !== false) $parts["<!--rz-made-last-$number-->"] = $part;
	}
	return $parts;
}

/**
 * What to do next, as links in the page in place of rows of its menu (Maintenance task 53: the two ways on from a loss).
 * Each is an address, its key, its words and a second line under them, or ''; the first is the gold one, across the whole
 * width. The page allows each address and gives it its key as it would a menu's link; a blocked one is not shown. Print
 * what this returns where they go.
 *
 * $form is a form that stands before them as the gold one, made last as resurrection_made_last() takes a part, its two
 * functions (Maintenance task 54: the next master's challenge). With a form that makes nothing the first link is gold.
 *
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $links plain text, already translated
 * @param array{0: callable(): mixed, 1: callable(): string}|null $form
 */
function resurrection_next_links(array $links, ?array $form = null): string {
	return resurrection_made_last(static function () use ($links, $form): void {
		global $accesskeys, $quickkeys;
		if ($form !== null) $form[0]();
		foreach ($links as list($link, $key)) {
			if (is_blocked($link)) continue;
			addnav("", $link);
			if (!empty($accesskeys[strtolower($key)])) continue;
			$accesskeys[strtolower($key)] = 1;
			$quickkeys[$key] = array("go", $link);
		}
	}, static function () use ($links, $form): string {
		global $quickkeys, $session;
		$html = $form === null ? "" : $form[1]();
		foreach ($links as $place=>list($link, $key, $text, $note)) {
			if (is_blocked($link) || empty($session['allowednavs'][$link])) continue;
			$mine = ($quickkeys[$key] ?? null) === array("go", $link);
			$html .= resurrection_next_link(htmlspecialchars($link, ENT_QUOTES, "UTF-8"), $mine ? $key : "", resurrection_next_words($text, $note), $place === 0 && $html === "");
		}
		return $html === "" ? "" : resurrection_template_part("next", array("ways"=>$html));
	});
}

/**
 * One link of what to do next: the gold one across the whole width ($first), or a plain one after it. $link is escaped for
 * HTML, $words resurrection_next_words()'s.
 */
function resurrection_next_link(string $link, string $key, string $words, bool $first): string {
	return resurrection_template_part("nextlink", array("main"=>$first ? " rz-next-main" : "", "class"=>resurrection_button_class($first), "link"=>$link,
		"attributes"=>$key === "" ? "" : " accesskey=\"$key\" aria-keyshortcuts=\"$key\"", "key"=>$key === "" ? "" : resurrection_template_part("nextkey", array("key"=>$key)), "words"=>$words));
}

/**
 * One form of what to do next (Maintenance task 54: the healer's potions, a master's challenge): its button goes once from a
 * page, has the key it asks for, and is the gold one across the whole width ($first) or a plain one. $fields is HTML, the
 * tokens among them; $words resurrection_next_words()'s.
 */
function resurrection_next_form(string $action, string $fields, string $words, string $key = "", bool $first = false): string {
	return resurrection_template_part("nextform", array("main"=>$first ? " rz-next-main" : "", "action"=>htmlspecialchars($action, ENT_QUOTES, "UTF-8"), "fields"=>$fields,
		"class"=>resurrection_button_class($first), "attributes"=>resurrection_button_key($key).resurrection_button_once(), "words"=>$words));
}

/**
 * What to do next is the page's way out (Maintenance task 54: the village): print what this returns where it goes, then add
 * its nav, villagenav()'s say, as resurrection_placed_way() has it. It is the gold button, or a plain one after $before, the
 * place of a form made last (resurrection_made_last()).
 */
function resurrection_next_way(string $before = ""): string {
	return resurrection_template_part("next", array("ways"=>$before.resurrection_placed_way(static function (string $link, string $text, string $attributes) use ($before): string {
		$key = preg_match('/ accesskey="([^"]+)"/', $attributes, $found) === 1 ? $found[1] : "";
		return resurrection_next_link($link, $key, resurrection_next_words($text), $before === "");
	})));
}

/**
 * A second key for a link of this page's menu (Maintenance task 53), when nothing on the page has it: print what this
 * returns anywhere on the page. The link shows its own key alone.
 */
function resurrection_second_key(string $link, string $key): string {
	return resurrection_made_last(static function (): void {}, static function () use ($link, $key): string {
		global $accesskeys, $quickkeys;
		if (!empty($accesskeys[strtolower($key)])) return "";
		foreach ($quickkeys as $action) {
			if ($action[0] !== "go" || preg_replace('/[?&]c=[0-9]+-[0-9]{6}\z/', "", (string)$action[1]) !== $link) continue;
			$accesskeys[strtolower($key)] = 1;
			$quickkeys[$key] = $action;
			break;
		}
		return "";
	});
}

/** What a button or a link of what to do next says: its words, and a second line under them, or ''. Plain text. */
function resurrection_next_words(string $text, string $note = ""): string {
	$text = trim(resurrection_plain_text($text));
	return $note === "" ? resurrection_template_part("nextword", array("text"=>$text))
		: resurrection_template_part("daytwo", array("text"=>$text, "note"=>trim(resurrection_plain_text($note))));
}

/** Where a page's one way on stands among its words, until page_footer() puts it there. */
const RESURRECTION_PLACED_WAY = '<!--rz-way-on-->';

/**
 * This page has one way on, a gold button among its words (Maintenance task 51: a day's pages): print what this returns
 * where it goes, then add its nav with addnav(). As on the small page, it is the same nav it would be in the menu, with
 * its address and its key, and gets no menu of its own.
 *
 * @param callable(string, string, string): string $html the button for an address, plain text, which it escapes,
 *        and a key's attributes; address and attributes are escaped for HTML
 */
function resurrection_placed_way(callable $html): string {
	global $navbysection;
	$GLOBALS['resurrection_placed_way'] = array('before'=>array_map('count', is_array($navbysection) ? $navbysection : array()), 'html'=>$html);
	return RESURRECTION_PLACED_WAY;
}

/** Name the first nav the caller of the small page, or of resurrection_placed_way(), added as its way out, for buildnavs() to hand over. */
function resurrection_small_page_way(){
	global $resurrection_small_page, $resurrection_way_out;
	$nav = resurrection_nav_since($resurrection_small_page ?? $GLOBALS['resurrection_placed_way']['before']);
	$resurrection_way_out = $nav === null ? null : array('link'=>$nav[1], 'label'=>\Resurrection\Ui\WayOut::LEAVE);
}

/**
 * The first nav with a text and an address of its own that the page added since $before, how many each section had then
 * (array_map('count', $navbysection)), as addnav() took it; null with none. A blocked one is none, nor one that opens a popup.
 *
 * @param array<array-key, int> $before
 * @return array<array-key, mixed>|null
 */
function resurrection_nav_since(array $before): ?array {
	global $navbysection;
	foreach (is_array($navbysection) ? $navbysection : array() as $section=>$navs) {
		if (count_viable_navs($section) == 0) continue;
		foreach (array_slice($navs, $before[$section] ?? 0) as $nav) {
			if (!is_array($nav) || !is_string($nav[1] ?? null) || in_array($nav[1], array("", "!!!addraw!!!"), true) || !empty($nav[3]) || is_blocked($nav[1])) continue;
			return $nav;
		}
	}
	return null;
}

/**
 * A nav's words as plain text, as the menu shows them: translated where the nav was added, its key and its colors dropped.
 *
 * @param array<array-key, mixed> $nav a nav as addnav() took it
 */
function resurrection_nav_words(array $nav): string {
	global $navschema, $notranslate;
	$values = is_array($nav[0]) ? array_values($nav[0]) : array($nav[0]);
	$text = (string)array_shift($values);
	if (!in_array(array($nav[0], $nav[1]), is_array($notranslate) ? $notranslate : array(), true)) $text = translate_inline($text, $navschema[$text] ?? false);
	if ($values !== array()) $text = \Resurrection\Compatibility\LegacySprintf::format($text, $values);
	if (substr($text, 1, 1) == "?") $text = substr($text, 2);
	return trim(full_sanitize(holidayize(str_replace("__", "", $text), 'nav')));
}

/**
 * The small page's menu, without its way out, and the way out as the wide button.
 *
 * @param string $navs what buildnavs() built
 * @param array<int, array{row: string, nav: array{link: string, accesskey: string, text: string}, english: string, chosen: bool, label: string|null, link: string}> $leave its ways out
 * @param callable(string, string, string): string $html the button (resurrection_big_link())
 * @return array{0: string, 1: string}
 */
function resurrection_small_page_out($navs, $leave, $html = 'resurrection_big_link'){
	$rows = ""; $button = "";
	foreach ($leave as $way) {
		if ($way['chosen'] && $button === "") $button = $html($way['nav']['link'], trim(full_sanitize((string)$way['nav']['text'])), $way['nav']['accesskey']);
		elseif (!$way['chosen']) $rows .= $way['row'];
	}
	if ($rows !== "") $rows = templatereplace("navhead", array("title"=>resurrection_plain_text(translate_inline(\Resurrection\Ui\WayOut::LEAVE, "nav")))).$rows;
	return array(trim($navs.$rows) === "" ? "" : $navs.$rows, $button);
}

/**
 * One wide gold button that is a link: the way on from the small page, on a game page and in a popup.
 *
 * @param string $href the address, already escaped for HTML
 * @param string $text plain text
 * @param string $attributes further attributes, already escaped (the nav's key)
 */
function resurrection_big_link($href, $text, $attributes = ""){
	return "<div class=\"rz-next\"><a href=\"".$href."\"".rtrim((string)$attributes)." class=\"".resurrection_button_class(true)."\">"
		.htmlspecialchars((string)$text, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8")."</a></div>";
}

/**
 * The staff's petition counts in the Resurrection template's header (Phase 5 task 11): the Accounts and Petitions links
 * (Accounts was the User Editor until Maintenance task 13 renamed the page), then one compact badge a status, in the
 * petition list's order (lib/petition_status.php). New petitions, the ones nobody has taken, are an --accent badge; the
 * others are outlined. Each badge names its status in words. 1.1.2 printed the counts as coloured text separated by bars. A staff page in the staff
 * shell shows none of them: the shell's Petitions entry says the waiting count in words (lib/staff_shell.php).
 *
 * @param array<int, int|string> $petitions the count of each status
 * @param bool $useredit whether the Accounts link shows
 * @return string
 */
function resurrection_petition_badges(array $petitions, $useredit){
	require_once __DIR__ . '/petition_status.php';
	$links = ($useredit ? "<a href='user.php' class='rz-staff-link'>" . resurrection_plain_text(translate_inline("Accounts")) . "</a>" : "")
		. "<a href='viewpetition.php' class='rz-staff-link'>" . resurrection_plain_text(translate_inline("Petitions")) . "</a>";
	$badges = "";
	// Maintenance task 15: each count shows its status's name in words, in the petition list's order (until then the
	// name was for screen readers only, and the badges were eight bare numbers on the screen).
	foreach (resurrection_petition_status_names() as $status => $name) {
		$count = (int)($petitions[$status] ?? 0);
		$label = resurrection_plain_text($name);
		$badges .= "<span class='rz-badge rz-petition-badge" . ($status === 0 ? " rz-petition-unhandled" : "") . "'><span class='rz-petition-badge-name'>$label</span> $count</span>";
	}
	return "<span class='rz-staff-links'>$links</span> <span class='rz-petition-badges'>$badges</span>";
}

/**
 * Page header for popup windows: the translator's tool, and a host's own module that opens in a window. A page that opens in
 * the game's own tab and stays outside forced navigation is a paper (paper_header(), Maintenance task 70).
 *
 * @param string $title The title of the popup window
 */
function popup_header($title="Legend of the Green Dragon"){
	global $header, $template;

	translator_setup();
	prepare_template();

	modulehook("header-popup");

	$arguments = func_get_args();
	if (!$arguments || count($arguments) == 0) {
		$arguments = array("Legend of the Green Dragon");
	}
	$title = call_user_func_array("sprintf_translate", $arguments);
	$title = holidayize($title,'title');

	$header = $template['popuphead'];
	$header = str_replace("{title}", $title, $header);
	// The icons (Phase 6 task 17) and the page behaviors (Phase 6 task 3): a popup's confirmations, previews and warnings too.
	$header = str_replace("{headscript}", resurrection_icon_links() . resurrection_behaviors_script(), $header);
	$header .= resurrection_template_notice();
}

/**
 * Ends page generation for popup windows.  Saves the user account info - doesn't update page generation stats
 *
 * $saveuser false writes nothing to the account: a refusal that never did (resurrection_refuse_popup(), Maintenance
 * task 48).
 */
function popup_footer($saveuser=true){
	global $output,$nestedtags,$header,$session,$y2,$z2,$copyright, $template, $baseaccount;

	while (list($key,$val)=resurrection_array_next($nestedtags)){
		if ($nestedtags[$key] === true) $output.="</$key>";
		unset($nestedtags[$key]);
	}

	$footer = $template['popupfoot'];

	// Pass the script file down into the footer so we can do something if
	// we need to on certain pages (much like we do on the header.
	// Problem is 'script' is a valid replacement token, so.. use an
	// invalid one which we can then blow away.
	$replacementbits = modulehook("footer-popup",array());
	//output any template part replacements that above hooks need
	reset($replacementbits);
	while (list($key,$val)=resurrection_array_next($replacementbits)){
		$header = str_replace("{".$key."}","{".$key."}".join("",$val),$header);
		$footer = str_replace("{".$key."}","{".$key."}".join("",$val),$footer);
	}

	$z = $y2^$z2;
	$footer = str_replace("{".($z)."}",$$z, $footer);

	//clean up spare {fields}s from header and footer (in case they're not used)
	$footer = preg_replace("/{[^} \t\n\r]*}/i","",$footer);
	$header = preg_replace("/{[^} \t\n\r]*}/i","",$header);

	// What the player just did (Maintenance task 48): one line at the top, once.
	if ($saveuser === true) $output = resurrection_done_note_take() . $output;
	$output .= resurrection_translator_line();
	$output=$header.$output.$footer;
	// A popup page (translatortool.php; the mail, the Message of the day and the petition until Maintenance task 70) runs
	// outside forced navigation and needs no navs of its own, so it keeps the navs the game page allowed exactly as they
	// were: opening one never changes what the game page allows. 1.1.2 saved the navs a popup added (the MoTD commentary's refresh
	// links) into the game page's allowed navs (Phase 5 task 4).
	if (OVERRIDE_FORCED_NAV && isset($baseaccount['allowednavs'])) {
		$session['allowednavs'] = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs']);
	}
	if ($saveuser === true) saveuser();
	session_write_close();
	echo $output;
	exit();
}

// ---------------------------------------------------------------------------------------------------------------------
// Papers (Maintenance task 70, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Papers"): the mail, the Message of
// the day, the petition and the help are pages of the game, in its frame and in the same tab, and stay outside forced
// navigation: opening one, and whatever is done there, changes nothing of the page the player left.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Whether an address is one of the game's papers. Every link to one is an ordinary link (private_addnav()), and a refusal of
 * one is drawn in the papers' frame.
 */
function resurrection_paper_address(string $link): bool {
	// A player's page too, from everywhere since Maintenance task 98.
	if (preg_match('/\A(?:\.\/)?(?:mail|motd|petition|feed|bio)\.php(?=[?#]|\z)/', $link) === 1) return true;
	if (preg_match('/\A(?:\.\/)?runmodule\.php\?([^#]*)/', $link, $found) !== 1) return false;
	// Multiple Cities' part of the help.
	parse_str($found[1], $query);
	return ($query['module'] ?? null) === 'cities' && ($query['op'] ?? null) === 'faq';
}

/** Whether this request's page is a paper: it called paper_header(). */
function resurrection_paper_active(): bool {
	return !empty($GLOBALS['resurrection_paper']);
}

/**
 * Page header for a paper: a page in the game's frame that stays outside forced navigation. The page must have
 * OVERRIDE_FORCED_NAV (a module: override_forced_nav), and end with paper_footer(). It takes what page_header() takes, runs
 * what page_header() runs, and the header-popup hook, which these pages ran when they were windows. It has no menu and no
 * picture; the way out is paper_footer()'s.
 *
 * @param array|string $title
 */
function paper_header(){
	$GLOBALS['resurrection_paper'] = true;
	page_header(...func_get_args());
	resurrection_page_without_picture();
	modulehook("header-popup");
}

/**
 * Ends a paper: page_footer(), but what it saves of the account is what popup_footer() saved, never the kept page, the links
 * the player may follow or the page they go back to, and the page counts for nothing in the page statistics.
 *
 * The way out beside the title is "Back to the Game", to badnav.php, which shows the page the player left; for a visitor
 * "Home". A page that named another (resurrection_way_out()) has that one. $saveuser false writes nothing to the account.
 */
function paper_footer($saveuser=true){
	global $session, $resurrection_way_out;
	if (!is_array($resurrection_way_out ?? null)) {
		if (!empty($session['loggedin'])) resurrection_way_out("badnav.php", "Back to the Game");
		else resurrection_way_out("home.php", "Home");
	}
	page_footer($saveuser);
}

/**
 * The end of a paper's page_footer(): it keeps no copy, and the links the page the player left allows stay exactly as they
 * were, as on a window (popup_footer()). The first replay after signing in stays to come, too.
 */
function resurrection_paper_end(string $output, bool $saveuser): never {
	global $session, $baseaccount;
	if (isset($baseaccount['allowednavs'])) $session['allowednavs'] = \Resurrection\Security\NavigationState::read($baseaccount['allowednavs']);
	unset($session['output']);
	if ($saveuser === true) saveuser();
	session_write_close();
	echo $output;
	exit();
}

/**
 * What a module printed for a page of the game, on a paper (Maintenance task 97: a player's page, lib/player_page.php): a paper allows no link of its own, so a form and a
 * button that lead into the game are left out, and a link in the words is its words. One to another paper, to a place on the page and out of the game stays.
 */
function resurrection_paper_words(string $html): string {
	$leads = static fn (string $link): bool => preg_match('/\A(?:[a-z][a-z0-9+.-]*:|\/\/|#)/i', $link = html_entity_decode($link, ENT_QUOTES, 'UTF-8')) !== 1 && !resurrection_paper_address($link);
	$html = (string)preg_replace_callback('/<form\b[^>]*\baction=(["\'])(.*?)\1[^>]*>.*?<\/form>/is', static fn (array $form): string => $leads($form[2]) ? '' : $form[0], $html);
	return (string)preg_replace_callback('/<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
		static fn (array $link): string => !$leads($link[2]) ? $link[0] : (preg_match('/\bclass=(["\'])(?:[^"\']*\s)?button\b/i', substr($link[0], 0, (int)strpos($link[0], '>'))) === 1 ? '' : '<span>' . $link[3] . '</span>'), $html);
}

/** Whether the page the player left allows both links of the staff's petition counts, so that a paper may show them. */
function resurrection_paper_staff_links(): bool {
	global $session, $baseaccount;
	$allowed = isset($baseaccount['allowednavs']) ? \Resurrection\Security\NavigationState::read($baseaccount['allowednavs']) : array();
	return !empty($allowed['viewpetition.php']) && (!($session['user']['superuser'] & SU_EDIT_USERS) || !empty($allowed['user.php']));
}

/**
 * page_footer() on a paper: the menu holds nothing but the way out, whatever a hook that runs on every page added. Its links
 * would lead nowhere, since a paper allows no link of its own.
 */
function resurrection_paper_navs(): void {
	global $navbysection, $navschema, $notranslate, $accesskeys, $quickkeys, $resurrection_nav_map, $resurrection_way_out;
	$accesskeys = array();
	$quickkeys = array();
	$resurrection_nav_map = null;
	// An ordinary nav, so that a template without a place beside the title has it in the menu.
	$nav = array($resurrection_way_out['label'], $resurrection_way_out['link']);
	$notranslate[] = $nav;
	$navschema[\Resurrection\Ui\WayOut::LEAVE] ??= "nav";
	$navbysection = array(\Resurrection\Ui\WayOut::LEAVE=>array($nav));
}

$charstat_info = array();
$last_charstat_label = "";
/**
 * Resets the character stats array
 *
 */
function wipe_charstats(){
	global $charstat_info, $last_charstat_label;
	$last_charstat_label = "";
	$charstat_info = array();
}

/**
 * Add a attribute and/or value to the character stats display
 *
 * @param string $label The label to use
 * @param mixed $value (optional) value to display
 */
function addcharstat($label, $value=false) {
	global $charstat_info, $last_charstat_label;
	if ($value === false) {
		if (!isset($charstat_info[$label]))
			$charstat_info[$label] = array();
		$last_charstat_label=$label;
	} else {
		if ($last_charstat_label=="") {
			$last_charstat_label = "Other Info";
			addcharstat($last_charstat_label);
		}
		$charstat_info[$last_charstat_label][$label]=$value;
	}
}

/**
 * Returns the character stat related to the category ($cat) and the label
 *
 * @param string $cat The relavent category for the stat
 * @param string $label The label of the character stat
 * @return mixed The value associated with the stat
 */
function getcharstat($cat, $label) {
	global $charstat_info;
	return $charstat_info[$cat][$label];
}

/**
 * Sets a value to the passed category & label for character stats
 *
 * @param string $cat The category for the char stat
 * @param string $label The label associated with the value
 * @param mixed $val The value of the attribute
 */
function setcharstat($cat, $label, $val) {
	global $charstat_info, $last_charstat_label;
	if (!isset($charstat_info[$cat][$label])) {
		$oldlabel = $last_charstat_label;
		addcharstat($cat);
		addcharstat($label, $val);
		$last_charstat_label = $oldlabel;
	} else {
		$charstat_info[$cat][$label] = $val;
	}
}

/**
 * Returns output formatted character stats
 *
 * @param array $buffs
 * @return string
 */
function getcharstats($buffs){
	//returns output formatted character statistics.
	global $charstat_info;
	$charstat_str = templatereplace("statstart");
	reset($charstat_info);
	foreach ($charstat_info as $label=>$section) {
		if (count($section)) {
			$arr = array("title"=>translate_inline($label));
			$sectionhead = templatereplace("stathead", $arr);
			reset($section);
			foreach ($section as $name=>$val) {
				if ($name==$label){
					// when the section and stat name are equal, use
					// 'statbuff' template piece.
					$a2 = array("title"=>translate_inline("`0$name"),
							"value"=>"`^$val`0");
					$charstat_str .= templatereplace("statbuff", $a2);
				}else{
					// A player's name as text, its codes rendered and its HTML escaped (Phase 6 task 28).
					if ($label == "Vital Info" && $name == "Name") $val = resurrection_appoencode_closed((string)$val);
					$a2 = array("title"=>translate_inline("`&$name`0"),
							"value"=>"`^$val`0");
					$charstat_str .= $sectionhead.templatereplace("statrow", $a2);
					$sectionhead = "";
				}
			}
		}
	}
	$charstat_str .= templatereplace("statbuff",
			array("title"=>translate_inline("`0Buffs"),"value"=>$buffs));
	$charstat_str .= templatereplace("statend");
	return appoencode($charstat_str,true);
}

/**
 * Returns the value associated with the section & label.  Returns an empty string if the stat isn't set
 *
 * @param string $section The character stat section
 * @param string $title The stat display label
 * @return mixed The value associated with the stat
 */
function getcharstat_value($section,$title){
	global $charstat_info;
	if (isset($charstat_info[$section][$title])){
		return $charstat_info[$section][$title];
	}else{
		return "";
	}
}

/**
 * A name as the character panel shows it (maintenance task 86): a weapon's, an armor's, an animal's, a buff's, a
 * companion's, the race or the home city, shown the way the talk shows one (resurrection_comment_markup()), so that its
 * color codes work, what it opens is closed at its end, and every character shows as typed. The layout codes (`c, `>,
 * `< and `H) are closed here too. Braces are kept from page_footer(), which takes out what is left between a pair of
 * them. The answer holds no backtick, so printing it again changes nothing.
 *
 * @param mixed $name text with color codes
 */
function resurrection_charpanel_name($name): string {
	require_once __DIR__ . '/commentary.php';
	$html = resurrection_comment_markup((string)$name);
	foreach (array('span', 'div') as $tag) {
		$html .= str_repeat("</$tag>", max(0, substr_count($html, "<$tag") - substr_count($html, "</$tag>")));
	}
	// An "&" before a space is left as it was: it shows the same, and the shipped bows keep their bytes.
	$html = preg_replace('/&amp;(?=\s)/', '&', $html);
	return str_replace(array('{', '}'), array('&#123;', '&#125;'), $html);
}

/** The words of a shown row, to find a picture by (maintenance task 86). */
function resurrection_charpanel_plain($row): string {
	return html_entity_decode(strip_tags((string)$row), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Returns the current character stats or (if the character isn't logged in) the currently online players
 * Hooks provided:
 *		charstats
 *
 * @return array The current stats for this character or the list of online players
 */
function charstats(){
	global $session, $playermount, $companions, $charstat_info;

	wipe_charstats();

	$u =& $session['user'];

	if ($session['loggedin']){
		$u['hitpoints']=round($u['hitpoints'],0);
		$u['experience']=round($u['experience'],0);
		$u['maxhitpoints']=round($u['maxhitpoints'],0);
		$spirits=array(-6=>"Resurrected",-2=>"Very Low",-1=>"Low","0"=>"Normal",1=>"High",2=>"Very High");
		if ($u['alive']){ }else{ $spirits[(int)$u['spirits']] = "DEAD"; }
		//calculate_buff_fields();
		reset($session['bufflist']);
		$atk=$u['attack'];
		$def=$u['defense'];
		$buffs = "";
		while (list($key,$val)=resurrection_array_next($session['bufflist'])){
			if (isset($val['suspended']) && $val['suspended']) continue;
			if (isset($val['atkmod'])) {
				$atk *= $val['atkmod'];
			}
			if (isset($val['defmod'])) {
				$def *= $val['defmod'];
			}
			// Short circuit if the name is blank
			if ($val['name'] > "" || $session['user']['superuser'] & SU_DEBUG_OUTPUT){
				tlschema($val['schema']);
				if ($val['name']=="")
					$val['name'] = "DEBUG: {$key}";
				if (is_array($val['name'])) {
					$val['name'][0] = str_replace("`%","`%%",$val['name'][0]);
					$val['name']=call_user_func_array("sprintf_translate", $val['name']);
				} else { //in case it's a string
					$val['name']=translate_inline($val['name']);
				}
				// Crazy Audrey's module stores its buff's name already written for a page (modules/crazyaudrey.php); read
				// it back as the host typed it, as the module's own page does.
				if ($val['schema'] === 'module-crazyaudrey') $val['name'] = html_entity_decode($val['name'], ENT_QUOTES, 'UTF-8');
				// The name as the panel shows one (maintenance task 86).
				$val['name'] = resurrection_charpanel_name($val['name']);
				if ($val['rounds']>=0){
					// We're about to sprintf, so, let's makes sure that
					// `% is handled.
					//$n = translate_inline(str_replace("`%","`%%",$val['name']));
					$b = translate_inline("`#%s `7(%s rounds left)`n","buffs");
					$b = sprintf($b, $val['name'], $val['rounds']);
					$buffs.=appoencode($b, true);
				}else{
					$buffs.= appoencode("`#{$val['name']}`n",true);
				}
				tlschema();
			}
		}
		$atk = round($atk, 2);
		$def = round($def, 2);
		// Attack and defense with the buffs, as numbers, for the new template's panel.
		$modded = array("attack"=>$atk, "defense"=>$def);
		if ($atk < $u['attack']){
			$atk = round($u['attack'],1)."`\$".round($atk-$u['attack'],1);
		}else if($atk > $u['attack']){
			$atk = round($u['attack'],1)."`@+".round($atk-$u['attack'],1);
		} else {
			// They are equal, display in the 1 signifigant digit format.
			$atk = round($atk,1);
		}
		if ($def < $u['defense']){
			$def = round($u['defense'],1)."`\$".round($def-$u['defense'],1);
		}else if($def > $u['defense']){
			$def = round($u['defense'],1)."`@+".round($def-$u['defense'],1);
		} else {
			// They are equal, display in the 1 signifigant digit format.
			$def = round($def, 1);
		}

		addcharstat("Vital Info");
		addcharstat("Name", $u['name']);
		addcharstat("Level", "`b".$u['level'].check_temp_stat("level",1)."`b");
		if ($u['alive']) {
			addcharstat("Hitpoints", $u['hitpoints'].check_temp_stat("hitpoints",1).
									"`0/".$u['maxhitpoints'].check_temp_stat("maxhitpoints",1));
			addcharstat("Turns", $u['turns'].check_temp_stat("turns",1));
			addcharstat("Attack", $atk.check_temp_stat("attack",1));
			addcharstat("Defense", $def.check_temp_stat("defense",1));
		} else {
			$maxsoul = $u['level'] * 5 + 50;
			addcharstat("Soulpoints", $u['soulpoints'].check_temp_stat("soulpoints",1)."`0/".$maxsoul);
			addcharstat("Torments", $u['gravefights'].check_temp_stat("gravefights",1));
			addcharstat("Psyche", 10+round(($u['level']-1)*1.5));
			addcharstat("Spirit", 10+round(($u['level']-1)*1.5));
		}
		addcharstat("Spirits", translate_inline("`b".$spirits[(int)$u['spirits']]."`b"));
		if ($u['race'] != RACE_UNKNOWN) {
			addcharstat("Race", resurrection_charpanel_name(translate_inline($u['race'],"race")));
		}else {
			addcharstat("Race", resurrection_charpanel_name(translate_inline(RACE_UNKNOWN,"race")));
		}
		if (count($companions)>0) {
			addcharstat("Companions");
			$labelled = array();
			foreach ($companions as $name=>$companion) {
				if ($companion['hitpoints'] > 0 ||(isset($companion['cannotdie']) && $companion['cannotdie'] == true)) {
					if ($companion['hitpoints']<0) {
						$companion['hitpoints'] = 0;
					}
					if($companion['hitpoints']<$companion['maxhitpoints']) {
						$color = "`\$";
					}else{
						$color = "`@";
					}
					if (isset($companion['suspended']) && $companion['suspended'] == true) {
						$suspcode = "`7 *";
					} else {
						$suspcode = "";
					}
					// The row's label is the name as the panel shows it (maintenance task 86), so a host's translation
					// of it, which the panel looked up as it drew the row until then, is looked up here.
					$written = "`&".$companion['name']."`0";
					$translated = translate_inline($written);
					$label = resurrection_charpanel_name($translated === $written ? $companion['name'] : $translated);
					// Two names that show alike keep a row each.
					while (isset($labelled[$label]) && $labelled[$label] !== (string)$companion['name']) $label .= " ";
					$labelled[$label] = (string)$companion['name'];
					addcharstat($label, $color.($companion['hitpoints'])."`7/`&".($companion['maxhitpoints'])."$suspcode`0");
				}
			}
		}
		addcharstat("Personal Info");
		if ($u['alive']) {
			addcharstat("Gold", $u['gold'].check_temp_stat("gold",1));
		} else {
			addcharstat("Favor", $u['deathpower'].check_temp_stat("deathpower",1));
		}
		addcharstat("Gems", $u['gems'].check_temp_stat("gems",1));
		addcharstat("Experience", $u['experience'].check_temp_stat("experience",1));
		addcharstat("Equipment Info");
		addcharstat("Weapon", resurrection_charpanel_name($u['weapon']));
		addcharstat("Armor", resurrection_charpanel_name($u['armor']));
		if ($u['hashorse'])
			addcharstat("Creature", resurrection_charpanel_name($playermount['mountname']));

		// The new template's panel (Phase 5 task 7) renders from the numbers; it needs the rows as charstats() set
		// them, to tell the rows a module added or changed from its own.
		$standard = $charstat_info;

		modulehook("charstats");

		// The panel (Phase 5 task 7). 1.1.2's label and value rows (getcharstats(), which stays for modules) were kept
		// for the 1.1.2 skins until Phase 5 task 15.
		$charstat = resurrection_charpanel($standard, $buffs, $spirits, $modded);

		if (!is_array($session['bufflist'])) $session['bufflist']=array();
		return $charstat;
	}else{
		$ret = "";
		if ($ret = datacache("charlisthomepage")){

		}else{
			$onlinecount=0;
			// If a module wants to do it's own display of the online chars,
			// let it.
			$list = modulehook("onlinecharlist", array());
			if (isset($list['handled']) && $list['handled']) {
				$onlinecount = $list['count'];
				$ret = $list['list'];
			} else {
				$sql="SELECT name,alive,location,sex,level,laston,loggedin,lastip,uniqueid FROM " . db_prefix("accounts") . " WHERE locked=0 AND loggedin=1 AND laston>'".date("Y-m-d H:i:s",strtotime("-".getsetting("LOGINTIMEOUT",900)." seconds"))."' ORDER BY level DESC";
				$result = db_query($sql);
				// A heading, then a name a line (Maintenance task 47; 1.1.2: "Online Characters (6 players):" in bold, then
				// the names with line breaks between them).
				$plain = function ($text) { return htmlspecialchars(trim(full_sanitize((string)$text)), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"); };
				$ret.="<h2 class=\"rz-playing\">".$plain(sprintf(translate_inline("Playing Now (%s)"), db_num_rows($result)))."</h2>";
				$names = "";
				while ($row = db_fetch_assoc($result)) {
					// In the page's text color, with their own codes (Maintenance task 57; 1.1.2's yellow until then).
					$names.="<li>".resurrection_appoencode_closed((string)$row['name'])."</li>";
					$onlinecount++;
				}
				db_free_result($result);
				if ($onlinecount==0) $ret.="<p class=\"rz-playing-none\">".$plain(translate_inline("None"))."</p>";
				else $ret.="<ul class=\"rz-playing-names\">$names</ul>";
			}
			savesetting("OnlineCount",$onlinecount);
			savesetting("OnlineCountLast",strtotime("now"));
			updatedatacache("charlisthomepage",$ret);
		}
		return $ret;
	}
}
/**
 * Loads the template: templates/resurrection.htm, the game's one template (Phase 5 task 15). 1.1.2 loaded the named
 * skin, falling back to the defaultskin setting and then jade.htm; the skins are gone, so the name is not read. The
 * parameter stays for callers (modules) that pass one.
 *
 * @param string $templatename Ignored (1.1.2: the skin's file name)
 * @return array The template split into the sections defined by <!--!
 * @see Templates
 * @todo Template Help
 */
function loadtemplate($templatename = "resurrection.htm"){
	// A missing or unreadable file gives the safe frame (Phase 5 close-out), never a warning.
	if (!is_file("templates/resurrection.htm") || !is_readable("templates/resurrection.htm")) {
		require_once __DIR__ . '/../src/Ui/SafeFrame.php';
		return \Resurrection\Ui\SafeFrame::parts();
	}
	$template = array();
	$fulltemplate = file_get_contents("templates/resurrection.htm");
	$fulltemplate = explode("<!--!",$fulltemplate);
	while (list($key,$val)=resurrection_array_next($fulltemplate)){
		$fieldname=substr($val,0,strpos($val,"-->"));
		if ($fieldname!=""){
			$template[$fieldname]=substr($val,strpos($val,"-->")+3);
			modulehook("template-{$fieldname}",
					array("content"=>$template[$fieldname]));
		}
	}
	return $template;
}

/**
 * The player's mail as data: unread ("new") and read ("old") message counts. maillink() builds the header link from
 * them, so the count never has to be read back out of the translated sentence (Phase 5 task 4).
 *
 * @return array{new: int, old: int}
 */
function maillink_counts(){
	global $session;
	$sql = "SELECT sum(if(seen=1,1,0)) AS seencount, sum(if(seen=0,1,0)) AS notseen FROM " . db_prefix("mail") . " WHERE msgto=\"".$session['user']['acctid']."\"";
	$result = db_query_cached($sql,"mail-{$session['user']['acctid']}",86400);
	$row = db_fetch_assoc($result);
	db_free_result($result);
	return array('new'=>(int)($row['notseen'] ?? 0), 'old'=>(int)($row['seencount'] ?? 0));
}

/**
 * Returns the header's mail link: an envelope icon, an unread-count badge (none at zero) and the full "N new, M old"
 * sentence as its accessible name. Highlighted (hotmotd) while there is unread mail.
 *
 * 1.1.2 printed the sentence as the link text. The sentence keeps its translation key ("Ye Olde Mail: %s new, %s old",
 * common); the short visible label "Mail" is a new key in common.
 *
 * @return string The formatted mail link
 */
function maillink(){
	$counts = maillink_counts();
	$label = sprintf(translate_inline("Ye Olde Mail: %s new, %s old", 'common'), $counts['new'], $counts['old']);
	return resurrection_mark_shown('mail', resurrection_header_control('mail.php', 'mail', translate_inline("Mail", 'common'), $label,
		$counts['new'] > 0 ? (string)$counts['new'] : null, $counts['new'] > 0));
}

/** The feed's icon, two speech bubbles, on a field of 24 by 24. */
const RESURRECTION_FEED_ICON = "<path d='M3.5 4.5h12v8.5H9l-3.5 3V13h-2z'/><path d='M18.5 8.5h2V17h-2v3L15 17h-4.5'/>";

/** What the feed's button and tab say of the replies a player has not seen, for a screen reader: "Feed: 2 new replies", or "Feed" with none. */
function resurrection_feed_label(int $new): string {
	if ($new < 1) return (string)translate_inline("Feed", 'common');
	return (string)($new === 1 ? translate_inline("Feed: 1 new reply", 'common') : sprintf(translate_inline("Feed: %s new replies", 'common'), $new));
}

/**
 * How many new replies the player has (resurrection_replies_new(), lib/posts.php), asked once a page (Maintenance task 98): the header, the footer, a phone's tab and the
 * feed's own tab all say it. A page that marks them read asks again (resurrection_replies_read()).
 */
function resurrection_feed_new(): int {
	global $session;
	require_once __DIR__ . '/posts.php';
	$uid = (int)($session['user']['acctid'] ?? 0);
	$asked = $GLOBALS['resurrection_feed_new'] ?? null;
	if (!is_array($asked) || $asked[0] !== $uid) $asked = $GLOBALS['resurrection_feed_new'] = array($uid, resurrection_replies_new());
	return $asked[1];
}

/** Whether this page is the feed itself, whose button and tab are the marked ones. A player's page, whose posts are the feed's too, isn't. */
function resurrection_feed_here(): bool {
	return ($GLOBALS['resurrection_feed_page']['tab'] ?? 'player') !== 'player';
}

/**
 * Returns the header's button to the feed (Maintenance task 97, feed.php), before Mail's: how many new replies the player has in Mail's circle, gold while
 * there are any (resurrection_replies_new(), lib/posts.php). On the feed itself it is the marked one.
 *
 * The number is the player's alone, since a block changes it: the kept page and the last page staff see have the button without it.
 *
 * @return string The formatted feed link
 */
function feedlink(){
	$new = resurrection_feed_new();
	$here = resurrection_feed_here();
	$made = static fn (int $new): string => str_replace("<a href='feed.php'", "<a href='feed.php'".($here ? " aria-current='page'" : ""),
		resurrection_header_control('feed.php', 'feed', translate_inline("Feed", 'common'), resurrection_feed_label($new), $new > 0 ? (string)$new : null, $new > 0));
	return resurrection_mark_shown('feed', $made($new), $made(0));
}

/**
 * The feed's tab at the bottom of a phone (Maintenance task 97), where Talk was: a link to the page, where the other tabs jump on this one. Its number is in
 * the kept page no more than the button's. A template from before it (a host's own) has its tab made from the part that jumps.
 */
function resurrection_feed_tab(): string {
	$new = resurrection_feed_new();
	$here = resurrection_feed_here();
	$made = static function (int $new) use ($here): string {
		global $template;
		$escape = static fn (string $text): string => htmlspecialchars(trim((string)full_sanitize($text)), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
		$icon = strpos($template['tab'] ?? '', '{icon}') !== false;
		$number = $new > 0 ? "<span class='rz-tabmark' aria-hidden='true'>".$new."</span>" : "";
		$label = $escape((string)translate_inline("Feed", 'common'));
		// The number stands at the icon; what it says is for a screen reader, in the tab's words.
		if ($new > 0) $label = "<span aria-hidden='true'>".$label."</span><span class='rz-sr'>".$escape(resurrection_feed_label($new))."</span>".($icon ? "" : " ".$number);
		$parts = array("target"=>"rz-feed-page", "link"=>"feed.php", "current"=>$here ? " aria-current=\"page\"" : "", "label"=>$label);
		if ($icon) $parts["icon"] = resurrection_tab_icon("rz-feed-page").$number;
		return str_replace('href="#rz-feed-page"', 'href="feed.php"'.($here ? " aria-current=\"page\"" : ""), resurrection_template_part("tab", $parts));
	};
	return resurrection_mark_shown('feedtab', $made($new), $made(0));
}

/**
 * A header control that says something of the moment, remembered as this request showed it, for the kept copy's marker. $keep is what the copy has of it,
 * where that is another thing.
 */
function resurrection_mark_shown(string $mark, string $html, ?string $keep = null): string {
	resurrection_marks_shown(array($html=>$keep === null ? $mark : array($mark, $keep)));
	return $html;
}

/**
 * The marks this request's page shows: Mail's control, the MoTD's and the feed's two, each by its HTML. With $add, adds to them.
 *
 * @param array<string, string|array{0: string, 1: string}> $add
 * @return array<string, string|array{0: string, 1: string}>
 */
function resurrection_marks_shown(array $add = array()): array {
	static $shown = array();
	return $shown += $add;
}

/**
 * The marks as they are now, for a kept page that is shown again (\Resurrection\Security\KeptPage::replay(), Maintenance task
 * 70): the same controls, asked as page_footer() asks them.
 *
 * @return array<string, string>
 */
function resurrection_marks_now(): array {
	global $session;
	$result = db_query("SELECT motddate FROM " . db_prefix("motd") . " ORDER BY motditem DESC LIMIT 1");
	resurrection_motd_mark(db_fetch_assoc($result));
	db_free_result($result);
	tlschema("common");
	$marks = array('feed'=>feedlink(), 'feedtab'=>resurrection_feed_tab(), 'mail'=>maillink(), 'motd'=>motdlink());
	tlschema();
	return $marks;
}

/**
 * Whether the newest item of the Message of the day is one the player has not read, as motdlink() says it.
 *
 * @param array<string, mixed>|false|null $row the newest item's motddate, if there is one
 */
function resurrection_motd_mark($row): void {
	global $session;
	$session['needtoviewmotd'] = $row && isset($session['user']['lastmotd']) &&
		($row['motddate']>$session['user']['lastmotd']) && $session['user']['loggedin'] ? true : false;
}

/**
 * Returns the header's MoTD link: a scroll icon, and while an MoTD item is unread a dot badge and the hotmotd class.
 * The unread mark replaces 1.1.2's automatic MoTD popup (Phase 5 task 4).
 *
 * @return string The formatted MOTD link
 */
function motdlink(){
	global $session;
	$unread = !empty($session['needtoviewmotd']);
	$label = translate_inline("MoTD");
	return resurrection_mark_shown('motd', resurrection_header_control('motd.php', 'motd', $label, $unread ? translate_inline("MoTD (unread)") : $label,
		$unread ? '' : null, $unread));
}

/**
 * Returns the header's petition link: a help icon and the label "Petition for Help" (1.1.2's text and key).
 *
 * @return string The formatted petition link
 */
function petitionlink(){
	$label = translate_inline("Petition for Help");
	return resurrection_header_control('petition.php', 'petition', $label, $label, null, false);
}

/**
 * One header control: an ordinary link to a paper (feed.php, mail.php, motd.php or petition.php) that opens in the same tab
 * (Maintenance task 70; until then a new tab, and on a desktop 1.1.2's small window). The game page and the navigation it
 * allows stay as they were: a paper is outside forced navigation, and its "Back to the Game" shows that page again.
 *
 * @param string $page The paper's address
 * @param string $kind feed, mail, motd or petition: the icon and the CSS class
 * @param string $text The visible label (hidden on a phone)
 * @param string $label The accessible name: aria-label and title
 * @param string|null $badge The badge: a count, '' for a dot, null for none
 * @param bool $hot Highlighted (1.1.2's hotmotd class)
 * @return string
 */
function resurrection_header_control($page, $kind, $text, $label, $badge, $hot){
	static $icons = array(
		'feed'=>RESURRECTION_FEED_ICON,
		'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5 12 13l8.5-6.5"/>',
		'motd'=>'<path d="M7 4h11a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6"/><path d="M7 4a2 2 0 0 0-2 2v12a2 2 0 0 1-2 2h3"/><path d="M9 9h7M9 13h7M9 17h4"/>',
		'petition'=>'<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6"/><path d="M12 17.2v.1"/>',
	);
	$charset = getsetting("charset", "ISO-8859-1");
	$label = htmlentities(full_sanitize($label), ENT_QUOTES | ENT_SUBSTITUTE, $charset);
	$text = htmlentities(full_sanitize($text), ENT_QUOTES | ENT_SUBSTITUTE, $charset);
	$out = "<a href='$page' class='rz-control rz-control-$kind ".($hot ? "hotmotd" : "motd")."'"
		." aria-label='$label' title=\"$label\">"
		."<svg class='rz-icon' width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8'"
		." stroke-linecap='round' stroke-linejoin='round' aria-hidden='true' focusable='false'>{$icons[$kind]}</svg>"
		."<span class='rz-control-label'>$text</span>";
	if ($badge !== null) {
		$out .= $badge === '' ? "<span class='rz-badge rz-badge-dot' aria-hidden='true'></span>"
			: "<span class='rz-badge' aria-hidden='true'>".(int)$badge."</span>";
	}
	return $out."</a>";
}

/**
 * The footer's Credits link to about.php, only where following it is allowed: always for a visitor who is not signed
 * in (about.php allows anonymous visits), and for a signed-in player only on a page that allows about.php as a nav
 * (home and news do). Elsewhere it is left out, so it never causes a bad nav or lets a player leave a fight or a
 * forced page. The link uses the exact nav the page allowed. The 1.1.2 credit line itself ({copyright}) is on every
 * page regardless (Phase 5 task 4).
 *
 * @return string
 */
/**
 * The verify prompt for this page (lib/account_verify.php, resurrection_account_verify_prompt()): its link is the
 * page's own Preferences nav, so it shows only where the page already lets the player go to Preferences, and its
 * Dismiss form posts to prefs.php?op=dismissverify, which the page then allows.
 */
function resurrection_verify_prompt_html(){
	global $session;
	$nav = null;
	foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $allowed) {
		if ($allowed === 'prefs.php' || preg_match('/\Aprefs\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$allowed)) { $nav = (string)$allowed; break; }
	}
	if ($nav === null || (string)($session['user']['emailaddress'] ?? '') === '') return "";
	require_once __DIR__ . '/account_verify.php';
	$html = resurrection_account_verify_prompt($session['user'], $nav);
	if ($html !== "") addnav("", "prefs.php?op=dismissverify");
	return $html;
}

function creditslink(){
	global $session;
	$href = null;
	if (empty($session['loggedin'])) {
		$href = 'about.php';
	} else {
		foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $nav) {
			if ($nav === 'about.php' || preg_match('/\Aabout\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$nav)) {
				$href = (string)$nav;
				break;
			}
		}
	}
	if ($href === null) return "";
	return "<a href=\"".htmlspecialchars($href, ENT_QUOTES)."\" class=\"rz-credits\">".translate_inline("Credits")."</a>"
		." <span class=\"rz-footer-sep\" aria-hidden=\"true\">&middot;</span> ";
}

/**
 * The time to the next game day, as footer text ("Next new day in 3h 13m"), read from secondstonextgameday(). Plain
 * text: no script is needed to read it (Phase 5 task 4).
 *
 * @param array<string, mixed>|false $details gametimedetails(), or false to read the clock now
 * @return string
 */
function resurrection_newday_text($details=false){
	return sprintf(translate_inline("Next new day in %sh %sm", 'common'), ...resurrection_newday_left($details));
}

/**
 * The whole hours and minutes to the next game day. With no $details the clock is read once a page, so that a page which
 * says the time in its words (a loss, Maintenance task 53) says the one its footer shows.
 *
 * @param array<string, mixed>|false $details gametimedetails(), or false for the page's own time
 * @return array{0: int, 1: int}
 */
function resurrection_newday_left($details=false): array {
	static $page = null;
	if ($details === false) $details = $page ??= gametimedetails();
	$seconds = max(0, (int)secondstonextgameday($details) - (int)strtotime($details['now']));
	return array(intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
}

/**
 * What kind of page this is, for its art (src/Ui/Art.php): an operator page (the game is not installed, has no
 * database, or cannot run on it), a superuser or editor page (one that called check_su_access()), or a player page.
 * Popups use popup_header() and popup_footer(), whose template parts have no scene.
 */
function resurrection_page_kind(){
	global $thispage_superuser_level, $resurrection_database_state;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (defined("DB_NODB") || ($resurrection_database_state ?? 'current') !== 'current') return \Resurrection\Ui\Art::OPERATOR;
	if (!empty($thispage_superuser_level)) return \Resurrection\Ui\Art::SUPERUSER;
	return \Resurrection\Ui\Art::PLAYER;
}

/**
 * The page's scene banner through the template's scene part, or nothing: on popups, superuser, editor and operator
 * pages, or when no scene file exists. Each scene's alt text is the place's name: the
 * village's and the inn's from their settings, the other places' names translated (schema "scenes"), and for the
 * fallback the page's own title (Phase 5 task 12). On runmodule.php the scene is the running module's place. A module
 * names its own scene for its pages through the `scene` hook.
 */
function resurrection_scene_html(){
	global $SCRIPT_NAME, $resurrection_page_title, $resurrection_running_module;
	require_once __DIR__ . '/../src/Ui/Art.php';
	$kind = resurrection_page_kind();
	if ($kind !== \Resurrection\Ui\Art::PLAYER) return "";
	$title = (string)($resurrection_page_title ?? '');
	$names = function ($scene) use ($title) {
		$name = \Resurrection\Ui\Art::name((string)$scene,
			function ($setting) { return getsetting($setting, $setting === 'innname' ? LOCATION_INN : LOCATION_FIELDS); },
			function ($text) { return translate_inline($text, "scenes"); },
			$title);
		return trim(full_sanitize($name));
	};
	list($own, $place) = $GLOBALS['resurrection_page_scene'] ?? array('', '');
	$scene = \Resurrection\Ui\Art::scene((string)$SCRIPT_NAME, $kind,
		function ($scene) use ($names, $own, $place) { return $own !== '' && $scene === $own ? $place : $names($scene); },
		function ($args) { return modulehook("scene", $args); }, (string)($resurrection_running_module ?? ''), $_GET, $own);
	if ($scene === null) return "";
	return templatereplace("scene", array(
		"src"=>htmlspecialchars($scene['src'], ENT_QUOTES, "UTF-8"),
		"alt"=>htmlspecialchars(full_sanitize($scene['alt']), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"width"=>(string)$scene['width'],
		"height"=>(string)$scene['height'],
	));
}

/**
 * The signed-in player's portrait beside their name and race, through the template's portrait part, or nothing
 * (signed out). It is their race portrait, its alt text the race as the character panel shows it, and the race's name
 * beside the portrait the same; unless a module chose another through the `playerportrait` hook (maintenance task 31),
 * whose alt text names what it shows (resurrection_portrait_chosen()). The race's name beside it stays the race.
 */
function resurrection_portrait_html(){
	global $session;
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (empty($session['user']['loggedin']) || empty($session['loggedin'])) return "";
	$racename = trim(full_sanitize(resurrection_charpanel_race((string)($session['user']['race'] ?? ''))[1]));
	$portrait = resurrection_player_portrait();
	if ($portrait === null) return "";
	return templatereplace("portrait", array(
		"src"=>htmlspecialchars($portrait['src'], ENT_QUOTES, "UTF-8"),
		"alt"=>htmlspecialchars($portrait['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"width"=>(string)$portrait['width'],
		"height"=>(string)$portrait['height'],
		"name"=>htmlspecialchars(trim(full_sanitize((string)($session['user']['name'] ?? ''))), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
		"race"=>htmlspecialchars($racename, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
	));
}

/**
 * The signed-in player's portrait: the one a module chose for them (the `playerportrait` hook: a bought one), else their
 * race's. The hook is asked once a page, for the header's portrait, the player's card in a fight (Maintenance task 52), the
 * character panel, the phone's header and the strip (Maintenance task 57).
 *
 * @return array{src: string, alt: string, width: int, height: int}|null
 */
function resurrection_player_portrait(){
	global $session;
	static $asked = array();
	list($race, $racename) = resurrection_charpanel_race((string)($session['user']['race'] ?? ''));
	$racename = trim(full_sanitize($racename));
	$key = (int)($session['user']['acctid'] ?? 0)."\n".$race;
	if (!array_key_exists($key, $asked)) $asked[$key] = modulehook("playerportrait", array("kind"=>"race", "id"=>$race));
	return resurrection_portrait_chosen($asked[$key], $race, $racename);
}

/**
 * A number of a player's own, on their page (Maintenance task 57): a module's `biostat` hook calls this for each of its
 * numbers, and bio.php shows it as a tile among the game's, $label under $value. $label is English, translated in the
 * module's namespace; $value is plain text, already translated ("0 of 288"). Where no page takes numbers it is a line of
 * text, as those hooks printed until then.
 */
function resurrection_bio_number(string $label, string $value): void {
	global $resurrection_bio_numbers;
	$label = translate_inline($label);
	if (is_array($resurrection_bio_numbers ?? null)) $resurrection_bio_numbers[] = array('label'=>$label, 'value'=>$value);
	else output_notl("`^%s: `@%s`0`n", $label, $value);
}

/**
 * The portrait for the `playerportrait` hook's answer $chosen: a kind and an id (\Resurrection\Ui\Art::chosen()),
 * which core resolves, never a path or markup a module gives. The player's own race, an answer core cannot resolve or
 * one that is not an array all give the race portrait (\Resurrection\Ui\Art::portrait($race, $racename)), as before.
 *
 * @return array{src: string, alt: string, width: int, height: int}|null
 */
function resurrection_portrait_chosen($chosen, string $race, string $racename){
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (is_array($chosen) && !(($chosen['kind'] ?? null) === 'race' && ($chosen['id'] ?? null) === $race)) {
		$portrait = \Resurrection\Ui\Art::chosen($chosen['kind'] ?? null, $chosen['id'] ?? null,
			function ($name) { return trim(full_sanitize(translate_inline($name, "race"))); });
		if ($portrait !== null) return $portrait;
	}
	return \Resurrection\Ui\Art::portrait($race, $racename);
}

/**
 * A key for a form's button (Maintenance task 52), as an attribute to put in its <button> tag: "F" presses it as a click
 * does, so the same form goes with the same token, and the button shows the key before its words as the menu shows a
 * link's. page_footer() gives the key out (resurrection_button_keys()): a key a link on the page has stays the link's, and
 * the button has no key then. One letter or digit, or * (Maintenance task 53: 1.1.2's key for the suicidal search);
 * anything else is no key.
 *
 * @return string " data-rz-key=\"F\"" or ""
 */
function resurrection_button_key(string $key): string {
	return preg_match('/\A[A-Za-z0-9*]\z/', $key) === 1 ? ' data-rz-key="'.strtoupper($key).'"' : '';
}

/**
 * A form that is sent once from a page (Maintenance task 52), as an attribute to put in its <button> tag: a second press, tap
 * or key while the next page loads does nothing (assets/ui/behaviors.js). Every form of a fight's screen is one without it.
 */
function resurrection_button_once(): string {
	return ' data-rz-once';
}

/**
 * Hold a key for a button this page makes last (Maintenance task 53): no link of the page takes it, as 1.1.2 gave the
 * forest's searches their keys before the links under them. One a link has already stays the link's.
 */
function resurrection_hold_key(string $key): void {
	global $accesskeys, $resurrection_held_keys;
	if (!empty($accesskeys[strtolower($key)])) return;
	$accesskeys[strtolower($key)] = 1;
	$resurrection_held_keys[strtoupper($key)] = true;
}

/**
 * The page with its buttons' keys given out: each button that asks for one (resurrection_button_key()) and gets it says so
 * to a screen reader and has the key's badge, and the key is in the page's data (resurrection_nav_keys()). A key a link
 * has, or a button before it, is taken; one held for a button (resurrection_hold_key()) is not. A nav that is a press
 * (resurrection_nav_press(), maintenance task 64) has its key, and its badge, already.
 */
function resurrection_button_keys(string $html): string {
	global $accesskeys, $quickkeys, $resurrection_pressed_keys, $resurrection_held_keys;
	$resurrection_pressed_keys = array();
	if (strpos($html, ' data-rz-key="') === false) return $html;
	$taken = array();
	foreach (is_array($accesskeys) ? $accesskeys : array() as $key=>$on) {
		if ($on && !isset($resurrection_held_keys[strtoupper((string)$key)])) $taken[strtoupper((string)$key)] = true;
	}
	foreach (is_array($quickkeys) ? $quickkeys : array() as $key=>$action) $taken[strtoupper((string)$key)] = true;
	return (string)preg_replace_callback('/(<button\b[^>]*?) data-rz-key="([A-Z0-9*])"([^>]*>)/', static function (array $button) use (&$taken): string {
		global $resurrection_pressed_keys;
		list(, $before, $key, $after) = $button;
		if (strpos($after, ' data-rz-nav') !== false) return $button[0];
		if (isset($taken[$key])) return $before.$after;
		$taken[$key] = true;
		$resurrection_pressed_keys[] = $key;
		return $before.' data-rz-key="'.$key.'" aria-keyshortcuts="'.$key.'"'.$after.'<span class="rz-key" aria-hidden="true">'.$key.'</span>';
	}, $html);
}

/**
 * One of the template's parts, filled in one pass, so that a value is never read as a tag. A host's own copy of an older
 * template lacks the newer parts: each one it lacks is the safe frame's, and the page is whole (Maintenance task 52).
 *
 * @param array<string, string> $values HTML
 */
function resurrection_template_part(string $name, array $values): string {
	global $template;
	require_once __DIR__ . '/../src/Ui/SafeFrame.php';
	$part = $template[$name] ?? \Resurrection\Ui\SafeFrame::parts()[$name];
	$tags = array();
	foreach ($values as $key => $value) $tags['{'.$key.'}'] = $value;
	return rtrim(strtr($part, $tags), "\n");
}

/**
 * The page's hotkeys as data, in the order the navs were added: [key, "go", url] follows the link,
 * [key, "open", url] opens it in a new window, [key, "popup", url, name, features] opens it as popup() does; then
 * [key, "press"] presses the page's button that has it (Maintenance task 52), a nav's among them when it is a press
 * (Maintenance task 64). The key is
 * uppercase, as 1.1.2's script compared it; the URL is the link's own, without HTML escaping (Phase 5 task 6).
 *
 * @return list<list<string>>
 */
function resurrection_nav_keys(){
	global $quickkeys, $resurrection_pressed_keys;
	$keys = array();
	foreach ($quickkeys as $key => $action) {
		if (!is_array($action)) continue;
		$keys[] = array_merge(array(strtoupper((string)$key)), array_map('strval', $action));
	}
	foreach ($resurrection_pressed_keys ?? array() as $key) $keys[] = array((string)$key, 'press');
	return $keys;
}

/**
 * The {script} the page carries for its hotkeys: the static key script, with the key map as JSON in its data-rz-keys
 * attribute (Phase 6 task 3; until then a <script type="application/json"> element of its own, Phase 5 task 6). The map
 * is a list of lists and any brace in a URL is written as \u007b or \u007d, so page_footer()'s clean-up of unused {tags}
 * finds nothing to remove; the JSON escapes <, >, & and apostrophes, so nothing in it can end the attribute (its quotes
 * are the JSON's own, inside apostrophes).
 */
function resurrection_nav_script(){
	$keys = resurrection_nav_keys();
	if (count($keys) == 0) return "";
	$json = json_encode($keys, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
	$json = str_replace(array("{", "}"), array("\\u007b", "\\u007d"), $json);
	return "<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/keys.js')."\" defer data-rz-keys='".$json."'></script>";
}

/**
 * The navstart and navend parts that wrap the nav column, or two empty strings when the page shows no nav: no item,
 * heading or help text in its built navs, and nothing in the {navad} slot (Phase 5 task 6).
 *
 * @return array{0: string, 1: string}
 */
function resurrection_nav_column($builtnavs, $navad = ""){
	global $template;
	if (trim($builtnavs) == "" && trim($navad) == "") return array("", "");
	return array($template['navstart'], $template['navend']);
}

/**
 * The ends of the address of a player's page that say where its way back leads (maintenance task 98, bio.php): the feed, at the tab and page that was left, or the Message of
 * the Day; with none, the game. One opened from a player's page keeps the first one's.
 */
const RESURRECTION_PAGE_FROM = array('' => '', 'feed' => '&from=feed', 'motd' => '&from=motd');

/** That end, for the links on this request's page. */
function resurrection_page_from(): string {
	$at = $GLOBALS['resurrection_feed_page'] ?? null;
	if (is_array($at)) return RESURRECTION_PAGE_FROM[$at['tab'] === 'player' ? $at['from'] : 'feed'];
	return RESURRECTION_PAGE_FROM[basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'motd.php' ? 'motd' : ''];
}

/**
 * A player's page's address. It is a paper, so no page has to allow it, and it is the same from everywhere but the feed and the Message of the Day
 * ($from, resurrection_page_from()'s).
 */
function resurrection_page_address(int $acctid, string $from = ''): string {
	return 'bio.php?char='.$acctid.$from;
}

/** A link there from the feed sends no referrer: the address it would name is whom the player follows. As an attribute, or ''. */
function resurrection_page_quiet(string $from): string {
	return $from === RESURRECTION_PAGE_FROM['feed'] ? " rel='noreferrer'" : '';
}

/**
 * The signed-in player's own page, for their portrait and name to be the way there (maintenance task 94): from every page they are on, a fight, an event and a
 * paper too, since maintenance task 98, when the page became a paper. Not on that page itself, nor on a page that is never kept or whose bytes are always
 * the same.
 */
function resurrection_own_page_way(): void {
	global $session;
	$GLOBALS['resurrection_own_page'] = !empty($GLOBALS['resurrection_on_own_page']) || defined('RESURRECTION_NO_KEPT_PAGE') || defined('RESURRECTION_QUIET_FOOTER') ? null
		: resurrection_page_address((int)$session['user']['acctid'], resurrection_page_from());
}

/**
 * A portrait or a name of the character panel, the strip or the phone's header, as the way to the player's own page where
 * this page has one (resurrection_own_page_way()), else as it is. Made here, round what the template's part is given, so
 * every template has it. The name is the link a keyboard and a screen reader meet; the portrait's is a second one to the
 * same place, hidden from them.
 */
function resurrection_own_page_link(string $inner, bool $portrait = false): string {
	$address = $GLOBALS['resurrection_own_page'] ?? null;
	if (!is_string($address) || $inner === "") return $inner;
	$attributes = $portrait ? "rz-me rz-me-portrait\" aria-hidden=\"true\" tabindex=\"-1" : "rz-me";
	return "<a class=\"".$attributes."\" href=\"".htmlspecialchars($address, ENT_QUOTES, "UTF-8")."\">".$inner."</a>";
}

/**
 * A player's race as the character panel names it: [race, name]. No race chosen yet ('', the column's default '0',
 * or RACE_UNKNOWN, as lib/race_onboarding.php reads it) is RACE_UNKNOWN, named "Not chosen yet" (Phase 5 task 7; 1.1.2
 * named it RACE_UNKNOWN, "Horrible Gelatinous Blob"); any other race is its translated name.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_charpanel_race($race){
	if (in_array($race, array('', '0', RACE_UNKNOWN), true)) return array(RACE_UNKNOWN, translate_inline("Not chosen yet"));
	return array($race, translate_inline($race, "race"));
}

/**
 * A bar's fill, as a percentage of its width: $current against $max, never below 0 and never above 100 (hitpoints
 * above the maximum, or experience past what the next level needs, fill the bar and no more). A bar with no maximum
 * is empty.
 *
 * A whole number (Phase 6 task 3, S1): the template draws the fill with one of 101 classes, rz-fill-0 to rz-fill-100
 * (assets/ui/resurrection.css), because the Content Security Policy refuses inline style attributes. Until then the
 * fill was an inline width with one decimal. The nearest whole percent, except that a bar that is not empty never
 * shows as empty and one that is not full never shows as full.
 */
function resurrection_charpanel_percent($current, $max){
	if ($max <= 0) return "0";
	return resurrection_fill_percent($current / $max * 100);
}

/**
 * A tile's words, so that none breaks and no tile grows (Maintenance task 63): where the longest is $from characters or
 * more, a span whose class says how long, which the stylesheet makes small enough for the tile's width.
 */
function resurrection_charpanel_fit(string $words, int $from, string $class): string {
	$longest = 0;
	foreach (preg_split('/\s+/u', trim(strip_tags((string)full_sanitize($words)))) ?: array() as $word) $longest = max($longest, mb_strlen($word, 'UTF-8'));
	return $longest < $from ? $words : '<span class="'.$class.' '.$class.'-'.min(16, $longest).'">'.$words.'`0</span>';
}

/** A percentage as the whole number of its fill class (resurrection_charpanel_percent()), 0 to 100. */
function resurrection_fill_percent($percent){
	$percent = max(0.0, min(100.0, (float)$percent));
	$step = (int)round($percent);
	if ($step === 0 && $percent > 0) $step = 1;
	if ($step === 100 && $percent < 100) $step = 99;
	return (string)$step;
}

/**
 * The value a module changed a standard row to in the charstats hook, or null when the row is as charstats() set it.
 * A module's value replaces the number the component shows (the bar keeps its fill), so nothing a module sets is lost.
 */
function resurrection_charpanel_changed($standard, $section, $label){
	global $charstat_info;
	if (!isset($standard[$section]) || !array_key_exists($label, $standard[$section])) return null;
	if (!isset($charstat_info[$section]) || !array_key_exists($label, $charstat_info[$section])) return null;
	if ($charstat_info[$section][$label] === $standard[$section][$label]) return null;
	return (string)$charstat_info[$section][$label];
}

/**
 * The character panel for the new template (Phase 5 task 7): a header card with the race portrait, the name and
 * "Level N Race &middot; Specialty"; the hitpoints (soulpoints when dead) and experience bars; six stat tiles (turns or
 * torments, spirits, attack or psyche, defense or spirit, gold or favor, gems); the equipment rows; then any buffs,
 * companions and every row a module added, as label/value rows in their sections. Bars and tiles get numbers from
 * the account; the bonus, penalty and temporary-stat notes keep charstats()'s color codes.
 *
 * @param array<string, array<string, mixed>> $standard the rows as charstats() set them, before the charstats hook
 * @param string $buffs the buff list, as charstats() built it, "" for none
 * @param array<int|string, string> $spirits spirit level => name, as charstats() built it
 * @param array{attack: float|int, defense: float|int} $modded attack and defense with the buffs, as charstats() worked them out
 * @return string
 */
function resurrection_charpanel($standard, $buffs, $spirits, $modded){
	global $session, $charstat_info;
	require_once __DIR__ . '/experience.php';
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	$u = $session['user'];
	$alive = (bool)$u['alive'];
	$num = function ($value) { return (string)round((float)$value, 1); };
	$changed = function ($section, $label) use ($standard) { return resurrection_charpanel_changed($standard, $section, $label); };

	// The header card: portrait, name, and level, race and specialty.
	list($race, $racename) = resurrection_charpanel_race((string)($u['race'] ?? ''));
	// The portrait is found by the race's plain word; the panel shows it as it shows a name (maintenance task 86).
	$raceword = $racename;
	// The subtitle is one line of text: a centering or floating code in the name has no box of its own there.
	$racename = preg_replace('#</?div\b[^>]*>#', '', resurrection_charpanel_name($racename));
	if (($v = $changed("Vital Info", "Race")) !== null) {
		$racename = $v;
		$raceword = resurrection_charpanel_plain($v);
	}
	$level = $u['level'].check_temp_stat("level",1);
	if (($v = $changed("Vital Info", "Level")) !== null) $level = $v;
	$subtitle = sprintf(translate_inline("Level %s %s"), $level, $racename);
	$specialty = (string)($u['specialty'] ?? '');
	if ($specialty !== '') {
		$names = modulehook("specialtynames", array());
		if (is_array($names) && isset($names[$specialty]) && trim((string)$names[$specialty]) !== '') {
			$subtitle .= " &middot; ".$names[$specialty];
		}
	}
	$name = $u['name'];
	if (($v = $changed("Vital Info", "Name")) !== null) $name = $v;
	// The name as text, its color codes rendered and its HTML escaped, as every other page shows it (Phase 6 task 28:
	// 1.1.2's panel printed a name's markup as HTML; the header has always shown it as text).
	$name = resurrection_appoencode_closed((string)$name);
	$portrait = "";
	// The one they show, bought or their race's (Maintenance task 57; the race's alone until then).
	$art = resurrection_player_portrait();
	$raceart = \Resurrection\Ui\Art::portrait($race, trim(full_sanitize($raceword)));
	// Their race's says the race as this panel does, a module's word for it too.
	if ($art === null || ($raceart !== null && $raceart['src'] === $art['src'])) $art = $raceart;
	if ($art !== null) {
		$portrait = templatereplace("statportrait", array(
			"src"=>htmlspecialchars($art['src'], ENT_QUOTES, "UTF-8"),
			// Braces kept from page_footer(), as resurrection_charpanel_name() keeps a name's.
			"alt"=>str_replace(array('{', '}'), array('&#123;', '&#125;'), htmlspecialchars($art['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8")),
			"width"=>(string)$art['width'],
			"height"=>(string)$art['height'],
		));
	}
	$str = templatereplace("statstart");
	$str .= templatereplace("statheader", array("portrait"=>resurrection_own_page_link($portrait, true), "name"=>resurrection_own_page_link($name)."`0",
		"subtitle"=>$subtitle."`0"));

	// The bars: hitpoints (soulpoints when dead), then experience.
	if ($alive) {
		$label = "Hitpoints";
		$current = $u['hitpoints'];
		$max = $u['maxhitpoints'];
		$note = check_temp_stat("hitpoints",1).check_temp_stat("maxhitpoints",1);
	} else {
		$label = "Soulpoints";
		$current = $u['soulpoints'];
		$max = $u['level'] * 5 + 50;
		$note = check_temp_stat("soulpoints",1);
	}
	$bar = array("kind"=>$alive ? "health" : "soul", "icon"=>resurrection_icon_html($label), "label"=>translate_inline($label),
		"current"=>$num($current), "max"=>$num($max), "percent"=>resurrection_charpanel_percent($current, $max), "note"=>$note);
	if (($v = $changed("Vital Info", $label)) !== null) { $bar['current'] = $v; unset($bar['max']); }
	$str .= resurrection_charpanel_bar($bar);

	$exp = $u['experience'];
	$expnote = check_temp_stat("experience",1);
	if ((int)$u['level'] >= 15) {
		// The level cap: no level follows, so the bar is full and says what the game says there.
		if ($alive && empty($u['seendragon'])) $caption = translate_inline("Seek Out the Green Dragon", "forest");
		else $caption = translate_inline("None in the land are mightier than you!", "train");
		$xp = array("kind"=>"experience", "icon"=>resurrection_icon_html("Experience"), "label"=>translate_inline("XP"), "current"=>$num($exp), "percent"=>"100",
			"note"=>$expnote, "caption"=>$caption);
		if (($v = $changed("Personal Info", "Experience")) !== null) $xp['current'] = $v;
		$str .= resurrection_charpanel_bar($xp);
	} else {
		$next = exp_for_next_level((int)$u['level'], (int)$u['dragonkills']);
		$xp = array("kind"=>"experience", "icon"=>resurrection_icon_html("Experience"), "label"=>translate_inline("XP"), "current"=>$num($exp), "max"=>$num($next),
			"percent"=>resurrection_charpanel_percent($exp, $next), "note"=>$expnote);
		if (($v = $changed("Personal Info", "Experience")) !== null) { $xp['current'] = $v; unset($xp['max']); }
		$str .= resurrection_charpanel_bar($xp);
		$str .= resurrection_levelready_html();
	}

	// The tiles: a number each (spirits a word), with the bonus, penalty or temporary-stat note beside it.
	// As charstats() writes them: the stored value and the buffs' difference beside it, or the value alone.
	$modified = function ($base, $value) use ($num) {
		if ($value < $base) return array($num($base), "`\$".round($value-$base,1));
		if ($value > $base) return array($num($base), "`@+".round($value-$base,1));
		return array($num($value), "");
	};
	$tiles = array();
	if ($alive) {
		$tiles[] = array("Vital Info", "Turns", $num($u['turns']), check_temp_stat("turns",1));
	} else {
		$tiles[] = array("Vital Info", "Torments", $num($u['gravefights']), check_temp_stat("gravefights",1));
	}
	$tiles[] = array("Vital Info", "Spirits", translate_inline($spirits[(int)$u['spirits']] ?? (string)$u['spirits']), "");
	if ($alive) {
		list($value, $note) = $modified($u['attack'], $modded['attack']);
		$tiles[] = array("Vital Info", "Attack", $value, $note.check_temp_stat("attack",1));
		list($value, $note) = $modified($u['defense'], $modded['defense']);
		$tiles[] = array("Vital Info", "Defense", $value, $note.check_temp_stat("defense",1));
		// With its comma, as the phone's header has it (Maintenance task 57).
		$tiles[] = array("Personal Info", "Gold", number_format((float)round((float)$u['gold'])), check_temp_stat("gold",1));
	} else {
		$tiles[] = array("Vital Info", "Psyche", $num(10+round(($u['level']-1)*1.5)), "");
		$tiles[] = array("Vital Info", "Spirit", $num(10+round(($u['level']-1)*1.5)), "");
		$tiles[] = array("Personal Info", "Favor", $num($u['deathpower']), check_temp_stat("deathpower",1));
	}
	$tiles[] = array("Personal Info", "Gems", $num($u['gems']), check_temp_stat("gems",1));
	$tilestr = "";
	foreach ($tiles as $tile) {
		list($section, $label, $value, $note) = $tile;
		if (($v = $changed($section, $label)) !== null) { $value = $v; $note = ""; }
		// A long word, "Resurrected" or a figure in the millions, is made to fit its tile (Maintenance task 63).
		$tilestr .= templatereplace("stattile", array("icon"=>resurrection_icon_html($label), "label"=>resurrection_charpanel_fit((string)translate_inline($label), 9, 'rz-tilename'),
			"value"=>resurrection_charpanel_fit((string)$value, 8, 'rz-tileword')."`0", "note"=>$note."`0"));
	}
	$str .= templatereplace("stattiles", array("tiles"=>$tilestr));

	// The equipment rows, and any row a module added to Equipment Info. Each as its row has it: charstats()'s, or what a
	// module made of it (maintenance task 86; until then the account was read again here).
	$equipment = array(array("Weapon", "Weapon"), array("Armor", "Armor"));
	if ($u['hashorse']) $equipment[] = array("Creature", "Mount");
	$rows = "";
	foreach ($equipment as $item) {
		list($row, $label) = $item;
		$value = (string)($charstat_info["Equipment Info"][$row] ?? '');
		$rows .= templatereplace("equiprow", array("icon"=>resurrection_icon_html($label), "label"=>translate_inline($label), "value"=>$value."`0"));
	}
	foreach (resurrection_charpanel_extras($standard, "Equipment Info") as $label=>$value) {
		// The label translated as getcharstats() translates it; the value in the row's own color, as the weapon's is.
		// A module's row: an icon only when its label is a standard stat's.
		$rows .= templatereplace("equiprow", array("icon"=>resurrection_icon_html($label), "label"=>translate_inline("`&$label`0"), "value"=>"$value`0"));
	}
	$str .= templatereplace("equiprows", array("rows"=>$rows));

	// Buffs, companions, then the rows modules added, each section as getcharstats() renders it.
	// The headings' parts are getcharstats()'s too, so the icon goes into the title, not a part of its own.
	// No card for buffs when there are none (Maintenance task 47; 1.1.2 showed the heading over "None").
	if ($buffs !== "") {
		$str .= templatereplace("statbuff", array("title"=>resurrection_icon_html("Buffs").translate_inline("`0Buffs"), "value"=>$buffs));
	}
	$sections = array();
	if (isset($charstat_info["Companions"])) $sections["Companions"] = $charstat_info["Companions"];
	foreach ($charstat_info as $section=>$rows) {
		if ($section == "Companions" || $section == "Equipment Info") continue;
		$extras = resurrection_charpanel_extras($standard, $section);
		if (count($extras)) $sections[$section] = $extras;
	}
	foreach ($sections as $section=>$rows) {
		if (!count($rows)) continue;
		$head = templatereplace("stathead", array("title"=>resurrection_icon_html($section).translate_inline($section)));
		foreach ($rows as $label=>$value) {
			if ($label == $section) {
				$str .= templatereplace("statbuff", array("title"=>resurrection_icon_html($label).translate_inline("`0$label"), "value"=>"`^$value`0"));
			} else {
				$shown = "`^$value`0";
				// A companion's hitpoints stay on one line, "172/180"; a long name wraps beside them (Maintenance task 47).
				if ($section === "Companions" && ($standard[$section][$label] ?? null) === $value) $shown = "<span class='rz-numbers'>$shown</span>";
				// A companion's label is shown already (maintenance task 86): translated in charstats(), and its icon found
				// by its plain text.
				$companion = $section === "Companions" && array_key_exists($label, $standard[$section] ?? array());
				$title = $companion ? resurrection_icon_html(resurrection_charpanel_plain($label))."`&$label`0"
					: resurrection_icon_html($label).translate_inline("`&$label`0");
				$str .= $head.templatereplace("statrow", array("title"=>$title, "value"=>$shown));
				$head = "";
			}
		}
	}
	$str .= templatereplace("statend");
	return appoencode($str, true);
}

/**
 * Phase 6 task 20 (R8): one line under the experience bar, in the character panel and the phone header, once the
 * player's experience has reached what the next level needs: LoGD levels up only by beating your master at the
 * Warrior Training, and the full bar alone never said so. The same test as the training's own (lib/training_combat.php:
 * a challenge needs experience at least exp_for_next_level()), alive and below level 15 (the level cap, where the panel
 * already says to seek out the Green Dragon). Not once the day's challenge is spent (seenmaster), when the yard says to
 * come back another day (maintenance task 84). It changes nothing in the game.
 *
 * "the Warrior Training" links to the training only where the page already lets the player go there (the village's
 * own nav, as the verify prompt links Preferences and the footer links Credits), so it never breaks forced
 * navigation; on any other page the line says the same in plain text.
 *
 * @return string the levelready part, or nothing
 */
function resurrection_levelready_html(){
	global $session;
	require_once __DIR__ . '/experience.php';
	$u = $session['user'] ?? array();
	if (empty($session['loggedin']) || empty($u['alive']) || !empty($u['seenmaster']) || (int)($u['level'] ?? 0) < 1 || (int)$u['level'] >= 15) return "";
	if ((float)($u['experience'] ?? 0) < (float)exp_for_next_level((int)$u['level'], (int)($u['dragonkills'] ?? 0))) return "";
	$nav = null;
	foreach (array_keys(is_array($session['allowednavs'] ?? null) ? $session['allowednavs'] : array()) as $allowed) {
		if ($allowed === 'train.php' || preg_match('/\Atrain\.php\?c=[0-9]+-[0-9]{6}\z/', (string)$allowed)) { $nav = (string)$allowed; break; }
	}
	$place = htmlspecialchars(translate_inline("the Warrior Training"), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
	if ($nav !== null) $place = '<a class="rz-levelready-link" href="'.htmlspecialchars($nav, ENT_QUOTES, "UTF-8").'">'.$place.'</a>';
	$text = htmlspecialchars(translate_inline("You are ready to challenge your master at %s."), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8");
	return templatereplace("levelready", array("text"=>sprintf($text, $place)));
}

/**
 * The icon beside a label of the character panel or the phone header (Phase 5 task 13), through the template's
 * labelicon part: when the label, its color codes dropped, is one of the standard stats' (Art::ICONS, the English
 * label lowercased) and its file exists. Otherwise nothing: a module's own row, or a missing file. The label stays beside it and carries the meaning, so the image has alt="" and aria-hidden.
 *
 * @param string $label the English label, before translation
 * @return string
 */
function resurrection_icon_html($label){
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	$name = \Resurrection\Ui\Art::iconName(full_sanitize((string)$label));
	$icon = $name === null ? null : \Resurrection\Ui\Art::icon($name);
	if ($icon === null) return "";
	// Inline before the label: without the line break that ends the part.
	return rtrim(templatereplace("labelicon", array(
		"src"=>htmlspecialchars($icon['src'], ENT_QUOTES, "UTF-8"),
		"width"=>(string)$icon['width'],
		"height"=>(string)$icon['height'],
	)), "\r\n");
}

/**
 * A mark a page draws by name (maintenance task 46, Art::MARKS), as an image with its own alt text; with no file, the
 * alt text alone, so that a link around it is never empty. The template's part is not used: it is for the decorative
 * icon beside a label.
 *
 * @param string $name the mark's name
 * @param string $alt the alt text, already translated
 * @return string
 */
function resurrection_mark_html($name, $alt){
	require_once __DIR__ . '/../src/Ui/Art.php';
	$mark = \Resurrection\Ui\Art::icon((string)$name);
	$alt = htmlspecialchars((string)$alt, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
	if ($mark === null) return $alt;
	$src = htmlspecialchars($mark['src'], ENT_QUOTES, "UTF-8");
	return "<img src='$src' width='{$mark['width']}' height='{$mark['height']}' alt='$alt'>";
}

/**
 * One bar of the panel: the statbar part ("current / max") when it has a maximum, otherwise the statbarcap part (the
 * value alone, with a caption under the bar: the level cap's wording, or nothing).
 *
 * @param array{kind: string, icon: string, label: string, current: string, max?: string, percent: string, note: string, caption?: string} $bar
 */
function resurrection_charpanel_bar($bar){
	if (isset($bar['max'])) {
		unset($bar['caption']);
		return templatereplace("statbar", $bar);
	}
	return templatereplace("statbarcap", $bar + array("caption"=>""));
}

/**
 * The rows of a section that a module added in the charstats hook (charstats() did not set them), in order.
 *
 * @param array<string, array<string, mixed>> $standard the rows as charstats() set them
 * @return array<string, mixed>
 */
function resurrection_charpanel_extras($standard, $section){
	global $charstat_info;
	$extras = array();
	foreach ($charstat_info[$section] ?? array() as $label=>$value) {
		if (!isset($standard[$section]) || !array_key_exists($label, $standard[$section])) $extras[$label] = $value;
	}
	return $extras;
}
/**
 * The signed-in character in short, for the phone's header and the strip (Phase 5 task 8; one function for both since
 * Maintenance task 47), or null signed out: the portrait they show (resurrection_player_portrait()), the name, "Level 7 Elf",
 * two bars (hitpoints, soulpoints when dead, and experience) as the character panel reads them from the account, and three counts (turns, gold and
 * gems; torments, favor and gems when dead). "art" is the keys of a portrait part, escaped, or null; an "icon" is the
 * panel's own, as HTML; the other texts are plain, not yet escaped.
 *
 * @return array{art: array{src: string, alt: string, width: string, height: string}|null, name: string, level: string, bars: list<array{kind: string, icon: string, label: string, value: string, percent: string}>, counts: list<array{icon: string, format: string, number: string}>}|null
 */
function resurrection_character_summary(){
	global $session;
	require_once __DIR__ . '/experience.php';
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/Art.php';
	if (empty($session['user']['loggedin']) || empty($session['loggedin'])) return null;
	$u = $session['user'];
	$alive = (bool)$u['alive'];
	$num = function ($value) { return (string)round((float)$value, 1); };
	$count = function ($icon, $format, $value) { return array("icon"=>$icon, "format"=>translate_inline($format), "number"=>number_format((float)round((float)$value))); };
	$bar = function ($kind, $icon, $label, $current, $max) use ($num) {
		// The level cap has no maximum: the experience alone over a full bar, as the panel shows it.
		return array("kind"=>$kind, "icon"=>$icon, "label"=>translate_inline($label),
			"value"=>$max === null ? $num($current) : $num($current)." / ".$num($max),
			"percent"=>$max === null ? "100" : resurrection_charpanel_percent($current, $max));
	};
	list($race, $racename) = resurrection_charpanel_race((string)($u['race'] ?? ''));
	$art = resurrection_player_portrait();
	$next = (int)$u['level'] >= 15 ? null : exp_for_next_level((int)$u['level'], (int)$u['dragonkills']);
	return array(
		"art"=>$art === null ? null : array(
			"src"=>htmlspecialchars($art['src'], ENT_QUOTES, "UTF-8"),
			"alt"=>htmlspecialchars($art['alt'], ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
			"width"=>(string)$art['width'],
			"height"=>(string)$art['height'],
		),
		"name"=>(string)$u['name'],
		// Before a race is chosen the level alone (Maintenance task 57; "Level 1 Not chosen yet" broke over two lines).
		"level"=>$race === RACE_UNKNOWN ? sprintf(translate_inline("Level %s"), (int)$u['level']) : sprintf(translate_inline("Level %s %s"), (int)$u['level'], $racename),
		"bars"=>array(
			$alive ? $bar("health", resurrection_icon_html("Hitpoints"), "HP", $u['hitpoints'], $u['maxhitpoints'])
				: $bar("soul", resurrection_icon_html("Soulpoints"), "Soul", $u['soulpoints'], $u['level'] * 5 + 50),
			$bar("experience", resurrection_icon_html("Experience"), "XP", $u['experience'], $next),
		),
		"counts"=>array(
			$alive ? $count(resurrection_icon_html("Turns"), "%s turns", $u['turns']) : $count(resurrection_icon_html("Torments"), "%s torments", $u['gravefights']),
			$alive ? $count(resurrection_icon_html("Gold"), "%s gold", $u['gold']) : $count(resurrection_icon_html("Favor"), "%s favor", $u['deathpower']),
			$count(resurrection_icon_html("Gems"), "%s gems", $u['gems']),
		),
	);
}

/**
 * The summary's two bars as HTML, through the template's phonebar part (Maintenance task 47).
 *
 * @param array $summary resurrection_character_summary()
 * @return string
 */
function resurrection_summary_bars($summary){
	$bars = "";
	foreach ($summary["bars"] as $bar) {
		$bar["label"] = resurrection_plain_text($bar["label"]);
		$bars .= templatereplace("phonebar", $bar);
	}
	return $bars;
}

/**
 * The compact character header a phone shows in place of the wordmark (Phase 5 task 8), through the template's
 * phonehead part, or nothing (signed out). The race portrait, the name on one line,
 * "Level 7 Elf · 14 turns · 1,247 gold" (torments and favor when dead), the mail control, and two compact bars.
 */
function resurrection_phonehead_html(){
	$summary = resurrection_character_summary();
	if ($summary === null) return "";
	$parts = array($summary["level"]);
	foreach (array_slice($summary["counts"], 0, 2) as $count) $parts[] = sprintf($count["format"], $count["number"]);
	return templatereplace("phonehead", array(
		"portrait"=>resurrection_own_page_link($summary["art"] === null ? "" : templatereplace("phoneportrait", $summary["art"]), true),
		"name"=>resurrection_own_page_link(trim(resurrection_plain_text($summary["name"]))),
		"subtitle"=>implode(" &middot; ", array_map(function ($text) { return trim(resurrection_plain_text($text)); }, $parts)),
		"mail"=>maillink(),
		"bars"=>resurrection_summary_bars($summary).resurrection_levelready_html(),
	));
}

/**
 * The strip under the header (Maintenance task 47), through the template's strip part, or nothing (signed out, or a
 * template without the part): the portrait, the name, "Level 8 Human", the two bars and the three counts, for the
 * widths where the character panel is not beside the page. The stylesheet shows it there and nowhere else: from 601 to
 * 900 on every page, from 901 to 1151 on a page with a menu. Where only a count's number shows, its words stay for a
 * screen reader.
 *
 * @param bool $menu whether the page shows its menu
 * @return string
 */
function resurrection_strip_html($menu){
	global $template;
	if (!isset($template['strip'], $template['stripportrait'], $template['stripcount'])) return "";
	$summary = resurrection_character_summary();
	if ($summary === null) return "";
	$counts = "";
	foreach ($summary["counts"] as $count) {
		// The words around the number, each in its own element, so a translation may put the number anywhere.
		$words = array_map(function ($word) {
			return $word === "" ? "" : "<span class=\"rz-strip-word\">".resurrection_plain_text($word)."</span>";
		}, explode("%s", $count["format"], 2) + array("", ""));
		$counts .= templatereplace("stripcount", array("icon"=>$count["icon"],
			"text"=>$words[0]."<b class=\"rz-strip-number\">".$count["number"]."</b>".$words[1]));
	}
	return templatereplace("strip", array(
		"menu"=>$menu ? " rz-strip-menu" : "",
		"portrait"=>resurrection_own_page_link($summary["art"] === null ? "" : templatereplace("stripportrait", $summary["art"]), true),
		"name"=>resurrection_own_page_link(trim(resurrection_plain_text($summary["name"]))),
		"level"=>trim(resurrection_plain_text($summary["level"])),
		"bars"=>resurrection_summary_bars($summary),
		"counts"=>$counts,
	));
}

/**
 * The menu and the title's way out (Maintenance task 47), from the navs buildnavs() built and the ways out it kept
 * apart. In the menu every way out comes last, under the heading "Leave". The one \Resurrection\Ui\WayOut picked also
 * stands beside the title: the same address, so the same one nav. To 900 wide the title's shows and that row does not,
 * nor the heading when nothing else is under it (the class rz-navout); above, only the row. A page whose only link is
 * its way out has no menu at all: the title's is the only one, at every width, and has the link's key.
 *
 * @param string $navs the page's other navs, as buildnavs() returned them
 * @param list<array{row: string, nav: array{link: string, accesskey: string, text: string}, english: string, chosen: bool, label: string|null, link: string}> $leave
 * @param bool $ad whether a module put something in the menu's {navad}
 * @return array{0: string, 1: string} the menu's navs, and the way out beside the title
 */
function resurrection_wayout_menu($navs, $leave, $ad){
	if (count($leave) == 0) return array($navs, "");
	$alone = trim($navs) == "" && count($leave) == 1 && !$ad;
	$title = ""; $rows = "";
	$head = templatereplace("navhead", array("title"=>resurrection_plain_text(translate_inline(\Resurrection\Ui\WayOut::LEAVE, "nav"))));
	foreach ($leave as $way) {
		if (!$way['chosen']) {
			$rows .= $way['row'];
			continue;
		}
		// The nav's own text, whole, is what a screen reader hears; a translated one also shows whole, because where its
		// place begins cannot be known.
		$name = trim(full_sanitize((string)$way['nav']['text']));
		$label = $way['label'] ?? ($name === $way['english'] ? \Resurrection\Ui\WayOut::label($name) : $name);
		$title = templatereplace("wayout", array("link"=>$way['nav']['link'], "accesskey"=>$alone ? $way['nav']['accesskey'] : "",
			"name"=>htmlspecialchars($name, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),
			"label"=>htmlspecialchars($label, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8")));
		if (($way['nav']['press'] ?? '') !== '') $title = resurrection_wayout_press($title, $way['nav'], $alone);
		$rows .= "<div class=\"rz-navout\">".(count($leave) == 1 ? $head : "").$way['row']."</div>\n";
	}
	if ($alone) return array("", $title);
	return array($navs.(count($leave) == 1 ? "" : $head).$rows, $title);
}

/**
 * A way out that is a press (resurrection_nav_press(), maintenance task 65), beside the title: the template's own part with
 * its link made a form with a button, as a row of the menu is (resurrection_nav_press_row()). The class on the form is what
 * the stylesheet places it by, as it places a link. Its key stays with the menu's row where there is one.
 *
 * @param array<string, string> $made what private_addnav() left of the nav
 */
function resurrection_wayout_press(string $title, array $made, bool $alone): string {
	if (!$alone) $made['accesskey'] = ' data-rz-nav'.resurrection_button_once();
	return str_replace('class="rz-navpress"', 'class="rz-navpress rz-wayout-press"', resurrection_nav_press_row($title, $made));
}

/**
 * The phone's bottom tab bar (Phase 5 task 8), through the template's tabbar and tab parts, or nothing: on operator
 * pages, and on popups (their parts have no {tabbar}). Every tab but one is an anchor on this
 * page: Go jumps to the page's navs (only when the page shows the nav column), Character to the character panel (signed in), More to the section with MoTD, Petition
 * for Help and, where allowed, Credits. The one is Feed (signed in), a link to the feed (Maintenance task 97; until then Talk stood there, which jumped to the
 * page's talk): a paper, outside forced navigation, so it leads there from every page. In the village Go jumps to the map its navs are (Maintenance task 56, lib/village_map.php). Each has an icon over
 * its word, drawn as the header controls' are.
 *
 * @param bool $navs whether the page shows its nav column
 * @return string
 */
function resurrection_tabbar_html($navs){
	global $session, $template, $resurrection_nav_map;
	if (resurrection_page_kind() === \Resurrection\Ui\Art::OPERATOR) return "";
	$tabs = array();
	$signed = !empty($session['loggedin']) && !empty($session['user']['loggedin']);
	if (!empty($resurrection_nav_map)) $tabs["rz-map"] = "Go";
	elseif ($navs) $tabs["rz-nav"] = "Go";
	if ($signed) {
		$tabs["rz-feed-page"] = "Feed";
		$tabs["rz-character"] = "Character";
	}
	$tabs["rz-more"] = "More";
	$out = "";
	foreach ($tabs as $target=>$label) {
		if ($target === "rz-feed-page") {
			$out .= resurrection_feed_tab()."\n";
			continue;
		}
		$parts = array("target"=>$target, "link"=>"#".$target, "current"=>"",
			"label"=>htmlspecialchars(trim(full_sanitize(translate_inline($label, "common"))), ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"));
		// A template from before the icons (a host's own copy) has no {icon}: its tabs keep their words alone.
		if (strpos($template['tab'] ?? '', '{icon}') !== false) $parts["icon"] = resurrection_tab_icon($target);
		// A template's tab has the link or, a host's from before Maintenance task 97, the place it jumps to.
		$out .= resurrection_template_part("tab", $parts)."\n";
	}
	// The static script that marks the tab whose section is in view; every tab works without it.
	return templatereplace("tabbar", array("tabs"=>$out))."<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/tabs.js')."\" defer></script>";
}

/**
 * A tab's icon (Maintenance task 47), 22px, in the header controls' line style: a signpost for Go, two speech bubbles for
 * Feed, as its button has (Maintenance task 97), a person for Character, three lines for More. Decorative: the tab's word stays under it.
 *
 * @param string $target the id the tab jumps to, or rz-feed-page
 * @return string
 */
function resurrection_tab_icon($target){
	$shapes = array(
		"rz-nav" => "<path d='M12 21V4'/><path d='M12 5h6l2.5 2.5L18 10h-6z'/><path d='M12 11H6l-2.5 2.5L6 16h6z'/>",
		"rz-feed-page" => RESURRECTION_FEED_ICON,
		"rz-character" => "<circle cx='12' cy='8' r='4'/><path d='M4.5 20.5c1-4 4-6 7.5-6s6.5 2 7.5 6'/>",
		"rz-more" => "<path d='M5 7h14M5 12h14M5 17h14'/>",
	);
	$shapes["rz-map"] = $shapes["rz-nav"];
	if (!isset($shapes[$target])) return "";
	return "<svg class='rz-tab-icon' width='22' height='22' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8'"
		." stroke-linecap='round' stroke-linejoin='round' aria-hidden='true' focusable='false'>{$shapes[$target]}</svg>";
}

/**
 * The anchor a press of a talk opens the page at (Maintenance task 96), printed by viewcommentary() before the page's first commentary: once a page. Until
 * Maintenance task 97 a phone's Talk tab jumped there too (Phase 5 task 8).
 *
 * @return string
 */
function resurrection_talk_anchor(){
	global $resurrection_talk;
	if (!empty($resurrection_talk)) return "";
	$resurrection_talk = true;
	return "<span class=\"rz-talk\" id=\"rz-talk\"></span>";
}
?>
