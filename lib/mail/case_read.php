<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// One letter (Maintenance task 70, lib/mail_view.php), and the numbers of the ones beside it: 0 for none.
$mail = db_prefix('mail');
$accounts = db_prefix('accounts');
$letter = db_query("SELECT $mail.*, $accounts.name,race FROM $mail LEFT JOIN $accounts ON $accounts.acctid=$mail.msgfrom WHERE msgto=? AND messageid=?", true, [(int)$session['user']['acctid'], $id]);
if ($letter === []) resurrection_mail_missing();
$near = [];
foreach (['Newer Letter' => 'messageid > ? ORDER BY messageid', 'Older Letter' => 'messageid < ? ORDER BY messageid DESC'] as $words => $where) {
	$beside = db_query("SELECT messageid FROM $mail WHERE msgto=? AND $where LIMIT 1", true, [(int)$session['user']['acctid'], $id]);
	$near[$words] = (int)($beside[0]['messageid'] ?? 0);
}
resurrection_mail_read(resurrection_mail_told($letter[0], ['subject', 'body']), $near);
