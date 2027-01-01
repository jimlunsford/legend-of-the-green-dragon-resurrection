<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The moderator's list and the moderation record (moderate.php; maintenance task 76; docs/UI-DESIGN-SPEC.md, "Moderation" and
 * "The moderation record"), made of the staff's parts (lib/staff_parts.php) and of the talk's own rows
 * (resurrection_comment_row(), lib/commentary.php). Until then viewcommentary() drew the list, a part for each place.
 *
 * - The places: resurrection_moderation_places() is what this staff member is offered, and nothing else is shown, whether the
 *   choice asks for it or an address does.
 * - The list is every place's talk or one place's, in the order it was said, a row for each line, whose whole width ticks its
 *   box. What a press does is lib/commentary_security.php's; what it did is said here, in one line on the page after it.
 * - The hooks blockcommentarea, collapse{, viewcommentary, }collapse and insertcomment run for the list as they ran while
 *   viewcommentary() drew it: as often, with the same arguments, a line's markup with a moderator's controls at its end.
 */

require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/account_list.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/datetime.php';

/** What a row of the list needs, read from the talk (c), its author's account (a) and their clan (l). */
const RESURRECTION_MODERATION_COLUMNS = 'c.commentid,c.section,c.author,c.comment,c.postdate,a.name,a.acctid,a.clanrank,a.race,l.clanshort';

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

/** The address of a page of a place's talk, 0 the newest: as short as it can be. */
function resurrection_moderation_address(string $area, int $page = 0): string {
    return 'moderate.php' . ($page > 0 ? '?area=' . $area . '&comscroll=' . $page : ($area === '' ? '' : '?area=' . $area));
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
    $names = array_map(static fn (string $name): string => trim((string)full_sanitize($name)), $names);
    $last = (string)array_pop($names);
    return $names === [] ? $last : (string)sprintf_translate('%s and %s', implode(', ', $names), $last);
}

/**
 * What "Delete" and "Delete and Ban" did (resurrection_moderate_comments()), in one line.
 * @param array{deleted: int, gone: int, banned: list<string>, longer: list<string>, nobrowser: list<string>, nobody: int} $done
 */
