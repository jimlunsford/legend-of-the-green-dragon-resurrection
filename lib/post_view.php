<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * How a post is drawn, at every place where players talk and in the chat feed's answers (maintenance task 96, its look approved by Jim on
 * 2027-01-01; docs/UI-DESIGN-SPEC.md, "Commentary"; docs/history/maintenance/MAINT96-20270101.md). lib/posts.php says who sees what and does what a press asks;
 * lib/commentary.php has the page round the posts, the box and the presses.
 *
 * - A post is its row (resurrection_comment_parts(), lib/commentary.php) with three dots at the right, a heart and a bubble under its words, and
 *   its replies under them, each a smaller row with a heart and its own dots.
 * - It is made in three steps, so that the hooks run where they always did: built, each row of its own; heard, each once through the hook
 *   viewcommentary; and put together, with what depends on whether the reader may speak.
 * - Every button but a reply's belongs to one form of the page (resurrection_talk_form()), so that no row carries a token or an address, and a row
 *   that comes in later has buttons that work.
 * - Nothing here tells whom the reader follows or blocks: the dots always say Follow and Block.
 * - In the feed (maintenance task 97, lib/feed.php) it is the same post, with its place and its time in a line of their own under the name, the portrait a link
 *   beside the name, and "See All" a button. What a page mixes of several places is the feed's own: its form, its token and its way back.
 * - Since maintenance task 98 a name and a portrait are a link to that player's page wherever the post stands, in what comes in by itself and under the Message of the
 *   Day too, and a player's page (lib/player_page.php) draws its posts as the feed does, the pinned one first. The dots of one's own post pin it there.
 * - Since maintenance task 100 a name in the words that calls somebody, "@Rowan", is a link to their page too (lib/post_names.php), at a public place. In the feed's tab
 *   Replies a line that names the reader says "Named you" after its time.
 */

/** From this many replies on, the first is shown and a link to all of them. */
const RESURRECTION_REPLIES_FOLDED = 3;

/** The line icons, drawn on a field of 24 by 24: a post's three and its pin, and a page's link and lock. */
const RESURRECTION_POST_ICONS = [
    'heart' => "<path d='M12 20.3C7.4 17 4 13.9 4 9.9 4 7.3 6 5.4 8.3 5.4c1.5 0 2.9.8 3.7 2.1.8-1.3 2.2-2.1 3.7-2.1C18 5.4 20 7.3 20 9.9c0 4-3.4 7.1-8 10.4z'/>",
    'bubble' => "<path d='M4.5 5h15v11H11l-4.5 3.8V16h-2z'/>",
    'dots' => "<circle cx='5.5' cy='12' r='1.3' fill='currentColor'/><circle cx='12' cy='12' r='1.3' fill='currentColor'/><circle cx='18.5' cy='12' r='1.3' fill='currentColor'/>",
    'pin' => "<path d='M9 4h6l-1 6 3.5 3.5h-11L10 10z'/><path d='M12 13.5V20'/>",
    'link' => "<path d='M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1'/><path d='M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1'/>",
    'lock' => "<rect x='5.5' y='10.5' width='13' height='9.5' rx='1.8'/><path d='M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5'/>",
];

function resurrection_post_icon(string $name, int $size = 22, string $class = ''): string {
    return '<svg' . ($class === '' ? '' : " class='" . $class . "'") . " width='" . $size . "' height='" . $size . "' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>" . RESURRECTION_POST_ICONS[$name] . '</svg>';
}

// ---------------------------------------------------------------------------------------------------------------------
// What is read.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Lines as the reader sees them, by the one rule, with their authors and their authors' clans. $where is the rest of the query, its values $values.
 *
 * @param list<int|string> $values
 * @return list<array<string, mixed>>
 */
function resurrection_posts_read(string $where, array $values): array {
    return array_values(db_query('SELECT c.*, a.name, a.acctid, a.title, a.ctitle, a.clanrank, a.race, l.clanshort FROM ' . resurrection_posts_from() . ' LEFT JOIN ' . db_prefix('clans') . ' AS l ON l.clanid=a.clanid WHERE '
        . resurrection_posts_shown() . ' AND ' . $where, true, [...resurrection_posts_reader(), ...$values]));
}

