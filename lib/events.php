<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
require_once("lib/constants.php");
require_once("lib/http.php");
require_once "lib/event_security.php";

// This file encapsulates all the special event handling for most locations

// Returns whether or not the description should be skipped
function handle_event($location, $baseLink=false, $needHeader=false)
{
	if ($baseLink === false){
		global $PHP_SELF;
		$script = $_SERVER['SCRIPT_NAME'] ?? '';
        $baseLink = basename($script) . '?';
	}else{
		//debug("Base link was specified as $baseLink");
		//debug(debug_backtrace());
	}
	global $session, $playermount, $badguy;
	$skipdesc = false;

	tlschema("events");
	$eventhandler = httpget('eventhandler');
	if (($session['user']['superuser'] & SU_DEVELOPER) && $eventhandler!=""){
        resurrection_require_post();
		$array = preg_split("/[:-]/", $eventhandler);
        // A trigger starts only an active event (maintenance task 22e). 1.1.2 let it load an inactive module for the
        // first page alone: the event's next link found the module off and showed nothing. An inactive event's trigger
        // is refused as an inactive secured event's is below, with the same way out; to try an event, a developer
        // turns its module on.
        if ($array[0] == "module" && !is_module_active((string)($array[1] ?? ''))) {
            resurrection_refuse_page(403, 'Event unavailable.', 'Something Special!', 'Event unavailable.');
        }
        // The trigger starts the event at its entrance (maintenance task 22c): a secured event's is its page, as a GET of
        // its place draws it (resurrection_run_event()).
        resurrection_event_trigger(true);
		if ($array[0] == "module") {
			$session['user']['specialinc'] = "module:" . $array[1];
		} else {
			$session['user']['specialinc'] = "";
		}
	}

	$_POST['i_am_a_hack'] = 'true';

	// The Dark Horse Tavern still waiting on the village, the inn or the gardens (maintenance task 94): its pages are the
	// forest's or the road's, so the living player is taken there. The place is allowed as an event's is (resurrection_event_go()),
	// where the page blocks its link too: Multiple Cities blocks the capital's forest for a player with a village of their own.
	if ($session['user']['specialinc'] === 'module:darkhorse' && in_array($location, array('village', 'inn', 'gardens'), true)
			&& $session['user']['alive'] && !resurrection_event_trigger() && is_module_active('darkhorse')) {
		require_once "lib/darkhorse_entry.php";
		resurrection_event_go(resurrection_darkhorse_place(), '');
	}

	if ($session['user']['specialinc']!=""){
		$specialinc = $session['user']['specialinc'];
        // A disabled secured encounter must not silently consume its persisted state.
        if (str_starts_with($specialinc,'module:')) {
            $pending=substr($specialinc,7);
            // In the game's frame (Phase 6 task 27, no dead ends). Its way out is the village (the Shades for the
            // dead): the forest would refuse the same pending event again.
            if (resurrection_secured_event($pending) && !is_module_active($pending)) {
                resurrection_refuse_page(403, 'Event unavailable.', 'Something Special!', 'Event unavailable.');
            }
        }
		require_once "lib/event_view.php";
		$module = strchr($specialinc, ":") ? explode(":", $specialinc)[1] : "";
		$secured = resurrection_secured_event($module);
		// What the search that met the event printed before it, and that search's form, sent again (maintenance task 64).
		$opened = resurrection_event_opened($specialinc);
		$session['user']['specialinc'] = "";
		if ($needHeader !== false) {
			resurrection_event_header($needHeader, $specialinc);
		}

		$drawn = ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || resurrection_event_trigger();
		if ($opened !== null) {
			// On top of the event's first page only: a bundled event's every GET is that page.
			$entrance = $drawn && !resurrection_event_trigger() && ($secured || in_array(httpget('op'), array(false, '', 'search'), true));
			if ($entrance) rawoutput(resurrection_event_heard($opened['heard']));
			else $_SESSION['event_opened']['heard'] = '';
			rawoutput(resurrection_made_last(static function () use ($opened): void {
				global $session;
				if ($session['user']['specialinc'] !== '' && $opened['address'] !== '') addnav('', $opened['address']);
			}, static fn (): string => ''));
		}
		// The bundled events that tell a story have titles of their own, and their ends say what they are (maintenance task
		// 64), as the Dark Horse Tavern's pages do (maintenance task 65); a host's event, and gold or a gem that waits, keep
		// this line.
		if ((!$secured && $module !== 'darkhorse') || (resurrection_event_found($module) && $drawn)) output("`^`c`bSomething Special!`c`b`0");
		if (strchr($specialinc, ":")) {
			//$array = split(":", $specialinc);
			$array = explode(":", $specialinc);
            // Persisted event recovery issues a fresh intent; POST must first obtain its form.
            if ($secured) resurrection_event_pending($module,$location);
            $starttime = getmicrotime();
			// Only an active module's event runs, a trigger's as the game's own (maintenance task 22e; 1.1.2 passed
			// $allowinactive, true for a trigger).
			module_do_event($location, $array[1], false, $baseLink);
			$endtime = getmicrotime();
			if (($endtime - $starttime >= 1.00 && ($session['user']['superuser'] & SU_DEBUG_OUTPUT))){
				// The place and the event's module (maintenance task 22c): 1.1.2's line named $hookname and $row, which
				// do not exist here, and the game's error handler stops the page on the warning.
				debug("Slow Event (".round($endtime-$starttime,2)."s): " . htmlspecialchars("$location - {$array[1]}", ENT_QUOTES, 'UTF-8') . "`n");
			}
		}
		if (checknavs()) {
			// The page rendered some linkage, so we just want to exit.
			page_footer();
		} else {
			$skipdesc=true;
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			httpset("op", "");
		}
	}
	tlschema();
	return $skipdesc;
}
?>
