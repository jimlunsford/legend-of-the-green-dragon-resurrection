<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/**
 * increment_specialty(), its words kept out of the page and given back as HTML, closed (maintenance task 64: an event's answer
 * has them among its own). The words are the specialty module's, in $colorcode with its names in their colors.
 */
function increment_specialty_words($colorcode): string {
	require_once __DIR__ . '/village_map.php';
	return resurrection_village_heard(static function () use ($colorcode): void { increment_specialty($colorcode); });
}

function increment_specialty($colorcode, $spec=false){
	global $session;
	if ($spec !== false) {
		$revertspec = $session['user']['specialty'];
		$session['user']['specialty'] = $spec;
	}
	tlschema("skills");
	if ($session['user']['specialty']!=""){
		$specialties = modulehook("incrementspecialty",
				array("color"=>$colorcode));
	}else{
		output("`7You have no direction in the world, you should rest and make some important decisions about your life.`0`n");
	}
	tlschema();
	if ($spec !== false) {
		$session['user']['specialty'] = $revertspec;
	}
}
?>