/**
 * The places for these numbers in a query.
 *
 * @param list<int> $numbers at least one
 */
function resurrection_posts_marks(array $numbers): string {
    return implode(',', array_fill(0, count($numbers), '?'));
}

/**
 * What hangs on these posts, each asked for once however many they are: how many replies each holds and how many of them the reader sees, the
 * replies that are shown, the oldest first (one or two whole, from three on the first; all of a post in $open), and of each post and each reply
 * shown how many like it and whether the reader does, and, with $names, whom it calls (maintenance task 100).
 *
 * @param list<int> $posts
 * @param list<int> $open
 * @return array{held: array<int, int>, seen: array<int, int>, replies: array<int, list<array<string, mixed>>>, likes: array<int, array{0: int, 1: bool}>, calls: array<int, array<array-key, int>>}
 */
function resurrection_posts_hanging(array $posts, array $open = [], bool $names = false): array {
    $hanging = ['held' => [], 'seen' => [], 'replies' => [], 'likes' => [], 'calls' => []];
    if ($posts === []) return $hanging;
    $shown = [];
    foreach (db_query('SELECT r.parent, COUNT(*) AS held, SUM(r.seen) AS seen, MIN(CASE WHEN r.seen=1 THEN r.commentid END) AS oldest, MAX(CASE WHEN r.seen=1 THEN r.commentid END) AS newest FROM (SELECT c.parent, c.commentid, CASE WHEN '
        . resurrection_posts_shown() . ' THEN 1 ELSE 0 END AS seen FROM ' . resurrection_posts_from() . ' WHERE c.parent IN (' . resurrection_posts_marks($posts) . ')) AS r GROUP BY r.parent', true, [...resurrection_posts_reader(), ...$posts]) as $row) {
        $post = (int)$row['parent'];
        $hanging['held'][$post] = (int)$row['held'];
        $hanging['seen'][$post] = (int)$row['seen'];
        if ((int)$row['seen'] > 0) $shown[$post] = (int)$row['seen'] < RESURRECTION_REPLIES_FOLDED ? [(int)$row['oldest'], (int)$row['newest']] : [(int)$row['oldest']];
    }
    $whole = array_values(array_filter(array_map('intval', array_intersect($open, $posts)), static fn (int $post): bool => ($hanging['seen'][$post] ?? 0) >= RESURRECTION_REPLIES_FOLDED));
    $ids = array_values(array_unique(array_merge([], ...array_values(array_diff_key($shown, array_flip($whole))))));
    $replies = $ids === [] ? [] : resurrection_posts_read('c.commentid IN (' . resurrection_posts_marks($ids) . ') ORDER BY c.commentid', $ids);
    if ($whole !== []) array_push($replies, ...resurrection_posts_read('c.parent IN (' . resurrection_posts_marks($whole) . ') ORDER BY c.commentid', $whole));
    foreach ($replies as $reply) $hanging['replies'][(int)$reply['parent']][] = $reply;
    $lines = [...$posts, ...array_map(static fn (array $reply): int => (int)$reply['commentid'], $replies)];
    foreach (db_query('SELECT commentid, COUNT(*) AS likes, SUM(acctid=?) AS mine FROM ' . db_prefix('commentary_likes') . ' WHERE commentid IN (' . resurrection_posts_marks($lines) . ') GROUP BY commentid', true, [resurrection_posts_reader()[0], ...$lines]) as $row) {
        $hanging['likes'][(int)$row['commentid']] = [(int)$row['likes'], (int)$row['mine'] > 0];
    }
    if ($names) $hanging['calls'] = resurrection_names_of($lines);
    return $hanging;
}

/**
 * How many like a line, and whether the reader does.
 *
 * @return array{0: int, 1: bool}
 */
function resurrection_post_likes(int $line): array {
    $row = db_query('SELECT COUNT(*) AS likes, COALESCE(SUM(acctid=?),0) AS mine FROM ' . db_prefix('commentary_likes') . ' WHERE commentid=?', true, [resurrection_posts_reader()[0], $line])[0];
    return [(int)$row['likes'], (int)$row['mine'] > 0];
}

