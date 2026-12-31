<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The petitions and one petition (viewpetition.php; maintenance task 77; docs/UI-DESIGN-SPEC.md, "Petitions" and "One petition"),
 * made of the staff's parts (lib/staff_parts.php). What is stored of a petition, its statuses and its week after it is closed are
 * lib/petition_admin.php's and lib/petition_status.php's.
 *
 * - The list is every petition in its status's group, the oldest first, 50 a page. A press on it comes back to the same page.
 * - One petition: who asks, their words, its status, an answer by mail, the staff's notes, and what else is known about it.
 * - An answer is a letter of the game's mail: the draft, its token, its limits, its refusals and its transaction are
 *   lib/player_mail.php's, called as the mail's own page calls them. This page keeps nothing of the letter but that it was sent.
 */

require_once __DIR__ . '/petition_admin.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/account_page.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/mail_view.php';
require_once __DIR__ . '/player_mail.php';

/** Petitions a page. */
const RESURRECTION_PETITION_PAGE_SIZE = 50;

/** The way back to the list, on every refusal that has no nearer one. */
const RESURRECTION_PETITIONS_WAY = ['Back to Petitions', 'viewpetition.php'];

/** The address of one petition's page. */
function resurrection_petition_address(int $id): string {
    return 'viewpetition.php?op=view&id=' . $id;
}

/**
 * A petition that is not there: the small page, 404. $kept is what was typed about it, to copy.
 * @param list<array{0: string, 1: string}> $kept
 */
function resurrection_petition_gone(array $kept = []): never {
    resurrection_refuse_page(404, 'Petition not found.', 'Not Now', "That petition isn't here any more. Nothing was changed.", RESURRECTION_PETITIONS_WAY, $kept);
}

/**
 * What a petition says: the player's own words, the letter they reported from its page, what else they sent with it, the name and
 * the address they gave, and every other field that says something, a module's among them, each with its label. A name that
 * stands twice is one of the others the second time.
 * @return array{words: string, letter: string, sent: string, name: string, email: string, others: list<array{0: string, 1: string}>}
 */
function resurrection_petition_read(string $body): array {
    $read = ['words' => '', 'letter' => '', 'sent' => '', 'name' => '', 'email' => '', 'others' => []];
    $own = ['description' => 'words', RESURRECTION_PETITION_LETTER => 'letter', 'abuse' => 'sent', 'charname' => 'name', 'email' => 'email'];
    $loose = '';
    foreach (resurrection_petition_fields($body) as [$name, $value]) {
        if (isset($own[$name])) {
            $read[$own[$name]] = trim($value, "\n");
            unset($own[$name]);
        } elseif ($name === '' && $loose === '') $loose = trim($value, "\n");
        // That a visitor is not signed in stands beside their name.
        elseif ($name !== 'unverified') $read['others'][] = [resurrection_petition_field_label($name), trim($value, "\n")];
    }
    // Text before the first field: all there is of a petition that has no fields.
    if ($loose !== '') {
        if (trim($read['words']) === '') $read['words'] = $loose;
        else $read['others'][] = [resurrection_petition_field_label(''), $loose];
    }
    return $read;
}

/**
 * Who asks, as plain text: the account's name as it is now, or the name they gave.
 * @param array<string, mixed> $row
 * @param array{name: string, ...} $read
 */
function resurrection_petition_name(array $row, array $read): string {
    $name = $row['acctid'] === null ? '' : resurrection_account_name($row);
    if ($name === '') $name = mb_substr(trim((string)full_sanitize($read['name'])), 0, 50, 'UTF-8');
    return $name === '' ? (string)translate_inline('A Visitor') : $name;
}

/**
 * Who is not a player any more, or never was, in a few words; '' for an account that is there.
 * @param array<string, mixed> $row
 */
function resurrection_petition_stranger(array $row): string {
    if ($row['acctid'] !== null) return '';
    return (string)((int)$row['author'] === 0 ? translate_inline('not signed in') : translate_inline('their account is gone'));
}

