<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
// A visitor who is not signed in is told so below (Maintenance task 48), and gets no further.
define("ALLOW_ANONYMOUS",true);
define("OVERRIDE_FORCED_NAV",true);
require_once("lib/web_security.php");
// A letter whose writer's session ran out meanwhile (Maintenance task 70): the same answer, with the words to copy.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_GET['op'] ?? null) === 'send') {
    resurrection_session_ended(static function (): never {
        global $session;
        $session['loggedin'] = false;
        $session['user']['loggedin'] = false;
        $session['user']['superuser'] = 0;
        $session['user']['acctid'] = 0;
        require_once 'lib/player_mail.php';
        tlschema('mail');
        resurrection_mail_signed_out();
    });
}
require_once("common.php");
require_once("lib/http.php");

tlschema("mail");

require_once 'lib/player_mail.php';
require_once 'lib/commentary.php';
require_once 'lib/player_row.php';
require_once 'lib/getting_in.php';
require_once 'lib/mail_view.php';
/**
 * A refusal of the mail (Maintenance task 48): the small page, a paper, with one plain sentence, what the player wrote and
 * the way back. Nothing was sent or changed, and nothing is written to the account.
 * @param string|array{0: string, 1: string} $message
 * @param array{0: string, 1: string} $way
 */
function resurrection_mail_refuse(int $status, string $plain, string|array $message, array $way = ['Your Mail', 'mail.php']): never {
    resurrection_refuse_paper($status, $plain, 'Ye Olde Poste Office', $message, $way, resurrection_mail_kept($_POST), false);
}
/** The mail of a visitor, or of a player whose session ran out. */
function resurrection_mail_signed_out(): never {
    resurrection_mail_refuse(403, 'Mail requires authentication.', "You're signed out. Log in to read your mail.", ['Go to the Login', 'index.php']);
}
/**
 * A letter that was refused (Maintenance task 70): while one can still be written to that player, the letter's page again, at
 * the refusal's status, with a new token, the subject and the words as typed in their boxes, and why at the top ($again);
 * nothing is written to the account. Where none can (the player is gone or locked, the letter answered was deleted, a Game
 * Master's other name is not known any more), the small page with $message and the words to copy. What the page is made of
 * is the form's own, looked up again as a link to it would be; a Game Master's form that does not say under which name the
 * letter was written makes none, so that it never goes out under their own.
 * @param string|array{0: string, 1: string} $message
 * @param string|array{0: string, 1: string}|null $again
 */
