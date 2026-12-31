<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// Okay, someone wants to use this outside of normal game flow.. no real harm
// (With a fight or an event open it answers with the page that was left: maintenance task 89, resurrection_staff_stay().)
define("OVERRIDE_FORCED_NAV",true);

// Translate Untranslated Strings
// Originally Written by Christian Rutsch
// Slightly modified by JT Traub
require_once("common.php");
// Maintenance task 82b: the page, one text and what a save writes are lib/translation_pages.php's.
require_once("lib/translation_pages.php");

check_su_access(SU_IS_TRANSLATOR);
require_once("lib/staff_shell.php");
resurrection_staff_stay();

tlschema("untranslated");

// The page is drawn in the staff's frame and keeps its own links, as ever, so a refusal of it is the staff's small page (resurrection_refusal_framed()).
$GLOBALS['resurrection_forced_nav_page'] = true;
require_once("lib/superusernav.php");
superusernav();

$part = $text = '';
$page = 1;
try {
	// "step2" was the form of one text at random, and op=list&mode=save the one of a part's text, until maintenance task 82b.
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'tlinks', 'collect', 'list', 'text', 'save', 'skip', 'del', 'step2'], '');
	$mode = \Resurrection\Http\Input::choice($_GET, 'mode', ['', 'edit', 'save'], '');
	$listed = isset($_GET['ns']);
	$part = resurrection_text_asked($_GET, 'ns', RESURRECTION_PART_BYTES);
	$page = min(RESURRECTION_CONTENT_MAX_LEVEL, \Resurrection\Http\Input::integer($_GET, 'page', 1, 1));
	if ($op === 'list' && $mode === 'edit') {
		// A text's address until maintenance task 82b, with the text itself in it.
		$op = 'text';
		$text = resurrection_text_asked($_GET, 'intext', RESURRECTION_TEXT_BYTES);
	} elseif ($op === 'text' || $op === 'save' || $op === 'skip' || $op === 'del') {
		$key = resurrection_text_asked($_GET, 'text', 32);
		if (preg_match('/\A[0-9a-f]{32}\z/', $key) !== 1) throw new InvalidArgumentException('Not a text.');
		$found = resurrection_text_by_key($part, $key);
		// One that somebody else translated for another part meanwhile, or deleted: "Skip This One" goes on in its part all the same.
		if ($found === null && $op !== 'skip') throw new OutOfBoundsException('Text not found.');
		$text = (string)$found;
	}
} catch (Throwable $error) { resurrection_content_failure($error, RESURRECTION_TEXTS_NAME, resurrection_texts_way($part)); }

if ($op === 'step2' || ($op === 'list' && $mode === 'save')) {
	resurrection_content_require_form(RESURRECTION_TEXTS_NAME, resurrection_texts_way($part));
	resurrection_require_post();
	resurrection_content_expired(resurrection_texts_way($part));
}
// Maintenance task 17: the switch for the T beside every text (lib/translator_switch.php), a POST with its token; it comes back here.
if ($op === 'tlinks') resurrection_translator_switch_handle(RESURRECTION_TEXTS_ADDRESS);
// Maintenance task 91: collecting the texts that have no translation, for the whole game.
if ($op === 'collect') resurrection_collect_switch_handle(RESURRECTION_TEXTS_ADDRESS);
if ($op === 'skip') resurrection_done_go(resurrection_texts_next_address($part, $text, $page));
if ($op === 'text' || $op === 'save' || $op === 'del') {
	$editor = new ResurrectionTextEditor($part, $text, true, $page);
	if ($op === 'save') $editor->save();
	if ($op === 'del') $editor->delete();
	$editor->show();
}
resurrection_texts_page($op === 'list' && $listed ? $part : null, $page);
page_footer();
