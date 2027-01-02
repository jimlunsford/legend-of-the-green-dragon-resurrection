<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Moderation (moderate.php; maintenance task 99, its look approved by Jim on 2027-01-01; docs/UI-DESIGN-SPEC.md, "Moderation"), four tabs of one page, made of the
 * staff's parts (lib/staff_parts.php) and of the talk's own rows (resurrection_comment_row(), lib/commentary.php). Until then the moderator's list and the
 * moderation record (maintenance task 76) were pages of their own, and so were Bios and Mottos and Links (bios.php). What a press does is
 * lib/moderation_acts.php's and lib/commentary_security.php's; what it did is said here, in one line on the page after it.
 *
 * - Reported: the lines and the players' pages with an open report, each with who reported it and why, and what can be done to it.
 * - Everything Said: every place's talk or one place's, in the order it was said, a row for each line, whose whole width ticks its box.
 *   resurrection_moderation_places() is what this staff member is offered there, and nothing else is shown, whether the choice asks for it or an address does. The
 *   hooks blockcommentarea, collapse{, viewcommentary, }collapse and insertcomment run for the list as they ran while viewcommentary() drew it: as often, with the same
 *   arguments, a line's markup with a moderator's controls at its end.
 * - Players' Pages: what players put on their own page, and whom staff stopped from writing there.
 * - Record: what staff took down, lines and parts of pages, and what an author took down while it was reported.
 *
 * "Take It Down" opens in its place on a box that asks why (resurrection_moderation_ask()), a line that opens with no script; and from a post's dots on a page of its own
 * (resurrection_moderation_ask_page()), at every place where players talk.
 */

require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/commentary_security.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/datetime.php';

/** What a row of the list needs, read from the talk (c), its author's account (a) and their clan (l). */
const RESURRECTION_MODERATION_COLUMNS = 'c.commentid,c.section,c.author,c.comment,c.postdate,a.name,a.acctid,a.clanrank,a.race,l.clanshort';

/** The tabs, each by its op: its words, its address and the flag it asks for. */
const RESURRECTION_MODERATION_TABS = ['' => ['Reported', 'moderate.php', SU_EDIT_COMMENTS], 'said' => ['Everything Said', 'moderate.php?op=said', SU_EDIT_COMMENTS],
    'pages' => ["Players' Pages", 'moderate.php?op=pages', SU_EDIT_COMMENTS], 'audit' => ['Record', 'moderate.php?op=audit', SU_AUDIT_MODERATION]];

/** The shape of a place's name in an address, and in the table. */
const RESURRECTION_MODERATION_AREA = '/\A[A-Za-z0-9_-]{1,20}\z/';

/**
 * The places this staff member may moderate, in groups, each group's name with its places' names by their sections: the game's
 * own, the modules' (the moderate hook, of the modules that are on) and the clan halls, whose rows the page gives. Plain text.
 *
 * @param list<array<string, mixed>> $halls
 * @return list<array{0: string, 1: array<array-key, string>}>
 */
function resurrection_moderation_places(array $halls): array {
    $plain = static fn (string $name, string $area): string => ($name = trim((string)full_sanitize($name))) === '' ? $area : $name;
    $game = [];
    foreach (resurrection_comment_places() as $area => $name) $game[$area] = $plain($name, (string)$area);
    $modules = [];
    foreach (modulehook('moderate', []) as $area => $name) {
        if (!isset($game[$area]) && preg_match(RESURRECTION_MODERATION_AREA, (string)$area) === 1) $modules[$area] = $plain((string)$name, (string)$area);
    }
    $clans = [];
    foreach ($halls as $hall) $clans['clan-' . (int)$hall['clanid']] = $plain('<' . $hall['clanshort'] . '> ' . $hall['clanname'], 'clan-' . (int)$hall['clanid']);
    return [[(string)translate_inline('The Game'), $game], [(string)translate_inline('Modules'), $modules], [(string)translate_inline('Clan Halls'), $clans]];
}

/**
 * Whether a place is one of them; '' is every place at once.
 * @param list<array{0: string, 1: array<array-key, string>}> $places
 */
function resurrection_moderation_offers(array $places, string $area): bool {
    foreach ($places as [, $names]) if (isset($names[$area])) return true;
    return $area === '';
}

/**
 * Whether the page shows this staff member what is said in a place: one of those it offers, or one that is among every place's
 * talk, which leaves out the clan halls and the petitions (resurrection_moderation_rows()).
 * @param list<array{0: string, 1: array<array-key, string>}> $places
 */
function resurrection_moderation_shows(array $places, string $section): bool {
    return preg_match('/\A(?:clan|pet)-/i', $section) !== 1 || resurrection_moderation_offers($places, $section);
}

/** The address of a page of a place's talk in Everything Said, 0 the newest: as short as it can be. */
function resurrection_moderation_address(string $area, int $page = 0): string {
    return 'moderate.php?op=said' . ($page > 0 ? '&area=' . $area . '&comscroll=' . $page : ($area === '' ? '' : '&area=' . $area));
}

/** The address of a page of what was reported. */
function resurrection_moderation_reported_address(int $page = 1): string {
    return 'moderate.php' . ($page > 1 ? '?page=' . $page : '');
}

/** A count in words, right for one and many. */
function resurrection_moderation_count(int $count, string $one, string $many): string {
    return $count === 1 ? (string)translate_inline($one) : (string)sprintf_translate($many, number_format($count));
}

/**
 * Names in a sentence: "Farmboy Grub", "Farmboy Grub and Yeoman Rowan".
 * @param list<string> $names
 */
function resurrection_moderation_names(array $names): string {
    return resurrection_moderation_and(array_map(static fn (string $name): string => trim((string)full_sanitize($name)), $names));
}

/**
 * What taking lines down did (resurrection_moderate_comments()), in one line: what is down, who reads why, and then what the ban came to.
 * @param array{deleted: int, gone: int, told: list<string>, banned: list<string>, longer: list<string>, nobrowser: list<string>, nobody: int} $done
 */
function resurrection_moderation_taken(array $done, bool $ban): string {
    $said = [];
    if ($done['deleted'] > 0) {
        $said[] = resurrection_moderation_count($done['deleted'], 'Taken down.', '%s lines are taken down.');
        if ($done['told'] !== []) $said[] = (string)sprintf_translate(count($done['told']) === 1 ? 'A letter tells %s why.' : 'Letters tell %s why.', resurrection_moderation_names($done['told']));
        if ($done['gone'] > 0) $said[] = resurrection_moderation_count($done['gone'], '1 line was gone already.', '%s lines were gone already.');
    } else {
        $said[] = resurrection_moderation_count($done['gone'], 'Nothing was taken down: that line was gone already.', 'Nothing was taken down: those %s lines were gone already.');
        if ($ban && $done['banned'] === [] && $done['longer'] === [] && $done['nobrowser'] === []) $said[] = (string)translate_inline('Nobody was banned.');
    }
    foreach (['banned' => ['%s is banned for 3 days.', '%s are banned for 3 days.'],
        'longer' => ["%s isn't banned again: a ban as long or longer is there already.", "%s aren't banned again: a ban as long or longer is there already."],
        'nobrowser' => ["%s isn't banned: there is no browser on record for them.", "%s aren't banned: there is no browser on record for them."]] as $which => [$one, $many]) {
        if ($done[$which] !== []) $said[] = (string)sprintf_translate(count($done[$which]) === 1 ? $one : $many, resurrection_moderation_names($done[$which]));
    }
    if ($done['nobody'] > 0) $said[] = resurrection_moderation_count($done['nobody'], "1 line was nobody's, so it bans nobody.", "%s lines were nobody's, so they ban nobody.");
    return implode(' ', $said);
}

