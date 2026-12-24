<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// A visitor who is not signed in is told so below (Maintenance task 48), and gets no further.
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
require_once("common.php");
require_once("lib/http.php");

tlschema("mail");

require_once 'lib/player_mail.php';
/**
 * A refusal of the mail (Maintenance task 48): the popup's small page with one plain sentence, what the player wrote and
 * the way back. Nothing was sent or changed, and nothing is written to the account.
 * @param string|array{0: string, 1: string} $message
 * @param array{0: string, 1: string} $way
 */
function resurrection_mail_refuse(int $status, string $plain, string|array $message, array $way = ['Return to the Inbox', 'mail.php']): never {
    require_once 'lib/web_security.php';
    resurrection_refuse_popup($status, $plain, 'Ye Olde Poste Office', $message, $way, resurrection_mail_kept($_POST), false);
}
if (empty($session['loggedin']) || empty($session['user']['acctid'])) {
    resurrection_mail_refuse(403, 'Mail requires authentication.', "You're signed out. Log in to read your mail.", ['Go to the Login', 'index.php']);
}
$op = httpget('op');
$id = (int)httpget('id');
// A letter whose form is too old (Maintenance task 50): as every other refusal here, with what the player wrote.
resurrection_form_refusal(static fn (): never => resurrection_mail_refuse(403, 'Invalid form submission.', RESURRECTION_OLD_FORM));
try {
    if (in_array($op, ['address','write','send'], true)) resurrection_mail_transport($op);
    if ($op === 'write') {
        $mailDraft = resurrection_mail_draft();
        // A subject or text the request brings along (a module's link) that the form could not hold is refused here.
        if ($mailDraft['reply'] === null && $mailDraft['candidates'] !== []) {
            resurrection_mail_subject($_GET['subject'] ?? $_POST['subject'] ?? '');
            resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::text($_GET['body'] ?? ''), ResurrectionMailReason::Unreadable);
        }
    }
    if ($op === 'send') require 'lib/mail/case_send.php';
} catch (ResurrectionMailLimited $error) {
    // The mail limit (Maintenance task 4): 429 in the popup's frame, with what the player wrote and the way back to the
    // inbox. Nothing was sent.
    require_once 'lib/web_security.php';
    resurrection_limit_retry_after($error->wait);
    $message = resurrection_mail_limited_message($error->wait);
    resurrection_refuse_popup(429, $message, 'Ye Olde Poste Office', $message, ['Return to the Inbox', 'mail.php'],
        [['Subject, not sent:', $error->subject], ['Message, not sent:', $error->body]]);
} catch (InvalidArgumentException $error) {
    resurrection_mail_refuse(400, 'Invalid mail request.', "That request couldn't be read. Nothing was sent.");
} catch (ResurrectionMailRefused $error) {
    resurrection_mail_refuse(409, 'Mail unavailable or form expired. Nothing was sent.', $error->sentence(),
        in_array($error->reason, [ResurrectionMailReason::NoRecipient, ResurrectionMailReason::LongName, ResurrectionMailReason::TooManyMatches], true)
            ? ['Look up the player', 'mail.php?op=address'] : ['Return to the Inbox', 'mail.php']);
} catch (DomainException $error) {
    resurrection_mail_refuse(409, 'Mail unavailable or form expired. Nothing was sent.', ResurrectionMailReason::Changed->value);
} catch (Throwable $error) {
    \Resurrection\Http\FailureLog::record($error);
    resurrection_mail_refuse(500, 'Mail could not be sent. Nothing was changed.', 'Mail could not be sent. Nothing was changed.');
}

if (in_array($op, ['del', 'process', 'unread'], true)) {
    require_once 'lib/mail_security.php';
    try {
        resurrection_mutate_mailbox($session, $_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST, $op);
    } catch (DomainException $error) {
        resurrection_mail_refuse(403, 'Invalid mailbox submission.', "That didn't come from your mail page, or the page is too old. Nothing was changed.");
    } catch (ResurrectionMailboxSelection $error) {
        resurrection_mail_refuse(400, 'Invalid message selection.', $error->none ? 'Pick the letters to delete first. Nothing was changed.'
            : 'You can delete at most 100 letters at once. Nothing was changed.');
    } catch (InvalidArgumentException $error) {
        resurrection_mail_refuse(400, 'Invalid message selection.', "Those letters couldn't be read from the request. Nothing was changed.");
    }
    header('Location: mail.php', true, 303);
    exit();
}

popup_header("Ye Olde Poste Office");
$inbox = translate_inline("Inbox");
$write = translate_inline("Write");

// Build the initial args array
$args = array();
array_push($args, array("mail.php", $inbox));
array_push($args, array("mail.php?op=address",$write));
// to use this hook,
// just call array_push($args, array("pagename", "functionname"));,
// where "pagename" is the name of the page to forward the user to,
// and "functionname" is the name of the mail function to add
$mailfunctions = modulehook("mailfunctions", $args);

// Phase 5 task 11: Inbox and Write (and any module's mail function) as tabs, real links; the current one aria-selected.
// Reading a message belongs to the Inbox, writing to Write. (1.1.2's table of links was kept for the 1.1.2 skins until
// Phase 5 task 15.)
$currentmailpage = in_array($op, ['address', 'write'], true) ? 'mail.php?op=address' : 'mail.php';
rawoutput("<nav class='rz-mailtabs' aria-label='" . htmlspecialchars(translate_inline("Mail"), ENT_QUOTES, 'UTF-8') . "'><ul role='tablist'>");
foreach ($mailfunctions as $mailfunction) {
	if (!is_array($mailfunction) || count($mailfunction) != 2) continue;
	$selected = $mailfunction[0] === $currentmailpage ? 'true' : 'false';
	rawoutput("<li role='presentation'><a href='{$mailfunction[0]}' class='button rz-tab-button' role='tab' aria-selected='$selected'>{$mailfunction[1]}</a></li>");
}
rawoutput("</ul></nav>");

switch ($op) {
case "read":
	require("lib/mail/case_read.php");
	break;
case "address":
	require("lib/mail/case_address.php");
	break;
case "write":
	require("lib/mail/case_write.php");
	break;
default:
	require("lib/mail/case_default.php");
	break;
}
popup_footer();
?>