function resurrection_mail_refuse_letter(int $status, string $plain, string|array $message, string|array|null $again = null): never {
    global $session, $output;
    try {
        if (($session['user']['superuser'] & SU_IS_GAMEMASTER) && !isset($_POST['from'])) throw new DomainException('The name it was written under is not known.');
        $draft = resurrection_mail_draft(resurrection_mail_asked(true));
        if (count($draft['candidates']) !== 1 || (string)$draft['candidates'][0]['acctid'] !== ($_POST['player'] ?? null)) throw new DomainException('No letter can be written to that player.');
        $typed = static fn (string $field): string => is_string($_POST[$field] ?? null) ? \Resurrection\Security\MailContent::readable($_POST[$field]) : '';
        $again ??= $message;
        http_response_code($status);
        header('Cache-Control: no-store');
        resurrection_mail_letter($draft, $typed('subject'), $typed('body'), is_array($again) ? sprintf_translate(...$again) : resurrection_translator_message($again));
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) \Resurrection\Http\FailureLog::record($error);
        $output = '';
    }
    resurrection_mail_refuse($status, $plain, $message);
}
if (empty($session['loggedin']) || empty($session['user']['acctid'])) resurrection_mail_signed_out();
$op = httpget('op');
$id = (int)httpget('id');
// A letter whose form is too old (Maintenance task 50): as every other refusal here, with what the player wrote.
resurrection_form_refusal(static fn (): never => resurrection_mail_refuse(403, 'Invalid form submission.', RESURRECTION_OLD_FORM));
$plain = 'Mail unavailable or form expired. Nothing was sent.';
try {
    if (in_array($op, ['address','write','send'], true)) resurrection_mail_transport($op);
    if ($op === 'write') {
        $mailAsked = resurrection_mail_asked();
        $mailDraft = resurrection_mail_draft($mailAsked);
        // A subject the request brings along (a module's link) that the form could not hold is refused here.
        if ($mailDraft['reply'] === null && $mailDraft['candidates'] !== []) resurrection_mail_subject($_GET['subject'] ?? $_POST['subject'] ?? '');
    }
    if ($op === 'send') require 'lib/mail/case_send.php';
} catch (ResurrectionMailLimited $error) {
    // The mail limit (Maintenance task 4): 429 with Retry-After. Nothing was sent.
    resurrection_limit_retry_after($error->wait);
    $message = resurrection_mail_limited_message($error->wait);
    resurrection_mail_refuse_letter(429, $message, $message);
} catch (InvalidArgumentException $error) {
    resurrection_mail_refuse(400, 'Invalid mail request.', "That request couldn't be read. Nothing was sent.");
} catch (ResurrectionMailRefused $error) {
    // Who a letter is for: the search again, with why and what was typed in its boxes.
    if ($op === 'write' && in_array($error->reason, [ResurrectionMailReason::NoRecipient, ResurrectionMailReason::LongName, ResurrectionMailReason::TooManyMatches, ResurrectionMailReason::SenderName], true)) {
        http_response_code(409);
        header('Cache-Control: no-store');
        $typed = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        resurrection_mail_search($typed('to'), $typed('from'), null, translate_inline($error->sentence()));
    }
    if ($op === 'send' && $error->reason !== ResurrectionMailReason::NotOffered) resurrection_mail_refuse_letter(409, $plain, $error->sentence(), $error->sentence(true));
    resurrection_mail_refuse(409, $plain, $error->sentence());
} catch (DomainException $error) {
    resurrection_mail_refuse(409, $plain, ResurrectionMailReason::Changed->value);
} catch (Throwable $error) {
    \Resurrection\Http\FailureLog::record($error);
    if ($op === 'send') resurrection_mail_refuse_letter(500, 'Mail could not be sent. Nothing was changed.', 'Mail could not be sent. Nothing was changed.');
    resurrection_mail_refuse(500, 'Mail could not be sent. Nothing was changed.', 'Mail could not be sent. Nothing was changed.');
}

if (in_array($op, ['del', 'process', 'unread'], true)) {
    require_once 'lib/mail_security.php';
    try {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if ($op === 'del') resurrection_mail_ask_delete(resurrection_mailbox_picked($session, $_SESSION, $method, $_POST, $op)[0]);
        $changed = resurrection_mutate_mailbox($session, $_SESSION, $method, $_POST, $op);
        if ($op !== 'unread') resurrection_mail_deleted($changed);
    } catch (DomainException $error) {
        resurrection_mail_refuse(403, 'Invalid mailbox submission.', "That didn't come from your mail page, or the page is too old. Nothing was changed.");
    } catch (ResurrectionMailboxSelection $error) {
        if (!$error->none) resurrection_mail_refuse(400, 'Invalid message selection.', 'You can delete at most 100 letters at once. Nothing was changed.');
        // None picked: the same page again, with why.
        http_response_code(400);
        header('Cache-Control: no-store');
        resurrection_mail_pick(is_string($_POST['page'] ?? null) ? (int)$_POST['page'] : 1, translate_inline('Pick a letter first. Nothing was deleted.'));
    } catch (InvalidArgumentException $error) {
        resurrection_mail_refuse(400, 'Invalid message selection.', "Those letters couldn't be read from the request. Nothing was changed.");
    }
    header('Location: mail.php', true, 303);
    exit();
}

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
case "pick":
	resurrection_mail_pick(is_string($_GET['page'] ?? null) ? (int)$_GET['page'] : 1);
	break;
default:
	require("lib/mail/case_default.php");
	break;
}
