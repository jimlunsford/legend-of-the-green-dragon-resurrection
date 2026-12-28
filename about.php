<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
define("ALLOW_ANONYMOUS",true);
require_once("common.php");
require_once("lib/http.php");
require_once("lib/help_view.php");

tlschema("about");

// A page of the game's own with no picture and no menu but a module's (maintenance task 72): each is named for what it shows.
$op = httpget('op');
switch ($op) {
	case "setup": page_header("Its Settings"); break;
	case "listmodules": page_header("Its Modules"); break;
	case "license": page_header("License"); break;
	default: page_header("About Resurrection"); break;
}
resurrection_page_without_picture();
$details = gametimedetails();

checkday();

switch ($op) {
	case "setup": case "listmodules": case "license":
		require("lib/about/about_$op.php");
		if ($op === "license") resurrection_about_part("");
		resurrection_about_way("about.php", "About");
		break;
	default:
		require("lib/about/about_default.php");
		if ($session['user']['loggedin']) resurrection_about_way("news.php", "Daily News");
		else resurrection_about_way("home.php", "Home");
		break;
}
page_footer();
?>