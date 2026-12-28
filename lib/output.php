<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
require_once __DIR__ . '/../src/Ui/AssetUrl.php';
/**
 * Library Functions for page output.
 *		translator ready
 *		addnews ready
 *		mail ready
 *
 * @author core_module
 */

$nestedtags=array();
$output="";

$block_new_output = false;

/**
 * Block any output statements temporarily
 *
 * @param bool $block should output be blocked
 */
function set_block_new_output($block)
{
	global $block_new_output;
	$block_new_output = $block;
}

/**
 * Raw output (unprocessed) appended to the output buffer
 *
 * @param string $indata
 */
function rawoutput($indata) {
	global $output, $block_new_output;

	if ($block_new_output) return;

	$output .= $indata . "\n";
}

/**
 * Handles color and style encoding, and appends to the output buffer ($output)
 *
 * @param string|array $indata If an array is passed then the format for sprintf is assumed otherwise a simple string is assumed
 *
 * @see sprintf, apponencode
 */
function output_notl($indata){
	global $output, $block_new_output;

	if ($block_new_output) return;

	$args = func_get_args();
	//pop true off the end if we have it
	$last = array_pop($args);
	if ($last!==true){
		array_push($args,$last);
		$priv = false;
	}else{
		$priv = true;
	}
	$out = $indata;
	$args[0]=&$out;
	//apply variables
	if (count($args)>1){
		//special case since we use `% as a color code so often.
		$out = str_replace("`%","`%%",$out);
		// PHP 8 throws where PHP 5 warned and returned false (a stray % in stored text): keep PHP 5's result.
		$format = array_shift($args);
		$out = \Resurrection\Compatibility\LegacySprintf::format($format, $args);
	}
	//holiday text
	if ($priv==false) $out = holidayize($out,'output');
	//`1`2 etc color & formatting
	$out = appoencode($out,$priv);
	//apply to the page.
	$output.=tlbutton_pop().$out;
	$output.="\n";
}

/**
 * Outputs a translated, color/style encoded string to the browser.
 *
 * @param string|array What to output. If an array is passed then the format used by sprintf is assumed
 *
 * @see output_notl
 *
 */
function output(){
	global $block_new_output;

	if ($block_new_output) return;
	$args = func_get_args();
	if (is_array($args[0])) $args = $args[0];
	if (is_bool($args[0]) && array_shift($args)) {
		$schema= array_shift($args);
		$args[0] = translate($args[0],$schema);
	} else {
		$args[0] = translate($args[0]);
	}
	call_user_func_array("output_notl",$args);
}

/**
 * Generate debug output for players who have the SU_DEBUG_OUTPUT flag set in the superuser mask
 *
 * @param string $text The string to output
 * @param bool   $force If true, force debug output even for non SU/non flagged
 */
function debug($text, $force=false){
	global $session, $block_new_output;
	$temp = $block_new_output;
	set_block_new_output(false);
	if ($force || $session['user']['superuser'] & SU_DEBUG_OUTPUT){
		if (is_array($text)){
			// An array is dump_item()'s lines, each key and value written as a text is (maintenance task 22e): 1.1.2
			// wrote appoencode() of them, which left a value's colour open past the line and moved the page's open codes.
			$text = resurrection_debug_dump($text);
		} else {
			// The colour and line codes become markup, closed inside the line (maintenance task 22d): 1.1.2 wrote a text
			// as it was, so a line's "`n" showed as two characters.
			$text = resurrection_debug_html($text);
		}
		rawoutput("<div class='debug'>$text</div>");
	}
	set_block_new_output($temp);
}

/**
 * A debug line's text as HTML (maintenance task 22d). Its colour, format and line codes become markup, as output()
 * renders them: "`n" is a line break, "`0" ends a colour, "`b" is bold. Everything else is written as it is, as 1.1.2
 * wrote the whole line, so a caller's own markup still renders (lib/tabledescriptor.php's <b> and <br>) and nothing is
 * escaped less than before: appoencode() in its trusted mode, which escapes nothing. Two codes are written as they are:
 * "`w", which writes the player's weapon, not a colour or a line (debug() names no weapon, and the trusted mode would
 * write the weapon's name unescaped); and a backtick that ends the text, which begins no code (appoencode() would read
 * past the end of the text, which PHP 8 warns on and the game's error handler stops).
 *
 * The line's markup is closed inside it, so nothing runs on past the line, and the page's open-tag state is left as it
 * was, as resurrection_nav_label() does: of the tags the codes write (div, span, b, i, em), one left open is closed at
 * the end, the last opened first, and an end tag with none of its kind open is dropped (appoencode() closes "`c"'s div
 * with a span when "`H" follows it, as 1.1.2 did).
 *
 * @param mixed $text
 * @return string
 */
function resurrection_debug_html($text){
	global $nestedtags;
	$text = is_scalar($text) || $text === null || $text instanceof \Stringable ? (string)$text : '';
	$tail = "";
	// An odd run of backticks at the end ends in a lone one: the pairs before it are "``", each a backtick.
	if (preg_match('/(?<!`)(?:``)*`\z/', $text)) {
		$text = substr($text, 0, -1);
		$tail = "`";
	}
	// Each code is a backtick and the character after it, read from the left as appoencode() reads them.
	$text = (string)preg_replace_callback('/`./s', static fn (array $code): string => $code[0] === '`w' ? '``w' : $code[0], $text);
	$outer = $nestedtags;
	$nestedtags = array();
	$html = appoencode($text, true);
	$nestedtags = $outer;
	$open = array();
	$html = (string)preg_replace_callback('#<(/?)(div|span|b|i|em)\b[^>]*>#i', static function (array $tag) use (&$open): string {
		$name = strtolower($tag[2]);
		if ($tag[1] === '') {
			$open[] = $name;
			return $tag[0];
		}
		$at = array_search($name, array_reverse($open, true), true);
		if ($at === false) return '';
		$close = '';
		while (count($open) > $at) $close .= '</' . array_pop($open) . '>';
		return $close;
	}, $html);
	while ($open) $html .= '</' . array_pop($open) . '>';
	return $html . $tail;
}

/**
 * An array for debug() (maintenance task 22e): the lines dump_item() writes, "array(2) {", then each entry as
 * 'key' = 'value' on its own line in an indented block, then "}", a nested array the same way inside its entry. Each
 * key and value is written as a debug text is (resurrection_debug_html()), so its markup is closed inside it and the
 * list keeps its shape. 1.1.2 wrote appoencode() of dump_item()'s whole text, which left a value's colour open past the
 * line and moved the page's open codes; closing them once for the whole line would instead close the list's indented
 * block where a later value changes colour. A value that is not an array is read as dump_item() reads it: a stored
 * array's serialized text is shown as that array.
 *
 * @param mixed $item
 * @return string
 */
