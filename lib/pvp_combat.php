<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/PvpState.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/Expression.php';

/**
 * The way out of a PvP refusal (Phase 6 task 27, no dead ends): back to the PvP fight while one is stored and valid and
 * pvp.php would fight its next round, else the fields' list of players (pvp.php's GET only shows it); null (the village;
 * the Shades for the dead) when PvP's own stored-state checks refuse, or when another route's fight is stored, so that
 * pvp.php would refuse again. What the opponent does meanwhile changes nothing here (maintenance task 54b).
 * @return array{0: string, 1: string}|null
 */
function resurrection_pvp_way(): ?array {
    global $session;
    if (empty($session['loggedin']) || empty($session['user']['alive'])) return null;
    try {
        resurrection_pvp_participants(false);
        if ($session['user']['badguy'] !== '') {
            $combat = \Resurrection\Security\PvpState::read($session['user']['badguy'], (int)$session['user']['acctid']);
            // The check of a round that its page's form does not show (pvp.php).
            resurrection_pvp_bodyguard($combat);
            return ['Return to the fight', 'pvp.php'];
        }
    } catch (Throwable) { return null; }
    return ['Return to the fields', 'pvp.php'];
}

/** A PvP refusal in the game's frame (Phase 6 task 27): the same status and message, with the way out. */
function resurrection_pvp_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'PvP Combat!', $message, resurrection_pvp_way());
}

/** Stable gameplay snapshot, excluding navigation, transport and performance bookkeeping. */
function resurrection_pvp_account_hash(int $id, bool $actor=false): string {
    global $session,$companions;
    $rows=db_query('SELECT * FROM '.db_prefix('accounts').' WHERE acctid=?',true,[$id]);
    if (count($rows)!==1) return hash('sha256','missing:'.$id);
    $row=$rows[0];
    foreach (['laston','gentime','gentimecount','gensize','allowednavs','restorepage','lastip','uniqueid','loggedin','lastmotd','lastnews'] as $key) unset($row[$key]);
    // Availability is historical loggedin + timeout, not the loggedin bit alone.
    $row['online']=!empty($rows[0]['loggedin']) && strtotime($rows[0]['laston'])>strtotime('-'.getsetting('LOGINTIMEOUT',900).' seconds');
    if ($actor) {
        // The player as this page saves them: every page finds them alive or dead by their hit points (common.php), so one whom
        // another player has beaten is alive again on their next page, and its form is for that (maintenance task 54b).
        $row['alive']=!empty($session['user']['alive']);
        unset($row['bufflist'],$row['companions']);
        $buffs=[]; foreach ($session['bufflist'] as $name=>$buff) {
            if (is_array($buff)) unset($buff['fields_calculated'],$buff['tempstats_calculated']);
            $buffs[]=[$name,$buff];
        }
        $row['buffs']=$buffs; $row['participants']=$companions;
    }
    ksort($row);
    return hash('sha256',serialize($row));
}

/**
 * What a one-use form is bound to: the player's account, with the fight stored in it, the settings and the modules; and for the
 * form that attacks, $target, the opponent as they stand. A round is fought against the opponent as they were attacked, who is
 * in the stored fight, so its form asks nothing of their account (maintenance task 54b).
 */
function resurrection_pvp_context(int $target=0): string {
    global $session;
    $selection=$target>0 ? $target.':'.httpget('inn') : '';
    $opponent=$target>0 ? resurrection_pvp_account_hash($target) : '';
    if ($target===0 && $session['user']['badguy']!=='') \Resurrection\Security\PvpState::read($session['user']['badguy'],(int)$session['user']['acctid']);
    $settings=db_query('SELECT setting,value FROM '.db_prefix('settings')." WHERE setting IN ('pvp','pvpimmunity','pvpminexp','LOGINTIMEOUT','innname','pvpattgain','pvpdeflose','pvpdefgain','pvpattlose','autofight','autofightfull','maxattacks','enablecompanions') ORDER BY setting");
    $modules=db_query('SELECT modulename,active FROM '.db_prefix('modules').' ORDER BY modulename');
    return hash('sha256',serialize([resurrection_pvp_account_hash((int)$session['user']['acctid'],true),$opponent,$settings,$modules,$selection]));
}

/** Validate the actual battle consumer vocabulary; unrelated producers remain uncertified. */
function resurrection_pvp_participants(bool $requireActor=true): void {
    global $session,$baseaccount,$companions;
    if ($requireActor && (empty($baseaccount['alive']) || $session['user']['specialinc']!=='')) throw new DomainException('PvP actor unavailable.');
    \Resurrection\Game\BuffState::read($baseaccount['bufflist'],$session['user']);
    \Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    \Resurrection\Game\CompanionState::collection($companions);
    foreach ($session['bufflist'] as $buff) {
        if (!is_string($buff['name'] ?? null) || !is_string($buff['schema'] ?? null)) throw new DomainException('Invalid PvP buff.');
        foreach (['regen','minioncount','lifetap','damageshield'] as $effect) {
            if (isset($buff[$effect])) foreach (['effectmsg','effectnodmgmsg'] as $key) if (!is_string($buff[$key] ?? null)) throw new DomainException('Invalid PvP effect.');
        }
    }
}

/** The historical bodyguard is a room-level buff, never another combat target.
 * @param array<string,mixed> $state
 */
function resurrection_pvp_bodyguard(array $state): void {
    global $session;
    $enemy=$state['enemies'][0]; $buff=$session['bufflist']['bodyguard'] ?? null;
    if ($buff===null) return;
    $level=(int)($enemy['bodyguardlevel'] ?? 0);
    $mods=[1=>[1.05,.95],2=>[1.1,.9],3=>[1.2,.8],4=>[1.3,.7],5=>[1.4,.6]];
    if (!isset($mods[$level]) || $enemy['location']!==getsetting('innname',LOCATION_INN) ||
        ($buff['badguyatkmod'] ?? null)!=$mods[$level][0] || ($buff['defmod'] ?? null)!=$mods[$level][1] ||
        ($buff['rounds'] ?? null)!==-1 || ($buff['schema'] ?? null)!=='pvp' ||
        ($buff['allowinpvp'] ?? null)!==1 || ($buff['expireafterfight'] ?? null)!==1 || !empty($buff['suspended']) ||
        array_diff(array_keys($buff),['name','startmsg','wearoff','badguyatkmod','defmod','rounds','allowinpvp','expireafterfight','schema','used','fields_calculated','tempstats_calculated'])!==[]) throw new DomainException('Invalid bodyguard state.');
}

/** Reject overflow/negative rewards without changing historical formulas. */
function resurrection_pvp_balances(int $victim): void {
    global $session;
    $rows=db_query('SELECT gold,experience FROM '.db_prefix('accounts').' WHERE acctid=?',true,[$victim]);
    foreach ([$session['user'],...$rows] as $row) foreach (['gold','experience'] as $key) {
        if (filter_var((string)$row[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]])===false) throw new DomainException('PvP balance out of range.');
    }
}
