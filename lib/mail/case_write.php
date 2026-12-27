<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Writing a letter (Maintenance task 70, lib/mail_view.php): to the one player found; of several, a row each to pick from.
if (count($mailDraft['candidates']) !== 1) {
	resurrection_mail_search(is_string($_POST['to'] ?? null) ? $_POST['to'] : '', $mailDraft['sender_label'], $mailDraft);
	return;
}
$subject = $_GET['subject'] ?? $_POST['subject'] ?? '';
if ($mailDraft['reply'] !== null) {
	$subject = $mailDraft['reply']['subject'];
	if ($subject !== '' && !str_starts_with($subject, 'RE: ')) $subject = 'RE: ' . $subject;
	// Prefixing a maximum-size subject must still yield an editable persistable subject.
	$subject = mb_substr($subject, 0, 255, 'UTF-8');
}
// A text that is what the letter answers goes under the player's words when it is sent, not in their box.
resurrection_mail_letter($mailDraft, \Resurrection\Security\MailContent::subject($subject),
	$mailDraft['reply'] !== null || $mailDraft['quote'] !== '' ? '' : \Resurrection\Security\MailContent::text($mailAsked['body']));
