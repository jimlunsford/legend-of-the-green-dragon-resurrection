<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../player_mutation.php';
require_once __DIR__ . '/../commentary.php';
require_once __DIR__ . '/../getting_in.php';
require_once __DIR__ . '/../mail_view.php';
tlschema("petition");

/*
 * Asking for help (Maintenance task 71, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Asking for help"): the form, a
 * reported letter over it, what stands once a petition is sent, and its refusals. Who may send one, how many a day, what is
 * stored and what is mailed to the administrator are what they were.
 */

/** The most bytes each field may have. A signed-in player's name and address are the account's, and are not read from the form. */
const RESURRECTION_PETITION_LIMITS = ['charname' => 64, 'email' => 254, 'description' => 4096, 'abuse' => 4096];

/** What `petitions`.`body` holds, a TEXT. */
const RESURRECTION_PETITION_BODY = 65535;

const RESURRECTION_PETITION_UNREADABLE = "That petition couldn't be read. Nothing was sent.";

/** A form whose one use is gone. */
const RESURRECTION_PETITION_USED = 'This petition was sent already, or its page is too old. This press sent nothing.';

/** Whether a player is signed in: what they send is their account's. */
function resurrection_petition_player(): bool {
    global $session;
    return !empty($session['loggedin']) && !empty($session['user']['loggedin']) && (int)($session['user']['acctid'] ?? 0) > 0;
}

/**
 * A refusal of the petition on the small page (Maintenance task 48), a paper: $message, what the player wrote, to copy, and
 * the way back, signed in or not. Nothing was sent, and nothing is written to the account.
 *
 * @param array{0: string, 1: string} $way
 */
function resurrection_petition_refuse(string $message, int $status = 400, string $plain = 'Invalid petition.', array $way = ['Back to the petition', 'petition.php']): never {
    $written = $_POST['description'] ?? '';
    $kept = is_string($written) && trim($written) !== '' && mb_check_encoding($written, 'UTF-8') ? [['Your petition, not sent:', $written]] : [];
    resurrection_refuse_paper($status, $plain, 'Ask for Help', $message, $way, $kept, false);
}

/**
 * The letter a report is about, by its number, from the player's own mail; null where the request names none. Another player's, one
 * that is gone and one of the game's own (which cannot be reported) get one answer, so that it tells nothing.
 *
 * @return array<string, mixed>|null
 */
function resurrection_petition_letter(mixed $number): ?array {
    if ($number === null) return null;
    $row = resurrection_petition_player() && is_string($number) && preg_match('/\A[1-9][0-9]{0,9}\z/', $number) ? resurrection_mail_one((int)$number) : null;
    if ($row === null || resurrection_mail_sender($row)['game']) resurrection_petition_refuse("That letter isn't in your mail any more.", 404, 'No such letter.', ['Your Mail', 'mail.php']);
    return $row;
}

/**
 * One letter as a reader sees it: an accent or an emoji of several parts too. \X alone takes a row of emoji for one letter in
 * PCRE2 10.42, which Debian 12 and Ubuntu 24.04 have, so an emoji and what is joined to it are spelled out.
 */
const RESURRECTION_PETITION_LETTER = '/[\x{A9}\x{AE}\x{2190}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F000}-\x{1F1E5}\x{1F200}-\x{1F3FA}\x{1F400}-\x{1FAFF}][\p{M}\x{200C}\x{1F3FB}-\x{1F3FF}]*'
    . '(?:\x{200D}[\x{A9}\x{AE}\x{2190}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F000}-\x{1F1E5}\x{1F200}-\x{1F3FA}\x{1F400}-\x{1FAFF}]?[\p{M}\x{200C}\x{1F3FB}-\x{1F3FF}]*)*|\X/u';

/** By how many letters a text is over $limit bytes: how many have to go from its end. */
function resurrection_petition_over(string $text, int $limit): int {
    if (strlen($text) <= $limit) return 0;
    $all = preg_match_all(RESURRECTION_PETITION_LETTER, $text);
    if ($all === false || !preg_match_all(RESURRECTION_PETITION_LETTER, mb_strcut($text, 0, $limit + 256, 'UTF-8'), $first)) return mb_strlen($text, 'UTF-8') - mb_strlen(mb_strcut($text, 0, $limit, 'UTF-8'), 'UTF-8');
    $size = $fits = 0;
    foreach ($first[0] as $letter) {
        $size += strlen($letter);
        if ($size > $limit) break;
        $fits++;
    }
    return $all - $fits;
}