/** What a press on a petition's status did, in one line. */
function resurrection_petition_said(string $name, int $status, bool $changed): string {
    $is = resurrection_petition_status_names()[$status] ?? (string)$status;
    if (!$changed) return (string)sprintf_translate("%s's petition was %s already. Nothing was changed.", $name, $is);
    return (string)($status === RESURRECTION_PETITION_CLOSED ? sprintf_translate("%s's petition is closed. It is deleted after 7 days.", $name) : sprintf_translate("%s's petition is now %s.", $name, $is));
}

/** A petition's columns with its author's account (a) and who last touched it (c), and nothing of the page they were on. */
const RESURRECTION_PETITION_COLUMNS = 'p.petitionid,p.author,p.date,p.status,p.body,p.closedate,p.ip,a.acctid,a.login,a.name,a.title,a.ctitle,a.race,a.locked,c.name AS closer';

/** @return array<string, mixed>|null */
function resurrection_petition_row(int $id): ?array {
    return db_query('SELECT ' . RESURRECTION_PETITION_COLUMNS . ' FROM ' . db_prefix('petitions') . ' p LEFT JOIN ' . db_prefix('accounts') . ' a ON a.acctid=p.author LEFT JOIN ' . db_prefix('accounts')
        . ' c ON c.acctid=p.closeuserid WHERE p.petitionid=?', true, [$id])[0] ?? null;
}

/**
 * Who last touched a petition and when, in one sentence; '' for one that nobody has.
 * @param array<string, mixed> $row
 */
