<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_pages.php");
try {
    $ip = \Resurrection\Http\Input::string($_POST, 'ipfilter');
    $id = \Resurrection\Http\Input::string($_POST, 'uniqueid');
} catch (InvalidArgumentException $error) { resurrection_admin_failure($error, 'the bans', RESURRECTION_BANS_WAY); }
addnav("", "user.php?op=delban");
// The question first; only its answer lifts. A ban lifted meanwhile is gone, and the list says so.
$bans = db_query('SELECT banexpire,banreason FROM ' . db_prefix('bans') . ' WHERE ipfilter=? AND uniqueid=? ORDER BY banexpire IS NULL,banexpire', true, [$ip, $id]);
$lifted = 0;
if ($bans !== []) {
    resurrection_ban_ask($ip, $id, $bans);
    db_query('DELETE FROM ' . db_prefix('bans') . ' WHERE ipfilter=? AND uniqueid=?', true, [$ip, $id]);
    $lifted = (int)db_affected_rows();
}
resurrection_done_note_keep(resurrection_ban_lifted($ip, $id, $lifted));
resurrection_done_go(resurrection_ban_list_address());
