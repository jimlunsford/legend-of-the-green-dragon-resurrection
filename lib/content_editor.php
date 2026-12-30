<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/equipment_authority.php';
require_once __DIR__ . '/substitute.php';
require_once __DIR__ . '/titles.php';
require_once __DIR__ . '/names.php';

/** The editors' unsigned int(11) IDs. */
const RESURRECTION_CONTENT_MAX_ID = 4294967295;
/** Equipment levels and title dragon kill ranks are signed int(11) columns; dragon kills are never negative. */
const RESURRECTION_CONTENT_MAX_LEVEL = 2147483647;
/** The shop copies an item's name into accounts.weapon or accounts.armor, both varchar(50). */
const RESURRECTION_EQUIPMENT_NAME_LENGTH = 50;
/** titles.male and titles.female, and accounts.title, are varchar(25). */
const RESURRECTION_TITLE_LENGTH = 25;
/** taunts.taunt is a TEXT column. */
const RESURRECTION_TAUNT_BYTES = 65535;
/** Accounts checked per title rebuild transaction. */
const RESURRECTION_TITLE_REBUILD_BATCH = 50;
/** The creature editor's text fields and their columns' lengths (creatures and masters share them). */
const RESURRECTION_CREATURE_TEXT = ['creaturename' => 50, 'creatureweapon' => 50, 'creaturewin' => 120, 'creaturelose' => 120];
/** The creature editor's level range: 1.1.2's form offers 1-18 (18: graveyard only). */
const RESURRECTION_CREATURE_MAX_LEVEL = 18;
/** The levels a master can have: players train up to level 14 (maintenance task 80; until then any level was taken). */
const RESURRECTION_MASTER_MAX_LEVEL = 14;

/**
 * A form's intent is bound to the operation and the row (or an add form's fixed state) it was shown with.
 * @param array<array-key, mixed> $state
 */
function resurrection_content_context(string $op, array $state): string {
    $values = array_map(static fn ($value) => $value === null ? null : (string)$value, $state);
    return hash('sha256', json_encode([$op, $values], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * An ID in the request: a positive integer that fits the column, or 0 when the parameter is absent and allowed to be.
 * @param array<string, mixed> $source
 */
function resurrection_content_id(array $source, string $key, bool $optional = false): int {
    // 1.1.2's add forms post no ID (or 0).
    if (!isset($source[$key]) || $source[$key] === '' || ($optional && $source[$key] === '0')) {
        if ($optional) return 0;
        throw new InvalidArgumentException('Missing ID.');
    }
    $id = \Resurrection\Http\Input::integer($source, $key, 0, 1);
    if ($id > RESURRECTION_CONTENT_MAX_ID) throw new InvalidArgumentException('ID out of range.');
    return $id;
}

/** The page's `level` (equipment): absent is 0, as 1.1.2's integer cast made it; otherwise a non-negative integer. */
function resurrection_content_level(): int {
    $level = \Resurrection\Http\Input::integer($_GET, 'level', 0, 0);
    if ($level > RESURRECTION_CONTENT_MAX_LEVEL) throw new InvalidArgumentException('Level out of range.');
    return $level;
}

/**
 * A POST carries only the protected fields, the named form fields and showform()'s tab index.
 * @param list<string> $fields
 */
function resurrection_content_fields(array $fields): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'showFormTabIndex', ...$fields]) !== []) {
        throw new InvalidArgumentException('Unexpected field.');
    }
}