function resurrection_petition_touched(array $row, int $now): string {
    $ago = resurrection_staff_ago($row['closedate'] === null ? null : (string)$row['closedate'], $now);
    if ($ago === '') return '';
    $who = trim((string)full_sanitize((string)$row['closer']));
    return (string)($who === '' ? sprintf_translate('Last touched %s.', $ago) : sprintf_translate('Last touched by %s, %s.', $who, $ago));
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Which page of the list this is: $asked is its number, 0 for the one that was shown last. With it how many petitions there are of
 * each status, how many pages, and how many petitions stand before the page.
 * @return array{page: int, pages: int, before: int, counts: array<int, int>}
 */
function resurrection_petition_place(int $asked): array {
    global $session;
    $counts = [];
    foreach (db_query('SELECT status, COUNT(*) AS n FROM ' . db_prefix('petitions') . ' GROUP BY status') as $found) $counts[(int)$found['status']] = (int)$found['n'];
    $pages = max(1, (int)ceil(array_sum($counts) / RESURRECTION_PETITION_PAGE_SIZE));
    $page = max(1, min($pages, $asked === 0 ? (int)($session['petitionPage'] ?? 1) : $asked));
    $session['petitionPage'] = $page;
    return ['page' => $page, 'pages' => $pages, 'before' => ($page - 1) * RESURRECTION_PETITION_PAGE_SIZE, 'counts' => $counts];
}

/**
 * The page of the list. $expired is how many closed petitions this request deleted, null when it couldn't.
 * @param array{page: int, pages: int, before: int, counts: array<int, int>} $where resurrection_petition_place()'s
 * @param list<array<string, mixed>> $rows its petitions, in the list's order
 */
function resurrection_petition_list(array $where, array $rows, ?int $expired): void {
    ['page' => $page, 'pages' => $pages, 'before' => $offset, 'counts' => $counts] = $where;
    $order = array_keys(RESURRECTION_PETITION_STATUSES);
    $ids = implode(',', array_map(static fn (array $row): int => (int)$row['petitionid'], $rows));
    $notes = array_column(db_query('SELECT p.petitionid, COUNT(*) AS n FROM ' . db_prefix('petitions') . ' p JOIN ' . db_prefix('commentary') . " c ON c.section=CONCAT('pet-',p.petitionid) WHERE FIND_IN_SET(p.petitionid,?)>0 GROUP BY p.petitionid", true, [$ids]), 'n', 'petitionid');
    $portraits = resurrection_account_portraits(array_values(array_filter($rows, static fn (array $row): bool => $row['acctid'] !== null)));
    $now = time();
    $groups = [];
    foreach ($rows as $row) $groups[(int)$row['status']][] = resurrection_petition_list_row($row, (int)($notes[$row['petitionid']] ?? 0), $portraits[(int)$row['author']] ?? resurrection_mail_no_picture(), $page, $now);

    $names = resurrection_petition_status_names();
    $before = 0;
    foreach (array_unique([...array_diff(array_keys($counts), $order), ...$order]) as $status) {
        $count = $counts[$status] ?? 0;
        $always = in_array($status, [RESURRECTION_PETITION_NEW, RESURRECTION_PETITION_WORKED_ON], true);
        if (isset($groups[$status]) || $always) rawoutput(resurrection_staff_heading($names[$status] ?? (string)$status));
        if (isset($groups[$status])) rawoutput(resurrection_staff_rows($groups[$status]));
        elseif ($always) rawoutput(resurrection_staff_note((string)($count === 0 ? translate_inline('None.') : ($before < $offset ? translate_inline('On an older page.') : translate_inline('On a newer page.')))));
        $before += $count;
    }
    rawoutput(resurrection_admin_pager($page, $pages, static fn (int $n): string => 'viewpetition.php?page=' . $n, (string)translate_inline('Petition pages'), [(string)translate_inline('Older'), (string)translate_inline('Newer')]));

    // What each status is for, in plain words, and what a module says of them.
    $meanings = [];
    foreach (RESURRECTION_PETITION_STATUS_MEANINGS as $status => $meaning) $meanings[] = [$names[$status], resurrection_admin_text((string)translate_inline($meaning))];
    [$open, $close] = explode("\x01", resurrection_staff_fold((string)translate_inline('The Statuses'), (string)translate_inline('What new, being worked on, escalated and the rest mean'), resurrection_staff_fields($meanings) . "\x01"));
    rawoutput($open);
    modulehook('petitions-descriptions', []);
    output_notl('`0');
    rawoutput($close);
    // The list deletes closed petitions after a week, and so does daily maintenance (lib/retention.php).
    rawoutput(resurrection_staff_note((string)translate_inline('A closed petition is deleted after 7 days.')));
    if ($expired === null) rawoutput(resurrection_staff_refused((string)translate_inline('Expired closed petitions could not be removed this time; nothing was deleted.')));
    elseif ($expired > 0) rawoutput(resurrection_staff_note((string)sprintf_translate('%s expired closed petition(s) and their commentary were removed.', number_format($expired))));
}

/**
 * A petition's row: who asks, the first of their words and how long ago, then the staff's notes and who last touched it.
 * @param array<string, mixed> $row
 */
function resurrection_petition_list_row(array $row, int $notes, string $picture, int $page, int $now): string {
    $id = (int)$row['petitionid'];
    $status = (int)$row['status'];
    $read = resurrection_petition_read((string)$row['body']);
    $name = resurrection_petition_name($row, $read);
    $words = resurrection_staff_first_words($read['words']);
    $stranger = resurrection_petition_stranger($row);
    $lines = [implode(' ', array_filter([$stranger === '' ? '' : resurrection_staff_begins($stranger) . '.', $words === '' ? '' : '"' . $words . '"', resurrection_staff_begins(resurrection_staff_ago((string)$row['date'], $now))], static fn (string $part): bool => $part !== ''))];
    $under = array_filter([$notes === 0 ? '' : ($notes === 1 ? (string)translate_inline('1 staff note.') : (string)sprintf_translate('%s staff notes.', number_format($notes))), resurrection_petition_touched($row, $now)], static fn (string $part): bool => $part !== '');
    if ($under !== []) $lines[] = implode(' ', $under);
    $more = [];
    if ($status !== RESURRECTION_PETITION_CLOSED) {
        $address = 'viewpetition.php?op=setstat&id=' . $id . '&page=' . $page;
        $press = static fn (string $label, int $to): string => resurrection_staff_press($label, $address, resurrection_petition_status_fields($id, $status) . "<input type='hidden' name='setstat' value='" . $to . "'>", $name);
        if ($status !== RESURRECTION_PETITION_WORKED_ON) $more[] = $press((string)translate_inline('Take It'), RESURRECTION_PETITION_WORKED_ON);
        $more[] = $press((string)translate_inline('Close'), RESURRECTION_PETITION_CLOSED);
    }
    $href = resurrection_petition_address($id);
    return resurrection_staff_row(['picture' => $picture, 'name' => $name, 'href' => $href, 'in' => true, 'line' => $lines, 'act' => [(string)translate_inline('Open'), $href], 'more' => $more]);
}

// ---------------------------------------------------------------------------------------------------------------------
// One petition.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What goes under an answer, and what "Write It in the Mail" and an answer by email bring along: the petition's first 2,000
 * bytes, cut between two letters and never inside one, which the mail would not take, under a line of its own.
 */
function resurrection_petition_quote(string $body): string {
    // We assume that petitions are handled in default language
    return "\n\n----- " . translate_mail('Your Petition', 0) . " -----\n" . mb_strcut(resurrection_petition_mail($body), 0, 2000, 'UTF-8');
}

/** The subject of an answer. */
function resurrection_petition_subject(): string {
    return 'RE: ' . translate_mail('Petition', 0);
}

/**
 * One petition's page. $details shows the page they were on, which is read only then. $refused is an answer that was not sent:
 * its words as they were typed, and why.
 * @param array<string, mixed> $row resurrection_petition_row()'s
 * @param array{body: string, wrong: string}|null $refused
 */
function resurrection_petition_page(array $row, bool $details, ?array $refused = null): void {
    global $session;
    $id = (int)$row['petitionid'];
    $now = time();
    $read = resurrection_petition_read((string)$row['body']);
    $name = resurrection_petition_name($row, $read);
    $address = resurrection_petition_address($id);
    resurrection_staff_name_header('%s Asks', $name);
    resurrection_staff_way_out('viewpetition.php', (string)translate_inline('Petitions'));
    addnav('', $address);
    if ($refused !== null) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was sent. Look at:'), [[(string)translate_inline('Answer'), 'petition-answer']]));

    $picture = $row['acctid'] === null ? resurrection_mail_no_picture() : (resurrection_account_portraits([$row])[(int)$row['acctid']] ?? resurrection_mail_no_picture());
    $links = [];
    if ($row['acctid'] !== null) {
        $may = (int)$session['user']['superuser'];
        $back = rawurlencode('/' . $address);
        if (($may & SU_EDIT_USERS) !== 0) $links[] = [(string)translate_inline('Their Account'), 'user.php?op=edit&userid=' . (int)$row['acctid'] . '&returnpetition=' . $id];
        $links[] = [(string)translate_inline('Their Page'), 'bio.php?char=' . (int)$row['acctid'] . '&ret=' . $back];
        if (($may & SU_EDIT_DONATIONS) !== 0) $links[] = [(string)translate_inline('Contributor Points'), 'donators.php?op=add1&name=' . rawurlencode((string)$row['login']) . '&ret=' . $back];
    }
    rawoutput(resurrection_staff_who($picture, $name, implode(', ', array_filter([trim($read['email']) === '' ? (string)translate_inline('No email address') : trim($read['email']),
        resurrection_petition_stranger($row), resurrection_staff_ago((string)$row['date'], $now)], static fn (string $part): bool => $part !== '')), resurrection_staff_links($links)));

    $text = static fn (string $words): string => nl2br(resurrection_admin_text($words), false);
    rawoutput("<div class='rz-tale rz-swords'><p>" . (trim($read['words']) === '' ? resurrection_admin_text((string)translate_inline('They wrote nothing.')) : $text($read['words'])) . '</p></div>');
    foreach ([RESURRECTION_PETITION_LETTER => $read['letter'], 'abuse' => $read['sent']] as $field => $quoted) {
        if (trim($quoted) !== '') rawoutput(resurrection_staff_heading(resurrection_petition_field_label($field)) . "<blockquote class='rz-reported'><p>" . $text($quoted) . '</p></blockquote>');
    }
    rawoutput(resurrection_staff_fields(array_map(static fn (array $field): array => [$field[0], trim($field[1]) === '' ? resurrection_admin_text((string)translate_inline('None')) : $text($field[1])], $read['others'])));

    $status = (int)$row['status'];
    $names = resurrection_petition_status_names();
    // A status nobody knows stays chosen until another is.
    $options = array_map(static fn (int $value, string $words): array => [(string)$value, $words], array_keys($names), $names);
    if (!isset($names[$status])) array_unshift($options, [(string)$status, (string)$status]);
    rawoutput(resurrection_staff_find('viewpetition.php?op=setstat&id=' . $id, ['post' => true, 'choice' => ['name' => 'setstat', 'label' => (string)translate_inline('Status'), 'options' => $options, 'chosen' => (string)$status],
        'button' => (string)translate_inline('Set'), 'under' => resurrection_petition_status_fields($id, $status)]));

    resurrection_petition_answer_part($row, $read, $refused);

    $notes = (int)(db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' WHERE section=?', true, ["pet-$id"])[0]['n'] ?? 0);
    rawoutput(resurrection_staff_heading((string)translate_inline('Staff Notes')) . resurrection_staff_note(translate_inline('Only staff read these.') . ($notes === 0 ? ' ' . translate_inline('None yet.') : '')));
    output_notl('`0');
    commentdisplay('', "pet-$id", 'Add a Note', 200);
    output_notl('`0');

    resurrection_petition_about($row, $read, $details, $now);
    rawoutput(resurrection_petition_beside($id, $status, $names));
}

