<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** Player mail authority. No gameplay mutation is delegated to request fields. */
require_once __DIR__.'/player_mutation.php';
require_once __DIR__.'/systemmail.php';
require_once __DIR__.'/abuse_limits.php';

/**
 * The mail limit was reached (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php): nothing was sent. $wait is
 * the seconds until the sender may send one more; $subject and $body are what the player wrote, as it would have been
 * sent, for the refusal to keep.
 */
final class ResurrectionMailLimited extends RuntimeException {
    public function __construct(public readonly int $wait, public readonly string $subject, public readonly string $body) {
        parent::__construct('The mail limit was reached.');
    }
}

/**
 * Why a letter was refused (Maintenance task 48): each reason has its own sentence, and nothing was sent. A reason says no
 * more about another account than the page did already: a recipient who was changed, locked or deleted while the letter was
 * written is Changed, as is any other change, and a letter that cannot be answered is Unanswerable, whatever its reason.
 */
enum ResurrectionMailReason: string {
    case Expired = 'This letter was sent already, or its page is too old. This press sent nothing.';
    case MailboxFull = "%s's mailbox is full. Nothing was sent.";
    case NoRecipient = 'Say who the letter is for.';
    case LongName = 'That name is too long to look up. Nothing was sent.';
    case TooManyMatches = 'Too many players match that name. Type more of it.';
    case Changed = 'Something about this letter changed while you were writing. Nothing was sent. Copy your words and write it again.';
    case Unanswerable = "You can't answer that letter. Nothing was sent.";
    case NotOffered = "That player isn't on this letter's list. Nothing was sent.";
    case LongSubject = 'That subject is too long. Shorten it. Nothing was sent.';
    case Unreadable = "Something in this letter can't be sent as text. Nothing was sent.";
    case SenderName = "You can't send a letter under that name. Nothing was sent.";
    case TooLong = 'Your letter is %s letters too long. Shorten it and send it again. Nothing was sent.';
    case Settings = "Mail isn't working right now. Tell the staff with a petition. Nothing was sent.";
}

/**
 * A letter refused with its reason; $name is the player the sentence names, their own colors taken out, and $over by how many
 * letters it is too long.
 */
final class ResurrectionMailRefused extends DomainException {
    public function __construct(public readonly ResurrectionMailReason $reason, public readonly string $name = '', public readonly int $over = 0) {
        parent::__construct('Mail refused: ' . $reason->name . '.');
    }

    /**
     * The sentence, or it and what it holds, for resurrection_refuse_paper(). $again: over the letter's page, with the words
     * in their boxes.
     * @return string|array{0: string, 1: string}
     */
    public function sentence(bool $again = false): string|array {
        return match ($this->reason) {
            ResurrectionMailReason::MailboxFull => [$this->reason->value, $this->name],
            ResurrectionMailReason::TooLong => $this->over === 1 ? RESURRECTION_MAIL_ONE_TOO_LONG : [$this->reason->value, number_format($this->over)],
            ResurrectionMailReason::Changed => $again ? RESURRECTION_MAIL_CHANGED_AGAIN : $this->reason->value,
            default => $this->reason->value,
        };
    }
}

/** ResurrectionMailReason::TooLong for one letter. */
const RESURRECTION_MAIL_ONE_TOO_LONG = 'Your letter is 1 letter too long. Shorten it and send it again. Nothing was sent.';

/** ResurrectionMailReason::Changed where the words are still in their boxes (maintenance task 70): nothing to copy. */
const RESURRECTION_MAIL_CHANGED_AGAIN = 'Something about this letter changed while you were writing. Nothing was sent. Read it over and send it again.';

/**
 * Run a check of the letter's own content; a value it refuses is refused for $reason.
 * @template T
 * @param callable(): T $check
 * @return T
 */
function resurrection_mail_check(callable $check, ResurrectionMailReason $reason): mixed {
    try { return $check(); }
    catch (ResurrectionMailRefused $error) { throw $error; }
    catch (DomainException $error) { throw new ResurrectionMailRefused($reason); }
}

