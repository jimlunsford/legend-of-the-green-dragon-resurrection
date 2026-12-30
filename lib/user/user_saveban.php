<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_pages.php");
// A second press of the same form is answered in the game's frame.
$banform = "user.php?op=setupban" . ($userid > 0 ? "&userid=$userid" : "");
addnav("", "user.php?op=saveban" . ($userid > 0 ? "&userid=$userid" : ""));
$ban = resurrection_ban_save(RESURRECTION_BANS_WAY);
if (!isset($ban['wrong'])) {
	resurrection_done_note_keep(resurrection_ban_saved($ban['type'], $ban['value'], $ban['expire'], (int)$userid));
	resurrection_done_go(resurrection_ban_list_address());
}
// Refused: the form again as it was sent, and why beside each box; nothing was stored. A later sign-in goes by the form's own address.
http_response_code(400);
header('Cache-Control: no-store');
addnav("", $banform);
$session['user']['restorepage'] = $REQUEST_URI = $banform;
resurrection_ban_form((int)$userid, '', $ban);
