<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/content_editor.php';
require_once __DIR__ . '/stables_authority.php';
require_once __DIR__ . '/buffs.php';
require_once __DIR__ . '/../src/Game/Expression.php';
require_once __DIR__ . '/../src/Game/TransmutationState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/NewDayState.php';
require_once __DIR__ . '/../src/Game/SkeletonCompanionState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';

/*
 * What Mounts, Companions and Drinks do to a row (SU_EDIT_MOUNTS; the drinks, SU_EDIT_USERS or the module's own preference). 1.1.2 ran activate,
 * deactivate, delete, give and take on GET links with the ID pasted into SQL, built each save from every posted mount[...] or companion[...] key
 * (any column, any serialized array), and refunded mount owners from a cached row outside any transaction. Every write is now a POST with CSRF and
 * a one-use intent bound to the row as shown; only the form's declared fields are written, each checked against its column and the game's accepted
 * consumer of the value. Since maintenance task 81 the pages and the saves are lib/mount_pages.php's, lib/companion_pages.php's and
 * lib/drink_pages.php's, on lib/editor_pages.php; a save writes only what it changes, and every refusal is in the game's frame.
 */

/** The buff's texts and numbers in the mount form, in 1.1.2's order. What else a stored buff has, such as 'activate' and 'schema', the form has no box for. */
const RESURRECTION_MOUNT_BUFF = ['name', 'roundmsg', 'wearoff', 'effectmsg', 'effectnodmgmsg', 'effectfailmsg', 'rounds',
    'atkmod', 'defmod', 'invulnerable', 'regen', 'minioncount', 'minbadguydamage', 'maxbadguydamage', 'mingoodguydamage',
    'maxgoodguydamage', 'lifetap', 'damageshield', 'badguydmgmod', 'badguyatkmod', 'badguydefmod'];

/**
 * Where a mount (stables) or a companion (camps) can be offered: the village, the hook's places, and everywhere.
 * @return array<int|string, mixed>
 */
function resurrection_object_locations(string $hook): array {
    $vname = getsetting('villagename', LOCATION_FIELDS);
    $locs = array($vname => sprintf_translate("The Village of %s", $vname));
    $locs = modulehook($hook, $locs);
    $locs['all'] = translate_inline("Everywhere");
    ksort($locs);
    return $locs;
}

/**
 * "Available nowhere: <place> is not a place in this game" for a stored place the game lacks, or "" for one it has
 * (maintenance task 16): the form's first choice and the line under the row in the mount and companion lists.
 * @param array<int|string, mixed> $locs the places, from resurrection_object_locations()
 */
function resurrection_object_location_nowhere(array $locs, string $stored): string {
    if (in_array($stored, array_map('strval', array_keys($locs)), true)) return '';
    return (string)sprintf_translate("Available nowhere: %s is not a place in this game", $stored === '' ? translate_inline("(no place)") : $stored);
}

/**
 * The choice of a place: those the game has, and before them a stored one it lacks, which a save keeps until another is chosen (maintenance
 * task 16), with what there is to say of it under the box.
 * @param array<int|string, mixed> $locs the places, from resurrection_object_locations()
 * @return array{options: list<array{0: string, 1: string}>, help: string}
 */
function resurrection_object_location_choice(array $locs, ?string $stored): array {
    $options = [];
    foreach ($locs as $place => $label) $options[] = [(string)$place, (string)$label];
    $nowhere = $stored === null ? '' : resurrection_object_location_nowhere($locs, $stored);
    if ($nowhere === '') return ['options' => $options, 'help' => ''];
    return ['options' => [[(string)$stored, $nowhere], ...$options], 'help' => (string)sprintf_translate("Stored as %s, which no player can reach here: choose a place this game has. Saving keeps it until you do.", $stored === '' ? translate_inline("(no place)") : $stored)];
}

/** A price in words, as the lists and the forms' lines say it: "6 gems", "6 gems and 200 gold", "Free". */
function resurrection_object_price(int $gems, int $gold): string {
    $gem = (string)($gems === 1 ? translate_inline('1 gem') : sprintf_translate('%s gems', number_format($gems)));
    $coin = (string)sprintf_translate('%s gold', number_format($gold));
    if ($gems === 0 && $gold === 0) return (string)translate_inline('Free');
    return $gold === 0 ? $gem : ($gems === 0 ? $coin : (string)sprintf_translate('%s and %s', $gem, $coin));
}

/** From how many dragon kills on, for a form's line: "from 3 dragon kills on", or '' for everybody. */
function resurrection_object_kills(int $kills): string {
    return (string)($kills <= 0 ? '' : ($kills === 1 ? translate_inline('from 1 dragon kill on') : sprintf_translate('from %s dragon kills on', number_format($kills))));
}

