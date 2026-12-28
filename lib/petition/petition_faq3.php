<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../help_view.php';
tlschema("faq");
// Each question opens its answer (Maintenance task 72). The strings keep their numbers and their codes, which go when they are shown.
resurrection_help_header("Technical Questions");
$asked = [];
resurrection_help_ask($asked, "`^1.a. How can I have been killed by another player while I was currently playing?`n");
resurrection_help_say($asked, "`@The biggest cause of this is someone who began attacking you while you were offline, and completed the fight while you were online.");
resurrection_help_say($asked, "This can even happen if you have been playing nonstop for the last hour.");
resurrection_help_say($asked, "When someone starts a fight, they are forced by the game to finish it at some point.");
resurrection_help_say($asked, "If they start a fight with you, and close their browser, the next time they log on, they will have to finish the fight.");
resurrection_help_say($asked, "You will lose the lesser of the gold you had on hand when they attacked you, or the gold on hand when they finished the fight.");
resurrection_help_say($asked, "So if you logged out with 1 gold on hand, they attack you, you log on, accumulate 2000 gold on hand, and they complete the fight, they will only come away from it with 1 gold.");
resurrection_help_say($asked, "The same is true if you logged out with 2000 gold, and when they completed killing you, you only had 1 gold.`n`n");
resurrection_help_ask($asked, "`^1.b. Why did it say I was killed in the fields when I slept in the inn?`n");
resurrection_help_say($asked, "`@The same thing can happen where someone started attacking you when you were in the fields, and finished after you had retired to the inn for the day.");
resurrection_help_say($asked, "Keep in mind that if you are idle on the game for too long, you become a valid target for others to attack you in the fields.");
resurrection_help_say($asked, "If you're going to go away from your computer for a few minutes, it's a good idea to head to the inn for your room first so that you don't risk someone attacking you while you're idle.`n`n");
resurrection_help_ask($asked, "`^2. The game tells me that I'm not accepting cookies, what are they and what do I do?`n");
resurrection_help_say($asked, "`@Cookies are little bits of data that websites store on your computer so they can distinguish you from other players.");
resurrection_help_say($asked, "Sometimes if you have a firewall it will block cookies, and some web browsers will let you block cookies.");
resurrection_help_say($asked, "Check the documentation for your browser or firewall, or look around in its preferences for settings to modify whether or not you accept cookies.");
resurrection_help_say($asked, "You need to at least accept session cookies to play the game, though all cookies are better.`n`n");
resurrection_help_ask($asked, "`^3. What do`n&nbsp;&nbsp;`iWarning: mysql_pconnect(): Lost connection to MySQL server during query in /home/lotgd/public_html/dbwrapper.php on line 82`i`nand`n&nbsp;&nbsp;`iWarning: mysql_error(): supplied argument is not a valid MySQL-Link resource in /home/lotgd/public_html/dbwrapper.php on line 54`i`nmean?`n", [], true);
resurrection_help_say($asked, "`@It's a secret message from your computer telling you to stop staring at a screen and to go play outside.`n");
resurrection_help_say($asked, "Actually, it's a common temporary error, usually having to do with server load.");
resurrection_help_say($asked, "Don't worry about it, just reload the page (it may take a few tries).`n`n");
resurrection_help_ask($asked, "`^4. Nothing is responding for hours now - what should I do ?`n");
resurrection_help_say($asked, "`@Go outside play a bit in Real Life (tm). When you get back it will work again - if not it's a serious problem.");
resurrection_help_say($asked, "Any server problems are caught less then 5 minutes after occurring, so if there is a problem, it's known - and we are working on it.");
resurrection_help_say($asked, "Every mail and ye olde mail reporting the same problem is just making it harder for us to work.`n`n");
resurrection_help_ask($asked, "`^5. Why did the site give me so many popups?`n");
resurrection_help_say($asked, "`@It doesn't any more. The petition, Ye Olde Mail and the Message of the Day (MoTD) are pages of the game now, with the way back beside the title. A new Message of the Day puts a mark on MoTD.`n");
resurrection_help_say($asked, "These messages are for server announcements such as outages, current known bugs (which you really don't have to petition about, since we already know of them), and other things that the staff think you need to know about right away.`n`n");
rawoutput(resurrection_help_questions($asked));
?>