function resurrection_debug_dump($item){
	$list = is_array($item) ? $item : \Resurrection\Security\ScalarState::read($item);
	if (!is_array($list)) return resurrection_debug_html($item);
	$out = "array(" . count($list) . ") {" . resurrection_presentation("indent");
	foreach ($list as $key => $value) {
		$out .= "'" . resurrection_debug_html($key) . "' = '" . resurrection_debug_dump($value) . "'<br>\n";
	}
	return $out . "</div>}";
}

/**
 * The static script for the template's forms (Phase 5 task 9: showform()'s tabs, its resizable text boxes, a button's
 * confirmation), once a page. (Until Phase 5 task 15, resurrection_ui() told the Resurrection template from a 1.1.2
 * skin, which got none of this; the skins and that check are gone.)
 *
 * @return string
 */
function resurrection_form_script(){
	static $done = false;
	if ($done) return "";
	$done = true;
	// The URL carries the file's version (Phase 6 task 18, N1; src/Ui/AssetUrl.php).
	return "<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/showform.js')."\" defer></script>";
}

/**
 * The page behaviors (Phase 6 task 3, S1): assets/ui/behaviors.js does what 1.1.2's inline scripts and inline event
 * handlers did, from the data attributes the helpers below write. page_header() and popup_header() load it on every
 * page, so the pages pass the Content Security Policy (src/Http/SecurityHeaders.php).
 *
 * @return string
 */
function resurrection_behaviors_script(){
	// The URL carries the file's version (Phase 6 task 18, N1; src/Ui/AssetUrl.php).
	return "<script src=\"".\Resurrection\Ui\AssetUrl::versioned('assets/ui/behaviors.js')."\" defer></script>";
}

/**
 * The game's icons for a page's head (Phase 6 task 17, R5): the dragon eye as favicon.ico (16, 32 and 48 px),
 * favicon.svg and apple-touch-icon.png in the game's folder (scripts/art/build_favicon.py). The paths are relative, so a
 * game in a subfolder finds them. Every frame's head carries them: the template's page and popup heads and the safe
 * frame through {headscript}, which the operator pages and setup.php draw through too. 1.1.2 wrote one shortcut icon
 * link to its own favicon.ico here.
 */
function resurrection_icon_links(){
	return "<link rel=\"icon\" href=\"favicon.ico\" sizes=\"any\">"
		."<link rel=\"icon\" href=\"favicon.svg\" type=\"image/svg+xml\">"
		."<link rel=\"apple-touch-icon\" href=\"apple-touch-icon.png\">";
}

