<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/clan/func.php';

/**
 * A clan membership row read from the database, never from the request.
 * @return array{acctid:int,login:string,name:string,clanid:int,clanrank:int,clanjoindate:?string}|null
 */
function resurrection_clan_account(int $id, bool $lock = false): ?array {
    if ($id < 1) return null;
    $rows = db_query('SELECT acctid,login,name,clanid,clanrank,clanjoindate FROM ' . db_prefix('accounts') . ' WHERE acctid=?' .
        ($lock ? ' FOR UPDATE' : ''), true, [$id]);
    if (count($rows) !== 1) return null;
    $row = $rows[0];
    return ['acctid'=>(int)$row['acctid'], 'login'=>(string)$row['login'], 'name'=>(string)$row['name'],
        'clanid'=>(int)$row['clanid'], 'clanrank'=>(int)$row['clanrank'], 'clanjoindate'=>$row['clanjoindate']];
}

/**
 * The rank operations 1.1.2's membership page offers an actor on one member row, with the rank each
 * would write (capped at the actor's rank, as the historical GREATEST/LEAST update did). Ranks come
 * only from the `clanranks` rank set; the target must be in the actor's clan.
 * @param array<int|string, mixed> $ranks
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 * @param array{acctid:int,clanid:int,clanrank:int} $target
 * @return array<string, int>
 */
function resurrection_clan_rank_actions(array $ranks, array $actor, array $target): array {
    $mine = $actor['clanrank']; $theirs = $target['clanrank']; $self = $actor['acctid'] === $target['acctid'];
    if ($actor['clanid'] < 1 || $mine <= CLAN_MEMBER || $target['clanid'] !== $actor['clanid']) return [];
    $cap = static fn(int $rank): int => max(0, min($mine, $rank));
    $actions = [];
    if ($theirs < $mine && $theirs < CLAN_FOUNDER) $actions['promote'] = $cap(clan_nextrank($ranks, $theirs));
    $previous = clan_previousrank($ranks, $theirs);
    if ($theirs <= $mine && $theirs > CLAN_APPLICANT && !$self && $previous > 0) $actions['demote'] = $cap($previous);
    elseif ($theirs == CLAN_FOUNDER && $self) $actions['stepdown'] = $cap($previous);
    if ($theirs <= $mine && !$self) $actions['remove'] = CLAN_APPLICANT;
    return $actions;
}

/**
 * What leaving would do to the clan, by the rule the leaving follows, for the question that asks first (Maintenance task
 * 68): the member who would become leader, when the one leaving is the only one, and whether the leaving one is the clan's
 * last member.
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 * @return array{successor: ?string, alone: bool}
 */
function resurrection_clan_leaving(array $actor): array {
    $others = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank > ? AND acctid<>? ORDER BY clanrank DESC, clanjoindate, acctid LIMIT 1', true,
        [$actor['clanid'], CLAN_APPLICANT, $actor['acctid']]);
    $successor = null;
    if ($actor['clanrank'] >= CLAN_LEADER && $others !== []) {
        $leaders = (int)db_query('SELECT count(*) AS c FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank>=? AND acctid<>?', true,
            [$actor['clanid'], CLAN_LEADER, $actor['acctid']])[0]['c'];
        if ($leaders === 0) $successor = (string)$others[0]['name'];
    }
    return ['successor' => $successor, 'alone' => $others === []];
}

/**
 * The leaving form's state: the player and the ranks, as before, and whether leaving passes the lead on or ends the clan.
 * Who would lead may change after the question, and the answer says who it was; that it passes or ends may not.
 * @param array<int|string, mixed> $ranks
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 * @param array{successor: ?string, alone: bool} $leaving
 */
function resurrection_clan_leaving_context(array $ranks, array $actor, array $leaving): string {
    return resurrection_clan_context($ranks, $actor) . ':' . (int)$leaving['alone'] . (int)($leaving['successor'] !== null);
}

/**
 * What asking to join a clan and taking it back are bound to (maintenance task 69): the player as they are, and no clan's
 * rank numbers. A host's module may give one clan a rank of its own (clanranks gets the clan's id), so a form drawn with one
 * clan's numbers was refused by another's; neither press gives anyone a rank.
 *
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 */
function resurrection_clan_applicant_context(array $actor): string {
    return hash('sha256', json_encode([$actor['acctid'], $actor['clanid'], $actor['clanrank']], JSON_THROW_ON_ERROR));
}

/**
 * @param array<int|string, mixed> $ranks
 * @param array<string, mixed> ...$rows
 */
function resurrection_clan_context(array $ranks, array ...$rows): string {
    $state = [array_map('intval', array_keys($ranks))];
    foreach ($rows as $row) $state[] = [$row['acctid'] ?? 0, $row['clanid'] ?? 0, $row['clanrank'] ?? 0];
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
}

/**
 * One locked player transaction that also owns the systemmail notification queue: notices are written
 * with the transaction and external notification runs only after commit.
 * @param list<int> $participants Other accounts to lock, in ascending ID order with the actor.
 */