// ---------------------------------------------------------------------------------------------------------------------
// The names and the words of a post.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A player's name without its title, as plain text: what the dots and the line over the box call them.
 *
 * @param array<string, mixed> $account its name, title and ctitle
 */
function resurrection_post_name(array $account): string {
    require_once __DIR__ . '/names.php';
    $account = ['name' => (string)($account['name'] ?? ''), 'title' => (string)($account['title'] ?? ''), 'ctitle' => (string)($account['ctitle'] ?? '')];
    $name = trim((string)full_sanitize((string)get_player_basename($account)));
    return $name !== '' ? $name : trim((string)full_sanitize($account['name']));
}

/**
 * What goes with a post that is taken down: its replies by others and by the player, the ones the player sees under it; '' for none and for a reply.
 * The Crier's Board's words and count (criersboard_going()).
 *
 * @param array<string, mixed> $line
 */
function resurrection_post_going(array $line): string {
    if ((int)$line['parent'] !== 0) return '';
    $uid = resurrection_posts_reader()[0];
    $count = db_query('SELECT COALESCE(SUM(c.author<>?),0) AS others, COALESCE(SUM(c.author=?),0) AS own FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.parent=?', true,
        [$uid, $uid, ...resurrection_posts_reader(), (int)$line['commentid']])[0];
    $others = (int)$count['others'];
    $own = (int)$count['own'];
    $theirs = $others === 1 ? translate_inline('1 reply by others') : sprintf_translate('%s replies by others', $others);
    $yours = $own === 1 ? translate_inline('1 reply of yours') : sprintf_translate('%s replies of yours', $own);
    if ($others > 0 && $own > 0) return (string)sprintf_translate('%s and %s go with it.', $theirs, $yours);
    if ($others > 0) return (string)($others === 1 ? translate_inline('1 reply by others goes with it.') : sprintf_translate('%s replies by others go with it.', $others));
    if ($own > 0) return (string)($own === 1 ? translate_inline('1 reply of yours goes with it.') : sprintf_translate('%s replies of yours go with it.', $own));
    return '';
}