/**
 * "Answer": a letter to the player, or an email to a visitor, or why neither can reach them.
 * @param array<string, mixed> $row
 * @param array{name: string, email: string, ...} $read
 * @param array{body: string, wrong: string}|null $refused
 */
function resurrection_petition_answer_part(array $row, array $read, ?array $refused): void {
    $id = (int)$row['petitionid'];
    $quote = resurrection_petition_quote((string)$row['body']);
    $subject = resurrection_petition_subject();
    $email = trim($read['email']);
    $mailto = filter_var($email, FILTER_VALIDATE_EMAIL) === false ? ''
        : '<a class="button" href="' . resurrection_admin_text('mailto:' . rawurlencode($email) . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($quote)) . '">' . resurrection_admin_text((string)translate_inline('Answer Them by Email')) . '</a>';
    $draft = null;
    $why = '';
    if ($row['acctid'] === null) {
        if ((int)$row['author'] !== 0) $why = (string)translate_inline('Their account is gone, so no letter can reach them.');
        elseif ($mailto === '') $why = (string)($email === '' ? translate_inline('They left no address, so nobody can answer them.') : translate_inline("The address they left isn't one an email can reach, so nobody can answer them."));
    } elseif ((int)$row['locked'] !== 0) $why = (string)translate_inline('Their account is locked, so no letter can reach them.');
    else {
        // The mail's own draft, as "Write It in the Mail" would make it. The session holds one: the letter opened last.
        try { $draft = resurrection_mail_draft(['replyto' => null, 'to' => (string)$row['login'], 'exact' => true, 'from' => null, 'body' => $quote]); }
        catch (DomainException $error) { $why = $error instanceof ResurrectionMailRefused ? resurrection_petition_mail_words($error->sentence()) : ''; }
        if ($draft !== null && count($draft['candidates']) !== 1) $draft = null;
        if ($draft === null && $why === '') $why = (string)translate_inline('No letter can reach them now.');
    }
    if ($draft === null) {
        rawoutput(resurrection_staff_heading((string)translate_inline('Answer'), null, 'petition-answer') . ($why === '' ? '' : resurrection_staff_note($why)));
        // What was typed while they could still be reached.
        if ($refused !== null) {
            rawoutput("<p class='rz-set-refused'>" . resurrection_admin_text($refused['wrong']) . '</p>');
            resurrection_refusal_kept([['Message, not sent:', $refused['body']]]);
        }
        if ($mailto !== '') rawoutput(resurrection_staff_acts([$mailto]));
        return;
    }
    $_SESSION['player_mail_draft'] = $draft;
    $address = 'viewpetition.php?op=answer&id=' . $id;
    addnav('', $address);
    $wrong = $refused === null ? '' : "<p class='rz-set-refused' id='petition-answer-wrong'>" . resurrection_admin_text($refused['wrong']) . '</p>';
    // The line's end after the tag is the one a browser drops there, so words that begin with one keep it.
    rawoutput('<form method="POST" action="' . resurrection_admin_text($address) . '" class="rz-paperform rz-sanswer">' . resurrection_action_fields('player-mail', resurrection_mail_context($draft))
        . '<input type="hidden" name="to" value="' . resurrection_admin_text((string)$row['login']) . '"><input type="hidden" name="player" value="' . (int)$row['acctid'] . '"><input type="hidden" name="subject" value="' . resurrection_admin_text($subject) . '">'
        . '<div class="rz-field' . ($refused === null ? '' : ' rz-badfield') . '"><label for="petition-answer">' . resurrection_admin_text((string)translate_inline('Answer')) . '</label><textarea name="body" id="petition-answer" class="input" rows="4" cols="60" aria-describedby="petition-answer-help'
        . ($refused === null ? '"' : ' petition-answer-wrong" aria-invalid="true"') . ">\n" . resurrection_admin_text($refused['body'] ?? '') . '</textarea>' . $wrong
        . '<p class="rz-help" id="petition-answer-help">' . resurrection_admin_text(sprintf_translate('Goes to %s as mail in the game.', resurrection_account_short_name($row)) . ' ' . translate_inline('Their petition goes under it.')) . '</p></div>'
        . '<div class="rz-goon"><button type="submit" class="' . resurrection_button_class(true) . '"' . resurrection_button_once() . '>' . resurrection_admin_text((string)translate_inline('Send')) . '</button>'
        . '<a class="rz-quietlink" href="' . resurrection_admin_text('mail.php?op=write&to=' . rawurlencode((string)$row['login']) . '&body=' . rawurlencode($quote) . '&subject=' . rawurlencode($subject)) . '">'
        . resurrection_admin_text((string)translate_inline('Write It in the Mail')) . '</a></div></form>');
}

