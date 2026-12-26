<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
require_once("lib/villagenav.php");

/**
 * Whether there is a forest where the player is: one of the places the validforestloc hook names, or anywhere when it names
 * none. The Green Dragon is sought only there (forest()), and a master's fight leads only there (maintenance task 54,
 * lib/training_combat.php).
 */
function resurrection_forest_here(): bool {
	global $session;
	$vloc = modulehook('validforestloc', array());
	foreach($vloc as $i=>$l) {
		if ($session['user']['location'] == $i) return true;
	}
	return count($vloc)==0;
}

/**
 * The forest: its searches, its story, and its menu with the healer, what modules add and the way back. Its searches are a
 * block of buttons in the page since maintenance task 53 (resurrection_forest_searches(), lib/forest_combat.php); 1.1.2 and
 * this game until then had them as the menu's links. The healer, the outhouse and an event that ends in the forest show
 * it with no story: the healer over his own words since maintenance task 54, the others under theirs.
 *
 * @param bool $noshowmessage no story
 * @param bool $afterfight a fight has just ended here: a phone has the healer and the way back over its tabs, where Fight
 *        and Run stood
 * @param string|null $tale a bundled event, or a visit to the outhouses, has just ended here (maintenance task 64): the menu's
 *        links are quiet links under the searches, the way back stands beside the title, and this, HTML or '', the long tale
 *        of what happened, stands under them
 */
function forest($noshowmessage=false, $afterfight=false, $tale=null) {
	global $session, $navbysection;
	require_once __DIR__ . '/forest_combat.php';
	tlschema("forest");
	$alive = !empty($session['user']['alive']);
	$places = array();
	// The dead have one way on, the Land of the Shades.
	if ($alive) {
		$places[] = array("H?Healer's Hut","healer.php");
		addnav("Heal");
		addnav(...$places[0]);
	}
	$dragon = false;
	if ($session['user']['level']>=15  && $session['user']['seendragon']==0){
		// Only offer the green dragon if we are a location which
		// should have a forest.   Don't even ask how we got into a forest()
		// call if we shouldn't have one.   There is at least one way via
		// a superuser link, but it shouldn't happen otherwise.. We just
		// want to make sure however.
		$dragon = resurrection_forest_here();
	}
	addnav("Other");
	$before = array_map('count', $navbysection);
	villagenav();
	$back = resurrection_nav_since($before);
	if ($back !== null) $places[] = $back;
	resurrection_forest_searches($dragon);
	if ($afterfight) resurrection_battle_places($places);
	// Its own key is V, as on every page; R follows it here too, as it did from the page of a win.
	if ($alive && $back !== null) resurrection_battle_next(resurrection_second_key($back[1], "R"));
	if ($tale !== null) {
		require_once __DIR__ . '/event_view.php';
		rawoutput(resurrection_event_quiet());
		rawoutput($tale);
	}
	if ($noshowmessage!=true){
		output("The Forest, home to evil creatures and evildoers of all sorts.`n`n");
		output("The thick foliage of the forest restricts your view to only a few yards in most places.");
		output("The paths would be imperceptible except for your trained eye.");
		output("You move as silently as a soft breeze across the thick moss covering the ground, wary to avoid stepping on a twig or any of the numerous pieces of bleached bone that populate the forest floor, lest you betray your presence to one of the vile beasts that wander the forest.`n");
		modulehook("forest-desc");
	}
	$blocked = $GLOBALS['block_new_navs'] ?? false;
	if (!$alive) set_block_new_navs(true);
	modulehook("forest", array());
	set_block_new_navs($blocked);
	module_display_events("forest", "forest.php");
	tlschema();
}

?>
