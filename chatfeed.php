<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// The chat feed (maintenance task 37, Jim's decision of 2026-12-19): GET chatfeed.php?section=<section>&after=<id>
// answers a section's newer posts as JSON, for assets/ui/behaviors.js on the page that showed the section's list, and
// the server's time with them, for the times in that list (maintenance task 55). Since maintenance task 96 the page names the
// posts it shows too (&posts=<ids>), and the answer has how each is now and which are gone; &all=<id> is all the replies to one; and
// a POST with the form token is a heart pressed there. Since maintenance task 97 the page says what it was told each of its posts is like
// (&told=<letters>), and one that hasn't changed is left out; and the feed's page (feed.php) asks by a POST, which names the tab (feed=<tab>).
// It is not a page: outside forced navigation, no saveuser(), and not a hit (common.php leaves the last hit, the
// counter and the restore page as they were). A signed-out or timed-out session gets the redirect every page gives.
// The answer is resurrection_commentary_feed()'s (lib/commentary.php).
define("OVERRIDE_FORCED_NAV",true);
define("NO_SAVE_USER",true);
define("RESURRECTION_FEED_HIT",true);
require_once("common.php");
require_once("lib/commentary.php");

$answer = resurrection_commentary_feed((string)($_SERVER['REQUEST_METHOD'] ?? ''), $_GET, $_POST);
http_response_code($answer['status']);
foreach ($answer['headers'] as $name => $value) header($name . ': ' . $value);
echo json_encode($answer['body'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