/** @return array<string, mixed>|null */
function resurrection_content_row(string $table, string $column, int $id, bool $lock = false): ?array {
    $rows = db_query('SELECT * FROM ' . db_prefix($table) . ' WHERE ' . db_identifier($column) . '=?' . ($lock ? ' FOR UPDATE' : ''), true, [$id]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * Whether this request's page is a paper (paper_header()), on which a staff member writes something while a page of the game waits behind it: a message, a poll,
 * the translator's One Text (maintenance task 82b). Then its form and its refusals are in the papers' frame, and nothing here touches the links or the page the
 * player goes back to. With $paper it is one from here on.
 */
function resurrection_content_paper(?bool $paper = null): bool {
    static $is = false;
    if ($paper !== null) $is = $paper;
    return $is;
}

/**
 * The small page with $way, [label, address], on, in the frame of the page it is for.
 * @param array{0: string, 1: string} $way
 */
function resurrection_content_refuse(int $status, string $plain, string $said, array $way): never {
    if (resurrection_content_paper()) resurrection_refuse_paper($status, $plain, 'Not Now', $said, $way, [], false);
    resurrection_refuse_page($status, $plain, 'Not Now', $said, $way);
}

/**
 * The refusal of a form whose token was used, is somebody else's or is none.
 * @param array{0: string, 1: string} $way
 */
function resurrection_content_expired(array $way): never {
    if (resurrection_content_paper()) resurrection_content_refuse(409, 'Expired or repeated action.', 'That action has expired. Nothing was changed.', $way);
    resurrection_refuse_action(409, 'Expired or repeated action.', $way);
}

/**
 * The answer to an editor's request that failed: its status by the kind of error, and nothing changed. With $way, [label, address],
 * it is the small page in the game's frame with that way on (every editor's since maintenance task 82); without one, for an address that is no page (a
 * mount's owners as XML), plain text.
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_content_failure(Throwable $error, string $page, ?array $way = null): never {
    if ($way !== null) {
        [$status, $plain, $said] = match (true) {
            $error instanceof InvalidArgumentException => [400, 'Invalid request.', ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'That form holds something this page does not take. Nothing was changed.'
                : "That isn't an address this page has. Nothing was changed."],
            $error instanceof OutOfBoundsException => [404, "Not found. Return to $page.", "That isn't here any more. Nothing was changed."],
            $error instanceof DomainException => [409, "This changed. Reload $page before acting.", 'Something here changed since you opened the page. Nothing was changed.'],
            default => [500, "Nothing was changed. Reload $page and try again.", 'Something went wrong. Nothing was changed. The PHP error log says why.'],
        };
        if ($status === 500) \Resurrection\Http\FailureLog::record($error);
        resurrection_content_refuse($status, $plain, $said, $way);
    }
    if ($error instanceof InvalidArgumentException) { http_response_code(400); exit('Invalid request.'); }
    if ($error instanceof OutOfBoundsException) { http_response_code(404); exit("Not found. Return to $page."); }
    if ($error instanceof DomainException) { http_response_code(409); exit("This changed. Reload $page before acting."); }
    \Resurrection\Http\FailureLog::record($error); http_response_code(500); exit("Nothing was changed. Reload $page and try again.");
}

/**
 * 1.1.2 changed rows on GET links. Those operations now act only on their protected POST forms. $way frames the refusal, as
 * resurrection_content_failure()'s does.
 * @param array{0: string, 1: string} $way
 */
function resurrection_content_require_form(string $page, array $way): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_content_refuse(405, "Use the form on $page.", 'Use the buttons on the page. Nothing was changed.', $way);
}

/** The opening tag of a protected form, with its intent; the action is allowed as a navigation target. */
function resurrection_content_form(string $url, string $scope, string $context, string $attributes = ''): string {
    addnav('', $url);
    return "<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'$attributes>" . resurrection_action_fields($scope, $context);
}

/**
 * The codes a taunt or a master's speech may hold, each named by what lib/substitute.php gives (maintenance task 16):
 * %s gives "him" or "her" (the objective pronoun), %o "he" or "she" (the subjective) and %p "his" or "her" (the
 * possessive). 1.1.2's help named %s and %o the wrong way round; the codes, and every stored taunt and speech, stay as
 * they are. $other names who %W and %X are: the monster, or the master.
 */
function resurrection_substitution_codes(string $intro, string $other): string {
    $codes = [
        '%w' => translate_inline("the player's name (also written {goodguy})"),
        '%x' => translate_inline("the player's weapon (also written {weapon})"),
        '%a' => translate_inline("the player's armor (also written {armor})"),
        '%s' => translate_inline('him or her: the player as the object of a sentence (the objective pronoun)'),
        '%o' => translate_inline('he or she: the player as the subject of a sentence (the subjective pronoun)'),
        '%p' => translate_inline('his or her: what belongs to the player (the possessive pronoun)'),
        '%W' => sprintf_translate("the %s's name (also written {badguy})", $other),
        '%X' => sprintf_translate("the %s's weapon (also written {creatureweapon})", $other),
    ];
    $text = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = "<div class='rz-codes'><p>" . $text($intro) . "</p><dl>";
    foreach ($codes as $code => $meaning) $out .= "<dt><code>" . $text($code) . "</code></dt><dd>" . $text($meaning) . "</dd>";
    return $out . "</dl></div>";
}

/**
 * Delete one row through its protected form: the row (its ID in the URL's $key) must still be the one the form showed. Every refusal is the small page
 * with $way, [label, address], on, as resurrection_content_failure()'s is. $also is given the row, and deletes what goes with it in the same transaction.
 * @param array{0: string, 1: string} $way
 * @param (callable(array<string, mixed>): mixed)|null $also
 */
function resurrection_content_delete(string $table, string $column, string $key, string $scope, string $page, callable $ask, array $way, ?callable $also = null): void {
    resurrection_content_require_form($page, $way);
    try {
        resurrection_content_fields(['confirmed']);
        $id = resurrection_content_id($_GET, $key);
        $row = resurrection_content_row($table, $column, $id);
        if ($row === null) throw new OutOfBoundsException('Row not found.');
    } catch (Throwable $error) { resurrection_content_failure($error, $page, $way); }
    resurrection_content_spend($scope . '-del-' . $id, resurrection_content_context('del', $row), $way);
    // Maintenance task 20: a delete asks on a page from the server first (resurrection_staff_question(), through the
    // page's $ask, given the row and the intent to issue again); only the answer goes on.
    $ask($row, [$scope . '-del-' . $id, resurrection_content_context('del', $row)]);
    try {
        resurrection_player_mutation(function () use ($table, $column, $id, $row, $also) {
            $locked = resurrection_content_row($table, $column, $id, true);
            if ($locked === null || resurrection_content_context('del', $locked) !== resurrection_content_context('del', $row)) throw new DomainException('Row changed.');
            db_query('DELETE FROM ' . db_prefix($table) . ' WHERE ' . db_identifier($column) . '=?', true, [$id]);
            if ($also !== null) $also($row);
        });
    } catch (Throwable $error) { resurrection_content_failure($error, $page, $way); }
}

/**
 * Spend a form's one-use token, as resurrection_consume_action() does, with the way back to the editor it was for.
 * @param array{0: string, 1: string} $way
 */
function resurrection_content_spend(string $scope, string $context, array $way): void {
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_content_expired($way); }
}

