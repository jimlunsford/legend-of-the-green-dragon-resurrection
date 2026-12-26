<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/../src/Game/DragonPointState.php';
use Resurrection\Game\DragonPointState;

/** @return array{desc:array<string,string>,buy:array<string,bool>} */
function resurrection_dragon_point_schema(bool $lock = false): array {
    global $session;
    if ($lock) db_query('SELECT modulename FROM '.db_prefix('modules').' ORDER BY modulename FOR UPDATE');
    // Bypass both per-request and persistent hook caches at this authority boundary.
    $hooks = db_query('SELECT h.modulename,h.location,h.`function`,h.whenactive FROM '.db_prefix('module_hooks').' h '.
        'INNER JOIN '.db_prefix('modules').' m ON m.modulename=h.modulename '.
        'WHERE m.active=1 AND h.location IN (?,?) ORDER BY h.priority,h.modulename'.($lock ? ' FOR UPDATE' : ''), true,
        ['dkpointlabels','pdkpointrecalc']);
    foreach (['dkpointlabels','pdkpointrecalc'] as $name) $GLOBALS['modulehook_queries'][$name] = [];
    foreach ($hooks as $hook) $GLOBALS['modulehook_queries'][$hook['location']][] = $hook;
    $GLOBALS['injected_modules'] = [];
    if ($lock && $hooks !== []) {
        // Extension declarations may depend on game settings, module settings or
        // this player's preferences. Refresh those sources from locked rows.
        $rows = db_query('SELECT setting,value FROM '.db_prefix('settings').' ORDER BY setting FOR UPDATE');
        $GLOBALS['settings'] = [];
        foreach ($rows as $row) $GLOBALS['settings'][$row['setting']] = $row['value'];
        db_query('SELECT modulename,setting FROM '.db_prefix('module_settings').' ORDER BY modulename,setting FOR UPDATE');
        db_query('SELECT modulename,setting FROM '.db_prefix('module_userprefs').' WHERE userid=? ORDER BY modulename,setting FOR UPDATE', true,
            [(int)$session['user']['acctid']]);
        $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = [];
    }
    return DragonPointState::schema(modulehook('dkpointlabels', [
        'desc'=>['hp'=>'Max Hitpoints + 5','ff'=>'Forest Fights + 1','at'=>'Attack + 1','de'=>'Defense + 1',
            'unknown'=>'Unknown Spends (contact an admin to investigate!)'],
        'buy'=>['hp'=>1,'ff'=>1,'at'=>1,'de'=>1,'unknown'=>0],
    ]));
}

/**
 * How many Dragon Points are left to spend: one a Dragon kill, less the ones spent. None with more spent than kills, which the
 * user editor can leave: 1.1.2 asked only while the points were fewer than the kills (its newday.php, 99; maintenance task
 * 84). Validate the persisted source, not forcednavigation's legacy empty-array fallback.
 */
function resurrection_dragon_point_state(): int {
    global $session, $baseaccount;
    if (empty($session['loggedin']) || empty($session['user']['acctid'])) throw new DomainException('Authentication required.');
    $points = DragonPointState::stored($baseaccount['dragonpoints']);
    if ($points !== $session['user']['dragonpoints']) throw new DomainException('Allocation state changed.');
    return max(0, DragonPointState::integer($session['user']['dragonkills']) - count($points));
}

/** @param array{desc:array<string,string>,buy:array<string,bool>} $schema */
function resurrection_dragon_point_context(array $schema): string {
    global $session;
    restore_buff_fields();
    $state = [];
    foreach (['acctid','dragonkills','maxhitpoints','attack','defense'] as $field) {
        $state[$field] = DragonPointState::integer($session['user'][$field]);
    }
    // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
    foreach (['race','specialty','alive','specialinc','lasthit','age','location'] as $field) {
        $state[$field] = (string)$session['user'][$field];
    }
    $state['dragonpoints'] = $session['user']['dragonpoints'];
    $state['unspent'] = resurrection_dragon_point_state();
    $state['resurrection'] = httpget('resurrection') === 'true';
    return hash('sha256', json_encode([$state, DragonPointState::schema($schema)], JSON_THROW_ON_ERROR));
}

/**
 * What a bulk form placed, when its fields are the kinds that can be bought, each a whole number: the form comes back with
 * what is wrong when this is not the points there are (maintenance task 63). Null for any other form, which the checks
 * below refuse.
 *
 * @param array<string,mixed> $counts
 * @param array<string,bool> $buy
 */
function resurrection_dragon_point_placed(array $counts, array $buy): ?int {
    $allowed = array_keys(array_filter($buy));
    if (array_diff(array_keys($counts), $allowed) !== [] || array_diff($allowed, array_keys($counts)) !== []) return null;
    $placed = 0;
    foreach ($counts as $value) {
        try { $placed += DragonPointState::integer($value); }
        catch (DomainException) { return null; }
    }
    return $placed;
}

