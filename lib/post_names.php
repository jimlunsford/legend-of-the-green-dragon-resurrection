<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * "@Rowan" (maintenance task 100, its look approved by Jim on 2027-01-02; docs/UI-DESIGN-SPEC.md, "Commentary"; docs/history/maintenance/MAINT100-20270102.md):
 * whom a line said in the open calls, and the list of players while a name is written.
 *
 * - A name calls the one player who shows it, without the title and the colors, in any case of letters (resurrection_shown_name(), lib/names.php). One that two show,
 *   one that isn't letters and digits alone and a locked player's call nobody. The sign-in name is never read here, so nothing can tell whether there is one.
 * - It is asked once, when a player's line is kept, and written down in commentary_names with it: the line, the player and the name as it was typed. What is shown
 *   as a link is found by that table and by the words together, so that what was said before, and what a name meant then, stays.
 * - Only at a public place. At a closed one nothing is asked, written down or shown.
 * - A block changes neither a link nor the list: a line of either is hidden from the other when it is read, by the one rule (lib/posts.php).
 *
 * lib/commentary.php loads it.
 */

/** So many different players a line calls; the rest of its names stay plain words. */
const RESURRECTION_NAMES_CALLED = 5;
/** So many players the list has. */
const RESURRECTION_NAMES_LISTED = 6;
/** So many questions of the list a session has an answer for, in so many seconds. */
const RESURRECTION_NAMES_ASKED = 30;
const RESURRECTION_NAMES_SECONDS = 10;
/** With more names than this in one line every player's is read, and not those alone that could be one of them. */
const RESURRECTION_NAMES_SOUGHT = 10;

/** A name: letters and digits, an accent that stands by itself with its letter. */
const RESURRECTION_NAME = '[\p{L}\p{Nd}][\p{L}\p{M}\p{Nd}]*';
/** The letters that make a color mark of a backtick before them, in the talk (comment_sanitize()). Any other backtick there is one that shows. */
const RESURRECTION_TALK_COLORS = '0-7~!@#$%^&)eEgGjJkKlLmMpPqQRTtVvxXyY';
/** What stands for a name that calls somebody while a holiday has the line: it is in no name, and no text has it. */
const RESURRECTION_NAME_HELD = "\x1F";

/**
 * Each "@" with a name after it, in a line's words: where it stands, in bytes, and the name. The "@" stands at the start, after anything that is no letter and no
 * digit, or after a color mark, whose letter is the mark's; "`@" is itself a color. The name ends where its letters and digits do.
 *
 * @return list<array{0: int, 1: string}>
 */
function resurrection_names_in(string $words): array {
    if (!str_contains($words, '@')) return [];
    preg_match_all('/(?<!`)(?:(?<![\p{L}\p{M}\p{Nd}])|(?<=`[' . RESURRECTION_TALK_COLORS . ']))@(' . RESURRECTION_NAME . ')/u', $words, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    return array_map(static fn (array $name): array => [(int)$name[0][1], (string)$name[1][0]], $found);
}

/** A name as it is compared: in small letters. */
function resurrection_name_small(string $name): string {
    return mb_strtolower($name, 'UTF-8');
}

/**
 * The players whose shown name $wanted takes, by that name in small letters: every one who shows it, a locked one too, so that a name two players have is seen as one.
 *
 * The names are read from their key alone, those that hold the letters of one of $like in their order (as the warriors' list searches, whatever colors stand between
 * them), and the rest of an account only for those whose last word fits: a name that can be called has no space in it.
 *
 * @param list<string> $like names, or how they begin
 * @param Closure(string): bool $wanted
 * @return array<array-key, list<array<string, mixed>>>
 */
function resurrection_names_read(array $like, Closure $wanted): array {
    require_once __DIR__ . '/names.php';
    $all = count($like) > RESURRECTION_NAMES_SOUGHT;
    $patterns = $all ? [] : array_map(static fn (string $name): string => '%' . implode('%', mb_str_split($name, 1, 'UTF-8')) . '%', $like);
    $ids = [];
    foreach (db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . ($all ? '' : ' WHERE ' . implode(' OR ', array_fill(0, count($patterns), 'name LIKE ?'))), true, $patterns) as $row) {
        if (preg_match('/\S+\z/u', resurrection_name_plain((string)$row['name']), $last) === 1 && $wanted(resurrection_name_small($last[0]))) $ids[] = (int)$row['acctid'];
    }
    $players = [];
    foreach (array_chunk($ids, 500) as $some) {
        foreach (db_query('SELECT acctid,name,title,ctitle,race,laston,locked FROM ' . db_prefix('accounts') . ' WHERE acctid IN (' . implode(',', array_fill(0, count($some), '?')) . ')', true, $some) as $row) {
            $shown = resurrection_shown_name($row);
            if (preg_match('/\A' . RESURRECTION_NAME . '\z/u', $shown) === 1 && $wanted(resurrection_name_small($shown))) $players[resurrection_name_small($shown)][] = ['shown' => $shown] + $row;
        }
    }
    return $players;
}