/** The row was changed by somebody else since the form was made from it: what it holds now (maintenance task 80). */
final class ResurrectionContentChanged extends DomainException {
    /** @param array<string, mixed>|null $row null for a new thing, where only what stands beside it can have changed (maintenance task 81) */
    public function __construct(public readonly ?array $row) { parent::__construct('Row changed.'); }
}

/**
 * Store one thing's save in one transaction: $write gets the row as it is now, locked, or null for a new one, writes what the save
 * changes of it (one of the three below, or an editor's own) and says what it wrote. $shown is the context the form was made with
 * (resurrection_content_context()): a row that holds something else by now is not written, and comes back in the exception. $first runs in the
 * transaction before the row is locked, for what has to be locked before it.
 * @template T
 * @param callable(array<string, mixed>|null): T $write
 * @param (callable(): mixed)|null $first
 * @return T
 * @throws ResurrectionContentChanged|OutOfBoundsException
 */
function resurrection_content_store(string $table, string $column, int $id, string $shown, callable $write, ?callable $first = null): mixed {
    return resurrection_player_mutation(static function () use ($table, $column, $id, $shown, $write, $first): mixed {
        if ($first !== null) $first();
        if ($id === 0) return $write(null);
        $row = resurrection_content_row($table, $column, $id, true);
        if ($row === null) throw new OutOfBoundsException('Row not found.');
        if (resurrection_content_context('edit', $row) !== $shown) throw new ResurrectionContentChanged($row);
        return $write($row);
    });
}

/**
 * Write a weapon or a piece of armor: a new one, or what $changes, column => value, changes of the locked row. What it doesn't change is
 * written as the locked row has it.
 * @param array<string, string> $shop
 * @param array<string, mixed>|null $row
 * @param array<string, int|string> $changes
 */
function resurrection_equipment_write(array $shop, ?array $row, array $changes): void {
    $table = db_prefix($shop['table']);
    if ($row === null) {
        db_query("INSERT INTO $table (level," . $shop['stat'] . ',' . $shop['name'] . ',value) VALUES (?,?,?,?)', true,
            [$changes['level'], $changes[$shop['stat']], $changes[$shop['name']], $changes['value']]);
        return;
    }
    $values = array_replace($row, $changes);
    db_query("UPDATE $table SET " . $shop['name'] . '=?,' . $shop['stat'] . '=?,value=?,level=? WHERE ' . $shop['id'] . '=?', true,
        [$values[$shop['name']], $values[$shop['stat']], $values['value'], $values['level'], $row[$shop['id']]]);
}

