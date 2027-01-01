<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
	require_once("lib/clan_view.php");
	page_header("Clan Halls");
	resurrection_clan_way('clan.php', $session['user']['clanrank'] == CLAN_APPLICANT ? 'Clan Halls' : 'Clan Hall');
	addnav("Clan Options");
	resurrection_clan_mark();
	// The talk, then the place's story, as every place to talk has it (maintenance task 96; until then the story stood first, and the talk had no heading).
	resurrection_talk_place("The Waiting Area", "waiting", "Speak", 25);
	rawoutput("<div class='rz-daystory'>");
	output("You stroll off to the side where there are some plush leather chairs, and take a seat.");
	output("There are several other warriors sitting here talking amongst themselves.");
	output("Some Ye Olde Muzak is coming from a fake rock sitting at the base of a potted bush.`n`n");
	rawoutput("</div>");
?>
