<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
	page_header('%s', full_sanitize((string)$claninfo['clanname']));
	addnav("Clan Options");
	if ($op=="motd"){
		require_once("lib/clan/clan_motd.php");
	}elseif ($op=="membership"){
		require_once("lib/clan/clan_membership.php");
	}elseif ($op=="withdrawconfirm" || $op=="withdraw"){
		// The question is a page from the server; only its answer withdraws.
		require_once("lib/clan/clan_withdraw.php");
	}else{
		// The hall, also for the address a founding's form had, where its talk posts from.
		require_once("lib/clan/clan_default.php");
	}

?>