/**
 * What "Put It Back" did, of a line (resurrection_restore_comment_said()) and of parts of a page (resurrection_page_put_back()), in one line.
 * @param array{result: string, name?: string, told?: bool, waits?: bool, stays?: list<string>} $done
 */
function resurrection_moderation_returned(array $done, bool $page = false): string {
    $said = [];
    if ($done['result'] === 'back') {
        $said[] = (string)translate_inline($page ? 'Back on their page.' : 'Back in its place.');
        if (!empty($done['waits'])) $said[] = (string)translate_inline('It answers a post that is down, so it shows once that is back.');
        if (!empty($done['told'])) $said[] = (string)sprintf_translate('A letter tells %s.', resurrection_moderation_names([(string)($done['name'] ?? '')]));
    } else {
        $said[] = (string)translate_inline('Nothing was put back.');
        $why = ['gone' => "It isn't in the record any more.", 'broken' => "It can't be read, so it can't be put back.", 'taken' => "It can't be put back: another line has its number now.",
            'replies' => "It is a reply to a post that's gone, so it can't be put back.", 'down' => "It was taken down by its author, so it can't be put back.",
            'refused' => 'The PHP error log says why.'][$done['result']] ?? '';
        if ($why !== '') $said[] = (string)translate_inline($why);
    }
    foreach ($done['stays'] ?? [] as $part) $said[] = (string)translate_inline(['motto' => 'They have a new motto since, which stays.', 'words' => 'They have new words since, which stay.', 'links' => 'They have new links since, which stay.'][$part]);
    return implode(' ', $said);
}

/**
 * One page of a place's talk, or of every place's at once but the clan halls' and the petitions', in the order it was said, the
 * newest last. A page past the last is the last. With $from, the number of the newest line on it, the page is the one that begins
 * there: a refused form shows the lines it was made of, whatever was said since.
 *
 * @return array{rows: list<array<string, mixed>>, page: int, older: bool}
 */
function resurrection_moderation_rows(string $area, int $page, ?int $from = null): array {
    $size = RESURRECTION_MODERATION_PAGE_SIZE;
    $upto = $from ?? PHP_INT_MAX;
    $read = static function (int $page) use ($area, $from, $upto, $size): array {
        $offset = $from !== null ? 0 : ($page > intdiv(PHP_INT_MAX, $size) ? PHP_INT_MAX : $page * $size);
        // One more than the page shows, only to know whether an older page has any.
        return $area === ''
            ? db_query('SELECT ' . RESURRECTION_MODERATION_COLUMNS . ' FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts') . ' a ON a.acctid=c.author LEFT JOIN ' . db_prefix('clans')
                . " l ON l.clanid=a.clanid WHERE c.section NOT LIKE 'clan-%' AND c.section NOT LIKE 'pet-%' AND (a.locked=0 OR a.locked IS NULL) AND c.commentid<=? ORDER BY c.commentid DESC LIMIT ?,?", true, [$upto, $offset, $size + 1])
            : db_query('SELECT ' . RESURRECTION_MODERATION_COLUMNS . ' FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts') . ' a ON a.acctid=c.author LEFT JOIN ' . db_prefix('clans')
                . ' l ON l.clanid=a.clanid WHERE c.section=? AND (a.locked=0 OR a.locked IS NULL) AND c.commentid<=? ORDER BY c.commentid DESC LIMIT ?,?', true, [$area, $upto, $offset, $size + 1]);
    };
    $rows = $read($page);
    if ($rows === [] && $page > 0 && $from === null) {
        $count = $area === ''
            ? db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts') . " a ON a.acctid=c.author WHERE c.section NOT LIKE 'clan-%' AND c.section NOT LIKE 'pet-%' AND (a.locked=0 OR a.locked IS NULL)")
            : db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts') . ' a ON a.acctid=c.author WHERE c.section=? AND (a.locked=0 OR a.locked IS NULL)', true, [$area]);
        $page = intdiv(max(0, (int)$count[0]['n'] - 1), $size);
        $rows = $read($page);
    }
    return ['rows' => array_reverse(array_slice($rows, 0, $size)), 'page' => $page, 'older' => count($rows) > $size];
}

/**
 * The portraits of the lines' authors, acctid => the row's picture: one query for all of them (resurrection_account_portraits()).
 * An author without one has the talk's empty frame.
 *
 * @param list<array<string, mixed>> $rows each with acctid (null: no account) and race
 * @return array<int, string>
 */
function resurrection_moderation_pictures(array $rows): array {
    $authors = [];
    foreach ($rows as $row) if ($row['acctid'] !== null) $authors[(int)$row['acctid']] = ['acctid' => (int)$row['acctid'], 'race' => (string)($row['race'] ?? '')];
    return array_map(static fn (string $picture): string => str_starts_with($picture, '<img ') ? "<img class='rz-comment-portrait' " . substr($picture, 5) : RESURRECTION_MODERATION_NO_PICTURE,
        resurrection_account_portraits(array_values($authors)));
}

/** The talk's empty frame, for an author without a portrait (resurrection_comment_row()). */
const RESURRECTION_MODERATION_NO_PICTURE = "<span class='rz-comment-portrait rz-comment-portrait-none' aria-hidden='true'></span>";

/** Whose line a box ticks, and what they said, for a screen reader: "Farmgirl Linnet: sits by the hedge." */
function resurrection_moderation_label(string $name, string $comment): string {
    $name = trim((string)full_sanitize($name));
    // As the row shows them, without their colours and the mark of an emote or a game master's line.
    $words = resurrection_moderation_plain((string)preg_replace('/\A((?:`.)*)(?:::|:|\/me|\/game)/s', '$1', (string)comment_sanitize($comment)));
    return resurrection_comment_attribute(($name === '' ? (string)translate_inline('The game') : $name) . ': ' . $words);
}

/** A row: the line, all of it the label of the box it holds. $line is markup, printed as the talk's own is. */
function resurrection_moderation_row(string $line, string $class, string $box): void {
    rawoutput("<li class='$class rz-mrow'><label for='$box'>");
    output_notl(resurrection_comment_item($line), true);
    rawoutput('</label></li>');
}

/** The choice at the top of both pages, a POST that answers with a 303 to the address it stands for.
 * @param list<array{0: string, 1: string|list<array{0: string, 1: string}>}> $options
 */
function resurrection_moderation_choice(string $action, string $name, string $label, array $options, string $chosen): string {
    return resurrection_staff_find($action, ['post' => true, 'choice' => ['name' => $name, 'label' => $label, 'options' => $options, 'chosen' => $chosen], 'button' => (string)translate_inline('Show')]);
}

/** The tabs this staff member may open, the one that is open marked, and on Reported how many wait. */
function resurrection_moderation_tabs(string $open): string {
    global $session;
    $html = '';
    foreach (RESURRECTION_MODERATION_TABS as $tab => [$words, $link, $flag]) {
        if (((int)$session['user']['superuser'] & $flag) === 0) continue;
        addnav('', $link);
        $waiting = $tab === '' ? resurrection_staff_reported() : 0;
        $html .= '<a class="button" href="' . resurrection_admin_text($link) . '"' . ($tab === $open ? ' aria-current="page"' : '') . '><span>' . resurrection_admin_text((string)translate_inline($words)) . '</span>'
            . ($waiting === 0 ? '' : ' <span class="rz-badge">' . number_format($waiting) . '</span>') . '</a>';
    }
    return '<nav class="rz-boardtabs rz-modtabs" aria-label="' . resurrection_admin_text((string)translate_inline('This page')) . '">' . $html . '</nav>';
}

