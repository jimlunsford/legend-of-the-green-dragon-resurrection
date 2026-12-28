<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_pages.php");
$subop = httpget("subop");
$none = translate_inline('NONE');
if ($subop=="xml"){
	try {
		$ip = \Resurrection\Http\Input::string($_GET, 'ip');
		$id = \Resurrection\Http\Input::string($_GET, 'id');
	} catch (InvalidArgumentException $error) { http_response_code(400); exit('Invalid request.'); }
	header("Content-Type: text/xml");
	$sql = "SELECT DISTINCT " . db_prefix("accounts") . ".name FROM " . db_prefix("bans") . ", " . db_prefix("accounts") . " WHERE (ipfilter=? AND " .
		db_prefix("bans") . ".uniqueid=?) AND ((substring(" .
		db_prefix("accounts") . ".lastip,1,length(ipfilter))=ipfilter " .
		"AND ipfilter<>'') OR (" .  db_prefix("bans") . ".uniqueid=" .
		db_prefix("accounts") . ".uniqueid AND " .
		db_prefix("bans") . ".uniqueid<>''))";
	$r = db_query($sql, true, [$ip, $id]);
	echo "<xml>";
	$number=db_num_rows($r);
	for ($x=0;$x<$number;$x++){
		$ro = db_fetch_assoc($r);
		echo "<name name=\"";
		echo urlencode(appoencode("`0{$ro['name']}"));
		echo "\"/>";
	}
	if (db_num_rows($r)==0)
		echo "<name name=\"" . htmlspecialchars($none, ENT_QUOTES | ENT_XML1, 'UTF-8') . "\"/>";
	echo "</xml>";
	exit();
}
// "Show" posts, and the answer is the address of what it asks for: the ones the list has always had (duration=1+week and the rest).
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['duration'])) {
	if ($_POST['duration'] !== '' && resurrection_ban_list_duration($_POST['duration']) === '') {
		resurrection_refuse_page(400, 'Invalid span.', 'Not Now', "That isn't a span this list has. Nothing was changed.", RESURRECTION_BANS_WAY);
	}
	resurrection_done_go(resurrection_ban_list_address($_POST['duration']));
}
// The list opens on every ban in force, those for good included, the soonest ending first (maintenance task 15). "In force" is
// sign-in's rule (lib/ban_admin.php). The New Day purge deletes the ones that ended; the list leaves them out.
$duration = resurrection_ban_list_duration(httpget("duration"));
[$since, $parameters] = resurrection_ban_list_where($duration, time());
resurrection_ban_list($duration, db_query("SELECT * FROM " . db_prefix("bans") . " $since ORDER BY banexpire IS NULL, banexpire, ipfilter, uniqueid", true, $parameters));
