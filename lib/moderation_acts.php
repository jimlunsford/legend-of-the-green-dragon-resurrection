<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The staff's side of what players say (maintenance task 99; docs/UI-DESIGN-SPEC.md, "Moderation"; docs/history/maintenance/MAINT99-20270101.md): what players
 * reported, and what staff do about it. lib/moderation_list.php draws it, moderate.php has the four tabs, and lib/commentary_security.php takes lines down and
 * puts them back.
 *
 * - What waits is asked for one staff member: a line by the rule for its place (resurrection_comment_theirs_where()), and a page by the flag alone. The list, its
 *   pages and the number that stands on every staff page are one condition, so that none of them says more than another.
 * - Each act is one transaction, the accounts locked before the lines, and everything of it commits together: the record, the closed reports and the letter, which
 *   is there only if the act is.
 * - A letter quotes plain text, and names neither a staff member nor who reported.
 * - Who reported something is for staff alone. Of what is a staff member's own the list says why it was reported and not by whom.
 */

require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/sanitize.php';

/** What stands in the box that asks why, until somebody writes something else (Jim, maintenance task 99). */
const RESURRECTION_TAKE_DOWN_WHY = "It broke the game's rules.";

/** The letters a reason holds. */
const RESURRECTION_TAKE_DOWN_LETTERS = 255;

/** How many of the lines that went a letter quotes; it says how many more there were. */
const RESURRECTION_LETTER_LINES = 10;

/** How many things a page of what was reported has. */
const RESURRECTION_REPORTED_PAGE = 25;

/** A player's page isn't what the press was made on any more: nothing is changed. */
final class ResurrectionPageChanged extends DomainException {}

// ---------------------------------------------------------------------------------------------------------------------
// The words.
// ---------------------------------------------------------------------------------------------------------------------

/** What is wrong with a reason, in words that are not translated yet, or ''. */
function resurrection_take_down_wrong(string $why): string {
    if (!mb_check_encoding($why, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $why) === 1) return "That can't be read. Write it again, on one line.";
    if (trim((string)full_sanitize($why)) === '') return 'Say why. The player reads this.';
    return mb_strlen($why, 'UTF-8') > RESURRECTION_TAKE_DOWN_LETTERS ? 'Too long. Use 255 letters at most.' : '';
}

/** A text as it reads, without its colors: a motto, the words on a page. */
function resurrection_moderation_plain(string $text): string {
    require_once __DIR__ . '/commentary.php';
    return trim(html_entity_decode(strip_tags(resurrection_comment_markup($text)), ENT_QUOTES, 'UTF-8'));
}

/** A line as it was said, without its colors, the mark of an emote or a game master's line, and the place's verb round it. */
function resurrection_moderation_plain_line(string $comment): string {
    $comment = (string)comment_sanitize($comment);
    if (preg_match('/\A:`3(?:(?!, "`#).)+, "`#(.*)`3"\z/s', $comment, $said) === 1) return resurrection_moderation_plain($said[1]);
    return resurrection_moderation_plain((string)preg_replace('/\A((?:`.)*)(?:::|:|\/me|\/game)/s', '$1', $comment));
}

/** A link as it is shown: without what every one of them begins with. */
function resurrection_moderation_link(string $link): string {
    return str_starts_with($link, 'https://') ? substr($link, strlen('https://')) : $link;
}

/** The name of a place as plain text. */
function resurrection_moderation_place(string $section): string {
    require_once __DIR__ . '/commentary.php';
    return trim((string)full_sanitize(resurrection_comment_section_name($section, commentarylocs())));
}

/**
 * Names, or anything else that is listed in a sentence: "the motto", "the motto and the links", "the motto, the words and the links".
 *
 * @param list<string> $things plain text, already translated
 */
function resurrection_moderation_and(array $things): string {
    $last = (string)array_pop($things);
    return $things === [] ? $last : (string)sprintf_translate('%s and %s', implode(', ', $things), $last);
}

// ---------------------------------------------------------------------------------------------------------------------
// The letters.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Runs $work in one transaction that owns the letters written in it (systemmail()): each is there only if the transaction is, and a notice of one by mail goes out after it.
 *
 * @template T
 * @param callable(): T $work
 * @return T
 */