function resurrection_clan_mutation(callable $action, array $participants = []): mixed {
    if (isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested clan mutation.');
    $GLOBALS['mail_notifications'] = [];
    try {
        $result = resurrection_player_mutation($action, $participants);
        $notifications = $GLOBALS['mail_notifications'];
    } finally { unset($GLOBALS['mail_notifications']); }
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
    return $result;
}

/**
 * Remove unread system notices with exactly this translated subject (bound, so any name works).
 * @param list<mixed> $subject
 */
function resurrection_clan_delete_notices(array $subject): void {
    db_query('DELETE FROM ' . db_prefix('mail') . " WHERE msgfrom='0' AND seen=0 AND subject=?", true, [serialize($subject)]);
}

/**
 * Notify every officer and leader of a clan, as the historical callers did.
 * @param list<mixed> $subject
 * @param list<mixed> $body
 */
function resurrection_clan_notify_officers(int $clanid, int $except, array $subject, array $body): void {
    $rows = db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank>=? AND acctid<>? ORDER BY acctid', true,
        [$clanid, CLAN_OFFICER, $except]);
    foreach ($rows as $row) systemmail((int)$row['acctid'], $subject, $body);
}

/**
 * A clan without a member ends (maintenance task 89; until then each of the three places where one does had its own way): the
 * clan-delete hook, its row, a letter to everyone who had only asked to join it, and their accounts, which are in no clan again.
 * Inside the caller's transaction, whose locks are on the accounts with its number and on the clan.
 *
 * $last is the account of its last member, which the caller puts right or deletes itself, 0 where there is none, and $left
 * whether they left it, which the letter says.
 */
function resurrection_clan_end(int $clanid, int $last = 0, bool $left = false): void {
    global $session;
    $asked = array_map('intval', array_column(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND acctid<>? ORDER BY acctid', true, [$clanid, $last]), 'acctid'));
    $name = (string)(resurrection_clan_text_row($clanid)['clanname'] ?? '');
    modulehook('clan-delete', ['clanid' => $clanid]);
    db_query('DELETE FROM ' . db_prefix('clans') . ' WHERE clanid=?', true, [$clanid]);
    foreach ($asked as $applicant) {
        try {
            systemmail($applicant, ['The Clan Is Gone'], [$left ? 'The last member of %s has left, and the clan is gone. You can ask another clan, or start your own.'
                : '%s has no members any more, and the clan is gone. You can ask another clan, or start your own.', $name]);
        } catch (DomainException $error) {
            // An account whose stored preferences can't be read gets no letter from anybody. It is put right all the same.
            \Resurrection\Http\FailureLog::record($error);
        }
    }
    db_query('UPDATE ' . db_prefix('accounts') . ' SET clanid=0,clanrank=?,clanjoindate=NULL WHERE clanid=? AND acctid<>?', true, [CLAN_APPLICANT, $clanid, $last]);
    // Whoever made this request may be one of them.
    if (in_array((int)($session['user']['acctid'] ?? 0), $asked, true)) $session['user'] = array_replace($session['user'], ['clanid' => 0, 'clanrank' => CLAN_APPLICANT, 'clanjoindate' => null]);
    invalidatedatacache("clandata-$clanid");
}

/**
 * The clan list's housekeeping, 1.1.2's: a clan with no member above applicant ends when the list is looked at, in a transaction
 * of its own. It takes nothing from the request, and the look under the locks, taken in the order the leaving takes them, keeps it
 * from racing a new member. Where it can't be done now the clan waits for the next look, and the error log says why.
 */
function resurrection_clan_housekeeping(int $clanid): void {
    global $session;
    if (isset($GLOBALS['mail_notifications'])) throw new LogicException('Nested clan mutation.');
    $connection = $GLOBALS['dbinfo']['connection'];
    $user = $session['user'];
    $GLOBALS['mail_notifications'] = [];
    $connection->beginTransaction();
    try {
        $ranks = array_column(db_query('SELECT acctid,clanrank FROM ' . db_prefix('accounts') . ' WHERE clanid=? ORDER BY acctid FOR UPDATE', true, [$clanid]), 'clanrank');
        $there = db_query('SELECT clanid FROM ' . db_prefix('clans') . ' WHERE clanid=? FOR UPDATE', true, [$clanid]) !== [];
        if ($there && max([CLAN_APPLICANT, ...array_map('intval', $ranks)]) === CLAN_APPLICANT) resurrection_clan_end($clanid);
        $connection->commit();
        $notifications = $GLOBALS['mail_notifications'];
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        $session['user'] = $user;
        \Resurrection\Http\FailureLog::record($error);
        $notifications = [];
    } finally { unset($GLOBALS['mail_notifications']); }
    invalidatedatacache("clandata-$clanid");
    foreach ($notifications as $notification) resurrection_systemmail_notification(...$notification);
}

function resurrection_clan_form(string $url, string $scope, string $context, string $buttons, string $attributes = ''): void {
    addnav('', $url);
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . $attributes . '>' .
        resurrection_action_fields($scope, $context) . $buttons . '</form>');
}

function resurrection_clan_button(string $label, string $name = '', string $value = ''): string {
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<button class="button"' . ($name === '' ? '' : ' name="' . $escape($name) . '" value="' . $escape($value) . '"') .
        '>' . $escape(full_sanitize($label)) . '</button> ';
}

/**
 * POST bodies may carry only the protected fields and the named choices.
 * @param list<string> $extra
 */
function resurrection_clan_fields(array $extra = []): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', ...$extra]) !== []) {
        throw new InvalidArgumentException('Unexpected field.');
    }
}

