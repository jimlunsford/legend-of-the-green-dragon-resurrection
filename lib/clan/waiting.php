<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
	require_once("lib/clan_view.php");
	page_header("Clan Halls");
	resurrection_clan_way('clan.php', $session['user']['clanrank'] == CLAN_APPLICANT ? 'Clan Halls' : 'Clan Hall');
	addnav("Clan Options");
	resurrection_clan_mark();
	output("You stroll off to the side where there are some plush leather chairs, and take a seat.");
	output("There are several other warriors sitting here talking amongst themselves.");
	output("Some Ye Olde Muzak is coming from a fake rock sitting at the base of a potted bush.`n`n");
	commentdisplay("", "waiting","Speak",25);
?>