/** "Your petition is 12 letters too long. ...", for each box a player types in. */
function resurrection_petition_long(string $field, int $over): string {
    [$one, $many] = match ($field) {
        'charname' => ['That name is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'That name is %s letters too long. Shorten it and send it again. Nothing was sent.'],
        'email' => ['That email address is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'That email address is %s letters too long. Shorten it and send it again. Nothing was sent.'],
        default => ['Your petition is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'Your petition is %s letters too long. Shorten it and send it again. Nothing was sent.'],
    };
    return $over === 1 ? translate_inline($one) : sprintf_translate($many, number_format($over));
}

/** The one-use intent of a signed-in player's form: a report's is its letter's own, so that two open pages do not take each other's. */
function resurrection_petition_scope(?array $letter): string {
    return 'petition' . ($letter === null ? '' : '-letter-' . (int)$letter['messageid']);
}

/**
 * The form. $typed is what stands in its boxes, $letter the reported one, $abuse what a module's link reports, and $why why the
 * petition was refused: the answer has the refusal's status then, a new token, and writes nothing to the account.
 *
 * @param array<string, string> $typed
 * @param array<string, mixed>|null $letter
 */
function resurrection_petition_form(array $typed, ?array $letter = null, string $abuse = '', string $why = '', int $status = 200): never {
    global $session, $output;
    $output = '';
    if ($why !== '') {
        http_response_code($status);
        header('Cache-Control: no-store');
    }
    $player = resurrection_petition_player();
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $say = static fn (string $text): string => resurrection_plain_text(translate_inline($text));
    paper_header('Ask for Help');
    if ($letter !== null) resurrection_way_out('mail.php', 'Your Mail');
    resurrection_mail_why($why);
    $linked = static fn (string $text, string $link, string $words): string => (string)\Resurrection\Compatibility\LegacySprintf::format($say($text), ['<a href="' . $link . '">' . $say($words) . '</a>']);
    rawoutput('<ul class="rz-before"><li>' . $linked('A question about how to play? The %s answers most of them.', 'petition.php?op=faq', 'New Player Help') . '</li><li>'
        . $linked('Something broken? See if the %s already says so.', 'motd.php', 'Message of the Day') . '</li></ul>');
    $html = '<form action="petition.php?op=submit" method="post" class="rz-paperform rz-petition">' . ($player ? resurrection_action_fields(resurrection_petition_scope($letter), 'petition') : resurrection_csrf_field('petition'));
    if ($letter !== null) $html .= '<input type="hidden" name="letter" value="' . (int)$letter['messageid'] . '">';
    if ($abuse !== '') $html .= '<input type="hidden" name="abuse" value="' . $escape($abuse) . '">';
    if ($player) {
        $email = trim((string)$session['user']['emailaddress']);
        $html .= '<div class="rz-from">' . resurrection_mail_portrait((int)$session['user']['acctid'], (string)$session['user']['race']) . '<p><span>' . $say('From') . '</span> <b>'
            . resurrection_plain_text($session['user']['name']) . '</b> <span>' . ($email === '' ? $say('No email address') : $escape($email)) . '</span></p></div>';
    } else {
        $html .= '<div class="rz-field"><label for="petition-charname">' . $say("Your character's name") . '</label><input name="charname" id="petition-charname" autocomplete="nickname" value="' . $escape($typed['charname'] ?? '') . '"></div>'
            . '<div class="rz-field"><label for="petition-email">' . $say('Your email address') . '</label><input name="email" id="petition-email" inputmode="email" autocomplete="email" autocapitalize="none" value="' . $escape($typed['email'] ?? '')
            . '" aria-describedby="rz-petition-email"><p class="rz-help" id="rz-petition-email">' . $say("Without an address the staff can't answer you.") . '</p></div>';
    }
    // What is reported, quoted: a letter as its page shows it, or a module's text as it is.
    if ($letter !== null) {
        $html .= '<blockquote class="rz-reported"><p class="rz-reported-name">' . $escape(resurrection_mail_subject_words($letter)) . '</p><p class="rz-hint">' . $escape(resurrection_mail_sender($letter)['name']) . ', '
            . resurrection_mail_when((string)$letter['sent'], true) . '</p><div class="rz-reported-words">' . resurrection_mail_words((string)$letter['body']) . '</div></blockquote>';
    }
    if ($abuse !== '') $html .= '<blockquote class="rz-reported"><pre>' . "\n" . $escape($abuse) . '</pre></blockquote>';
    // The line's end after the tag is the one a browser drops there, so words that begin with one keep it.
    rawoutput($html . '<div class="rz-field"><label for="petition-description">' . $say("What's wrong?") . '</label><textarea name="description" id="petition-description" cols="55" rows="7" class="input" aria-describedby="rz-petition-help">'
        . "\n" . $escape($typed['description'] ?? '') . '</textarea><p class="rz-help" id="rz-petition-help">' . $say('Say where you were, what you pressed and what happened.') . '</p></div>');
    modulehook("petitionform", array());
    output_notl('`0');
    rawoutput('<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>' . $say('Send to the Staff') . '</button></div></form>');
    paper_footer($why === '');
    exit; // paper_footer() always exits; this states it for the never return type.
}

/** Where a sent petition's answer stands. A visitor has no session to remember it: their address carries a token of their form's kind. */
function resurrection_petition_sent_address(): string {
    if (resurrection_petition_player()) {
        $_SESSION['petition_sent'] = true;
        return 'petition.php?op=sent';
    }
    return 'petition.php?op=sent&form=' . \Resurrection\Security\AnonymousForm::token(resurrection_anonymous_form_secret(), 'petition-sent', resurrection_anonymous_form_nonce(), time());
}

/** Whether the player or the visitor who asks for that address has sent one. */
function resurrection_petition_was_sent(): bool {
    if (resurrection_petition_player()) return !empty($_SESSION['petition_sent']);
    return \Resurrection\Security\AnonymousForm::valid(resurrection_anonymous_form_secret(), 'petition-sent', $_GET['form'] ?? null, $_COOKIE[\Resurrection\Security\AnonymousForm::COOKIE] ?? null, time());
}

/** One petition at a time, so that the day's count is exact and a visitor's form pressed twice at once is stored once. */
function resurrection_petition_lock(bool $take): void {
    $rows = db_query('SELECT DATABASE() AS db', true, []);
    $lock = 'resurrection-petition-' . substr(hash('sha256', (string)($rows[0]['db'] ?? '')), 0, 32);
    $rows = db_query($take ? 'SELECT GET_LOCK(?, 10) AS held' : 'SELECT RELEASE_LOCK(?) AS held', true, [$lock]);
    if ($take && (string)($rows[0]['held'] ?? '') !== '1') throw new RuntimeException('Another petition is being stored.');
}

/**
 * Whether a visitor's petition is in the table already, sent from the same address within the life of its form: a visitor's
 * form has no one-use token, since they have no session.
 *
 * @param array<string, mixed> $post
 */
function resurrection_petition_stored(array $post, string $address): bool {
    unset($post['cancelpetition'], $post['cancelreason']);
    $rows = db_query('SELECT body FROM ' . db_prefix('petitions') . ' WHERE author=0 AND ip=? AND date>=?', true, [$address, date('Y-m-d H:i:s', time() - \Resurrection\Security\AnonymousForm::LIFETIME)]);
    return in_array(output_array($post), array_column($rows, 'body'), true);
}

/**
 * Store a petition, with the lock held: the day's five, what a module says of it (the addpetition hook), then the row. What comes
 * back is the petition as the hook left it, its date and number, and why it was not stored, null when it was: a form used
 * already, or the small page's message, status and plain words.
 *
 * @param array<string, mixed> $post
 * @return array{0: array<string, mixed>, 1: string, 2: int, 3: string|array{0: string, 1: int, 2: string}|null}
 */
function resurrection_petition_store(array $post, string $address, string $ip): array {
    global $session;
    $date = date("Y-m-d H:i:s");
    $player = resurrection_petition_player();
    if (!$player && resurrection_petition_stored($post, $address)) return [$post, $date, 0, RESURRECTION_PETITION_USED];
    $rows = db_query('SELECT COUNT(petitionid) AS c FROM ' . db_prefix('petitions') . ' WHERE (ip LIKE ? OR (author=? AND author<>0)) AND date>?', true,
        [$ip, (int)$session['user']['acctid'], date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $count = (int)$rows[0]['c'];
    if ($count >= 5 && !(isset($session['user']['superuser']) && $session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO)) {
        return [$post, $date, 0, [sprintf_translate("`\$`bError:`b There have already been %s petitions filed from your network in the last day; to prevent abuse of the petition system, you must wait until there have been 5 or fewer within the last 24 hours.", $count)
            . ' ' . translate_inline("If you have multiple issues to bring up with the staff of this server, you might think about consolidating those issues to reduce the overall number of petitions you file."), 429, 'Too many petitions.']];
    }
    $post['cancelpetition'] = false;
    $post['cancelreason'] = 'The admins here decided they didn\'t like something about how you submitted your petition.  They were also too lazy to give a real reason.';
    $post = modulehook("addpetition",$post);
    if ($post['cancelpetition']) {
        return [$post, $date, 0, [translate_inline("`\$There was a problem with your petition!`n") . translate_inline("`@Please read the information below carefully; there was a problem with your petition, and it was not submitted.\n")
            . '`0`n`n' . translate_inline($post['cancelreason']), 200, 'The petition was not submitted.']];
    }
    unset($post['cancelpetition'], $post['cancelreason']);
    if (!$player && resurrection_petition_stored($post, $address)) return [$post, $date, 0, RESURRECTION_PETITION_USED];
    db_query('INSERT INTO ' . db_prefix('petitions') . ' (author,date,body,pageinfo,ip,id) VALUES (?,?,?,?,?,?)', true,
        [(int)$session['user']['acctid'], $date, output_array($post), 'Session diagnostics intentionally omitted.', $address, '']);
    $petitionid = (int)db_insert_id();
    // Fix the counter
    invalidatedatacache("petition_counts");
    return [$post, $date, $petitionid, null];
}

/** Store the petition the request sends, or refuse it. */
function resurrection_petition_submit(): never {
    global $session;
    // A form that is too old, signed in or not (Maintenance task 50), and its address with no form (Maintenance task 71): the
    // small page, with what was written.
    resurrection_form_refusal(static fn (): never => resurrection_petition_refuse(RESURRECTION_OLD_FORM, 403, 'Invalid form submission.'));
    resurrection_require_post('petition');
    $player = resurrection_petition_player();
    $letter = resurrection_petition_letter($_POST['letter'] ?? null);
    $submitted = $typed = [];
    $why = '';
    foreach (RESURRECTION_PETITION_LIMITS as $key => $limit) {
        if ($player && ($key === 'charname' || $key === 'email')) continue;
        try { $submitted[$key] = \Resurrection\Http\Input::string($_POST, $key); }
        catch (InvalidArgumentException) { $submitted[$key] = null; }
        $typed[$key] = (string)$submitted[$key];
        if ($submitted[$key] === null || !mb_check_encoding($typed[$key], 'UTF-8')) {
            $typed[$key] = \Resurrection\Security\MailContent::readable($typed[$key]);
            $why = $why !== '' ? $why : translate_inline(RESURRECTION_PETITION_UNREADABLE);
        } elseif (strlen($typed[$key]) > $limit) {
            // What a module's link reports is not the player's to shorten.
            if ($key === 'abuse' && $letter === null) resurrection_petition_refuse("That's too long to send. Shorten it and send it again.");
            $why = $why !== '' ? $why : resurrection_petition_long($key, resurrection_petition_over($typed[$key], $limit));
        }
    }
    $again = static fn (string $why, int $status = 400): never => resurrection_petition_form($typed, $letter, $letter === null ? $typed['abuse'] : '', $why, $status);
    if ($player) {
        try { \Resurrection\Security\ActionToken::consume($_SESSION, resurrection_petition_scope($letter), 'petition', $_POST['action_token'] ?? null); }
        catch (DomainException) { $again(translate_inline(RESURRECTION_PETITION_USED), 409); }
    }
    if ($why === '' && trim($typed['description']) === '') $why = translate_inline("Say what's wrong first. Nothing was sent.");
    if ($why !== '') $again($why);

    $post = $submitted;
    if ($player) $post = ['charname' => $session['user']['name'], 'email' => $session['user']['emailaddress']] + $submitted;
    if ($letter !== null) {
        // The letter whole, but for the end of one that the table could not hold.
        $room = RESURRECTION_PETITION_BODY - strlen(output_array(['abuse' => ''] + $post));
        $post['abuse'] = mb_strcut(resurrection_mail_report($letter), 0, max(0, $room), 'UTF-8');
    }
    if (!$player) $post['unverified'] = 'Character is not logged in.';
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    $ip = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        ? substr($address, 0, strrpos($address, '.') + 1) . '%' : $address;
    try {
        resurrection_petition_lock(true);
        [$post, $date, $petitionid, $refuse] = resurrection_petition_store($post, $address, $ip);
        resurrection_petition_lock(false);
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error);
        $again(translate_inline('Your petition could not be sent. Nothing was sent. Try it again in a moment.'), 500);
    }
    if ($refuse === RESURRECTION_PETITION_USED) $again(translate_inline($refuse), 409);
    if (is_array($refuse)) resurrection_petition_refuse(...$refuse);
    // If the admin wants it, email the petitions to them. The petition row above is the record; the email is a
    // notice sent after the row is committed, through the shared transport, and a refused send is logged.
    if (getsetting("emailpetitions", 0)) {
        // Yeah, the format of this is ugly.
        require_once("lib/sanitize.php");
        require_once("lib/server_url.php");
        $name = color_sanitize($session['user']['name']);
        // Never built from this request: see resurrection_server_url().
        $url = resurrection_server_url() ?? translate_inline("(Server URL not set or not valid)");
        $tl_server = translate_inline("Server");
        $tl_author = translate_inline("Author");
        $tl_date = translate_inline("Date");
        $tl_body = translate_inline("Body");
        $tl_subject = sprintf_translate("New LoGD Petition at %s", $url);

        $msg  = "$tl_server: $url\n";
        $msg .= "$tl_author: $name\n";
        $msg .= "$tl_date : $date\n";
        $msg .= "$tl_body :\n".output_array($post)."\n";
        $admin = getsetting("gameadminemail","postmaster@localhost.com");
        if (!resurrection_send_email((string)$admin, (string)$tl_subject, $msg, (string)$admin)) {
            require_once("lib/gamelog.php");
            gamelog("Petition $petitionid was filed, but its email notice to the admin address could not be sent.", "petition");
        }
    }
    // Sent: a redirect, never a page, so that a reload of what follows sends nothing. The account is saved as a paper saves it.
    header('Location: ' . resurrection_petition_sent_address(), true, 303);
    resurrection_paper_end('', true);
}

if ($op === 'submit' || count($_POST) > 0) resurrection_petition_submit();
if ($op === 'sent' && resurrection_petition_was_sent()) {
    paper_header('Ask for Help');
    resurrection_done_note(translate_inline("Your petition has been sent to the server admin."));
    rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline("Please be patient, most server admins have jobs and obligations beyond their game, so sometimes responses will take a while to be received.")) . '</p>');
    paper_footer();
}
// A text a link brings along: into the box, or, with abuse=yes, what is reported.
try { $problem = \Resurrection\Http\Input::string($_GET, 'problem'); }
catch (InvalidArgumentException $error) { resurrection_petition_refuse(RESURRECTION_PETITION_UNREADABLE); }
$abuse = httpget('abuse') === 'yes';
resurrection_petition_form(['description' => $abuse ? '' : $problem], resurrection_petition_letter($_GET['letter'] ?? null), $abuse ? $problem : '');
