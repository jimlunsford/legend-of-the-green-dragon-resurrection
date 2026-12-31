<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../help_view.php';
tlschema("faq");
resurrection_help_header("New Player Primer");
// The primer's parts (Maintenance task 72): each a heading of the page, linked at its top, and its paragraphs.
$now = static fn (string $name): string => resurrection_setting_now($name);
$parts = [];
$welcome = [];
resurrection_help_line($welcome, "`n`n`^Welcome to the Legend of the Green Dragon New Player Primer`n`n");
$parts["village"] = ["question" => resurrection_help_heading("`^`bThe village square`b`n", "The Village Square"), "answer" => []];
resurrection_help_say($parts, "`@Legend of the Green Dragon (LotGD) is turning out to be a fairly expansive game, with a lot of areas to explore.");
resurrection_help_say($parts, "It's easy to get lost with all that there is to do out there, so keep in mind that the village square is pretty much the center of the village you start in.");
resurrection_help_say($parts, "This area will give you access to most other areas that you can get to, with a few exceptions (we'll talk about those in a little while).");
resurrection_help_say($parts, "If you ever get lost, or are not sure what's going on, head to the village square and regain your bearings.`n`n");
$parts["day"] = ["question" => resurrection_help_heading("`^`bYour first day`b`n", "Your First Day"), "answer" => []];
resurrection_help_say($parts, "`@Your first day in the world can be very confusing!");
resurrection_help_say($parts, "You're presented with a lot of information, and you don't need almost any of it!  It's true!");
resurrection_help_say($parts, "One thing you should probably keep an eye on though, are your hit points.  They're the green bar by your name.`n`n");
resurrection_help_say($parts, "No matter what profession you choose, in the end, you are some kind of warrior or fighter, and so you need to learn how to do battle.");
resurrection_help_say($parts, "The best way to do this is to look for creatures to kill in the forest.");
resurrection_help_say($parts, "When you find one, check it out, and make sure that it's not a higher level than you, because if it is, you might not live through the fight.");
resurrection_help_say($parts, "Keep in mind that you can always try to run away from something that you encountered, but sometimes it might take several tries before you get away.");
resurrection_help_say($parts, "You might want to buy armor and weapons in the village square in order to give yourself a better chance against these creatures out in the forest.`n`n");
resurrection_help_say($parts, "Once you have defeated a creature, you'll notice that you're probably a little hurt.");
resurrection_help_say($parts, "Head on over to the Healer's Hut, and you can get patched up in short order.");
resurrection_help_say($parts, "While you're level 1, healing is free, but as you advance, it becomes more and more expensive.");
resurrection_help_say($parts, "Also keep in mind that it's more expensive to heal 1 point, then later heal 1 point again than it is to heal 2 in one shot.");
resurrection_help_say($parts, "So if you're trying to save up some money, and you're barely hurt, you might risk a fight or two while you're a little hurt, and heal the damage from several fights in one shot.`n`n");
resurrection_help_say($parts, "After you've killed a few creatures, you should head back to the village, into Bluspring's Warrior Training, and talk to your master.");
resurrection_help_say($parts, "Your master will tell you when you are ready to challenge him, and when you are ready, you should give him a shot (make sure you're healed up first though!).");
resurrection_help_say($parts, "Your master won't kill you if you lose, instead he'll give you a complimentary healing potion and send you on your way.");
if ($now('multimaster') == 0) {
	resurrection_help_say($parts, " You can only challenge your master once a day.");
}
$parts["death"] = ["question" => resurrection_help_heading("`n`n`^`bDeath`b`n", "Death"), "answer" => []];
resurrection_help_say($parts, "`@Death is a natural part of any game that contains some kind of combat.");
resurrection_help_say($parts, "In Legend of the Green Dragon, being dead is only a temporary condition.");
resurrection_help_say($parts, "When you die, you'll lose any money that you had on hand (money in the bank is safe!), and some of the experience you've accumulated.");
resurrection_help_say($parts, "While you're dead, you can explore the land of the shades and the graveyard.");
resurrection_help_say($parts, "In the graveyard, you'll find %s`@ the Overlord of Death.", [$now('deathoverlord')]);
resurrection_help_say($parts, "He has certain things that he would like you to do for him, and in return, he may grant you special powers or favors.");
resurrection_help_say($parts, "The graveyard is one of those areas that you can't get to from the main Square.");
resurrection_help_say($parts, "In fact, while you're dead, you can't go to the village square at all!`n`n");
resurrection_help_say($parts, "Unless you can convince %s`@ to resurrect you, you'll remain dead until the next game day.", [$now('deathoverlord')]);
$days = (int)$now('daysperday');
resurrection_help_say($parts, $days === 1 ? "There is 1 game day each real day." : "There are %s game days each real day.", $days === 1 ? [] : [$days]);
resurrection_help_say($parts, $days === 1 ? "It begins when the clock in the village square reaches midnight.`n`n" : "These occur when the clock in the village square reaches midnight.`n`n");
$parts["newdays"] = ["question" => resurrection_help_heading("`^`bNew Days`b`n", "New Days"), "answer" => []];
resurrection_help_say($parts, $days === 1 ? "`@As stated just above, there is 1 game day each real day." : "`@As stated just above, there are %s game days each real day.", $days === 1 ? [] : [$days]);
resurrection_help_say($parts, $days === 1 ? "It begins when the clock in the village square reaches midnight." : "These occur when the clock in the village square reaches midnight.");
resurrection_help_say($parts, "When you get a new day, you'll be granted new forest fights, interest on gold you have in the bank (if the bankers are pleased with your performance!), and a lot of your other statistics will be refreshed.");
resurrection_help_say($parts, "You'll also be resurrected if you were dead, and get another chance to take on the world.");
resurrection_help_say($parts, "If you don't log on over the course of an entire game day, you'll miss your opportunity to partake in that game day (this means that new game days are only assigned when you actually log on, being away from the game for a few days won't grant you a whole bunch of new days).");
resurrection_help_say($parts, "Forest fights, PvP battles, special power usages and other things that get refreshed on a daily basis do NOT get carried over from one day to the next (you can't build up a whole bunch of them).`n`n");
if ($now('pvp')){
	$parts["pvp"] = ["question" => resurrection_help_heading("`^`bPvP (Player versus Player)`b`n", "PvP (Player Versus Player)"), "answer" => []];
	resurrection_help_say($parts, "`@Legend of the Green Dragon contains a PvP element, where players can attack each other.");
	if ((int)$now('pvpimmunity') === 1) resurrection_help_say($parts, "As a new player, you are protected from PvP for your first game day or until you accumulate %s experience, unless you choose to attack another player.", [$now('pvpminexp')]);
	else resurrection_help_say($parts, "As a new player, you are protected from PvP for your first %s game days or until you accumulate %s experience, unless you choose to attack another player.", [$now('pvpimmunity'), $now('pvpminexp')]);
	resurrection_help_say($parts, "Some servers might have the PvP aspect turned off, in which case there is no chance that you'll be attacked by any other players.");
	resurrection_help_say($parts, "You can tell if the server you play on has PvP turned off by looking in the village square for \"Slay Other Players.\"");
	resurrection_help_say($parts, "If it's not there, you can't engage (or be engaged) in PvP.`n`n");
	resurrection_help_say($parts, "When you are attacked and die in PvP, you only lose gold you had on hand, and %s%% of your experience.", [$now('pvpdeflose')]);
	resurrection_help_say($parts, "You won't lose any turns in the forest, or any other stats.");
	resurrection_help_say($parts, "If you attack someone else in PvP, you'll get %s%% of the experience they had, and gold by their level and what they had on hand.", [$now('pvpattgain')]);
	resurrection_help_say($parts, "If you attack someone else and lose, however, you'll lose %s%% of your experience, and you'll lose any gold that you had on hand.", [$now('pvpattlose')]);
	resurrection_help_say($parts, "If someone else attacks you and they lose, you'll gain gold by their level and what they had on hand, and %s%% of their experience.", [$now('pvpdefgain')]);
	resurrection_help_say($parts, "You can only attack someone who is close to your level, so don't worry that as a level 1, some big level 15 player is going to come along and beat on you.`n`n");
	resurrection_help_say($parts, "If you buy a room in the inn when you decide to quit the game, you'll protect yourself somewhat from casual attacking.");
	resurrection_help_say($parts, "The only way for someone to attack you when you're in the inn is for them to bribe the bartender, which can be a costly procedure.");
	resurrection_help_say($parts, "Quitting to the fields means that someone can attack you without having to pay money or gems to the bartender.");
	resurrection_help_say($parts, "You cannot be attacked while you are online, only while you are offline, so the more  you play, the more protected you are ;-).");
	resurrection_help_say($parts, "Also, if you are attacked and die, no one else can attack you again until you log on again, so don't worry that you'll be attacked 30 or 40 times in one night.");
	resurrection_help_say($parts, "Logging back into the game will make you a viable PvP target again if you've already been killed today.`n`n");
}
$parts["ready"] = ["question" => resurrection_help_heading("`^`bReady to take on the world!`b`n", "Ready to Take On the World!"), "answer" => []];
resurrection_help_say($parts, "`@You should now have a pretty good idea of how the basics of the game work, how to advance, and how to protect yourself.");
resurrection_help_say($parts, "There's a whole lot more to the world, so explore it!");
resurrection_help_say($parts, "Don't be afraid of dying, particularly when you're young, as even when you're dead, there's yet more stuff to do!");
rawoutput(resurrection_help_parts($parts, resurrection_help_text($welcome)));
?>