/**
 * Write a creature: a new one with the columns it has, or the columns of the locked row that $values changes, and no other. The columns are the
 * editor's own (RESURRECTION_CREATURE_TEXT and fixed names), never a request's.
 * @param array<string, mixed>|null $row
 * @param array<string, int|float|string> $values
 */
function resurrection_creature_write(?array $row, array $values): void {
    $table = db_prefix('creatures');
    if ($row === null) db_query("INSERT INTO $table (" . implode(',', array_keys($values)) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
    else db_query("UPDATE $table SET " . implode(',', array_map(static fn (string $key) => "$key=?", array_keys($values))) . ' WHERE creatureid=?', true, [...array_values($values), $row['creatureid']]);
}

/**
 * Write a master: a new one, or what $changes, column => value, changes of the locked row. What it doesn't change is written as the locked
 * row has it.
 * @param array<string, mixed>|null $row
 * @param array<string, int|string> $changes
 */
function resurrection_master_write(?array $row, array $changes): void {
    $table = db_prefix('masters');
    $columns = ['creaturelevel', 'creaturename', 'creatureweapon', 'creaturewin', 'creaturelose', 'creaturehealth', 'creatureattack', 'creaturedefense'];
    $values = array_replace($row ?? [], $changes);
    $bound = array_map(static fn (string $column): mixed => $values[$column], $columns);
    if ($row === null) db_query("INSERT INTO $table (creaturelevel,creaturename,creatureweapon,creaturewin,creaturelose,creaturehealth,creatureattack,creaturedefense) VALUES (?,?,?,?,?,?,?,?)", true, $bound);
    else db_query("UPDATE $table SET creaturelevel=?,creaturename=?,creatureweapon=?,creaturewin=?,creaturelose=?,creaturehealth=?,creatureattack=?,creaturedefense=? WHERE creatureid=?", true, [...$bound, $row['creatureid']]);
}

/**
 * Whether a taunt formats the way combat news and mail format it: substitute_array() turns the listed codes into
 * arguments and sprintf_translate() escapes the `% colour code; any other % must be a valid sprintf directive
 * with an argument. PHP 5 skipped an invalid one with a warning; PHP 8 throws, so a stored taunt with a stray %
 * makes every page that renders it fail.
 */
function resurrection_taunt_formats(string $taunt): bool {
    return resurrection_taunt_sample($taunt) !== null;
}

/**
 * The taunt formatted against the editor's preview monster, or null when it does not format. A master's speech is
 * formatted only when it holds one of the listed codes ($always false): training's output() passes a speech without
 * arguments through unformatted.
 */
function resurrection_taunt_sample(string $taunt, bool $always = true): ?string {
    global $badguy;
    $saved = $badguy ?? null;
    $badguy = ['creaturename' => 'Baron Munchausen', 'creatureweapon' => 'Bad Puns'];
    try {
        $parts = substitute_array($taunt);
        if (!$always && count($parts) === 1) return $taunt;
        $format = str_replace('`%', '`%%', (string)array_shift($parts));
        return vsprintf($format, $parts);
    } catch (ValueError | ArgumentCountError) {
        return null;
    } finally {
        $badguy = $saved;
    }
}

/**
 * Write a taunt and who wrote it: a new one, or over the locked row.
 * @param array<string, mixed>|null $row
 */
function resurrection_taunt_write(?array $row, string $taunt, string $editor): void {
    if ($row === null) db_query('INSERT INTO ' . db_prefix('taunts') . ' (taunt,editor) VALUES (?,?)', true, [$taunt, $editor]);
    else db_query('UPDATE ' . db_prefix('taunts') . ' SET taunt=?,editor=? WHERE tauntid=?', true, [$taunt, $editor, $row['tauntid']]);
}

/**
 * Write a title: a new one, or what $changes, column => value, changes of the locked row. What it doesn't change is written as the locked row has it;
 * `ref`, which no page of the game sets, stays as it is, and is empty for a new one, as in 1.1.2.
 * @param array<string, mixed>|null $row
 * @param array<string, int|string> $changes
 */
function resurrection_title_write(?array $row, array $changes): void {
    $values = array_replace($row ?? [], $changes);
    if ($row === null) db_query('INSERT INTO ' . db_prefix('titles') . " (dk,ref,male,female) VALUES (?,'',?,?)", true, [$values['dk'], $values['male'], $values['female']]);
    else db_query('UPDATE ' . db_prefix('titles') . ' SET dk=?,male=?,female=? WHERE titleid=?', true, [$values['dk'], $values['male'], $values['female'], $row['titleid']]);
}

/** The title rebuild form is bound to the title table it was shown with. */
function resurrection_title_rebuild_context(): string {
    return resurrection_content_context('rebuild', array_map(
        static fn (array $row) => json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        db_query('SELECT titleid,dk,ref,male,female FROM ' . db_prefix('titles') . ' ORDER BY titleid', true)));
}

/**
 * 1.1.2's "Reset Users Titles": every account whose title is not one of the titles of its dragon kill rank gets a
 * new one (a random title of that rank), and its name is rebuilt around it; a custom title stays in the name.
 * Accounts are locked and rewritten in ascending ID order, RESURRECTION_TITLE_REBUILD_BATCH per transaction: each
 * account is fully rewritten or untouched. The acting superuser's own account is written through the session, as
 * 1.1.2 did, inside the same transaction. A name that would not fit accounts.name is left unchanged and listed.
 * Since maintenance task 82 who was changed is given back, each with the name before and now, the title, the kills and
 * whether it is the one for a woman, where it was printed as it went; and a run that stopped leaves its line in the error log.
 * @return array{changed: int, checked: int, total: int, titles: list<array{was: string, name: string, title: string, kills: int, female: bool}>, skipped: list<string>, failed: bool}
 */
function resurrection_title_rebuild(): array {
    $total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts'), true)[0]['n'];
    $columns = db_query('SELECT CHARACTER_MAXIMUM_LENGTH AS length FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', true, [db_prefix('accounts'), 'name']);
    $limit = (int)($columns[0]['length'] ?? 60);
    $result = ['changed' => 0, 'checked' => 0, 'total' => $total, 'titles' => [], 'skipped' => [], 'failed' => false];
    $last = 0;
    while (true) {
        try {
            $batch = resurrection_player_mutation(function () use ($last, $limit) {
                global $session;
                $rows = db_query('SELECT name,title,dragonkills,acctid,sex,ctitle FROM ' . db_prefix('accounts') . ' WHERE acctid>? ORDER BY acctid LIMIT ' . RESURRECTION_TITLE_REBUILD_BATCH . ' FOR UPDATE', true, [$last]);
                $batch = ['titles' => [], 'checked' => count($rows), 'skipped' => [], 'last' => $rows === [] ? null : (int)$rows[count($rows) - 1]['acctid']];
                foreach ($rows as $row) {
                    $oname = $row['name'];
                    $otitle = $row['title'];
                    $dk = (int)($row['dragonkills']);
                    if (valid_dk_title($otitle, $dk, $row['sex'])) continue;
                    $newtitle = get_dk_title($dk, (int)$row['sex']);
                    $newname = change_player_title($newtitle, $row);
                    $id = (int)$row['acctid'];
                    if (mb_strlen($newname, 'UTF-8') > $limit || mb_strlen($newtitle, 'UTF-8') > RESURRECTION_TITLE_LENGTH) {
                        $batch['skipped'][] = $oname;
                        continue;
                    }
                    if ($oname != $newname) {
                        if ((int)$session['user']['acctid'] === $id) {
                            $session['user']['title'] = $newtitle;
                            $session['user']['name'] = $newname;
                        } else {
                            db_query('UPDATE ' . db_prefix('accounts') . ' SET name=?,title=? WHERE acctid=?', true, [$newname, $newtitle, $id]);
                        }
                    } elseif ($otitle != $newtitle) {
                        if ((int)$session['user']['acctid'] === $id) {
                            $session['user']['title'] = $newtitle;
                        } else {
                            db_query('UPDATE ' . db_prefix('accounts') . ' SET title=? WHERE acctid=?', true, [$newtitle, $id]);
                        }
                    } else continue;
                    $batch['titles'][] = ['was' => (string)$oname, 'name' => (string)$newname, 'title' => (string)$newtitle, 'kills' => $dk, 'female' => (int)$row['sex'] !== 0];
                }
                return $batch;
            });
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
            $result['failed'] = true;
            return $result;
        }
        if ($batch['last'] === null) return $result;
        $result['changed'] += count($batch['titles']);
        $result['checked'] += $batch['checked'];
        array_push($result['titles'], ...$batch['titles']);
        array_push($result['skipped'], ...$batch['skipped']);
        $last = $batch['last'];
    }
}
