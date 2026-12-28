<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Who the letter is for (Maintenance task 70, lib/mail_view.php); a link may bring the name along.
$to = $_GET['prepop'] ?? '';
resurrection_mail_search(is_string($to) ? $to : '');
