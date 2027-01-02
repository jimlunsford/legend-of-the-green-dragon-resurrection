<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * A player's page and Edit Your Page (bio.php; maintenance task 98, its look approved by Jim on 2027-01-01; docs/UI-DESIGN-SPEC.md, "A player's page" and "Edit Your
 * Page"; docs/history/maintenance/MAINT98-20270101.md): who they are, what they put there, and everything they said in the open.
 *
 * - It is a paper from everywhere, as the feed is: outside forced navigation, and nothing done there changes anything of the page the player left, but for two
 *   doors that lead into the game (resurrection_page_doors()). Where its way back leads is the end of its address (RESURRECTION_PAGE_FROM, lib/pageparts.php).
 * - Its posts are the feed's (lib/feed.php): read by the one rule with the list of public places, drawn by lib/post_view.php, and pressed as there. To
 *   lib/feed.php and lib/commentary.php the page is $GLOBALS['resurrection_feed_page'] with the tab 'player'.
 * - Whom the reader follows or blocks is in their own answer and in nothing else: the page is sent with no-store, and a paper keeps nothing. Where somebody
 *   blocks the reader, their page is that of a player who never said anything (resurrection_page_voice()).
 * - What a player puts there is a row of account_pages, and their own words are accounts.bio. Their portrait is a module's, which gives the list and
 *   takes the choice through the hooks ownportraits and chooseportrait.
 *
 * The motto and the links, what they may hold and how they are shown, were Thornquill's Gallery's (modules/gallery.php) until then.
 */
require_once __DIR__ . '/feed.php';
require_once __DIR__ . '/news_line.php';
require_once __DIR__ . '/censor.php';
require_once __DIR__ . '/../src/Ui/Art.php';
require_once __DIR__ . '/../src/Security/MailContent.php';

/** The page's own address, where all of its forms go. */
const RESURRECTION_PAGE_ADDRESS = 'bio.php';

/** The letters of a motto, of a player's own words, which is what `accounts`.`bio` holds, and of a link, and how many links there are. */
const RESURRECTION_PAGE_MOTTO = 60;
const RESURRECTION_PAGE_WORDS = 255;
const RESURRECTION_PAGE_LINK = 200;
const RESURRECTION_PAGE_LINKS = 5;

/** So many portraits stand in Edit Your Page; the rest stand behind "Show All". */
const RESURRECTION_PAGE_PICKS = 12;

/** The id of the first reason on a refused Edit Your Page: its form's address ends in it, so that a phone opens the page there. */
const RESURRECTION_PAGE_WHY = 'rz-page-why';

/** An account's number that no account has: whose lines are looked for where nothing is to be found. */
const RESURRECTION_PAGE_NOBODY = 4294967295;

/** What Edit Your Page refused, by its field: each its HTTP status and its words, already translated. */
final class ResurrectionPageRefused extends DomainException {
    /** @param array<string, array{0: int, 1: string}> $faults */
    public function __construct(public readonly array $faults) { parent::__construct('The page was not saved.'); }
}

// ---------------------------------------------------------------------------------------------------------------------
// What stands on a page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a player put on their page (account_pages), or nothing: the motto, whether staff blocked it, the links, the banner ('' for the first one), the pinned post and
 * when the motto or a link last changed.
 *
 * @return array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string}
 */
function resurrection_page_kept(int $acctid): array {
    return resurrection_page_read(db_query('SELECT * FROM ' . db_prefix('account_pages') . ' WHERE acctid=?', true, [$acctid])[0] ?? []);
}

/**
 * A row of account_pages, read.
 *
 * @param array<string, mixed> $row
 * @return array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string}
 */
function resurrection_page_read(array $row): array {
    $links = [];
    for ($n = 1; $n <= RESURRECTION_PAGE_LINKS; $n++) $links[$n] = (string)($row['link' . $n] ?? '');
    return ['motto' => (string)($row['motto'] ?? ''), 'blocked' => (int)($row['mottoblocked'] ?? 0) === 1, 'links' => $links, 'banner' => (string)($row['banner'] ?? ''),
        'pinned' => (int)($row['pinned'] ?? 0), 'changed' => isset($row['changed']) ? (string)$row['changed'] : null];
}

/**
 * Writes what changed of a page, inside the caller's transaction. With a motto or a link among it, when it changed is now; a page with neither, whose motto isn't
 * blocked, has no such time. It is what the staff's list goes by, so what staff do to a page ($staff) leaves the time its player wrote there last (maintenance task 99).
 *
 * @param array<string, string|int> $changes by column
 */
function resurrection_page_write(int $acctid, array $changes, bool $staff = false): void {
    if ($changes === []) return;
    $columns = array_keys($changes);
    db_query('INSERT INTO ' . db_prefix('account_pages') . ' (acctid,' . implode(',', array_map('db_identifier', $columns)) . ') VALUES (?' . str_repeat(',?', count($columns)) . ') ON DUPLICATE KEY UPDATE '
        . implode(',', array_map(static fn (string $column): string => db_identifier($column) . '=VALUES(' . db_identifier($column) . ')', $columns)), true, [$acctid, ...array_values($changes)]);
    if (array_filter($columns, static fn (string $column): bool => str_starts_with($column, 'motto') || str_starts_with($column, 'link')) === []) return;
    $page = resurrection_page_kept($acctid);
    $empty = $page['motto'] === '' && !$page['blocked'] && array_filter($page['links'], static fn (string $link): bool => $link !== '') === [];
    if ($staff && !$empty && $page['changed'] !== null) return;
    db_query('UPDATE ' . db_prefix('account_pages') . ' SET changed=? WHERE acctid=?', true, [$empty ? null : date('Y-m-d H:i:s'), $acctid]);
}

/**
 * Whether a player may have links, and have them shown: at the host's level (the setting linklevel), or with a dragon kill.
 *
 * @param array<string, mixed> $player
 */
function resurrection_page_links_open(array $player): bool {
    return (int)($player['level'] ?? 0) >= (int)getsetting('linklevel', 5) || (int)($player['dragonkills'] ?? 0) > 0;
}

/**
 * Why a link is refused, as the end of the sentence "Link 2 ...", or null when it is allowed: at most 200 characters, no space or control character, an address by
 * FILTER_VALIDATE_URL, the https scheme, a host with a dot, no user name or password, and the word filter would change nothing in it (an address cannot be
 * rewritten, so one it would change is refused).
 */
function resurrection_page_link_error(string $link): ?string {
    if (strlen($link) > RESURRECTION_PAGE_LINK) return sprintf('is longer than %s characters', RESURRECTION_PAGE_LINK);
    if (preg_match('/[\x00-\x20\x7f]/', $link) === 1) return 'cannot hold spaces or control characters';
    if (filter_var($link, FILTER_VALIDATE_URL) === false) return 'is not a valid address';
    $parts = parse_url($link);
    if (!is_array($parts) || !str_starts_with($link, 'https://') || ($parts['scheme'] ?? '') !== 'https') return 'must start with https://';
    if (array_key_exists('user', $parts) || array_key_exists('pass', $parts)) return 'cannot hold a user name or password';
    $host = (string)($parts['host'] ?? '');
    if ($host === '' || !str_contains($host, '.')) return 'must have a host name with a dot in it';
    return resurrection_filter_changes($link) ? 'is not allowed' : null;
}

/**
 * Why a motto is refused, or null: text, on one line, at most 60 letters as it is stored (comment_sanitize()).
 *
 * @return string|null already translated
 */
function resurrection_page_motto_error(string $motto): ?string {
    if (!mb_check_encoding($motto, 'UTF-8')) return (string)translate_inline('Your motto is not valid text. Nothing was changed.');
    if (preg_match('/[\x00-\x1f\x7f]/', $motto) === 1) return (string)translate_inline('Your motto cannot hold line breaks or control characters. Nothing was changed.');
    return mb_strlen((string)comment_sanitize($motto), 'UTF-8') > RESURRECTION_PAGE_MOTTO ? (string)sprintf_translate('Your motto is too long: %s characters at most. Nothing was changed.', RESURRECTION_PAGE_MOTTO) : null;
}

/** A text as its box shows it: a mark that is no color's is stored twice (comment_sanitize()), and would be twice that when it was saved again. */
function resurrection_page_shown(string $stored): string {
    return str_replace('``', '`', $stored);
}

/**
 * Whether a player has earned a banner (\Resurrection\Ui\Art::BANNERS): any but three, two with a dragon kill, and the Hunter's Lodge's for its members, by the test its
 * door has (lodge.php).
 *
 * @param array<string, mixed> $player
 */
