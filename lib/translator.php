<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
// translator ready
// addnews ready
// mail ready

function translator_setup(){
	//Determine what language to use
	if (defined("TRANSLATOR_IS_SET_UP")) return;
	define("TRANSLATOR_IS_SET_UP",true);

	global $language, $session;
	$language = "";
	if (isset($session['user']['prefs']['language'])) {
		$language = $session['user']['prefs']['language'];
	}elseif(isset($_COOKIE['language'])){
		$language = $_COOKIE['language'];
	}
	if (!is_string($language) || !preg_match("/\\A[a-z]{2,8}\\z/i", $language)) {
		$language=getsetting("defaultlanguage","en");
	}

	define("LANGUAGE",preg_replace("/[^a-z]/i","",$language));
}

$translation_table = array();
function translate($indata,$namespace=FALSE){
	if (getsetting("enabletranslation", true) == false) return $indata;
	global $session,$translation_table,$translation_namespace,$translatorbuttons;
	if (!$namespace) $namespace=$translation_namespace;
	$outdata = $indata;
	if (!isset($namespace) || $namespace=="")
		tlschema();

	$foundtranslation = false;
	if ($namespace != "notranslate") {
		if (!isset($translation_table[$namespace]) ||
				!is_array($translation_table[$namespace])){
			//build translation table for this page hit.
			$translation_table[$namespace] =
				translate_loadnamespace($namespace,(isset($session['tlanguage'])?$session['tlanguage']:false));
		}
	}

	if (is_array($indata)){
		//recursive translation on arrays.
		$outdata = array();
		while (list($key,$val)=resurrection_array_next($indata)){
			$outdata[$key] = translate($val,$namespace);
		}
	}else{
		if ($namespace != "notranslate") {
			if (isset($translation_table[$namespace][$indata])) {
				$outdata = $translation_table[$namespace][$indata];
				$foundtranslation = true;
				// Remove this from the untranslated texts table if it is
				// in there and we are collecting texts
				// This delete is horrible on very heavily translated games.
				// It has been requested to be removed.
				/*
				if (getsetting("collecttexts", false)) {
					$sql = "DELETE FROM " . db_prefix("untranslated") .
						" WHERE intext='" . addslashes($indata) .
						"' AND language='" . LANGUAGE . "'";
					db_query($sql);
				}
				*/
			} elseif (getsetting("collecttexts", false)) {
				// Bound: the namespace can be the request URI. A failed collection still never stops the page, as in 1.1.2.
				// English is the language the texts are written in, so none of them waits in it (maintenance task 91). A letter's
				// waits in its reader's language, in which it was looked for (translate_mail()).
				$sql = "INSERT IGNORE INTO " .  db_prefix("untranslated") .  " (intext,language,namespace) VALUES (?,?,?)";
				$language = $session['tlanguage'] ?? LANGUAGE;
				if (strtolower($language) !== "en") db_query($sql,false,[(string)$indata, $language, (string)$namespace]);
			}
			// A letter to a reader is not on the page, and its words are not in the translator's language: no T for it.
			if (!isset($session['tlanguage'])) {
				$waiting = count($translatorbuttons ?? array());
				tlbutton_push($indata,!$foundtranslation,$namespace,$outdata);
				if ($foundtranslation) resurrection_translator_finished((string)$outdata, array_slice($translatorbuttons ?? array(), $waiting));
			}
		} else {
			$outdata = $indata;
		}
	}
	return $outdata;
}

function sprintf_translate(){
	global $session,$translatorbuttons;
	$args = func_get_args();
	$waiting = count($translatorbuttons ?? array());
	$setschema = false;
	// Handle if an array is passed in as the first arg
	if (is_array($args[0])) {
		$args[0] = call_user_func_array("sprintf_translate", $args[0]);
	} else {
		// array_shift returns the first element of an array and shortens this array by one...
		if (is_bool($args[0]) && array_shift($args)) {
			tlschema(array_shift($args));
			$setschema = true;
		}
		$args[0] = str_replace("`%","`%%",$args[0]);
		$args[0] = translate($args[0]);
		if ($setschema) {
			tlschema();
		}
 	}
	reset($args);
	resurrection_array_next($args);//skip the first entry which is the output text
	while (list($key,$val)=resurrection_array_next($args)){
		if (is_array($val)){
			//When passed a sub-array this represents an independant
			//translation to happen then be inserted in the master string.
			$args[$key]=call_user_func_array("sprintf_translate",$val);
		}
	}
	ob_start();
	// PHP 8 throws where PHP 5 warned and returned false (a stray % in stored text): keep PHP 5's result.
	$format = array_shift($args);
	$return = \Resurrection\Compatibility\LegacySprintf::format($format, $args);
	// Made with values it is no text of the game's any more: noted, so that nothing looks it up as one. A format of marks alone
	// ("%s") leaves its value what it was.
	if ($args !== array() && !isset($session['tlanguage']) && !in_array($return, $args, true))
		resurrection_translator_finished((string)$return, array_slice($translatorbuttons ?? array(), $waiting), $args);
	$err = ob_get_contents();
	ob_end_clean();
	if ($err > ""){
		$args['error'] = $err;
		debug($err);
	}
	return $return;
}

