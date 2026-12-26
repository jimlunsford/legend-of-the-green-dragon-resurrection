<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The mausoleum, and what op=question and op=resurrection show by GET (lib/graveyard_view.php).
resurrection_mausoleum_page();
?>
