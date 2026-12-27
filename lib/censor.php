<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
function soap($input,$debug=false,$skiphook=false){
	global $session;
	require_once("lib/sanitize.php");
	$final_output = $input;
	// $output is the color code-less (fully sanitized) input against which
	// we search.
	$output = full_sanitize($input);
	// the mask of displayable chars that should be masked out;
	// X displays, _ masks.
	$mix_mask = str_pad("",strlen($output),"X");
	if (getsetting("soap",1)){
		$search = nasty_word_list();
		$exceptions = array_flip(good_word_list());
		$changed_content = false;
		while (list($key,$word)=resurrection_array_next($search)){
			do {
				if ($word > "")
					$times = preg_match_all($word,$output,$matches);
				else
					$times = 0;
				for ($x=0; $x<$times; $x++){
					if (strlen($matches[0][$x]) < strlen($matches[1][$x])){
						$shortword = $matches[0][$x];
						$longword = $matches[1][$x];
					}else{
						$shortword = $matches[1][$x];
						$longword = $matches[0][$x];
					}
					if (isset($exceptions[strtolower($longword)])){
						$x--;
						$times--;
						if ($debug)
							output("This word is ok because it was caught by an exception: `b`^%s`7`b`n",$longword);
					}else{
						if ($debug)
							output("`7This word is not ok: \"`%%s`7\"; it blocks on the pattern `i%s`i at \"`\$%s`7\".`n",$longword,$word,$shortword);
						// if the word should be filtered, drop it from the
						// search terms ($output), and mask its bytes out of
						// the output mask.
						$len = strlen($shortword);
						$pad = str_pad("",$len,"_");
						//while (($p = strpos($output,$shortword))!==false){
							$p = strpos($output,$shortword);
							$output = substr($output,0,$p) . $pad .
								substr($output,$p+$len);
							$mix_mask = substr($mix_mask,0,$p) . $pad .
								substr($mix_mask,$p+$len);
						//}
						$changed_content = true;
					}//end if
				}//end for
			} while ($times > 0);
		}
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
		if ($session['user']['superuser'] & SU_EDIT_COMMENTS &&
				$changed_content){
			output("`0The filter would have tripped on \"`#%s`0\" but since you're a moderator, I'm going to be lenient on you.  The text would have read, \"`#%s`0\"`n`n",$input,$final_output);
			return $input;
		}else{
			if ($changed_content && !$skiphook)
				modulehook("censor", array("input"=>$input));
			return $final_output;
		}
	}else{
		return $final_output;
	}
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
	$output = full_sanitize($text);
	$exceptions = array_flip(good_word_list());
	foreach (nasty_word_list() as $word) {
		if (!is_string($word) || $word === '') continue;
		$times = (int)preg_match_all($word, $output, $matches);
		for ($x = 0; $x < $times; $x++) {
			$first = (string)$matches[0][$x];
			$second = (string)($matches[1][$x] ?? $first);
			$long = strlen($first) < strlen($second) ? $second : $first;
			if (!isset($exceptions[strtolower($long)])) return true;
		}
	}
	return false;
}

function good_word_list(){
	$sql = "SELECT * FROM " . db_prefix("nastywords") . " WHERE type='good'";
	$result = db_query_cached($sql,"goodwordlist");
	$row = db_fetch_assoc($result);
	return $row ? explode(" ",$row['words']) : [];
}

function nasty_word_list(){
	$search = datacache("nastywordlist",600);
	if ($search!==false && is_array($search)) return $search;

	$sql = "SELECT * FROM " . db_prefix("nastywords") . " WHERE type='nasty'";
	$result = db_query($sql);
	$row = db_fetch_assoc($result);
	$search = " ".($row['words'] ?? "")." ";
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
	$search = explode(" ",$search);
	updatedatacache("nastywordlist",$search);
	return $search;
}
?>