/** The subject as it is stored; too long, or not text at all, is refused for its own reason. */
function resurrection_mail_subject(mixed $value): string {
    $value = resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::text($value), ResurrectionMailReason::Unreadable);
    return resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::subject($value), ResurrectionMailReason::LongSubject);
}

/**
 * What the player typed into the refused letter, for the refusal to keep (resurrection_refusal_kept()): its subject and
 * its text, each when it is valid text and there is some.
 * @param array<array-key, mixed> $post
 * @return list<array{0: string, 1: string}>
 */
function resurrection_mail_kept(array $post): array {
    $kept = [];
    foreach (['subject' => 'Subject, not sent:', 'body' => 'Message, not sent:'] as $field => $label) {
        try { $text = \Resurrection\Security\MailContent::text($post[$field] ?? ''); } catch (DomainException $error) { continue; }
        if (trim($text) !== '') $kept[] = [$label, $text];
    }
    return $kept;
}

/** @return array<string,mixed> */
function resurrection_mail_account(mixed $id, bool $lock = false): array {
    $id = \Resurrection\Security\MailContent::id($id);
    $rows = db_query('SELECT acctid,login,name,superuser,locked,authversion,regdate,prefs,emailaddress FROM '.db_prefix('accounts').' WHERE acctid=?'.($lock ? ' FOR UPDATE' : ''), true, [$id]);
    if (count($rows) !== 1 || (int)$rows[0]['locked'] !== 0) throw new DomainException('Mail account unavailable.');
    return $rows[0];
}

/** @return array<string,int|string> */
function resurrection_mail_settings(bool $lock = false): array {
    // Query authoritative values directly; GET lookup never persists missing defaults.
    $defaults = ['mailsizelimit'=>'1024','inboxlimit'=>'50','onlyunreadmails'=>'1',
        'superuseryommessage'=>'Asking an admin for gems, gold, weapons, armor, or anything else which you have not earned will not be honored.  If you are experiencing problems with the game, please use the Petition for Help link instead of contacting an admin directly.'];
    foreach (db_query('SELECT setting,value FROM '.db_prefix('settings').' WHERE setting IN (?,?,?,?) ORDER BY setting'.($lock ? ' LOCK IN SHARE MODE' : ''), true, array_keys($defaults)) as $row) {
        $defaults[$row['setting']] = $row['value'];
    }
    foreach (['mailsizelimit'=>65535,'inboxlimit'=>10000,'onlyunreadmails'=>1] as $key=>$max) {
        $value = resurrection_mail_check(static fn (): int => \Resurrection\Security\MailContent::id($defaults[$key], true), ResurrectionMailReason::Settings);
        if ($value > $max || ($key !== 'onlyunreadmails' && $value < 1)) throw new ResurrectionMailRefused(ResurrectionMailReason::Settings);
        $defaults[$key] = $value;
    }
    resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::text($defaults['superuseryommessage']), ResurrectionMailReason::Settings);
    return $defaults;
}

/** @return array<string,mixed> */
function resurrection_mail_reply(mixed $id, int $owner, bool $lock = false): array {
    $id = \Resurrection\Security\MailContent::id($id);
    $rows = db_query('SELECT messageid,msgfrom,msgto,subject,body,sent FROM '.db_prefix('mail').' WHERE messageid=? AND msgto=?'.($lock ? ' FOR UPDATE' : ''), true, [$id,$owner]);
    if (count($rows) !== 1) throw new DomainException('Reply source unavailable.');
    \Resurrection\Security\MailContent::id($rows[0]['msgfrom']);
    return $rows[0];
}

/** @param array<string,mixed> $draft */
function resurrection_mail_context(array $draft): string {
    return hash('sha256', json_encode($draft, JSON_THROW_ON_ERROR));
}

