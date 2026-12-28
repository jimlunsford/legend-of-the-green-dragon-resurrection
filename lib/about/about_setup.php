<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Page displays some of the game settings
 * 
 * This page is part of the about system
 * and displays some of the game settings
 * so that users know some details about
 * the server.
 * 
 * @copyright Copyright © 2002-2005, Eric Stevens & JT Traub, © 2006-2009, Dragonprime Development Team
 * @version Lotgd 1.1.2 DragonPrime Edition
 * @package Core
 * @subpackage Library
 * @license http://creativecommons.org/licenses/by-nc-sa/2.0/legalcode
 */
/*
 * Maintenance task 72 (docs/history/maintenance/MAINT72-20261227.md; Jim's decision of 2026-12-22): rows of a name and a value under
 * headings, each value the one the game uses, a setting with no row at its default (lib/help_view.php). 1.1.2 had a form of tabs
 * that nobody could change, with what the settings table held.
 */
foreach (resurrection_about_settings() as $group) rawoutput(resurrection_about_rows($group['title'], $group['rows']));

// What the modules add, under their titles.
$args = array('settings'=>array(),'values'=>array());
$args = modulehook("showsettings", $args);
foreach (resurrection_about_module_settings($args) as $group) rawoutput(resurrection_about_rows($group['title'], $group['rows']));

rawoutput(resurrection_about_rows(translate_inline("The Clock"), resurrection_about_clock($details)));
?>