<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// The feed (maintenance task 97, lib/feed.php): what is said in the open, read in one place, The Crier's Board. The button Feed opens it from every page of the
// game, a fight and an event included, and it is a paper (paper_header()): outside forced navigation, and it changes nothing of the page the player left.
// A visitor who is not signed in is told so below, as Mail tells them, and gets no further.
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
require_once("lib/web_security.php");
// What was typed by a player whose session ran out meanwhile: the same answer, with the words to copy.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    resurrection_session_ended(static function (): never {
        global $session;
        $session['loggedin'] = false;
        $session['user']['loggedin'] = false;
        $session['user']['superuser'] = 0;
        $session['user']['acctid'] = 0;
        require_once 'lib/feed.php';
        tlschema('feed');
        resurrection_feed_signed_out();
    });
}
require_once("common.php");
require_once("lib/feed.php");

tlschema("feed");

if (empty($session['loggedin'])) resurrection_feed_signed_out();
// The tab and the page this request is about: its own, or the one a press was made on.
$resurrection_feed_page = resurrection_feed_asked(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $_POST : $_GET);
resurrection_form_refusal(resurrection_feed_too_old(...));
// A press, a line from the box and a moderator's Delete are taken by the talk's own code, and each ends the request.
addcommentary();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') resurrection_talk_refused(400, 'That request cannot be read. Nothing was changed.');
resurrection_feed_show();
