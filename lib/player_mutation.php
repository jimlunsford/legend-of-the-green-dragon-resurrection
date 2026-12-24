<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/buffs.php';
require_once __DIR__ . '/../src/Security/ActionToken.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/DragonPointState.php';

/** Issue an intent for an explicitly named action and authoritative state. */
function resurrection_action_fields(string $scope, string $context): string {
    return resurrection_csrf_field() . '<input type="hidden" name="action_token" value="' .
        \Resurrection\Security\ActionToken::issue($_SESSION, $scope, $context) . '">';
}

/**
 * Spend a form's one-use token, or refuse the request. $fight is for a form that starts, fights or leaves a fight
 * (maintenance task 52), and for the healer's potions and companions (maintenance task 54): sent again, it gets the page its
 * first press gave, with the same 409 (resurrection_fight_form_again()); any other old form gets the refusal, whose way out
 * is the stored fight.
 */
function resurrection_consume_action(string $scope, string $context, bool $fight = false): void {
    resurrection_require_post();
    if ($fight) resurrection_fight_form_again();
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null);
        if ($fight) resurrection_fight_form_used((string)$_POST['action_token']);
    } catch (DomainException $error) {
        // The stale token stays refused, with the same status; a game page answers in its frame (Phase 6 task 22).
        resurrection_refuse_action(409, 'Expired or repeated action.');
    }
}

/**
 * Enclose trusted DML-only gameplay callbacks and their player writes in one transaction.
 * Lock/recheck the hydrated account before calling gameplay code, preventing stale balances.
 * No DDL, network effects, output flushing, saveuser(), or exit is allowed inside a callback.
 * @param list<int> $participants Additional PvP account locks, acquired in ascending ID order.
 * Legacy output() may append to the page buffer; that buffer is restored on failure.
 */
function resurrection_player_mutation(callable $action, array $participants = []): mixed {
    global $session, $baseaccount, $dbinfo, $companions;
    if (empty($session['loggedin']) || empty($session['user']['acctid'])) {
        throw new DomainException('Authentication required.');
    }
    $connection = $dbinfo['connection'];
    if ($connection->inTransaction()) { throw new LogicException('Nested player mutation.'); }
    restore_buff_fields();
    $before = $session;
    $beforeOutput = $GLOBALS['output'] ?? '';
    $beforeCompanions = $companions;
    $beforeBase = $baseaccount;
    $connection->beginTransaction();
    try {
        $ids = array_unique([(int)$session['user']['acctid'], ...$participants]);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            if ($id < 1) throw new DomainException('Invalid participant.');
            db_query('SELECT acctid FROM '.db_prefix('accounts').' WHERE acctid=? FOR UPDATE', true, [$id]);
        }
        $rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true,
            [(int)$session['user']['acctid']]);
        if (count($rows) !== 1) { throw new DomainException('Player no longer exists.'); }
        foreach ($baseaccount as $key => $value) {
            // Metrics and access timestamps do not authorize or fund an action.
            if (in_array($key, ['laston','gentime','gentimecount','gensize','allowednavs','restorepage'], true)) { continue; }
            if ((string)$rows[0][$key] !== (string)$value) { throw new DomainException('Player state changed. Reload before acting.'); }
        }
        $result = $action();
        foreach (['gold','gems'] as $currency) {
            $balance = $session['user'][$currency] ?? null;
            if (!is_scalar($balance) || filter_var((string)$balance, FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>0,'max_range'=>2147483647]]) === false) {
                throw new DomainException('Invalid currency balance.');
            }
        }
        $values = $session['user'];
        $values['bufflist'] = \Resurrection\Game\BuffState::encode($session['bufflist'], $session['user']);
        if (array_key_exists('prefs', $values)) { $values['prefs'] = \Resurrection\Security\PreferenceState::encode($values['prefs']); }
        if (array_key_exists('restorepage', $values)) { \Resurrection\Security\NavigationState::restorePage($values['restorepage']); }
        if (is_array($companions)) { $values['companions'] = \Resurrection\Game\CompanionState::encode($companions); }
        if (array_key_exists('dragonpoints', $values)) { $values['dragonpoints'] = \Resurrection\Game\DragonPointState::encode($values['dragonpoints']); }
        $sets = []; $parameters = [];
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $baseaccount) || in_array($key, ['acctid','password','allowednavs'], true)) { continue; }
            // Every stored collection is encoded by its schema above; any other array is refused, never stored unchecked.
            if (is_array($value)) { throw new DomainException('Unencoded stored collection.'); }
            if ($value != $baseaccount[$key]) {
                $sets[] = db_identifier($key) . '=?'; $parameters[] = $value;
            }
        }
        if ($sets !== []) {
            $parameters[] = (int)$session['user']['acctid'];
            db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . implode(',', $sets) . ' WHERE acctid=?', true, $parameters);
        }
        $connection->commit();
        // The normal page save must not write stale pre-transaction values back.
        foreach ($values as $key => $value) {
            if (array_key_exists($key, $baseaccount) && !in_array($key, ['acctid','password','allowednavs'], true)) {
                $baseaccount[$key] = is_array($value) ? serialize($value) : $value;
            }
        }
        return $result;
    } catch (Throwable $error) {
        resurrection_rollback_player_transaction($connection);
        $GLOBALS['output'] = $beforeOutput;
        $session = $before; $companions = $beforeCompanions; $baseaccount = $beforeBase;
        $GLOBALS['module_prefs'] = []; $GLOBALS['module_settings'] = [];
        throw $error;
    }
}

/** A deadlock can already have rolled back the transaction at the database. */
function resurrection_rollback_player_transaction(PDO $connection): void {
    if ($connection->inTransaction()) { $connection->rollBack(); }
}