function resurrection_mail_transport(string $op): void {
    $get = match ($op) {
        'address'=>['op','prepop'], 'write'=>['op','to','from','replyto','subject','body'], 'send'=>['op'], default=>[]
    };
    \Resurrection\Security\MailContent::transport($_SERVER['QUERY_STRING'] ?? '', $_GET, $get);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET','POST'], true)) throw new InvalidArgumentException('Invalid mail method.');
    $post = match ($op) { 'write'=>['to','from','subject'], 'send'=>['to','subject','body','csrf_token','action_token','player','from','replyto','quote'], default=>[] };
    if ($method === 'POST' && strtolower(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]) !== 'application/x-www-form-urlencoded') throw new InvalidArgumentException('Invalid mail encoding.');
    $raw = file_get_contents('php://input');
    if (!is_string($raw)) throw new InvalidArgumentException('Unavailable mail transport.');
    \Resurrection\Security\MailContent::transport($raw, $_POST, $method === 'POST' ? $post : []);
    if ($op === 'write' && ((isset($_GET['replyto']) && (count($_GET) !== 2 || $_POST !== [])) || (isset($_GET['to']) && isset($_POST['to'])) || (isset($_GET['from']) && isset($_POST['from'])))) throw new InvalidArgumentException('Ambiguous recipient.');
}

/**
 * What the request asks to write: 'replyto', the letter it answers; or 'to', who it is for, 'exact' a login alone (a link's, or
 * the form's own) and not a part of a name; 'from', a Game Master's other name; and 'body', a text a link brings along.
 * With $again it is what a letter's own form says, sent and refused (maintenance task 70): its fields name nothing a link to
 * this page could not.
 * @return array{replyto: mixed, to: mixed, exact: bool, from: mixed, body: mixed}
 */
function resurrection_mail_asked(bool $again = false): array {
    if ($again) return ['replyto'=>$_POST['replyto'] ?? null, 'to'=>$_POST['to'] ?? '', 'exact'=>true, 'from'=>$_POST['from'] ?? null, 'body'=>$_POST['quote'] ?? ''];
    return ['replyto'=>$_GET['replyto'] ?? null, 'to'=>$_GET['to'] ?? $_POST['to'] ?? '', 'exact'=>isset($_GET['to']),
        'from'=>$_GET['from'] ?? $_POST['from'] ?? null, 'body'=>$_GET['body'] ?? ''];
}

/**
 * What the game puts under the player's own words: the letter they answer, with who wrote it and when, or a text a link brings
 * along that begins with an empty line, as a petition's does. Line for line what the letter's box held under the player's words
 * until maintenance task 70, its last line's end too; without what no letter may hold, which nobody could take out here.
 * @param array<string,mixed>|null $reply
 */
function resurrection_mail_quote(?array $reply, string $name, string $body): string {
    if ($reply !== null) {
        $body = $reply['body'] === '' ? '' : "\n\n---".sprintf_translate('Original Message from %s (%s)', sanitize($name), date('Y-m-d H:i:s', strtotime($reply['sent'])))."---\n".$reply['body'];
    } elseif (!\Resurrection\Security\MailContent::answered($body)) return '';
    return $body === '' ? '' : \Resurrection\Security\MailContent::readable($body)."\n";
}

/** Lookup-only form construction, exact login first, literal subsequence name search second.
 * @param array{replyto: mixed, to: mixed, exact: bool, from: mixed, body: mixed} $asked
 * @return array<string,mixed>
 */