/** An attribute value, escaped for either quote. */
function resurrection_attribute_value(string $value): string {
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A link that opens as popup() opens it: in a window named after the page, of this size (assets/ui/behaviors.js).
 * $desktop opens it so only on a desktop with a mouse, as the header controls did until maintenance task 70. The game's own
 * papers (the mail, the Message of the day, the petition and the help) open in the same tab, and none of their links has it.
 */
function resurrection_popup_attributes(string $size = "550x300", bool $desktop = false): string {
	if (!preg_match('/\A[0-9]+x[0-9]+\z/', $size)) $size = "550x300";
	return ' data-rz-popup="' . $size . '"' . ($desktop ? ' data-rz-popup-media="desktop"' : '');
}

/** A hidden marker: the field with this id gets the focus when the page loads (1.1.2's inline .focus() scripts). */
function resurrection_focus_marker(string $id): string {
	return "<span hidden data-rz-focus='" . resurrection_attribute_value($id) . "'></span>";
}

/**
 * Stored text with its colour and format codes, closed inside itself (Phase 5 task 11): a code the text leaves open (an
 * italic, a colour) ends with the text instead of running on over the rest of the page, as appoencode()'s shared state
 * lets it in 1.1.2. HTML in the text is escaped. For the Resurrection template's mail bodies and MoTD items.
 *
 * @param string $text
 * @return string
 */
function resurrection_appoencode_closed($text){
	global $nestedtags;
	$saved = $nestedtags;
	$nestedtags = [];
	$html = appoencode((string)$text, false);
	foreach (['font' => 'span', 'b' => 'b', 'i' => 'i'] as $key => $tag) {
		if (!empty($nestedtags[$key])) $html .= "</$tag>";
	}
	$nestedtags = $saved;
	return $html;
}

/**
 * Translated or stored text as plain text for HTML (Phase 5 task 11): its colour and format codes dropped, escaped.
 *
 * @param string $text
 * @return string
 */
function resurrection_plain_text($text){
	return htmlspecialchars(full_sanitize((string)$text), ENT_QUOTES, 'UTF-8');
}

/**
 * An operator control's id (Phase 5 task 11): " id='$id'", where the control's label names it
 * (resurrection_label_open($id), or resurrection_label_for($id, ...)).
 *
 * @param string $id
 * @return string
 */
function resurrection_control_id($id){
	return " id='" . htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') . "'";
}

/**
 * Opens the label of the control resurrection_control_id($id) names, around the label text the page prints next. A
 * label never straddles an open colour span (Phase 5 task 9): the colour closes first.
 *
 * @param string $id
 */
function resurrection_label_open($id){
	output_notl("`0");
	rawoutput("<label for='" . htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') . "'>");
}

/** Closes resurrection_label_open()'s label. */
function resurrection_label_close(){
	output_notl("`0");
	rawoutput("</label>");
}

/**
 * A whole label for the control resurrection_control_id($id) names, as text to print: for a control with no label text
 * of its own (the second box of a pair, a row's checkbox), read by screen readers only unless $visible.
 *
 * @param string $id
 * @param string $text plain text, translated here
 * @param bool $visible
 * @param string $detail what the row is (a module's name), after the text, not translated
 * @return string
 */
function resurrection_label_for($id, $text, $visible = false, $detail = ""){
	$label = full_sanitize(translate_inline((string)$text)) . ($detail === "" ? "" : ": " . full_sanitize((string)$detail));
	return "<label for='" . htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') . "'" . ($visible ? "" : " class='rz-sr'") . ">"
		. htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "</label>";
}

/**
 * The class of a form's button (Phase 5 task 9): "button", 1.1.2's, for every button; the form's one primary action
 * adds "rz-button-primary".
 *
 * @param bool $primary whether this is the form's primary action
 * @return string
 */
function resurrection_button_class($primary = false){
	return $primary ? "button rz-button-primary" : "button";
}

/**
 * Presentation the game used to print inline (Phase 5 task 9): a class the template's stylesheet styles. Until Phase 5
 * task 15 the map also kept the markup 1.1.2 printed, for the 1.1.2 skins; the skins and that markup are gone
 * (docs/CHANGES-FROM-1.1.2.md lists each entry's 1.1.2 markup). Modules call it too, so it stays.
 *
 * @param string $key
 * @return string
 */
function resurrection_presentation($key){
	static $markup = array(
		// appoencode(): `c, `> and `<.
		"center" => "<div class='rz-center'>",
		"float-right" => "<div class='rz-float-right'>",
		"float-left" => "<div class='rz-float-left'>",
		// Admin and module tables drawn as a grid of 1px lines (cellspacing over a grey table background).
		"grid" => " class='rz-grid'",
		// A player-facing grid (the warrior list, Dag's bounty list) that fits a phone's width (Phase 6 task 9).
		"grid-fit" => " class='rz-grid rz-fit'",
		// A developer's "Special event triggers" (module_display_events()): a grid whose cells sit in the middle of each
		// row, beside its button (maintenance task 22d).
		"event-triggers" => " class='rz-grid rz-event-triggers'",
		// A form inside a line of text or a table cell.
		"inline-form" => " class='rz-inline'",
		"inline-form-dq" => ' class="rz-inline"',
		"inline-form-flush" => " class='rz-inline'",
		// A button drawn as a link: the editors' delete buttons.
		"link-button" => " class='rz-link-button'",
		// Larger text: a heading-like line.
		"larger" => "<span class='rz-larger'>",
		"larger-end" => "</span>",
		// Narrators' colored lines in the inn and the bundled modules.
		"violet" => "<span class='colBlueViolet'>",
		"grey" => "<span class='colLtBlack'>",
		"white" => "<span class='colLtWhite'>",
		"gold" => "<span class='colLtYellow'>",
		// A warning on the user editor, larger.
		"warning" => "<span class='rz-larger'>",
		// A petition's body, as typed.
		"typed" => "<span class='rz-typed'>",
		"pre-wrap" => "<pre class='rz-typed'>",
		// Nested values (showform's view-only arrays) and a clan's message of the day, indented.
		"indent" => "<div class='rz-indent'>",
		"clan-motd" => "<div class='rz-indent'>",
		// A clan's message and description boxes, two thirds of the width.
		"clan-textarea" => "class='input rz-wide'",
		// A speaker's name in the commentary, a link without its underline.
		"plain-link" => " class='rz-plain-link'",
		// The preferences' Delete Character cell: magenta in 1.1.2, a danger button in the template.
		"danger-cell" => "",
	);
	if (!isset($markup[$key])) return "";
	return $markup[$key];
}

/**
 * Generates the appropriate output based on the LOGD coding system (ie: `b: Bold, `i: Italic)
 *
 * @param string $data The string to be output
 * @param bool $priv Indicates if the passed string ($data) contains HTML
 * @return string An output (HTML) formatted string
 */
function appoencode($data,$priv=false){
	global $nestedtags,$session;
	$start = 0;
	$out="";
	if( ($pos = strpos($data, "`")) !== false) {
		global $nestedtags;
		if (!isset($nestedtags['font'])) $nestedtags['font']=false;
		if (!isset($nestedtags['div'])) $nestedtags['div']=false;
		if (!isset($nestedtags['i'])) $nestedtags['i']=false;
		if (!isset($nestedtags['b'])) $nestedtags['b']=false;
		if (!isset($nestedtags['<'])) $nestedtags['<']=false;
		if (!isset($nestedtags['>'])) $nestedtags['>']=false;
		if (!isset($nestedtags['h'])) $nestedtags['h']=false;

		static $colors = array(
			"1" => "colDkBlue",
			"2" => "colDkGreen",
			"3" => "colDkCyan",
			"4" => "colDkRed",
			"5" => "colDkMagenta",
			"6" => "colDkYellow",
			"7" => "colDkWhite",
			"~" => "colBlack",
			"!" => "colLtBlue",
			"@" => "colLtGreen",
			"#" => "colLtCyan",
			"\$" => "colLtRed",
			"%" => "colLtMagenta",
			"^" => "colLtYellow",
			"&" => "colLtWhite",
			")" => "colLtBlack",
			"e" => "colDkRust",
			"E" => "colLtRust",
			"g" => "colXLtGreen",
			"G" => "colXLtGreen",
			"j" => "colMdGrey",
			"J" => "colMdBlue",
			"k" => "colaquamarine",
			"K" => "coldarkseagreen",
			"l" => "colDkLinkBlue",
			"L" => "colLtLinkBlue",
			"m" => "colwheat",
			"M" => "coltan",
			"p" => "collightsalmon",
			"P" => "colsalmon",
			"q" => "colDkOrange",
			"Q" => "colLtOrange",
			"R" => "colRose",
			"T" => "colDkBrown",
			"t" => "colLtBrown",
			"V" => "colBlueViolet",
			"v" => "coliceviolet",
			"x" => "colburlywood",
			"X" => "colbeige",
			"y" => "colkhaki",
			"Y" => "coldarkkhaki",
 		);
		do {
			++$pos;
			if ($priv === false){
				$out .= HTMLEntities(substr($data, $start, $pos - $start - 1), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
			} else {
				$out .= substr($data, $start, $pos - $start - 1);
			}
			$start = $pos + 1;
			if(isset($data[$pos], $colors[$data[$pos]])) {
				if ($nestedtags['font']) $out.="</span>";
				else $nestedtags['font']=true;
				$out.="<span class='".$colors[$data[$pos]]."'>";
			} else {
				switch($data[$pos] ?? ""){
				case "n":
					$out.="<br>\n";
					break;
				case "0":
					if ($nestedtags['font']) $out.="</span>";
					$nestedtags['font'] = false;
					break;
				case "b":
					if ($nestedtags['b']){
						$out.="</b>";
						$nestedtags['b']=false;
					}else{
						$nestedtags['b']=true;
						$out.="<b>";
					}
					break;
				case "i":
					if ($nestedtags['i']) {
						$out.="</i>";
						$nestedtags['i']=false;
					}else{
						$nestedtags['i']=true;
						$out.="<i>";
					}
					break;
				case "c":
					if ($nestedtags['div']) {
						$out.="</div>";
						$nestedtags['div']=false;
					}else{
						$nestedtags['div']=true;
						$out.=resurrection_presentation("center");
					}
					break;
				case "h":
					if ($nestedtags['h']) {
						$out.="</em>";
						$nestedtags['h']=false;
					}else{
						$nestedtags['h']=true;
						$out.="<em>";
					}
					break;
				case ">":
					if ($nestedtags['>']){
						$nestedtags['>']=false;
						$out.="</div>";
					}else{
						$nestedtags['>']=true;
						$out.=resurrection_presentation("float-right");
					}
					break;
				case "<":
					if ($nestedtags['<']){
						$nestedtags['<']=false;
						$out.="</div>";
					}else{
						$nestedtags['<']=true;
						$out.=resurrection_presentation("float-left");
					}
					break;
				case "H":
					if ($nestedtags['div']) {
						$out.="</span>";
						$nestedtags['div']=false;
					}else{
						$nestedtags['div']=true;
						$out.="<span class='navhi'>";
					}
					break;
				case "w":
					global $session;
					if(!isset($session['user']['weapon']))
						$session['user']['weapon']="";
					// The name without this mark (maintenance task 87); a doubled backtick before a w is no mark.
					$out.=appoencode(preg_replace_callback('/`./s', static fn (array $mark): string => $mark[0] === '`w' ? '' : $mark[0], (string)$session['user']['weapon']),$priv);
					break;
				case "`":
					$out.="`";
					++$pos;
					break;
				default:
					// No code: the mark and the character after it, a letter of two to four bytes (well formed UTF-8) whole.
					// A mark at the end of the text shows as a mark, as in 1.1.2.
					$letter = preg_match('/\G(?:[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})/', $data, $whole, 0, $pos) ? $whole[0] : ($data[$pos] ?? "");
					$out.="`".$letter;
					$start = $pos + strlen($letter);
				}
			}
		} while( ($pos = strpos($data, "`", $pos)) !== false);
	}
	if ($priv === false){
		$out .= HTMLEntities(substr($data, $start), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
	} else {
		$out .= substr($data, $start);
	}
	return $out;
}

$blockednavs = array(
		'blockpartial'=>array(),
		'blockfull'=>array(),
		'blockcat'=>array(),
		'unblockpartial'=>array(),
		'unblockfull'=>array()
	);

/**
 * Called to block the display of a nav
 * if $partial is true, it will block any nav that begins with the given $link.
 * if $partial is false, it will block only navs that have exactly the given $link.
 *
 * @param string $link The URL to block
 * @param bool $partial
 */
function blocknav($link,$partial=false){
	//prevents a script from being able to generate navs on the given $link.
	global $blockednavs;
	$p = ($partial?'partial':'full');
	$blockednavs["block$p"][$link] = true;
	//eliminate any unblocked navs that match this description.
	if (isset($blockednavs["unblock$p"][$link])) {
		unset($blockednavs["unblock$p"][$link]);
	}
	if ($partial){
		reset($blockednavs['unblockpartial']);
		while (list($key,$val)=resurrection_array_next($blockednavs['unblockpartial'])){
			if (substr($link,0,strlen($val))==$val ||
					substr($val,0,strlen($link))==$link){
				unset($blockednavs['unblockpartial'][$val]);
			}
		}
	}
}

/**
 * Unlocks a nav from the blocked navs Array
 * if $partial is true, it will unblock any nav that begins with the given $link.
 * if $partial is false, it will unblock only navs that have exactly the given $link.
 *
 * @param string $link The nav to unblock
 * @param bool $partial If the passed nav is partial or not
 */
function unblocknav($link,$partial=false){
	//prevents a link that was otherwise blocked with blocknav() from
	//actually being blocked.
	global $blockednavs;
	$p = ($partial?'partial':'full');
	$blockednavs["unblock$p"][$link] = true;
	//eliminate any blocked navs that match this description.
	if (isset($blockednavs["block$p"][$link])) {
		unset($blockednavs["block$p"][$link]);
	}
	if ($partial){
		reset($blockednavs['blockpartial']);
		while (list($key,$val)=resurrection_array_next($blockednavs['blockpartial'])){
			if (substr($link,0,strlen($val))==$val ||
					substr($val,0,strlen($link))==$link){
				unset($blockednavs['blockpartial'][$val]);
			}
		}
	}
}

/**
 * Called to block the display of an entire category of navs
 *
 * @param string $cat The category to block
 */
function blocknavcat($cat){
	//prevents a script from being able to generate navs on the given $cat.
	global $blockednavs;
	if(!isset($blockednavs["blockcat"][$cat])) $blockednavs["blockcat"][$cat] = true;
}

/**
 * Unlocks a nav category from the blocked navs Array
 *
 * @param string $cat The category to unblock
 */
function unblocknavcat($cat){
	//prevents a category that was otherwise blocked with blocknavcat() from
	//actually being blocked.
	global $blockednavs;
	//eliminate any blocked nav cats that match this description.
	$blockednavs["blockcat"][$cat] = false;
}

/**
 * The counter a signed-in player's links carry ("c=12-093015"), so that no two pages' links are the same address: a page the
 * browser kept is never shown for a new one, and an old link is told from a new one. A visitor's links carry none: there is
 * nothing to tell apart, and a search engine finds each page at one address (Maintenance task 88).
 */
function resurrection_link_counter(): string {
	global $session;
	return empty($session['loggedin']) ? "" : "c=" . $session['counter'] . "-" . date("His");
}

/** A link with the counter, for a visitor as it is. */
function appendcount($link) {
	$counter = resurrection_link_counter();
	return $counter === "" ? $link : appendlink($link, $counter);
}

function appendlink($link, $new)
{
	if (strpos($link, "?") !== false) {
		return $link . '&' . $new;
	} else {
		return $link . '?' . $new;
	}
}

$navsection="";
$navbysection = array();
$navschema = array();
$navnocollapse = array();
$block_new_navs = false;

/**
 * Allow header/footer code to block/unblock additional navs
 *
 * @param bool $block should new navs be blocked
 */
function set_block_new_navs($block)
{
	global $block_new_navs;
	$block_new_navs = $block;
}

/**
 * Generate and/or store a nav banner for the player
 *
 * @param string $text the display string for the nav banner
 * @param collapse $collapse (default true) can the nav section collapse
 */
function addnavheader($text, $collapse=true,$translate=TRUE)
{
	global $navsection,$navbysection,$translation_namespace;
	global $navschema,$navnocollapse, $block_new_navs,$notranslate;

	if ($block_new_navs) return;

	if (is_array($text)){
		$text = "!array!".serialize($text);
	}
	$navsection=$text;
	if (!array_key_exists($text,$navschema))
		$navschema[$text] = $translation_namespace;
	//So we can place sections with out adding navs to them.
	if (!isset($navbysection[$navsection]))
		$navbysection[$navsection] = array();
	if ($collapse === false) {
		$navnocollapse[$text] = true;
	}
	if ($translate === false) {
		if (!isset($notranslate))
			$notranslate = array();
		array_push($notranslate,array($text,""));
	}
}

/**
 * Generate and/or store the allowed navs or nav banners for the player.
 * If $link is missing - then a banner will be displayed in the nav list
 * If $text is missing - the nav will be stored in the allowed navs for the player but not displayed
 * <B>ALL</B> internal site links that are displayed <B>MUST</B> also call addnav or badnav will occur.
 *
 * @param string $text (optional) The display string for the nav or nav banner
 * @param string $link (optional) The URL of the link
 * @param bool $priv Indicates if the name contains HTML
 * @param bool $pop Indicates if the URL should generate a popup
 * @param string $popsize If a popup - the size of the popup window
 *
 * @see badnav, apponencode
 */

function addnav_notl($text,$link=false,$priv=false,$pop=false,$popsize="500x300"){
	global $navsection,$navbysection,$navschema,$notranslate;
	global $block_new_navs;

	if ($block_new_navs) return;

	if ($link===false) {
		// Don't do anything if text is ""
		if ($text != "") {
			addnavheader($text,TRUE,FALSE);
		}
	}else{
		$args = func_get_args();
		if ($text==""){
			//if there's no text to display, may as well just stick this on
			//the nav stack now.
			call_user_func_array("private_addnav",$args);
		}else{
			if (!isset($navbysection[$navsection]))
				$navbysection[$navsection] = array();
			if (!isset($notranslate))
				$notranslate = array();
			array_push($navbysection[$navsection],$args);
			array_push($notranslate,$args);
		}
	}
}
function addnav($text,$link=false,$priv=false,$pop=false,$popsize="500x300"){
	global $navsection,$navbysection,$translation_namespace,$navschema;
	global $block_new_navs;

	if ($block_new_navs) return;

	if ($link===false) {
		// Don't do anything if text is ""
		if ($text != "") {
			addnavheader($text);
		}
	}else{
		$args = func_get_args();
		if ($text==""){
			//if there's no text to display, may as well just stick this on
			//the nav stack now.
			call_user_func_array("private_addnav",$args);
		}else{
			if (!isset($navbysection[$navsection]))
				$navbysection[$navsection] = array();
			$t = $args[0];
			if (is_array($t)) {
				$t = $t[0];
			}
			if (!array_key_exists($t,$navschema))
				$navschema[$t] = $translation_namespace;
			array_push($navbysection[$navsection],array_merge($args,array("translate"=>false)));
		}
	}
}
/**
 * Says that a link this page adds with addnav() is a press (maintenance task 64): in the menu, in the inn's one group and on the
 * village's map its row or its tile is a form with a button, which posts to $link with this session's form token and a
 * one-use token for $scope, bound to $context. The row keeps its look, its words, its place, its key, the translator's link
 * beside it and its entry among the pages the player may open; its key presses it. Call it beside addnav(), before or after.
 * The page it posts to spends the token (resurrection_consume_action($scope, $context)) and checks everything else itself.
 *
 * Bind $context to what does not change while the player stands on the page, the account and its day for example
 * (`acctid` and `lasthit`): the page may be open for a while, and its live talk goes on. A link that opens a popup, and a link
 * a page shows as its way out, cannot be a press.
 *
 * @param string $link the link, exactly as addnav() takes it
 */
function resurrection_nav_press(string $link, string $scope, string $context): void {
	global $resurrection_nav_presses;
	$resurrection_nav_presses[$link] = array($scope, $context);
}

/**
 * A nav in a place of its own on a page, not in a row of the menu: a link, or for a press (resurrection_nav_press()) its form
 * with a button, around $inner.
 *
 * @param array<string, string> $made what private_addnav() left of the nav, $resurrection_nav_made
 * @param string $inner HTML
 * @param string $class the link's or the button's class
 */
function resurrection_nav_tag(array $made, string $inner, string $class = ''): string {
	$class = $class === '' ? '' : ' class="' . $class . '"';
	if (($made['press'] ?? '') === '') return '<a' . $class . ' href="' . $made['link'] . '"' . $made['accesskey'] . $made['popup'] . '>' . $inner . '</a>';
	return '<form method="POST" action="' . $made['link'] . '" class="rz-navpress">' . $made['press'] . '<button type="submit"' . $class . $made['accesskey'] . '>' . $inner . '</button></form>';
}

/**
 * A press's row: the template's own for a nav, whichever template it is, with its link made a form with a button. Everything
 * else in the row stays. A row with no link in it, which no template of the game's has, becomes the button alone.
 *
 * @param array<string, string> $made $resurrection_nav_made's
 */
function resurrection_nav_press_row(string $row, array $made): string {
	$row = (string)preg_replace_callback('/<a\b([^>]*)>(.*?)<\/a>/s', static function (array $link) use ($made): string {
		$kept = trim((string)preg_replace('/\s*\b(?:href|target|accesskey|aria-keyshortcuts|data-rz-popup(?:-media)?)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $link[1]));
		return '<form method="POST" action="' . $made['link'] . '" class="rz-navpress">' . $made['press'] . '<button type="submit"' . ($kept === '' ? '' : ' ' . $kept) . $made['accesskey'] . '>'
			. $link[2] . '</button></form>';
	}, $row, 1, $found);
	return $found === 1 ? $row : resurrection_nav_tag($made, $made['html'], 'rz-navitem nav');
}

/**
 * Determine if a nav/URL is blocked
 *
 * @param string $link The nav to check
 * @return bool
 */
function is_blocked($link)
{
	global $blockednavs;
	if (isset($blockednavs['blockfull'][$link])) return true;
	reset($blockednavs['blockpartial']);
	while (list($l,$dummy)=resurrection_array_next($blockednavs['blockpartial'])){
		$shouldblock = false;
		if (substr($link,0,strlen($l))==$l) {
			if (isset($blockednavs['unblockfull'][$link]) &&
					$blockednavs['unblockfull'][$link]) return false;
			reset($blockednavs['unblockpartial']);
			while (list($l2,$dummy)= resurrection_array_next($blockednavs['unblockpartial'])){
				if (substr($link,0,strlen($l2))==$l2){
					return false;
				}
			}
			return true;
		}
	}
	return false;
}


/**
 * Determine how many navs are available
 *
 * @param string $section The nav section to check
 * @return int
 */
function count_viable_navs($section)
{
	global $navbysection, $blockednavs;
	
	if (isset($blockednavs['blockcat'][$section]) && $blockednavs['blockcat'][$section] == true) {
		return 0;
	}
	$count = 0;
	$val = $navbysection[$section];
	reset($val);
	if (count($val) > 0) {
		while(list($k, $nav) = resurrection_array_next($val)) {
			if (is_array($nav) && count($nav) > 0) {
				$link = $nav[1]; // [0] is the text, [1] is the link
				if (!is_blocked($link)) $count++;
			}
		}
	}
	return $count;
}


/**
 * Determins if there are any navs for the player
 *
 * @return bool
 */
function checknavs() {
	global $navbysection, $session;

	// If we already have navs entered (because someone stuck raw links in)
	// just return true;
	if (is_array($session['allowednavs']) &&
			count($session['allowednavs']) > 0) return true;

	// If we have any links which are going to be stuck in, return true
	reset($navbysection);
	while(list($key, $val) = resurrection_array_next($navbysection)) {
		if (count_viable_navs($key) > 0) {
			reset($val);
			while(list($k, $v) = resurrection_array_next($val)) {
				if (is_array($v) && count($v) > 0) return true;
			}
		}
	}

	// We have no navs.
	return false;
}

/**
 * Puts nav sections inside one disclosure (Maintenance task 14): a details element, closed, whose summary is $summary,
 * so a long run of sections (the module settings links on the Settings pages) does not push the page down. It opens with
 * no script, and every link inside it is still an ordinary nav, allowed and keyed as before. For the navs being built
 * for this page: buildnavs() draws it and forgets it.
 *
 * @param list<string> $sections the sections' keys in $navbysection
 */
function resurrection_nav_disclose(array $sections, string $summary): void {
	global $resurrection_nav_disclosures;
	if (!is_array($resurrection_nav_disclosures)) $resurrection_nav_disclosures = array();
	$resurrection_nav_disclosures[] = array('sections' => array_values($sections), 'summary' => $summary);
}

/**
 * Names this page's way out (Maintenance task 47): the link its frame shows beside the title, in place of the one
 * \Resurrection\Ui\WayOut picks from the page's navs, and what it says. The link stays an ordinary nav. When the page
 * has a nav to that link already, that nav is the way out, and stays one nav; when it has none, this adds one. A link the
 * page blocks is not shown, and the usual rules pick another. Call it once, any time before page_footer(); the last
 * call counts.
 *
 * @param string $link the link, as addnav() takes it
 * @param string|array $label what it says, "The Forest": translated here, an array as addnav() takes one
 */
function resurrection_way_out($link, $label){
	global $resurrection_way_out;
	$label = is_array($label) ? call_user_func_array("sprintf_translate", $label) : translate_inline($label);
	$resurrection_way_out = array('link'=>(string)$link, 'label'=>trim((string)$label));
}

/**
 * A nav's English text as plain text (Maintenance task 47): its values in place, its key and its color codes dropped.
 *
 * @param string|array $text the text as addnav() took it
 * @return string
 */
function resurrection_nav_english($text){
	require_once __DIR__ . '/sanitize.php';
	$text = is_array($text) ? (string)call_user_func_array("sprintf", $text) : (string)$text;
	if (substr($text, 1, 1) == "?") $text = substr($text, 2);
	return trim(full_sanitize(str_replace("__", "", $text)));
}

/**
 * The page's ways out among the navs still to be built (Maintenance task 47), by section and place in it: each one's
 * English text, whether it is the one that stands beside the title, and the label the page itself gave it, if any. A
 * blocked nav is none, nor is one that opens a popup. A way out the page named (resurrection_way_out()) that no nav of
 * the page links to is added here, so that the page allows it like any other nav.
 *
 * @return array<string, array{english: string, chosen: bool, label: string|null}> keyed "section\nplace"
 */
function resurrection_nav_ways(){
	global $navbysection, $navschema, $notranslate, $session, $resurrection_way_out;
	require_once __DIR__ . '/sanitize.php';
	require_once __DIR__ . '/../src/Ui/WayOut.php';
	$named = is_array($resurrection_way_out ?? null) && $resurrection_way_out['link'] !== '' && $resurrection_way_out['label'] !== ''
		&& !is_blocked($resurrection_way_out['link']) ? $resurrection_way_out : null;
	$resurrection_way_out = null;
	$ways = array(); $chosen = null;
	foreach ($navbysection as $section=>$navs) {
		if (count_viable_navs($section) == 0) continue;
		foreach ($navs as $place=>$nav) {
			if (!is_array($nav) || !is_string($nav[1] ?? null) || in_array($nav[1], array("", "!!!addraw!!!"), true)) continue;
			if (!empty($nav[3]) || is_blocked($nav[1])) continue;
			$english = resurrection_nav_english($nav[0]);
			$mine = $named !== null && $nav[1] === $named['link'];
			if (!$mine && !\Resurrection\Ui\WayOut::leaves($english)) continue;
			$ways["$section\n$place"] = array('link'=>$nav[1], 'english'=>$english);
			if ($mine) $chosen = "$section\n$place";
		}
	}
	if ($named !== null && $chosen === null) {
		$nav = array($named['label'], $named['link']);
		$notranslate[] = $nav;
		$section = \Resurrection\Ui\WayOut::LEAVE;
		if (!isset($navschema[$section])) $navschema[$section] = "nav";
		$navbysection[$section][] = $nav;
		$chosen = $section."\n".array_key_last($navbysection[$section]);
		$ways[$chosen] = array('link'=>$nav[1], 'english'=>resurrection_nav_english($named['label']));
	}
	$label = $chosen === null ? null : resurrection_nav_english($named['label']);
	if ($chosen === null) $chosen = \Resurrection\Ui\WayOut::pick($ways, full_sanitize((string)($session['user']['location'] ?? '')));
	foreach ($ways as $key=>$way) {
		$ways[$key] = array('english'=>$way['english'], 'chosen'=>$key === $chosen, 'label'=>$key === $chosen ? $label : null);
	}
	return $ways;
}

/**
 * Builds navs for display
 *
 * With $leave an array (Maintenance task 47, a signed-in player's page), the page's ways out are left out of what this
 * returns and put in $leave instead, for the frame to show last and beside the title (resurrection_wayout_menu() in
 * lib/pageparts.php). Every nav is still built once and in its own place, so each keeps the key and the one entry in
 * allowednavs it has always had; only its row moves. A heading with nothing left under it is left out.
 *
 * On a page that asked for a map ($resurrection_nav_map an array, Maintenance task 56: the village, lib/village_map.php) the
 * navs are built the same and nothing is returned: each is put there with the heading it stands under, for the page to show
 * in its own place. Of its ways out only the one beside the title goes to $leave.
 *
 * @param array|null $leave
 * @return string Output formatted navs
 */
function buildnavs(&$leave = null){
	global $navbysection, $navschema, $session, $navnocollapse, $resurrection_nav_disclosures, $resurrection_nav_made, $resurrection_nav_map;
	$map = is_array($resurrection_nav_map ?? null);
	$ways = is_array($leave) ? resurrection_nav_ways() : array();
	reset($navbysection);
	$builtnavs="";
	// Each disclosure opens before the first of its sections that has a link to show, and closes after the last.
	$opens = array(); $closes = array();
	foreach (is_array($resurrection_nav_disclosures) ? $resurrection_nav_disclosures : array() as $disclosure) {
		$shown = array_values(array_filter(array_keys($navbysection), static fn ($section): bool =>
			in_array((string)$section, array_map('strval', $disclosure['sections']), true) && count_viable_navs($section) > 0));
		if ($shown === array()) continue;
		$opens[(string)$shown[0]] = '<details class="rz-navmore"><summary class="rz-navmore-summary">'
			. htmlspecialchars($disclosure['summary'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</summary><div class="rz-navmore-links">';
		$closes[(string)$shown[count($shown) - 1]] = "</div></details>\n";
	}
	if ($map) $opens = $closes = array();
	while (list($key,$val)=resurrection_array_next($navbysection)){
		$tkey = $key;
		$navbanner="";
		if (count_viable_navs($key)>0){
			$builtnavs .= $opens[(string)$tkey] ?? '';
			// A section whose heading the page's frame does not show (the staff shell's "This page" links, Maintenance
			// task 13: superusernav()'s "Navigation", whose two links the shell's own navigation took over).
			if ($key>"" && empty($GLOBALS['resurrection_nav_nobanner'][$tkey])) {
				if ($session['loggedin']) tlschema($navschema[$key]);
				if (substr($key,0,7)=="!array!"){
					$key = \Resurrection\Security\ScalarState::read(substr($key,7));
				}
				$navbanner = private_addnav($key);
				if ($session['loggedin']) tlschema();
			}

			$style = "default";
			$collapseheader = "";
			$collapsefooter = "";

			if ($tkey > "" && (!array_key_exists($tkey,$navnocollapse) || !$navnocollapse[$tkey])) {
				// Generate the collapsable section header
                // A translated heading is an argument array, not an HTML/string identifier.
                $args = array("name"=>is_array($key) ? "nh-".hash('sha256',$tkey) : "nh-{$key}",
                        "title"=>is_array($key) ? sprintf_translate($key) : ($key ? $key : "Unnamed Navs"));
				$args = modulehook("collapse-nav{", $args);
				if (isset($args['content']))
					$collapseheader = $args['content'];
				if (isset($args['style']))
					$style = $args['style'];
				if (!($key > "") && $style == "classic") {
					$navbanner = "<TR><TD>";
				}
			}

			reset($val);
			$sublinks = "";
			$moved = false;
			$handed = array();
			while (list($k,$v)=resurrection_array_next($val)){
				if (is_array($v) && count($v)>0){
					// Navigation metadata is not a PHP named argument.
                    unset($v['translate']);
					$resurrection_nav_made = null;
					$row = call_user_func_array('private_addnav', array_values($v));
					if (isset($ways["$tkey\n$k"]) && (!$map || $ways["$tkey\n$k"]['chosen'])) {
						// A way out: its row goes last, under Leave.
						$leave[] = array('row'=>$row, 'nav'=>$resurrection_nav_made) + $ways["$tkey\n$k"];
						$moved = true;
						continue;
					}
					if ($map) {
						// A blocked nav made nothing.
						if ($row !== false) $handed[] = array('nav'=>array_values($v), 'row'=>$row, 'made'=>$resurrection_nav_made);
						continue;
					}
                    $sublinks .= $row;
				}//end if
			}//end while

			// Generate the enclosing collapsable section footer
			if ($tkey > "" && (!array_key_exists($tkey,$navnocollapse) || !$navnocollapse[$tkey])) {
				$args = modulehook("}collapse-nav");
				if (isset($args['content']))
					$collapsefooter = $args['content'];
			}
			if ($map) {
				if ($handed !== array()) $resurrection_nav_map[] = array('section'=>(string)$tkey, 'heading'=>$navbanner, 'navs'=>$handed);
				continue;
			}
			// Every row of this section was a way out: its heading, and what a module put around its rows, go too.
			if ($moved && trim($sublinks) == "") {
				$navbanner = ""; $collapseheader = ""; $collapsefooter = "";
				$style = "default";
			}

			switch ($style) {
			case "classic":
				$navbanner = str_replace("</tr>","",$navbanner);
				$navbanner = str_replace("</td>","",$navbanner);
				// Build the nav section
				$builtnavs .= "{$navbanner}{$collapseheader}<TABLE align='left'>{$sublinks}</TABLE>{$collapsefooter}</TR></TD>\n";
				break;
			case "default":
			default:
				// Is style isn't set (should the module not be active)
				// - this catches it
				// Build the nav section
				$builtnavs .= "{$navbanner}{$collapseheader}{$sublinks}{$collapsefooter}\n";
				break;
			}
			$builtnavs .= $closes[(string)$tkey] ?? '';
		}//end if
	}//end while
	$navbysection = array();
	$resurrection_nav_disclosures = array();
	return $builtnavs;
}//end function

$accesskeys=array();
$quickkeys=array();

/**
 * A nav label as HTML for the key badge layout (Phase 5 task 6): appoencode() on the label alone, every tag it opens
 * closed at its end, and the page's open-tag state left as it was. 1.1.2 let a color a label left open run into the
 * next label, which then began with a stray </span>; inside the label's own element that would close the element.
 *
 * @param string $text
 * @param bool $priv
 * @return string
 */
function resurrection_nav_label($text, $priv=false){
	global $nestedtags;
	$outer = $nestedtags;
	$nestedtags = array();
	$html = appoencode($text, $priv);
	foreach (array('h'=>'</em>', 'i'=>'</i>', 'b'=>'</b>', 'font'=>'</span>', 'div'=>'</div>', '<'=>'</div>', '>'=>'</div>') as $tag=>$close) {
		if (!empty($nestedtags[$tag])) $html .= $close;
	}
	$nestedtags = $outer;
	return $html;
}
/**
 * Private functions (Undocumented)
 *
 * @param string $text
 * @param string $link
 * @param bool $priv
 * @param bool $pop
 * @param string $popsize
 * @return mixed
 */
function private_addnav($text,$link=false,$priv=false,$pop=false,$popsize="500x300"){
	//don't call this directly please.  I'll break your thumbs if you do.
	global $nav,$session,$accesskeys,$REQUEST_URI,$quickkeys,$navschema,$notranslate,$resurrection_nav_made,$resurrection_nav_presses;

	if (is_blocked($link)) return false;
	$press = is_string($link) && $pop != true ? ($resurrection_nav_presses[$link] ?? null) : null;
	// A paper opens in the same tab, whoever adds the link (maintenance task 70); its address takes no counter.
	$paper = is_string($link) && resurrection_paper_address($link);
	if ($paper) $pop = false;

	$thisnav = "";
	$unschema = 0;
	$translate=true;
	if (isset($notranslate))
		if (in_array(array($text,$link),$notranslate)) $translate=false;

	if (is_array($text)){
		if ($text[0] && $session['loggedin']) {
			if ($link === false) $schema = "!array!" . serialize($text);
			else $schema = $text[0];
			if ($translate) {
				tlschema($navschema[$schema]);
				$unschema = 1;
			}
		}
		if ($link != "!!!addraw!!!") {
			if ($translate) $text[0] = translate($text[0]);
			$text = call_user_func_array("sprintf",$text);
		} else {
			$text = call_user_func_array("sprintf",$text);
		}
	}else{
		if ($text && $session['loggedin'] && $translate) {
			tlschema($navschema[$text]);
			$unschema = 1;
		}
		if ($link != "!!!addraw!!!" && $text>"" && $translate) $text = translate($text); //leave the hack in here for now, use addnav_notl please
	}

	$extra="";
	$ignoreuntil="";
	if ($link===false){
		$text = holidayize($text,'nav');
		$thisnav.=tlbutton_pop().templatereplace("navhead",array("title"=>appoencode($text,$priv)));
	}elseif ($link === "") {
		$text = holidayize($text,'nav');
		$thisnav.=tlbutton_pop().templatereplace("navhelp",array("text"=>appoencode($text,$priv)));
	} elseif ($link == "!!!addraw!!!") {
		$thisnav .= $text;
	}else{
		if ($text!=""){
			// None on a visitor's page (Maintenance task 88).
			$extra=resurrection_link_counter();
			if ($extra!="") $extra=(strpos($link,"?")?"&":"?").$extra;
			// The template's navitem part shows the hotkey as a key badge before a plain label (Phase 5 task 6): no
			// "(X) " prefix and no `H marking in the label. The key is decided below exactly as 1.1.2 decides it, on the
			// same text. 1.1.2's marking, for a skin without {key}, went with the skins (Phase 5 task 15).
			$label = false;
			//hotkey for the link.
			$key="";
			if ($text[1]=="?") {
				// check to see if a key was specified up front.
				$hchar = strtolower($text[0]);
				if ($hchar==' ' || array_key_exists($hchar,$accesskeys) && $accesskeys[$hchar]==1){
					$text = substr($text,2);
					$text = holidayize($text,'nav');
					if ($hchar == ' ') $key = " ";
				}else{
					$key = $text[0];
					$text = substr($text,2);
					$text = holidayize($text,'nav');
					$found=false;
					$text_len = strlen($text);
					for ($i=0;$i<$text_len; ++$i){
						$char = $text[$i];
						if ($ignoreuntil == $char){
							$ignoreuntil="";
						}else{
							if ($ignoreuntil<>""){
								if ($char=="<") $ignoreuntil=">";
								if ($char=="&") $ignoreuntil=";";
								if ($char=="`") $ignoreuntil=$text[$i+1];
							}else{
								if ($char==$key) {
									$found=true;
									break;
								}
							}
						}
					}
					if ($found==false) {
						//the hotkey for this link wasn't actually in the
						//text, prepend it in parens.
						// The badge shows the key, so the label is the text without the prefix (or its "__" place).
						$label = str_replace("__", "", $text);
						if (strpos($text, "__") !== false) {
							$text=str_replace("__", "(".$key.") ", $text);
						}else{
							$text="(".strtoupper($key).") ".$text;
						}
						$i=strpos($text, $key);
					}
				}
			} else {
				$text = holidayize($text,'nav');
			}

			if ($key==""){
				//we have no previously defined key.  Look for a new one.
				for ($i=0;$i<strlen($text); $i++){
					$char = substr($text,$i,1);
					if ($ignoreuntil == $char) {
						$ignoreuntil="";
					}else{
						if ((isset($accesskeys[strtolower($char)]) && $accesskeys[strtolower($char)]==1) || (strpos("abcdefghijklmnopqrstuvwxyz0123456789", strtolower($char)) === false) || $ignoreuntil<>"") {
							if ($char=="<") $ignoreuntil=">";
							if ($char=="&") $ignoreuntil=";";
							if ($char=="`") $ignoreuntil=substr($text,$i+1,1);
						}else{
							break;
						}
					}
				}
			}
			if (!isset($i)) $i=0;
			if ($i<strlen($text) && $key != ' '){
				$key=substr($text,$i,1);
				$accesskeys[strtolower($key)]=1;
				$keyrep=" accesskey=\"$key\" ";
			}else{
				$key="";
				$keyrep="";
			}

			if ($label === false) $label = $text;
			if ($key=="" || $key==" "){
			}else{
				// The page's key map (resurrection_nav_keys() in lib/pageparts.php, read by assets/ui/keys.js): what
				// 1.1.2's inline key script did for this key, as data. 1.1.2 stored the script line itself.
				if ($pop){
					if ($popsize==""){
						$quickkeys[$key]=array("open", $link);
					}else{
						$quickkeys[$key]=array_merge(array("popup", $link), popup_window($link,$popsize));
					}
				}elseif ($press !== null) {
					// Its key presses its button (assets/ui/keys.js finds it by the key, which a selector must be able to hold).
					if (preg_match('/\A[^"\\\\]\z/', $key) === 1) $quickkeys[$key]=array("press");
				}else{
					$quickkeys[$key]=array("go", $paper ? $link : $link.$extra);
				}
			}
			$parts = array(
				"text"=>resurrection_nav_label($label,$priv),
				"link"=>HTMLEntities($link.($pop!=true && !$paper?$extra:""), ENT_COMPAT, getsetting("charset", "ISO-8859-1")),
				"accesskey"=>$keyrep,
				// A popup nav opens as popup() did, from data for assets/ui/behaviors.js (Phase 6 task 3); 1.1.2 wrote an onClick.
				"popup"=>($pop==true ? "target='_blank'".($popsize>""?resurrection_popup_attributes($popsize):"") : "")
				);
			// The badge (aria-hidden in the part) shows the key; the link's name is the label alone, and
			// aria-keyshortcuts names the key beside accesskey.
			$shown = ($key=="" || $key==" ") ? "" : htmlspecialchars($key, ENT_QUOTES, getsetting("charset", "ISO-8859-1"));
			$parts["key"] = $shown;
			$parts["accesskey"] = $shown=="" ? "" : " accesskey=\"$shown\" aria-keyshortcuts=\"$shown\" ";
			// What this nav became, for the way out beside the title (Maintenance task 47): the same address and key. For the
			// village's map (Maintenance task 56) all of it: its label as HTML, its key, its popup, and the translator's T link.
			$button = tlbutton_pop();
			$resurrection_nav_made = array("link"=>$parts["link"], "accesskey"=>$parts["accesskey"], "text"=>$label,
				"html"=>$parts["text"], "key"=>$shown, "popup"=>$parts["popup"], "button"=>(string)$button, "press"=>"");
			$n= templatereplace("navitem",$parts);
			if ($press === null) $n = str_replace("<a ",$button."<a ",$n);
			else {
				// A press (maintenance task 64): the same row with a button in its form, sent once from the page. data-rz-nav
				// tells resurrection_button_keys() that this button's key was given out here.
				require_once __DIR__ . '/player_mutation.php';
				$resurrection_nav_made["press"] = resurrection_action_fields($press[0], $press[1]);
				$resurrection_nav_made["accesskey"] = ($shown=="" ? "" : rtrim($parts["accesskey"]).' data-rz-key="'.strtoupper($shown).'"').' data-rz-nav'.resurrection_button_once();
				$n = $button.resurrection_nav_press_row($n, $resurrection_nav_made);
			}
			$thisnav.=$n;
		}
		$session['allowednavs'][$link.$extra]=true;
		$session['allowednavs'][str_replace(" ", "%20", $link).$extra]=true;
		$session['allowednavs'][str_replace(" ", "+", $link).$extra]=true;
		if (($pos = strpos($link, "#")) !== false) {
			$sublink = substr($link, 0, $pos);
			$session['allowednavs'][$sublink.$extra]=true;
		}

	}
	if ($unschema) tlschema();
	$nav .= $thisnav;
	return $thisnav;
}

/**
 * Determine how many navs are available
 *
 * @return int The number of legal navs
 */
function navcount(){
	//returns count of total navs added, be it they are pending addition or
	//actually added.
	global $session,$navbysection;
	$c=count($session['allowednavs']);
	reset($navbysection);
	while (list($key,$val)=resurrection_array_next($navbysection)){
		if (is_array($val)) $c+=count($val);
	}
	reset($navbysection);
	return $c;
}

/**
 * Reset and wipe the navs
 *
 */
function clearnav(){
	$session['allowednavs']=array();
}

/**
 * Reset the output and wipe the navs
 *
 */
function clearoutput(){
	global $output,$nestedtags,$header,$nav,$session;

	clearnav();
	$output="";
	unset($nestedtags);
	$header="";
	$nav="";
}

?>
