<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		require_once("lib/clan_view.php");
		resurrection_clan_way(null);
		resurrection_clan_mark('hall');
		resurrection_clan_hall($claninfo);
?>