function resurrection_mail_draft(array $asked): array {
    global $session;
    $actor = resurrection_mail_account($session['user']['acctid']);
    $settings = resurrection_mail_settings();
    $reply = null; $candidates = [];
    if ($asked['replyto'] !== null) {
        [$reply, $candidates[]] = resurrection_mail_check(static function () use ($actor, $asked): array {
            $reply = resurrection_mail_reply($asked['replyto'], (int)$actor['acctid']);
            return [$reply, resurrection_mail_account($reply['msgfrom'])];
        }, ResurrectionMailReason::Unanswerable);
    } else {
        $to = resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::text($asked['to']), ResurrectionMailReason::Unreadable);
        if ($to === '') throw new ResurrectionMailRefused(ResurrectionMailReason::NoRecipient);
        if (mb_strlen($to, 'UTF-8') > 255) throw new ResurrectionMailRefused(ResurrectionMailReason::LongName);
        $rows = db_query('SELECT acctid FROM '.db_prefix('accounts').' WHERE login=? AND locked=0', true, [$to]);
        if (count($rows) === 0 && !$asked['exact']) {
            $pattern = '%';
            foreach (mb_str_split($to, 1, 'UTF-8') as $char) $pattern .= str_replace(['!','%','_'], ['!!','!%','!_'], $char).'%';
            $rows = db_query("SELECT acctid FROM ".db_prefix('accounts')." WHERE name LIKE ? ESCAPE '!' AND locked=0 ORDER BY login=? DESC,name=? DESC,login LIMIT 101", true, [$pattern,$to,$to]);
        }
        if (count($rows) > 100) throw new ResurrectionMailRefused(ResurrectionMailReason::TooManyMatches);
        foreach ($rows as $row) $candidates[] = resurrection_mail_account($row['acctid']);
    }
    $label = '';
    if ($asked['from'] !== null) {
        if (((int)$actor['superuser'] & SU_IS_GAMEMASTER) === 0) throw new ResurrectionMailRefused(ResurrectionMailReason::SenderName);
        $label = resurrection_mail_check(static function () use ($actor, $asked): string {
            $label = trim(\Resurrection\Security\MailContent::text($asked['from']));
            return $label === '' ? '' : \Resurrection\Security\GameMasterMailSender::resolve($actor, $label)->label;
        }, ResurrectionMailReason::SenderName);
    }
    $quote = resurrection_mail_quote($reply, (string)($candidates[0]['name'] ?? ''),
        resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::text($asked['body']), ResurrectionMailReason::Unreadable));
    // Complete candidate identities live only in the authenticated server session.
    unset($actor['prefs'], $actor['emailaddress']);
    return ['actor'=>$actor, 'candidates'=>$candidates, 'reply'=>$reply, 'settings'=>$settings, 'sender_label'=>$label, 'quote'=>$quote];
}

/**
 * Consumes before settlement; failure cannot resurrect the intent. Returns the letter this one answered, or 0; $to is set
 * to the recipient's name once it is sent.
 */