function resurrection_letters_transaction(callable $work): mixed {
    if (isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested moderation.');
    $GLOBALS['mail_notifications'] = [];
    try {
        $result = resurrection_posts_transaction($work);
        $notifications = $GLOBALS['mail_notifications'];
    } finally {
        unset($GLOBALS['mail_notifications']);
    }
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
    return $result;
}

/**
 * One letter from the game, inside the act's transaction. An account whose stored preferences can't be read gets no letter from anybody: the act stands all the same, and
 * the page doesn't say that a letter went.
 *
 * @param list<string> $subject
 * @param list<string> $body
 */
function resurrection_letter(int $to, array $subject, array $body): bool {
    try {
        return systemmail($to, $subject, $body) === true;
    } catch (DomainException $error) {
        \Resurrection\Http\FailureLog::record($error);
        return false;
    }
}

/** A text in a letter as it stands: none of its marks is a color's. */
function resurrection_letter_plain(string $text): string {
    return str_replace('`', '``', $text);
}

/**
 * What a player reads of a place and what they said there.
 * @param array<string, mixed> $line a row of commentary, or the record's copy of one
 */
function resurrection_letter_said(array $line): string {
    return resurrection_letter_plain(resurrection_moderation_place((string)$line['section']) . ': "' . resurrection_moderation_plain_line((string)$line['comment']) . '"');
}

/**
 * The letter on lines of a player's that staff took down: its subject and its words.
 *
 * @param non-empty-list<array<string, mixed>> $lines
 * @return array{0: list<string>, 1: list<string>}
 */
function resurrection_letter_lines(array $lines, string $why): array {
    $author = (int)$lines[0]['author'];
    $said = array_map('resurrection_letter_said', array_slice($lines, 0, RESURRECTION_LETTER_LINES));
    $more = count($lines) - count($said);
    if ($more > 0) $said[] = (string)($more === 1 ? translate_mail('And 1 more.', $author) : translate_mail(['And %s more.', $more], $author));
    return [['Staff took down something you said'], [(count($lines) === 1 ? 'Staff took this down:' : 'Staff took these down:') . "`n`n%s`n`nWhy: %s`n`nIf you think that's wrong, say so with Petition for Help.",
        implode('`n', $said), resurrection_letter_plain($why)]];
}

/**
 * The letter on a line that is back.
 *
 * @param array<string, mixed> $line the record's copy
 * @return array{0: list<string>, 1: list<string>}
 */
function resurrection_letter_line_back(array $line, bool $waits): array {
    return [['Staff put back something you said'], ['Staff put this back:`n`n%s' . ($waits ? "`n`nIt answers a post that isn't there, so it shows once that is back." : ''), resurrection_letter_said($line)]];
}

/**
 * The parts of a player's page as a letter to them quotes them, each on a line of its own.
 *
 * @param array<string, string|list<string>> $parts
 */
function resurrection_letter_parts(int $player, array $parts): string {
    $said = [];
    foreach (['motto' => 'Your motto: "%s"', 'words' => 'Your words: "%s"', 'links' => 'Your links: "%s"'] as $part => $words) {
        if (isset($parts[$part])) $said[] = (string)translate_mail([$words, resurrection_letter_plain(resurrection_page_part_text($part, $parts[$part]))], $player);
    }
    return implode('`n', $said);
}

/**
 * The letter on parts of a player's page that staff took down.
 *
 * @param array<string, string|list<string>> $parts
 * @return array{0: list<string>, 1: list<string>}
 */
function resurrection_letter_page(int $player, array $parts, string $why): array {
    $then = match (true) {
        isset($parts['motto'], $parts['words']) => "You can't write a new motto or new words until staff let you.",
        isset($parts['motto']) => "You can't write a new motto until staff let you.",
        isset($parts['words']) => "You can't write new words until staff let you.",
        default => '',
    };
    if (isset($parts['links'])) $then = ltrim($then . ' You can add new links.');
    return [['Staff took down part of your page'], ['Staff took this off your page:`n`n%s`n`nWhy: %s`n`n' . $then . "`n`nIf you think that's wrong, say so with Petition for Help.",
        resurrection_letter_parts($player, $parts), resurrection_letter_plain($why)]];
}

/**
 * The letter on parts of a page that are back.
 *
 * @param array<string, string|list<string>> $parts
 * @return array{0: list<string>, 1: list<string>}
 */
function resurrection_letter_page_back(int $player, array $parts): array {
    $then = match (true) {
        isset($parts['motto'], $parts['words']) => '`n`nYou can write a new motto and new words again.',
        isset($parts['motto']) => '`n`nYou can write a new motto again.',
        isset($parts['words']) => '`n`nYou can write new words again.',
        default => '',
    };
    return [['Staff put back part of your page'], ['Staff put this back on your page:`n`n%s' . $then, resurrection_letter_parts($player, $parts)]];
}

// ---------------------------------------------------------------------------------------------------------------------
// What waits.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The open reports a staff member sees, those on lines and those on players' pages, each as what follows FROM with its values; the reports are x.
 * - A line of a place they may moderate. Not a reply whose post is down, and nothing of a locked author.
 * - A page whose player isn't locked.
 *
 * @param array<string, mixed> $user the staff member's account
 * @return array{line: array{0: string, 1: list<string>}, page: array{0: string, 1: list<string>}}
 */
function resurrection_reported_from(array $user): array {
    require_once __DIR__ . '/commentary_security.php';
    [$theirs, $values] = resurrection_comment_theirs_where($user);
    $accounts = db_prefix('accounts');
    return [
        'line' => [db_prefix('commentary_reports') . ' AS x JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=x.commentid LEFT JOIN ' . $accounts . ' AS a ON a.acctid=c.author LEFT JOIN ' . db_prefix('commentary')
            . ' AS o ON o.commentid=c.parent WHERE x.closed=0 AND (a.locked=0 OR a.locked IS NULL) AND (c.parent=0 OR o.commentid IS NOT NULL) AND ' . $theirs, $values],
        'page' => [db_prefix('account_page_reports') . ' AS x JOIN ' . $accounts . ' AS a ON a.acctid=x.acctid WHERE x.closed=0 AND a.locked=0' . ($theirs === '1=0' ? ' AND 1=0' : ''), []],
    ];
}

/**
 * How many lines and pages wait for the signed-in staff member, and when the oldest report on one came; asked once a page, since every staff page shows it.
 *
 * @return array{n: int, oldest: ?string}
 */
function resurrection_reported_waiting(): array {
    global $session;
    $kept = $GLOBALS['resurrection_reported_waiting'] ?? null;
    if (is_array($kept)) return $kept;
    $user = (array)($session['user'] ?? []);
    if (((int)($user['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0) return ['n' => 0, 'oldest' => null];
    ['line' => [$lines, $values], 'page' => [$pages]] = resurrection_reported_from($user);
    $row = db_query('SELECT SUM(w.n) AS n, MIN(w.oldest) AS oldest FROM (SELECT COUNT(DISTINCT x.commentid) AS n, MIN(x.reportdate) AS oldest FROM ' . $lines
        . ' UNION ALL SELECT COUNT(DISTINCT x.acctid) AS n, MIN(x.reportdate) AS oldest FROM ' . $pages . ') AS w', true, $values)[0];
    return $GLOBALS['resurrection_reported_waiting'] = ['n' => (int)$row['n'], 'oldest' => $row['oldest'] === null ? null : (string)$row['oldest']];
}

/**
 * A page of what waits, the most open reports first and then the oldest: which lines and whose pages. One past the last is the last.
 *
 * @return array{page: int, pages: int, items: list<array{kind: string, id: int}>}
 */
function resurrection_reported_list(int $page): array {
    global $session;
    $pages = max(1, (int)ceil(resurrection_reported_waiting()['n'] / RESURRECTION_REPORTED_PAGE));
    $page = max(1, min($page, $pages));
    ['line' => [$lines, $values], 'page' => [$theirs]] = resurrection_reported_from($session['user']);
    $items = db_query("SELECT w.kind, w.id FROM (SELECT 'line' AS kind, x.commentid AS id, COUNT(*) AS reports, MIN(x.reportdate) AS oldest FROM " . $lines
        . " GROUP BY x.commentid UNION ALL SELECT 'page' AS kind, x.acctid AS id, COUNT(*) AS reports, MIN(x.reportdate) AS oldest FROM " . $theirs
        . ' GROUP BY x.acctid) AS w ORDER BY w.reports DESC, w.oldest, w.kind, w.id LIMIT ? OFFSET ?', true, [...$values, RESURRECTION_REPORTED_PAGE, ($page - 1) * RESURRECTION_REPORTED_PAGE]);
    return ['page' => $page, 'pages' => $pages, 'items' => array_map(static fn (array $row): array => ['kind' => (string)$row['kind'], 'id' => (int)$row['id']], array_values($items))];
}

/**
 * Whether a line, or a player's page, waits for the signed-in staff member.
 * @param 'line'|'page' $kind
 */
function resurrection_reported_there(string $kind, int $id): bool {
    global $session;
    [$from, $values] = resurrection_reported_from($session['user'])[$kind];
    return db_query('SELECT 1 AS there FROM ' . $from . ' AND ' . ($kind === 'line' ? 'x.commentid' : 'x.acctid') . '=? LIMIT 1', true, [...$values, $id]) !== [];
}

/**
 * Who reported these lines, or these pages, and why, the oldest first, by the number of each: of what is the signed-in staff member's own the name is null, since who
 * reported something is told to nobody it is about. A page's has the copy of it that was kept.
 *
 * @param 'line'|'page' $kind
 * @param array<int, int> $whose each number with the account it is about
 * @return array<int, list<array{name: ?string, reason: string, was: ?string}>>
 */
function resurrection_reported_why(string $kind, array $whose): array {
    global $session;
    if ($whose === []) return [];
    $of = $kind === 'line' ? 'commentid' : 'acctid';
    $why = [];
    foreach (db_query('SELECT x.' . $of . ' AS n, x.reason, r.name, ' . ($kind === 'line' ? 'NULL' : 'x.' . db_identifier('was')) . ' AS kept FROM ' . db_prefix($kind === 'line' ? 'commentary_reports' : 'account_page_reports') . ' AS x LEFT JOIN '
        . db_prefix('accounts') . ' AS r ON r.acctid=x.reporter WHERE x.closed=0 AND x.' . $of . ' IN (' . implode(',', array_fill(0, count($whose), '?')) . ') ORDER BY x.reportdate, x.reporter', true, array_keys($whose)) as $row) {
        $why[(int)$row['n']][] = ['name' => $whose[(int)$row['n']] === (int)$session['user']['acctid'] ? null : trim((string)full_sanitize((string)($row['name'] ?? translate_inline('Somebody')))),
            'reason' => (string)$row['reason'], 'was' => $row['kept'] === null ? null : (string)$row['kept']];
    }
    return $why;
}

/**
 * Keep It: the open reports of a line, or of a player's page, are closed with the staff member's number, and it stays as it is. The copies of a page go with their
 * reports. False where nothing of it waits for them.
 *
 * @param 'line'|'page' $kind
 * @throws ResurrectionCommentNotTheirs
 */
function resurrection_reported_keep(string $kind, int $id): bool {
    global $session;
    $staff = (int)$session['user']['acctid'];
    unset($GLOBALS['resurrection_reported_waiting']);
    return resurrection_posts_transaction(static function () use ($kind, $id, $staff): bool {
        global $session;
        if ($kind === 'line') resurrection_comments_theirs($session['user'], [$id]);
        else resurrection_posts_lock_accounts([$id]);
        if (!resurrection_reported_there($kind, $id)) return false;
        if ($kind === 'line') db_query('UPDATE ' . db_prefix('commentary_reports') . ' SET closed=? WHERE commentid=? AND closed=0', true, [$staff, $id]);
        else resurrection_page_reports_close($id, $staff);
        return true;
    });
}

/** A page's open reports are closed, and the copies that were kept for them go. */
function resurrection_page_reports_close(int $player, int $staff): void {
    db_query('UPDATE ' . db_prefix('account_page_reports') . ' SET closed=?,' . db_identifier('was') . '=NULL WHERE acctid=? AND closed=0', true, [$staff, $player]);
}

// ---------------------------------------------------------------------------------------------------------------------
// A player's page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A part of a page as plain text: the links in a row, without what each begins with.
 *
 * @param string|list<string> $text
 */
function resurrection_page_part_text(string $part, string|array $text): string {
    return is_array($text) ? implode(', ', array_map('resurrection_moderation_link', $text)) : resurrection_moderation_plain($text);
}

/**
 * What is on a page, by its parts, those alone that have something in them.
 *
 * @param array{motto: string, words: string, links: list<string>} $stands resurrection_pages_stand()'s
 * @return array<string, string|list<string>>
 */
function resurrection_page_parts(array $stands): array {
    return array_filter($stands, static fn (string|array $text): bool => $text !== '' && $text !== []);
}

/**
 * What a press on a page says it was made on, so that one on a page that has changed since is refused.
 * @param array{motto: string, words: string, links: list<string>} $stands
 */
function resurrection_page_seen(array $stands): string {
    return substr(hash('sha256', json_encode($stands, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
}

/**
 * The parts of a page as they are stored, in the record (moderatedpages.parts) and in a report's copy, or null for what can't be read.
 *
 * @return array<string, string|list<string>>|null
 */
function resurrection_page_parts_read(?string $stored): ?array {
    $parts = json_decode((string)$stored, true);
    if (!is_array($parts) || array_diff(array_keys($parts), RESURRECTION_PAGE_PARTS) !== []) return null;
    foreach ($parts as $part => $text) {
        if ($part === 'links' ? !is_array($text) || !array_is_list($text) || count($text) > 5 || array_filter($text, static fn (mixed $link): bool => !is_string($link) || mb_strlen($link, 'UTF-8') > 255) !== []
            : !is_string($text) || mb_strlen($text, 'UTF-8') > 255) return null;
    }
    return $parts;
}

/** @param array<string, string|list<string>> $parts */
function resurrection_page_parts_kept(array $parts): string {
    return json_encode($parts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

/**
 * Where a page isn't what it was when it was reported: each part that was something else, with what it was, once however many reports say so, the oldest first. A report
 * from before maintenance task 99 has no copy and says nothing.
 *
 * @param array{motto: string, words: string, links: list<string>} $stands
 * @param list<array{name: ?string, reason: string, was: ?string}> $why
 * @return list<array{0: string, 1: string}> the part and its text, '' for none
 */
function resurrection_page_was(array $stands, array $why): array {
    $found = [];
    foreach (RESURRECTION_PAGE_PARTS as $part) {
        foreach ($why as $report) {
            $was = resurrection_page_parts_read($report['was'])[$part] ?? null;
            if ($was === null || $was === $stands[$part]) continue;
            $text = resurrection_page_part_text($part, $was);
            if (!in_array([$part, $text], $found, true)) $found[] = [$part, $text];
        }
    }
    return $found;
}

/** @return array<string, string> the parts as they stand in a sentence, by their names */
function resurrection_page_part_names(): array {
    return ['motto' => (string)translate_inline('the motto'), 'words' => (string)translate_inline('the words'), 'links' => (string)translate_inline('the links')];
}

/**
 * Parts of a player's page are taken down, in one transaction with the record, the reports of the page, which are all closed, the debug log's line and the letter. A
 * motto or words are stopped with it, as "Block" did until maintenance task 99: the player can't write new ones until staff let them. New links can be added at once.
 *
 * @param list<string> $parts
 * @param string $seen what the press was made on (resurrection_page_seen())
 * @return array{name: string, told: bool}
 * @throws ResurrectionPageChanged when the page isn't that any more
 * @throws OutOfBoundsException when there is no such player
 */
function resurrection_page_take_down(int $player, array $parts, string $why, string $seen): array {
    global $session;
    require_once __DIR__ . '/admin_authority.php';
    require_once __DIR__ . '/player_page.php';
    $staff = (int)$session['user']['acctid'];
    unset($GLOBALS['resurrection_reported_waiting']);
    return resurrection_admin_mutation(static function () use ($player, $parts, $why, $seen, $staff): array {
        global $session;
        $account = db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$player])[0] ?? null;
        if ($account === null) throw new OutOfBoundsException('Account not found.');
        $stands = resurrection_pages_stand([$player])[$player];
        $taken = array_intersect_key(resurrection_page_parts($stands), array_flip($parts));
        if ($taken === [] || count($taken) !== count(array_unique($parts)) || !hash_equals(resurrection_page_seen($stands), $seen)) throw new ResurrectionPageChanged('The page changed.');
        db_query('INSERT INTO ' . db_prefix('moderatedpages') . ' (acctid,moderator,moddate,reason,parts) VALUES (?,?,?,?,?)', true, [$player, $staff, date('Y-m-d H:i:s'), $why, resurrection_page_parts_kept($taken)]);
        $write = isset($taken['motto']) ? ['motto' => RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1] : [];
        if (isset($taken['links'])) $write += ['link1' => '', 'link2' => '', 'link3' => '', 'link4' => '', 'link5' => ''];
        resurrection_page_write($player, $write, true);
        if (isset($taken['words'])) resurrection_page_words_write($player, RESURRECTION_BIO_BLOCKED, RESURRECTION_BIO_BLOCKED_TIME);
        resurrection_page_reports_close($player, $staff);
        debuglog($session['user']['name'] . '`0 took down ' . resurrection_page_parts_logged($taken), $player);
        return ['name' => (string)$account['name'], 'told' => $player !== $staff && resurrection_letter($player, ...resurrection_letter_page($player, $taken, $why))];
    }, $player);
}

/**
 * The parts in the debug log's line.
 * @param array<string, string|list<string>> $parts
 */
function resurrection_page_parts_logged(array $parts): string {
    $names = array_values(array_intersect_key(['motto' => 'the motto', 'words' => 'the words', 'links' => 'the links'], $parts));
    $last = array_pop($names);
    return ($names === [] ? '' : implode(', ', $names) . ' and ') . $last . ' on their page';
}

/** A player's own words, written by staff in the act's transaction: the session's too, where they are the staff member's own. */
function resurrection_page_words_write(int $player, string $words, ?string $time): void {
    global $session;
    db_query('UPDATE ' . db_prefix('accounts') . ' SET bio=?,biotime=? WHERE acctid=?', true, [$words, $time, $player]);
    if ($player === (int)$session['user']['acctid']) {
        $session['user']['bio'] = $words;
        $session['user']['biotime'] = $time;
    }
}

/**
 * "Put It Back" of what was taken off a page, by its number in the record: each part comes back with its text, and a motto and words can be written again. A part the player
 * wrote anew since stays as it is, and stays in the record; where every part is back the record has nothing of it any more.
 *
 * @return array{result: string, name?: string, told?: bool, stays?: list<string>} 'back', 'stays', where each part is a new one, 'gone', or 'broken'
 */
function resurrection_page_put_back(int $id): array {
    global $session;
    require_once __DIR__ . '/admin_authority.php';
    require_once __DIR__ . '/player_page.php';
    $staff = (int)$session['user']['acctid'];
    $player = (int)(db_query('SELECT acctid FROM ' . db_prefix('moderatedpages') . ' WHERE modid=?', true, [$id])[0]['acctid'] ?? 0);
    if ($player === 0) return ['result' => 'gone'];
    return resurrection_admin_mutation(static function () use ($id, $player, $staff): array {
        global $session;
        $row = db_query('SELECT parts FROM ' . db_prefix('moderatedpages') . ' WHERE modid=? FOR UPDATE', true, [$id])[0] ?? null;
        $account = db_query('SELECT acctid,name,bio,biotime FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$player])[0] ?? null;
        if ($row === null || $account === null) return ['result' => 'gone'];
        $parts = resurrection_page_parts_read((string)$row['parts']);
        if ($parts === null || $parts === []) return ['result' => 'broken'];
        $new = resurrection_page_parts(resurrection_pages_stand([$player])[$player]);
        $back = array_diff_key($parts, $new);
        $stays = array_intersect_key($parts, $new);
        if ($back === []) return ['result' => 'stays', 'name' => (string)$account['name'], 'stays' => array_keys($stays)];
        $write = isset($back['motto']) ? ['motto' => $back['motto'], 'mottoblocked' => 0] : [];
        foreach ($back['links'] ?? [] as $n => $link) $write['link' . ($n + 1)] = $link;
        resurrection_page_write($player, $write, true);
        if (isset($back['words'])) resurrection_page_words_write($player, $back['words'], date('Y-m-d H:i:s'));
        if ($stays === []) db_query('DELETE FROM ' . db_prefix('moderatedpages') . ' WHERE modid=?', true, [$id]);
        else db_query('UPDATE ' . db_prefix('moderatedpages') . ' SET parts=? WHERE modid=?', true, [resurrection_page_parts_kept($stays), $id]);
        debuglog($session['user']['name'] . '`0 put back ' . resurrection_page_parts_logged($back), $player);
        return ['result' => 'back', 'name' => (string)$account['name'], 'stays' => array_keys($stays), 'told' => $player !== $staff && resurrection_letter($player, ...resurrection_letter_page_back($player, $back))];
    }, $player);
}

/**
 * "Let Them Write Again": a player whose motto, or whose words, staff stopped can write new ones, and a letter tells them, the one "Unblock" sent until maintenance task 99.
 *
 * @param 'motto'|'words' $part
 * @return array{result: string, name: string} 'let', or 'already', where nothing stops them
 * @throws OutOfBoundsException when there is no such player
 */
function resurrection_page_let_write(string $part, int $player): array {
    require_once __DIR__ . '/admin_authority.php';
    require_once __DIR__ . '/player_page.php';
    return resurrection_admin_mutation(static function () use ($part, $player): array {
        global $session;
        $account = db_query('SELECT acctid,name,biotime FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$player])[0] ?? null;
        if ($account === null) throw new OutOfBoundsException('Account not found.');
        $name = (string)$account['name'];
        if ($part === 'motto' ? !resurrection_page_kept($player)['blocked'] : !resurrection_bio_blocked($account)) return ['result' => 'already', 'name' => $name];
        if ($part === 'motto') resurrection_page_write($player, ['motto' => '', 'mottoblocked' => 0], true);
        // NULL is the fresh schema's "never set": not stopped, and the player can set it again.
        else resurrection_page_words_write($player, '', null);
        debuglog($session['user']['name'] . ($part === 'motto' ? '`0 unblocked the motto' : '`0 unblocked the words on their page'), $player);
        if ($player !== (int)$session['user']['acctid']) {
            resurrection_letter($player, [$part === 'motto' ? 'Your motto has been unblocked' : 'Your bio has been unblocked'], [$part === 'motto'
                ? 'The system administrators have decided to unblock your motto.  You can once again enter a motto.' : 'The system administrators have decided to unblock your bio.  You can once again enter a bio entry.']);
        }
        return ['result' => 'let', 'name' => $name];
    }, $player);
}

/**
 * Whom staff stopped from writing a motto or words on their page, with who did it and when where the record knows (its last entry with that part): those the record knows first,
 * the newest first, then the others by name. At most 100 of each, as until maintenance task 99.
 *
 * @return list<array{part: string, account: array<string, mixed>, when: ?string, by: ?string}>
 */
function resurrection_pages_stopped(): array {
    $columns = 'a.acctid,a.name,a.race,a.clanrank,l.clanshort';
    $clans = ' LEFT JOIN ' . db_prefix('clans') . ' AS l ON l.clanid=a.clanid';
    $found = [];
    foreach (db_query('SELECT ' . $columns . ' FROM ' . db_prefix('account_pages') . ' AS p JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=p.acctid' . $clans . ' WHERE p.mottoblocked=1 ORDER BY p.changed DESC, a.acctid DESC LIMIT 100', true) as $row) $found[] = ['part' => 'motto', 'account' => $row];
    foreach (db_query('SELECT ' . $columns . ' FROM ' . db_prefix('accounts') . ' AS a' . $clans . " WHERE a.biotime>'9000-01-01' ORDER BY a.acctid DESC LIMIT 100", true) as $row) $found[] = ['part' => 'words', 'account' => $row];
    if ($found === []) return [];
    $ids = array_values(array_unique(array_map(static fn (array $one): int => (int)$one['account']['acctid'], $found)));
    $by = [];
    foreach (db_query('SELECT d.acctid,d.moddate,d.parts,m.name FROM ' . db_prefix('moderatedpages') . ' AS d LEFT JOIN ' . db_prefix('accounts') . ' AS m ON m.acctid=d.moderator WHERE d.acctid IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY d.modid DESC', true, $ids) as $row) {
        foreach (array_keys(resurrection_page_parts_read((string)$row['parts']) ?? []) as $part) $by[(int)$row['acctid']][$part] ??= [(string)$row['moddate'], $row['name'] === null ? null : (string)$row['name']];
    }
    foreach ($found as $n => $one) [$found[$n]['when'], $found[$n]['by']] = $by[(int)$one['account']['acctid']][$one['part']] ?? [null, null];
    usort($found, static fn (array $one, array $other): int => strcmp((string)$other['when'], (string)$one['when']) ?: strnatcasecmp((string)full_sanitize((string)$one['account']['name']), (string)full_sanitize((string)$other['account']['name'])));
    return $found;
}

/**
 * What players put on their page, a row a player, the newest first and at most 100: the account, what stands there, when the last of it was written, null where nobody knows, and how
 * many open reports the page has. The page of $also, one a press was refused for, stands first where it isn't among them.
 *
 * @return list<array{account: array<string, mixed>, stands: array{motto: string, words: string, links: list<string>}, when: ?string, reports: int}>
 */
function resurrection_pages_written(int $also = 0): array {
    $motto = "(p.mottoblocked=0 AND p.motto<>'')";
    $links = "(p.link1<>'' OR p.link2<>'' OR p.link3<>'' OR p.link4<>'' OR p.link5<>'')";
    $words = "(a.bio>'' AND (a.biotime IS NULL OR a.biotime<='9000-01-01'))";
    $rows = [];
    $read = static fn (string $which, array $values): array => array_values(db_query('SELECT a.acctid,a.name,a.race,a.clanrank,l.clanshort,a.bio,a.biotime,p.motto,p.mottoblocked,p.link1,p.link2,p.link3,p.link4,p.link5,'
        . ' GREATEST(COALESCE(CASE WHEN ' . $motto . ' OR ' . $links . " THEN p.changed END,'1000-01-01'), COALESCE(CASE WHEN " . $words . " THEN a.biotime END,'1000-01-01')) AS written FROM " . db_prefix('accounts') . ' AS a LEFT JOIN ' . db_prefix('account_pages')
        . ' AS p ON p.acctid=a.acctid LEFT JOIN ' . db_prefix('clans') . ' AS l ON l.clanid=a.clanid WHERE ' . $which . ' ORDER BY written DESC, a.acctid DESC LIMIT 100', true, $values));
    $found = $read($words . ' OR ' . $motto . ' OR ' . $links, []);
    if ($also > 0 && !in_array($also, array_map(static fn (array $row): int => (int)$row['acctid'], $found), true)) $found = [...$read('a.acctid=?', [$also]), ...$found];
    foreach ($found as $row) {
        $rows[(int)$row['acctid']] = ['account' => $row, 'stands' => resurrection_page_stands($row), 'when' => str_starts_with((string)$row['written'], '1000-') ? null : (string)$row['written'], 'reports' => 0];
    }
    if ($rows === []) return [];
    foreach (db_query('SELECT acctid,COUNT(*) AS n FROM ' . db_prefix('account_page_reports') . ' WHERE closed=0 AND acctid IN (' . implode(',', array_fill(0, count($rows), '?')) . ') GROUP BY acctid', true, array_keys($rows)) as $row) $rows[(int)$row['acctid']]['reports'] = (int)$row['n'];
    return array_values($rows);
}
