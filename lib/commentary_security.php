<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/CommentSnapshot.php';
require_once __DIR__ . '/../src/Http/Input.php';
require_once __DIR__ . '/../src/Security/Csrf.php';
require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/moderation_acts.php';

/** A line said in a place that isn't this staff member's to moderate: nothing is changed, and nobody is banned. */
final class ResurrectionCommentNotTheirs extends DomainException {}

/** "Put Back" of a reply whose post is neither in the talk nor in the record, from which it could come back (maintenance task 95). */
final class ResurrectionCommentPostGone extends DomainException {}

/** "Put Back" of a line its author took down (maintenance task 95). */
final class ResurrectionCommentTakenDown extends DomainException {}

/**
 * Taking a line down asks for the place it was said in. This is the rule, for a line said in $section, of every press that
 * takes one down.
 *
 * @param array<string, mixed> $user the staff member's account
 */
function resurrection_comment_theirs(array $user, string $section): bool {
    $bits = (int)($user['superuser'] ?? 0);
    if (($bits & SU_EDIT_COMMENTS) === 0) { return false; }
    // Read as the database compares a section, in capitals or not. A module's own place of a clan's is that clan's too.
    if (preg_match('/\A(clan|pet)-([0-9]*)/i', $section, $place) !== 1) { return true; }
    if (strtolower($place[1]) === 'pet') { return ($bits & SU_EDIT_PETITIONS) !== 0; }
    return ($bits & SU_MODERATE_CLANS) !== 0
        || ((int)($user['clanid'] ?? 0) > 0 && (string)(int)$user['clanid'] === $place[2] && (int)($user['clanrank'] ?? 0) > CLAN_APPLICANT);
}

/**
 * That rule as a condition on a line (c), with its values, for a query that lists or counts lines (maintenance task 99): a line of a place that isn't this staff
 * member's is in none of them.
 *
 * @param array<string, mixed> $user the staff member's account
 * @return array{0: string, 1: list<string>}
 */
function resurrection_comment_theirs_where(array $user): array {
    $bits = (int)($user['superuser'] ?? 0);
    if (($bits & SU_EDIT_COMMENTS) === 0) { return ['1=0', []]; }
    $theirs = ["c.section IS NULL", "(c.section NOT LIKE 'clan-%' AND c.section NOT LIKE 'pet-%')"];
    $values = [];
    if (($bits & SU_EDIT_PETITIONS) !== 0) { $theirs[] = "c.section LIKE 'pet-%'"; }
    if (($bits & SU_MODERATE_CLANS) !== 0) { $theirs[] = "c.section LIKE 'clan-%'"; }
    elseif ((int)($user['clanid'] ?? 0) > 0 && (int)($user['clanrank'] ?? 0) > CLAN_APPLICANT) {
        $theirs[] = 'c.section REGEXP ?';
        $values[] = '^clan-' . (int)$user['clanid'] . '([^0-9]|$)';
    }
    return ['(' . implode(' OR ', $theirs) . ')', $values];
}

/**
 * Hold each line that is still there to that rule, by its own section, read under its lock inside the caller's transaction, and
 * to $shown, whether the page the press was made on shows a place, when it is given.
 *
 * @param array<string, mixed> $user the staff member's account
 * @param non-empty-list<int> $ids
 * @param (callable(string): bool)|null $shown
 * @throws ResurrectionCommentNotTheirs for the first that isn't theirs
 */
function resurrection_comments_theirs(array $user, array $ids, ?callable $shown = null): void {
    $lines = db_query('SELECT commentid,section FROM ' . db_prefix('commentary') . ' WHERE commentid IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY commentid FOR UPDATE', true, $ids);
    foreach ($lines as $line) {
        $section = (string)$line['section'];
        if (!resurrection_comment_theirs($user, $section) || ($shown !== null && !$shown($section))) { throw new ResurrectionCommentNotTheirs('Not a place they moderate.'); }
    }
}