/** What a spend's form sent, told apart from any other: its token and every choice in it, never kept themselves. */
function resurrection_dragon_point_sent(): string {
    $sent = $_POST;
    unset($sent['csrf_token']);
    ksort($sent);
    return hash('sha256', json_encode([(int)$GLOBALS['session']['user']['acctid'], $sent], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** Runs before race/specialty dispatch and before any New Day reset or intercept hook. */
function resurrection_dragon_point_boundary(): void {
    global $session, $resline, $pdks;
    try {
        $unspent = resurrection_dragon_point_state();
        if (isset($_GET['dk']) || isset($_GET['pdk']) || isset($_POST['dk']) || isset($_POST['pdk'])) {
            resurrection_newday_refuse(403, 'Dragon Point allocation requires a form. Nothing was changed.');
        }
        $resline = httpget('resurrection') === 'true' ? '&resurrection=true' : '';
        $posting = array_intersect(array_keys($_POST), ['allocation','type','hp','ff','at','de']) !== [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($posting || $unspent > 0)) {
            // The form that spent them, sent again, gets the page its first press gave: the same way on, nothing spent.
            if ($posting && isset($_SESSION['dragon_points_sent'])) {
                resurrection_require_post();
                if (hash_equals((string)$_SESSION['dragon_points_sent'], resurrection_dragon_point_sent())) {
                    resurrection_done_note_keep(translate_inline('Your Dragon Points have been allocated permanently.`n'));
                    resurrection_day_next();
                }
            }
            $schema = resurrection_dragon_point_schema();
            $context = resurrection_dragon_point_context($schema);
            resurrection_require_post();
            try {
                \Resurrection\Security\ActionToken::consume($_SESSION, 'dragon-points', $context, $_POST['action_token'] ?? null);
            } catch (DomainException) {
                // The same refusal, with the way back to where it was pressed (maintenance task 63).
                resurrection_refuse_action(409, 'Expired or repeated action.', resurrection_newday_way());
            }
            if ($unspent < 1) throw new DomainException('No unspent points.');
            if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') {
                throw new InvalidArgumentException('Unsupported form encoding.');
            }
            DragonPointState::transport((string)file_get_contents('php://input'), $_POST);
            if (array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected query.');
            $mode = $unspent === 1 ? 'single' : 'bulk';
            if (($_POST['allocation'] ?? null) !== $mode) throw new InvalidArgumentException('Invalid allocation mode.');
            $counts = array_fill_keys(array_keys(array_filter($schema['buy'])), 0);
            if ($mode === 'single') {
                if (array_diff(array_keys($_POST), ['csrf_token','action_token','allocation','type']) !== [] ||
                    !is_string($_POST['type'] ?? null) || !array_key_exists($_POST['type'], $counts)) {
                    throw new InvalidArgumentException('Invalid allocation type.');
                }
                $counts[$_POST['type']] = 1;
            } else {
                $counts = array_diff_key($_POST, array_flip(['csrf_token','action_token','allocation']));
                $placed = resurrection_dragon_point_placed($counts, $schema['buy']);
                if ($placed !== null && $placed !== $unspent) {
                    require_once __DIR__ . '/newday/dragonpointspend.php';
                    resurrection_dragon_points_page($schema, $unspent, 'newday.php?continue=1'.$resline, $counts, $placed);
                }
            }
            $counts = DragonPointState::counts($counts, $schema['buy'], $unspent);
            $sent = resurrection_dragon_point_sent();
            resurrection_player_mutation(function () use ($context, $counts, $mode): void {
                global $session, $pdks;
                $locked = resurrection_dragon_point_schema(true);
                $remaining = resurrection_dragon_point_state();
                if ($remaining < 1 || resurrection_dragon_point_context($locked) !== $context) throw new DomainException('Allocation state changed.');
                $pdks = DragonPointState::counts($counts, $locked['buy'], $remaining);
                // Historical hook uses global $pdks, with no arguments or return contract.
                // Only validated counts reach it; its result is validated again under lock.
                $before = resurrection_dragon_point_context($locked);
                if ($mode === 'bulk') modulehook('pdkpointrecalc');
                if (resurrection_dragon_point_context($locked) !== $before) {
                    throw new DomainException('Hook changed allocation authority.');
                }
                $pdks = DragonPointState::counts($pdks, $locked['buy'], $remaining);
                $changes = DragonPointState::allocate($session['user'], $pdks);
                foreach ($changes as $key => $value) $session['user'][$key] = $value;
            });
            // The game goes on as it does after a race or a specialty (maintenance task 63), the words on top of the next page.
            $_SESSION['dragon_points_sent'] = $sent;
            resurrection_done_note_keep(translate_inline('Your Dragon Points have been allocated permanently.`n'));
            resurrection_newday_after_choice('points', '', '');
        }
        if ($unspent > 0) {
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') resurrection_require_post();
            $schema = resurrection_dragon_point_schema();
            require_once __DIR__ . '/newday/dragonpointspend.php';
            resurrection_dragon_points_page($schema, $unspent, 'newday.php?continue=1'.$resline);
        }
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid Dragon Point allocation. Nothing was changed.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'Dragon Point allocation is unavailable. Nothing was changed.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'Dragon Point allocation was not completed. Nothing was changed.');
    }
}
