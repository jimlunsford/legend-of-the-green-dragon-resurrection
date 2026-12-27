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
	// Inviting friends (maintenance task 66, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Inviting friends"):
	// what a friend is worth, the link in a box of its own, and who came, a row each; then 1.1.2's words about the link.
	require_once("lib/lodge_view.php");
	require_once("lib/player_row.php");
	page_header("Invite Friends");
	if (file_exists("lodge.php")) {
		addnav("L?Return to the Lodge","lodge.php");
	} else {
		require_once("lib/villagenav.php");
		villagenav();
	}
	$reward = (int)getsetting("refereraward", 25);
	$least = (int)getsetting("referminlevel", 4);
	if ($reward > 0) {
		rawoutput('<p class="rz-lead">' . resurrection_dead_html('You get %s for each friend who starts from your link and reaches level %s.',
			array('<b>' . resurrection_plain_text(resurrection_lodge_points($reward)) . '</b>', (string)$least)) . '</p>');
	}

	// The configured URL; when it is unset, 1.1.2's request-built URL is shown to this player but never saved.
	require_once("lib/server_url.php");
	$url = resurrection_server_url() ?? resurrection_request_server_url() ?? "";
	$link = $url . "referral.php?r=" . rawurlencode($session['user']['login']);
	rawoutput('<div class="rz-copy"><label for="rz-invite">' . resurrection_plain_text(translate_inline("Your link")) . '</label><input id="rz-invite" type="text" readonly value="'
		. htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>');
	rawoutput('<p class="rz-hint rz-copy-hint">' . resurrection_plain_text(translate_inline("Copy it and send it to a friend.")) . '</p>');

	// Who came, in 1.1.2's order. A friend past the level whose points have not come gets them with the next level, as the
	// training yard pays them (lib/training_outcomes.php).
	$result = db_query("SELECT acctid,name,race,level,dragonkills,refererawarded FROM " . db_prefix("accounts") . " WHERE referer=? ORDER BY dragonkills,level,acctid",
		true, array((int)$session['user']['acctid']));
	$rows = array();
	while ($row = db_fetch_assoc($result)) {
		$level = (int)$row['level'];
		$togo = $least - $level;
		if ($row['refererawarded']) $line = resurrection_shop_format('Level %s. Your points came', array($level));
		elseif ($reward <= 0) $line = resurrection_shop_format('Level %s', array($level));
		elseif ($togo <= 0 || $row['dragonkills'] > 0) $line = resurrection_shop_format('Level %s. Your points come with the next level', array($level));
		elseif ($togo === 1) $line = resurrection_shop_format('Level %s. 1 level to go', array($level));
		else $line = resurrection_shop_format('Level %s. %s levels to go', array($level, $togo));
		$rows[] = resurrection_player_row(array('acctid'=>$row['acctid'], 'name'=>$row['name'], 'race'=>$row['race'], 'line'=>array($line)));
	}
	rawoutput(resurrection_shop_head((string)translate_inline("Who Came")));
	rawoutput($rows === array() ? "<p class='rz-people-note'>" . resurrection_plain_text(translate_inline("Nobody yet.")) . "</p>" : resurrection_player_rows($rows));

	// 1.1.2's words about the link; its two lines about the points are the line over the box.
	$words = array(
		resurrection_dead_line("How does the site know that I referred a person?`n"),
		resurrection_dead_line("Easy!  When you tell your friends about this site, give out the following link:`n`n"),
	);
	// The link again, where 1.1.2 printed it, a backtick kept as one.
	$words[] = str_replace('`', '``', $link) . "`n`n";
	$words[] = resurrection_dead_line("If you do, the site will know that you were the one who sent them here.");
	rawoutput(resurrection_dead_story($words, 'rz-shop-story rz-story-after'));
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
