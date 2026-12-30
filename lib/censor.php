<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
/**
 * What a text is to a player who reads it through the word filter: each word the filter finds is masked, but for the ones that are always allowed. A
 * moderator's own text goes through whole, with a line that says what it would have been.
 *
 * Since maintenance task 82 every find of a word is looked at, and masked where it stands. Until then the first find that was allowed ended the look at
 * its pattern, so that whatever came after it passed; and what was masked was the first place in the text with the same letters.
 */
function soap($input,$debug=false,$skiphook=false){
	global $session;
	if (!getsetting("soap",1)) return $input;
	$filtered = resurrection_filter((string)$input, nasty_word_list(), good_word_list());
	if ($debug) {
		foreach ($filtered['finds'] as $find) {
			if ($find['masked'] === null) output("This word is ok because it was caught by an exception: `b`^%s`7`b`n",$find['word']);
			else output("`7This word is not ok: \"`%%s`7\"; it blocks on the pattern `i%s`i at \"`\$%s`7\".`n",$find['word'],$find['pattern'],$find['masked']);
		}
	}
	if (!$filtered['changed']) return $input;
	if ($session['user']['superuser'] & SU_EDIT_COMMENTS) {
		output("`0The filter would have tripped on \"`#%s`0\" but since you're a moderator, I'm going to be lenient on you.  The text would have read, \"`#%s`0\"`n`n",$input,$filtered['text']);
		return $input;
	}
	if (!$skiphook) modulehook("censor", array("input"=>$input));
	return $filtered['text'];
}

/**
 * What one pattern of the word filter finds in a text without color codes: the whole of each find, what of it is masked, and where that begins.
 *
 * A pattern is made of a word of the list, and a host can store one that PHP can't read, such as "(". It finds nothing, so that the filter goes on with
 * the others: PHP warns of it, and lib/errorhandling.php throws on a warning, behind an @ too. One that finds nothing at all, such as "x?", would find
 * it everywhere and without end, so it is passed over in the same way, and so is one that finds what the filter itself puts where it masked
 * (resurrection_filter_finds_mask()).
 *
 * What is masked is the word in the find, not what a * let stand beside it. Where the word stands there twice or more in a row, with nothing between, a
 * pattern finds them as one, and the first with the letters of the last is masked; what is left is looked at again (resurrection_filter()).
 * @return list<array{word: string, begins: int, masked: string, at: int}>
 */
function resurrection_filter_finds(string $pattern, string $text): array {
	if ($pattern === '' || resurrection_filter_moves($pattern)) return [];
	try { $times = (int)@preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE); }
	catch (ErrorException) { return []; }
	if ($times === 0 || resurrection_filter_finds_mask($pattern)) return [];
	$finds = [];
	for ($x = 0; $x < $times; $x++) {
		[$whole, $begins] = $matches[0][$x];
		[$word, $at] = $matches[1][$x] ?? $matches[0][$x];
		if (strlen($whole) < strlen($word)) [$whole, $begins, $word, $at] = [$word, $at, $whole, $begins];
		$length = strlen($word);
		if ($length === 0) return [];
		$first = $at;
		while ($first - $length >= $begins && preg_match($pattern, substr($text, $first - $length, $length)) === 1) $first -= $length;
		$finds[] = ['word' => $whole, 'begins' => $begins, 'masked' => $word, 'at' => (int)strpos($text, $word, $first)];
	}
	return $finds;
}

/** Whether a pattern has a \K in it, by which a find begins at another place than its word: a word with one is passed over too (maintenance task 89). */
function resurrection_filter_moves(string $pattern): bool {
	return str_contains($pattern, '\\K') && preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\K/', $pattern) === 1;
}

/**
 * Whether a pattern finds a run of _ alone, which is what stands in a text where the filter masked. A word such as ".", "\w" or "a|_" does, and would find
 * its own masks again and again, so the filter can't use it. A run of 1 to 120 is asked for, once for each pattern in a request; resurrection_filter()
 * ends for a longer one.
 */