function translate_inline($in,$namespace=FALSE){
	$out = translate($in,$namespace);
	// Where the text goes is not known here, so its T stands in the line at the end of the page (maintenance task 91;
	// until then wherever the page stood).
	resurrection_translator_loose();
	return $out;
}

/**
 * The words of a letter, a text or one with its values: in the language of the reader $to, or in the page's own with none.
 *
 * What a page has loaded is kept by the part of the game alone ($translation_table), so a letter to a reader has a table of
 * its own while it is made, and the page has its own back after it, also when something throws (maintenance task 91; until
 * then the first language a request had loaded for "mail" was every later letter's). A letter has no T: whoever sends it
 * can't translate it into its reader's language from here.
 */
function translate_mail($in,$to=0){
	global $session,$translation_table;
	if (!is_array($in)) $in=array($in);
	$page = $translation_table;
	tlschema("mail"); // should be same schema like systemmails!
	try {
		if ($to>0){
			$languageResult = db_query("SELECT prefs FROM ".db_prefix("accounts")." WHERE acctid=?", true, [(int)$to]);
			$language = db_fetch_assoc($languageResult);
			$language = \Resurrection\Security\PreferenceState::read($language['prefs'] ?? '')['language'] ?? '';
			// A language that is none is the game's own, as on the reader's pages (translator_setup()).
			if (!is_string($language) || !preg_match("/\\A[a-z]{2,8}\\z/i", $language)) $language = getsetting("defaultlanguage","en");
			$translation_table = array();
			$session['tlanguage'] = $language;
		}
		return call_user_func_array("sprintf_translate", $in);
	} finally {
		unset($session['tlanguage']);
		if ($to>0) $translation_table = $page;
		tlschema();
	}
}

function tl($in){
	$out = translate($in);
	return tlbutton_clear().$out;
}

function translate_loadnamespace($namespace,$language=false){
	if ($language===false) $language = LANGUAGE;
	$page = translator_page($namespace);
	$uri = translator_uri($namespace);
	// Bound: the namespace is often the request URI (tlschema()'s default) or the translator tool's `u`.
	$parameters = [(string)$language, (string)$page];
	if ($page==$uri)
		$where = "uri = ?";
	else {
		$where = "(uri=? OR uri=?)";
		$parameters[] = (string)$uri;
	}
	$sql = "
		SELECT intext,outtext
		FROM ".db_prefix("translations")."
		WHERE language=?
			AND $where";
/*	debug(nl2br(htmlentities($sql, ENT_COMPAT, getsetting("charset", "ISO-8859-1")))); */
	if (!getsetting("cachetranslations",0)) {
		$result = db_query($sql, true, $parameters);
	} else {
		$result = db_query_cached($sql,"translations-".$namespace."-".$language,600,$parameters);
		//store it for 10 Minutes, normally you don't need to refresh this often
	}
	$out = array();
	while ($row = db_fetch_assoc($result)){
		$out[$row['intext']] = $row['outtext'];
	}
	return $out;
}

$translatorbuttons = array();
$seentlbuttons = array();
/** The words of each T this page has made, as the page shows them; and the T's that stand beside no text. T => words. */
$translatorwords = array();
$translatorloose = array();
/** The texts of this page that are finished (resurrection_translator_finished()): text => the T's of what it was made of, T => words. */
$translatorfinished = array();

/**
 * A text the translator is done with, for the page it's making (maintenance task 91): what sprintf_translate() made with
 * values, and what translate() found a translation for. A place that is handed a message which may be one shows it by
 * resurrection_translator_message(), so that it isn't looked up again as a text of its own. $links are the T's of what it was
 * made of, and $values its values, each with the T's of its own.
 *
 * @param list<string> $links
 * @param array<array-key, mixed> $values
 */
function resurrection_translator_finished(string $text, array $links = array(), array $values = array()): string {
	global $translatorfinished,$translatorwords;
	if ($text === "") return $text;
	$made = $translatorfinished[$text] ?? array();
	foreach ($links as $link) if ($link !== "") $made[$link] = $translatorwords[$link] ?? "";
	foreach ($values as $value) if (is_string($value)) $made += $translatorfinished[$value] ?? array();
	$translatorfinished[$text] = $made;
	return $text;
}

/** A message as the page shows it: a finished one as it is, with the T's of what it was made of in the page's line, and any other translated. */
function resurrection_translator_message(string $text): string {
	global $translatorfinished,$translatorloose;
	if (!isset($translatorfinished[$text])) return (string)translate_inline($text);
	resurrection_translator_loose();
	if (resurrection_translator_links_on()) $translatorloose += $translatorfinished[$text];
	return $text;
}

