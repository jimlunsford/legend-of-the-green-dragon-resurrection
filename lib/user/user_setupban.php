<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/ban_pages.php");
// A reason comes from the comment a moderator's Ban link carries, or is written here; there is no other (maintenance task 15).
$reason = httpget("reason");
resurrection_ban_form((int)$userid, is_string($reason) ? $reason : "");