function resurrection_page_earned(string $banner, array $player): bool {
    return match (\Resurrection\Ui\Art::BANNERS[$banner][1]) {
        'dragon' => (int)($player['dragonkills'] ?? 0) > 0,
        'lodge' => (int)($player['donation'] ?? 0) > 0 || ((int)($player['superuser'] ?? 0) & SU_EDIT_COMMENTS) !== 0,
        default => true,
    };
}

/**
 * The portraits the signed-in player owns, as the modules give them (the hook ownportraits): the one they wear first, then their race's, then the others by name; and a
 * line under them. Null where no module answers. A module names a picture by its kind and its number, as in the hook playerportrait, and one the game can't find is left out.
 *
 * @return array{list: array<string, array{src: string, name: string, worn: bool}>, note: string}|null
 */
function resurrection_page_portraits(): ?array {
    global $session;
    $uid = (int)$session['user']['acctid'];
    $answer = modulehook('ownportraits', ['acctid' => $uid, 'portraits' => [], 'note' => '']);
    $race = strtolower(trim((string)($session['user']['race'] ?? '')));
    $found = [];
    foreach (is_array($answer['portraits'] ?? null) ? $answer['portraits'] : [] as $key => $portrait) {
        $key = (string)$key;
        if (preg_match('/\A[A-Za-z0-9:_-]{1,64}\z/', $key) !== 1 || !is_array($portrait) || !is_string($portrait['name'] ?? null) || trim($portrait['name']) === '') continue;
        $art = \Resurrection\Ui\Art::chosen($portrait['kind'] ?? null, $portrait['id'] ?? null, static fn (string $name): string => $name);
        if ($art === null) continue;
        $worn = !empty($portrait['worn']);
        $own = $portrait['kind'] === 'race' && strtolower((string)$portrait['id']) === $race;
        $found[$key] = ['src' => $art['src'], 'name' => trim((string)full_sanitize($portrait['name'])), 'worn' => $worn, 'place' => $worn ? 0 : ($own ? 1 : 2)];
    }
    if ($found === []) return null;
    uasort($found, static fn (array $one, array $other): int => $one['place'] <=> $other['place'] ?: strnatcasecmp($one['name'], $other['name']));
    return ['list' => array_map(static fn (array $one): array => ['src' => $one['src'], 'name' => $one['name'], 'worn' => $one['worn']], $found), 'note' => is_string($answer['note'] ?? null) ? $answer['note'] : ''];
}

// ---------------------------------------------------------------------------------------------------------------------
// Addresses.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Whose page a request names, which of its tabs and pages, and where its way back leads: an address's query, or a press's fields.
 *
 * @param array<mixed> $source
 * @return array{tab: string, page: int, players: int, player: int, show: string, from: string}
 */
function resurrection_page_asked(array $source): array {
    $number = static fn (mixed $value, int $else): int => is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value) === 1 && (int)$value <= 4294967295 ? (int)$value : $else;
    $from = $source['from'] ?? null;
    return ['tab' => 'player', 'page' => $number($source['page'] ?? null, 1), 'players' => 1, 'player' => $number($source['char'] ?? null, 0), 'show' => ($source['tab'] ?? null) === 'honors' ? 'honors' : 'posts',
        'from' => is_string($from) && isset(RESURRECTION_PAGE_FROM[$from]) ? $from : ''];
}

/**
 * The address of a tab and a page of a player's page.
 *
 * @param array{tab: string, page?: int, players?: int, player?: int, show?: string, from?: string} $at
 */
function resurrection_page_url(array $at): string {
    $honors = ($at['show'] ?? '') === 'honors';
    return resurrection_page_address($at['player'] ?? 0, ($honors ? '&tab=honors' : (($at['page'] ?? 1) > 1 ? '&page=' . $at['page'] : '')) . RESURRECTION_PAGE_FROM[$at['from'] ?? '']);
}

/**
 * What a form of the page hands on, so that its press comes back to the tab and the page it was made on.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @return array<string, string>
 */
function resurrection_page_fields(array $at): array {
    return ['char' => (string)($at['player'] ?? 0), 'tab' => $at['show'] ?? 'posts', 'page' => (string)$at['page'], 'from' => $at['from'] ?? ''];
}

/**
 * Where the way back leads, and its words: the game, as it was left; the feed, at the tab and the page the player left; or the Message of the Day.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_page_back(string $from): array {
    return match ($from) {
        'feed' => [resurrection_feed_left(), "The Crier's Board"],
        'motd' => ['motd.php', 'The Message of the Day'],
        default => ['badnav.php', 'The Game'],
    };
}

// ---------------------------------------------------------------------------------------------------------------------
// The posts, by the one rule and the list of public places.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Whose lines are looked for on a player's page: theirs, or, where they block the reader, nobody's. The rule would show none of them either, but the time it took
 * to leave them out would tell the reader that there are some.
 */
function resurrection_page_voice(int $player): int {
    return $player > 0 && db_query('SELECT blocker FROM ' . db_prefix('account_blocks') . ' WHERE blocker=? AND blocked=?', true, [$player, resurrection_posts_reader()[0]]) === [] ? $player : RESURRECTION_PAGE_NOBODY;
}

/**
 * The condition of a player's posts, a part of a query on the rule's tables, with its values.
 *
 * @return array{0: string, 1: list<int|string>}
 */
function resurrection_page_condition(int $voice): array {
    [$open, $places] = resurrection_feed_open();
    return ['c.author=? AND c.parent=0 AND ' . $open, [$voice, ...$places]];
}