/**
 * A clan refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way out,
 * back to the clan halls (a GET of clan.php only shows them) unless the caller names another; the Shades for the dead.
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_clan_refuse(int $status, string $message, ?array $way = null): never {
    global $session;
    resurrection_refuse_page($status, $message, 'Clan Halls', $message,
        !empty($session['user']['alive']) ? ($way ?? ['Return to the clan halls', 'clan.php']) : null);
}

/** Typed POST outcome codes shared by the clan routes. */
function resurrection_clan_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_clan_refuse(400, 'Invalid clan request.');
    if ($error instanceof DomainException) resurrection_clan_refuse(409, 'Your clan situation changed. Return to the clan halls and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_clan_refuse(500, 'Nothing was changed. Return to the clan halls and try again.');
}

/** A clan the application list offers: it exists, has a member above applicant and no module hides it. */
function resurrection_clan_offered(int $clanid): bool {
    $rows = db_query('SELECT c.clanid,c.clanname,count(a.acctid) AS c FROM ' . db_prefix('clans') . ' c INNER JOIN ' . db_prefix('accounts') .
        ' a ON c.clanid=a.clanid WHERE c.clanid=? AND a.clanrank>? GROUP BY c.clanid,c.clanname', true, [$clanid, CLAN_APPLICANT]);
    if (count($rows) !== 1) return false;
    $row = modulehook('clan-applymember', $rows[0]);
    return !(isset($row['handled']) && $row['handled']);
}

/** The new-clan form is bound to the actor's clan state, purse and the configured fees. */
function resurrection_clan_new_context(): string {
    global $session;
    $state = [(int)getsetting('goldtostartclan', 10000), (int)getsetting('gemstostartclan', 15)];
    foreach (['acctid','clanid','clanrank','gold','gems'] as $key) $state[] = (int)$session['user'][$key];
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
}

/** The 1.1.2 description-block marker: the largest unsigned author id. */
const RESURRECTION_CLAN_DESC_BLOCKED = 4294967295;

/**
 * A clan's names and text read from the database (locked when asked), never from the data cache.
 * @return array<string, mixed>|null
 */
function resurrection_clan_text_row(int $clanid, bool $lock = false): ?array {
    if ($clanid < 1) return null;
    $rows = db_query('SELECT clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay FROM ' . db_prefix('clans') .
        ' WHERE clanid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$clanid]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * A text or moderation form is bound to the clan's stored names, text, authors and block state, and to the
 * actor's standing that authorized it.
 * @param array<string, mixed> $clan
 * @param array<string, mixed> $actor
 */
function resurrection_clan_text_context(array $clan, array $actor): string {
    $state = [(int)$clan['clanid'], (string)$clan['clanname'], (string)$clan['clanshort'], $clan['clanmotd'], $clan['clandesc'],
        (int)$clan['motdauthor'], (int)$clan['descauthor'], (string)$clan['customsay']];
    foreach (['acctid','clanid','clanrank','superuser'] as $key) $state[] = (int)($actor[$key] ?? 0);
    return hash('sha256', serialize($state));
}

/** Clan text as entered: valid UTF-8, cut to its historical limit in characters; a talk line is one line. */
function resurrection_clan_text(string $value, int $limit, bool $line = false): string {
    if (!mb_check_encoding($value, 'UTF-8') || ($line && preg_match('/[\x00-\x1F\x7F]/', $value))) {
        throw new InvalidArgumentException('Invalid clan text.');
    }
    return mb_substr($value, 0, $limit, 'UTF-8');
}

/**
 * The clan-creation name rules (lib/clan/applicant_new.php): the index of the failed rule (0 characters,
 * 1 name length, 2 short-name length), or null when both names are acceptable.
 */
function resurrection_clan_name_rule(string $name, string $short): ?int {
    if (preg_replace("'[^[:alpha:] \\'-]'", '', full_sanitize($name)) !== $name ||
        preg_replace("'[^[:alpha:]]'", '', full_sanitize($short)) !== $short) return 0;
    if (strlen($name) < 5 || strlen($name) > 50) return 1;
    if (strlen($short) < 2 || strlen($short) > 5) return 2;
    return null;
}

/** An author's display name; empty for no author, a deleted one or the block marker. */
function resurrection_clan_author(mixed $acctid): string {
    $rows = db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$acctid]);
    return (string)($rows[0]['name'] ?? '');
}

function resurrection_clan_attribute(mixed $text): string {
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
