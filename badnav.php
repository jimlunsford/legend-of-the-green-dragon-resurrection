<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
define("OVERRIDE_FORCED_NAV",true);
require_once("common.php");
require_once("lib/villagenav.php");

tlschema("badnav");

if ($session['user']['loggedin'] && $session['loggedin']){
	// page_footer() clears the session copy of the last page, so it is usually absent here (1.1.2 read it as ""). The
	// kept page itself is read below: when it is one that begins a due new day (it carries checkday()'s mark) and the
	// game day has rolled over, the new day begins here, and its Continue returns to that page (Phase 6 task 26, R12:
	// a sign-in replays the kept page through here, where 1.1.2's sign-in loaded the return page and so ran its
	// checkday()). Unfinished onboarding is not a rollover; such a page is replayed as before.
	if (strpos($session['output'] ?? '',"<!--CheckNewDay()-->")){
		checkday();
	}
	// The links a page allows, but for those that lead to no page of its own; the page's own list stays as it is (Maintenance
	// task 70: until then the mail's and the MoTD's were taken out of it here).
	$allowed = is_array($session['allowednavs']) ? $session['allowednavs'] : array();
	while (list($key,$val)=resurrection_array_next($allowed)){
		//hack-tastic.
		if (
			trim($key)=="" ||
			$key===0 ||
			substr($key,0,8)=="motd.php" ||
			substr($key,0,8)=="mail.php"
		) unset($allowed[$key]);
	}
	$sql="SELECT output FROM ".db_prefix("accounts_output")." WHERE acctid={$session['user']['acctid']};";
	$result=db_query($sql);
	$row=db_fetch_assoc($result);
	if (is_array($row) && str_contains((string)$row['output'], "<!--CheckNewDay()-->") && resurrection_day_rolled_over()) checkday();
	if (count($allowed)==0 || $row['output']=="") {
		$session['allowednavs']=array();
		page_header("Your Navs Are Corrupted");
		resurrection_small_page();
		// While a fight is stored that its route can continue, the one way on is that fight, as on a refusal (maintenance
		// task 54b).
		$way = resurrection_fight_way();
		if ($way !== null) {
			addnav($way[0], $way[1]);
			output("Your navs are corrupted, please return to the fight.");
		} elseif ($session['user']['alive']) {
			villagenav();
			output("Your navs are corrupted, please return to %s.",
					$session['user']['location']);
		} else {
			addnav("Return to Shades", "shades.php");
			output("Your navs are corrupted, please return to the Shades.");
		}
		page_footer();
	}
	// A page with a part that is the player's alone comes back without it from the copy: it is opened again by its own
	// address instead, once (Maintenance task 70, resurrection_page_again()).
	resurrection_page_again($row['output']);
	// The kept page with this session's form tokens (Phase 6 task 9), and Mail's and the MoTD's marks as they are now
	// (Maintenance task 70). Its actions are issued afresh only on the first replay after signing in (login.php), when the
	// session is new; the earlier session's tokens are never accepted.
	echo \Resurrection\Security\KeptPage::replay($row['output'], $_SESSION, !empty($_SESSION['kept_page_reissue']), resurrection_marks_now());
	unset($_SESSION['kept_page_reissue']);
	$session['debug']="";
	$session['user']['allowednavs']=$session['allowednavs'];
	saveuser();
}else{
	$session=array();
	translator_setup();
	redirect("index.php");
}

?>