/**
 * What a press of "Take It Down" sent: whether it is the box's answer ('sent', since a request for the box has no reason), why, whether to ban, the parts of a page, and
 * what it was pressed on.
 *
 * @param array<mixed> $post
 * @return array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}
 * @throws InvalidArgumentException
 */
function resurrection_take_down_asked(array $post): array {
    $parts = $post['part'] ?? [];
    if (!is_array($parts) || array_diff(array_keys($parts), RESURRECTION_PAGE_PARTS) !== []) throw new InvalidArgumentException('Invalid parts.');
    return ['sent' => isset($post['why']), 'why' => \Resurrection\Http\Input::string($post, 'why', (string)translate_inline(RESURRECTION_TAKE_DOWN_WHY)), 'ban' => \Resurrection\Http\Input::boolean($post, 'ban'),
        'parts' => array_map('strval', array_keys($parts)), 'seen' => \Resurrection\Http\Input::string($post, 'seen'), 'wrong' => []];
}

/**
 * What is wrong with a box, under it, and what the box says of it to a screen reader.
 * @return array{0: string, 1: string} its attributes and the line
 */
function resurrection_moderation_wrong(string $id, string $wrong): array {
    return $wrong === '' ? ['', ''] : [" aria-invalid='true' aria-describedby='" . $id . "-wrong'", "<p id='" . $id . "-wrong' class='rz-modwrong'>" . resurrection_admin_text((string)translate_inline($wrong)) . '</p>'];
}

/**
 * The box "Take It Down" opens: of a page the parts to tick, why, with what the player reads in it already, of a line the ban too, where this staff member may ban its author, and its two
 * buttons. What is wrong stands under the box it is about, and what was typed and ticked is kept.
 *
 * @param string $id the beginning of its controls' ids
 * @param array<string, string> $fields what the form hands on
 * @param list<string>|null $parts the parts that are there, or null for a line
 * @param array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}|null $sent what was sent and refused
 */
function resurrection_moderation_ask(string $action, string $id, array $fields, string $cancel, ?array $parts, bool $bans, ?array $sent, string $class = ''): string {
    $t = static fn (string $words): string => resurrection_admin_text((string)translate_inline($words));
    $out = "<form class='rz-modask" . $class . "' method='POST' action=\"" . resurrection_admin_text($action) . '">' . resurrection_csrf_field() . resurrection_post_hidden($fields);
    if ($parts !== null) {
        [$told, $wrong] = resurrection_moderation_wrong($id . '-parts', $sent['wrong']['parts'] ?? '');
        $out .= "<fieldset class='rz-modticks'" . $told . " id='" . $id . "-parts'><legend class='rz-sr'>" . $t('What to take down') . '</legend>';
        foreach (['motto' => 'The motto', 'words' => 'The words', 'links' => 'The links'] as $part => $words) {
            // One that is there alone is what there is to take down.
            if (in_array($part, $parts, true)) $out .= "<label class='rz-modtick'><input type='checkbox' name='part[" . $part . "]' value='1'" . (($sent === null || !$sent['sent'] ? count($parts) === 1 : in_array($part, $sent['parts'], true)) ? ' checked' : '') . '>' . $t($words) . '</label>';
        }
        $out .= '</fieldset>' . $wrong;
    }
    [$told, $wrong] = resurrection_moderation_wrong($id . '-why', $sent['wrong']['why'] ?? '');
    $out .= "<label for='" . $id . "-why'>" . $t('Why? The player reads this.') . "</label><input class='input' type='text' id='" . $id . "-why' name='why' maxlength='" . RESURRECTION_TAKE_DOWN_LETTERS . "' autocomplete='off' value=\""
        . resurrection_admin_text(\Resurrection\Security\MailContent::readable($sent['why'] ?? (string)translate_inline(RESURRECTION_TAKE_DOWN_WHY))) . '"' . $told . '>' . $wrong;
    if ($bans) $out .= "<label class='rz-modtick'><input type='checkbox' name='ban' value='1'" . (empty($sent['ban']) ? '' : ' checked') . '>' . $t('Ban them for 3 days too') . '</label>';
    return $out . "<div class='rz-modacts'><button type='submit' class='" . resurrection_button_class(true) . "'" . resurrection_button_once() . '>' . $t('Take It Down') . '</button>'
        . '<a class="button" href="' . resurrection_admin_text($cancel) . '" data-rz-shut>' . $t('Cancel') . '</a></div></form>';
}

/**
 * Who reported something and why, the oldest first.
 * @param list<array{name: ?string, reason: string, was: ?string}> $why resurrection_reported_why()'s
 */
function resurrection_moderation_why(array $why): string {
    if ($why === []) return '';
    $out = '';
    foreach ($why as $report) {
        // Of what is this staff member's own it says why, and not by whom.
        $name = $report['name'] ?? (string)translate_inline('A player');
        $out .= '<li><b>' . resurrection_admin_text($name) . '</b> ' . ($report['reason'] === '' ? resurrection_admin_text((string)translate_inline('gave no reason.')) : '"' . resurrection_admin_text($report['reason']) . '"') . '</li>';
    }
    return "<ul class='rz-modwhy'>" . $out . '</ul>';
}

/**
 * A line of the talk with its author and, of a reply, the post it answers, as the rows here need it; null for one that isn't there.
 * @return array<string, mixed>|null
 */
function resurrection_moderation_line(int $id): ?array {
    return resurrection_moderation_lines([$id])[$id] ?? null;
}

/**
 * @param list<int> $ids
 * @return array<int, array<string, mixed>> by their numbers
 */
function resurrection_moderation_lines(array $ids): array {
    if ($ids === []) return [];
    return array_column(db_query('SELECT ' . RESURRECTION_MODERATION_COLUMNS . ',c.parent,o.comment AS answers,o.author AS answered,b.name AS answeredname FROM ' . db_prefix('commentary') . ' c LEFT JOIN ' . db_prefix('accounts') . ' a ON a.acctid=c.author LEFT JOIN ' . db_prefix('clans')
        . ' l ON l.clanid=a.clanid LEFT JOIN ' . db_prefix('commentary') . ' o ON o.commentid=c.parent LEFT JOIN ' . db_prefix('accounts') . ' b ON b.acctid=o.author WHERE c.commentid IN (' . resurrection_posts_marks($ids) . ')', true, $ids), null, 'commentid');
}

/** A name on a row, as plain text: an author's who is gone, or the game's. */
function resurrection_moderation_named(mixed $name, int $author = 1): string {
    $name = trim((string)full_sanitize((string)$name));
    return $name !== '' ? $name : (string)translate_inline($author === 0 ? 'The game' : 'Unknown');
}

/**
 * What a reply answers, in a line under it: 'A reply to Farmboy Oswin: "..."'; '' for a post.
 * @param array<string, mixed> $line
 */
function resurrection_moderation_answers(array $line): string {
    if ((int)$line['parent'] === 0 || $line['answers'] === null) return '';
    return "<p class='rz-modunder'>" . resurrection_admin_text((string)sprintf_translate('A reply to %s: "%s"', resurrection_moderation_named($line['answeredname'], (int)$line['answered']), resurrection_moderation_plain_line((string)$line['answers']))) . '</p>';
}

/**
 * One row of Moderation's lists, a player's picture beside their name and what it is about, with what can be done under it.
 * @param array{id?: string, picture: string, name: string, after: string, body: string, acts?: string, class?: string} $row 'name' plain text; the rest markup
 */