/**
 * A sentence of the mail's, in the mail's own words and translation.
 * @param string|array{0: string, 1: string} $sentence
 */
function resurrection_petition_mail_words(string|array $sentence): string {
    tlschema('mail');
    $words = (string)(is_array($sentence) ? sprintf_translate(...$sentence) : translate_inline($sentence));
    tlschema();
    return $words;
}

/**
 * Send the answer the request brings, through the mail's own sending: its token, its limits, its refusals, its transaction. Then
 * the staff's notes say that it was answered, and by whom, and nothing of what it says. What comes back is the line on what was
 * done, or the status and why it was not sent.
 * @param array<string, mixed> $row resurrection_petition_row()'s
 * @return string|array{0: int, 1: string}
 */
function resurrection_petition_answer(array $row): string|array {
    global $session;
    $id = (int)$row['petitionid'];
    $body = $_POST['body'] ?? null;
    if (is_string($body) && trim($body) === '') return [400, (string)translate_inline('Write something first.')];
    $to = '';
    try {
        // The letter the session holds is this petition's, or another page's by now.
        if ((int)($_SESSION['player_mail_draft']['candidates'][0]['acctid'] ?? 0) !== (int)$row['author']) throw new ResurrectionMailRefused(ResurrectionMailReason::Expired);
        resurrection_mail_send($to);
    } catch (ResurrectionMailLimited $error) {
        resurrection_limit_retry_after($error->wait);
        return [429, resurrection_petition_mail_words(resurrection_mail_limited_message($error->wait))];
    } catch (ResurrectionMailRefused $error) {
        return [409, resurrection_petition_mail_words($error->sentence(true))];
    } catch (DomainException) {
        return [409, resurrection_petition_mail_words(RESURRECTION_MAIL_CHANGED_AGAIN)];
    } catch (InvalidArgumentException $error) {
        resurrection_refuse_page(400, 'Invalid mail request.', 'Not Now', "That request couldn't be read. Nothing was sent.", ['Back to the Petition', resurrection_petition_address($id)],
            is_string($body) ? [['Message, not sent:', \Resurrection\Security\MailContent::readable($body)]] : []);
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error);
        return [500, resurrection_petition_mail_words('Mail could not be sent. Nothing was changed.')];
    }
    // The letter is sent, whatever becomes of the note.
    $said = (string)sprintf_translate('Your letter to %s is on its way.', $to);
    try {
        injectrawcomment("pet-$id", (int)$session['user']['acctid'], ':answered by mail.');
        resurrection_petition_touch($id);
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error);
        $said .= ' ' . translate_inline("The staff's notes couldn't be written. The PHP error log says why.");
    }
    return $said;
}

