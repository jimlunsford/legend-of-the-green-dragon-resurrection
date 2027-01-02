<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The feed (maintenance task 97, its look approved by Jim on 2027-01-01; docs/UI-DESIGN-SPEC.md, "The feed"; docs/history/maintenance/MAINT97-20270101.md): what
 * is said in the open, read in one place, The Crier's Board (feed.php), and the questions its script asks (chatfeed.php).
 *
 * - It is a paper: it stays outside forced navigation and changes nothing of the page the player left.
 * - What it shows is every query of lib/posts.php's one rule with the list of public places (resurrection_feed_open()), so that nothing of a closed place is in a
 *   tab, a count or an answer.
 * - A post is drawn by lib/post_view.php, a line is taken by lib/commentary.php's addcommentary() and its box is talkform()'s: this file has neither of its own.
 *   It has the page round them, and the way back from a press.
 * - A player's page (lib/player_page.php, maintenance task 98) has the same posts of one player. What a press there leads to and what its script asks is here too,
 *   by what $GLOBALS['resurrection_feed_page'] says the page is: a tab of the feed, or 'player'.
 * - Whom a player follows or blocks is theirs alone. On no tab does an address name a post, a reply or a player but the links on the names, which send no
 *   referrer: a press and the script's questions are POSTs, and where a press leads to is a tab, a page's number and a place that is the same whatever was
 *   pressed (RESURRECTION_FEED_AT). What to show there is kept in the session for that one page.
 *
 * It is The Crier's Board's (modules/criersboard.php, criersboard_board() and what it uses), made for the core; where that came from Bonumark Stream, its
 * functions name it.
 */
require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/player_row.php';
require_once __DIR__ . '/village_map.php';

/** The feed's page, and where all of its forms go. */
const RESURRECTION_FEED_ADDRESS = 'feed.php';

/** How many posts, and how many players, a page has. */
const RESURRECTION_FEED_PAGE = 25;

/** How many lines a list that is put together in steps reads at once (resurrection_feed_walk()). */
const RESURRECTION_FEED_STEP = 500;

/** The tabs: each its words and its address. */
const RESURRECTION_FEED_TABS = ['everyone' => ['Everyone', 'feed.php'], 'following' => ['Following', 'feed.php?op=following'], 'replies' => ['Replies', 'feed.php?op=replies'], 'yours' => ['Yours', 'feed.php?op=yours']];

/** Players You Blocked, a page of its own. */
const RESURRECTION_FEED_BLOCKED = 'feed.php?op=blocked';

/** The place a press opens the page at, the same whatever was pressed. */
const RESURRECTION_FEED_AT = 'rz-feed-at';

/** What the dead are told: over the tabs, and for a line or a reply written while they were alive. */
const RESURRECTION_FEED_DEAD = [
    'box' => "The dead can read and like here. You can post once you're alive again.",
    'post' => "Your comment was not posted: the dead can read and like here. You can post once you're alive again. Nothing was changed.",
    'reply' => "Your reply was not posted: the dead can read and like here. You can post once you're alive again. Nothing was changed.",
];

// ---------------------------------------------------------------------------------------------------------------------
// Addresses.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The tab and the pages a request names: Everyone for none and for one that isn't a tab, the first page for none. 'blocked' is Players You Blocked.
 *
 * @param array<mixed> $source the query, or a press's fields
 * @return array{tab: string, page: int, players: int}
 */
function resurrection_feed_asked(array $source): array {
    $number = static fn (mixed $value): int => is_string($value) && preg_match('/\A[1-9][0-9]{0,8}\z/', $value) === 1 ? (int)$value : 1;
    $tab = $source['tab'] ?? $source['op'] ?? null;
    if (!is_string($tab) || (!isset(RESURRECTION_FEED_TABS[$tab]) && $tab !== 'blocked')) $tab = 'everyone';
    return ['tab' => $tab, 'page' => $number($source['page'] ?? null), 'players' => $tab === 'following' ? $number($source['players'] ?? null) : 1];
}

/** Whether this is a player's page, and not the feed itself. */
function resurrection_feed_of_player(): bool {
    return ($GLOBALS['resurrection_feed_page']['tab'] ?? '') === 'player';
}

/** The name of this page's form, its grants, its tokens and what a press did: the feed's, or a player's page's. */
function resurrection_feed_name(): string {
    return resurrection_feed_of_player() ? RESURRECTION_PLAYER_PAGE : RESURRECTION_FEED;
}

/** Where this page's forms go. */
function resurrection_feed_posts_to(): string {
    return resurrection_feed_of_player() ? RESURRECTION_PAGE_ADDRESS : RESURRECTION_FEED_ADDRESS;
}

/**
 * The page a press was made on, as its fields say: of the feed, or a player's.
 *
 * @return array{tab: string, page: int, players: int, player?: int, show?: string, from?: string}
 */
function resurrection_feed_pressed(): array {
    return resurrection_feed_of_player() ? resurrection_page_asked($_POST) : resurrection_feed_asked($_POST);
}

/**
 * The address of a page of a tab, or of a player's page.
 *
 * @param array{tab: string, page?: int, players?: int, player?: int, show?: string, from?: string} $at
 */
function resurrection_feed_url(array $at): string {
    if ($at['tab'] === 'player') return resurrection_page_url($at);
    $address = $at['tab'] === 'blocked' ? RESURRECTION_FEED_BLOCKED : RESURRECTION_FEED_TABS[$at['tab']][1];
    foreach (['page', 'players'] as $pages) {
        if (($at[$pages] ?? 1) > 1) $address .= (str_contains($address, '?') ? '&' : '?') . $pages . '=' . $at[$pages];
    }
    return $address;
}

/**
 * What a form of the feed hands on, so that its press comes back to the tab and the page it was made on.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @return array<string, string>
 */
