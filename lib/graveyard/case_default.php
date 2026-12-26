<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The graveyard's page (lib/graveyard_view.php), with no story after an event that ended here.
resurrection_graveyard_page(!$skipgraveyardtext);
module_display_events("graveyard", "graveyard.php");
?>
