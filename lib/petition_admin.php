<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/petition_status.php';

const RESURRECTION_PETITION_MAX_ID = 4294967295;
const RESURRECTION_PETITION_ZERO_DATE = '0000-00-00 00:00:00';

/** The one-use status intent is bound to the petition and the status it had when the form was shown. */
function resurrection_petition_status_fields(int $id, int $status): string {
    return resurrection_action_fields('petition-status-' . $id, $id . ':' . $status);
}

/** A letter reported from its own page stands in a petition under a field of its own. The name is the game's: no field of a form or a link has a space in its name. */
const RESURRECTION_PETITION_LETTER = 'reported letter';

/** What stands before each field's name in a petition's stored body, a control character (RS): the words of a petition have none. */
const RESURRECTION_PETITION_MARK = "\x1E";

/** The plain names of a petition's stored fields (1.1.2's petition form, and the note a visitor's petition carries). */
const RESURRECTION_PETITION_FIELD_NAMES = ['charname' => 'Character name', 'email' => 'Email address',
    'description' => 'Description', 'abuse' => 'What They Sent With It', RESURRECTION_PETITION_LETTER => 'The Letter They Reported', 'unverified' => 'Sign-in'];

/** The first line of a field in a petition's stored body, "[name] = value". */
const RESURRECTION_PETITION_FIELD = '((?:\[[^\]\r\n]*\])+) = (.*)';

/**
 * A petition as its body stores it: 1.1.2's output_array() text, "[name] = value" for each field, and RESURRECTION_PETITION_MARK
 * before each of them. The words are stored as they were written.
 * @param array<array-key, mixed> $post
 */
function resurrection_petition_body(array $post, string $in = ''): string {
    $body = '';
    foreach ($post as $name => $value) {
        $name = $in . '[' . $name . ']';
        $body .= RESURRECTION_PETITION_MARK . $name . ' = '
            . (is_array($value) ? "array{\n" . resurrection_petition_body($value, $name) . "\n}" : str_replace(RESURRECTION_PETITION_MARK, '', (string)$value)) . "\n";
    }
    return $body;
}

/**
 * A petition's body as a mail quotes it, the administrator's and an answer: its fields without the marks, and its words as words, a
 * line of them that has a field's shape set in.
 */
function resurrection_petition_mail(string $body): string {
    if (!str_starts_with($body, RESURRECTION_PETITION_MARK)) return $body;
    $body = (string)preg_replace('/(?<=[\r\n])(?=' . RESURRECTION_PETITION_FIELD . ')/', '    ', $body);
    return str_replace(RESURRECTION_PETITION_MARK, '', $body);
}

/**
 * A petition's stored body as its fields (maintenance task 15). The body is 1.1.2's output_array() text: a line "[name] = value"
 * starts a field, and the lines after it, up to the next such line, continue its value. Text before the first field line is
 * kept under an empty name. Since maintenance task 89 each field's line has RESURRECTION_PETITION_MARK before it, and a line
 * without it is words. A body stored before has no mark: it is read by its lines, and RESURRECTION_PETITION_LETTER is none of its fields.
 * @return list<array{0: string, 1: string}> each field's stored name and its value, in stored order
 */
function resurrection_petition_fields(string $body): array {
    $marked = str_starts_with($body, RESURRECTION_PETITION_MARK);
    $fields = [];
    $name = null;
    $value = [];
    foreach (preg_split('/\r\n|\n|\r/', rtrim($body, "\r\n")) as $line) {
        if (preg_match('/\A' . ($marked ? RESURRECTION_PETITION_MARK : '') . RESURRECTION_PETITION_FIELD . '\z/s', $line, $match)
            && ($marked || $match[1] !== '[' . RESURRECTION_PETITION_LETTER . ']')) {
            if ($name !== null || $value !== []) $fields[] = [$name ?? '', implode("\n", $value)];
            $name = substr($match[1], 1, -1);
            $value = [$match[2]];
            continue;
        }
        $value[] = str_replace(RESURRECTION_PETITION_MARK, '', $line);
    }
    if ($name !== null || $value !== []) $fields[] = [$name ?? '', implode("\n", $value)];
    return $fields;
}

