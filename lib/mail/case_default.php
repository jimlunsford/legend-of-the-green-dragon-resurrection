<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Your Mail (Maintenance task 70, lib/mail_view.php): the unread first, then the newest.
$mail = db_prefix("mail");
$accounts = db_prefix("accounts");
$sql = "SELECT subject,messageid,$accounts.name,race,msgfrom,seen,sent FROM $mail LEFT JOIN $accounts ON $accounts.acctid=$mail.msgfrom WHERE msgto=\"".$session['user']['acctid']."\" ORDER BY seen ASC, sent DESC, messageid DESC";
$letters = [];
foreach (db_query($sql) as $row) $letters[] = resurrection_mail_told($row, ['subject']);
// The hook gets what it has always got, the mail's own two pages; to use it, just call array_push($args, array("pagename",
// "functionname")), where "pagename" is the name of the page to forward the user to, and "functionname" is the name of the
// mail function to add. What a module adds stands at the page's foot.
$own = [['mail.php', translate_inline('Inbox')], ['mail.php?op=address', translate_inline('Write')]];
$added = [];
foreach (modulehook('mailfunctions', $own) as $function) {
	if (is_array($function) && count($function) === 2 && isset($function[0], $function[1]) && is_scalar($function[0]) && is_scalar($function[1])
		&& !in_array($function[0], ['mail.php', 'mail.php?op=address'], true)) $added[] = [(string)$function[0], (string)$function[1]];
}
resurrection_mail_inbox($letters, $added);
