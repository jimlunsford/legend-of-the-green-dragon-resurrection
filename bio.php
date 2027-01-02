<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
// A player's page and Edit Your Page (lib/player_page.php). From everywhere it is a paper since maintenance task 98, as it was from the feed since task 97: outside forced
// navigation, and it changes nothing of the page the player left. Until then it was a page of the game's with the address of the page it came back to, ret, in its
// own; an old address still opens it, and ret does nothing. A visitor is sent to sign in, as by every page of the game.
define("OVERRIDE_FORCED_NAV",true);
require_once("lib/web_security.php");
// What was typed by a player whose session ran out meanwhile is given back to them, as the feed does.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    define("ALLOW_ANONYMOUS",true);
    resurrection_session_ended(static function (): never {
        global $session;
        $session['loggedin'] = false;
        $session['user']['loggedin'] = false;
        $session['user']['superuser'] = 0;
        $session['user']['acctid'] = 0;
        require_once 'lib/player_page.php';
        tlschema('bio');
        resurrection_page_signed_out();
    });
}
require_once("common.php");
require_once("lib/player_page.php");

tlschema("bio");

if (empty($session['loggedin'])) resurrection_page_signed_out();
resurrection_page_run();