// ---------------------------------------------------------------------------------------------------------------------
// A post, step by step.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * How a place's posts are drawn: whether the reader is signed in and may take a line down, where a name and a portrait lead, whether the place's name stands in
 * each row (a module's own list, with the message "X"), and the address its links lead on from.
 *
 * For the feed (maintenance task 97) $feed has the names of its places by their sections ('places'), what its forms hand on, so that a press comes back to the
 * tab and the page it was made on ('fields'), and whether the reader is dead and has no bubble ('dead'); its section is RESURRECTION_FEED, a player's page's is
 * RESURRECTION_PLAYER_PAGE. On one's own page 'pinned' is the post that is pinned there, and 'pin' the one drawn so on anybody's (maintenance task 98). 'names' is whether
 * a line that names the reader says so: in Replies (maintenance task 100).
 *
 * @param string|false $links the end of the address of an author's page (resurrection_page_address()), or false where a name is no link: a visitor's
 * @param string $page what the address of this page of the talk has before its own ("comscroll=2&")
 * @param string|null $at the talk's address, where it isn't this request's: the chat feed's
 * @param array{places: array<string, string>, fields: array<string, string>, dead: bool, pinned?: int, pin?: int, names?: bool}|null $feed
 * @return array{section: string, signed: bool, staff: bool, links: string|false, named: bool, page: string, at: ?string, feed: array{places: array<string, string>, fields: array<string, string>, dead: bool, pinned?: int, pin?: int, names?: bool}|null}
 */
function resurrection_post_view(string $section, string|false $links, bool $named = false, string $page = '', ?string $at = null, ?array $feed = null): array {
    global $session;
    $signed = !empty($session['loggedin']);
    return ['section' => $section, 'signed' => $signed, 'staff' => $signed && ((int)($session['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) !== 0, 'links' => $links, 'named' => $named, 'page' => $page, 'at' => $at, 'feed' => $feed];
}

/**
 * Hidden fields of a form.
 *
 * @param array<string, string> $fields
 */
function resurrection_post_hidden(array $fields): string {
    $html = '';
    foreach ($fields as $name => $value) $html .= "<input type='hidden' name='" . $name . "' value='" . resurrection_comment_attribute($value) . "'>";
    return $html;
}

/**
 * What a shown post is like now (maintenance task 97): its words, its likes, its replies and its buttons, and never its age. With whether the reader may
 * answer it, it makes twelve letters (resurrection_post_told()), which the page's list has for each post and the script sends with its question: the chat feed
 * leaves out a post that is still like that.
 *
 * @param array{held: array<int, int>, seen: array<int, int>, replies: array<int, list<array<string, mixed>>>, likes: array<int, array{0: int, 1: bool}>, calls: array<int, array<array-key, int>>} $hanging
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_like_now(int $id, string $words, array $hanging, array $view): string {
    $now = [$words, $hanging['likes'][$id] ?? [0, false], $hanging['seen'][$id] ?? 0, ($hanging['held'][$id] ?? 0) >= RESURRECTION_POST_REPLIES, $view['signed'], $view['staff'], $view['feed']['dead'] ?? false];
    foreach ($hanging['replies'][$id] ?? [] as $reply) {
        $now[] = [(int)$reply['commentid'], $hanging['likes'][(int)$reply['commentid']] ?? [0, false]];
        foreach (['comment', 'name', 'title', 'ctitle', 'clanrank', 'clanshort', 'race'] as $part) $now[] = (string)($reply[$part] ?? '');
    }
    return hash('sha256', json_encode($now, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}

/** Those twelve letters. */
function resurrection_post_told(string $now, bool $speaks): string {
    return substr(hash('sha256', $now . ($speaks ? '+' : '-')), 0, 12);
}

/**
 * A button of the talk's one form: what it asks for, as its value. $attributes is markup.
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_button(array $view, string $press, string $words, string $attributes = '', string $name = 'press'): string {
    return "<button type='submit' form='rz-press-" . $view['section'] . "' name='" . $name . "' value='" . $press . "'" . $attributes . '>' . $words . '</button>';
}

/** A count, or the word where there is none, with the word before the count for a reader who doesn't see the icon. */
function resurrection_post_count(string $word, int $count): string {
    $word = resurrection_comment_attribute($word);
    return "<span class='rz-sr'" . ($count > 0 ? '' : ' hidden') . '>' . $word . ', </span><span>' . ($count > 0 ? number_format($count) : $word) . '</span>';
}

/**
 * The heart: filled and gold for what the reader likes. For a visitor the count alone, and nothing where nobody likes it.
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @param array{0: int, 1: bool} $likes
 */
function resurrection_post_heart(array $view, int $line, array $likes): string {
    [$count, $mine] = $likes;
    $word = (string)translate_inline('Like');
    $inside = resurrection_post_icon('heart') . resurrection_post_count($word, $count);
    if (!$view['signed']) return $count > 0 ? "<span class='rz-post-act'>" . $inside . '</span>' : '';
    return resurrection_post_button($view, ($mine ? 'unlike:' : 'like:') . $line, $inside, " class='rz-post-act" . ($mine ? ' rz-liked' : '') . "' aria-pressed='" . ($mine ? 'true' : 'false') . "' data-rz-word='" . resurrection_comment_attribute($word) . "'");
}

/**
 * The three dots: a <details>, which opens without a script. On somebody else's line Follow, Block and Report This, on the reader's own Take Down, before it on
 * a post said at a public place "Pin to Your Page", or on their own page on the pinned one "Unpin" (maintenance task 98), and for a moderator, on anybody else's line, "Take It Down" (maintenance task 99; "Delete", on their own too, until then). The game's own line has that one alone, and a line whose author is gone
 * has nobody to follow.
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @param array<string, mixed> $row
 */
function resurrection_post_dots(array $view, array $row): string {
    global $session;
    if (!$view['signed']) return '';
    $id = (int)$row['commentid'];
    $author = (int)$row['author'];
    $presses = [];
    // In the feed a press that is about a player says at which line it was made, so that the feed opens there again.
    $at = ($view['feed'] ?? null) === null ? '' : ':' . $id;
    if ($author !== 0 && $author === (int)$session['user']['acctid']) {
        if ((int)$row['parent'] === 0 && resurrection_post_public((string)$row['section'])) {
            $presses[] = ($view['feed']['pinned'] ?? 0) === $id ? ['press', 'unpin:' . $id, translate_inline('Unpin')] : ['press', 'pin:' . $id, translate_inline('Pin to Your Page')];
        }
        $presses[] = ['press', 'takedown:' . $id, translate_inline('Take Down')];
    } elseif ($author !== 0) {
        if ($row['acctid'] !== null) {
            $name = resurrection_post_name($row);
            $presses[] = ['press', 'follow:' . $author . $at, sprintf_translate('Follow %s', $name)];
            $presses[] = ['press', 'block:' . $author . $at, sprintf_translate('Block %s', $name)];
        }
        $presses[] = ['press', 'report:' . $id, translate_inline('Report This')];
    }
    if ($view['staff'] && $author !== (int)$session['user']['acctid']) $presses[] = ['removecomment', (string)$id, translate_inline('Take It Down')];
    if ($presses === []) return '';
    $html = '';
    foreach ($presses as [$name, $press, $words]) $html .= '<li>' . resurrection_post_button($view, $press, resurrection_comment_attribute((string)$words), '', $name) . '</li>';
    return "<details class='rz-post-more'><summary aria-label='" . resurrection_comment_attribute((string)translate_inline('More')) . "'>" . resurrection_post_icon('dots') . "</summary><ul class='rz-post-menu'>" . $html . '</ul></details>';
}

/** Whether a place is public, each asked for once: a module's name for one is asked of every module. */
function resurrection_post_public(string $section): bool {
    static $public = [];
    return $public[$section] ??= resurrection_public_place($section);
}

/** Where what stands under a post's words goes, once the hook has had the row. */
const RESURRECTION_POST_UNDER = '<!--rz-post-under-->';

/**
 * One line's row: the portrait, the head line with the dots at its right, the words, and under them $under.
 *
 * The portrait opens its author's page as the name does, where there is one. In the feed a post has one line more, its place and its time in place of the time beside
 * the name, and before them, on the one that is pinned to this page, the pin and "Pinned".
 *
 * $calls is whom the line calls (resurrection_names_of()): their names in it are links, where the place is public now (maintenance task 100). Where the feed says so,
 * "Named you" follows the time of one that names the reader and that somebody else said.
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @param array<string, mixed> $row resurrection_posts_read()'s
 * @param array<array-key, int> $calls
 * @return array{id: int, class: string, html: string}
 */
function resurrection_post_row(array $view, array $row, string $under, array $calls): array {
    $author = $row['acctid'] !== null;
    $links = $author ? $view['links'] : false;
    if ($calls !== [] && !resurrection_post_public((string)$row['section'])) $calls = [];
    $parts = resurrection_comment_parts($row + ($calls === [] ? [] : ['calls' => ['to' => $calls, 'links' => $view['links']]]), $links, $view['named']);
    $feed = $view['feed'] ?? null;
    ['head' => $head, 'portrait' => $portrait] = $parts;
    $reader = resurrection_posts_reader()[0];
    if (!empty($feed['names']) && (int)$row['author'] !== $reader && in_array($reader, $calls, true)) {
        // It is no part of the time, which the page's script writes anew.
        $head = array_slice($head, 0, count($head) - count($parts['meta']));
        $parts['meta'][] = "<span class='rz-named'>" . resurrection_comment_attribute((string)translate_inline('Named you')) . '</span>';
        if ((int)$row['parent'] !== 0) $parts['meta'] = ["<span class='rz-named-when'>" . implode(' &middot; ', $parts['meta']) . '</span>'];
        $head = [...$head, ...$parts['meta']];
    }
    $from = '';
    if ($feed !== null && (int)$row['parent'] === 0) {
        $head = array_slice($head, 0, count($head) - count($parts['meta']));
        $place = $feed['places'][strtolower((string)$row['section'])] ?? (string)$row['section'];
        $pinned = ($feed['pin'] ?? 0) === (int)$row['commentid'];
        $from = "<p class='rz-post-from'>" . ($pinned ? resurrection_post_icon('pin', 14, 'rz-post-pin') : '')
            . implode(' &middot; ', [...($pinned ? [resurrection_comment_attribute((string)translate_inline('Pinned'))] : []), resurrection_comment_attribute($place), ...$parts['meta']]) . '</p>';
    }
    // The name beside it is the link a screen reader and the keyboard have.
    if ($links !== false && $portrait !== '') $portrait = "<a class='rz-post-face' href='" . $parts['link'] . "'" . resurrection_page_quiet($links) . " tabindex='-1' aria-hidden='true'>" . $portrait . '</a>';
    return ['id' => (int)$row['commentid'], 'class' => $parts['class'],
        'html' => $portrait . "<div class='rz-comment-body'><div class='rz-post-top'><div class='rz-post-who'>" . ($head === [] && $feed !== null ? '' : "<div class='rz-comment-head'>" . implode(' ', $head) . '</div>') . $from . '</div>'
            . resurrection_post_dots($view, $row) . '</div>' . $parts['text'] . $under . '</div>'];
}

/**
 * Who hooks on what runs for every row (the hook of its words, of its portrait and the row's own) is asked for once, for a page or an answer of the feed:
 * modulehook() asks the database at each call for a hook that wasn't prepared, and for one that nobody hooks on.
 */
function resurrection_posts_prepare(): void {
    global $modulehook_queries;
    $hooks = array_values(array_filter(['holiday', 'playerportrait', 'viewcommentary'], static fn (string $hook): bool => !isset($modulehook_queries[$hook])));
    if ($hooks === []) return;
    mass_module_prepare($hooks);
    foreach ($hooks as $hook) $modulehook_queries[$hook] ??= [];
}

/**
 * The first step: each post's row and its replies' rows, as the hook gets them.
 *
 * @param list<array<string, mixed>> $rows
 * @param array{held: array<int, int>, seen: array<int, int>, replies: array<int, list<array<string, mixed>>>, likes: array<int, array{0: int, 1: bool}>, calls: array<int, array<array-key, int>>} $hanging
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @return list<array<string, mixed>>
 */
function resurrection_posts_built(array $rows, array $hanging, array $view): array {
    resurrection_posts_prepare();
    $posts = [];
    foreach ($rows as $row) {
        $post = resurrection_post_row($view, $row, RESURRECTION_POST_UNDER, $hanging['calls'][(int)$row['commentid']] ?? []);
        $hangs = resurrection_post_hangs($view, $post['id'], $hanging);
        $posts[] = $post + $hangs + ['section' => (string)$row['section'], 'now' => resurrection_post_like_now($post['id'], (string)$row['comment'], $hanging, $view)];
    }
    return $posts;
}

/**
 * What hangs on one post, as the steps after the first need it.
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @param array{held: array<int, int>, seen: array<int, int>, replies: array<int, list<array<string, mixed>>>, likes: array<int, array{0: int, 1: bool}>, calls: array<int, array<array-key, int>>} $hanging
 * @return array<string, mixed>
 */
function resurrection_post_hangs(array $view, int $id, array $hanging): array {
    resurrection_posts_prepare();
    $replies = [];
    foreach ($hanging['replies'][$id] ?? [] as $reply) {
        $line = (int)$reply['commentid'];
        $heart = resurrection_post_heart($view, $line, $hanging['likes'][$line] ?? [0, false]);
        $replies[] = resurrection_post_row($view, $reply, $heart === '' ? '' : "<div class='rz-post-acts'>" . $heart . '</div>', $hanging['calls'][$line] ?? []);
    }
    return ['id' => $id, 'printed' => '', 'replies' => $replies, 'likes' => $hanging['likes'][$id] ?? [0, false], 'seen' => $hanging['seen'][$id] ?? 0, 'held' => $hanging['held'][$id] ?? 0];
}

/**
 * The second step: the hook viewcommentary, once for each row, a post's and then its replies', and the row as it is printed. What a module prints
 * there stands before the row, as it did.
 *
 * @param list<array<string, mixed>> $posts
 * @return list<array<string, mixed>>
 */
function resurrection_posts_heard(array $posts): array {
    foreach ($posts as $place => $post) {
        if (isset($post['html'])) [$post['printed'], $post['html']] = resurrection_post_heard($post['html']);
        foreach ($post['replies'] as $n => $reply) [$post['replies'][$n]['printed'], $post['replies'][$n]['html']] = resurrection_post_heard($reply['html']);
        $posts[$place] = $post;
    }
    return $posts;
}

/**
 * One row through the hook.
 *
 * @return array{0: string, 1: string} what the hook printed, and the row with its colour codes drawn and none left open
 */
function resurrection_post_heard(string $html): array {
    global $output, $nestedtags;
    $before = $output;
    $output = '';
    try {
        $args = modulehook('viewcommentary', ['commentline' => $html]);
        $printed = (string)$output;
    } finally {
        $output = $before;
    }
    // Each row starts with no colour open.
    $saved = $nestedtags;
    $nestedtags = [];
    $html = (string)appoencode(resurrection_comment_item($args['commentline']), true);
    $nestedtags = $saved;
    return [$printed, $html];
}

/**
 * The third step: what stands under a post's words. The heart and the bubble, the box for a reply where the reader may speak and the post has room,
 * and the replies. The bubble's count is the replies the reader sees; the room is counted from all of them.
 *
 * @param array<string, mixed> $post
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_under(array $post, array $view, bool $speaks): string {
    $id = (int)$post['id'];
    $full = $post['held'] >= RESURRECTION_POST_REPLIES;
    $bubble = resurrection_post_icon('bubble') . resurrection_post_count((string)translate_inline('Reply'), $post['seen']);
    $html = resurrection_post_heart($view, $id, $post['likes']);
    if ($speaks && !$full) $html .= resurrection_post_reply_box($view, $id, $bubble);
    elseif ($post['seen'] > 0 && empty($view['feed']['dead'])) $html .= "<span class='rz-post-act'>" . $bubble . '</span>';
    if ($speaks && $full) $html .= "<p class='rz-hint rz-post-full'>" . resurrection_comment_attribute((string)translate_inline('This post has no room for more replies.')) . '</p>';
    $replies = '';
    foreach ($post['replies'] as $reply) $replies .= $reply['printed'] . "<li class='" . $reply['class'] . "' id='rz-line-" . $reply['id'] . "'>" . $reply['html'] . '</li>';
    if ($post['seen'] > count($post['replies']) && ($view['feed'] ?? null) !== null) {
        // In the feed it is a button of the page's one form, so that no address names a post.
        $replies .= '<li>' . resurrection_post_button($view, 'all:' . $id, resurrection_comment_attribute((string)sprintf_translate('See All %s Replies', number_format($post['seen']))), " class='rz-post-all' data-rz-post='" . $id . "'") . '</li>';
    } elseif ($post['seen'] > count($post['replies'])) {
        $link = resurrection_talk_address($view['page'] . 'replies=' . $id . '&refresh=1', $view['at']) . '#rz-line-' . $id;
        if ($view['at'] === null && $view['signed']) addnav('', $link);
        $replies .= "<li><a class='rz-post-all' href='" . resurrection_comment_attribute($link) . "' data-rz-post='" . $id . "'>" . resurrection_comment_attribute((string)sprintf_translate('See All %s Replies', number_format($post['seen']))) . '</a></li>';
    }
    // The list says that all of them are shown, so that the script asks for all of them again.
    if ($replies !== '') $html .= "<ul class='rz-post-replies'" . ($post['seen'] >= RESURRECTION_REPLIES_FOLDED && count($post['replies']) > 1 ? ' data-rz-all' : '') . '>' . $replies . '</ul>';
    return "<div class='rz-post-acts'>" . $html . '</div>';
}

/**
 * The bubble that opens a box for a reply: one line, with a token that is used once and a form of its own, so that Enter sends the reply. At a public place, and so
 * everywhere in the feed, it has the list of players while a name is written (maintenance task 100).
 *
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_reply_box(array $view, int $id, string $bubble): string {
    global $session;
    require_once __DIR__ . '/player_mutation.php';
    return "<details class='rz-post-reply'><summary class='rz-post-act'>" . $bubble . "</summary><form method='POST' action='" . resurrection_comment_attribute($view['at'] ?? resurrection_talk_posts_to()) . "' autocomplete='off'>"
        . resurrection_action_fields('talk-reply-' . $view['section'], (string)(int)$session['user']['acctid']) . resurrection_post_hidden(['section' => $view['section'], 'press' => 'reply:' . $id] + ($view['feed']['fields'] ?? []))
        . "<label for='rz-reply-" . $id . "' class='rz-sr'>" . resurrection_comment_attribute((string)sprintf_translate('Your reply (%s letters at most)', RESURRECTION_COMMENT_LENGTH)) . "</label><input type='text' id='rz-reply-" . $id . "' name='reply' maxlength='" . RESURRECTION_COMMENT_LENGTH . "'"
        . (($view['feed'] ?? null) !== null || resurrection_post_public($view['section']) ? " data-rz-names='chatfeed.php'" : '') . '>'
        . "<button type='submit' class='" . resurrection_button_class(true) . "'" . resurrection_button_once() . '>' . resurrection_comment_attribute((string)translate_inline('Reply')) . '</button></form></details>';
}

/**
 * A post's row whole: what stands under its words in its place, or at its end where a module left no place for it.
 *
 * @param array<string, mixed> $post
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_whole(array $post, array $view, bool $speaks): string {
    $under = resurrection_post_under($post, $view, $speaks);
    return str_contains($post['html'], RESURRECTION_POST_UNDER) ? str_replace(RESURRECTION_POST_UNDER, $under, $post['html']) : $post['html'] . $under;
}

/**
 * A post as its item of the list.
 *
 * @param array<string, mixed> $post
 * @param array<string, mixed> $view resurrection_post_view()'s
 */
function resurrection_post_item(array $post, array $view, bool $speaks): string {
    return $post['printed'] . "<li class='" . $post['class'] . " rz-post' id='rz-line-" . $post['id'] . "'>" . resurrection_post_whole($post, $view, $speaks) . '</li>';
}

// ---------------------------------------------------------------------------------------------------------------------
// Round the posts.
// ---------------------------------------------------------------------------------------------------------------------

/** The address of a page of this talk: this request's, or $at, without what its links put there, with $more. */
function resurrection_talk_address(string $more, ?string $at = null): string {
    $address = str_replace('?&', '?', comscroll_sanitize($at ?? (string)$GLOBALS['REQUEST_URI']) . '&' . $more);
    return strpos($address, '?') ? $address : (string)preg_replace('/&/', '?', $address, 1);
}

/**
 * The one form of every button of a talk but a reply's. $page is the page of the talk, and $all the post whose replies are all shown there, or 0. $more is what
 * the feed's hands on beside them (maintenance task 97).
 *
 * @param array<string, string> $more
 */
function resurrection_talk_form(string $section, int $page, int $all, array $more = []): string {
    return "<form id='rz-press-" . $section . "' class='rz-press' method='POST' action='" . resurrection_comment_attribute(resurrection_talk_posts_to()) . "' hidden>" . resurrection_csrf_field()
        . resurrection_post_hidden(['section' => $section, 'page' => (string)$page, 'all' => (string)$all] + $more) . '</form>';
}

/**
 * The foot of a talk, at every place: Older and Newer where there is such a page, Refresh for a browser without scripts, and what the talk is made
 * with.
 *
 * @param list<array{0: string, 1: string}> $pages label (translated, HTML) and link
 * @param array{0: string, 1: string} $refresh
 */
function resurrection_talk_foot(array $pages, array $refresh): string {
    $nav = "<nav class='rz-pager' aria-label='" . resurrection_comment_attribute((string)translate_inline('Comment pages')) . "'>";
    $link = static fn (array $item): string => "<a class='button' href='" . resurrection_comment_attribute($item[1]) . "'>" . $item[0] . '</a>';
    $again = $link($refresh);
    $html = $pages === [] ? '<noscript>' . $nav . $again . '</nav></noscript>' : $nav . implode('', array_map($link, $pages)) . '<noscript>' . $again . '</noscript></nav>';
    $made = "<a href='https://bonumark.org/' rel='noopener'>" . resurrection_comment_attribute((string)translate_inline('Bonumark Stream')) . '</a>';
    return "<div class='rz-talkfoot'>" . $html . "<p class='rz-poweredby'>" . str_replace('%s', $made, resurrection_comment_attribute((string)translate_inline('Powered by %s'))) . '</p></div>';
}
