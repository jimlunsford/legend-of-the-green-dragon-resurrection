<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// His answer to your worth, on top of the mausoleum's page (Maintenance task 62; until then a page of its own). The
// caller reads it from $worth.
$power = (int)$session['user']['deathpower'];
if ($power >= 100) {
	$said = "`\$%s`) speaks, \"`7You have impressed me indeed.  I shall grant you the ability to visit your foes in the mortal world.`)\"";
} elseif ($power >= 25) {
	$said = "`\$%s`) speaks, \"`7I am moderately impressed with your efforts.  A minor favor I now grant to you, but continue my work, and I may yet have more power to bestow.`)\"";
} else {
	$said = "`\$%s`) speaks, \"`7I am not yet impressed with your efforts.  Continue my work, and we may speak further.`)\"";
}
$worth = resurrection_dead_line($said, [$deathoverlord]);
// No bundled ramiusfavors hooks. Protected presentation cannot invoke extension DML.
if (!defined('RESURRECTION_RAMIUS_PRESENTATION')) modulehook("ramiusfavors");
?>
