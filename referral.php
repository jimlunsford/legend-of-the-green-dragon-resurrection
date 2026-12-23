<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");

tlschema("referral");

if ($session['user']['loggedin']){
	page_header("Referral Page");
	if (file_exists("lodge.php")) {
		addnav("L?Return to the Lodge","lodge.php");
	} else {
		require_once("lib/villagenav.php");
		villagenav();
	}
	output("You will automatically receive %s points for each person that you refer to this website who makes it to level %s.`n`n", getsetting("refereraward", 25), getsetting("referminlevel", 4));

	// The configured URL; when it is unset, 1.1.2's request-built URL is shown to this player but never saved.
	require_once("lib/server_url.php");
	$url = resurrection_server_url() ?? resurrection_request_server_url() ?? "";

	output("How does the site know that I referred a person?`n");
	output("Easy!  When you tell your friends about this site, give out the following link:`n`n");
	output_notl("%sreferral.php?r=%s`n`n",$url,rawurlencode($session['user']['login']));
	output("If you do, the site will know that you were the one who sent them here.");
	output("When they reach level %s for the first time, you'll get your points!", getsetting("referminlevel", 4));

	$sql = "SELECT name,level,refererawarded FROM " . db_prefix("accounts") . " WHERE referer={$session['user']['acctid']} ORDER BY dragonkills,level";
	$result = db_query($sql);
	$name=translate_inline("Name");
	$level=translate_inline("Level");
	$awarded=translate_inline("Awarded?");
	$yes=translate_inline("`@Yes!`0");
	$no=translate_inline("`\$No!`0");
	$none=translate_inline("`iNone`i");
	output("`n`nAccounts which you referred:`n");
	rawoutput("<table border='0' cellpadding='3' cellspacing='0'><tr><td>$name</td><td>$level</td><td>$awarded</td></tr>");
	$number=db_num_rows($result);
	for ($i=0;$i<$number;$i++){
		$row = db_fetch_assoc($result);
		rawoutput("<tr class='".($i%2?"trlight":"trdark")."'><td>");
		output_notl($row['name']);
		rawoutput("</td><td>");
		output_notl($row['level']);
		rawoutput("</td><td>");
		output_notl($row['refererawarded']?$yes:$no);
		rawoutput("</td></tr>");
	}
	if (db_num_rows($result)==0){
		rawoutput("<tr><td colspan='3' align='center'>");
		output_notl($none);
		rawoutput("</td></tr>");
	}
	rawoutput("</table>",true);
	page_footer();
}else{
	// What an invited friend sees (Maintenance task 49): who asked them, the first lines, and the way in. Nothing says a
	// wrong name was wrong.
	require_once("lib/getting_in.php");
	$invited = resurrection_invitation_login(httpget('r'));
	$friend = null;
	if ($invited !== null) {
		$rows = db_query("SELECT acctid,name,level,race,dragonkills FROM " . db_prefix("accounts")
			. " WHERE login=? AND locked=0", true, [$invited]);
		$friend = db_fetch_assoc($rows) ?: null;
	}
	$name = $friend === null ? '' : trim(full_sanitize((string)$friend['name']));
	if ($name === '') $friend = null;

	// The name goes in as a value, never as part of the text that is translated.
	if ($friend === null) page_header('Welcome to Resurrection');
	else page_header('%s Invites You', $name);
	resurrection_page_without_picture();
	// The way out, "Home" beside the title; the page has no other link and so no menu.
	addnav("Home", "home.php");
	resurrection_way_out("home.php", "Home");

	rawoutput(resurrection_getting_in_lead());
	if ($friend !== null) {
		list($race, $racename) = resurrection_charpanel_race((string)$friend['race']);
		$level = (int)$friend['level'];
		$line = $race === RACE_UNKNOWN ? sprintf(translate_inline('Level %s'), $level)
			: sprintf(translate_inline('Level %s %s'), $level, trim(full_sanitize($racename)));
		$kills = (int)$friend['dragonkills'];
		if ($kills > 0) $line = sprintf(translate_inline($kills === 1 ? '%s, %s dragon kill' : '%s, %s dragon kills'), $line, $kills);
		$art = resurrection_getting_in_portrait((int)$friend['acctid'], (string)$friend['race'], $name);
		$portrait = $art === null ? '' : resurrection_getting_in_part('invitefromportrait', array(
			'src'=>htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8'),
			'alt'=>htmlspecialchars($art['alt'], ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'),
			'width'=>(string)$art['width'], 'height'=>(string)$art['height']));
		rawoutput(resurrection_getting_in_part('invitefrom', array('portrait'=>$portrait,
			'line'=>resurrection_getting_in_text($line), 'name'=>resurrection_getting_in_text($name))));
	}
	// While no character can be made, home's sentence stands in the button's place (Maintenance task 50).
	rawoutput(resurrection_getting_in_part('invitegoon', array(
		'button'=>getsetting('allowcreation', 1) ? resurrection_getting_in_button($invited)
			: resurrection_getting_in_part('invitegoonclosed', array('text'=>resurrection_getting_in_text(translate_inline("New characters can't be made right now.")))),
		'link'=>htmlspecialchars(resurrection_invitation_address('home.php', $invited), ENT_QUOTES, 'UTF-8'),
		'text'=>resurrection_getting_in_text(translate_inline('Look around first')),
	)));
	page_footer();
}
?>