/** How many posts of a player's the reader may see. */
function resurrection_page_count(int $voice): int {
    [$condition, $values] = resurrection_page_condition($voice);
    return (int)db_query('SELECT COUNT(*) AS n FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . $condition, true, [...resurrection_posts_reader(), ...$values])[0]['n'];
}

/** The post pinned to a player's page, where the reader may see it; 0 for none. */
function resurrection_page_pinned(int $player, ?int $voice = null): int {
    $voice ??= resurrection_page_voice($player);
    // Looked up whoever asks, so that a player who blocks the reader takes as many questions as one who pinned nothing.
    $pinned = resurrection_page_kept($player)['pinned'];
    return $voice !== $player || $pinned === 0 || resurrection_page_there($player, [$pinned], $voice) === [] ? 0 : $pinned;
}

/**
 * A page of a player's posts: the pinned one, which stands first and nowhere else, and then the newest first, 25 in all. One past the last is the last.
 *
 * @return array{page: int, older: bool, rows: list<array<string, mixed>>}
 */
function resurrection_page_list(int $voice, int $pinned, int $page, int $count): array {
    $page = min($page, max(1, (int)ceil($count / RESURRECTION_FEED_PAGE)));
    [$condition, $values] = resurrection_page_condition($voice);
    $first = $pinned > 0 && $page === 1;
    $rows = $count === 0 ? [] : resurrection_posts_read($condition . ' AND c.commentid<>? ORDER BY c.commentid DESC LIMIT ? OFFSET ?',
        [...$values, $pinned, RESURRECTION_FEED_PAGE - ($first ? 1 : 0), max(0, ($page - 1) * RESURRECTION_FEED_PAGE - ($pinned > 0 ? 1 : 0))]);
    return ['page' => $page, 'older' => $page * RESURRECTION_FEED_PAGE < $count, 'rows' => $first ? [...resurrection_posts_read('c.commentid=?', [$pinned]), ...$rows] : $rows];
}

/**
 * Where a post stands on a player's page, or where the next older one does, where it isn't there any more (resurrection_feed_where()).
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @return array{page: int, post: int}|null null where there is none
 */
function resurrection_page_where(array $at, int $post): ?array {
    if (($at['show'] ?? '') === 'honors') return null;
    $player = $at['player'] ?? 0;
    $voice = resurrection_page_voice($player);
    $pinned = resurrection_page_pinned($player, $voice);
    if ($post === $pinned) return ['page' => 1, 'post' => $post];
    [$condition, $values] = resurrection_page_condition($voice);
    $from = resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . $condition . ' AND c.commentid<>?';
    $values = [...resurrection_posts_reader(), ...$values, $pinned];
    $there = db_query('SELECT c.commentid FROM ' . $from . ' AND c.commentid<=? ORDER BY c.commentid DESC LIMIT 1', true, [...$values, $post])[0] ?? null;
    if ($there === null) return null;
    $newer = (int)db_query('SELECT COUNT(*) AS n FROM ' . $from . ' AND c.commentid>?', true, [...$values, (int)$there['commentid']])[0]['n'] + ($pinned > 0 ? 1 : 0);
    return ['page' => intdiv($newer, RESURRECTION_FEED_PAGE) + 1, 'post' => (int)$there['commentid']];
}

/**
 * Of these posts, those that stand on a player's page for the reader: what the page's script asks after (resurrection_feed_there()).
 *
 * @param list<int> $posts
 * @return array<int, array{section: string, comment: string}>
 */
function resurrection_page_there(int $player, array $posts, ?int $voice = null): array {
    if ($posts === []) return [];
    [$condition, $values] = resurrection_page_condition($voice ?? resurrection_page_voice($player));
    $there = [];
    foreach (db_query('SELECT c.commentid, c.section, c.comment FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND c.commentid IN (' . resurrection_posts_marks($posts) . ') AND ' . $condition, true,
        [...resurrection_posts_reader(), ...$posts, ...$values]) as $row) $there[(int)$row['commentid']] = ['section' => (string)$row['section'], 'comment' => (string)$row['comment']];
    return $there;
}

/**
 * How the page draws a post: as the feed does, the pinned one with its pin, which on one's own page the dots take off.
 *
 * @param array{tab: string, page: int, players: int, player?: int, show?: string, from?: string} $at
 * @return array<string, mixed>
 */
function resurrection_page_view(array $at, bool $dead, int $pinned): array {
    return resurrection_post_view(RESURRECTION_PLAYER_PAGE, RESURRECTION_PAGE_FROM[$at['from'] ?? ''], false, '', RESURRECTION_PAGE_ADDRESS,
        ['places' => resurrection_feed_places(), 'fields' => resurrection_page_fields($at), 'dead' => $dead, 'pin' => $pinned, 'pinned' => resurrection_player_is_me($at['player'] ?? 0) ? $pinned : 0]);
}

// ---------------------------------------------------------------------------------------------------------------------
// The two doors into the game.
// ---------------------------------------------------------------------------------------------------------------------

/** Whether the player is free to walk: the page they left allows the village, the clans or Staff Home, and no fight and no event is on. */
function resurrection_page_free(): bool {
    global $session, $baseaccount;
    if ((string)($session['user']['badguy'] ?? '') !== '' || (string)($session['user']['specialinc'] ?? '') !== '') return false;
    foreach (array_keys(array_filter(\Resurrection\Security\NavigationState::read($baseaccount['allowednavs'] ?? ''))) as $link) {
        if (preg_match('/\A(?:village|clan|superuser)\.php(?=[?#]|\z)/', $link) === 1) return true;
    }
    return false;
}

/**
 * Where the page's two doors lead, each by its name, for the one who may go there now: 'clan', the clan's own page, for the living, and with Multiple Cities on where the
 * warriors' list offers the clan halls, and 'edituser', the account, for staff who edit accounts.
 *
 * @param array<string, mixed> $target the page's account
 * @return array<string, string>
 */
function resurrection_page_doors(array $target): array {
    global $session;
    $doors = [];
    if (resurrection_page_clan($target)) {
        $link = 'clan.php?detail=' . (int)$target['clanid'];
        // The module blocks the halls away from the capital and home as villagenav() asks it, which this page does not call.
        modulehook('villagenav', [], false, 'cities');
        if (!empty($session['user']['alive']) && !is_blocked('clan.php') && !is_blocked($link)) $doors['clan'] = $link;
    }
    if (((int)$session['user']['superuser'] & SU_EDIT_USERS) !== 0 && !resurrection_player_is_me((int)$target['acctid'])) $doors['edituser'] = 'user.php?op=edit&userid=' . (int)$target['acctid'];
    return $doors === [] || !resurrection_page_free() ? [] : $doors;
}

/**
 * Whether the page names a clan.
 *
 * @param array<string, mixed> $target
 */
function resurrection_page_clan(array $target): bool {
    return (string)($target['clanname'] ?? '') !== '' && (bool)getsetting('allowclans', false);
}

/**
 * A door, pressed: asked again whether it is open, its one address allowed beside those of the page the player left, and there by a 303. Else 409, with nothing changed.
 *
 * @param array<string, mixed>|null $target
 */
function resurrection_page_door(string $door, ?array $target): never {
    $to = $target === null ? null : (resurrection_page_doors($target)[$door] ?? null);
    if ($to === null) resurrection_talk_refused(409, "You can't go there from where you are in the game. Nothing was changed.");
    addnav('', $to);
    saveuser();
    header('Location: ' . $to, true, 303);
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The request.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The account a page is of: by its number, or, as 1.1.2's links had it, by its login. The value is bound as plain text; a missing one finds nobody.
 *
 * @return array<string, mixed>|null
 */
function resurrection_page_account(mixed $char): ?array {
    $char = is_string($char) ? $char : '';
    $accounts = db_prefix('accounts');
    $clans = db_prefix('clans');
    return db_query('SELECT login, name, level, sex, title, ctitle, specialty, hashorse, acctid, resurrections, bio, biotime, dragonkills, race, clanname, clanshort, clanrank, ' . $accounts . '.clanid, laston, loggedin FROM ' . $accounts
        . ' LEFT JOIN ' . $clans . ' ON ' . $accounts . '.clanid = ' . $clans . '.clanid WHERE ' . (is_numeric($char) ? 'acctid' : 'login') . ' = ?', true, [$char])[0] ?? null;
}

/**
 * What a form of the page's holds that its player typed, to be kept on a refusal: each its label and its text.
 *
 * @return list<array{0: string, 1: string, 2: bool}>
 */
function resurrection_page_typed(): array {
    $labels = ['reply' => 'Your reply, not posted:', 'reason' => 'Your reason, not sent:', 'motto' => 'Your motto, not saved:', 'words' => 'Your words, not saved:'];
    for ($n = 1; $n <= RESURRECTION_PAGE_LINKS; $n++) $labels['link' . $n] = 'A link of yours, not saved:';
    $kept = [];
    foreach ($labels as $name => $label) if (is_string($_POST[$name] ?? null) && trim($_POST[$name]) !== '') $kept[] = [$label, $_POST[$name], $name === 'reason'];
    return $kept;
}

/** A form of the page's whose player's session ran out meanwhile: the answer the feed gives, with what was typed. */
function resurrection_page_signed_out(): never {
    resurrection_refuse_paper(403, 'A player\'s page requires authentication.', 'Signed Out', "You're signed out, so nothing was changed. Log in to go on.", ['Go to the Login', 'index.php'], resurrection_page_typed(), false);
}

/** bio.php: a player's page, what is pressed there, and Edit Your Page. */
function resurrection_page_run(): never {
    header('Cache-Control: no-store');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    if (($_GET['op'] ?? null) === 'edit') resurrection_page_edit($post);
    $source = $post ? $_POST : $_GET;
    $target = resurrection_page_account($source['char'] ?? null);
    $at = resurrection_page_asked($source);
    if ($target !== null) $at['player'] = (int)$target['acctid'];
    $GLOBALS['resurrection_feed_page'] = $at;
    if ($post) {
        resurrection_form_refusal(static fn (): never => resurrection_talk_refused(403, RESURRECTION_OLD_FORM, resurrection_page_typed()));
        resurrection_page_press($target);
        addcommentary();
        resurrection_talk_refused(400, 'That request cannot be read. Nothing was changed.');
    }
    if ($target === null) resurrection_page_gone($at);
    resurrection_page_show($target, $at);
}

/**
 * A press of the page's own, a door or "Report This Page", is done and ends the request; a post's buttons and Follow and Block are the talk's (addcommentary()). No
 * line is said here.
 *
 * @param array<string, mixed>|null $target
 */
function resurrection_page_press(?array $target): void {
    if (isset($_POST['insertcommentary'])) resurrection_talk_refused(400, 'That request cannot be read. Nothing was changed.');
    $press = $_POST['press'] ?? null;
    if (!is_string($press) || preg_match('/\A(clan|edituser|reportpage):([1-9][0-9]{0,9})\z/', $press, $asked) !== 1) return;
    resurrection_require_post();
    tlschema('commentary');
    if (($_POST['section'] ?? null) !== RESURRECTION_PLAYER_PAGE || $asked[2] !== (string)$GLOBALS['resurrection_feed_page']['player']) resurrection_talk_refused(400, 'That request cannot be read. Nothing was changed.');
    if ($asked[1] !== 'reportpage') resurrection_page_door($asked[1], $target);
    resurrection_page_report_press((int)$asked[2], $target);
}

/**
 * "Report This Page": a page of its own asks what is wrong, and its answer sends the report.
 *
 * @param array<string, mixed>|null $target
 */
function resurrection_page_report_press(int $id, ?array $target): never {
    if (!isset($_POST['send'])) {
        resurrection_talk_done('page', resurrection_page_reportable($id));
        if ($target === null) resurrection_talk_refused(404, RESURRECTION_TALK_REFUSALS['page']['gone']);
        resurrection_talk_page('Report a Page', static fn () => resurrection_page_ask_report($target));
    }
    $reason = $_POST['reason'] ?? '';
    $reason = is_string($reason) ? $reason : '';
    resurrection_talk_done('page', resurrection_page_report($id, $reason), trim($reason) === '' ? [] : [['Your reason, not sent:', $reason, true]]);
    resurrection_talk_say(RESURRECTION_PLAYER_PAGE, (string)translate_inline('Reported. Staff will look at it.'));
    resurrection_feed_back();
}

/**
 * The page that asks for a report's reason: whose page it is, with the motto, the words and the links as they stand there, and a reason that can stay empty.
 *
 * @param array<string, mixed> $target
 */
function resurrection_page_ask_report(array $target): void {
    $text = static fn (string $words): string => resurrection_comment_attribute((string)translate_inline($words));
    $own = resurrection_page_own($target, resurrection_page_kept((int)$target['acctid']));
    $links = implode('', array_map(static fn (string $link): string => '<div>' . resurrection_comment_attribute(substr($link, strlen('https://'))) . '</div>', $own['links']));
    output_notl('`0');
    rawoutput("<form action='" . resurrection_talk_posts_to() . "' method='POST' class='rz-paperform rz-report'>" . resurrection_csrf_field() . resurrection_post_hidden(resurrection_talk_hands_on(RESURRECTION_PLAYER_PAGE)) . "<input type='hidden' name='send' value='1'>"
        . "<input type='hidden' name='press' value='reportpage:" . (int)$target['acctid'] . "'><blockquote class='rz-reported'><div class='rz-reported-name'><span class='rz-comment-name'>" . resurrection_comment_markup((string)$target['name']) . '</span></div>'
        . implode('', array_map(static fn (string $part): string => $part === '' ? '' : "<div class='rz-reported-words'>" . $part . '</div>', [$own['motto'], $own['words'], $links])) . '</blockquote>'
        . "<div class='rz-field'><label for='rz-report-reason'>" . $text('What is wrong with it?') . "</label><input type='text' id='rz-report-reason' name='reason' maxlength='" . RESURRECTION_REPORT_REASON . "' autocomplete='off' aria-describedby='rz-report-help'>"
        . "<p class='rz-help' id='rz-report-help'>" . resurrection_comment_attribute((string)sprintf_translate('You can leave this empty. %s letters at most.', RESURRECTION_REPORT_REASON)) . '</p></div>'
        . "<p class='rz-hint'>" . $text('Staff read every report, and see who sent it. The player is not told, and the page stays as it is until staff decide.') . '</p>'
        . "<div class='rz-daybar'><button type='submit' class='" . resurrection_button_class(true) . " rz-button-big'" . resurrection_button_once() . '>' . $text('Report It') . '</button>'
        . "<a class='rz-quietlink' href='" . resurrection_comment_attribute(resurrection_talk_way()) . "'>" . $text('Never mind') . '</a></div></form>');
}

/**
 * The page of a character that isn't there any more.
 *
 * @param array{tab: string, page: int, players: int, player: int, show: string, from: string} $at
 */
function resurrection_page_gone(array $at): never {
    paper_header('Character has been deleted');
    resurrection_small_page();
    output('This character is already deleted.');
    resurrection_way_out(...resurrection_page_back($at['from']));
    paper_footer();
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a player says of themselves, each part as it is shown, as markup, '' where there is none: the motto and the words through the word filter, with their
 * colors, and the links that are still allowed, where the player's are open. A motto or words that staff stopped show on nobody's page (maintenance task 99; until then
 * "Blocked for inappropriate usage" stood there). What the filter says to a moderator is 'filter'.
 *
 * @param array<string, mixed> $target the page's account
 * @param array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string} $page
 * @return array{motto: string, words: string, links: list<string>, filter: string}
 */
function resurrection_page_own(array $target, array $page): array {
    $shown = [];
    $filter = resurrection_village_heard(static function () use ($target, $page, &$shown): void {
        foreach (['motto' => $page['blocked'] ? '' : $page['motto'], 'words' => (string)($target['biotime'] ?? '') > '9000-01-01' ? '' : (string)$target['bio']] as $part => $text) $shown[$part] = $text === '' ? '' : resurrection_nav_label(holidayize(soap($text), 'output'));
    });
    return ['motto' => (string)$shown['motto'], 'words' => (string)$shown['words'], 'filter' => $filter,
        'links' => !resurrection_page_links_open($target) ? [] : array_values(array_filter($page['links'], static fn (string $link): bool => $link !== '' && resurrection_page_link_error($link) === null))];
}

/**
 * The page: who they are, what they say of themselves, what can be done and how many follow them, over Posts or Honors. The hooks run as often and in the order
 * they did when the page was the game's, whatever tab is open.
 *
 * @param array<string, mixed> $target the page's account
 * @param array{tab: string, page: int, players: int, player: int, show: string, from: string} $at
 */
function resurrection_page_show(array $target, array $at): never {
    global $session;
    $id = (int)$target['acctid'];
    $mine = resurrection_player_is_me($id);
    $name = (string)full_sanitize($target['name']);
    $called = resurrection_post_name($target);
    // The title a player bought is for that name alone, and when their words were written for what staff stopped: the hooks are given what they were.
    $written = $target['biotime'];
    unset($target['ctitle'], $target['biotime']);
    $back = resurrection_page_back($at['from']);
    $target['login'] = rawurlencode((string)$target['login']);
    $target['return_link'] = $back[0];
    $kept = resurrection_page_kept($id);
    // On their own page their portrait and name in the frame are no link (maintenance task 94).
    $GLOBALS['resurrection_on_own_page'] = $mine;
    paper_header('%s', $name);
    output_notl('`0');

    rawoutput(resurrection_page_heard('biotop', $target));
    $doors = [];
    $who = resurrection_page_who($target, $doors);
    $mount = resurrection_page_mount($target);
    $GLOBALS['resurrection_bio_numbers'] = [];
    $lines = resurrection_page_heard('biostat', $target);
    $numbers = $GLOBALS['resurrection_bio_numbers'];
    $GLOBALS['resurrection_bio_numbers'] = null;
    $more = resurrection_page_heard('bioinfo', $target);
    $own = resurrection_page_own(['biotime' => $written] + $target, $kept);
    $art = resurrection_comment_portrait($id, (string)$target['race']) ?? \Resurrection\Ui\Art::portrait('', $name);
    $acts = resurrection_page_heard('bioactions', $target);

    $voice = resurrection_page_voice($id);
    $pinned = resurrection_page_pinned($id, $voice);
    $count = resurrection_page_count($voice);
    $counts = resurrection_follow_counts($id);
    $blocks = !$mine && resurrection_blocks($id);
    $posts = $at['show'] === 'posts' ? resurrection_page_posts($at, $voice, $pinned, $count) : null;
    if ($posts !== null) $at = $posts['at'];
    resurrection_talk_grant('feed', RESURRECTION_PLAYER_PAGE);
    resurrection_talk_grant('talk', RESURRECTION_PLAYER_PAGE);

    // What the last press did stands over its post, or with none there, or for one of the page itself, under the buttons.
    $said = $posts !== null && $posts['said'] ? '' : resurrection_feed_said();
    $button = static fn (string $press, string $words, bool $gold = false): string => resurrection_post_button(['section' => RESURRECTION_PLAYER_PAGE], $press, resurrection_comment_attribute((string)translate_inline($words)), " class='" . resurrection_button_class($gold) . "'");
    if ($mine) $do = "<a class='" . resurrection_button_class() . "' href='" . resurrection_comment_attribute(resurrection_page_edit_address($at['from'])) . "'>" . resurrection_comment_attribute((string)translate_inline('Edit Your Page')) . '</a>' . $acts;
    else {
        $do = ($blocks ? '' : (resurrection_follows($id) ? $button('unfollow:' . $id, 'Unfollow') : $button('follow:' . $id, 'Follow', true)))
            . "<a href='mail.php?op=write&amp;to=" . $target['login'] . "' class='" . resurrection_button_class() . "'>" . resurrection_comment_attribute((string)translate_inline('Send Mail')) . '</a>' . $acts
            . resurrection_page_dots($id, $called, $blocks, isset($doors['edituser']));
    }
    if ($blocks) $said .= "<div class='rz-boardline'><span>" . resurrection_comment_attribute((string)translate_inline('You blocked this player.')) . '</span>' . $button('unblock:' . $id, 'Unblock') . '</div>';

    $banner = \Resurrection\Ui\Art::banner($kept['banner']);
    rawoutput(($posts !== null && $posts['said'] ? '' : "<span id='" . RESURRECTION_FEED_AT . "'></span>")
        . ($banner === null ? '' : "<div class='rz-scene rz-cover'><img class='rz-scene-img' src='" . resurrection_comment_attribute($banner['src']) . "' alt='' width='" . $banner['width'] . "' height='" . $banner['height'] . "'></div>")
        . "<div class='rz-profile" . ($banner === null ? ' rz-profile-plain' : '') . "'><div class='rz-profile-top'>"
        . ($art === null ? '' : "<img class='rz-profile-face' src='" . resurrection_comment_attribute($art['src']) . "' alt='" . resurrection_comment_attribute($art['alt']) . "' width='" . (int)$art['width'] . "' height='" . (int)$art['height'] . "'>")
        . "<div class='rz-profile-acts'>" . $do . '</div></div>' . $said
        . ($own['motto'] === '' ? '' : "<p class='rz-profile-motto'>" . $own['motto'] . '</p>') . $who
        . ($own['words'] === '' ? '' : "<div class='rz-profile-words'>" . $own['words'] . '</div>')
        . ($more === '' ? '' : "<div class='rz-profile-more'>" . $more . '</div>') . resurrection_page_links($own['links'])
        . ($own['filter'] === '' ? '' : "<div class='rz-profile-more'>" . $own['filter'] . '</div>')
        . resurrection_page_counts([[$count, 'Post', 'Posts'], [$counts['following'], 'Following', 'Following'], [$counts['followers'], 'Follower', 'Followers']]) . '</div>'
        . resurrection_talk_form(RESURRECTION_PLAYER_PAGE, $at['page'], $posts['all'] ?? 0, resurrection_page_fields($at)) . resurrection_page_tabs($at));
    if ($posts !== null) {
        rawoutput($posts['html'] . ($posts['none'] ? "<div class='rz-feed-none'><p class='rz-empty'>" . resurrection_comment_attribute($mine ? (string)translate_inline("You haven't said anything in the open yet.")
            : (string)sprintf_translate("%s hasn't said anything in the open yet.", $called)) . '</p></div>' : '') . $posts['foot']);
    } else {
        resurrection_page_honors($target, $numbers, $mount, $lines, $name);
    }
    rawoutput(resurrection_page_heard('bioend', $target));
    resurrection_way_out($back[0], $back[1]);
    paper_footer();
    exit;
}

/**
 * What a module prints on the page, by the hook it prints in: a paper has its words, without its links and its buttons to a page of the game's (resurrection_paper_words()), and
 * a link to another player's page leads back to where this one was opened.
 *
 * @param 'biotop'|'biostat'|'bioinfo'|'bioactions'|'bioend' $hook
 * @param array<string, mixed> $target
 */
function resurrection_page_heard(string $hook, array $target): string {
    $html = resurrection_paper_words(resurrection_village_heard(static function () use ($hook, $target): void {
        // Each by its name, which is how the game's hooks are found.
        match ($hook) {
            'biotop' => modulehook('biotop', $target),
            'biostat' => modulehook('biostat', $target),
            'bioinfo' => modulehook('bioinfo', $target),
            'bioactions' => modulehook('bioactions', $target),
            'bioend' => modulehook('bioend', $target),
        };
    }));
    $from = resurrection_page_from();
    return $from === '' ? $html : (string)preg_replace('/(\bhref=(["\'])bio\.php\?char=[A-Za-z0-9%]+)(?=\2)/', '$1' . str_replace('&', '&amp;', $from), $html);
}

/**
 * The lines on who they are: the level, the race and the specialty, with the clan and the rank in it, and whether they are online. The clan's name is a door where it is open
 * (resurrection_page_doors()), else text.
 *
 * @param array<string, mixed> $target
 * @param array<string, string> $doors gets the doors that are open
 */
function resurrection_page_who(array $target, array &$doors): string {
    $clan = '';
    if (resurrection_page_clan($target)) {
        $ranks = [CLAN_APPLICANT => '`!Applicant`0', CLAN_MEMBER => '`#Member`0', CLAN_OFFICER => '`^Officer`0', CLAN_LEADER => '`&Leader`0', CLAN_FOUNDER => '`$Founder'];
        $ranks = modulehook('clanranks', ['ranks' => $ranks, 'clanid' => $target['clanid']]);
        tlschema('clans'); //just to be in the right schema
        array_push($ranks['ranks'], '`$Founder');
        $ranks = translate_inline($ranks['ranks']);
        tlschema();
        $doors = resurrection_page_doors($target);
        $clan = resurrection_comment_markup((string)$target['clanname']);
        if (isset($doors['clan'])) $clan = resurrection_post_button(['section' => RESURRECTION_PLAYER_PAGE], 'clan:' . (int)$target['acctid'], $clan, " class='rz-profile-clan'");
        // The words round the clan's name are text; the name is markup already.
        $clan = '. ' . resurrection_plain_text(sprintf_translate($target['clanrank'] == CLAN_APPLICANT ? '%s to' : '%s in', $ranks[$target['clanrank']] ?? '')) . ' ' . $clan;
    } else {
        $doors = resurrection_page_doors($target);
    }
    $specialties = modulehook('specialtynames', ['' => translate_inline('Unspecified')]);
    $who = resurrection_player_level($target['level'], $target['race']);
    if ($target['specialty'] != '' && isset($specialties[$target['specialty']])) $who .= ', ' . $specialties[$target['specialty']];
    $online = $target['loggedin'] && time() - (int)strtotime((string)$target['laston']) < (int)getsetting('LOGINTIMEOUT', 900);
    return "<p class='rz-profile-line'>" . resurrection_plain_text($who) . $clan . "</p><p class='rz-person-status" . ($online ? ' rz-person-online' : '') . "'>" . resurrection_plain_text(translate_inline($online ? 'Online now' : 'Offline')) . '</p>';
}

/**
 * Their mount's name, as a module may have it.
 *
 * @param array<string, mixed> $target
 */
function resurrection_page_mount(array $target): string {
    $mount = db_fetch_assoc(db_query_cached('SELECT * FROM ' . db_prefix('mounts') . ' WHERE mountid=?', "mountdata-{$target['hashorse']}", 3600, [(int)$target['hashorse']]));
    // Without a mount there is no row.
    $mount = is_array($mount) ? $mount : [];
    $mount['acctid'] = $target['acctid'];
    $mount = modulehook('bio-mount', $mount);
    return (string)($mount['mountname'] ?? '') === '' ? (string)translate_inline('`iNone`i') : (string)$mount['mountname'];
}

/** The page's three dots: Block, which isn't there for one who is blocked already, "Report This Page", and for staff where the door is open "Edit User". */
function resurrection_page_dots(int $id, string $called, bool $blocks, bool $edit): string {
    $presses = [...($blocks ? [] : [['block:' . $id, sprintf_translate('Block %s', $called)]]), ['reportpage:' . $id, translate_inline('Report This Page')], ...($edit ? [['edituser:' . $id, translate_inline('Edit User')]] : [])];
    $html = '';
    foreach ($presses as [$press, $words]) $html .= '<li>' . resurrection_post_button(['section' => RESURRECTION_PLAYER_PAGE], $press, resurrection_comment_attribute((string)$words)) . '</li>';
    return "<details class='rz-post-more'><summary aria-label='" . resurrection_comment_attribute((string)translate_inline('More')) . "'>" . resurrection_post_icon('dots') . "</summary><ul class='rz-post-menu'>" . $html . '</ul></details>';
}

/** @param list<string> $links addresses that are allowed */
function resurrection_page_links(array $links): string {
    if ($links === []) return '';
    $html = '';
    foreach ($links as $link) {
        $html .= '<li>' . resurrection_post_icon('link', 16) . "<a href='" . resurrection_comment_attribute($link) . "' rel='nofollow ugc noopener noreferrer'>" . resurrection_comment_attribute(substr($link, strlen('https://'))) . '</a></li>';
    }
    return "<ul class='rz-profile-links' aria-label='" . resurrection_comment_attribute((string)translate_inline('Links')) . "'>" . $html . '</ul>';
}

/** @param list<array{0: int, 1: string, 2: string}> $counts each with its word for one and for more */
function resurrection_page_counts(array $counts): string {
    $html = '';
    foreach ($counts as [$count, $one, $many]) $html .= '<li><b>' . number_format($count) . '</b> ' . resurrection_comment_attribute((string)translate_inline($count === 1 ? $one : $many)) . '</li>';
    return "<ul class='rz-counts'>" . $html . '</ul>';
}

/** @param array{tab: string, page: int, players: int, player: int, show: string, from: string} $at */
function resurrection_page_tabs(array $at): string {
    $html = '';
    foreach (['posts' => 'Posts', 'honors' => 'Honors'] as $tab => $words) {
        $html .= "<a class='button' href='" . resurrection_comment_attribute(resurrection_page_url(['show' => $tab, 'page' => 1] + $at)) . "'" . ($tab === $at['show'] ? " aria-current='page'" : '') . '><span>' . resurrection_comment_attribute((string)translate_inline($words)) . '</span></a>';
    }
    return "<nav class='rz-boardtabs rz-feedtabs rz-pagetabs' aria-label='" . resurrection_comment_attribute((string)translate_inline('This page')) . "'>" . $html . '</nav>';
}

/**
 * Posts: the list and the foot, as markup, with what the last press did over its post where that stands there.
 *
 * @param array{tab: string, page: int, players: int, player: int, show: string, from: string} $at
 * @return array{at: array{tab: string, page: int, players: int, player: int, show: string, from: string}, html: string, foot: string, none: bool, said: bool, all: int}
 */
function resurrection_page_posts(array $at, int $voice, int $pinned, int $count): array {
    global $session;
    $dead = empty($session['user']['alive']);
    $list = resurrection_page_list($voice, $pinned, $at['page'], $count);
    $at['page'] = $list['page'];
    $GLOBALS['resurrection_feed_page'] = $at;
    [$line, $all] = resurrection_feed_opens($at);
    $ids = array_map('intval', array_column($list['rows'], 'commentid'));
    $view = resurrection_page_view($at, $dead, $pinned);
    $items = '';
    $told = [];
    $shown = false;
    foreach (resurrection_posts_heard(resurrection_posts_built($list['rows'], resurrection_posts_hanging($ids, $all > 0 ? [$all] : [], true), $view)) as $post) {
        $speaks = resurrection_feed_speaks($post['section'], $dead);
        $told[$post['id']] = resurrection_post_told($post['now'], $speaks);
        $items .= resurrection_feed_opened(resurrection_post_item($post, $view, $speaks), $line, $shown);
    }
    $pages = [];
    if ($list['older']) $pages[] = [(string)translate_inline('Older'), resurrection_page_url(['page' => $at['page'] + 1] + $at)];
    if ($at['page'] > 1) $pages[] = [(string)translate_inline('Newer'), resurrection_page_url(['page' => $at['page'] - 1] + $at)];
    return ['at' => $at, 'html' => resurrection_feed_posts($at, $items, $told), 'foot' => resurrection_talk_foot($pages, [(string)translate_inline('Refresh'), resurrection_page_url($at)]), 'none' => $items === '', 'said' => $shown, 'all' => $all];
}

/**
 * Honors: the numbers, the game's with a module's among them, what biostat printed, and the news of them.
 *
 * @param array<string, mixed> $target
 * @param list<array{label: string, value: string}> $numbers
 */
function resurrection_page_honors(array $target, array $numbers, string $mount, string $lines, string $name): void {
    $genders = translate_inline(['Male', 'Female']);
    $facts = [[translate_inline('Dragon kills'), number_format((int)$target['dragonkills'])]];
    foreach ($numbers as $number) $facts[] = [$number['label'], $number['value']];
    $facts[] = [translate_inline('Resurrections'), number_format((int)$target['resurrections'])];
    $facts[] = [translate_inline('Mount'), $mount];
    $facts[] = [translate_inline('Gender'), $genders[$target['sex']]];
    // The title is one only when the name does not begin with it.
    $title = trim((string)full_sanitize((string)$target['title']));
    if ($title !== '' && !str_starts_with($name . ' ', $title . ' ')) $facts[] = [translate_inline('Title'), $title];
    $html = '';
    foreach ($facts as [$label, $value]) $html .= '<div><dt>' . resurrection_plain_text($label) . '</dt><dd>' . resurrection_plain_text($value) . '</dd></div>';
    rawoutput("<dl class='rz-facts rz-pagefacts'>" . $html . '</dl>' . ($lines === '' ? '' : "<div class='rz-person-lines'>" . $lines . '</div>')
        . '<h2>' . resurrection_plain_text(translate_inline('Recent Accomplishments (and Defeats)')) . '</h2>');
    // The two days with a name, in relativedate()'s words.
    $days = [date('Y-m-d') => translate_inline('Today', 'datetime'), date('Y-m-d', (int)strtotime('-1 day')) => translate_inline('Yesterday', 'datetime')];
    $last = '';
    $html = '';
    tlschema('news');
    foreach (db_query('SELECT * FROM ' . db_prefix('news') . ' WHERE accountid=? ORDER BY newsdate DESC,newsid ASC LIMIT 100', true, [(int)$target['acctid']]) as $row) {
        // A stored line whose arguments fail the schema is skipped; any other is the Daily News' own (maintenance task 71, lib/news_line.php).
        $line = resurrection_news_line($row);
        if ($line === null) continue;
        $date = (string)$row['newsdate'];
        $day = $last === $date ? '' : ($days[date('Y-m-d', (int)strtotime($date))] ?? date('D, M d', (int)strtotime($date)));
        $last = $date;
        $html .= "<li><span class='rz-lately-day'>" . resurrection_plain_text($day) . "</span><div class='rz-newswords'>" . $line['html'] . '</div></li>';
    }
    tlschema();
    rawoutput($html === '' ? "<p class='rz-people-note'>" . resurrection_plain_text(translate_inline('Nothing yet.')) . '</p>' : "<ol class='rz-lately'>" . $html . '</ol>');
}

// ---------------------------------------------------------------------------------------------------------------------
// Edit Your Page.
// ---------------------------------------------------------------------------------------------------------------------

/** Edit Your Page's address, its way back's with it. */
function resurrection_page_edit_address(string $from): string {
    return RESURRECTION_PAGE_ADDRESS . '?op=edit' . RESURRECTION_PAGE_FROM[$from];
}

/** Edit Your Page: the page, and its one Save, which leads to the player's page or comes back with what is wrong under each box and everything that was typed and picked. */
function resurrection_page_edit(bool $post): never {
    global $session;
    require_once __DIR__ . '/player_mutation.php';
    $uid = (int)$session['user']['acctid'];
    $at = ['player' => $uid] + resurrection_page_asked($post ? $_POST : $_GET);
    $GLOBALS['resurrection_feed_page'] = $at;
    $faults = [];
    if ($post) {
        $back = ['Return to the page', resurrection_page_edit_address($at['from'])];
        resurrection_form_refusal(static fn (): never => resurrection_refuse_paper(403, RESURRECTION_OLD_FORM, 'Edit Your Page', RESURRECTION_OLD_FORM, $back, resurrection_page_typed()));
        resurrection_require_post();
        try {
            $faults = resurrection_page_save($_POST);
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
            resurrection_refuse_paper(500, 'Your page was not saved.', 'Edit Your Page', 'Your page was not saved. Nothing was changed.', $back, resurrection_page_typed());
        }
        if ($faults === []) {
            resurrection_talk_say(RESURRECTION_PLAYER_PAGE, (string)translate_inline('Your page is saved.'));
            // Where every press of the page opens it: without a place of its own the browser would keep the form's, which names a reason.
            header('Location: ' . resurrection_page_url(['show' => 'posts', 'page' => 1] + $at) . '#' . RESURRECTION_FEED_AT, true, 303);
            exit;
        }
        // What can't be read at all is a bad request; what the player may not have, and a form that was used, is not now.
        http_response_code(in_array(400, array_column($faults, 0), true) ? 400 : 409);
    }
    paper_header('Edit Your Page');
    output_notl('`0');
    resurrection_page_form($at['from'], $post ? $_POST : null, $faults);
    resurrection_way_out(resurrection_page_url(['show' => 'posts', 'page' => 1] + $at), 'Your Page');
    paper_footer();
    exit;
}

/**
 * Saves what Edit Your Page sent, in one transaction, and only what changed; what is wrong with it, by its field, and then nothing is changed.
 *
 * A form that was used already is refused, but for one that holds nothing new: the second of two presses, whose first was saved, gets the same answer.
 *
 * @param array<mixed> $post
 * @return array<string, array{0: int, 1: string}>
 */
function resurrection_page_save(array $post): array {
    global $session;
    try { \Resurrection\Security\ActionToken::consume($_SESSION, 'page-edit', (string)(int)$session['user']['acctid'], $post['action_token'] ?? null); }
    catch (DomainException) {
        [$faults, $changes] = resurrection_page_examine($post);
        return $faults === [] && $changes === [] ? [] : ['' => [409, (string)translate_inline('That action has expired. Nothing was changed.')]] + $faults;
    }
    try {
        resurrection_player_mutation(static function () use ($post): void {
            global $session;
            $uid = (int)$session['user']['acctid'];
            [$faults, $changes] = resurrection_page_examine($post);
            if ($faults !== []) throw new ResurrectionPageRefused($faults);
            if (isset($changes['portrait'])) {
                $chosen = modulehook('chooseportrait', ['acctid' => $uid, 'portrait' => $changes['portrait'], 'done' => false, 'refused' => '']);
                if (empty($chosen['done'])) throw new ResurrectionPageRefused(['portrait' => [409, is_string($chosen['refused'] ?? null) && $chosen['refused'] !== '' ? $chosen['refused'] : (string)translate_inline("You don't own that portrait. Nothing was changed.")]]);
            }
            if (isset($changes['words'])) {
                $session['user']['bio'] = $changes['words'];
                $session['user']['biotime'] = date('Y-m-d H:i:s');
            }
            unset($changes['portrait'], $changes['words']);
            resurrection_page_write($uid, $changes);
        });
    } catch (ResurrectionPageRefused $refused) {
        return $refused->faults;
    }
    return [];
}

/**
 * What Edit Your Page sent, looked at against what is there: what is wrong with each field, and what of it is new, as it is stored. Nothing is changed.
 *
 * @param array<mixed> $post
 * @return array{0: array<string, array{0: int, 1: string}>, 1: array<string, string>}
 */
function resurrection_page_examine(array $post): array {
    global $session;
    $user = $session['user'];
    $page = resurrection_page_kept((int)$user['acctid']);
    $portraits = resurrection_page_portraits();
    $links = array_map(static fn (int $n): string => 'link' . $n, range(1, RESURRECTION_PAGE_LINKS));
    $fields = ['banner', 'motto', 'words', ...$links, ...($portraits === null ? [] : ['portrait'])];
    if (array_diff(array_keys($post), ['csrf_token', 'action_token', 'from', ...$fields]) !== [] || array_filter($post, static fn (mixed $value): bool => !is_string($value)) !== []) {
        return [['' => [400, (string)translate_inline('That form holds something this page does not take. Nothing was changed.')]], []];
    }
    $faults = $changes = [];

    if (isset($post['portrait'])) {
        $portrait = $portraits['list'][$post['portrait']] ?? null;
        if ($portrait === null) $faults['portrait'] = [409, (string)translate_inline("You don't own that portrait. Nothing was changed.")];
        elseif (!$portrait['worn']) $changes['portrait'] = $post['portrait'];
    }
    if (isset($post['banner'])) {
        $banners = \Resurrection\Ui\Art::BANNERS;
        if (!isset($banners[$post['banner']])) $faults['banner'] = [400, (string)translate_inline('There is no such banner. Nothing was changed.')];
        elseif ($post['banner'] !== resurrection_page_banner($page)) {
            if (resurrection_page_earned($post['banner'], $user)) $changes['banner'] = $post['banner'];
            else $faults['banner'] = [409, (string)translate_inline($banners[$post['banner']][1] === 'dragon' ? 'That banner is for those who slew the Green Dragon. Nothing was changed.' : "That banner is for the Lodge's members. Nothing was changed.")];
        }
    }
    if (isset($post['motto'])) {
        $motto = trim($post['motto'], ' ');
        if ($page['blocked']) $faults['motto'] = [409, (string)translate_inline('You cannot modify your motto. It has been blocked by the administrators! Nothing was changed.')];
        elseif ($motto !== resurrection_page_shown($page['motto'])) {
            $wrong = resurrection_page_motto_error($motto);
            if ($wrong !== null) $faults['motto'] = [400, $wrong];
            elseif ((string)comment_sanitize($motto) !== $page['motto']) $changes['motto'] = (string)comment_sanitize($motto);
        }
    }
    if (isset($post['words'])) {
        [$wrong, $words] = resurrection_page_words($post['words'], (string)$user['bio'], resurrection_page_words_blocked());
        if ($wrong !== null) $faults['words'] = $wrong;
        elseif ($words !== null) $changes['words'] = $words;
    }
    $sent = array_filter($links, static fn (string $field): bool => isset($post[$field]));
    if ($sent !== [] && !resurrection_page_links_open($user)) $faults['links'] = [409, (string)sprintf_translate('Links open at level %s. Nothing was changed.', (int)getsetting('linklevel', 5))];
    else foreach ($sent as $field) {
        $n = (int)substr($field, 4);
        $link = trim($post[$field]);
        if ($link === $page['links'][$n]) continue;
        $wrong = $link === '' ? null : resurrection_page_link_error($link);
        if ($wrong === null) $changes[$field] = $link;
        else $faults[$field] = [400, (string)sprintf_translate('Link %s %s. Nothing was changed.', $n, translate_inline($wrong))];
    }
    return [$faults, $changes];
}

/** Whether staff blocked the player's own words. */
function resurrection_page_words_blocked(): bool {
    global $session;
    return (string)($session['user']['biotime'] ?? '') > '9000-01-01';
}

/** The two sentences for a player whose words staff blocked, as plain text. */
function resurrection_page_words_blocked_says(): string {
    return trim((string)full_sanitize(translate_inline('`$You cannot modify your bio.') . ' ' . translate_inline('It has been blocked by the administrators!`0`n')));
}

/**
 * The player's own words as they were typed: a line's end becomes a space, and what does not fit is refused, never cut.
 *
 * @return array{0: array{0: int, 1: string}|null, 1: string|null} what is wrong, and the words as they are stored, null where nothing is new
 */
function resurrection_page_words(string $typed, string $stored, bool $blocked): array {
    if ($blocked) return [[409, resurrection_page_words_blocked_says()], null];
    if (!mb_check_encoding($typed, 'UTF-8')) return [[400, (string)translate_inline("Your words couldn't be read. Nothing was saved.")], null];
    $words = \Resurrection\Security\MailContent::readable((string)preg_replace('/\R/u', ' ', $typed));
    // Sent back as they stand, or as they would be stored again: there is nothing to save.
    if (in_array((string)comment_sanitize($words), [$stored, (string)comment_sanitize($stored)], true)) return [null, null];
    // The words are stored as comment_sanitize() leaves them, which writes some marks twice, so that is what has to fit.
    $over = \Resurrection\Security\MailContent::lettersOver($words, RESURRECTION_PAGE_WORDS, static fn (string $text): int => mb_strlen((string)comment_sanitize($text), 'UTF-8'));
    if ($over > 0) {
        return [[400, (string)($over === 1 ? translate_inline('Your words are 1 letter too long. Shorten them and save again. Nothing was saved.')
            : sprintf_translate('Your words are %s letters too long. Shorten them and save again. Nothing was saved.', number_format($over)))], null];
    }
    return [null, (string)comment_sanitize($words)];
}

/** @param array{motto: string, blocked: bool, links: array<int, string>, banner: string, pinned: int, changed: ?string} $page */
function resurrection_page_banner(array $page): string {
    $banners = \Resurrection\Ui\Art::BANNERS;
    return isset($banners[$page['banner']]) ? $page['banner'] : (string)array_key_first($banners);
}

/**
 * The form: the portraits a module has for the player, the banners, the motto and the words, the links and one Save. What can't be changed has a line in place of its boxes, and
 * the rest is there to be saved.
 *
 * @param array<mixed>|null $typed what was sent, where it was refused
 * @param array<string, array{0: int, 1: string}> $faults
 */
function resurrection_page_form(string $from, ?array $typed, array $faults): void {
    global $session;
    $user = $session['user'];
    $page = resurrection_page_kept((int)$user['acctid']);
    $text = static fn (string $words): string => resurrection_comment_attribute((string)translate_inline($words));
    $value = static fn (string $field, string $stored): string => is_string($typed[$field] ?? null) ? \Resurrection\Security\MailContent::readable($typed[$field]) : $stored;
    // The first reason has the id the form's address ends in.
    $first = true;
    $why = static function (string $field) use ($faults, &$first): array {
        if (!isset($faults[$field])) return ['', ''];
        $id = $first ? RESURRECTION_PAGE_WHY : RESURRECTION_PAGE_WHY . '-' . $field;
        $first = false;
        return [$id, "<p class='rz-bet-why' id='" . $id . "'>" . resurrection_comment_attribute($faults[$field][1]) . '</p>'];
    };
    $described = static fn (string $at, string $help = ''): string => ($at === '' ? '' : " aria-invalid='true'") . (trim($at . ' ' . $help) === '' ? '' : " aria-describedby='" . trim($at . ' ' . $help) . "'");
    [, $general] = $why('');

    $html = '';
    $portraits = resurrection_page_portraits();
    if ($portraits !== null) {
        $worn = array_key_first(array_filter($portraits['list'], static fn (array $one): bool => $one['worn']));
        $picked = $value('portrait', (string)$worn);
        $picks = [];
        foreach ($portraits['list'] as $key => $one) $picks[] = resurrection_page_pick('portrait', (string)$key, $one['src'], \Resurrection\Ui\Art::PORTRAIT_SIZE, $one['name'], (string)$key === $picked);
        $all = count($picks);
        $rest = array_slice($picks, RESURRECTION_PAGE_PICKS);
        // The picked one is never behind the line that opens the rest.
        $open = array_search($picked, array_map('strval', array_keys($portraits['list'])), true) >= RESURRECTION_PAGE_PICKS;
        [$at, $said] = $why('portrait');
        $html .= resurrection_page_part('Your Portrait', "<div class='rz-facepicks' role='radiogroup' aria-labelledby='rz-page-portrait'" . $described($at) . '>' . implode('', array_slice($picks, 0, RESURRECTION_PAGE_PICKS))
            . ($rest === [] ? '' : "<details class='rz-morepicks'" . ($open ? ' open' : '') . "><summary class='button'>" . resurrection_comment_attribute((string)sprintf_translate('Show All %s', number_format($all))) . "</summary><div class='rz-facepicks'>" . implode('', $rest) . '</div></details>')
            . '</div>' . $said . ($portraits['note'] === '' ? '' : "<p class='rz-help'>" . resurrection_comment_attribute((string)full_sanitize($portraits['note'])) . '</p>'), 'rz-page-portrait');
    }

    $picked = $value('banner', resurrection_page_banner($page));
    $picks = '';
    foreach (\Resurrection\Ui\Art::BANNERS as $banner => [$name, $by]) {
        $art = \Resurrection\Ui\Art::banner($banner);
        $earned = resurrection_page_earned($banner, $user) || $banner === resurrection_page_banner($page);
        $picks .= resurrection_page_pick('banner', $banner, $art === null ? '' : $art['src'], \Resurrection\Ui\Art::SCENE_SIZE, (string)translate_inline($earned ? $name : ($by === 'dragon' ? 'Slay the Green Dragon' : "For the Lodge's members")), $banner === $picked && $earned, !$earned);
    }
    [$at, $said] = $why('banner');
    $html .= resurrection_page_part('Your Banner', "<div class='rz-scenepicks' role='radiogroup' aria-labelledby='rz-page-banner'" . $described($at) . '>' . $picks . '</div>' . $said, 'rz-page-banner');

    [$at, $said] = $why('motto');
    $words = $page['blocked'] ? "<p class='rz-blocked'>" . $text('Your motto has been blocked by the administrators, so you cannot change it.') . '</p>' . $said
        : "<label for='rz-page-motto'>" . $text('Motto') . "</label><input class='input' type='text' id='rz-page-motto' name='motto' value='" . resurrection_comment_attribute($value('motto', resurrection_page_shown($page['motto']))) . "' maxlength='" . RESURRECTION_PAGE_MOTTO . "' autocomplete='off'" . $described($at, 'rz-page-motto-help') . '>' . $said
            . "<p class='rz-help' id='rz-page-motto-help'>" . resurrection_comment_attribute((string)sprintf_translate('One line under your portrait. %s letters at most.', RESURRECTION_PAGE_MOTTO)) . '</p>';
    [$at, $said] = $why('words');
    // The line's end after the tag is the one a browser drops there, so words that begin with one keep it.
    $words .= resurrection_page_words_blocked() ? "<p class='rz-blocked'>" . resurrection_comment_attribute(resurrection_page_words_blocked_says()) . '</p>'
        : "<label for='rz-page-words'>" . $text('A few words') . "</label><textarea class='input' id='rz-page-words' name='words' rows='4'" . $described($at, 'rz-page-words-help') . ">\n" . resurrection_comment_attribute($value('words', resurrection_page_shown((string)$user['bio']))) . '</textarea>' . $said
            . "<p class='rz-help' id='rz-page-words-help'>" . resurrection_comment_attribute((string)sprintf_translate('%s letters at most.', RESURRECTION_PAGE_WORDS)) . '</p>';
    $html .= resurrection_page_part('Your Words', $words);

    $level = (int)getsetting('linklevel', 5);
    if (resurrection_page_links_open($user)) {
        $links = "<p class='rz-help' id='rz-page-links-help'>" . resurrection_comment_attribute((string)sprintf_translate('Up to five, each starting with https. They open at level %s.', $level)) . '</p>';
        for ($n = 1; $n <= RESURRECTION_PAGE_LINKS; $n++) {
            [$at, $said] = $why('link' . $n);
            $links .= "<div class='rz-linkrow'><label for='rz-page-link" . $n . "'><span class='rz-sr'>" . $text('Link') . ' </span>' . $n . "</label><input class='input' type='text' id='rz-page-link" . $n . "' name='link" . $n . "' value='"
                . resurrection_comment_attribute($value('link' . $n, $page['links'][$n])) . "' maxlength='" . RESURRECTION_PAGE_LINK . "' inputmode='url' autocapitalize='off' autocomplete='off' spellcheck='false'" . $described($at, 'rz-page-links-help') . '></div>' . $said;
        }
    } else {
        $links = "<p class='rz-blocked'>" . resurrection_comment_attribute((string)sprintf_translate('Links open at level %s.', $level)) . '</p>' . $why('links')[1];
    }
    $html .= resurrection_page_part('Your Links', $links);

    rawoutput($general . "<form class='rz-editpage' method='POST' action='" . resurrection_comment_attribute(resurrection_page_edit_address($from) . '#' . RESURRECTION_PAGE_WHY) . "'>"
        . resurrection_action_fields('page-edit', (string)(int)$user['acctid']) . ($from === '' ? '' : resurrection_post_hidden(['from' => $from])) . $html
        . "<div class='rz-daybar'><button type='submit' class='" . resurrection_button_class(true) . " rz-button-big'" . resurrection_button_once() . '>' . $text('Save') . '</button></div></form>');
}

/** A part of Edit Your Page under its heading. $inside is HTML. */
function resurrection_page_part(string $heading, string $inside, string $id = ''): string {
    return '<section><h2' . ($id === '' ? '' : " id='" . $id . "'") . '>' . resurrection_comment_attribute((string)translate_inline($heading)) . '</h2>' . $inside . '</section>';
}

/**
 * A picture to pick, its name under it, or, where it isn't earned, the lock and how it is. The picture is loaded as it comes into view.
 *
 * @param array<int, int> $size
 */
function resurrection_page_pick(string $field, string $key, string $src, array $size, string $name, bool $picked, bool $shut = false): string {
    return "<label class='rz-pickcard" . ($shut ? ' rz-pickcard-shut' : '') . "'><input type='radio' name='" . $field . "' value='" . resurrection_comment_attribute($key) . "'" . ($picked ? ' checked' : '') . ($shut ? ' disabled' : '') . '>'
        . ($src === '' ? '' : "<img src='" . resurrection_comment_attribute($src) . "' alt='' width='" . $size[0] . "' height='" . $size[1] . "' loading='lazy'>") . '<span>' . ($shut ? resurrection_post_icon('lock', 18) : '') . resurrection_comment_attribute($name) . '</span></label>';
}
