<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
define("OVERRIDE_FORCED_NAV",true);
require_once("common.php");
// Maintenance task 82b: One Text, which the T beside a text opens, on a paper over the page it stands on, as mail and the Message of the Day are; a window
// until then. What it saves is lib/translation_pages.php's, as Texts to Translate's is.
require_once("lib/translation_pages.php");
tlschema("translatortool");

check_su_access(SU_IS_TRANSLATOR);

// A paper is the player's page, whoever may open it: its way out stands beside the title (resurrection_page_kind()).
$thispage_superuser_level = 0;
resurrection_content_paper(true);
$way = ['Back to the Game', 'badnav.php'];
resurrection_form_refusal(static function () use (&$way): never { resurrection_content_refuse(403, 'Invalid form submission.', RESURRECTION_OLD_FORM, $way); });

$part = $text = '';
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'save', 'del', 'list'], '');
	// `u` and `t` are the part and the text the T was for (lib/translator.php). A form of the page has them in its fields, encoded.
	$source = $_GET;
	if ($op === 'save' || $op === 'del') {
		resurrection_content_require_form(RESURRECTION_TEXTS_NAME, $way);
		$source = ['u' => rawurldecode(\Resurrection\Http\Input::string($_POST, 'uri')), 't' => rawurldecode(\Resurrection\Http\Input::string($_POST, 'text'))];
	}
	$part = resurrection_text_asked($source, 'u', RESURRECTION_PART_BYTES);
	$text = resurrection_text_asked($source, 't', RESURRECTION_TEXT_BYTES);
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, RESURRECTION_TEXTS_NAME, $way); }

$named = $part !== '';
if ($part === RESURRECTION_PART_UNKNOWN) $part = '';

// The list of a part's translations is Texts to Translate's.
if ($op === 'list') {
	header('Location: ' . ($named ? resurrection_texts_address($part) : RESURRECTION_TEXTS_ADDRESS), true, 303);
	exit;
}
// Without a text there is nothing to translate.
if (!$named || $text === '') resurrection_content_failure(new InvalidArgumentException('No text.'), RESURRECTION_TEXTS_NAME, $way);
$way = ResurrectionTextEditor::way($part, $text, false, 1);
$editor = new ResurrectionTextEditor($part, $text, false);
if ($op === 'save') $editor->save();
if ($op === 'del') $editor->delete();
$editor->show();