function resurrection_filter_finds_mask(string $pattern): bool {
	static $finds = [];
	if (!isset($finds[$pattern])) {
		$finds[$pattern] = false;
		for ($length = 1; $length <= 120 && !$finds[$pattern]; $length++) {
			$found = preg_match($pattern, str_repeat('_', $length));
			// PHP gave up on a run of this length, there being too many ways to read it, and a longer one has more.
			if ($found === false) break;
			$finds[$pattern] = $found === 1;
		}
	}
	return $finds[$pattern];
}

/**
 * The word filter's work on a text, whoever asks and whether it is on or off: the text as a player reads it, whether that is another than the one given,
 * and each find, in the order it was made: the word, the pattern that found it with its key in $patterns, and what of it is masked, null for one that is
 * always allowed.
 * @param array<int|string, string> $patterns nasty_word_list()'s
 * @param array<int|string, string> $allowed good_word_list()'s
 * @return array{text: string, changed: bool, finds: list<array{word: string, pattern: string, by: int|string, masked: string|null}>}
 */
function resurrection_filter(string $input, array $patterns, array $allowed): array {
	require_once 'lib/sanitize.php';
	// The color code-less (fully sanitized) input, against which we search. A word that is found is dropped from it.
	$output = $plain = (string)full_sanitize($input);
	// The mask of displayable chars that should be masked out; X displays, _ masks.
	$mix_mask = str_repeat("X", strlen($output));
	$exceptions = array_flip($allowed);
	$finds = $passed = [];
	$changed_content = false;
	foreach ($patterns as $by => $pattern) {
		do {
			$again = false;
			foreach (resurrection_filter_finds((string)$pattern, $output) as $find) {
				// One whose letters are all masked already is no find: each look masks something more or is the last, whatever the pattern is.
				$length = strlen($find['masked']);
				if (strspn($mix_mask, "_", $find['at'], $length) === $length) continue;
				// Told in the letters that were typed, for some may be masked by now.
				$told = ['word' => substr($plain, $find['begins'], strlen($find['word'])), 'pattern' => $pattern, 'by' => $by, 'masked' => $find['masked']];
				if (isset($exceptions[strtolower($find['word'])])) {
					if (!isset($passed[$by][$find['at']])) $finds[] = ['masked' => null] + $told;
					$passed[$by][$find['at']] = true;
					continue;
				}
				$finds[] = $told;
				$pad = str_repeat("_", $length);
				$output = substr_replace($output, $pad, $find['at'], $length);
				$mix_mask = substr_replace($mix_mask, $pad, $find['at'], $length);
				$again = $changed_content = true;
			}
		} while ($again);
	}
	if (!$changed_content) return ['text' => $input, 'changed' => false, 'finds' => $finds];
	$final_output = $input;
	$y = 0; //position within final output
	$pad = '#@%$!';
	$letter = '(?:[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})'; // of two to four bytes, well formed UTF-8
	for ($x=0; $x<strlen($mix_mask); $x++){
		while (substr($final_output,$y,1)=="`"){
			//when encountering appo encoding, skip over it: the mark and the character after it, a letter whole, as full_sanitize() does.
			$y += 1 + (preg_match("/\\G$letter/", $final_output, $whole, 0, $y+1) ? strlen($whole[0]) : 1);
		}
		//this character should be masked out.
		if (substr($mix_mask,$x,1)=="_"){
			$final_output = substr($final_output,0,$y) .
				substr($pad,$x % strlen($pad),1) .
				substr($final_output,$y+1);
		}
		$y++;
	}
	// The mask covers a letter whole or not at all.
	if ($final_output !== $input && preg_match_all("/$letter/", $input, $letters, PREG_OFFSET_CAPTURE)) {
		foreach ($letters[0] as list($whole, $p)) {
			$len = strlen($whole);
			$now = substr($final_output,$p,$len);
			if ($now !== $whole && strspn($now,$pad) < $len) $final_output = substr_replace($final_output, substr($pad.$pad,$p % strlen($pad),$len), $p, $len);
		}
	}
	return ['text' => $final_output, 'changed' => true, 'finds' => $finds];
}