function resurrection_feed_fields(array $at): array {
    if ($at['tab'] === 'player') return resurrection_page_fields($at);
    return ['tab' => $at['tab'], 'page' => (string)$at['page'], 'players' => (string)$at['players']];
}

/** The tab and the page of the feed this session saw last: the way back from a player's page, which no address names. */
function resurrection_feed_left(): string {
    global $session;
    $left = $_SESSION['feed_left'] ?? null;
    return is_array($left) && $left['account'] === (int)$session['user']['acctid'] ? resurrection_feed_url($left['at']) : RESURRECTION_FEED_ADDRESS;
}

// ---------------------------------------------------------------------------------------------------------------------
// The places.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The public places as the feed calls them, by their sections in small letters, as the database compares them: the game's own, a race's village as its
 * module names it, and another module's as it says (the hook publicplaces).
 *
 * @return array<string, string>
 */
function resurrection_feed_places(): array {
    static $places = null;
    if ($places !== null) return $places;
    $own = ['inn' => (string)getsetting('innname', LOCATION_INN), 'gardens' => (string)translate_inline('The Gardens', 'feed'), 'motd' => (string)translate_inline('The Message of the Day', 'feed'),
        'waiting' => (string)translate_inline("The Clans' Waiting Area", 'feed')];
    $places = [];
    foreach (resurrection_public_places() as $section => $name) $places[strtolower((string)$section)] = trim((string)full_sanitize($own[$section] ?? '')) ?: $name;
    return $places;
}

/**
 * What is open, a condition on a line (c) with its values: said at a public place. It goes with the one rule (resurrection_posts_shown()) in every query
 * here.
 *
 * @return array{0: string, 1: list<string>}
 */
function resurrection_feed_open(): array {
    $places = array_map('strval', array_keys(resurrection_feed_places()));
    return ['c.section IN (' . implode(',', array_fill(0, count($places), '?')) . ')', $places];
}

/**
 * Where the signed-in player stands, as the place a post of theirs goes to: worked out from the page they left, the account's restorepage, and their town.
 * - A page of a public place is that place: the village, the inn and its rooms, the gardens, the Dark Horse while they are in it, the clans' waiting area.
 * - Each of the eight pages without a talk is its own (RESURRECTION_STANDING_PLACES).
 * - Anywhere else, a closed place, a module's page and none at all, it is the square of their town, by the hook validlocation; and the capital's, where a
 *   module's town isn't among the public places.
 */
function resurrection_feed_stand(): string {
    global $session;
    $left = parse_url((string)($session['user']['restorepage'] ?? ''));
    $page = is_array($left) ? basename((string)($left['path'] ?? '')) : '';
    parse_str(is_array($left) ? (string)($left['query'] ?? '') : '', $query);
    $places = resurrection_feed_places();
    // The tavern is an event of the forest's and the road's, with pages of its own and its games' under runmodule.php.
    if (isset($places['darkhorse']) && ($session['user']['specialinc'] ?? '') === 'module:darkhorse' && in_array($page, ['forest.php', 'runmodule.php'], true)) return 'darkhorse';
    $standing = array_search($page, RESURRECTION_STANDING_PLACES, true);
    if ($standing !== false) return $standing;
    if ($page === 'inn.php') return 'inn';
    if ($page === 'gardens.php') return 'gardens';
    if ($page === 'clan.php' && ($query['op'] ?? null) === 'waiting' && (int)(is_string($query['detail'] ?? null) ? $query['detail'] : 0) < 1) return 'waiting';
    $capital = getsetting('villagename', LOCATION_FIELDS);
    $squares = modulehook('validlocation', [$capital => 'village']);
    $square = $squares[$session['user']['location'] ?? ''] ?? 'village';
    return is_string($square) && isset($places[strtolower($square)]) ? $square : 'village';
}

/** Whether the signed-in player may post to a place from the feed: the living, to any public one. */
function resurrection_feed_may_post(string $section): bool {
    global $session;
    return !empty($session['user']['alive']) && resurrection_public_place($section);
}

// ---------------------------------------------------------------------------------------------------------------------
// The lists, each by the one rule and the list of public places.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The posts of Following, or the lines of Replies, from the newest on, in steps, until $enough has what it needs: each line that is shown, as [the post,
 * the line]. Replies' are the ones that answer the player and, since maintenance task 100, the ones that name them, a post or a reply, each line once. The first question of a
 * step reads keys alone, so that neither what is never shown nor 500 players who say nothing make it slow.
 *
 * @param callable(int, int): bool $enough it gets the post and the line, and says whether that is all
 */
function resurrection_feed_walk(string $tab, callable $enough): void {
    $uid = resurrection_posts_reader()[0];
    [$open, $places] = resurrection_feed_open();
    $table = db_prefix('commentary');
    $before = 4294967296;
    do {
        $lines = array_map('intval', array_column($tab === 'following'
            ? db_query('SELECT x.commentid AS n FROM ' . db_prefix('account_follows') . ' AS f JOIN ' . $table . ' AS x ON x.author=f.followed AND x.parent=0 WHERE f.follower=? AND x.commentid<? ORDER BY x.commentid DESC LIMIT ?', true, [$uid, $before, RESURRECTION_FEED_STEP])
            : db_query('(SELECT commentid AS n FROM ' . $table . ' WHERE answered=? AND commentid<? ORDER BY commentid DESC LIMIT ?) UNION (SELECT commentid AS n FROM ' . db_prefix('commentary_names') . ' WHERE acctid=? AND commentid<? ORDER BY commentid DESC LIMIT ?) ORDER BY n DESC LIMIT ?',
                true, [$uid, $before, RESURRECTION_FEED_STEP, $uid, $before, RESURRECTION_FEED_STEP, RESURRECTION_FEED_STEP]), 'n'));
        if ($lines === []) return;
        $before = $lines[count($lines) - 1];
        foreach (db_query('SELECT c.commentid, c.parent FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.commentid IN (' . resurrection_posts_marks($lines) . ') AND ' . $open . ($tab === 'following' ? '' : ' AND c.author<>?')
            . ' ORDER BY c.commentid DESC', true, [...resurrection_posts_reader(), ...$lines, ...$places, ...($tab === 'following' ? [] : [$uid])]) as $line) {
            if ($enough((int)$line['parent'] ?: (int)$line['commentid'], (int)$line['commentid'])) return;
        }
    } while (count($lines) === RESURRECTION_FEED_STEP);
}