/**
 * Whom a player's line calls, as it is kept (resurrection_comment_treated(), lib/commentary.php): the first five different players, each by their number, with the
 * name as it was typed. The author is one like any other, and is told nothing. At a closed place nobody.
 *
 * @return array<int, string>
 */
function resurrection_names_called(string $section, string $line): array {
    $names = array_column(resurrection_names_in(resurrection_comment_words($line)), 1);
    if ($names === [] || !resurrection_public_place($section)) return [];
    $typed = [];
    foreach ($names as $name) $typed[resurrection_name_small($name)] ??= $name;
    $players = resurrection_names_read(array_values($typed), static fn (string $name): bool => isset($typed[$name]));
    $called = [];
    foreach ($typed as $small => $name) {
        $who = $players[$small] ?? [];
        if (count($who) !== 1 || (int)$who[0]['locked'] !== 0) continue;
        $called[(int)$who[0]['acctid']] = $name;
        if (count($called) === RESURRECTION_NAMES_CALLED) break;
    }
    return $called;
}

/**
 * Writes down whom a line calls, in the transaction that keeps the line.
 *
 * @param array<int, string> $called
 */
function resurrection_names_keep(int $line, array $called): void {
    if ($called === []) return;
    $values = [];
    foreach ($called as $player => $name) array_push($values, $line, $player, $name);
    db_query('INSERT INTO ' . db_prefix('commentary_names') . ' (commentid,acctid,name) VALUES ' . implode(',', array_fill(0, count($called), '(?,?,?)')), true, $values);
}

/**
 * Whom these lines call, each line's by the name in small letters, in one query however many lines there are. A player who is gone or locked is in none: the words
 * stay plain then.
 *
 * @param list<int> $lines
 * @return array<int, array<array-key, int>>
 */
