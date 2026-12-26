<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/bank_authority.php");
require_once("lib/haunt_authority.php");
try {
	$typed = \Resurrection\Http\Input::string($_POST, 'name');
	// The bank's recipient search: each typed UTF-8 character in order, LIKE wildcards matching only themselves.
	$string = resurrection_bank_search_pattern($typed);
} catch (InvalidArgumentException $error) { resurrection_mausoleum_refuse(400, 'Invalid haunt search.'); }
if ((int)$session['user']['deathpower'] < RESURRECTION_HAUNT_COST) {
	resurrection_mausoleum_page();
} else {
	// Bound; the haunter is not offered (the haunt refuses them).
	$result = db_query("SELECT acctid,login,name,level,race,hauntedby FROM " . db_prefix("accounts") . " WHERE name LIKE ? ESCAPE '|' AND locked=0 AND acctid<>? ORDER BY level,login", true, [$string, (int)$session['user']['acctid']]);
	$found = array(); $answer = '';
	if (db_num_rows($result)<=0){
		$answer = resurrection_haunt_said(resurrection_dead_line("`\$%s`) could find no one who matched the name you gave him.", array($deathoverlord)));
	}elseif(db_num_rows($result)>100){
		$answer = resurrection_haunt_said(resurrection_dead_line("`\$%s`) thinks you should narrow down the number of people you wish to haunt.", array($deathoverlord)));
	}else{
		$answer = resurrection_haunt_said(resurrection_dead_line("`\$%s`) will allow you to try to haunt these people:`n", array($deathoverlord)));
		for ($i=0;$i<db_num_rows($result);$i++) $found[] = db_fetch_assoc($result);
	}
	resurrection_haunt_page($found, $typed, $answer);
}
?>