/**
 * The mount buff to store: the stored one, null for a new mount or one that can't be read, with the boxes that were changed in it, an empty one
 * out of it. What the form has no box for stays as it is. An effect that has words keeps the three of them, empty ones too: the forest reads them
 * whether they are there or not, and the training yard and a fight between players turn an owner away whose mount has none (until maintenance
 * task 81 such a mount could be saved). It must pass the mount buff schema
 * (BuffState::mount()) that the stables, Give and every owner's New Day apply; a buff it refuses would stop every owner's New Day.
 * @param array<string, mixed>|null $stored
 * @param array<string, string> $boxes
 */
function resurrection_mount_buff(?array $stored, array $boxes): string {
    $buff = $stored ?? [];
    foreach (RESURRECTION_MOUNT_BUFF as $key) {
        if (!array_key_exists($key, $boxes)) continue;
        if ($boxes[$key] === '') unset($buff[$key]);
        else $buff[$key] = $boxes[$key];
    }
    if (array_intersect(['regen', 'minioncount', 'lifetap', 'damageshield'], array_keys($buff)) !== []) $buff += ['effectmsg' => '', 'effectnodmgmsg' => '', 'effectfailmsg' => ''];
    if ($stored === null) $buff['schema'] = 'mounts';
    $encoded = serialize($buff);
    try { resurrection_stables_buff(['mountbuff' => $encoded]); }
    catch (UnexpectedValueException) { throw new InvalidArgumentException('Invalid mount buff.'); }
    return $encoded;
}

/**
 * The companion abilities to store: the stored ones, null for a new companion or ones that can't be read, with those that were changed in
 * them, in the shape 1.1.2's save gave a browser's submission: "1" or false for the first two, the healer's and the magician's level as text, and of a
 * new one's what is false last. They must pass the abilities schema the camps and Take apply.
 * @param array<string, mixed>|null $stored
 * @param array<string, string|false> $changed
 */
function resurrection_companion_abilities(?array $stored, array $changed): string {
    $abilities = $stored ?? [];
    if ($stored === null) uasort($changed, static fn (string|false $a, string|false $b): int => ($a === false ? 1 : 0) <=> ($b === false ? 1 : 0));
    foreach ($changed as $key => $value) $abilities[$key] = $value;
    try { \Resurrection\Game\CompanionState::abilities($abilities); }
    catch (DomainException) { throw new InvalidArgumentException('Unexpected abilities.'); }
    return serialize($abilities);
}

/**
 * Writes a new mount or companion, or the columns of the locked row that $values has, and no other. The columns are the editors' own, never a request's.
 * @param array<string, mixed>|null $row
 * @param array<string, int|string> $values
 * @return int the row's ID
 */