function resurrection_moderation_item(array $row): string {
    return '<li' . (isset($row['id']) ? " id='" . $row['id'] . "'" : '') . '>' . $row['picture'] . "<div class='rz-modbody'><div class='rz-modhead'><b>" . resurrection_admin_text($row['name']) . '</b> ' . $row['after'] . '</div>' . $row['body']
        . (($row['acts'] ?? '') === '' ? '' : "<div class='rz-modacts'>" . $row['acts'] . '</div>') . '</div></li>';
}

/** @param list<string> $rows */
function resurrection_moderation_items(array $rows): string {
    return $rows === [] ? '' : "<ul class='rz-modrows'>" . implode('', $rows) . '</ul>';
}

/**
 * The words of a line with what stands after its author's name: their clan, the place's verb, how long ago and where.
 * @param array<string, mixed> $line
 * @return array{after: string, words: string, ban: string}
 */
function resurrection_moderation_said(array $line, string $place, bool $when = true): array {
    $parts = resurrection_comment_parts(['name' => $line['name'] ?? ''] + $line, false, ['picture' => '', 'place' => $place]);
    // The name is the row's own, and the head line begins with it where there is one.
    $head = array_slice($parts['head'], (string)($line['name'] ?? '') === '' || $parts['game'] ? 0 : 1);
    if (!$when) $head = [...array_slice($head, 0, count($head) - count($parts['meta'])), "<span class='rz-comment-section'>" . resurrection_comment_attribute($place) . '</span>'];
    return ['after' => implode(' ', $head), 'words' => "<p class='rz-modsaid" . (str_contains($parts['text'], 'rz-comment-action') ? ' rz-comment-action' : '') . "'>" . $parts['words'] . '</p>', 'ban' => trim((string)full_sanitize((string)$parts['ban']))];
}

/**
 * The parts of a player's page, each by its name, a part with nothing in it left out.
 * @param array<string, string|list<string>> $parts
 */
function resurrection_moderation_parts(array $parts): string {
    $out = '';
    foreach (['motto' => 'Motto', 'words' => 'Words', 'links' => 'Links'] as $part => $name) {
        if (isset($parts[$part])) $out .= '<div><dt>' . resurrection_admin_text((string)translate_inline($name)) . '</dt><dd>' . resurrection_admin_text(resurrection_page_part_text($part, $parts[$part])) . '</dd></div>';
    }
    return $out === '' ? '' : "<dl class='rz-modpage'>" . $out . '</dl>';
}