/**
 * The condition of a tab whose posts stand in the order they were said, with its values: Everyone's and Yours.
 *
 * @return array{0: string, 1: list<int|string>}
 */
function resurrection_feed_condition(string $tab): array {
    [$open, $places] = resurrection_feed_open();
    return $tab === 'yours' ? ['c.author=? AND c.parent=0 AND ' . $open, [resurrection_posts_reader()[0], ...$places]] : [RESURRECTION_POSTS_ALONE . ' AND ' . $open, $places];
}

/**
 * A page of a tab: its posts, the newest first, and of Replies the one with the newest line for the player, each once. A page that isn't there is the last one.
 *
 * @return array{page: int, older: bool, rows: list<array<string, mixed>>, newest: int} newest is the highest line for the player on Replies' first page
 */
function resurrection_feed_list(string $tab, int $page): array {
    if ($tab === 'following' || $tab === 'replies') {
        $posts = [];
        $newest = 0;
        // One more than the page has says whether an older page follows.
        $most = $page * RESURRECTION_FEED_PAGE + 1;
        resurrection_feed_walk($tab, static function (int $post, int $line) use (&$posts, &$newest, $most): bool {
            if ($newest === 0) $newest = $line;
            $posts[$post] = true;
            return count($posts) >= $most;
        });
        $posts = array_keys($posts);
        $page = min($page, max(1, (int)ceil(count($posts) / RESURRECTION_FEED_PAGE)));
        $shown = array_slice($posts, ($page - 1) * RESURRECTION_FEED_PAGE, RESURRECTION_FEED_PAGE);
        $rows = $shown === [] ? [] : array_column(resurrection_posts_read('c.commentid IN (' . resurrection_posts_marks($shown) . ')', $shown), null, 'commentid');
        $rows = array_values(array_filter(array_map(static fn (int $post): ?array => $rows[$post] ?? null, $shown)));
        return ['page' => $page, 'older' => count($posts) > $page * RESURRECTION_FEED_PAGE, 'rows' => $rows, 'newest' => $tab === 'replies' && $page === 1 ? $newest : 0];
    }
    [$condition, $values] = resurrection_feed_condition($tab);
    $read = static fn (int $page): array => resurrection_posts_read($condition . ' ORDER BY c.commentid DESC LIMIT ? OFFSET ?', [...$values, RESURRECTION_FEED_PAGE + 1, ($page - 1) * RESURRECTION_FEED_PAGE]);
    $rows = $read($page);
    if ($rows === [] && $page > 1) {
        // All of them are counted only for a page that isn't there.
        $all = (int)db_query('SELECT COUNT(*) AS n FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . $condition, true, [...resurrection_posts_reader(), ...$values])[0]['n'];
        $page = max(1, (int)ceil($all / RESURRECTION_FEED_PAGE));
        $rows = $read($page);
    }
    return ['page' => $page, 'older' => count($rows) > RESURRECTION_FEED_PAGE, 'rows' => array_slice($rows, 0, RESURRECTION_FEED_PAGE), 'newest' => 0];
}

/**
 * Where a post stands in a tab, or where the next older one does, where it isn't there any more.
 *
 * @return array{page: int, post: int}|null null where there is none
 */
function resurrection_feed_where(string $tab, int $post): ?array {
    if ($tab === 'following' || $tab === 'replies') {
        $posts = [];
        resurrection_feed_walk($tab, static function (int $shown) use (&$posts, $post, $tab): bool {
            $posts[$shown] = true;
            // Replies stands in the order of its answers, so there one that is gone has no next one.
            return $shown === $post || ($tab === 'following' && $shown < $post);
        });
        $last = array_key_last($posts);
        return $last === null || ($last !== $post && ($tab === 'replies' || $last > $post)) ? null : ['page' => intdiv(count($posts) - 1, RESURRECTION_FEED_PAGE) + 1, 'post' => $last];
    }
    [$condition, $values] = resurrection_feed_condition($tab);
    $from = resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . $condition;
    $there = db_query('SELECT c.commentid FROM ' . $from . ' AND c.commentid<=? ORDER BY c.commentid DESC LIMIT 1', true, [...resurrection_posts_reader(), ...$values, $post])[0] ?? null;
    if ($there === null) return null;
    $newer = (int)db_query('SELECT COUNT(*) AS n FROM ' . $from . ' AND c.commentid>?', true, [...resurrection_posts_reader(), ...$values, (int)$there['commentid']])[0]['n'];
    return ['page' => intdiv($newer, RESURRECTION_FEED_PAGE) + 1, 'post' => (int)$there['commentid']];
}

/**
 * The players one follows, or those one blocks, by name, 25 to a page, a locked one too, so that they can be taken back: the signed-in player's own.
 *
 * @return array{page: int, pages: int, rows: list<array<string, mixed>>}
 */
function resurrection_feed_players(bool $blocked, int $page): array {
    $uid = resurrection_posts_reader()[0];
    $from = $blocked ? db_prefix('account_blocks') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.blocked WHERE f.blocker=?' : db_prefix('account_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=?';
    $pages = max(1, (int)ceil((int)db_query('SELECT COUNT(*) AS n FROM ' . $from, true, [$uid])[0]['n'] / RESURRECTION_FEED_PAGE));
    $page = max(1, min($page, $pages));
    return ['page' => $page, 'pages' => $pages,
        'rows' => array_values(db_query('SELECT a.acctid,a.name,a.title,a.ctitle,a.race FROM ' . $from . ' ORDER BY a.name,a.acctid LIMIT ? OFFSET ?', true, [$uid, RESURRECTION_FEED_PAGE, ($page - 1) * RESURRECTION_FEED_PAGE]))];
}

// ---------------------------------------------------------------------------------------------------------------------
// What a press leads to.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * On the feed a line of a closed place is one that isn't there, whatever this session was shown elsewhere: its press is refused as one on a line that is
 * gone.
 */
function resurrection_feed_public_line(string $what, int $id): void {
    $section = resurrection_talk_pressed_line((string)$id)['section'];
    // For one that isn't there at all each press has its own answer, but for "See All", which does nothing.
    if ($what === 'all' ? $section !== null && resurrection_public_place($section) && resurrection_post_seen($id) !== null : $section === null || resurrection_public_place($section)) return;
    $typed = $what === 'reply' ? ($_POST['reply'] ?? null) : ($_POST['reason'] ?? null);
    $refused = RESURRECTION_TALK_REFUSALS[match ($what) { 'unlike', 'all' => 'like', default => $what }]['gone'];
    resurrection_talk_refused(404, $refused, is_string($typed) && trim($typed) !== '' ? [[$what === 'reply' ? 'Your reply, not posted:' : 'Your reason, not sent:', $typed, $what !== 'reply']] : []);
}

/**
 * The feed again after a press, by a redirect: the same tab, at the page the line's post stands on now, and at the line; where it is gone, at the next older
 * one; and with none, at the top. Neither the line nor what was pressed is in the address: what to open is kept in the session for the page after this one.
 * With $open every reply to the post is shown, and so they are where the line wouldn't show without.
 */
function resurrection_feed_back(int $line = 0, bool $open = false): never {
    $at = resurrection_feed_pressed();
    $shown = 0;
    $all = 0;
    if ($line > 0 && $at['tab'] !== 'blocked') {
        $row = resurrection_post_seen($line);
        $post = $row === null ? $line : ((int)$row['parent'] ?: $line);
        $where = $at['tab'] === 'player' ? resurrection_page_where($at, $post) : resurrection_feed_where($at['tab'], $post);
        if ($where !== null) {
            $at['page'] = $where['page'];
            $shown = $where['post'] === $post ? $line : $where['post'];
            if ($where['post'] === $post) {
                if ($open || ($_POST['all'] ?? '') === (string)$post) $all = $post;
                elseif ($post !== $line && !in_array($line, array_map(static fn (array $reply): int => (int)$reply['commentid'], resurrection_posts_hanging([$post])['replies'][$post] ?? []), true)) $all = $post;
            }
        }
    }
    resurrection_feed_keep($at, $shown, $all);
    header('Location: ' . resurrection_feed_url($at) . '#' . RESURRECTION_FEED_AT, true, 303);
    exit;
}

/**
 * What the next page of this session opens at, when it is this tab and page.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 */
function resurrection_feed_keep(array $at, int $line, int $all): void {
    global $session;
    $_SESSION['feed_opens'] = ['account' => (int)$session['user']['acctid'], 'request' => (int)($session['counter'] ?? 0), 'at' => $at, 'line' => $line, 'all' => $all];
}

/**
 * What was kept for this page: the line it opens at and the post whose replies are all shown, 0 for none. It is kept on for the same page asked for
 * again, so that a reload shows the same.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @return array{0: int, 1: int}
 */
function resurrection_feed_opens(array $at): array {
    global $session;
    $kept = $_SESSION['feed_opens'] ?? null;
    unset($_SESSION['feed_opens']);
    if (!is_array($kept) || $kept['account'] !== (int)$session['user']['acctid'] || $kept['request'] + 1 !== (int)($session['counter'] ?? 0) || $kept['at'] !== $at) return [0, 0];
    resurrection_feed_keep($at, $kept['line'], $kept['all']);
    return [$kept['line'], $kept['all']];
}

/** What the box's form carries: its token, used once, the place, and the tab, for the way back from a refusal. */
function resurrection_feed_box_fields(string $section): string {
    global $session;
    require_once __DIR__ . '/player_mutation.php';
    return resurrection_action_fields('feed-post', (string)(int)$session['user']['acctid']) . resurrection_post_hidden(['section' => $section] + resurrection_feed_fields($GLOBALS['resurrection_feed_page']));
}

/**
 * Takes the box's token, and gives it, so that a refused line can leave it. A form that was sent already, or comes from a page that is out of date, is refused
 * with its words kept.
 *
 * @param list<array{0: string, 1: string}> $kept
 * @return array<string, string>
 */
function resurrection_feed_token(array $kept): array {
    global $session;
    require_once __DIR__ . '/player_mutation.php';
    $token = $_SESSION['actions']['feed-post'] ?? [];
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, 'feed-post', (string)(int)$session['user']['acctid'], $_POST['action_token'] ?? null);
    } catch (DomainException) {
        resurrection_talk_refused(409, 'Your comment was not posted: the page you wrote it on is out of date. Go back to it and send it again. Nothing was changed.', $kept);
    }
    return $token;
}