function resurrection_object_write(string $table, string $column, ?array $row, array $values): int {
    $name = db_prefix($table);
    if ($row === null) {
        db_query("INSERT INTO $name (" . implode(',', array_keys($values)) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
        return (int)db_insert_id();
    }
    if ($values !== []) db_query("UPDATE $name SET " . implode(',', array_map(static fn (string $key) => "$key=?", array_keys($values))) . " WHERE $column=?", true, [...array_values($values), $row[$column]]);
    return (int)$row[$column];
}

/**
 * A row action form's context: the row as shown, and for a give or take the acting superuser's state it changes.
 * @param array<string, mixed> $row
 * @param array<string, mixed> $extra
 */
function resurrection_object_action_context(string $op, array $row, array $extra = []): string {
    return resurrection_content_context($op, [...$row, ...array_combine(array_map(static fn ($key) => "~$key", array_keys($extra)), $extra)]);
}

/**
 * The acting superuser's mount and buffs, which "Give" replaces.
 * @return array<string, mixed>
 */
function resurrection_mount_give_state(): array {
    global $session;
    return ['hashorse' => $session['user']['hashorse'], 'bufflist' => $session['user']['bufflist']];
}

/**
 * The acting superuser's level and companions, which "Take" uses and changes.
 * @return array<string, mixed>
 */
function resurrection_companion_take_state(): array {
    global $session;
    return ['level' => $session['user']['level'], 'companions' => $session['user']['companions']];
}

/** A mount's owners: the count the list shows and the delete's confirmation names. */
function resurrection_mount_owners(int $id, bool $lock = false): int {
    return count(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE hashorse=?' . ($lock ? ' FOR UPDATE' : ''), true, [$id]));
}

/**
 * A mount's owners as its list names them: the first five by login, each with its account ID.
 * @return list<array{acctid: mixed, name: mixed}>
 */
function resurrection_mount_owner_names(int $id): array {
    return array_values(db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . ' WHERE hashorse=? ORDER BY login LIMIT 5', true, [$id]));
}

/**
 * One row action through its protected form: the row must exist (404) before the intent is spent, and inside the
 * locked transaction it must still be the row (and state) the form showed (409). $action runs with the locked row. Every refusal is the small page
 * with $way on.
 * @param array{0: string, 1: string} $way the way back to the list, [label, address]
 * @param callable(array<string, mixed>, bool): array<string, mixed> $extra the acting state the context includes, given the
 *     row and whether it is the locked recheck
 * @param callable(array<string, mixed>): mixed $action
 * @param (callable(array<string, mixed>, array{0: string, 1: string}): void)|null $ask a one-way action's question
 *     (maintenance task 20): given the row and the intent to issue again, it asks on a page from the server
 *     (resurrection_staff_question()) once the intent is spent, and returns only with the answer
 */
function resurrection_object_action(string $table, string $column, string $kind, string $op, int $id, array $way, callable $extra, callable $action, ?callable $ask = null): mixed {
    $page = 'the list';
    resurrection_content_require_form($page, $way);
    try {
        resurrection_content_fields($ask === null ? [] : ['confirmed']);
        $row = resurrection_content_row($table, $column, $id);
        if ($row === null) throw new OutOfBoundsException('Not found.');
        $context = resurrection_object_action_context($op, $row, $extra($row, false));
    } catch (Throwable $error) { resurrection_content_failure($error, $page, $way); }
    resurrection_content_spend("$kind-$op-$id", $context, $way);
    if ($ask !== null) $ask($row, ["$kind-$op-$id", $context]);
    try {
        $result = resurrection_player_mutation(function () use ($table, $column, $op, $id, $context, $extra, $action) {
            $locked = resurrection_content_row($table, $column, $id, true);
            if ($locked === null || resurrection_object_action_context($op, $locked, $extra($locked, true)) !== $context) throw new DomainException('Row changed.');
            return $action($locked);
        });
    } catch (Throwable $error) { resurrection_content_failure($error, $page, $way); }
    invalidatedatacache($kind . 'data-' . $id);
    return $result;
}

/**
 * Turn a mount, a companion or a drink on or off: the row as it was.
 * @param array{0: string, 1: string} $way
 * @return array<string, mixed>
 */
function resurrection_object_set_active(string $table, string $column, string $kind, string $flag, int $id, int $active, array $way): array {
    return resurrection_object_action($table, $column, $kind, $active ? 'activate' : 'deactivate', $id, $way, static fn () => [],
        static function (array $row) use ($table, $column, $flag, $id, $active): array {
            if ($table === 'drinks') db_query('UPDATE ' . db_prefix('drinks') . ' SET active=? WHERE drinkid=?', true, [$active, $id]);
            else db_query('UPDATE ' . db_prefix($table) . " SET $flag=? WHERE $column=?", true, [$active, $id]);
            return $row;
        });
}

/**
 * Delete a mount: 1.1.2's full refund of the mount's price to every owner (gems, and gold to the bank), their mount
 * cleared, the mount and its object preferences deleted, all in one locked transaction. Only an inactive mount has a
 * delete form, and the form names the number of owners, so it is bound to that count too. The acting superuser, if an
 * owner, is refunded through the session so the page's own save keeps it. Owners keep the mount's buff until it wears
 * off or the next New Day, as in 1.1.2.
 * @param array{0: string, 1: string} $way
 * @param callable(array<string, mixed>, array{0: string, 1: string}): void $ask
 * @return array<string, mixed> the row as it was
 */
function resurrection_mount_delete(int $id, array $way, callable $ask): array {
    $gone = resurrection_object_action('mounts', 'mountid', 'mount', 'del', $id, $way,
        static fn (array $row, bool $lock) => ['owners' => resurrection_mount_owners($id, $lock)],
        static function (array $row) use ($id): array {
            global $session;
            if ((int)$row['mountactive'] !== 0) throw new DomainException('Deactivate the mount first.');
            $gems = (int)$row['mountcostgems'];
            $gold = (int)$row['mountcostgold'];
            $self = (int)$session['user']['acctid'];
            db_query('UPDATE ' . db_prefix('accounts') . ' SET gems=gems+?, goldinbank=goldinbank+?, hashorse=0 WHERE hashorse=? AND acctid<>?', true, [$gems, $gold, $id, $self]);
            if ((int)$session['user']['hashorse'] === $id) {
                $session['user']['gems'] += $gems;
                $session['user']['goldinbank'] += $gold;
                $session['user']['hashorse'] = 0;
            }
            db_query('DELETE FROM ' . db_prefix('mounts') . ' WHERE mountid=?', true, [$id]);
            db_query('DELETE FROM ' . db_prefix('module_objprefs') . ' WHERE objtype=? AND objid=?', true, ['mounts', $id]);
            return $row;
        }, $ask);
    massinvalidate("objpref-mounts-$id");
    return $gone;
}

/**
 * Delete a companion that is off, or a drink, on or off, and its object preferences. Companions players hold are theirs, as in 1.1.2.
 * @param array{0: string, 1: string} $way
 * @param callable(array<string, mixed>, array{0: string, 1: string}): void $ask
 * @return array<string, mixed> the row as it was
 */
function resurrection_object_delete(string $table, string $column, string $kind, int $id, array $way, callable $ask): array {
    $gone = resurrection_object_action($table, $column, $kind, 'del', $id, $way, static fn () => [],
        static function (array $row) use ($table, $id): array {
            if ($table === 'companions' && (int)$row['companionactive'] !== 0) throw new DomainException('Deactivate the companion first.');
            if ($table === 'drinks') db_query('DELETE FROM ' . db_prefix('drinks') . ' WHERE drinkid=?', true, [$id]);
            else db_query('DELETE FROM ' . db_prefix('companions') . ' WHERE companionid=?', true, [$id]);
            db_query('DELETE FROM ' . db_prefix('module_objprefs') . ' WHERE objtype=? AND objid=?', true, [$table, $id]);
            return $row;
        }, $ask);
    massinvalidate("objpref-$table-$id");
    return $gone;
}

/**
 * "Give Me One": the acting superuser's own mount becomes this one, with its buff, as in 1.1.2 (no cost, no hooks). The
 * stored buff is checked as the stables check it before anything changes.
 * @param array{0: string, 1: string} $way
 * @return array{0: array<string, mixed>, 1: int} the row, and the mount they had before, 0 for none
 */
function resurrection_mount_give(int $id, array $way): array {
    global $playermount;
    [$row, $had] = resurrection_object_action('mounts', 'mountid', 'mount', 'give', $id, $way, static fn () => resurrection_mount_give_state(),
        static function (array $row) use ($id): array {
            global $session;
            $had = (int)$session['user']['hashorse'];
            $buff = resurrection_stables_buff($row);
            $session['user']['hashorse'] = $id;
            if (($buff['schema'] ?? '') == '') $buff['schema'] = 'mounts';
            try {
                apply_buff('mount', $buff);
            } catch (DomainException $error) {
                throw new UnexpectedValueException('Invalid stored mount buff.');
            }
            return [$row, $had];
        });
    // The page's character stats show the new mount, as the stables do after a purchase.
    $playermount = $row;
    return [$row, $had];
}

/**
 * "Take It Along": the acting superuser gets this companion scaled to their level by 1.1.2's formulas, through the
 * alter-companion hook and apply_companion(). The abilities and the companion list are checked by the companion schema
 * before anything is stored.
 * @param array{0: string, 1: string} $way
 * @return array{0: string, 1: bool} the companion's name, and whether it came: it doesn't where they have as many as a player may have
 */
function resurrection_companion_take(int $id, array $way): array {
    return resurrection_object_action('companions', 'companionid', 'companion', 'take', $id, $way, static fn () => resurrection_companion_take_state(),
        static function (array $row): array {
            global $session;
            $row['attack'] = $row['attack'] + $row['attackperlevel'] * $session['user']['level'];
            $row['defense'] = $row['defense'] + $row['defenseperlevel'] * $session['user']['level'];
            $row['maxhitpoints'] = $row['maxhitpoints'] + $row['maxhitpointsperlevel'] * $session['user']['level'];
            $row['hitpoints'] = $row['maxhitpoints'];
            $row = modulehook("alter-companion", $row);
            try {
                // The stored abilities must pass the abilities schema; the companion and the list pass the companion
                // schema in apply_companion() before anything is stored.
                $row['abilities'] = \Resurrection\Game\CompanionState::abilities(\Resurrection\Security\ScalarState::read($row['abilities']));
                return [(string)$row['name'], (bool)apply_companion($row['name'], $row)];
            } catch (DomainException $error) {
                // A stored companion combat would refuse: nothing is taken (500), not a stale form (409).
                throw new UnexpectedValueException('Invalid companion.');
            }
        });
}