/**
 * One line taken down, by its number in a request ("Take It Down" from a post's dots): the flag, the form's token, the number and the reason are all asked for here. A
 * request without a reason takes nothing down (maintenance task 99; until then the number alone was enough).
 *
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @param array<string, mixed> $post
 * @return array{deleted: int, gone: int, told: list<string>, banned: list<string>, longer: list<string>, nobrowser: list<string>, nobody: int}
 * @throws ResurrectionCommentNotTheirs
 */
function resurrection_delete_comment(array $actor, array $csrfState, string $method, array $post): array {
    if (empty($actor['loggedin']) || (int)($actor['user']['acctid'] ?? 0) < 1 ||
        (((int)($actor['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0)) {
        throw new DomainException('Comment moderation is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $post['csrf_token'] ?? null);
    $id = \Resurrection\Http\Input::integer($post, 'removecomment', 0, 1);
    if ($id < 1) { throw new InvalidArgumentException('Invalid comment ID.'); }
    $why = \Resurrection\Http\Input::string($post, 'why');
    if (resurrection_take_down_wrong($why) !== '') { throw new InvalidArgumentException('A reason is missing.'); }
    return resurrection_moderate_comments($actor, [$id], trim($why), \Resurrection\Http\Input::boolean($post, 'ban'));
}

/**
 * The record's copy of one line, a row of commentary, inside the caller's transaction: the line with its author's name, login, clan rank and
 * clan as they are now, and its number and its author's in columns of their own (maintenance task 95). $byauthor is for a line its author
 * took down while it had an open report (resurrection_post_take_down(), lib/posts.php): $moderator is who took it down, and it can't be put back. $why is the
 * reason its author reads, and $banned whether the same press banned them (maintenance task 99).
 *
 * @param array<string, mixed> $comment
 */
function resurrection_comment_record(int $moderator, array $comment, bool $byauthor, string $why = '', bool $banned = false): void {
    $authors = db_query('SELECT a.name,a.login,a.clanrank,c.clanshort FROM ' . db_prefix('accounts') . ' a LEFT JOIN ' . db_prefix('clans') . ' c ON c.clanid=a.clanid WHERE a.acctid=?', true, [(int)$comment['author']]);
    // Whose post it answers is read from the post when it is put back (maintenance task 97): the copy names the post.
    unset($comment['answered']);
    $comment += db_fetch_assoc($authors) ?: ['name' => 'System', 'login' => '', 'clanrank' => 0, 'clanshort' => ''];
    db_query('INSERT INTO ' . db_prefix('moderatedcomments') . ' (moderator,moddate,comment,commentid,author,byauthor,reason,banned) VALUES (?,?,?,?,?,?,?,?)', true,
        [$moderator, date('Y-m-d H:i:s'), \Resurrection\Security\CommentSnapshot::encode($comment), (int)$comment['commentid'], (int)$comment['author'], (int)$byauthor, $why, (int)$banned]);
}

/**
 * Snapshot one comment for the record and delete it, inside the caller's transaction: the line as it was, or null when it is already gone. $banned has the
 * accounts the same press banned, by their number. Its open reports are closed with the staff member's number (maintenance task 99). Its likes, its reports and
 * its replies stay where they are: the rule for what a player sees hides them with it, and they come back with it (maintenance task 95, lib/posts.php). A pin to
 * it goes for good (maintenance task 98).
 *
 * @param array<int, bool> $banned
 * @return array<string, mixed>|null
 */
function resurrection_archive_comment(int $moderator, int $id, string $why, array $banned = []): ?array {
    $rows = db_query('SELECT * FROM ' . db_prefix('commentary') . ' WHERE commentid=? FOR UPDATE', true, [$id]);
    $comment = db_fetch_assoc($rows);
    if (!$comment) { return null; }
    resurrection_comment_record($moderator, $comment, false, $why, isset($banned[(int)$comment['author']]));
    db_query('UPDATE ' . db_prefix('commentary_reports') . ' SET closed=? WHERE commentid=? AND closed=0', true, [$moderator, $id]);
    resurrection_posts_unpin([$id]);
    db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$id]);
    return $comment;
}

/**
 * Lines taken down (maintenance task 99; until then "Delete", and "Delete and Ban"): the record, the bans, the logouts, the closed reports and a letter to each
 * author commit together, or nothing does. As in 1.1.2, a ban lasts 3 days, and none is added (and the author stays logged in) when one at least as long already
 * exists for the author's ID; a NULL expiry is permanent. $why is the reason the author reads, the ban's too.
 *
 * What it did: how many lines were 'deleted' and how many were 'gone' already; who was 'told' by a letter; with a ban, the
 * names of who is 'banned' now, of who isn't because a ban as long or 'longer' was there or 'nobrowser' is on record, each
 * once however many lines were theirs, and how many of the deleted lines were 'nobody's.
 *
 * Taking a line down asks for the place it was said in (resurrection_comments_theirs()); $shown says whether the page it was pressed on shows this
 * staff member a place, where it has a list of places (Everything Said).
 * @param array<string, mixed> $actor
 * @param list<int> $ids
 * @param (callable(string): bool)|null $shown
 * @return array{deleted: int, gone: int, told: list<string>, banned: list<string>, longer: list<string>, nobrowser: list<string>, nobody: int}
 * @throws ResurrectionCommentNotTheirs
 */
function resurrection_moderate_comments(array $actor, array $ids, string $why, bool $ban, ?callable $shown = null): array {
    $bits = (int)($actor['user']['superuser'] ?? 0);
    $staff = (int)($actor['user']['acctid'] ?? 0);
    if (empty($actor['loggedin']) || $staff < 1 || ($bits & SU_EDIT_COMMENTS) === 0 || ($ban && ($bits & SU_EDIT_USERS) === 0)) {
        throw new DomainException('Comment moderation is not authorized.');
    }
    $done = ['deleted' => 0, 'gone' => 0, 'nobody' => 0];
    // Each author by the first answer they got, and the lines without one.
    $names = ['told' => [], 'banned' => [], 'longer' => [], 'nobrowser' => []];
    if ($ids === []) { return $done + $names; }
    // Whom the press is about, read before the locks: their accounts are locked before the lines, as the players' own actions lock them (maintenance
    // task 95, lib/posts.php), so that the two can't wait for each other. A line never changes its author.
    $authors = array_map(static fn (array $row): int => (int)$row['author'],
        db_query('SELECT DISTINCT author FROM ' . db_prefix('commentary') . ' WHERE author<>0 AND commentid IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', true, $ids));
    $sections = [];
    resurrection_letters_transaction(static function () use ($actor, $ids, $why, $ban, $shown, $staff, $authors, &$done, &$names, &$sections): void {
        $accounts = resurrection_posts_lock_accounts($authors);
        resurrection_comments_theirs($actor['user'], $ids, $shown);
        $told = [];
        $ownerless = [];
        $banned = [];
        if ($ban) {
            require_once __DIR__ . '/ban_admin.php';
            $tell = static function (string $what, array $account) use (&$names, &$told): void {
                if (isset($told[(int)$account['acctid']])) return;
                $told[(int)$account['acctid']] = true;
                $names[$what][] = (string)$account['name'];
            };
            $until = date('Y-m-d H:i:s', strtotime('+3 days'));
            foreach ($ids as $id) {
                $rows = db_query('SELECT a.uniqueid,a.acctid,a.name FROM ' . db_prefix('commentary') . ' c JOIN ' . db_prefix('accounts') . ' a ON a.acctid=c.author WHERE c.commentid=? FOR UPDATE', true, [$id]);
                $account = db_fetch_assoc($rows);
                if (!$account) { $ownerless[$id] = true; continue; }
                if ((string)$account['uniqueid'] === '') { $tell('nobrowser', $account); continue; }
                $longer = false;
                foreach (db_query('SELECT banexpire FROM ' . db_prefix('bans') . ' WHERE uniqueid=? FOR UPDATE', true, [$account['uniqueid']]) as $held) {
                    if ($held['banexpire'] === null || (string)$held['banexpire'] >= $until) { $longer = true; }
                }
                if ($longer) { $tell('longer', $account); continue; }
                db_query('INSERT INTO ' . db_prefix('bans') . ' (uniqueid,banexpire,banreason,banner) VALUES (?,?,?,?)', true,
                    [$account['uniqueid'], $until, $why, resurrection_ban_banner((string)$actor['user']['name'])]);
                db_query('UPDATE ' . db_prefix('accounts') . ' SET loggedin=0 WHERE acctid=?', true, [(int)$account['acctid']]);
                $banned[(int)$account['acctid']] = true;
                $tell('banned', $account);
            }
        }
        $lines = [];
        foreach ($ids as $id) {
            $line = resurrection_archive_comment($staff, $id, $why, $banned);
            if ($line === null) { $done['gone']++; continue; }
            $sections[(string)$line['section']] = true;
            $lines[(int)$line['author']][] = $line;
            $done['deleted']++;
            if (isset($ownerless[$id])) { $done['nobody']++; }
        }
        // One letter to each of them, however many lines went: not to the game, to nobody who is gone, and not to the one who pressed.
        foreach ($lines as $author => $theirs) {
            if (isset($accounts[$author]) && $author !== $staff && resurrection_letter($author, ...resurrection_letter_lines($theirs, $why))) { $names['told'][] = (string)$accounts[$author]['name']; }
        }
    });
    foreach (array_keys($sections) as $section) { invalidatedatacache('comments-' . $section); }
    if ($sections !== []) { invalidatedatacache('comments-or11'); }
    return $done + $names;
}

/** Validate every selected key before any batch mutation.
 * @return list<int>
 */
function resurrection_comment_ids(mixed $selected): array {
    if (!is_array($selected) || count($selected) > 100) { throw new InvalidArgumentException('Invalid selection.'); }
    $ids = [];
    foreach (array_keys($selected) as $key) {
        $ids[] = \Resurrection\Http\Input::integer(['id' => (string)$key], 'id', 0, 1);
    }
    return $ids;
}

/**
 * "Put It Back" of one line, by its number in the record: the line with its own number stands in its place again, its copy goes, and a letter tells its author,
 * all in one transaction (maintenance task 99; the letter). Null where the record has no such entry any more; else whose it was, 'told' where a letter went, and
 * 'waits', a reply whose post staff took down, which shows once that is back.
 *
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @param array<string, mixed> $post
 * @return array{name: string, told: bool, waits: bool}|null
 */
function resurrection_restore_comment(array $actor, array $csrfState, string $method, array $post): ?array {
    $staff = (int)($actor['user']['acctid'] ?? 0);
    if (empty($actor['loggedin']) || $staff < 1 || (((int)($actor['user']['superuser'] ?? 0) & SU_AUDIT_MODERATION) === 0)) {
        throw new DomainException('Comment auditing is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $post['csrf_token'] ?? null);
    $id = \Resurrection\Http\Input::integer($post, 'modid', 0, 1);
    if ($id < 1) { throw new InvalidArgumentException('Invalid audit ID.'); }
    // Its author, whose account is locked first, as where a line is taken down. 0 in a record from before maintenance task 95, whose copy says it.
    $kept = db_query('SELECT author,comment FROM ' . db_prefix('moderatedcomments') . ' WHERE modid=?', true, [$id])[0] ?? null;
    if ($kept === null) { return null; }
    try { $author = (int)$kept['author'] ?: (int)\Resurrection\Security\CommentSnapshot::read($kept['comment'])['author']; }
    catch (DomainException) { $author = 0; }
    $section = null;
    $done = resurrection_letters_transaction(static function () use ($staff, $id, $author, &$section): ?array {
        $account = $author === 0 ? null : (resurrection_posts_lock_accounts([$author])[$author] ?? null);
        $rows = db_query('SELECT comment,byauthor FROM ' . db_prefix('moderatedcomments') . ' WHERE modid=? FOR UPDATE', true, [$id]);
        $row = db_fetch_assoc($rows);
        if (!$row) { return null; }
        if ((int)$row['byauthor'] !== 0) { throw new ResurrectionCommentTakenDown('The author took it down.'); }
        $comment = \Resurrection\Security\CommentSnapshot::read($row['comment']);
        // A copy from before maintenance task 95 says nothing of a post: it is one.
        $post = (int)($comment['parent'] ?? 0);
        // A post that staff took down can come back, and the reply waits for it, hidden. One its author took down can't, and its copy says so.
        $waits = $post !== 0 && db_query('SELECT commentid FROM ' . db_prefix('commentary') . ' WHERE commentid=? FOR UPDATE', true, [$post]) === [];
        if ($waits && db_query('SELECT modid FROM ' . db_prefix('moderatedcomments') . ' WHERE commentid=? AND byauthor=0 LIMIT 1', true, [$post]) === []) {
            throw new ResurrectionCommentPostGone('The post it answers is gone.');
        }
        db_query('INSERT INTO ' . db_prefix('commentary') . ' (commentid,postdate,section,author,comment,parent,answered) VALUES (?,?,?,?,?,?,?)', true,
            [(int)$comment['commentid'], $comment['postdate'], $comment['section'], (int)$comment['author'], $comment['comment'], $post, resurrection_comment_answered($post)]);
        db_query('DELETE FROM ' . db_prefix('moderatedcomments') . ' WHERE modid=?', true, [$id]);
        $section = (string)$comment['section'];
        return ['name' => (string)($account['name'] ?? ''), 'waits' => $waits, 'told' => $account !== null && $author !== $staff && resurrection_letter($author, ...resurrection_letter_line_back($comment, $waits))];
    });
    if ($section !== null) { invalidatedatacache('comments-' . $section); }
    return $done;
}

/**
 * What "Put It Back" of one line came to (maintenance task 99; until then the record put many back at once): 'back', with whose it was, whether a letter went and
 * whether it waits for its post; 'gone' from the record already, 'broken', a copy that can't be read, 'taken', another line has its number, 'replies', an answer
 * to a post that is gone, 'down', one its author took down, and 'refused' by the database, which the error log explains.
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @return array{result: string, name?: string, told?: bool, waits?: bool}
 */
function resurrection_restore_comment_said(array $actor, array $csrfState, string $method, int $id, mixed $token): array {
    if (empty($actor['loggedin']) || (((int)($actor['user']['superuser'] ?? 0) & SU_AUDIT_MODERATION) === 0)) {
        throw new DomainException('Comment auditing is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $token);
    try {
        $back = resurrection_restore_comment($actor, $csrfState, $method, ['modid' => (string)$id, 'csrf_token' => $token]);
        return $back === null ? ['result' => 'gone'] : ['result' => 'back'] + $back;
    } catch (ResurrectionCommentPostGone) {
        return ['result' => 'replies'];
    } catch (ResurrectionCommentTakenDown) {
        return ['result' => 'down'];
    } catch (DomainException) {
        return ['result' => 'broken'];
    } catch (RuntimeException $error) {
        // db_query()'s, which names the driver's own number for a line whose number is taken.
        if (str_ends_with((string)($GLOBALS['dbinfo']['error_context'] ?? ''), ' driver 1062')) { return ['result' => 'taken']; }
        \Resurrection\Http\FailureLog::record($error);
        return ['result' => 'refused'];
    }
}