/**
 * Whether the word filter would change a text, by the filter's own lists, nasty_word_list() and good_word_list(),
 * matched the way soap() matches them, whoever asks: soap() lets a moderator's text through, and this does not, so a
 * moderator's links and names meet the check a player's do. With the filter off nothing changes. For a text that cannot be
 * rewritten: a profile's link (Thornquill's Gallery, maintenance task 32) and a name of the lodge's (maintenance task 87).
 */
function resurrection_filter_changes(string $text): bool {
	require_once 'lib/sanitize.php';
	if (!getsetting("soap", 1)) return false;
	$output = (string)full_sanitize($text);
	$exceptions = array_flip(good_word_list());
	foreach (nasty_word_list() as $word) {
		foreach (resurrection_filter_finds((string)$word, $output) as $find) {
			if (!isset($exceptions[strtolower($find['word'])])) return true;
		}
	}
	return false;
}

function good_word_list(){
	$sql = "SELECT * FROM " . db_prefix("nastywords") . " WHERE type='good'";
	$result = db_query_cached($sql,"goodwordlist");
	$row = db_fetch_assoc($result);
	return $row ? explode(" ",(string)$row['words']) : [];
}

function nasty_word_list(){
	$search = datacache("nastywordlist",600);
	if ($search!==false && is_array($search)) return $search;

	$sql = "SELECT * FROM " . db_prefix("nastywords") . " WHERE type='nasty'";
	$result = db_query($sql);
	$row = db_fetch_assoc($result);
	$search = resurrection_filter_patterns((string)($row['words'] ?? ""));
	updatedatacache("nastywordlist",$search);
	return $search;
}

/**
 * The patterns the filter makes of words with a space between them, one after the other: 1.1.2's, for the whole list, and for one word that is to go into
 * it (Rude Words, maintenance task 82).
 * @return list<string>
 */
function resurrection_filter_patterns(string $words): array {
	$search = " ".$words." ";
	$search = preg_replace('/(?<=.)(?<!\\\\)\'(?=.)/', '\\\'', $search);
	$search = str_replace("a",'[a4@\252\300\301\302\303\304\305\340\341\342\343\344\345]',$search);
	$search = str_replace("b",'[b\337]',$search);
	$search = str_replace("d",'[d\320\336\376]',$search);
	$search = str_replace("e",'[e3\311\312\313\310\350\351\352\353]',$search);
	$search = str_replace("n",'[n\321\361]',$search);
	$search = str_replace("o",'[o\260\2720\322\323\324\325\326\330\360\362\363\364\365\366\370\244]',$search);
	$search = str_replace("p",'[p\336\376\266]',$search);
	$search = str_replace("r",'[r\256]',$search);
//	$search = str_replace("s",'[sz$\247]',$search);
	// A replacement string reads \NN as a back reference, so the escape's own backslash is doubled here (task 20).
	$search = preg_replace('/(?<!\\\\)s/','[sz$\\\\247]',$search);
	$search = str_replace("t",'[t7+]',$search);
	$search = str_replace("u",'[u\333\334\331\332\371\372\373\374\265]',$search);
	$search = str_replace("x",'[x\327\244]',$search);
	$search = str_replace("y",'[y\335\245\375\377]',$search);
	//these must happen in exactly this order:
	$search = str_replace("l",'[l1!\243]',$search);
	$search = str_replace("i",'[li1!\241\314\315\316\317\354\355\356\357]',$search);
	$search = str_replace("k",'c',$search);
	$search = str_replace("c",'[c\\(k\347\251\242]',$search);
	$start = "'\\b";
	$end = "\\b'iU";
	$ws = "[^[:space:]\\t]*"; //whitespace (\w is not hungry enough)
	//space not preceeded by a star
	$search = preg_replace("'(?<!\\*) '",")+$end ",$search);
	//space not anteceeded by a star
	$search = preg_replace("' (?!\\*)'"," $start(",$search);
	//space preceeded by a star
	$search = str_replace("* ",")+$ws$end ",$search);
	//space anteceeded by a star
	$search = str_replace(" *"," $start$ws(",$search);
	$search = "$start(".trim($search).")+$end";
	$search = str_replace("$start()+$end","",$search);
	return explode(" ",$search);
}
?>