/** The dots of a row: what else there is to do about its player, each a link; '' for the game's own line and for somebody who is gone. */
function resurrection_moderation_dots(int $player, string $name, string $ban): string {
    global $session;
    if ($player === 0) return '';
    $links = [[(string)translate_inline('Their Page'), resurrection_page_address($player)]];
    if (((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0) {
        array_push($links, [(string)translate_inline('Their Account'), 'user.php?op=edit&userid=' . $player], [(string)translate_inline('Ban'), 'user.php?op=setupban&userid=' . $player . '&reason=' . rawurlencode($ban)]);
    }
    $out = '';
    foreach ($links as $n => [$words, $link]) {
        // A player's page is a paper, which no page has to allow.
        if ($n > 0) addnav('', $link);
        $out .= '<li><a href="' . resurrection_admin_text($link) . '">' . resurrection_admin_text($words) . '</a></li>';
    }
    return "<details class='rz-post-more rz-moddots'><summary class='button' aria-label=\"" . resurrection_admin_text((string)translate_inline('More') . ': ' . $name) . '">' . resurrection_post_icon('dots') . "</summary><ul class='rz-post-menu'>" . $out . '</ul></details>';
}

/**
 * Where "Cancel" in a row leads without a script: the page again, at that row. It has the counter that the menu's links have, for an address that is the page's own but for a # loads
 * nothing, and the box would stay open. It is allowed here, as it is made: the menu allows its own entries' addresses alone, each with the second it was made in.
 */
function resurrection_moderation_at(string $address, string $id): string {
    $link = $address . (str_contains($address, '?') ? '&' : '?') . resurrection_link_counter();
    addnav('', $link);
    return $link . '#' . $id;
}

/** "Take It Down", which opens on its box, with no script. $ask is resurrection_moderation_ask()'s. */
function resurrection_moderation_opens(string $name, string $ask, bool $open): string {
    $words = (string)translate_inline('Take It Down');
    return "<details class='rz-modopen'" . ($open ? ' open' : '') . "><summary class='button' aria-label=\"" . resurrection_admin_text($words . ': ' . $name) . '">' . resurrection_admin_text($words) . '</summary>' . $ask . '</details>';
}

/**
 * The reason Add a Ban is filled in with for what somebody put on their page: who, and what it says, as long as the box takes.
 * @param array<string, string|list<string>> $parts
 */
function resurrection_moderation_page_ban(string $name, array $parts): string {
    $said = [];
    foreach ($parts as $part => $text) $said[] = '"' . resurrection_page_part_text($part, $text) . '"';
    return mb_strcut((string)sprintf_translate("On %s's page: %s", $name, implode(', ', $said)), 0, 255, 'UTF-8');
}

/**
 * The row of a player's page, on Reported and on Players' Pages: what stands there, and under "Take It Down" the parts of it to tick.
 *
 * @param array<string, mixed> $account acctid, name, clanrank and clanshort
 * @param array{motto: string, words: string, links: list<string>} $stands
 * @param array{tab: string, page: int, picture: string, after: string, under: string, acts: string, sent: array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}|null} $row 'after' stands after
 *        the name, 'under' under what is there, and 'acts' beside "Take It Down", each markup
 */
function resurrection_moderation_page_row(array $account, array $stands, array $row): string {
    $player = (int)$account['acctid'];
    $name = resurrection_moderation_named($account['name']);
    $parts = resurrection_page_parts($stands);
    $id = 'rz-page-' . $player;
    $back = $row['tab'] === 'pages' ? 'moderate.php?op=pages' : resurrection_moderation_reported_address($row['page']);
    $take = $parts === [] ? '' : resurrection_moderation_opens($name, resurrection_moderation_ask('moderate.php?op=takedown', $id, ['what' => 'page:' . $player, 'seen' => resurrection_page_seen($stands), 'tab' => $row['tab'], 'page' => (string)$row['page']],
        resurrection_moderation_at($back, $id), array_keys($parts), false, $row['sent']), $row['sent'] !== null);
    $clan = resurrection_comment_clan((int)$account['clanrank'], (string)$account['clanshort']);
    return resurrection_moderation_item(['id' => $id, 'picture' => $row['picture'], 'name' => $name, 'after' => ($clan === '' ? '' : $clan . ' ') . $row['after'],
        'body' => ($parts === [] ? "<p class='rz-modunder'>" . resurrection_admin_text((string)translate_inline('There is nothing on it now.')) . '</p>' : resurrection_moderation_parts($parts)) . $row['under'],
        'acts' => $take . $row['acts'] . resurrection_moderation_dots($player, $name, resurrection_moderation_page_ban($name, $parts))]);
}

/**
 * Reported: what waits for this staff member, 25 to a page, and under it the modules' own pages.
 *
 * @param array{what: string, sent: array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}}|null $refused a "Take It Down" that was refused, with what it was about ("line:12", "page:3")
 */
function resurrection_moderation_reported(int $page, ?array $refused = null): void {
    global $session;
    resurrection_posts_prepare();
    ['page' => $page, 'pages' => $pages, 'items' => $items] = resurrection_reported_list($page);
    if ($refused !== null) {
        [$kind, $id] = explode(':', $refused['what']);
        // It stands on this page whatever came before it meanwhile.
        if (!in_array(['kind' => $kind, 'id' => (int)$id], $items, true)) array_unshift($items, ['kind' => $kind, 'id' => (int)$id]);
    }
    $ids = static fn (string $kind): array => array_values(array_map(static fn (array $item): int => $item['id'], array_filter($items, static fn (array $item): bool => $item['kind'] === $kind)));
    $lines = resurrection_moderation_lines($ids('line'));
    $players = $ids('page');
    $accounts = $players === [] ? [] : array_column(db_query('SELECT a.acctid,a.name,a.race,a.clanrank,l.clanshort FROM ' . db_prefix('accounts') . ' a LEFT JOIN ' . db_prefix('clans') . ' l ON l.clanid=a.clanid WHERE a.acctid IN (' . resurrection_posts_marks($players) . ')', true, $players), null, 'acctid');
    $stands = resurrection_pages_stand($players);
    $why = ['line' => resurrection_reported_why('line', array_map(static fn (array $line): int => (int)$line['author'], $lines)), 'page' => resurrection_reported_why('page', array_map(static fn (array $account): int => (int)$account['acctid'], $accounts))];
    $pictures = resurrection_moderation_portraits([...array_values($lines), ...array_values($accounts)]);
    $bans = ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0;
    $keep = static fn (string $what, string $name): string => resurrection_staff_press((string)translate_inline('Keep It'), 'moderate.php?op=keep', resurrection_csrf_field() . resurrection_post_hidden(['what' => $what, 'page' => (string)$page]), $name, '', false, true);
    $rows = [];
    foreach ($items as ['kind' => $kind, 'id' => $id]) {
        $sent = $refused !== null && $refused['what'] === $kind . ':' . $id ? $refused['sent'] : null;
        if ($kind === 'page') {
            if (!isset($accounts[$id])) continue;
            $under = '';
            foreach (resurrection_page_was($stands[$id], $why['page'][$id] ?? []) as [$part, $text]) $under .= "<p class='rz-modunder'>" . resurrection_admin_text(resurrection_moderation_was($part, $text)) . '</p>';
            $rows[] = resurrection_moderation_page_row($accounts[$id], $stands[$id], ['tab' => '', 'page' => $page, 'picture' => $pictures[$id] ?? '', 'after' => resurrection_admin_text((string)translate_inline('their page')),
                'under' => $under . resurrection_moderation_why($why['page'][$id] ?? []), 'acts' => $keep('page:' . $id, resurrection_moderation_named($accounts[$id]['name'])), 'sent' => $sent]);
            continue;
        }
        if (!isset($lines[$id])) continue;
        $line = $lines[$id];
        $author = $line['acctid'] === null ? 0 : (int)$line['acctid'];
        $name = resurrection_moderation_named($line['name'], (int)$line['author']);
        $said = resurrection_moderation_said($line, resurrection_moderation_place((string)$line['section']));
        $ask = resurrection_moderation_ask('moderate.php?op=takedown', 'rz-line-' . $id, ['what' => 'line:' . $id, 'tab' => '', 'page' => (string)$page], resurrection_moderation_at(resurrection_moderation_reported_address($page), 'rz-line-' . $id), null,
            $bans && $author !== 0 && $author !== (int)$session['user']['acctid'], $sent);
        $rows[] = resurrection_moderation_item(['id' => 'rz-line-' . $id, 'picture' => $pictures[$author] ?? RESURRECTION_MODERATION_NO_PICTURE, 'name' => $name, 'after' => $said['after'],
            'body' => $said['words'] . resurrection_moderation_answers($line) . resurrection_moderation_why($why['line'][$id] ?? []),
            'acts' => resurrection_moderation_opens($name, $ask, $sent !== null) . $keep('line:' . $id, $name) . resurrection_moderation_dots($author, $name, $said['ban'])]);
    }
    if ($rows !== []) {
        addnav('', 'moderate.php?op=takedown');
        addnav('', resurrection_moderation_reported_address($page));
    }
    rawoutput(resurrection_moderation_refused($refused) . ($rows === [] ? resurrection_staff_note((string)translate_inline('Nothing reported.')) : resurrection_moderation_items($rows))
        . resurrection_admin_pager($page, $pages, 'resurrection_moderation_reported_address', (string)translate_inline('Pages of what was reported')));
    // Maintenance task 41: each module's own staff page (the moderatepages hook), as Staff Home has it.
    rawoutput(resurrection_staff_rows(array_map(static fn (array $own): string => resurrection_staff_row(['name' => (string)full_sanitize($own['name']),
        'line' => (string)($own['open'] > 0 ? translate_inline('Reported by players.') : translate_inline('Nothing reported.')), 'number' => $own['open'],
        'said' => resurrection_moderation_count($own['open'], '1 waiting', '%s waiting'), 'act' => [(string)translate_inline('Open'), $own['link']]]), resurrection_moderate_pages())));
}

/**
 * Why nothing was taken down, at the top of the page, with the way to each box it is about.
 * @param array{what: string, sent: array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}}|null $refused
 */
function resurrection_moderation_refused(?array $refused): string {
    if ($refused === null) return '';
    $id = 'rz-' . str_replace(':', '-', $refused['what']);
    $boxes = ['parts' => [(string)translate_inline('What to take down'), $id . '-parts'], 'why' => [(string)translate_inline('Why'), $id . '-why']];
    return resurrection_staff_refused((string)translate_inline('Nothing was taken down. Look at:'), array_values(array_intersect_key($boxes, $refused['sent']['wrong'])));
}

/** What a part of a page was when it was reported, in a sentence. */
function resurrection_moderation_was(string $part, string $text): string {
    return $text === '' ? (string)translate_inline(['motto' => 'When it was reported there was no motto.', 'words' => 'When it was reported there were no words.', 'links' => 'When it was reported there were no links.'][$part])
        : (string)sprintf_translate(['motto' => 'When it was reported the motto said: "%s"', 'words' => 'When it was reported the words said: "%s"', 'links' => 'When it was reported the links were: "%s"'][$part], $text);
}

/**
 * The portraits of these players, acctid => the picture as markup, with one query for all of them.
 * @param list<array<string, mixed>> $rows each with acctid (null: no account) and race
 * @return array<int, string>
 */
function resurrection_moderation_portraits(array $rows): array {
    $players = [];
    foreach ($rows as $row) if ($row['acctid'] !== null) $players[(int)$row['acctid']] = ['acctid' => (int)$row['acctid'], 'race' => (string)($row['race'] ?? '')];
    return resurrection_account_portraits(array_values($players));
}

/**
 * The page "Take It Down" opens from a post's dots, as "Report This" does: the line, who reported it, if anybody did, the box, and the way back to where it was pressed. Who reported
 * it is a part of the page that isn't kept.
 *
 * @param array<string, mixed> $line resurrection_moderation_line()'s
 * @param array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>} $ask
 * @param array<string, string> $fields
 */
function resurrection_moderation_ask_page(array $line, array $ask, array $fields): void {
    global $session;
    $id = (int)$line['commentid'];
    $author = $line['acctid'] === null ? 0 : (int)$line['acctid'];
    $to = resurrection_talk_posts_to();
    $back = resurrection_talk_way(resurrection_talk_page_asked());
    addnav('', $to);
    addnav('', $back);
    $said = resurrection_moderation_said($line, resurrection_moderation_place((string)$line['section']));
    output_notl('`0');
    rawoutput("<blockquote class='rz-reported rz-modline'><div class='rz-modhead'><b>" . resurrection_admin_text(resurrection_moderation_named($line['name'], (int)$line['author'])) . '</b> ' . $said['after'] . '</div>' . $said['words'] . resurrection_moderation_answers($line) . '</blockquote>');
    $why = resurrection_moderation_why(resurrection_reported_why('line', [$id => (int)$line['author']])[$id] ?? []);
    if ($why !== '') resurrection_private_output($why, true);
    rawoutput(resurrection_moderation_ask($to, 'rz-line-' . $id, ['removecomment' => (string)$id] + $fields, $back, null,
        ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0 && $author !== 0 && $author !== (int)$session['user']['acctid'], $ask, ' rz-modask-page'));
}

/**
 * Everything Said under the tabs: "Where", the talk with what can be done to it, and "Say Something as Staff".
 *
 * $refused is a press that was refused for its reason: which lines were 'ticked', the newest of its page ('from'),
 * the reason as it was typed ('why') and what is 'wrong' with it.
 *
 * @param list<array{0: string, 1: array<array-key, string>}> $places
 * @param array{ticked: list<int>, from: int|null, why: string, wrong: string}|null $refused
 */
function resurrection_moderation_everything(array $places, string $area, int $page, ?array $refused = null): void {
    if ($refused !== null) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was taken down and nobody was banned. Look at:'), [[(string)translate_inline('Why'), 'rz-why']]));
    $options = [['', (string)translate_inline('Every Place')]];
    foreach ($places as [$group, $names]) {
        if ($names !== []) $options[] = [$group, array_map(static fn (int|string $key): array => [(string)$key, $names[$key]], array_keys($names))];
    }
    rawoutput(resurrection_moderation_choice('moderate.php?op=said', 'area', (string)translate_inline('Where'), $options, $area));
    // Whether a module closes this talk is asked twice, as commentdisplay() and viewcommentary() ask it.
    $args = modulehook('blockcommentarea', ['section' => $area === '' ? '__all__' : $area]);
    if (($args['block'] ?? '') !== 'yes') resurrection_moderation_talk($area, $page, $refused);
    rawoutput(resurrection_staff_heading((string)translate_inline('Say Something as Staff')) . resurrection_label_for('inputinsertcommentary', 'Comment'));
    talkform($area === '' ? 'X' : $area, 'says');
    if ($area === '') rawoutput(resurrection_staff_note((string)translate_inline("The clan halls' talk isn't in this list: each hall is under Where, for the staff who moderate it. A petition's talk is on the petition.")));
}

/**
 * The talk, a form: its rows, the bar with the box that asks why, "Take Down" and "Take Down and Ban", and the pages.
 * @param array{ticked: list<int>, from: int|null, why: string, wrong: string}|null $refused
 */
function resurrection_moderation_talk(string $area, int $page, ?array $refused): void {
    global $session;
    $section = $area === '' ? '__all__' : $area;
    $args = modulehook('blockcommentarea', ['section' => $section]);
    if (($args['block'] ?? '') === 'yes') return;
    resurrection_posts_prepare();
    tlschema('commentary');
    ['rows' => $rows, 'page' => $page, 'older' => $older] = resurrection_moderation_rows($area, $page, $refused['from'] ?? null);
    $bans = ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0;
    if ($rows === []) {
        rawoutput(resurrection_staff_note((string)translate_inline('Nobody has said anything here.')));
    } else {
        $names = $area === '' ? commentarylocs() : [];
        $pictures = resurrection_moderation_pictures($rows);
        $url = 'moderate.php?op=commentdelete&area=' . $area . '&comscroll=' . $page;
        addnav('', $url);
        rawoutput('<form method="POST" action="' . resurrection_admin_text($url) . '">' . resurrection_csrf_field() . '<input type="hidden" name="from" value="' . (int)$rows[count($rows) - 1]['commentid'] . '">');
        // One list for every place on the page: what a module opens for each of them stands round it, and closes after it.
        $sections = array_fill_keys(array_map(static fn (array $row): string => (string)$row['section'], $rows), true);
        ksort($sections);
        foreach (array_keys($sections) as $key) modulehook('collapse{', ['name' => 'com-' . $key]);
        output_notl('`0');
        rawoutput("<ul class='rz-comments rz-mrows'>");
        $since = resurrection_comment_since($rows);
        foreach ($rows as $place => $row) {
            if ($place === $since) rawoutput("<li class='rz-comment-since'><span>" . resurrection_comment_attribute((string)translate_inline('New since you were here')) . '</span></li>');
            $id = (int)$row['commentid'];
            $item = resurrection_comment_row($row, true, ['picture' => $pictures[(int)$row['acctid']] ?? RESURRECTION_MODERATION_NO_PICTURE,
                'place' => $area === '' ? (string)full_sanitize(resurrection_comment_section_name((string)$row['section'], $names)) : '']);
            $controls = "<input type='checkbox' name='comment[$id]' id='comment-$id' value='1' aria-label='" . resurrection_moderation_label((string)$row['name'], (string)$row['comment']) . "'"
                . (in_array($id, $refused['ticked'] ?? [], true) ? ' checked' : '') . '>';
            // The game's own line is nobody's, so there is nobody to ban (maintenance task 77; until then "Ban" led to an empty form).
            if ($bans && (int)$row['author'] !== 0) {
                // The reason is the line as plain text, its colour codes taken out (maintenance task 15).
                $ban = 'user.php?op=setupban&userid=' . (int)$row['author'] . '&reason=' . rawurlencode(trim((string)full_sanitize((string)$item['ban'])));
                addnav('', $ban);
                $label = (string)translate_inline('Ban');
                $who = trim((string)full_sanitize((string)$row['name']));
                $controls .= " <a class='rz-comment-ban' href='" . resurrection_comment_attribute($ban) . "'" . ($who === '' ? '' : " aria-label='" . resurrection_comment_attribute($label . ': ' . $who) . "'") . '>' . resurrection_comment_attribute($label) . '</a>';
            }
            $args = modulehook('viewcommentary', ['commentline' => $item['html'] . "<span class='rz-comment-mod'>" . $controls . '</span>']);
            resurrection_moderation_row((string)$args['commentline'], $item['class'], 'comment-' . $id);
        }
        rawoutput('</ul>');
        foreach ($sections as $unused) modulehook('}collapse');
        [$told, $wrong] = resurrection_moderation_wrong('rz-why', $refused['wrong'] ?? '');
        // In the bar, so that nobody sends a letter whose words they never saw: the stylesheet shows it while a line is ticked, and where something is wrong with it.
        $asks = "<div class='rz-field rz-mreason'><label for='rz-why'>" . resurrection_admin_text((string)translate_inline('Why? The player reads this.')) . '</label>'
            . "<input type='text' name='why' id='rz-why' maxlength='" . RESURRECTION_TAKE_DOWN_LETTERS . "' autocomplete='off' value=\"" . resurrection_admin_text($refused['why'] ?? (string)translate_inline(RESURRECTION_TAKE_DOWN_WHY)) . '"' . $told . '>' . $wrong . '</div>';
        rawoutput(resurrection_staff_save((string)translate_inline('Take Down'), (string)translate_inline('Take Down %s'), $bans ? [(string)translate_inline('Take Down and Ban'), 'delnban'] : null, null, '', $asks) . '</form>');
    }
    modulehook('insertcomment', ['section' => $section]);
    $pager = [];
    foreach ([[$older, 'Older', $page + 1], [$page > 0, 'Newer', $page - 1]] as [$there, $label, $to]) {
        if (!$there) continue;
        $link = resurrection_moderation_address($area, $to);
        addnav('', $link);
        $pager[] = [(string)translate_inline($label), $link];
    }
    if ($pager !== []) rawoutput(resurrection_comment_pager($pager));
    tlschema();
}

/**
 * What the record's "Show" offers: the last 75, each moderator's own, and each module's own record (the moderatepages hook). A
 * choice's value is the address it leads to.
 *
 * @param list<array<string, mixed>> $moderators acctid and name
 * @return list<array{0: string, 1: string|list<array{0: string, 1: string}>}>
 */
function resurrection_moderation_records(array $moderators): array {
    $options = [['moderate.php?op=audit', (string)translate_inline('Everything, Last 75')]];
    $by = array_map(static fn (array $row): array => ['moderate.php?op=audit&moderator=' . (int)$row['acctid'], trim((string)full_sanitize((string)$row['name']))], $moderators);
    if ($by !== []) $options[] = [(string)translate_inline('By Moderator'), $by];
    $own = [];
    foreach (resurrection_moderate_pages() as $page) if ($page['audit'] !== '') $own[] = [$page['audit'], (string)full_sanitize($page['name'])];
    if ($own !== []) $options[] = [(string)translate_inline('Modules'), $own];
    return $options;
}

/**
 * Whether an address is one of the choices.
 * @param list<array{0: string, 1: string|list<array{0: string, 1: string}>}> $options
 */
function resurrection_moderation_chooses(array $options, string $address): bool {
    foreach ($options as [$value, $words]) {
        if (is_array($words) ? in_array($address, array_column($words, 0), true) : $value === $address) return true;
    }
    return false;
}

/** So many entries of the record are shown. */
const RESURRECTION_MODERATION_RECORD = 75;

/**
 * Who took something down that the record still has, by their names: not an author who took down their own line while it was reported.
 * @return list<array<string, mixed>>
 */
function resurrection_moderation_moderators(): array {
    return array_values(db_query('SELECT a.acctid, a.name FROM (SELECT moderator FROM ' . db_prefix('moderatedcomments') . ' WHERE byauthor=0 UNION SELECT moderator FROM ' . db_prefix('moderatedpages') . ') AS d JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=d.moderator ORDER BY a.name'));
}

/**
 * The record, lines and parts of pages in one list, the newest first, at most 75, or one moderator's own.
 * @return list<array<string, mixed>> each with its 'kind', 'line' or 'page'
 */
function resurrection_moderation_entries(int $moderator): array {
    $read = static function (string $kind, string $columns, string $from) use ($moderator): array {
        $own = $moderator === 0 ? '' : ' WHERE d.moderator=?' . ($kind === 'line' ? ' AND d.byauthor=0' : '');
        return array_map(static fn (array $row): array => ['kind' => $kind] + $row, array_values(db_query('SELECT d.modid,d.moderator,d.moddate,d.reason,m.name AS moderatorname,' . $columns . ' FROM ' . $from . ' LEFT JOIN ' . db_prefix('accounts') . ' AS m ON m.acctid=d.moderator'
            . $own . ' ORDER BY d.moddate DESC, d.modid DESC LIMIT ' . RESURRECTION_MODERATION_RECORD, true, $moderator === 0 ? [] : [$moderator])));
    };
    $entries = [...$read('line', 'd.comment,d.byauthor,d.banned', db_prefix('moderatedcomments') . ' AS d'),
        ...$read('page', 'd.acctid,d.parts,a.name,a.race,a.clanrank,l.clanshort', db_prefix('moderatedpages') . ' AS d JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=d.acctid LEFT JOIN ' . db_prefix('clans') . ' AS l ON l.clanid=a.clanid')];
    usort($entries, static fn (array $one, array $other): int => strcmp((string)$other['moddate'], (string)$one['moddate']) ?: strcmp($one['kind'], $other['kind']) ?: (int)$other['modid'] <=> (int)$one['modid']);
    return array_slice($entries, 0, RESURRECTION_MODERATION_RECORD);
}

/**
 * Who took it down and when, and why: 'Taken down by Farmboy Keeper, 2h ago, and banned for 3 days. "..."'. One from before maintenance task 99 has no reason. How long ago it was
 * stands in its own element, with the exact time.
 * @param array<string, mixed> $entry
 */
function resurrection_moderation_by(array $entry): string {
    $when = (int)strtotime((string)$entry['moddate']);
    $ago = resurrection_ago($when, null, $words);
    $now = $ago === $words['now'];
    $own = !empty($entry['byauthor']);
    $banned = !empty($entry['banned']);
    $who = $entry['moderatorname'] === null ? (string)translate_inline('a deleted character') : trim((string)full_sanitize((string)$entry['moderatorname']));
    $said = (string)match (true) {
        $own => sprintf_translate($now ? "Its author took it down %s, while it was reported. It can't be put back." : "Its author took it down %s ago, while it was reported. It can't be put back.", "\x01"),
        $banned => sprintf_translate($now ? 'Taken down by %s %s, and banned for 3 days.' : 'Taken down by %s, %s ago, and banned for 3 days.', str_replace("\x01", '', $who), "\x01"),
        default => sprintf_translate($now ? 'Taken down by %s %s.' : 'Taken down by %s, %s ago.', str_replace("\x01", '', $who), "\x01"),
    };
    $time = "<time datetime='" . date('c', $when) . "' title='" . resurrection_comment_attribute((string)$entry['moddate']) . "'>" . resurrection_comment_attribute($ago) . '</time>';
    return "<p class='rz-modunder'>" . str_replace("\x01", $time, resurrection_comment_attribute($said)) . ($own || (string)$entry['reason'] === '' ? '' : ' "' . resurrection_comment_attribute((string)$entry['reason']) . '"') . '</p>';
}

/**
 * The record under the tabs: "Show", and a row for everything that was taken down, with who did it, when and why, and its own "Put It Back". One that can't be read says so and has
 * none, and neither has a line its author took down.
 *
 * @param list<array{0: string, 1: string|list<array{0: string, 1: string}>}> $options
 * @param list<array<string, mixed>> $entries resurrection_moderation_entries()'s
 */
function resurrection_moderation_record(array $options, string $chosen, array $entries, int $moderator): void {
    rawoutput(resurrection_moderation_choice('moderate.php?op=audit', 'show', (string)translate_inline('Show'), $options, $chosen));
    if ($entries === []) {
        rawoutput(resurrection_staff_note((string)translate_inline('Nothing that was taken down is kept.')));
        return;
    }
    resurrection_posts_prepare();
    $authors = [];
    foreach ($entries as $place => $entry) {
        if ($entry['kind'] !== 'line') continue;
        // A line that fails its schema is listed without its words and cannot be put back.
        try { $entries[$place]['line'] = \Resurrection\Security\CommentSnapshot::read($entry['comment']); }
        catch (DomainException) { $entries[$place]['line'] = null; }
        if ($entries[$place]['line'] !== null) $authors[(int)$entries[$place]['line']['author']] = true;
    }
    unset($authors[0]);
    $pictures = resurrection_moderation_portraits([...($authors === [] ? [] : array_values(db_query('SELECT acctid,race FROM ' . db_prefix('accounts') . ' WHERE acctid IN (' . resurrection_posts_marks(array_keys($authors)) . ')', true, array_keys($authors)))),
        ...array_values(array_filter($entries, static fn (array $entry): bool => $entry['kind'] === 'page'))]);
    $url = 'moderate.php?op=audit&subop=undelete' . ($moderator > 0 ? '&moderator=' . $moderator : '');
    $back = static fn (string $what, string $name): string => resurrection_staff_press((string)translate_inline('Put It Back'), $url, resurrection_csrf_field() . resurrection_post_hidden(['what' => $what]), $name, '', false, true);
    $broken = static fn (array $entry): string => resurrection_moderation_item(['picture' => RESURRECTION_MODERATION_NO_PICTURE, 'name' => (string)translate_inline('Something'), 'after' => '',
        'body' => "<p class='rz-modsaid'>" . resurrection_admin_text((string)translate_inline("This can't be read, so it can't be put back.")) . '</p>' . resurrection_moderation_by($entry)]);
    $rows = [];
    foreach ($entries as $entry) {
        $id = (int)$entry['modid'];
        if ($entry['kind'] === 'page') {
            $parts = resurrection_page_parts_read((string)$entry['parts']);
            if ($parts === null || $parts === []) { $rows[] = $broken($entry); continue; }
            $name = resurrection_moderation_named($entry['name']);
            $clan = resurrection_comment_clan((int)$entry['clanrank'], (string)$entry['clanshort']);
            $rows[] = resurrection_moderation_item(['picture' => $pictures[(int)$entry['acctid']] ?? '', 'name' => $name, 'after' => ($clan === '' ? '' : $clan . ' ') . resurrection_admin_text((string)sprintf_translate('%s on their page',
                resurrection_moderation_and(array_values(array_intersect_key(resurrection_page_part_names(), $parts))))), 'body' => resurrection_moderation_parts($parts) . resurrection_moderation_by($entry), 'acts' => $back('page:' . $id, $name)]);
            continue;
        }
        $line = $entry['line'];
        if ($line === null) { $rows[] = $broken($entry); continue; }
        $author = (int)$line['author'];
        $name = resurrection_moderation_named($author === 0 ? '' : ($line['name'] ?? ''), $author);
        // The game's own line has no name, as in the talk; the record keeps "System" for it.
        $said = resurrection_moderation_said(['commentid' => (int)$line['commentid'], 'section' => (string)$line['section'], 'author' => $author, 'comment' => (string)$line['comment'], 'postdate' => (string)$line['postdate'],
            'name' => $author === 0 ? '' : (string)($line['name'] ?? ''), 'acctid' => $author, 'clanrank' => (int)($line['clanrank'] ?? 0), 'clanshort' => (string)($line['clanshort'] ?? ''), 'race' => ''], resurrection_moderation_place((string)$line['section']), false);
        $rows[] = resurrection_moderation_item(['picture' => $pictures[$author] ?? RESURRECTION_MODERATION_NO_PICTURE, 'name' => $name, 'after' => $said['after'], 'body' => $said['words'] . resurrection_moderation_by($entry),
            'acts' => empty($entry['byauthor']) ? $back('line:' . $id, $name) : '']);
    }
    rawoutput(resurrection_moderation_items($rows));
}

/**
 * Players' Pages under the tabs: what players put on their own page, a row a player, the newest first, and under it whom staff stopped from writing there.
 *
 * @param array{what: string, sent: array{sent: bool, why: string, ban: bool, parts: list<string>, seen: string, wrong: array<string, string>}}|null $refused
 */
function resurrection_moderation_pages(?array $refused = null): void {
    require_once __DIR__ . '/village_map.php';
    // A press that was refused finds its page here, whatever came before it meanwhile.
    $written = resurrection_pages_written($refused === null ? 0 : (int)explode(':', $refused['what'])[1]);
    $stopped = resurrection_pages_stopped();
    $pictures = resurrection_moderation_portraits([...array_column($written, 'account'), ...array_column($stopped, 'account')]);
    // New is what was written after this staff member's last page before this sign-in, the time the talk goes by ($_SESSION['last_visit']).
    $since = $_SESSION['last_visit'] ?? null;
    // What the word filter says of a text to a moderator (soap() prints it, and leaves the words whole): a line of its own in the row. Its lists are read once, and it is asked
    // about a text that they find something in.
    resurrection_posts_prepare();
    $lists = getsetting('soap', 1) ? [nasty_word_list(), good_word_list()] : null;
    $filter = static fn (string $text): string => $text === '' || $lists === null || !resurrection_filter($text, ...$lists)['changed'] ? '' : trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(resurrection_village_heard(static function () use ($text): void { soap($text); })), ENT_QUOTES, 'UTF-8')));
    $rows = [];
    foreach ($written as ['account' => $account, 'stands' => $stands, 'when' => $when, 'reports' => $reports]) {
        $player = (int)$account['acctid'];
        $after = array_filter([$when === null ? '' : "<time datetime='" . date('c', (int)strtotime($when)) . "'>" . resurrection_admin_text(resurrection_ago((int)strtotime($when))) . '</time>',
            $reports === 0 ? '' : resurrection_admin_text(resurrection_moderation_count($reports, '1 report', '%s reports'))]);
        $new = is_string($since) && $when !== null && $when > $since ? " <span class='rz-state'>" . resurrection_admin_text((string)translate_inline('New')) . '</span>' : '';
        $under = implode('', array_map(static fn (string $said): string => "<p class='rz-modunder'>" . resurrection_admin_text($said) . '</p>', array_filter([$filter($stands['motto']), $filter($stands['words'])])));
        $rows[] = resurrection_moderation_page_row($account, $stands, ['tab' => 'pages', 'page' => 1, 'picture' => $pictures[$player] ?? '', 'after' => implode(', ', $after) . $new, 'under' => $under, 'acts' => '',
            'sent' => $refused !== null && $refused['what'] === 'page:' . $player ? $refused['sent'] : null]);
    }
    if ($rows !== []) addnav('', 'moderate.php?op=takedown');
    $now = time();
    $offs = array_map(static function (array $one) use ($pictures, $now): string {
        $player = (int)$one['account']['acctid'];
        $name = resurrection_moderation_named($one['account']['name']);
        $clan = resurrection_comment_clan((int)$one['account']['clanrank'], (string)$one['account']['clanshort']);
        $under = $one['when'] === null ? '' : "<p class='rz-modunder'>" . resurrection_admin_text((string)sprintf_translate($one['part'] === 'motto' ? '%s took it down %s.' : '%s took them down %s.',
            $one['by'] === null ? (string)translate_inline('A deleted character') : trim((string)full_sanitize($one['by'])), resurrection_staff_ago($one['when'], $now))) . '</p>';
        return resurrection_moderation_item(['picture' => $pictures[$player] ?? '', 'name' => $name, 'after' => ($clan === '' ? '' : $clan . ' ') . resurrection_admin_text((string)translate_inline($one['part'] === 'motto' ? "can't write a motto" : "can't write words on their page")),
            'body' => $under, 'acts' => resurrection_staff_press((string)translate_inline('Let Them Write Again'), 'moderate.php?op=write', resurrection_csrf_field() . resurrection_post_hidden(['what' => $one['part'] . ':' . $player]), $name, '', false, true)]);
    }, $stopped);
    rawoutput(resurrection_moderation_refused($refused) . resurrection_staff_note((string)translate_inline('What players put on their own page, newest first.')) . ($rows === [] ? resurrection_staff_note((string)translate_inline('Nobody has written anything there.')) : resurrection_moderation_items($rows))
        . resurrection_staff_heading((string)translate_inline('Stopped by Staff')) . ($offs === [] ? resurrection_staff_note((string)translate_inline('Nobody.')) : resurrection_moderation_items($offs)));
}
