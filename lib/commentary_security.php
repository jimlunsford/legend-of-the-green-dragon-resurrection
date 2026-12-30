<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/CommentSnapshot.php';
require_once __DIR__ . '/../src/Http/Input.php';
require_once __DIR__ . '/../src/Security/Csrf.php';

/** A line said in a place that isn't this staff member's to moderate: nothing is changed, and nobody is banned. */
final class ResurrectionCommentNotTheirs extends DomainException {}

/**
 * Deleting a line asks for the place it was said in. This is the rule, for a line said in $section, of every press that
 * deletes one.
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
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @param array<string, mixed> $post
 */
function resurrection_delete_comment(array $actor, array $csrfState, string $method, array $post): bool {
    if (empty($actor['loggedin']) || (int)($actor['user']['acctid'] ?? 0) < 1 ||
        (((int)($actor['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0)) {
        throw new DomainException('Comment moderation is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $post['csrf_token'] ?? null);
    $id = \Resurrection\Http\Input::integer($post, 'removecomment', 0, 1);
    if ($id < 1) { throw new InvalidArgumentException('Invalid comment ID.'); }
    $db = $GLOBALS['dbinfo']['connection'];
    $db->beginTransaction();
    try {
        resurrection_comments_theirs($actor['user'], [$id]);
        $section = resurrection_archive_comment((int)$actor['user']['acctid'], $id);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
    if ($section === null) { return false; }
    invalidatedatacache('comments-' . $section);
    invalidatedatacache('comments-or11');
    return true;
}

/**
 * Snapshot one comment for the audit and delete it, inside the caller's transaction. The section, or null
 * when the comment is already gone.
 */
function resurrection_archive_comment(int $moderator, int $id): ?string {
    $rows = db_query('SELECT * FROM ' . db_prefix('commentary') . ' WHERE commentid=? FOR UPDATE', true, [$id]);
    $comment = db_fetch_assoc($rows);
    if (!$comment) { return null; }
    $authors = db_query('SELECT a.name,a.login,a.clanrank,c.clanshort FROM ' . db_prefix('accounts') . ' a LEFT JOIN ' . db_prefix('clans') . ' c ON c.clanid=a.clanid WHERE a.acctid=?', true, [(int)$comment['author']]);
    $comment += db_fetch_assoc($authors) ?: ['name' => 'System', 'login' => '', 'clanrank' => 0, 'clanshort' => ''];
    db_query('INSERT INTO ' . db_prefix('moderatedcomments') . ' (moderator,moddate,comment) VALUES (?,?,?)', true,
        [$moderator, date('Y-m-d H:i:s'), \Resurrection\Security\CommentSnapshot::encode($comment)]);
    db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$id]);
    return (string)$comment['section'];
}

/**
 * moderate.php's "Delete" and "Delete and Ban" (3 days): the bans, the logouts, the audit snapshots and the
 * deletes commit together. As in 1.1.2, no ban is added (and the author stays logged in) when a ban at least as
 * long already exists for the author's ID; a NULL expiry is permanent.
 *
 * What it did (maintenance task 76): how many lines were 'deleted' and how many were 'gone' already; with a reason, the
 * names of who is 'banned' now, of who isn't because a ban as long or 'longer' was there or 'nobrowser' is on record, each
 * once however many lines were theirs, and how many of the deleted lines were 'nobody's.
 *
 * Deleting a line asks for the place it was said in (resurrection_comments_theirs()); $shown says whether Moderation shows this
 * staff member a place.
 * @param array<string, mixed> $actor
 * @param list<int> $ids
 * @param callable(string): bool $shown
 * @return array{deleted: int, gone: int, banned: list<string>, longer: list<string>, nobrowser: list<string>, nobody: int}
 * @throws ResurrectionCommentNotTheirs
 */
function resurrection_moderate_comments(array $actor, array $ids, ?string $reason, callable $shown): array {
    $bits = (int)($actor['user']['superuser'] ?? 0);
    if (empty($actor['loggedin']) || (int)($actor['user']['acctid'] ?? 0) < 1 || ($bits & SU_EDIT_COMMENTS) === 0 ||
        ($reason !== null && ($bits & SU_EDIT_USERS) === 0)) {
        throw new DomainException('Comment moderation is not authorized.');
    }
    $db = $GLOBALS['dbinfo']['connection'];
    // Each author by the first answer they got, and the lines without one.
    $names = ['banned' => [], 'longer' => [], 'nobrowser' => []];
    $told = [];
    $ownerless = [];
    $done = ['deleted' => 0, 'gone' => 0, 'nobody' => 0];
    $db->beginTransaction();
    try {
        if ($ids !== []) { resurrection_comments_theirs($actor['user'], $ids, $shown); }
        if ($reason !== null) {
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
                foreach (db_query('SELECT banexpire FROM ' . db_prefix('bans') . ' WHERE uniqueid=? FOR UPDATE', true, [$account['uniqueid']]) as $ban) {
                    if ($ban['banexpire'] === null || (string)$ban['banexpire'] >= $until) { $longer = true; }
                }
                if ($longer) { $tell('longer', $account); continue; }
                db_query('INSERT INTO ' . db_prefix('bans') . ' (uniqueid,banexpire,banreason,banner) VALUES (?,?,?,?)', true,
                    [$account['uniqueid'], $until, $reason, resurrection_ban_banner((string)$actor['user']['name'])]);
                db_query('UPDATE ' . db_prefix('accounts') . ' SET loggedin=0 WHERE acctid=?', true, [(int)$account['acctid']]);
                $tell('banned', $account);
            }
        }
        $sections = [];
        foreach ($ids as $id) {
            $section = resurrection_archive_comment((int)$actor['user']['acctid'], $id);
            if ($section === null) { $done['gone']++; continue; }
            $sections[$section] = true;
            $done['deleted']++;
            if (isset($ownerless[$id])) { $done['nobody']++; }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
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
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @param array<string, mixed> $post
 */
function resurrection_restore_comment(array $actor, array $csrfState, string $method, array $post): bool {
    if (empty($actor['loggedin']) || (int)($actor['user']['acctid'] ?? 0) < 1 ||
        (((int)($actor['user']['superuser'] ?? 0) & SU_AUDIT_MODERATION) === 0)) {
        throw new DomainException('Comment auditing is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $post['csrf_token'] ?? null);
    $id = \Resurrection\Http\Input::integer($post, 'modid', 0, 1);
    if ($id < 1) { throw new InvalidArgumentException('Invalid audit ID.'); }
    $db = $GLOBALS['dbinfo']['connection'];
    $db->beginTransaction();
    try {
        $rows = db_query('SELECT comment FROM ' . db_prefix('moderatedcomments') . ' WHERE modid=? FOR UPDATE', true, [$id]);
        $row = db_fetch_assoc($rows);
        if (!$row) { $db->commit(); return false; }
        $comment = \Resurrection\Security\CommentSnapshot::read($row['comment']);
        db_query('INSERT INTO ' . db_prefix('commentary') . ' (commentid,postdate,section,author,comment) VALUES (?,?,?,?,?)', true,
            [(int)$comment['commentid'], $comment['postdate'], $comment['section'], (int)$comment['author'], $comment['comment']]);
        db_query('DELETE FROM ' . db_prefix('moderatedcomments') . ' WHERE modid=?', true, [$id]);
        $db->commit();
        invalidatedatacache('comments-' . $comment['section']);
        return true;
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
}

/**
 * The record's "Put Back" (maintenance task 76): each line on its own (resurrection_restore_comment()), so that one that cannot
 * be put back no longer stops the rest. How many are 'back', how many were 'gone' from the record already, how many 'broken'
 * ones cannot be read, how many found their place 'taken' (a line with the same number stands there), and how many the
 * database 'refused', which the error log explains.
 * @param array<string, mixed> $actor
 * @param array<string, mixed> $csrfState
 * @param list<int> $ids
 * @return array{back: int, gone: int, broken: int, taken: int, refused: int}
 */
function resurrection_restore_comments(array $actor, array $csrfState, string $method, array $ids, mixed $token): array {
    if (empty($actor['loggedin']) || (((int)($actor['user']['superuser'] ?? 0) & SU_AUDIT_MODERATION) === 0)) {
        throw new DomainException('Comment auditing is not authorized.');
    }
    \Resurrection\Security\Csrf::requirePost($csrfState, $method, $token);
    $done = ['back' => 0, 'gone' => 0, 'broken' => 0, 'taken' => 0, 'refused' => 0];
    foreach ($ids as $id) {
        try {
            $done[resurrection_restore_comment($actor, $csrfState, $method, ['modid' => (string)$id, 'csrf_token' => $token]) ? 'back' : 'gone']++;
        } catch (DomainException) {
            $done['broken']++;
        } catch (RuntimeException $error) {
            // db_query()'s, which names the driver's own number for a line whose number is taken.
            if (str_ends_with((string)($GLOBALS['dbinfo']['error_context'] ?? ''), ' driver 1062')) { $done['taken']++; continue; }
            \Resurrection\Http\FailureLog::record($error);
            $done['refused']++;
        }
    }
    return $done;
}