function resurrection_moderation_deleted(array $done, bool $ban): string {
    $said = [];
    if ($done['deleted'] > 0) {
        $said[] = resurrection_moderation_count($done['deleted'], '1 line is deleted.', '%s lines are deleted.');
        if ($done['gone'] > 0) $said[] = resurrection_moderation_count($done['gone'], '1 line was gone already.', '%s lines were gone already.');
    } else {
        $said[] = resurrection_moderation_count($done['gone'], 'Nothing was deleted: that line was gone already.', 'Nothing was deleted: those %s lines were gone already.');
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
 * What "Put Back" did (resurrection_restore_comments()), in one line.
 * @param array{back: int, gone: int, broken: int, taken: int, replies: int, down: int, refused: int} $done
 */
function resurrection_moderation_returned(array $done): string {
    $said = [$done['back'] === 0 ? (string)translate_inline('Nothing was put back.') : resurrection_moderation_count($done['back'], '1 line is back in its place.', '%s lines are back in their places.')];
    foreach (['gone' => ["1 isn't in the record any more.", "%s aren't in the record any more."],
        'broken' => ["1 can't be read, so it can't be put back.", "%s can't be read, so they can't be put back."],
        'taken' => ["1 can't be put back: another line has its number now.", "%s can't be put back: other lines have their numbers now."],
        'replies' => ["1 is a reply to a post that's gone, so it can't be put back.", "%s are replies to posts that are gone, so they can't be put back."],
        'down' => ["1 was taken down by its author, so it can't be put back.", "%s were taken down by their authors, so they can't be put back."],
        'refused' => ["1 couldn't be put back. The PHP error log says why.", "%s couldn't be put back. The PHP error log says why."]] as $which => [$one, $many]) {
        if ($done[$which] > 0) $said[] = resurrection_moderation_count($done[$which], $one, $many);
    }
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
    $words = trim(html_entity_decode(strip_tags(resurrection_comment_markup((string)preg_replace('/\A((?:`.)*)(?:::|:|\/me|\/game)/s', '$1', (string)comment_sanitize($comment)))), ENT_QUOTES, 'UTF-8'));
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

/**
 * The moderator's page under its title: "Where", the modules' own pages, the talk with what can be done to it, and "Say Something
 * as Staff".
 *
 * $refused is a "Delete and Ban" that was refused for its reason: which lines were 'ticked', the newest of its page ('from'),
 * the 'reason' as it was typed and what is 'wrong' with it.
 *
 * @param list<array{0: string, 1: array<array-key, string>}> $places
 * @param array{ticked: list<int>, from: int|null, reason: string, wrong: string}|null $refused
 */
function resurrection_moderation_page(array $places, string $area, int $page, ?array $refused = null): void {
    if ($refused !== null) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was deleted and nobody was banned. Look at:'), [[(string)translate_inline('Reason'), 'reason']]));
    $options = [['', (string)translate_inline('Every Place')]];
    foreach ($places as [$group, $names]) {
        if ($names !== []) $options[] = [$group, array_map(static fn (int|string $key): array => [(string)$key, $names[$key]], array_keys($names))];
    }
    rawoutput(resurrection_moderation_choice('moderate.php', 'area', (string)translate_inline('Where'), $options, $area));
    // Maintenance task 41: each module's own staff page (the moderatepages hook), as Staff Home has it.
    rawoutput(resurrection_staff_rows(array_map(static fn (array $own): string => resurrection_staff_row(['name' => (string)full_sanitize($own['name']),
        'line' => (string)($own['open'] > 0 ? translate_inline('Reported by players.') : translate_inline('Nothing reported.')), 'number' => $own['open'],
        'said' => resurrection_moderation_count($own['open'], '1 waiting', '%s waiting'), 'act' => [(string)translate_inline('Open'), $own['link']]]), resurrection_moderate_pages())));
    // Whether a module closes this talk is asked twice, as commentdisplay() and viewcommentary() ask it.
    $args = modulehook('blockcommentarea', ['section' => $area === '' ? '__all__' : $area]);
    if (($args['block'] ?? '') !== 'yes') resurrection_moderation_talk($area, $page, $refused);
    rawoutput(resurrection_staff_heading((string)translate_inline('Say Something as Staff')) . resurrection_label_for('inputinsertcommentary', 'Comment'));
    talkform($area === '' ? 'X' : $area, 'says');
    if ($area === '') rawoutput(resurrection_staff_note((string)translate_inline("The clan halls' talk isn't in this list: each hall is under Where, for the staff who moderate it. A petition's talk is on the petition.")));
}

/**
 * The talk, a form: its rows, the reason of a ban, the bar with "Delete" and "Delete and Ban", and the pages.
 * @param array{ticked: list<int>, from: int|null, reason: string, wrong: string}|null $refused
 */
function resurrection_moderation_talk(string $area, int $page, ?array $refused): void {
    global $session;
    $section = $area === '' ? '__all__' : $area;
    $args = modulehook('blockcommentarea', ['section' => $section]);
    if (($args['block'] ?? '') === 'yes') return;
    tlschema('commentary');
    ['rows' => $rows, 'page' => $page, 'older' => $older] = resurrection_moderation_rows($area, $page, $refused['from'] ?? null);
    $bans = ((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0;
    if ($rows === []) {
        rawoutput(resurrection_staff_note((string)translate_inline('Nobody has said anything here.')));
    } else {
        $names = $area === '' ? commentarylocs() : [];
        $pictures = resurrection_moderation_pictures($rows);
        // The bio comes back to this place and this page of it (resurrection_bio_return()).
        $back = $area === '' && $page === 0 ? 'moderate.php' : 'moderate.php?area=' . $area . '&comscroll=' . $page;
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
            $item = resurrection_comment_row($row, true, ['back' => $back, 'picture' => $pictures[(int)$row['acctid']] ?? RESURRECTION_MODERATION_NO_PICTURE,
                'place' => $area === '' ? (string)full_sanitize(resurrection_comment_section_name((string)$row['section'], $names)) : '']);
            addnav('', $item['link']);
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
        if ($bans) {
            $wrong = $refused === null ? '' : "<p id='rz-reason-wrong' class='rz-set-refused'>" . resurrection_admin_text($refused['wrong']) . '</p>';
            rawoutput("<div class='rz-field rz-mreason" . ($refused === null ? '' : ' rz-badfield') . "'><label for='reason'>" . resurrection_admin_text((string)translate_inline('A ban lasts 3 days. The player reads this reason:')) . '</label>'
                . "<input type='text' name='reason' id='reason' maxlength='255' value=\"" . resurrection_admin_text($refused === null ? (string)translate_inline(RESURRECTION_QUICK_BAN_REASON) : $refused['reason']) . '"'
                . ($refused === null ? '' : " aria-invalid='true' aria-describedby='rz-reason-wrong'") . '>' . $wrong . '</div>');
        }
        rawoutput(resurrection_staff_save((string)translate_inline('Delete'), (string)translate_inline('Delete %s'), $bans ? [(string)translate_inline('Delete and Ban'), 'delnban'] : null) . '</form>');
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
    $options = [['moderate.php?op=audit', (string)translate_inline('Deleted Talk, Last 75')]];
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

/**
 * The record under its title: "Show", and a row for each line that was deleted, with who deleted it and when, whose whole width
 * ticks its box. One that cannot be read says so and has none.
 *
 * @param list<array{0: string, 1: string|list<array{0: string, 1: string}>}> $options
 * @param list<array<string, mixed>> $rows the moderatedcomments rows with the moderator's name
 */
function resurrection_moderation_record(array $options, string $chosen, array $rows, int $moderator): void {
    rawoutput(resurrection_moderation_choice('moderate.php?op=audit', 'show', (string)translate_inline('Show'), $options, $chosen));
    if ($rows === []) {
        rawoutput(resurrection_staff_note((string)translate_inline('No deleted talk is kept.')));
        return;
    }
    $authors = [];
    foreach ($rows as $place => $row) {
        // A line that fails its schema is listed without its words and cannot be put back.
        try { $rows[$place]['line'] = \Resurrection\Security\CommentSnapshot::read($row['comment']); }
        catch (DomainException) { $rows[$place]['line'] = null; }
        if ($rows[$place]['line'] !== null) $authors[(int)$rows[$place]['line']['author']] = true;
    }
    $pictures = resurrection_moderation_pictures(db_query('SELECT acctid,race FROM ' . db_prefix('accounts') . ' WHERE FIND_IN_SET(acctid,?)>0', true, [implode(',', array_keys($authors))]));
    $names = commentarylocs();
    $url = 'moderate.php?op=audit&subop=undelete' . ($moderator > 0 ? '&moderator=' . $moderator : '');
    addnav('', $url);
    rawoutput('<form method="POST" action="' . resurrection_admin_text($url) . '">' . resurrection_csrf_field() . "<ul class='rz-comments rz-mrows'>");
    $boxes = false;
    foreach ($rows as $row) {
        $who = $row['name'] === null ? (string)translate_inline('a deleted character') : trim((string)full_sanitize((string)$row['name']));
        $when = (int)strtotime((string)$row['moddate']);
        // How long ago it was stands in its own element, with the exact time.
        $said = str_replace("\x01", "<time datetime='" . date('c', $when) . "' title='" . resurrection_comment_attribute((string)$row['moddate']) . "'>" . resurrection_comment_attribute(resurrection_ago($when)) . '</time>',
            resurrection_comment_attribute((string)sprintf_translate('Deleted by %s, %s', str_replace("\x01", '', $who), "\x01")));
        $line = $row['line'];
        if ($line === null) {
            rawoutput("<li class='rz-comment rz-mrow rz-mrow-broken'><div class='rz-comment-body'><div class='rz-comment-head'>" . $said . "</div><div class='rz-comment-text'>"
                . resurrection_admin_text((string)translate_inline("This line can't be read, so it can't be put back.")) . '</div></div></li>');
            continue;
        }
        $boxes = true;
        $id = (int)$row['modid'];
        $author = (int)$line['author'];
        $place = trim((string)full_sanitize(resurrection_comment_section_name((string)$line['section'], $names)));
        // The game's own line has no name, as in the talk; the record keeps "System" for it.
        $name = $author === 0 ? '' : (string)($line['name'] ?? translate_inline('Unknown'));
        $item = resurrection_comment_row(['commentid' => (int)$line['commentid'], 'section' => (string)$line['section'], 'author' => $author, 'comment' => (string)$line['comment'],
            'postdate' => (string)$line['postdate'], 'name' => $name, 'acctid' => $author, 'clanrank' => (int)($line['clanrank'] ?? 0), 'clanshort' => (string)($line['clanshort'] ?? ''), 'race' => ''], false,
            ['back' => 'moderate.php', 'picture' => $pictures[$author] ?? RESURRECTION_MODERATION_NO_PICTURE,
                'said' => "<span class='rz-comment-section'>" . ($place === '' ? '' : resurrection_comment_attribute($place) . '. ') . $said . '</span>']);
        resurrection_moderation_row($item['html'] . "<span class='rz-comment-mod'><input type='checkbox' name='mod[$id]' id='mod-$id' value='1' aria-label='" . resurrection_moderation_label($name, (string)$line['comment']) . "'></span>",
            $item['class'], 'mod-' . $id);
    }
    rawoutput('</ul>' . ($boxes ? resurrection_staff_save((string)translate_inline('Put Back'), (string)translate_inline('Put %s Back')) : '') . '</form>');
}