/** A field's label: its plain name, or the name it was stored under (a module's field). */
function resurrection_petition_field_label(string $name): string {
    if (isset(RESURRECTION_PETITION_FIELD_NAMES[$name])) return translate_inline(RESURRECTION_PETITION_FIELD_NAMES[$name], 'petition');
    return $name === '' ? translate_inline('Text', 'petition') : $name;
}

/**
 * GET never reaches this. Invalid input is rejected before the intent is consumed; the consumed
 * intent cannot be reused after a failure, so a retry needs a freshly displayed form. An intent that is used, or that was
 * made for another status than the petition has now, is refused on the small page, whose way back is $way.
 * Setting the current status again is the historical no-op: no write, no cache invalidation.
 * @param array{0: string, 1: string} $way
 */
function resurrection_petition_set_status(int $id, int $target, array $way): bool {
    global $session, $dbinfo;
    $rows = db_query('SELECT status FROM ' . db_prefix('petitions') . ' WHERE petitionid=?', true, [$id]);
    if (count($rows) !== 1) throw new OutOfBoundsException('Petition not found.');
    $current = (int)$rows[0]['status'];
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, 'petition-status-' . $id, $id . ':' . $current, $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
    if ($target === $current) return false;
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) throw new LogicException('Nested petition status change.');
    $connection->beginTransaction();
    try {
        $locked = db_query('SELECT status FROM ' . db_prefix('petitions') . ' WHERE petitionid=? FOR UPDATE', true, [$id]);
        if (count($locked) !== 1 || (int)$locked[0]['status'] !== $current) throw new DomainException('Petition changed.');
        db_query('UPDATE ' . db_prefix('petitions') . ' SET status=?,closeuserid=?,closedate=? WHERE petitionid=?', true,
            [$target, (int)$session['user']['acctid'], date('Y-m-d H:i:s'), $id]);
        $connection->commit();
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        throw $error;
    }
    // The counter cache is invalidated only for a committed change.
    invalidatedatacache('petition_counts');
    return true;
}

/** Who last touched the petition, and when: this staff member, now. A note of the staff's sets it, and an answer. */
function resurrection_petition_touch(int $id): void {
    global $session;
    db_query('UPDATE ' . db_prefix('petitions') . ' SET closeuserid=?,closedate=? WHERE petitionid=?', true,
        [(int)$session['user']['acctid'], date('Y-m-d H:i:s'), $id]);
}

/**
 * Historical retention: closed petitions are deleted once closed for 7 days. Each petition's
 * pet-<id> commentary is deleted with it, as 1.1.2's disabled manual delete did. All or nothing;
 * repeating it removes nothing new.
 * @return int Petitions removed.
 */
function resurrection_petition_cleanup(): int {
    global $dbinfo;
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) throw new LogicException('Nested petition cleanup.');
    $connection->beginTransaction();
    try {
        $rows = db_query('SELECT petitionid FROM ' . db_prefix('petitions') . ' WHERE status=2 AND closedate<? ORDER BY petitionid FOR UPDATE', true,
            [date('Y-m-d H:i:s', strtotime('-7 days'))]);
        $ids = array_map(static fn($row) => (int)$row['petitionid'], $rows);
        foreach ($ids as $id) {
            db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE section=?', true, ['pet-' . $id]);
            db_query('DELETE FROM ' . db_prefix('petitions') . ' WHERE petitionid=?', true, [$id]);
        }
        $connection->commit();
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        throw $error;
    }
    if ($ids !== []) {
        invalidatedatacache('petition_counts');
        foreach ($ids as $id) invalidatedatacache('comments-pet-' . $id);
    }
    return count($ids);
}