function resurrection_mail_send(string &$to = ''): int {
    global $session, $dbinfo;
    resurrection_require_post();
    $draft = $_SESSION['player_mail_draft'] ?? null;
    if (!is_array($draft)) throw new ResurrectionMailRefused(ResurrectionMailReason::Expired);
    resurrection_mail_check(static function () use ($draft): void {
        \Resurrection\Security\ActionToken::consume($_SESSION, 'player-mail', resurrection_mail_context($draft), $_POST['action_token'] ?? null);
    }, ResurrectionMailReason::Expired);
    unset($_SESSION['player_mail_draft']);
    if (array_diff(['to','subject','body','csrf_token','action_token'], array_keys($_POST)) !== []) throw new InvalidArgumentException('Incomplete mail form.');
    $recipient = null;
    foreach ($draft['candidates'] as $candidate) if ($candidate['login'] === $_POST['to']) $recipient = $candidate;
    if ($recipient === null) throw new ResurrectionMailRefused(ResurrectionMailReason::NotOffered);
    // What the form says of its own letter is for a refusal to draw its page again (resurrection_mail_asked()): the letter is
    // the session's, and a form that says anything else is not the game's.
    $own = ['player'=>(string)$recipient['acctid'], 'from'=>$draft['sender_label'], 'replyto'=>(string)($draft['reply']['messageid'] ?? ''), 'quote'=>substr($draft['quote'], 0, -1)];
    // A browser ends a line in its own way.
    $lines = static fn (string $text): string => str_replace(["\r\n", "\r"], "\n", $text);
    foreach ($own as $field => $value) if (isset($_POST[$field]) && $lines($_POST[$field]) !== $lines($value)) throw new InvalidArgumentException('Invalid mail form.');
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction() || isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested mail settlement.');
    $GLOBALS['mail_notifications'] = [];
    $connection->beginTransaction();
    try {
        $ids = array_unique([(int)$session['user']['acctid'], (int)$recipient['acctid']]); sort($ids, SORT_NUMERIC);
        $locked = [];
        // Changed, locked or deleted since the form was opened: one reason for them all.
        foreach ($ids as $account) $locked[$account] = resurrection_mail_check(static fn (): array => resurrection_mail_account($account, true), ResurrectionMailReason::Changed);
        $actor = $locked[(int)$session['user']['acctid']];
        unset($actor['prefs'], $actor['emailaddress']);
        if ($actor !== $draft['actor']) throw new ResurrectionMailRefused(ResurrectionMailReason::Changed);
        if ($locked[(int)$recipient['acctid']] !== $recipient) throw new ResurrectionMailRefused(ResurrectionMailReason::Changed);
        if (resurrection_mail_settings(true) !== $draft['settings']) throw new ResurrectionMailRefused(ResurrectionMailReason::Changed);
        if ($draft['reply'] !== null && resurrection_mail_check(static fn (): array => resurrection_mail_reply($draft['reply']['messageid'], (int)$actor['acctid'], true),
            ResurrectionMailReason::Changed) !== $draft['reply']) throw new ResurrectionMailRefused(ResurrectionMailReason::Changed);
        $sender = $draft['sender_label'] === '' ? (int)$actor['acctid']
            : resurrection_mail_check(static fn (): \Resurrection\Security\GameMasterMailSender => \Resurrection\Security\GameMasterMailSender::resolve($actor, $draft['sender_label']), ResurrectionMailReason::Changed);
        $subject = resurrection_mail_subject($_POST['subject']);
        // The player's own words are never cut (maintenance task 70): over the limit, nothing is sent. What the letter answers
        // goes under them, its end cut where it does not fit.
        $limit = $draft['settings']['mailsizelimit'];
        $over = resurrection_mail_check(static fn (): int => \Resurrection\Security\MailContent::over($_POST['body'], $limit), ResurrectionMailReason::Unreadable);
        if ($over > 0) throw new ResurrectionMailRefused(ResurrectionMailReason::TooLong, '', $over);
        $body = resurrection_mail_check(static fn (): string => \Resurrection\Security\MailContent::body($_POST['body'].$draft['quote'], $limit), ResurrectionMailReason::Unreadable);
        // The mail limit (Maintenance task 4): the messages this account sent through this form in the last
        // mail_send_window seconds. The sender's account row is locked above, so two sends from one account are counted
        // one after the other.
        $wait = resurrection_mail_send_wait((int)$actor['acctid']);
        if ($wait > 0) throw new ResurrectionMailLimited($wait, $subject, $body);
        // The shared recipient account lock serializes independent senders. Current locking
        // read avoids a repeatable-read snapshot taken before the contender committed.
        $rows = db_query('SELECT messageid FROM '.db_prefix('mail').' WHERE msgto=?'.($draft['settings']['onlyunreadmails'] ? ' AND seen=0' : '').' FOR UPDATE', true, [(int)$recipient['acctid']]);
        if (count($rows) >= $draft['settings']['inboxlimit']) throw new ResurrectionMailRefused(ResurrectionMailReason::MailboxFull, trim((string)full_sanitize($recipient['name'])));
        if (!systemmail($recipient['acctid'], $subject, $body, $sender)) throw new ResurrectionMailRefused(ResurrectionMailReason::Changed);
        $connection->commit();
        $notifications = $GLOBALS['mail_notifications'];
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        throw $error;
    } finally { unset($GLOBALS['mail_notifications']); }
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
    $to = trim((string)full_sanitize($recipient['name']));
    return (int)($draft['reply']['messageid'] ?? 0);
}
