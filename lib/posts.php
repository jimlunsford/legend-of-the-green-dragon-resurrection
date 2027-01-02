<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * What players say, for the one feed (maintenance task 95; docs/history/maintenance/MAINT95-20270101.md; CLAUDE.md, "The one feed").
 *
 * A line is a row of commentary. A post is a line that answers nothing (its parent is 0); a reply is a line that answers a post.
 *
 * - What a player sees of it is one rule, in SQL, written once (resurrection_posts_shown(), on resurrection_posts_from()). Every query that
 *   shows a player lines, or counts them for one, uses it. The staff's lists show every line.
 * - Which places are public, and who may act on what is said at a place and who may speak there, are asked here alone.
 * - The actions (answer, like, take down, report, follow, block) are each one transaction. Each takes its locks in one order, accounts by
 *   their number and then lines by theirs, and gives back what it did or the kind of refusal, with its HTTP status: ['result' => ...,
 *   'status' => ...]. None says a sentence: the words are the pages' (resurrection_talk_press(), lib/commentary.php). How a post is drawn is
 *   lib/post_view.php's.
 * - A line that isn't there, one staff deleted, one hidden by a lock or a block and one at a place that was not shown to this player get one
 *   answer, 'gone', so that nobody can tell which it was. So do a player who isn't there, one who is locked and one in a block with this one.
 * - Whom a player follows, blocks or reported is theirs alone: it goes into no log, no cache and no answer but their own. The functions here
 *   that ask for it ask for the signed-in player.
 *
 * It is The Crier's Board's (modules/criersboard.php), made for the core; each piece names its own there, and where that came from Bonumark
 * Stream (https://bonumark.org/, 0.8.11, commit 3e97e35), its file. Nothing is shared with either at run time.
 */

/** The most replies to a post; the next is refused. */
const RESURRECTION_POST_REPLIES = 50;
/** The most players one player follows, and the most one blocks; the next is refused. */
const RESURRECTION_FOLLOWS = 500;
const RESURRECTION_BLOCKS = 500;
/** The most open reports one player holds; the next is refused. */
const RESURRECTION_REPORTS = 20;
/** The longest reason of a report, in characters as typed. */
const RESURRECTION_REPORT_REASON = 100;

// ---------------------------------------------------------------------------------------------------------------------
// What a player sees.
// ---------------------------------------------------------------------------------------------------------------------

/** The feed itself (lib/feed.php), where a place's section stands for a place: the name of its form, its grants and its tokens. No line is said there. */
const RESURRECTION_FEED = '__feed__';

/** And a player's page (lib/player_page.php, maintenance task 98), whose posts are the feed's too. */
const RESURRECTION_PLAYER_PAGE = '__page__';

/** Where a block hides lines, a condition on a line (c): everywhere but in Staff Chat and a petition's notes, where the staff work together. */
const RESURRECTION_POST_BLOCKS = "c.section<>'superuser' AND c.section NOT REGEXP '^pet-[0-9]+$'";

/**
 * Posts alone, for a query that shows no replies. It isn't c.parent=0: nearly every line is a post, and MariaDB would look them all up by the key
 * on parent, and then sort them, where the page needs the newest few of one place (34,000 lines: 70 ms, and 2 ms so).
 */
const RESURRECTION_POSTS_ALONE = 'c.parent+0=0';

/** The tables of the rule, after FROM: the lines (c) and their authors (a), the post a reply answers (o) and that post's author (b). */
function resurrection_posts_from(): string {
    return db_prefix('commentary') . ' AS c LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=c.author LEFT JOIN ' . db_prefix('commentary') . ' AS o ON o.commentid=c.parent LEFT JOIN '
        . db_prefix('accounts') . ' AS b ON b.acctid=o.author';
}

/**
 * The one rule for what a player sees, a condition on the tables of resurrection_posts_from():
 * - the line's author (a) has an account that isn't locked, or has none: the game's own line;
 * - there is no block between that author and the reader, either way, where a block hides lines (RESURRECTION_POST_BLOCKS);
 * - a reply is seen only while the post it answers (o) is: it is in the talk, its author (b) isn't locked, and there is no block between them and
 *   the reader.
 * It has four places for values, all of them the reader (resurrection_posts_reader()), so it stands first after WHERE. The board's is
 * CRIERSBOARD_SHOWN with two joins; here each block is looked for on its own, since MariaDB gave up the order of the lines for the joins (163 ms).
 */
function resurrection_posts_shown(): string {
    return '(a.locked=0 OR a.locked IS NULL)'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('account_blocks') . ' AS k WHERE k.blocker=? AND k.blocked=c.author AND ' . RESURRECTION_POST_BLOCKS . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('account_blocks') . ' AS k WHERE k.blocker=c.author AND k.blocked=? AND ' . RESURRECTION_POST_BLOCKS . ')'
        . ' AND (c.parent=0 OR (o.commentid IS NOT NULL AND (b.locked=0 OR b.locked IS NULL)'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('account_blocks') . ' AS k WHERE k.blocker=? AND k.blocked=o.author AND ' . RESURRECTION_POST_BLOCKS . ')'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . db_prefix('account_blocks') . ' AS k WHERE k.blocker=o.author AND k.blocked=? AND ' . RESURRECTION_POST_BLOCKS . ')))';
}

/**
 * The reader, as the four values of resurrection_posts_shown(): the signed-in player, or 0, whom nobody blocks, for a visitor.
 *
 * @return list<int>
 */
function resurrection_posts_reader(): array {
    global $session;
    return array_fill(0, 4, (int)($session['user']['acctid'] ?? 0));
}

/**
 * One line as the signed-in player sees it, by the rule; null for one they don't.
 *
 * @return array<string, mixed>|null its row of commentary
 */
function resurrection_post_seen(int $id): ?array {
    return db_query('SELECT c.* FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.commentid=?', true, [...resurrection_posts_reader(), $id])[0] ?? null;
}

// ---------------------------------------------------------------------------------------------------------------------
// The places.
// ---------------------------------------------------------------------------------------------------------------------

/** The game's own public places, by their sections. */
const RESURRECTION_PUBLIC_PLACES = ['village', 'inn', 'gardens', 'motd', 'waiting'];

/**
 * The eight pages without a talk of their own where a player can stand and say something in the feed (maintenance task 97), by their sections: public
 * places of the game's own. Nothing shows a talk there but the feed.
 */
const RESURRECTION_STANDING_PLACES = ['at-forest' => 'forest.php', 'at-healer' => 'healer.php', 'at-bank' => 'bank.php', 'at-weapons' => 'weapons.php', 'at-armor' => 'armor.php',
    'at-stables' => 'stables.php', 'at-training' => 'train.php', 'at-mercenaries' => 'mercenarycamp.php'];

/**
 * Their names, as the links of the game's own village have them, the forest "The Forest". A town that gives a shop a name of its own has none here: a
 * line keeps its place's section, and that is one for all towns. No module names one (commentarylocs()).
 *
 * They are the links' own texts, translated as there and without the link's key. A translator's T stands at the link, so there is none here
 * (as for a letter, translate_mail()).
 *
 * @return array<string, string>
 */
function resurrection_standing_places(): array {
    global $session;
    static $names = [];
    $kept = $session['tlanguage'] ?? null;
    $language = $kept ?? (defined('LANGUAGE') ? LANGUAGE : 'en');
    if (isset($names[$language])) return $names[$language];
    $session['tlanguage'] = $language;
    try {
        foreach (['at-forest' => ['The Forest', 'village'], 'at-healer' => ["H?Healer's Hut", 'forest'], 'at-bank' => ['B?Ye Olde Bank', 'village'], 'at-weapons' => ["W?MightyE's Weaponry", 'village'], 'at-armor' => ['A?Pegasus Armor', 'village'],
            'at-stables' => ["M?Merick's Stables`0", 'village'], 'at-training' => ["u?Bluspring's Warrior Training", 'village'], 'at-mercenaries' => ['Mercenary Camp', 'village']] as $section => [$text, $page]) {
            $names[$language][$section] = trim((string)full_sanitize((string)preg_replace('/\A.\?/su', '', (string)translate($text, $page))));
        }
    } finally {
        if ($kept === null) unset($session['tlanguage']);
        else $session['tlanguage'] = $kept;
    }
    return $names[$language];
}

/** Whether a section is one of the eight, read as the database compares one. */
function resurrection_standing_place(string $section): bool {
    return isset(RESURRECTION_STANDING_PLACES[strtolower($section)]);
}

/** The bundled modules' own: each is one only while an active module names it through the moderate hook. */
const RESURRECTION_PUBLIC_MODULE_PLACES = ['darkhorse', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll'];

/**
 * Whether a section is one of the game's closed places, which no module can open: Staff Chat, the Shades, the Rock, the Hunter's Lodge, a
 * clan's and a petition's; and the feed's own name and a player's page's, which are no places. Read as the database compares a section, in capitals or not; what a module calls by a clan's or a petition's name
 * is that one's too, as Moderation has it (resurrection_comment_theirs()).
 */
function resurrection_closed_place(string $section): bool {
    return preg_match('/\A(?:superuser|shade|veterans|hunterlodge|__feed__|__page__|(?:clan|pet)-.*)\z/is', $section) === 1;
}

/**
 * The public places, each section with its name as plain text: what is said there is in the feed. They are the game's own, the bundled
 * modules' while one that is on names them, and those another module says are public through the hook publicplaces, which takes the list and
 * gives it back with its own [section => name] added. A place that isn't here is closed: nobody has to say so. A module can't open one of
 * the game's closed places, and can't take out or rename one that is here already.
 *
 * @return array<array-key, string>
 */
function resurrection_public_places(): array {
    require_once __DIR__ . '/commentary.php';
    $plain = static fn (mixed $name, string $section): string => ($name = trim((string)full_sanitize((string)$name))) === '' ? $section : $name;
    $names = commentarylocs();
    $places = [];
    foreach ([...RESURRECTION_PUBLIC_PLACES, ...array_keys(RESURRECTION_STANDING_PLACES), ...RESURRECTION_PUBLIC_MODULE_PLACES] as $section) {
        if (isset($names[$section]) || !in_array($section, RESURRECTION_PUBLIC_MODULE_PLACES, true)) $places[$section] = $plain($names[$section] ?? '', $section);
    }
    // Read as the database compares a section, in capitals or not.
    $own = array_change_key_case($places);
    foreach (modulehook('publicplaces', $places) as $section => $name) {
        $section = (string)$section;
        if (isset($own[strtolower($section)]) || preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section) !== 1 || resurrection_closed_place($section) || !is_scalar($name)) continue;
        $places[$section] = $plain($name, $section);
    }
    return $places;
}

/**
 * The places whose talk stays until its author or the staff take it down (maintenance task 96; daily maintenance, lib/newday/newday_runonce.php, and
 * the question before its days are changed, lib/game_settings.php): the public ones, and a bundled module's own whether or not its module is on,
 * so that turning one off for a day deletes nothing. What another module calls public is kept while it says so.
 *
 * @return list<string>
 */
function resurrection_kept_places(): array {
    return array_values(array_unique([...RESURRECTION_PUBLIC_MODULE_PLACES, ...array_map('strval', array_keys(resurrection_public_places()))]));
}

/**
 * The old talk daily maintenance takes, a condition on commentary with its values: what was said before $cutoff at a place that isn't kept.
 *
 * @return array{0: string, 1: list<string>}
 */
function resurrection_old_talk(string $cutoff): array {
    $kept = resurrection_kept_places();
    return ['postdate<? AND (section IS NULL OR section NOT IN (' . implode(',', array_fill(0, count($kept), '?')) . '))', [$cutoff, ...$kept]];
}

/** Whether a place is public. The modules are asked only for one that is neither the game's own nor one of its closed ones. */
function resurrection_public_place(string $section): bool {
    return in_array($section, RESURRECTION_PUBLIC_PLACES, true) || resurrection_standing_place($section) || (!resurrection_closed_place($section) && isset(resurrection_public_places()[$section]));
}

// ---------------------------------------------------------------------------------------------------------------------
// Who may act, and who may speak.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a grant is bound to besides its time: the player's clan, clan rank and staff flags, which decide which pages they see, and, with $life,
 * whether they are alive.
 *
 * @param array<string, mixed> $user the session's account, or its row
 */
function resurrection_talk_scope(array $user, bool $life): string {
    return (int)($user['clanid'] ?? 0) . ':' . (int)($user['clanrank'] ?? 0) . ':' . (int)($user['superuser'] ?? 0) . ($life ? ':' . (int)(bool)($user['alive'] ?? false) : '');
}

/**
 * The grant a page gives this session with a place (maintenance task 37's, for the chat feed; maintenance task 95, for what is said there): a
 * place's talk is only as private as the page that shows it, so the page says that it showed it, and when. $what it showed:
 * - 'talk', what is said there, whichever page of it;
 * - 'box', the box to speak in;
 * - 'feed', the newest page of the talk, whose script asks chatfeed.php for what comes after it.
 */
function resurrection_talk_grant(string $what, string $section): void {
    global $session;
    if (empty($session['loggedin'])) return;
    $_SESSION['commentary_' . $what][$section] = time();
    $_SESSION['commentary_' . $what . '_scope'][$section] = resurrection_talk_scope($session['user'], $what !== 'feed');
}

/**
 * Whether the grant holds: it was given in the last LOGINTIMEOUT seconds, to the clan, the clan rank and the staff flags the player has now.
 * The talk's and the box's ask for the life they have now too. The feed's doesn't: a list that stands on a page goes on, as it did.
 *
 * @param array<string, mixed>|null $user the account as it stands, where it was read again; else the session's
 */
function resurrection_talk_granted(string $what, string $section, ?array $user = null): bool {
    global $session;
    if (empty($session['loggedin'])) return false;
    $given = $_SESSION['commentary_' . $what][$section] ?? null;
    $now = time();
    return is_int($given) && $given <= $now && $now - $given <= (int)getsetting('LOGINTIMEOUT', 900)
        && ($_SESSION['commentary_' . $what . '_scope'][$section] ?? null) === resurrection_talk_scope($user ?? $session['user'], $what !== 'feed');
}

/**
 * Whether the signed-in player may act on what is said at a place: like it, report it. At a public one always, the dead too; at a closed one
 * only where this session was shown its talk (resurrection_talk_granted()).
 *
 * @param array<string, mixed>|null $user the account as it stands, where it was read again; else the session's
 * @param bool|null $public whether the place is public, where it was asked already
 */
function resurrection_may_act(string $section, ?array $user = null, ?bool $public = null): bool {
    global $session;
    if (empty($session['loggedin'])) return false;
    return resurrection_talk_granted('talk', $section, $user) || ($public ?? resurrection_public_place($section));
}

/**
 * Whether the signed-in player may speak at a place: post there, answer there. The living may at a public one; anybody else, and anywhere
 * else, only where this session was shown its box (resurrection_talk_granted()).
 *
 * @param array<string, mixed>|null $user the account as it stands, where it was read again; else the session's
 * @param bool|null $public whether the place is public, where it was asked already
 */
function resurrection_may_speak(string $section, ?array $user = null, ?bool $public = null): bool {
    global $session;
    if (empty($session['loggedin'])) return false;
    return resurrection_talk_granted('box', $section, $user) || (!empty(($user ?? $session['user'])['alive']) && ($public ?? resurrection_public_place($section)));
}

// ---------------------------------------------------------------------------------------------------------------------
// The actions.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A refusal: its kind, for the page's words, and its HTTP status.
 *
 * @param array<string, int> $more
 * @return array{result: string, status: int, wait?: int}
 */
function resurrection_post_refusal(int $status, string $kind, array $more = []): array {
    return ['result' => $kind, 'status' => $status] + $more;
}

/**
 * Runs $work in one transaction, which commits whole or not at all.
 *
 * @template T
 * @param callable(): T $work
 * @return T
 */
function resurrection_posts_transaction(callable $work): mixed {
    $connection = $GLOBALS['dbinfo']['connection'];
    // One inside another is refused by the connection itself.
    $connection->beginTransaction();
    try {
        $result = $work();
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

/**
 * Locks these accounts by their number, each read as it stands then: [acctid => what an action asks of it], without one that isn't there.
 *
 * @param list<int> $ids
 * @return array<int, array<string, mixed>>
 */
function resurrection_posts_lock_accounts(array $ids): array {
    sort($ids, SORT_NUMERIC);
    $accounts = [];
    foreach (array_unique($ids) as $id) {
        $rows = db_query('SELECT acctid,name,locked,clanid,clanrank,superuser,hitpoints FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$id]);
        // Alive is what common.php makes of the hit points at every request.
        if (count($rows) === 1) $accounts[$id] = $rows[0] + ['alive' => (int)$rows[0]['hitpoints'] > 0];
    }
    return $accounts;
}

/**
 * One action on a line, in one transaction: the player's account is locked, then the post the line answers and the line, by their number, and
 * $work gets the line, the player's account and whether the place is public, when the player sees the line and may act on it. Anybody else
 * gets 'gone', whatever the reason. With $own a line of their own is always theirs to act on, whoever blocked whom, whoever is locked and wherever it
 * was said (maintenance task 96: taking it down).
 *
 * @param callable(array<string, mixed>, array<string, mixed>, bool): array<string, mixed> $work
 * @return array<string, mixed>
 */
function resurrection_post_act(int $id, callable $work, bool $own = false): array {
    global $session;
    if (empty($session['loggedin'])) return resurrection_post_refusal(403, 'signed-out');
    // A line never changes its place or the post it answers, so both are read before the locks, and the modules asked before them.
    $line = db_query('SELECT section,parent FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$id])[0] ?? null;
    if ($line === null) return resurrection_post_refusal(404, 'gone');
    $public = resurrection_public_place((string)$line['section']);
    return resurrection_posts_transaction(static function () use ($id, $line, $public, $work, $own): array {
        global $session;
        $uid = (int)$session['user']['acctid'];
        $user = resurrection_posts_lock_accounts([$uid])[$uid] ?? null;
        if ($user === null) return resurrection_post_refusal(403, 'signed-out');
        foreach ((int)$line['parent'] === 0 ? [$id] : [(int)$line['parent'], $id] as $lock) db_query('SELECT commentid FROM ' . db_prefix('commentary') . ' WHERE commentid=? FOR UPDATE', true, [$lock]);
        // The first read without a lock: from here on the transaction sees what stood when it had them all.
        $seen = resurrection_post_seen($id);
        if ($seen !== null && !resurrection_may_act((string)$seen['section'], $user, $public)) $seen = null;
        if ($seen === null && $own) $seen = db_query('SELECT * FROM ' . db_prefix('commentary') . ' WHERE commentid=? AND author=?', true, [$id, $uid])[0] ?? null;
        return $seen === null ? resurrection_post_refusal(404, 'gone') : $work($seen, $user, $public);
    });
}

/** Whether a text is none for a reader: nothing, only colors, or an emote's mark alone. */
function resurrection_post_empty(string $text): bool {
    return in_array(trim((string)color_sanitize($text)), ['', ':', '::', '/me'], true);
}

/**
 * What a typed text can't be, or null: no text at all, or one with line breaks or control characters.
 *
 * @return array{result: string, status: int, wait?: int}|null
 */
function resurrection_post_unreadable(string $text): ?array {
    return !mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $text) === 1 ? resurrection_post_refusal(400, 'unreadable') : null;
}

/**
 * The signed-in player answers a post they see, at a place where they may speak. The text gets what a line of talk gets
 * (resurrection_comment_treated(), lib/commentary.php), with the place's verb as the box this session was shown there has it (maintenance task 96;
 * without one, none), and is always the player's own. It counts in the limit, of which a moderator is free. Whom it calls is written down with it
 * (maintenance task 100, lib/post_names.php).
 *
 * ['result' => 'replied', 'id'], or, with nothing changed: 'unreadable' and 'empty' (400), 'gone' (404), 'place', where they may not speak
 * (409), 'not-a-post', an answer to a reply (409), 'full', past the post's 50th reply (409), and 'limited' (429) with the seconds to 'wait'.
 *
 * The board's is criersboard_pin(). From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_create_comment() (the account allowed, the
 * post there, the limit checked, the row inserted) and bms_find_published_post_for_comment(), and _bonumark_stream/app/interactions.php's
 * bms_stream_post_record_by_slug() (a comment goes only on a post that is there).
 *
 * @return array<string, mixed>
 */
function resurrection_post_reply(int $post, string $text): array {
    require_once __DIR__ . '/commentary.php';
    require_once __DIR__ . '/abuse_limits.php';
    $text = trim($text);
    $refused = resurrection_post_unreadable($text);
    if ($refused !== null) return $refused;
    if (resurrection_post_empty($text)) return resurrection_post_refusal(400, 'empty');
    $check = static function (array $line, array $user, bool $public): ?array {
        if (!resurrection_may_speak((string)$line['section'], $user, $public)) return resurrection_post_refusal(409, 'place');
        if ((int)$line['parent'] !== 0) return resurrection_post_refusal(409, 'not-a-post');
        if ((int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' WHERE parent=?', true, [(int)$line['commentid']])[0]['n'] >= RESURRECTION_POST_REPLIES) return resurrection_post_refusal(409, 'full');
        $wait = resurrection_comment_wait((int)$user['acctid'], (int)$user['superuser']);
        return $wait > 0 ? resurrection_post_refusal(429, 'limited', ['wait' => $wait]) : null;
    };
    // Asked before the modules read the text, as for a line of talk, and again with it.
    $may = resurrection_post_act($post, static fn (array $line, array $user, bool $public): array => $check($line, $user, $public) ?? ['result' => 'may', 'status' => 200, 'section' => $line['section']]);
    if ($may['result'] !== 'may') return $may;
    $box = $_SESSION['commentary_sections'][(string)$may['section']] ?? null;
    $text = resurrection_comment_treated($text, $box['talkline'] ?? null, $box['schema'] ?? false);
    if (trim((string)color_sanitize($text)) === '') return resurrection_post_refusal(400, 'empty');
    $called = resurrection_names_called((string)$may['section'], $text);
    return resurrection_post_act($post, static function (array $line, array $user, bool $public) use ($check, $text, $called): array {
        $refused = $check($line, $user, $public);
        if ($refused !== null) return $refused;
        $id = injectrawcomment((string)$line['section'], (int)$user['acctid'], $text, (int)$line['commentid']);
        resurrection_names_keep($id, $called);
        return ['result' => 'replied', 'status' => 200, 'id' => $id];
    });
}

/**
 * The signed-in player likes a line they see, or takes the like back. Twice is as once: 'already' says that it was so.
 *
 * @return array<string, mixed> ['result' => 'liked' or 'unliked', 'already'], or 'gone' (404)
 */
function resurrection_post_like(int $id, bool $like): array {
    return resurrection_post_act($id, static function (array $line, array $user) use ($like): array {
        $both = [(int)$line['commentid'], (int)$user['acctid']];
        $liked = db_query('SELECT acctid FROM ' . db_prefix('commentary_likes') . ' WHERE commentid=? AND acctid=?', true, $both) !== [];
        if ($like && !$liked) db_query('INSERT INTO ' . db_prefix('commentary_likes') . ' (commentid,acctid,likedate) VALUES (?,?,?)', true, [...$both, date('Y-m-d H:i:s')]);
        if (!$like && $liked) db_query('DELETE FROM ' . db_prefix('commentary_likes') . ' WHERE commentid=? AND acctid=?', true, $both);
        return ['result' => $like ? 'liked' : 'unliked', 'status' => 200, 'already' => $like === $liked];
    });
}

/**
 * The signed-in player takes their own line down: a post goes with its replies, whoever wrote them, and with each line its likes and its
 * reports. Taking it down hides nothing from the staff: of each line that had an open report the record keeps a copy (byauthor 1, the
 * player as who did it), which can't be put back. The times of the player's own lines that go stay in commentary_taken, so that the limit
 * still counts them.
 *
 * ['result' => 'taken', 'what' => 'post' or 'reply'], or, with nothing changed: 'gone' (404) and 'not-theirs' (403), a line they see and
 * somebody else said. Their own is never 'gone' while it is there (maintenance task 96): not for a block, a lock or a place that isn't shown.
 *
 * The board's is criersboard_delete(). From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_delete_comment_permanently() (deleted
 * by its id, refused when nothing matched), and _bonumark_stream/app/database-posts.php, bms_delete_post_metadata_by_id() (a post deleted with
 * what hangs on it).
 *
 * @return array<string, mixed>
 */
function resurrection_post_take_down(int $id): array {
    require_once __DIR__ . '/commentary_security.php';
    $section = null;
    $done = resurrection_post_act($id, static function (array $line, array $user) use ($id, &$section): array {
        $uid = (int)$user['acctid'];
        if ((int)$line['author'] !== $uid) return resurrection_post_refusal(403, 'not-theirs');
        $post = (int)$line['parent'] === 0;
        // A reply's number is always above its post's, so these locks follow the ones that are held.
        $lines = [$line, ...($post ? db_query('SELECT * FROM ' . db_prefix('commentary') . ' WHERE parent=? ORDER BY commentid FOR UPDATE', true, [$id]) : [])];
        $reported = array_column(db_query('SELECT DISTINCT x.commentid FROM ' . db_prefix('commentary_reports') . ' AS x JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=x.commentid WHERE x.closed=0 AND (c.commentid=? OR c.parent=?)', true, [$id, $id]), null, 'commentid');
        foreach ($lines as $gone) {
            if (isset($reported[$gone['commentid']])) resurrection_comment_record($uid, $gone, true);
            if ((int)$gone['author'] === $uid && $gone['postdate'] !== null) db_query('INSERT INTO ' . db_prefix('commentary_taken') . ' (author,postdate) VALUES (?,?)', true, [$uid, $gone['postdate']]);
        }
        resurrection_posts_remove(array_map(static fn (array $gone): int => (int)$gone['commentid'], $lines));
        $section = (string)$line['section'];
        return ['result' => 'taken', 'status' => 200, 'what' => $post ? 'post' : 'reply'];
    }, true);
    if ($section !== null) {
        invalidatedatacache('comments-' . $section);
        invalidatedatacache('comments-or11');
    }
    return $done;
}

/**
 * The signed-in player reports a line they see, with a reason or none. A report hides nothing by itself. One a line, kept once the staff
 * closed it, so that the same player can't report it again.
 *
 * ['result' => 'reported'], or, with nothing changed: 'unreadable' and 'long' (400), 'gone' (404), 'own', their own line, 'game', the game's
 * own, 'already', one they reported, and 'full', past their 20th open report (409).
 *
 * The board's is criersboard_report().
 *
 * @return array<string, mixed>
 */
function resurrection_post_report(int $id, string $reason): array {
    $reason = trim($reason);
    $refused = resurrection_post_unreadable($reason);
    if ($refused !== null) return $refused;
    if (mb_strlen($reason, 'UTF-8') > RESURRECTION_REPORT_REASON) return resurrection_post_refusal(400, 'long');
    return resurrection_post_act($id, static function (array $line, array $user) use ($id, $reason): array {
        $uid = (int)$user['acctid'];
        $refused = resurrection_post_unreportable($line, $uid);
        if ($refused !== null) return $refused;
        db_query('INSERT INTO ' . db_prefix('commentary_reports') . ' (commentid,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', true, [$id, $uid, $reason, date('Y-m-d H:i:s')]);
        return ['result' => 'reported', 'status' => 200];
    });
}

/**
 * Why the player can't report this line, which they see, or null.
 *
 * @param array<string, mixed> $line
 * @return array{result: string, status: int, wait?: int}|null
 */
function resurrection_post_unreportable(array $line, int $uid): ?array {
    if ((int)$line['author'] === $uid) return resurrection_post_refusal(409, 'own');
    if ((int)$line['author'] === 0) return resurrection_post_refusal(409, 'game');
    if (db_query('SELECT commentid FROM ' . db_prefix('commentary_reports') . ' WHERE commentid=? AND reporter=?', true, [(int)$line['commentid'], $uid]) !== []) return resurrection_post_refusal(409, 'already');
    return resurrection_reports_waiting($uid) >= RESURRECTION_REPORTS ? resurrection_post_refusal(409, 'full') : null;
}

/** How many open reports a player holds, of lines and of players' pages together. */
function resurrection_reports_waiting(int $uid): int {
    $open = static fn (string $table): int => (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix($table) . ' WHERE reporter=? AND closed=0', true, [$uid])[0]['n'];
    return $open('commentary_reports') + $open('account_page_reports');
}

/**
 * Whether the signed-in player can report a line, for the page that asks for the reason (maintenance task 96): ['result' => 'may'], or what
 * resurrection_post_report() would refuse. Nothing is changed.
 *
 * @return array<string, mixed>
 */
function resurrection_post_reportable(int $id): array {
    return resurrection_post_act($id, static fn (array $line, array $user): array => resurrection_post_unreportable($line, (int)$user['acctid']) ?? ['result' => 'may', 'status' => 200]);
}

/**
 * Whether the signed-in player can take a line down, for the page that asks first (maintenance task 96): ['result' => 'may', 'line'], or what
 * resurrection_post_take_down() would refuse. Nothing is changed.
 *
 * @return array<string, mixed>
 */
function resurrection_post_takable(int $id): array {
    return resurrection_post_act($id, static fn (array $line, array $user): array => (int)$line['author'] === (int)$user['acctid'] ? ['result' => 'may', 'status' => 200, 'line' => $line] : resurrection_post_refusal(403, 'not-theirs'), true);
}

/**
 * The signed-in player pins a post of their own to their page, or takes it off there (maintenance task 98, lib/player_page.php): one is pinned at a time, and
 * another takes its place. Only a post said at a public place can be, and one that goes is pinned no more (resurrection_posts_unpin()).
 *
 * ['result' => 'pinned' or 'unpinned', 'already'], or, with nothing changed: 'gone' (404), 'not-theirs' (403), 'not-a-post', a reply, and 'place', one said at a
 * closed place (409).
 *
 * @return array<string, mixed>
 */
function resurrection_post_pin(int $id, bool $pin): array {
    return resurrection_post_act($id, static function (array $line, array $user, bool $public) use ($id, $pin): array {
        $uid = (int)$user['acctid'];
        if ((int)$line['author'] !== $uid) return resurrection_post_refusal(403, 'not-theirs');
        if ((int)$line['parent'] !== 0) return resurrection_post_refusal(409, 'not-a-post');
        if (!$public) return resurrection_post_refusal(409, 'place');
        $pinned = (int)(db_query('SELECT pinned FROM ' . db_prefix('account_pages') . ' WHERE acctid=?', true, [$uid])[0]['pinned'] ?? 0) === $id;
        if ($pin && !$pinned) db_query('INSERT INTO ' . db_prefix('account_pages') . ' (acctid,pinned) VALUES (?,?) ON DUPLICATE KEY UPDATE pinned=VALUES(pinned)', true, [$uid, $id]);
        if (!$pin && $pinned) db_query('UPDATE ' . db_prefix('account_pages') . ' SET pinned=0 WHERE acctid=?', true, [$uid]);
        return ['result' => $pin ? 'pinned' : 'unpinned', 'status' => 200, 'already' => $pin === $pinned];
    });
}

/**
 * These lines go, by whoever's hand, so none of them is pinned any more: before they are deleted, in the same transaction.
 *
 * @param list<int> $ids
 */
function resurrection_posts_unpin(array $ids): void {
    resurrection_posts_by_number('UPDATE ' . db_prefix('account_pages') . ' AS p JOIN ' . db_prefix('commentary') . ' AS c ON c.author=p.acctid AND c.commentid=p.pinned SET p.pinned=0', 'c.commentid', $ids);
}

/** The parts of a player's page that are their own words, each by its name (maintenance task 99). */
const RESURRECTION_PAGE_PARTS = ['motto', 'words', 'links'];

/**
 * What these players put on their page as it stands, as it is stored: the motto, their own words and the links, '' and none for a part with nothing in it and for
 * one that staff stopped (maintenance task 99). Without one that isn't there.
 *
 * @param list<int> $ids
 * @return array<int, array{motto: string, words: string, links: list<string>}>
 */
function resurrection_pages_stand(array $ids): array {
    $pages = [];
    foreach (array_chunk($ids, 500) as $some) {
        foreach (db_query('SELECT a.acctid,a.bio,a.biotime,p.motto,p.mottoblocked,p.link1,p.link2,p.link3,p.link4,p.link5 FROM ' . db_prefix('accounts') . ' AS a LEFT JOIN ' . db_prefix('account_pages') . ' AS p ON p.acctid=a.acctid WHERE a.acctid IN ('
            . implode(',', array_fill(0, count($some), '?')) . ')', true, $some) as $row) $pages[(int)$row['acctid']] = resurrection_page_stands($row);
    }
    return $pages;
}

/**
 * The same of one row that was read: the account's bio and biotime with the page's columns.
 *
 * @param array<string, mixed> $row
 * @return array{motto: string, words: string, links: list<string>}
 */
function resurrection_page_stands(array $row): array {
    $links = array_map(static fn (int $n): string => (string)($row['link' . $n] ?? ''), range(1, 5));
    return ['motto' => (int)($row['mottoblocked'] ?? 0) === 1 ? '' : (string)($row['motto'] ?? ''), 'words' => (string)($row['biotime'] ?? '') > '9000-01-01' ? '' : (string)($row['bio'] ?? ''),
        'links' => array_values(array_filter($links, static fn (string $link): bool => $link !== ''))];
}

/**
 * The signed-in player reports another's page, with a reason or none (maintenance task 98). One open report to a reporter and a page; once staff closed it the page can be
 * reported again, since it changes. It is the same for a player who blocks them and for a locked one, whose pages they see too. The report keeps a copy of the page's
 * own words as they are, for the staff, until it is closed (maintenance task 99).
 *
 * ['result' => 'reported'], or, with nothing changed: 'unreadable' and 'long' (400), 'gone', no such player (404), 'self', 'already' and 'full', past their 20th
 * open report (409).
 *
 * @return array<string, mixed>
 */
function resurrection_page_report(int $id, string $reason): array {
    $reason = trim($reason);
    $refused = resurrection_post_unreadable($reason);
    if ($refused !== null) return $refused;
    if (mb_strlen($reason, 'UTF-8') > RESURRECTION_REPORT_REASON) return resurrection_post_refusal(400, 'long');
    return resurrection_account_act($id, static function (array $other, int $uid) use ($id, $reason): array {
        $refused = resurrection_page_unreportable($id, $uid);
        if ($refused !== null) return $refused;
        // The page's account is locked, so what stands there is what its player saved last.
        $was = json_encode(resurrection_pages_stand([$id])[$id], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        db_query('INSERT INTO ' . db_prefix('account_page_reports') . ' (acctid,reporter,reason,reportdate,closed,' . db_identifier('was') . ') VALUES (?,?,?,?,0,?)', true, [$id, $uid, $reason, date('Y-m-d H:i:s'), $was]);
        return ['result' => 'reported', 'status' => 200];
    });
}

/**
 * Why the player can't report this page, or null.
 *
 * @return array{result: string, status: int, wait?: int}|null
 */
function resurrection_page_unreportable(int $id, int $uid): ?array {
    if (db_query('SELECT reportid FROM ' . db_prefix('account_page_reports') . ' WHERE acctid=? AND reporter=? AND closed=0', true, [$id, $uid]) !== []) return resurrection_post_refusal(409, 'already');
    return resurrection_reports_waiting($uid) >= RESURRECTION_REPORTS ? resurrection_post_refusal(409, 'full') : null;
}

/**
 * Whether the signed-in player can report a page, for the page that asks for the reason: ['result' => 'may'], or what resurrection_page_report() would refuse.
 *
 * @return array<string, mixed>
 */
function resurrection_page_reportable(int $id): array {
    return resurrection_account_act($id, static fn (array $other, int $uid): array => resurrection_page_unreportable($id, $uid) ?? ['result' => 'may', 'status' => 200]);
}

/**
 * One action on another player, in one transaction with both accounts locked by their number: $work gets the other's account, without whom
 * there is none, and the player's number. Themselves is refused ('self', 409).
 *
 * @param callable(array<string, mixed>, int): array<string, mixed> $work
 * @return array<string, mixed>
 */
function resurrection_account_act(int $id, callable $work): array {
    global $session;
    if (empty($session['loggedin'])) return resurrection_post_refusal(403, 'signed-out');
    if ($id === (int)$session['user']['acctid']) return resurrection_post_refusal(409, 'self');
    return resurrection_posts_transaction(static function () use ($id, $work): array {
        global $session;
        $uid = (int)$session['user']['acctid'];
        $accounts = resurrection_posts_lock_accounts([$uid, $id]);
        if (!isset($accounts[$uid])) return resurrection_post_refusal(403, 'signed-out');
        return isset($accounts[$id]) ? $work($accounts[$id], $uid) : resurrection_post_refusal(404, 'gone');
    });
}

/**
 * The signed-in player follows another, or stops. It is one-way and at once, and nobody is told.
 *
 * ['result' => 'followed', 'name', 'already'] or ['result' => 'unfollowed', 'name'], or, with nothing changed: 'self' (409), 'gone' (404), a
 * player who isn't there, or to follow one who is locked or whom they block, and 'full', past the 500th (409). Where the other blocks them, both are answered as with
 * anybody, and to stop is answered alike for every player there is, followed or not.
 *
 * The board's is criersboard_follow().
 *
 * @return array<string, mixed>
 */
function resurrection_follow(int $id, bool $follow): array {
    return resurrection_account_act($id, static function (array $other, int $uid) use ($id, $follow): array {
        if (!$follow) {
            db_query('DELETE FROM ' . db_prefix('account_follows') . ' WHERE follower=? AND followed=?', true, [$uid, $id]);
            return ['result' => 'unfollowed', 'status' => 200, 'name' => (string)$other['name']];
        }
        // Only the player's own block is in the way. Where the other blocks them it is as with anybody (maintenance task 98; refused as a locked account until then): the
        // button stands on that player's page, and a refusal there would tell of the block. Nothing of theirs shows for it (RESURRECTION_POST_BLOCKS).
        if ((int)$other['locked'] !== 0 || db_query('SELECT blocker FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? AND blocked=?', true, [$uid, $id]) !== []) {
            return resurrection_post_refusal(404, 'gone');
        }
        $already = db_query('SELECT followed FROM ' . db_prefix('account_follows') . ' WHERE follower=? AND followed=?', true, [$uid, $id]) !== [];
        if (!$already) {
            if ((int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('account_follows') . ' WHERE follower=?', true, [$uid])[0]['n'] >= RESURRECTION_FOLLOWS) return resurrection_post_refusal(409, 'full');
            db_query('INSERT INTO ' . db_prefix('account_follows') . ' (follower,followed,followdate) VALUES (?,?,?)', true, [$uid, $id, date('Y-m-d H:i:s')]);
        }
        return ['result' => 'followed', 'status' => 200, 'name' => (string)$other['name'], 'already' => $already];
    });
}

/**
 * The signed-in player blocks another, or stops: neither sees the other's lines, where a block hides them
 * (RESURRECTION_POST_BLOCKS). Nobody is told. A block takes the player's own follow of the other away. The other's follow of them stays where it is and shows
 * nothing (maintenance task 99; both went until then): with it gone, the button on the blocker's page would have changed from "Unfollow" to "Follow", and told.
 *
 * ['result' => 'blocked', 'name', 'already'] or ['result' => 'unblocked', 'name', 'already'], or, with nothing changed: 'self' (409), 'gone' (404),
 * a player who isn't there, or to block one who is locked, and 'full', past the 500th (409).
 *
 * The board's is criersboard_block().
 *
 * @return array<string, mixed>
 */
function resurrection_block(int $id, bool $block): array {
    return resurrection_account_act($id, static function (array $other, int $uid) use ($id, $block): array {
        if ($block && (int)$other['locked'] !== 0) return resurrection_post_refusal(404, 'gone');
        $blocks = db_query('SELECT blocked FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? AND blocked=?', true, [$uid, $id]) !== [];
        if ($block && !$blocks) {
            if ((int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('account_blocks') . ' WHERE blocker=?', true, [$uid])[0]['n'] >= RESURRECTION_BLOCKS) return resurrection_post_refusal(409, 'full');
            db_query('INSERT INTO ' . db_prefix('account_blocks') . ' (blocker,blocked,blockdate) VALUES (?,?,?)', true, [$uid, $id, date('Y-m-d H:i:s')]);
            db_query('DELETE FROM ' . db_prefix('account_follows') . ' WHERE follower=? AND followed=?', true, [$uid, $id]);
        } elseif (!$block && $blocks) {
            db_query('DELETE FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? AND blocked=?', true, [$uid, $id]);
        }
        return ['result' => $block ? 'blocked' : 'unblocked', 'status' => 200, 'name' => (string)$other['name'], 'already' => $block === $blocks];
    });
}

/** Whether the signed-in player blocks another: theirs alone to know (maintenance task 96, a player's page). */
function resurrection_blocks(int $id): bool {
    global $session;
    return !empty($session['loggedin']) && db_query('SELECT blocked FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? AND blocked=?', true, [(int)$session['user']['acctid'], $id]) !== [];
}

/** Whether the signed-in player follows another: theirs alone to know (maintenance task 98, a player's page). */
function resurrection_follows(int $id): bool {
    global $session;
    return !empty($session['loggedin']) && db_query('SELECT followed FROM ' . db_prefix('account_follows') . ' WHERE follower=? AND followed=?', true, [(int)$session['user']['acctid'], $id]) !== [];
}

/**
 * How many players one follows and how many follow them, without the locked: two numbers, all that anybody else ever sees of it. The board's
 * is criersboard_counts().
 *
 * @return array{following: int, followers: int}
 */
function resurrection_follow_counts(int $acctid): array {
    return [
        'following' => (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('account_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.followed WHERE f.follower=? AND a.locked=0', true, [$acctid])[0]['n'],
        'followers' => (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('account_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.follower WHERE f.followed=? AND a.locked=0', true, [$acctid])[0]['n'],
    ];
}

/** Whose post a reply answers (commentary.answered, maintenance task 97): the post's author, or, where staff deleted the post and can put it back, the record's; 0 for a post. */
function resurrection_comment_answered(int $post): int {
    if ($post === 0) return 0;
    return (int)(db_query('SELECT author FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$post])[0]['author']
        ?? db_query('SELECT author FROM ' . db_prefix('moderatedcomments') . ' WHERE commentid=? AND byauthor=0 ORDER BY modid DESC LIMIT 1', true, [$post])[0]['author'] ?? 0);
}

// ---------------------------------------------------------------------------------------------------------------------
// What a player has read (maintenance task 97): the replies to their posts, and since maintenance task 100 the lines that name them.
// ---------------------------------------------------------------------------------------------------------------------

/** The number of new ones is counted again when something changed, and once in this many seconds for what else can hide one. */
const RESURRECTION_REPLIES_KEPT = 60;

/** The highest reply to one of their posts, or line that names them, the signed-in player has seen; 0 for none. */
function resurrection_replies_seen(): int {
    return (int)(db_query('SELECT repliesseen FROM ' . db_prefix('account_feed') . ' WHERE acctid=?', true, [resurrection_posts_reader()[0]])[0]['repliesseen'] ?? 0);
}

/** The signed-in player has seen the replies, and what names them, up to this one. It never goes back: a page that was asked for earlier changes nothing. */
function resurrection_replies_read(int $reply): void {
    $uid = resurrection_posts_reader()[0];
    if ($uid < 1 || $reply < 1) return;
    db_query('INSERT INTO ' . db_prefix('account_feed') . ' (acctid,repliesseen) VALUES (?,?) ON DUPLICATE KEY UPDATE repliesseen=GREATEST(repliesseen,?)', true, [$uid, $reply, $reply]);
    // This page asks again how many are new (resurrection_feed_new(), lib/pageparts.php).
    unset($GLOBALS['resurrection_feed_new']);
}

/**
 * How many new lines the signed-in player has: by somebody else, a reply to a post of their own or one that names them (maintenance task 100), seen by the one rule, at a public
 * place, later than the last they saw (resurrection_replies_read()). One that does both counts once. Every page of the game asks for it, for the button Feed.
 *
 * The first question reads the keys on (answered, commentid) and on (acctid, commentid) alone, and mostly it is the only one. Where there is one since, the number is kept in the
 * session and counted again when a line, a block or the last one seen changed, and once a minute for what else can hide one (an account locked, a module turned off). The modules are
 * asked for their places only where a line stands at one that isn't the game's own. A name counts there while its line does: one that staff took down is in the table still.
 */
function resurrection_replies_new(): int {
    $uid = resurrection_posts_reader()[0];
    if ($uid < 1) return 0;
    $since = db_query('SELECT s.seen, (SELECT COUNT(*) FROM ' . db_prefix('commentary') . ' WHERE answered=? AND commentid>s.seen) AS n, (SELECT MAX(commentid) FROM ' . db_prefix('commentary') . ' WHERE answered=? AND commentid>s.seen) AS newest,'
        . ' (SELECT COUNT(*) FROM ' . db_prefix('commentary_names') . ' AS n JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=n.commentid WHERE n.acctid=? AND n.commentid>s.seen) AS names,'
        . ' (SELECT MAX(n.commentid) FROM ' . db_prefix('commentary_names') . ' AS n JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=n.commentid WHERE n.acctid=? AND n.commentid>s.seen) AS named'
        . ' FROM (SELECT COALESCE(MAX(repliesseen),0) AS seen FROM ' . db_prefix('account_feed') . ' WHERE acctid=?) AS s', true, [$uid, $uid, $uid, $uid, $uid])[0];
    if ((int)$since['n'] === 0 && (int)$since['names'] === 0) return 0;
    $blocks = db_query('SELECT COUNT(*) AS n, COALESCE(SUM(blocker+blocked),0) AS who FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? OR blocked=?', true, [$uid, $uid])[0];
    $version = [$uid, (int)$since['seen'], (int)$since['newest'], (int)$since['n'], (int)$since['named'], (int)$since['names'], (int)$blocks['n'], (string)$blocks['who']];
    $kept = $_SESSION['replies_new'] ?? null;
    if (is_array($kept) && $kept['version'] === $version && $kept['at'] <= time() && time() - $kept['at'] < RESURRECTION_REPLIES_KEPT) return $kept['new'];
    $new = 0;
    // The two by their keys, and a line that is in both once; then the rule on what there is.
    foreach (db_query('SELECT c.section, COUNT(*) AS n FROM ((SELECT commentid FROM ' . db_prefix('commentary') . ' WHERE answered=? AND commentid>?) UNION (SELECT commentid FROM ' . db_prefix('commentary_names') . ' WHERE acctid=? AND commentid>?)) AS x JOIN '
        . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.commentid=x.commentid AND c.author<>? GROUP BY c.section', true, [$uid, (int)$since['seen'], $uid, (int)$since['seen'], ...resurrection_posts_reader(), $uid]) as $place) {
        if (resurrection_public_place((string)$place['section'])) $new += (int)$place['n'];
    }
    $_SESSION['replies_new'] = ['version' => $version, 'at' => time(), 'new' => $new];
    return $new;
}

// ---------------------------------------------------------------------------------------------------------------------
// What goes with what.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Runs "$statement WHERE $column IN (...)" for the numbers, at most 500 at a time, so that it locks only what it finds by its key.
 *
 * @param list<int> $numbers
 */
function resurrection_posts_by_number(string $statement, string $column, array $numbers): void {
    foreach (array_chunk($numbers, 500) as $some) db_query($statement . ' WHERE ' . $column . ' IN (' . implode(',', array_fill(0, count($some), '?')) . ')', true, $some);
}

/**
 * These lines go, each with its likes, its reports and whom it calls, and with what pinned it.
 *
 * @param list<int> $ids
 */
function resurrection_posts_remove(array $ids): void {
    resurrection_posts_unpin($ids);
    resurrection_posts_by_number('DELETE FROM ' . db_prefix('commentary_likes'), 'commentid', $ids);
    resurrection_posts_by_number('DELETE FROM ' . db_prefix('commentary_reports'), 'commentid', $ids);
    resurrection_posts_by_number('DELETE FROM ' . db_prefix('commentary_names'), 'commentid', $ids);
    resurrection_posts_by_number('DELETE FROM ' . db_prefix('commentary'), 'commentid', $ids);
}

/**
 * What a deleted character said and did, in the deletion's transaction (char_cleanup(), lib/charcleanup.php): their lines, every reply to a
 * post of theirs, the likes and the reports on all of these and whom they call, their own likes and reports, every calling of them (maintenance task 100), their follows and blocks both ways, the times
 * of what they took down, the last reply they had seen, what they put on their page and the reports of it and by them (maintenance task 98), and the record of what staff took off it (maintenance task 99). The record of deleted lines is the staff's and stays. The board's is criersboard_delete_author().
 */
function resurrection_posts_of_deleted(int $acctid): void {
    if ($acctid < 1) return;
    $lines = db_query('SELECT commentid,parent FROM ' . db_prefix('commentary') . ' WHERE author=? ORDER BY commentid FOR UPDATE', true, [$acctid]);
    $ids = array_map(static fn (array $line): int => (int)$line['commentid'], $lines);
    $posts = array_map(static fn (array $line): int => (int)$line['commentid'], array_filter($lines, static fn (array $line): bool => (int)$line['parent'] === 0));
    foreach (array_chunk($posts, 500) as $some) {
        foreach (db_query('SELECT commentid FROM ' . db_prefix('commentary') . ' WHERE parent IN (' . implode(',', array_fill(0, count($some), '?')) . ') ORDER BY commentid FOR UPDATE', true, $some) as $reply) $ids[] = (int)$reply['commentid'];
    }
    resurrection_posts_remove(array_values(array_unique($ids)));
    db_query('DELETE FROM ' . db_prefix('commentary_likes') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('commentary_reports') . ' WHERE reporter=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('commentary_names') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('commentary_taken') . ' WHERE author=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_feed') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_pages') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_page_reports') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_page_reports') . ' WHERE reporter=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('moderatedpages') . ' WHERE acctid=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_follows') . ' WHERE follower=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_follows') . ' WHERE followed=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_blocks') . ' WHERE blocker=?', true, [$acctid]);
    db_query('DELETE FROM ' . db_prefix('account_blocks') . ' WHERE blocked=?', true, [$acctid]);
}

/**
 * Daily maintenance (lib/newday/newday_runonce.php), once what is old has gone: what hangs on nothing goes.
 * - A reply whose post, and a like, a report or a calling whose line, is neither in the talk nor in the record (by its commentid): what staff deleted can
 *   still come back, and what hangs on it with it.
 * - A like, a calling, a report, a follow or a block of an account that is gone, what one had seen of the replies to it, and what stood on its page, was reported of it and was taken off it.
 * - A pin to a post that isn't there: one deleted at a place whose talk isn't kept any more.
 * - The times of lines taken down that no window of the limit reaches (resurrection_bounded_settings()).
 * Each is found by a plain read and deleted by its number, so that the talk isn't locked while it is looked through. The board's is criersboard_sweep().
 */
function resurrection_posts_sweep(?int $now = null): void {
    $numbers = static fn (string $sql): array => array_map(static fn (array $row): int => (int)$row['n'], db_query($sql));
    resurrection_posts_remove($numbers('SELECT x.commentid AS n FROM ' . db_prefix('commentary') . ' AS x LEFT JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=x.parent LEFT JOIN ' . db_prefix('moderatedcomments')
        . ' AS d ON d.commentid=x.parent WHERE x.parent<>0 AND c.commentid IS NULL AND d.modid IS NULL ORDER BY n'));
    foreach (['commentary_likes', 'commentary_reports', 'commentary_names'] as $table) {
        resurrection_posts_by_number('DELETE FROM ' . db_prefix($table), 'commentid', $numbers('SELECT DISTINCT x.commentid AS n FROM ' . db_prefix($table) . ' AS x LEFT JOIN ' . db_prefix('commentary')
            . ' AS c ON c.commentid=x.commentid LEFT JOIN ' . db_prefix('moderatedcomments') . ' AS d ON d.commentid=x.commentid WHERE c.commentid IS NULL AND d.modid IS NULL ORDER BY n'));
    }
    foreach ([['commentary_likes', 'acctid'], ['commentary_names', 'acctid'], ['commentary_reports', 'reporter'], ['account_follows', 'follower'], ['account_follows', 'followed'], ['account_blocks', 'blocker'], ['account_blocks', 'blocked'], ['account_feed', 'acctid'],
        ['account_pages', 'acctid'], ['account_page_reports', 'acctid'], ['account_page_reports', 'reporter'], ['moderatedpages', 'acctid']] as [$table, $column]) {
        resurrection_posts_by_number('DELETE FROM ' . db_prefix($table), $column, $numbers('SELECT DISTINCT x.' . $column . ' AS n FROM ' . db_prefix($table) . ' AS x LEFT JOIN ' . db_prefix('accounts')
            . ' AS a ON a.acctid=x.' . $column . ' WHERE a.acctid IS NULL ORDER BY n'));
    }
    resurrection_posts_by_number('UPDATE ' . db_prefix('account_pages') . ' AS x LEFT JOIN ' . db_prefix('commentary') . ' AS c ON c.commentid=x.pinned SET x.pinned=CASE WHEN c.commentid IS NULL THEN 0 ELSE x.pinned END', 'x.acctid', $numbers('SELECT x.acctid AS n FROM ' . db_prefix('account_pages') . ' AS x LEFT JOIN ' . db_prefix('commentary')
        . ' AS c ON c.commentid=x.pinned WHERE x.pinned<>0 AND c.commentid IS NULL ORDER BY n'));
    db_query('DELETE FROM ' . db_prefix('commentary_taken') . ' WHERE postdate<=?', true, [date('Y-m-d H:i:s', ($now ?? time()) - resurrection_bounded_settings()['comment_post_window'][1])]);
}
