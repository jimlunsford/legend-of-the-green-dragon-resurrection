<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Page displaying active modules
 * 
 * This page is part of the about system
 * and displays the name, version, author
 * and download location of all the active
 * modules on the server. Modules are sorted
 * by category, and are displayed in a list.
 * 
 * @copyright Copyright © 2002-2005, Eric Stevens & JT Traub, © 2006-2009, Dragonprime Development Team
 * @version Lotgd 1.1.2 DragonPrime Edition
 * @package Core
 * @subpackage Library
 * @license http://creativecommons.org/licenses/by-nc-sa/2.0/legalcode
 */
$sql = "SELECT * from " . db_prefix("modules") . " WHERE active=1 ORDER BY category,formalname";
$result = db_query($sql);
// Maintenance task 27 (docs/history/maintenance/MAINT27-20261220.md; Jim's words of 2026-12-19): who made the modules, above the list.
rawoutput("<p class='rz-about-credit'>");
output("Each module is its author's work, credited under its name. For Resurrection, <a href='https://phoenix233.com' target='_blank' rel='noopener noreferrer'>Phoenix 2:33 LLC</a> modernized every module that ships with the game. <a href='https://jimlunsford.com' target='_blank' rel='noopener noreferrer'>Jim Lunsford</a> directed the work with AI: each module was brought up to today's PHP and the game's security rules, then tested on its own and with all the others active.", true);
rawoutput("</p>");
// The game's own modules folder at the running version's tag, or main for a -dev version (resurrection_modules_url()): once, for
// all that ship with the game. 1.1.2 linked DragonPrime's downloads page, which is gone, on each one's row.
require_once("lib/source_link.php");
rawoutput("<p class='rz-modsource'><a class='rz-tap' href='" . htmlspecialchars(resurrection_modules_url(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' target='_blank' rel='noopener noreferrer'>" . resurrection_help_plain("See Their Source") . "</a></p>");
if (db_num_rows($result) == 0) {
	rawoutput("<p>" . resurrection_plain_text(trim((string)full_sanitize(translate_inline("`i-- No modules installed --`i")), " -")) . "</p>");
}
$cat = null;
while ($row = db_fetch_assoc($result)) {
	if ($cat !== $row['category']) {
		rawoutput(($cat === null ? "" : "</ul>") . "<h2 class='rz-wares-head'>" . resurrection_help_plain((string)$row['category']) . "</h2><ul class='rz-mods'>");
		$cat = $row['category'];
	}
	rawoutput(resurrection_about_module($row));
}
if ($cat !== null) rawoutput("</ul>");
?>