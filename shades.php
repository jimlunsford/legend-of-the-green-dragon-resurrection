<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/graveyard_view.php");


tlschema("shades");

page_header("Land of the Shades");
addcommentary();
checkday();

if ($session['user']['alive']) redirect("village.php");

// The page (maintenance task 62, lib/graveyard_view.php): what being dead means, the favor, the graveyard in gold with the
// news and the warriors, the story, the talk, then the quiet links. The staff's links keep a menu.
$left = (int)$session['user']['gravefights'];
rawoutput('<p class="rz-lead">' . resurrection_dead_html("You're dead. Your next day begins in %s, and you wake up alive.",
	array('<b>' . htmlspecialchars(resurrection_dead_left(), ENT_QUOTES, 'UTF-8') . '</b>')) . '</p>');
rawoutput(resurrection_dead_favor());
rawoutput(resurrection_next_links(array(
	array("graveyard.php", "G", translate_inline("Go to the Graveyard"), resurrection_dead_torments($left, true)),
	array("news.php", "N", resurrection_dead_words("N?Daily News"), ""),
	array("list.php", "L", resurrection_dead_words("W?List Warriors"), ""),
)));
$story = resurrection_dead_story(array(
	resurrection_dead_line("`\$You walk among the dead now, you are a shade. "),
	resurrection_dead_line("Everywhere around you are the souls of those who have fallen in battle, in old age, and in grievous accidents. "),
	resurrection_dead_line("Each bears telltale signs of the means by which they met their end.`n`n"),
	resurrection_dead_line("Their souls whisper their torments, haunting your mind with their despair:`n"),
	resurrection_dead_line("`nA sepulchral voice intones, \"`QIt is now %s in the world above.`\$\"`n`n", array(getgametime())),
));
rawoutput($story);
rawoutput(resurrection_dead_module(resurrection_village_heard(static function (): void {
	modulehook("shades", array());
})));
// The line that leads to the talk, which has a heading of its own now: a period in place of its colon.
$talks = false;
$talk = resurrection_village_heard(static function () use (&$talks): void {
	$talks = resurrection_talk_place("Lost Souls Lamenting Nearby", "shade", "Despair", 25, "despairs");
});
if ($talks) {
	$line = resurrection_dead_line("`n`QNearby, some lost souls lament:`n");
	$line = preg_replace('/:((?:`.|\s)*)\z/', '.$1', resurrection_shop_trim($line));
	rawoutput('<p class="rz-shades-leads">' . (string)tlbutton_clear() . resurrection_appoencode_closed($line) . '</p>');
	rawoutput($talk);
}
// The mute module blocks players from speaking until they read the FAQs, and if they first try to speak when dead there is
// no way for them to unmute themselves without this link: the help's is on the page, under the talk, with Log Out.
rawoutput(resurrection_dead_quiet(array(
	array("petition.php?op=faq", "?", "??F.A.Q. (Frequently Asked Questions)", "New Player Help", true),
	array("login.php?op=logout", "", "Log out", "Log Out", false),
)));

tlschema("nav");

if ($session['user']['superuser'] & SU_EDIT_COMMENTS){
	addnav("Superuser");
	addnav(",?Moderation","moderate.php");
}
if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
	addnav("Superuser");
  addnav("X?Staff home","superuser.php");
}
if ($session['user']['superuser'] & SU_INFINITE_DAYS){
	addnav("Superuser");
  addnav("/?New Day","newday.php");
}

tlschema();

page_footer();
?>