function resurrection_names_of(array $lines): array {
    if ($lines === []) return [];
    $of = [];
    foreach (db_query('SELECT n.commentid,n.acctid,n.name FROM ' . db_prefix('commentary_names') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.acctid WHERE a.locked=0 AND n.commentid IN (' . resurrection_posts_marks($lines) . ')', true, $lines) as $row) {
        $of[(int)$row['commentid']][resurrection_name_small((string)$row['name'])] = (int)$row['acctid'];
    }
    return $of;
}

/**
 * A line with a mark in place of each name that calls somebody, and those names in their order. $from is where the line's words begin.
 *
 * @param array<array-key, int> $calls
 * @return array{0: string, 1: list<string>}
 */
function resurrection_names_held(string $line, int $from, array $calls): array {
    $words = substr($line, $from);
    $names = array_values(array_filter(resurrection_names_in($words), static fn (array $name): bool => isset($calls[resurrection_name_small($name[1])])));
    foreach (array_reverse($names) as [$at, $name]) $words = substr_replace($words, RESURRECTION_NAME_HELD, $at, strlen($name) + 1);
    return [substr($line, 0, $from) . $words, array_column($names, 1)];
}

/**
 * The names back in the place of their marks, each as $shown makes it.
 *
 * @param list<string> $names
 * @param Closure(string): string $shown
 */
function resurrection_names_back(string $text, array $names, Closure $shown): string {
    return $names === [] ? $text : (string)preg_replace_callback('/' . RESURRECTION_NAME_HELD . '/', static function () use (&$names, $shown): string { return $shown((string)array_shift($names)); }, $text);
}

/** A name that calls somebody, as markup: a link to that player's page as the author's name is one, or for a visitor, who has no such page, the name alone. */
function resurrection_name_link(string $name, int $player, string|false $links): string {
    $words = resurrection_comment_attribute('@' . $name);
    return $links === false ? "<span class='rz-at'>" . $words . '</span>'
        : "<a class='rz-at' href='" . resurrection_comment_attribute(resurrection_page_address($player, $links)) . "'" . resurrection_page_quiet($links) . '>' . $words . '</a>';
}

/**
 * The chat feed's answer while a name is written: the players whose name begins so, at most six, who was seen last first, each with the name to put and the row to
 * show: the portrait and the name with its title, as the warriors' list has them for everybody. Neither the reader is among them nor one whom no name can call. It is
 * asked by a POST with the form token, so that no address names a player, and past 30 questions in ten seconds there is no answer.
 *
 * @param array<mixed> $post the request's body, with 'names', the letters after the "@"
 * @param callable(int, string, array<string, string>): array{status: int, headers: array<string, string>, body: array<string, mixed>} $refuse
 * @param callable(array<string, mixed>): array{status: int, headers: array<string, string>, body: array<string, mixed>} $answer
 * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
 */
function resurrection_names_answer(array $post, callable $refuse, callable $answer): array {
    $now = time();
    $asked = array_values(array_filter((array)($_SESSION['names_asked'] ?? []), static fn (mixed $at): bool => is_int($at) && $at <= $now && $now - $at < RESURRECTION_NAMES_SECONDS));
    if (count($asked) >= RESURRECTION_NAMES_ASKED) return $refuse(429, 'Too soon.', ['Retry-After' => (string)(RESURRECTION_NAMES_SECONDS - ($now - $asked[0]))]);
    $_SESSION['names_asked'] = [...$asked, $now];
    $begins = $post['names'] ?? null;
    if (!is_string($begins) || strlen($begins) > 240 || preg_match('/\A' . RESURRECTION_NAME . '\z/u', $begins) !== 1) return $refuse(400, 'Invalid request.', []);
    $begins = resurrection_name_small($begins);
    $reader = resurrection_posts_reader()[0];
    $players = [];
    foreach (resurrection_names_read([$begins], static fn (string $name): bool => str_starts_with($name, $begins)) as $who) {
        if (count($who) === 1 && (int)$who[0]['locked'] === 0 && (int)$who[0]['acctid'] !== $reader) $players[] = $who[0];
    }
    usort($players, static fn (array $one, array $other): int => strcmp((string)$other['laston'], (string)$one['laston']) ?: (int)$one['acctid'] <=> (int)$other['acctid']);
    $players = array_slice($players, 0, RESURRECTION_NAMES_LISTED);
    tlschema('commentary');
    resurrection_posts_prepare();
    $names = [];
    foreach ($players as $player) {
        $art = resurrection_comment_portrait((int)$player['acctid'], (string)($player['race'] ?? ''));
        // The name stands beside it, so the picture says nothing of its own.
        $picture = $art === null ? "<span class='rz-atlist-none'></span>" : "<img src='" . resurrection_comment_attribute($art['src']) . "' alt='' width='" . (int)$art['width'] . "' height='" . (int)$art['height'] . "'>";
        $names[] = ['name' => $player['shown'], 'html' => $picture . '<span>' . resurrection_comment_markup((string)$player['name']) . '</span>'];
    }
    $words = ['list' => (string)translate_inline('Players'), 'count' => (string)(count($names) === 1 ? translate_inline('1 player') : sprintf_translate('%s players', count($names)))];
    tlschema();
    return $answer(['names' => $names, 'words' => $words]);
}