/**
 * One message put together from several texts, each finished or still to translate, with what stands between them: translated
 * part by part, and finished as a whole.
 *
 * @param list<string> $parts
 */
function resurrection_translator_together(array $parts, string $between = " "): string {
	global $translatorbuttons,$translatorfinished;
	$waiting = count($translatorbuttons);
	foreach ($parts as $place=>$part) if (!isset($translatorfinished[$part])) $parts[$place] = (string)translate($part);
	return resurrection_translator_finished(implode($between, $parts), array_slice($translatorbuttons, $waiting), $parts);
}
/**
 * Whether this page shows the translator's T links (maintenance task 17): only for an account with the translator flag
 * that has turned them on for this session (lib/translator_switch.php). 1.1.2 showed them to every translator, beside
 * every text. checkban empties the session before it translates the ban message: no user is no translator, as in PHP 5.
 */
function resurrection_translator_links_on(): bool {
	global $session;
	return (((int)($session['user']['superuser'] ?? 0)) & SU_IS_TRANSLATOR) !== 0 && !empty($session['translator_links']);
}

/**
 * The T's that still wait for a place stand beside no text: they go into the line at the end of the page (maintenance
 * task 91, resurrection_translator_line(), lib/pageparts.php). A text printed where it is translated has its T beside it
 * as ever (tlbutton_pop(), tlbutton_clear()).
 */
function resurrection_translator_gather(): void {
	global $translatorbuttons,$translatorwords,$translatorloose;
	if (!resurrection_translator_links_on()) return;
	foreach ($translatorbuttons as $link) if ($link !== "") $translatorloose[$link] = $translatorwords[$link] ?? "";
	$translatorbuttons = array();
}

/**
 * As resurrection_translator_gather(), where the T's were printed until maintenance task 91: the line break that was printed with them, or
 * without one, stays, so that a page with the T's off is byte for byte what it was.
 */
function resurrection_translator_loose(): void {
	resurrection_translator_gather();
	rawoutput("");
}

/** What the page had printed is dropped (a refusal, lib/web_security.php), and its T's with it. */
function resurrection_translator_forget(): void {
	global $translatorbuttons,$seentlbuttons,$translatorwords,$translatorloose;
	$translatorbuttons = $seentlbuttons = $translatorwords = $translatorloose = array();
}

/** $shown is the text as the page has it: its translation, or itself. */
function tlbutton_push($indata,$hot=false,$namespace=FALSE,$shown=null){
	global $translatorbuttons,$translatorwords;
	global $translation_is_enabled,$seentlbuttons,$session;
	if (!$translation_is_enabled) return;
	if (!$namespace) $namespace="unknown";
	if (resurrection_translator_links_on()){
		if (preg_replace("/[ 	\n\r]|`./",'',$indata)>""){
			if (isset($seentlbuttons[$namespace][$indata])){
				$link = "";
			}else{
				$seentlbuttons[$namespace][$indata] = true;
				require_once("lib/sanitize.php");
				$uri = cmd_sanitize($namespace);
				$uri = comscroll_sanitize($uri);
				$link = "translatortool.php?u=".
					rawurlencode($uri)."&t=".rawurlencode($indata);
				$link = "<a href='$link' class='t".
					($hot?"hot":"")."'>T</a>";
				$translatorwords[$link] = (string)($shown ?? $indata);
			}
			array_push($translatorbuttons,$link);
		}
		return true;
	}else{
		//when user is not a translator, return false.
		return false;
	}
}

function tlbutton_pop(){
	global $translatorbuttons,$session;
	if (resurrection_translator_links_on()){
		return array_pop($translatorbuttons);
	}else{
		return "";
	}
}

function tlbutton_clear(){
	global $translatorbuttons,$session;
	if (resurrection_translator_links_on()){
		$return = tlbutton_pop().join("",$translatorbuttons);
		$translatorbuttons = array();
		return $return;
	}else{
		return "";
	}
}

$translation_is_enabled = true;
function enable_translation($enable=true){
	global $translation_is_enabled;
	$translation_is_enabled = $enable;
}

$translation_namespace = "";
$translation_namespace_stack = array();
function tlschema($schema=false){
	global $translation_namespace,$translation_namespace_stack,$REQUEST_URI;
	if ($schema===false){
		$translation_namespace = array_pop($translation_namespace_stack);
		if ($translation_namespace=="")
			$translation_namespace = translator_uri($REQUEST_URI);
	}else{
		array_push($translation_namespace_stack,$translation_namespace);
		$translation_namespace = $schema;
	}
}

function translator_check_collect_texts()
{
	$tlmax = getsetting("tl_maxallowed",0);

	if (getsetting("permacollect", 0)) {
		savesetting("collecttexts", 1);
	} elseif ($tlmax && getsetting("OnlineCount", 0) <= $tlmax) {
		savesetting("collecttexts", 1);
	} else {
		savesetting("collecttexts", 0);
	}
}

?>