/**
 * "More About It": its number, when it was sent, who last touched it, the address it came from, the name they sent it under when
 * theirs is another now, and the page they were on, which is read only when it is asked for, at an address of its own.
 * @param array<string, mixed> $row
 * @param array{name: string, ...} $read
 */
function resurrection_petition_about(array $row, array $read, bool $details, int $now): void {
    $id = (int)$row['petitionid'];
    $text = static fn (string $words): string => resurrection_admin_text($words);
    $when = static fn (string $stored): string => $stored . ', ' . resurrection_staff_ago($stored, $now);
    $about = [[(string)translate_inline('Number'), (string)$id], [(string)translate_inline('Sent'), $row['date'] === null ? $text((string)translate_inline('Nobody knows')) : $text($when((string)$row['date']))]];
    if (resurrection_staff_ago($row['closedate'] === null ? null : (string)$row['closedate'], $now) !== '') {
        $who = trim((string)full_sanitize((string)$row['closer']));
        $about[] = [(string)translate_inline('Last touched'), $text(($who === '' ? '' : $who . ', ') . $when((string)$row['closedate']))];
    }
    if ((string)$row['ip'] !== '') $about[] = [(string)translate_inline('Came from'), $text((string)$row['ip'])];
    $then = trim((string)full_sanitize($read['name']));
    if ($row['acctid'] !== null && $then !== '' && $then !== trim((string)full_sanitize((string)$row['name']))) $about[] = [(string)translate_inline('Their name then'), $text($then)];
    $address = resurrection_petition_address($id);
    $page = (string)translate_inline('The Page They Were On');
    if ($details) {
        $stored = (string)(db_query('SELECT pageinfo FROM ' . db_prefix('petitions') . ' WHERE petitionid=?', true, [$id])[0]['pageinfo'] ?? '');
        $about[] = [$page, "<div class='rz-spage' id='petition-page'>" . resurrection_petition_page_info($stored, (string)$row['body']) . '</div>' . resurrection_admin_link((string)translate_inline('Hide It'), $address)];
    } else $about[] = [$page, resurrection_admin_link((string)translate_inline('Show It'), $address . '&viewpageinfo=1')];
    rawoutput(resurrection_staff_fold((string)translate_inline('More About It'), (string)translate_inline('When it was sent, and from where'), resurrection_staff_fields($about), $details));
}

