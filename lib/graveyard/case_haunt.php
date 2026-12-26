<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// "Haunt a Foe" (lib/graveyard_view.php). With less than a haunting's favor the address shows the mausoleum.
if ((int)$session['user']['deathpower'] < RESURRECTION_HAUNT_COST) resurrection_mausoleum_page();
else resurrection_haunt_page(array(), '');
?>
