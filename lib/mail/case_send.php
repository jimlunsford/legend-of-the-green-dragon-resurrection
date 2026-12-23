<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Sent: a redirect, never a page (Maintenance task 48), so reloading what follows sends nothing. After it the inbox, or the
// letter that was answered, with the done note on top.
$to = '';
$id = resurrection_mail_send($to);
resurrection_done_note_keep(sprintf_translate('Your letter to %s is on its way.', $to));
header('Location: mail.php' . ($id > 0 ? '?op=read&id=' . $id : ''), true, 303);
exit();