/** The page they were on as it was stored, as text, each email address in it a link that answers it. */
function resurrection_petition_page_info(string $stored, string $body): string {
    if (trim($stored) === '') return resurrection_admin_text((string)translate_inline('None'));
    $tail = '?subject=' . rawurlencode(resurrection_petition_subject()) . '&body=' . rawurlencode("\n\n----- " . translate_mail('Your Petition', 0) . " -----\n" . resurrection_petition_mail($body));
    $out = '';
    foreach (preg_split('/([[:alnum:]_.-]+@[[:alnum:]_.-]{2,}(?:\.[[:alnum:]_.-]{2,})+)/', $stored, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $place => $part) {
        $out .= $place % 2 === 0 ? nl2br(resurrection_admin_text($part), false) : '<a href="' . resurrection_admin_text('mailto:' . $part . $tail) . '">' . resurrection_admin_text($part) . '</a>';
    }
    return $out;
}

/**
 * The petitions before and after this one that have its status, by their numbers.
 * @param array<int, string> $names
 */
function resurrection_petition_beside(int $id, int $status, array $names): string {
    $is = $names[$status] ?? (string)$status;
    $out = '';
    foreach ([['Previous: %s', db_query('SELECT MAX(petitionid) AS id FROM ' . db_prefix('petitions') . ' WHERE petitionid<? AND status=?', true, [$id, $status])],
        ['Next: %s', db_query('SELECT MIN(petitionid) AS id FROM ' . db_prefix('petitions') . ' WHERE petitionid>? AND status=?', true, [$id, $status])]] as [$words, $found]) {
        if (($found[0]['id'] ?? null) !== null) $out .= resurrection_staff_button((string)sprintf_translate($words, $is), resurrection_petition_address((int)$found[0]['id']));
    }
    return $out === '' ? '' : "<nav class='rz-pager' aria-label=\"" . resurrection_admin_text((string)translate_inline('Petitions with the same status')) . '">' . $out . '</nav>';
}