/** @param array<string, string> $token resurrection_feed_token()'s */
function resurrection_feed_token_back(array $token): void {
    $_SESSION['actions']['feed-post'] = $token;
}

/** A line was taken from the feed's box: Everyone again, at the top, by a redirect. Nothing typed and a line said twice in a row are told of as at a place. */
function resurrection_feed_posted(): never {
    global $emptypost, $doublepost;
    if ($doublepost) resurrection_talk_say(RESURRECTION_FEED, (string)translate_inline('Double post?'));
    elseif ($emptypost) resurrection_talk_say(RESURRECTION_FEED, (string)translate_inline('Well, they say silence is a virtue.'));
    unset($_SESSION['feed_opens']);
    header('Location: ' . RESURRECTION_FEED_ADDRESS, true, 303);
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/** The feed of a visitor, or of a player whose session ran out, with what was typed: Mail's answer, in the feed's words. */
function resurrection_feed_signed_out(): never {
    $kept = [];
    foreach (['insertcommentary' => 'Your comment, not posted:', 'reply' => 'Your reply, not posted:', 'reason' => 'Your reason, not sent:'] as $name => $label) {
        if (is_string($_POST[$name] ?? null) && trim($_POST[$name]) !== '') $kept[] = [$label, $_POST[$name]];
    }
    resurrection_refuse_paper(403, 'The feed requires authentication.', "The Crier's Board", "You're signed out. Log in to read the board.", ['Go to the Login', 'index.php'], $kept, false);
}

/** A form of the feed that is too old: its answer in the feed's own frame, with what was typed. */
function resurrection_feed_too_old(): never {
    $kept = [];
    foreach (['insertcommentary' => 'Your comment, not posted:', 'reply' => 'Your reply, not posted:', 'reason' => 'Your reason, not sent:'] as $name => $label) {
        if (is_string($_POST[$name] ?? null) && trim($_POST[$name]) !== '') $kept[] = [$label, $_POST[$name], $name === 'reason'];
    }
    resurrection_talk_refused(403, RESURRECTION_OLD_FORM, $kept);
}

/** A page of the feed: the box, the four tabs, the open one's posts and the foot; or the players one blocked. */
function resurrection_feed_show(): never {
    global $session;
    $at = $GLOBALS['resurrection_feed_page'];
    header('Cache-Control: no-store');
    if ($at['tab'] === 'blocked') resurrection_feed_blocked($at);
    paper_header("The Crier's Board");
    resurrection_paper_picture();
    $dead = empty($session['user']['alive']);
    // What the last one seen was, before this page marks the newest: a post with a new reply shows all of its replies.
    $seen = $at['tab'] === 'replies' ? resurrection_replies_seen() : 0;
    $list = resurrection_feed_list($at['tab'], $at['page']);
    $at['page'] = $list['page'];
    [$line, $all] = resurrection_feed_opens($at);
    $ids = array_map('intval', array_column($list['rows'], 'commentid'));
    $open = $all > 0 ? [$all] : [];
    if ($at['tab'] === 'replies') {
        array_push($open, ...resurrection_feed_answered($ids, $list['newest'] > $seen ? $seen : null));
        if ($list['newest'] > $seen) resurrection_replies_read($list['newest']);
    }
    $view = resurrection_feed_view($at, $dead);
    $posts = resurrection_posts_heard(resurrection_posts_built($list['rows'], resurrection_posts_hanging($ids, $open, true), $view));
    $players = $at['tab'] === 'following' ? resurrection_feed_players(false, $at['players']) : null;
    if ($players !== null) $at['players'] = $players['page'];
    $GLOBALS['resurrection_feed_page'] = $at;
    $_SESSION['feed_left'] = ['account' => (int)$session['user']['acctid'], 'at' => $at];
    resurrection_talk_grant('feed', RESURRECTION_FEED);
    resurrection_talk_grant('talk', RESURRECTION_FEED);

    output_notl('`0');
    // What the last press did stands where the page opens: over its post, and with none there, over the box.
    $shown = false;
    $items = '';
    $told = [];
    foreach ($posts as $post) {
        $speaks = resurrection_feed_speaks($post['section'], $dead);
        $told[$post['id']] = resurrection_post_told($post['now'], $speaks);
        $items .= resurrection_feed_opened(resurrection_post_item($post, $view, $speaks), $line, $shown);
    }
    if (!$shown) rawoutput("<span id='" . RESURRECTION_FEED_AT . "'></span>" . resurrection_feed_said());
    resurrection_feed_box($dead);
    rawoutput(resurrection_talk_form(RESURRECTION_FEED, $at['page'], $all, resurrection_feed_fields($at)));
    resurrection_feed_tabs($at['tab']);
    $followed = $players === null || $players['rows'] !== [];
    rawoutput(resurrection_feed_posts($at, $items, $told));
    if ($items === '') rawoutput("<div class='rz-feed-none'>" . resurrection_feed_none($at['tab'], $followed) . '</div>');
    $pages = [];
    if ($list['older']) $pages[] = [(string)translate_inline('Older'), resurrection_feed_url(['page' => $at['page'] + 1] + $at)];
    if ($at['page'] > 1) $pages[] = [(string)translate_inline('Newer'), resurrection_feed_url(['page' => $at['page'] - 1] + $at)];
    rawoutput(resurrection_talk_foot($pages, [(string)translate_inline('Refresh'), resurrection_feed_url($at)]));
    if ($players !== null && $followed) {
        rawoutput("<h2 class='rz-feed-head'>" . resurrection_comment_attribute((string)translate_inline('Players You Follow')) . '</h2>'
            . resurrection_feed_people($players, false, $view, $at));
    }
    if ($at['tab'] === 'everyone') resurrection_feed_story();
    rawoutput(resurrection_player_links([[RESURRECTION_FEED_BLOCKED, (string)translate_inline('Players You Blocked')]]));
    resurrection_way_out('badnav.php', 'The Game');
    paper_footer();
    exit;
}

/**
 * Players You Blocked: the signed-in player's own list, by name, each with Unblock and no link.
 *
 * @param array{tab: string, page: int, players: int} $at
 */
function resurrection_feed_blocked(array $at): never {
    global $session;
    paper_header('Players You Blocked');
    $players = resurrection_feed_players(true, $at['page']);
    $at['page'] = $players['page'];
    $GLOBALS['resurrection_feed_page'] = $at;
    $_SESSION['feed_left'] = ['account' => (int)$session['user']['acctid'], 'at' => $at];
    output_notl('`0');
    rawoutput("<span id='" . RESURRECTION_FEED_AT . "'></span>" . resurrection_feed_said() . resurrection_talk_form(RESURRECTION_FEED, $at['page'], 0, resurrection_feed_fields($at)));
    if ($players['rows'] === []) rawoutput("<p class='rz-empty'>" . resurrection_comment_attribute((string)translate_inline('You have not blocked anyone.')) . '</p>');
    else rawoutput(resurrection_feed_people($players, true, resurrection_feed_view($at, false), $at));
    resurrection_way_out(RESURRECTION_FEED_ADDRESS, "The Crier's Board");
    paper_footer();
    exit;
}

/**
 * How the feed draws a post.
 *
 * @param array{tab: string, page: int, players: int} $at
 * @return array<string, mixed>
 */
function resurrection_feed_view(array $at, bool $dead): array {
    return resurrection_post_view(RESURRECTION_FEED, RESURRECTION_PAGE_FROM['feed'], false, '', RESURRECTION_FEED_ADDRESS, ['places' => resurrection_feed_places(), 'fields' => resurrection_feed_fields($at), 'dead' => $dead, 'names' => $at['tab'] === 'replies']);
}

/** Whether the reader may answer what was said at a place: the living, where no module mutes them. Each place is asked once. */
function resurrection_feed_speaks(string $section, bool $dead): bool {
    static $speaks = [];
    if ($dead) return false;
    return $speaks[strtolower($section)] ??= resurrection_may_speak($section) && resurrection_talk_muted($section) === null;
}

/**
 * Of these posts in Replies, those that show all of their replies: the signed-in player's own with one they have not seen, later than $seen, or with null none of these;
 * and every post with a reply that names them (maintenance task 100), so that it is in sight.
 *
 * @param list<int> $posts
 * @return list<int>
 */
function resurrection_feed_answered(array $posts, ?int $seen): array {
    if ($posts === []) return [];
    $uid = resurrection_posts_reader()[0];
    return array_map('intval', array_column(db_query('SELECT DISTINCT c.parent FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.parent IN (' . resurrection_posts_marks($posts) . ') AND c.author<>? AND ((c.answered=? AND c.commentid>?)'
        . ' OR EXISTS (SELECT 1 FROM ' . db_prefix('commentary_names') . ' AS n WHERE n.commentid=c.commentid AND n.acctid=?))', true, [...resurrection_posts_reader(), ...$posts, $uid, $uid, $seen ?? PHP_INT_MAX, $uid]), 'parent'));
}

/**
 * A post's item where the page opens at it, or at a reply under it: what the last press did stands over it, and with nothing said the mark to open at stands at the line.
 *
 * @param bool $shown whether one was opened already; true once this one is
 */
function resurrection_feed_opened(string $item, int $line, bool &$shown): string {
    $own = "id='rz-line-" . $line . "'>";
    if ($shown || $line < 1 || !str_contains($item, $own)) return $item;
    $shown = true;
    $said = resurrection_feed_said();
    return $said !== '' ? "<li class='rz-feed-said' id='" . RESURRECTION_FEED_AT . "'>" . $said . '</li>' . $item : str_replace($own, $own . "<span id='" . RESURRECTION_FEED_AT . "'></span>", $item);
}

/** What the last press here did, with the button that takes it back; '' for none. */
function resurrection_feed_said(): string {
    $said = resurrection_talk_said_taken(resurrection_feed_name());
    if ($said === null) return '';
    $button = $said['button'] === null ? '' : resurrection_post_button(['section' => resurrection_feed_name()], $said['button'][0], resurrection_comment_attribute($said['button'][1]), sprintf(" class='%s'", resurrection_button_class()));
    return "<div class='rz-boardline' role='status'><span>" . resurrection_comment_attribute($said['words']) . '</span>' . $button . '</div>';
}

/** The box, talkform()'s, for the place the player stands at; what a module says to one it mutes there; and for the dead a line. */
function resurrection_feed_box(bool $dead): void {
    if ($dead) {
        rawoutput("<p class='rz-talk-label rz-feed-dead'>" . resurrection_comment_attribute((string)translate_inline(RESURRECTION_FEED_DEAD['box'])) . '</p>');
        return;
    }
    $section = resurrection_feed_stand();
    $muted = resurrection_talk_muted($section, $printed);
    rawoutput((string)$printed);
    if ($muted !== null) return;
    $place = "<b>" . resurrection_comment_attribute(resurrection_feed_places()[strtolower($section)] ?? $section) . '</b>';
    rawoutput("<div class='rz-feedbox'><label for='inputinsertcommentary'>" . str_replace('%s', $place, resurrection_comment_attribute((string)translate_inline('Say something from %s'))) . '</label>');
    $box = $_SESSION['commentary_sections'][$section] ?? ['talkline' => 'says', 'schema' => false];
    talkform($section, $box['talkline'], RESURRECTION_FEED_PAGE, $box['schema']);
    rawoutput('</div>');
}

/** The four tabs, the open one marked for a screen reader too. Replies has how many are new, as the button has. */
function resurrection_feed_tabs(string $current): void {
    $html = '';
    $new = resurrection_feed_new();
    foreach (RESURRECTION_FEED_TABS as $tab => [$words, $address]) {
        $count = $tab !== 'replies' || $new < 1 ? '' : "<span class='rz-badge' aria-hidden='true'>" . $new . "</span><span class='rz-sr'>, " . resurrection_comment_attribute((string)sprintf_translate('%s new', $new)) . '</span>';
        $html .= "<a class='button' href='" . $address . "'" . ($tab === $current ? " aria-current='page'" : '') . '><span>' . resurrection_comment_attribute((string)translate_inline($words)) . '</span>' . $count . '</a>';
    }
    rawoutput("<nav class='rz-boardtabs rz-feedtabs' aria-label='" . resurrection_comment_attribute((string)translate_inline('Posts')) . "'>" . $html . '</nav>');
}

/**
 * The list of the posts, with what its script needs: where it asks, by which tab and page, of whose page and from where, and how ages are said. It is there with no
 * post in it too, so that the first one comes in.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @param array<int, string> $told what each post is like, by its number
 */
function resurrection_feed_posts(array $at, string $items, array $told): string {
    return "<ul class='rz-comments rz-posts' data-rz-talk='chatfeed.php' data-rz-feed='chatfeed.php' data-rz-feed-tab='" . $at['tab'] . "' data-rz-feed-page='" . $at['page'] . "'"
        . ($at['tab'] === 'player' ? " data-rz-feed-player='" . $at['player'] . "' data-rz-feed-from='" . $at['from'] . "'" : '') . " data-rz-feed-after='" . ($told === [] ? 0 : max(array_keys($told))) . "' data-rz-feed-limit='" . RESURRECTION_FEED_PAGE . "'"
        . resurrection_comment_ago_words() . resurrection_comment_feed_words((string)translate_inline('Refresh'), resurrection_feed_url($at), $told) . '>' . $items . '</ul>';
}

/** What a tab without a post says: Barnaby's words on Everyone and Following, as he says them on the board. */
function resurrection_feed_none(string $tab, bool $followed): string {
    if ($tab === 'replies') return "<p class='rz-empty'>" . resurrection_comment_attribute((string)translate_inline('Nobody has replied to you or named you yet.')) . '</p>';
    if ($tab === 'yours') return "<p class='rz-empty'>" . resurrection_comment_attribute((string)translate_inline("You haven't said anything in the open yet.")) . '</p>';
    return '<p>' . resurrection_appoencode_closed((string)translate_inline($followed ? "`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0"
        : "`&\"Nobody you're listening for yet,\"`7 Barnaby says. `&\"Find a name you like on the board and follow it. I'll do the shouting.\"`0")) . '</p>';
}

/**
 * The players one follows, each with Unfollow and a link to their page that sends no referrer, or those one blocked, each with Unblock; and the pages of them.
 *
 * @param array{page: int, pages: int, rows: list<array<string, mixed>>} $players
 * @param array<string, mixed> $view
 * @param array{tab: string, page: int, players: int} $at
 */
function resurrection_feed_people(array $players, bool $blocked, array $view, array $at): string {
    $rows = [];
    foreach ($players['rows'] as $player) {
        $id = (int)$player['acctid'];
        $words = resurrection_comment_attribute((string)translate_inline($blocked ? 'Unblock' : 'Unfollow'));
        $rows[] = resurrection_player_row(['acctid' => $id, 'name' => (string)$player['name'], 'race' => $player['race'], 'line' => [],
            'do' => resurrection_post_button($view, ($blocked ? 'unblock:' : 'unfollow:') . $id, $words, " class='" . resurrection_button_class() . "' aria-label='" . $words . ' ' . resurrection_comment_attribute(resurrection_post_name($player)) . "'")]
            + ($blocked ? [] : ['link' => resurrection_page_address($id, RESURRECTION_PAGE_FROM['feed']), 'quiet' => true]));
    }
    $pager = '';
    foreach (['Next' => $players['page'] + 1, 'Previous' => $players['page'] - 1] as $words => $page) {
        if ($page < 1 || $page > $players['pages']) continue;
        $pager .= "<a class='button' href='" . resurrection_comment_attribute(resurrection_feed_url([$blocked ? 'page' : 'players' => $page] + $at)) . "'>" . resurrection_comment_attribute((string)translate_inline($words)) . '</a>';
    }
    return resurrection_player_rows($rows) . ($pager === '' ? '' : "<nav class='rz-pager' aria-label='" . resurrection_comment_attribute((string)translate_inline($blocked ? 'Players you blocked, pages' : 'Players you follow, pages')) . "'>" . $pager . '</nav>');
}

/** Barnaby's story, whole, as The Crier's Board tells it (criersboard_story()), in the page's text color; his name keeps its own. */
function resurrection_feed_story(): void {
    $words = (string)translate("`7A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, and in one case stabbed there with a fork. Beside it, `^Barnaby Wick`7, the town crier, clears a throat that has been cleared ten thousand times.`n`n`&\"Hear ye,\"`7 he says, mostly out of habit. `&\"Pin it short, pin it true, and I'll cry it to anyone who cares to listen.\"`0");
    $words = (string)preg_replace('/`\^(Barnaby[^`]*)`7/', "\x01\$1\x02", $words);
    $words = str_replace(["\x01", "\x02"], ['`^', '`0'], resurrection_village_plain($words));
    rawoutput("<div class='rz-shop-story'>" . (string)tlbutton_clear() . resurrection_appoencode_closed(holidayize($words, 'output')) . '</div>');
}

// ---------------------------------------------------------------------------------------------------------------------
// What the page's script asks (chatfeed.php; resurrection_commentary_feed(), lib/commentary.php).
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The chat feed's answer for the feed, as for a place: with the same ten seconds between two answers, the same grant and the same stops. It is asked by a POST with
 * the form token, so that no address names a post. Its fields are 'feed', the tab, 'page', 'after', 'posts', 'told' and 'open' as a place's question has them, or
 * 'all', a post whose every reply is asked for.
 *
 * New posts come in on the first page of Everyone and of Following; on every tab the posts shown keep their hearts, counts and replies. 'gone' are the named ones
 * that don't stand in this tab for this player, whatever the reason.
 *
 * A player's page asks the same (maintenance task 98), with 'feed' as 'player', 'player', whose page it is, and 'from', where its way back leads: no post comes
 * in there by itself.
 *
 * @param array<mixed> $post the request's body
 * @param callable(int, string, array<string, string>): array{status: int, headers: array<string, string>, body: array<string, mixed>} $refuse
 * @param callable(array<string, mixed>): array{status: int, headers: array<string, string>, body: array<string, mixed>} $answer
 * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
 */
function resurrection_feed_answer(array $post, callable $refuse, callable $answer): array {
    global $session;
    $of = ($post['feed'] ?? null) === 'player';
    if (!$of && (!is_string($post['feed'] ?? null) || !isset(RESURRECTION_FEED_TABS[$post['feed']]))) return $refuse(400, 'Invalid request.', []);
    if ($of) require_once __DIR__ . '/player_page.php';
    $at = $of ? resurrection_page_asked(['char' => $post['player'] ?? null, 'page' => $post['page'] ?? null, 'from' => $post['from'] ?? null])
        : resurrection_feed_asked(['tab' => $post['feed'], 'page' => $post['page'] ?? null, 'players' => $post['players'] ?? null]);
    if ($of && $at['player'] === 0) return $refuse(400, 'Invalid request.', []);
    $tab = $at['tab'];
    $name = $of ? RESURRECTION_PLAYER_PAGE : RESURRECTION_FEED;
    $asked = resurrection_commentary_feed_asked($post);
    if ($asked === null) return $refuse(400, 'Invalid request.', []);
    ['all' => $all, 'after' => $after, 'posts' => $posts, 'open' => $open, 'told' => $told] = $asked;
    if (!resurrection_talk_granted($all === null ? 'feed' : 'talk', $name)) return $refuse(403, 'Not available.', []);
    if ($all === null) {
        $wait = resurrection_commentary_feed_wait($name);
        if ($wait > 0) return $refuse(429, 'Too soon.', ['Retry-After' => (string)$wait]);
    }
    $dead = empty($session['user']['alive']);
    tlschema('commentary');
    $view = $of ? resurrection_page_view($at, $dead, resurrection_page_pinned($at['player'])) : resurrection_feed_view($at, $dead);
    $rows = [];
    $more = false;
    if ($all === null && $at['page'] === 1 && in_array($tab, ['everyone', 'following'], true)) {
        $new = resurrection_feed_newer($tab, $after, RESURRECTION_COMMENTARY_FEED_ROWS + 1);
        // With more than an answer holds the page says that they wait, and shows none.
        $more = count($new) > RESURRECTION_COMMENTARY_FEED_ROWS;
        if (!$more) $rows = $new;
    }
    $there = $of ? resurrection_page_there($at['player'], $posts) : resurrection_feed_there($tab, $posts);
    if ($all !== null && $there === []) return $refuse(404, 'Not available.', []);
    // As on the page: a reply that names the player is in sight.
    if ($tab === 'replies') array_push($open, ...resurrection_feed_answered(array_keys($there), null));
    $hanging = resurrection_posts_hanging(array_values(array_unique([...array_map('intval', array_column($rows, 'commentid')), ...array_keys($there)])), $open, true);
    $came = [];
    foreach (resurrection_posts_heard(resurrection_posts_built($rows, $hanging, $view)) as $drawn) $came[] = resurrection_commentary_feed_row($drawn, $view, resurrection_feed_speaks($drawn['section'], $dead));
    $standing = resurrection_commentary_feed_standing($there, $all === null ? $told : [], $hanging, $view, static fn (string $section): bool => resurrection_feed_speaks($section, $dead));
    tlschema();
    if ($all !== null) return $answer($standing[0]);
    return $answer(['rows' => $came, 'posts' => $standing, 'gone' => array_values(array_diff($posts, array_keys($there))), 'more' => $more, 'now' => time()]);
}

/**
 * The posts of a tab that came after one, the oldest first, at most $most.
 *
 * @return list<array<string, mixed>>
 */
function resurrection_feed_newer(string $tab, int $after, int $most): array {
    if ($tab === 'following') {
        $new = [];
        resurrection_feed_walk($tab, static function (int $post) use (&$new, $after, $most): bool {
            if ($post <= $after) return true;
            $new[] = $post;
            return count($new) >= $most;
        });
        return $new === [] ? [] : resurrection_posts_read('c.commentid IN (' . resurrection_posts_marks($new) . ') ORDER BY c.commentid', $new);
    }
    [$condition, $values] = resurrection_feed_condition($tab);
    return resurrection_posts_read($condition . ' AND c.commentid>? ORDER BY c.commentid LIMIT ?', [...$values, $after, $most]);
}

/**
 * Of the posts a page names, those that stand in its tab for the signed-in player: what resurrection_commentary_feed_standing() asks of each.
 *
 * @param list<int> $posts
 * @return array<int, array{section: string, comment: string}>
 */
function resurrection_feed_there(string $tab, array $posts): array {
    if ($posts === []) return [];
    $uid = resurrection_posts_reader()[0];
    [$open, $places] = resurrection_feed_open();
    // In Replies their own, and since maintenance task 100 somebody else's that names them or has a reply that does.
    $named = $tab === 'replies' ? resurrection_feed_answered($posts, null) : [];
    [$whose, $who] = match ($tab) {
        'following' => [' AND EXISTS (SELECT 1 FROM ' . db_prefix('account_follows') . ' AS f WHERE f.follower=? AND f.followed=c.author)', [$uid]],
        'replies' => [' AND (c.author=? OR c.commentid IN (' . resurrection_posts_marks([0, ...$named]) . ') OR EXISTS (SELECT 1 FROM ' . db_prefix('commentary_names') . ' AS n WHERE n.commentid=c.commentid AND n.acctid=?))', [$uid, 0, ...$named, $uid]],
        'yours' => [' AND c.author=?', [$uid]],
        default => ['', []],
    };
    $there = [];
    foreach (db_query('SELECT c.commentid, c.section, c.comment FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.commentid IN (' . resurrection_posts_marks($posts) . ') AND c.parent=0 AND ' . $open . $whose, true,
        [...resurrection_posts_reader(), ...$posts, ...$places, ...$who]) as $row) $there[(int)$row['commentid']] = ['section' => (string)$row['section'], 'comment' => (string)$row['comment']];
    return $there;
}
