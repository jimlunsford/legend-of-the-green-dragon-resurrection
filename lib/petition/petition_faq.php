<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../help_view.php';
tlschema("faq");
paper_header("New Player Help");
$topics = [
	["petition.php?op=primer", translate_inline("`@New Player Primer`0"), translate_inline("Your first day, fighting, dying and coming back.")],
	["petition.php?op=faq1", translate_inline("How the Game Works"), translate_inline("Questions and answers about playing.")],
	["petition.php?op=faq2", translate_inline("How the Game Works, with Spoilers"), translate_inline("The answers you may want to find yourself.")],
	["petition.php?op=faq3", translate_inline("Technical Questions"), translate_inline("Cookies, errors, and being attacked while you were away.")],
];
// What a host's module prints in the three hooks stands under the topics as it printed it. Multiple Cities gives faq-toc its
// part as a topic of its own (Maintenance task 72).
$heard = resurrection_village_heard(static function () use (&$topics): void {
	modulehook("faq-pretoc");
	array_push($topics, ...resurrection_help_given(modulehook("faq-toc", ['topics' => []])));
	modulehook("faq-posttoc");
});
rawoutput(resurrection_help_topics($topics) . ($heard === '' ? '' : "<div class='rz-help-module'>" . $heard . "</div>"));
rawoutput("<p class='rz-askstaff'>" . resurrection_help_plain("Still stuck?") . " <a href='petition.php'>" . resurrection_help_plain("Ask the staff.") . "</a></p>");
$story = [];
resurrection_help_line($story, "`^Welcome to Legend of the Green Dragon.`n`n");
resurrection_help_line($story, "`@You wake up one day, and you're in a village for some reason.");
resurrection_help_line($story, "You wander around, bemused, until you stumble upon the main village square.");
resurrection_help_line($story, "Once there you start asking lots of stupid questions.");
resurrection_help_line($story, "People (who are mostly naked for some reason) throw things at you.");
resurrection_help_line($story, "You escape by ducking into a nearby building and find a rack of pamphlets by the door.");
resurrection_help_line($story, "The title of the pamphlet reads: `&\"Everything You Wanted to Know About the LotGD, but Were Afraid to Ask.\"");
resurrection_help_line($story, "`@Looking furtively around to make sure nobody's watching, you open one and read:`n`n");
resurrection_help_line($story, "\"`#So, you're a Newbie.  Welcome to the club.");
resurrection_help_line($story, "Here you will find answers to the questions that plague you.");
resurrection_help_line($story, "Well, actually you will find answers to the questions that plagued US.");
resurrection_help_line($story, "So, here, read and learn, and leave us alone!`@\"`n`n");
// Signed as a letter is: two lines, one paragraph.
$signed = resurrection_shop_trim(resurrection_village_plain(resurrection_shop_words("`nThank you,`nthe Management.`n")));
rawoutput("<div class='rz-tale'>" . resurrection_help_text($story) . "<p>" . tlbutton_pop() . resurrection_nav_label($signed) . "</p></div>");
?>