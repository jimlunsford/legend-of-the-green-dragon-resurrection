<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * A drunk's *hic* stands between letters: the place in a line where the letter that has the place $x in it ends, or $x itself
 * where it is between two already.
 */
function drinks_between(string $commentary, int $x): int {
	$ends = 0;
	foreach (resurrection_comment_letters($commentary) as $letter) {
		if ($ends >= $x) return $ends;
		$ends += strlen($letter);
	}
	return max($ends, $x);
}

/** A line in small letters, with nothing but spaces where a letter isn't one of the alphabet's own or belongs to a color mark. */
function drinks_plain_letters(string $commentary): string {
	return implode('', array_map(static fn (string $letter): string => strlen($letter) === 1 ? strtolower($letter) : str_repeat(' ', strlen($letter)),
		resurrection_comment_letters($commentary)));
}

function drinks_drunkenize($commentary,$level){
	if (get_module_pref("noslur")) return $commentary;
	require_once 'lib/commentary.php';
	$straight = $commentary;
	$replacements=0;
	while ($replacements/strlen($straight) < ($level)/500 ){
		$slurs = array("a"=>"aa","e"=>"ee","f"=>"ff","h"=>"hh","i"=>"iy","l"=>"ll","m"=>"mm","n"=>"nn","o"=>"oo","r"=>"rr","s"=>"sss","u"=>"oo","v"=>"vv","w"=>"ww","y"=>"yy","z"=>"zz");
		if (e_rand(0,9)) {
			$letter = array_rand($slurs);
			$x = strpos(drinks_plain_letters($commentary),$letter);
			if ($x!==false &&
				substr($commentary,$x,5)!="*hic*" &&
				substr($commentary,max($x-1,0),5)!="*hic*" &&
				substr($commentary,max($x-2,0),5)!="*hic*" &&
				substr($commentary,max($x-3,0),5)!="*hic*" &&
				substr($commentary,max($x-4,0),5)!="*hic*") {
				if (substr($commentary,$x,1)<>strtolower($letter))
					$slurs[$letter] = strtoupper($slurs[$letter]);
				else
					$slurs[$letter] = strtolower($slurs[$letter]);
				$commentary = substr($commentary,0,$x).
					$slurs[$letter].substr($commentary,$x+1);
				$replacements++;
			}
		}else{
			$x = drinks_between($commentary, e_rand(0,strlen($commentary)));
			if (substr($commentary,$x,5)=="*hic*") {$x+=5; }
			if (substr($commentary,max($x-1,0),5)=="*hic*") {$x+=4; }
			if (substr($commentary,max($x-2,0),5)=="*hic*") {$x+=3; }
			if (substr($commentary,max($x-3,0),5)=="*hic*") {$x+=2; }
			if (substr($commentary,max($x-4,0),5)=="*hic*") {$x+=1; }
			$commentary = substr($commentary,0,$x).
				"*hic*".substr($commentary,$x);
			$replacements++;
		}//end if
	}//end while
	//get rid of spare *'s in *hic**hic*
	while (strpos($commentary,"*hic**hic*"))
		$commentary = str_replace("*hic**hic*","*hic*hic*",$commentary);
	return $commentary;
}
?>
