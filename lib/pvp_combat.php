<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/PvpState.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/Expression.php';
require_once __DIR__ . '/saveuser.php';
require_once __DIR__ . '/specialty_combat.php';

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

/** Stable gameplay snapshot, excluding navigation, transport and performance bookkeeping. $saved: the player's own as resurrection_pvp_as_saved() has it. */
function resurrection_pvp_account_hash(int $id, bool $actor=false, bool $saved=false): string {
    $rows=db_query('SELECT * FROM '.db_prefix('accounts').' WHERE acctid=?',true,[$id]);
    return resurrection_pvp_row_hash($id,$saved && isset($rows[0]) ? resurrection_pvp_as_saved($rows[0]) : $rows[0] ?? null,$actor);
}

/**
 * The player's row as the next request reads it: the stored one, with what this page changed of it as its save writes that
 * (saveuser()), after resurrection_combat_as_saved(). A number is as its column holds it.
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function resurrection_pvp_as_saved(array $row): array {
    global $session,$baseaccount;
    foreach ($session['user'] as $key=>$value) {
        if ($key==='password' || !array_key_exists($key,$row) || !array_key_exists($key,$baseaccount) || in_array($key,RESURRECTION_SAVEUSER_NEVER,true)) continue;
        if ($key==='dragonpoints') $value=\Resurrection\Game\DragonPointState::encode($value);
        elseif ($key==='prefs') $value=\Resurrection\Security\PreferenceState::encode($value);
        if (is_array($value) || $baseaccount[$key]==$value) continue;
        $row[$key]=match (true) { $value===null => null, is_float($value) => (string)(int)round($value), is_bool($value) => $value ? '1' : '0', default => (string)$value };
    }
    return $row;
}

/** resurrection_pvp_account_hash() of an account's row as it was read, or of null for an account that is not there.
 * @param array<string,mixed>|null $row
 */
function resurrection_pvp_row_hash(int $id, ?array $row, bool $actor=false): string {
    global $session,$companions;
    if ($row===null) return hash('sha256','missing:'.$id);
    $read=$row;
    foreach (['laston','gentime','gentimecount','gensize','allowednavs','restorepage','lastip','uniqueid','loggedin','lastmotd','lastnews'] as $key) unset($row[$key]);
    // Availability is historical loggedin + timeout, not the loggedin bit alone.
    $row['online']=!empty($read['loggedin']) && strtotime($read['laston'])>strtotime('-'.getsetting('LOGINTIMEOUT',900).' seconds');
    if ($actor) {
        // The player as this page saves them: every page finds them alive or dead by their hit points (common.php), so one whom
        // another player has beaten is alive again on their next page, and its form is for that (maintenance task 54b).
        $row['alive']=!empty($session['user']['alive']);
        unset($row['bufflist'],$row['companions']);
        // Each buff as it is stored, whether this page has worked its values out by now or not (calculate_buff_fields()).
        $buffs=[]; foreach ($session['bufflist'] as $name=>$buff) {
            if (is_array($buff)) { $buff=array_replace($buff,$GLOBALS['buffreplacements'][$name] ?? []); unset($buff['fields_calculated'],$buff['tempstats_calculated']); }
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
 * in the stored fight, so its form asks nothing of their account (maintenance task 54b). $saved is for a form that is made last
 * (resurrection_combat_bound(), maintenance task 89): the player as the page saves them, whom the next request reads.
 */
function resurrection_pvp_context(int $target=0, bool $saved=false): string {
    global $session;
    if ($target>0) return resurrection_pvp_attack_contexts([$target],(string)httpget('inn'),$saved)[$target];
    if ($session['user']['badguy']!=='') \Resurrection\Security\PvpState::read($session['user']['badguy'],(int)$session['user']['acctid']);
    return resurrection_pvp_seal(resurrection_pvp_bound($saved),'','');
}

/** A form's context as the hash it is bound to: the shared part, the opponent's account hash and which of them is picked, or '' for a round.
 * @param array{0: string, 1: array<array-key,mixed>, 2: array<array-key,mixed>} $bound resurrection_pvp_bound()'s
 */
function resurrection_pvp_seal(array $bound, string $opponent, string $selection): string {
    return hash('sha256',serialize([$bound[0],$opponent,$bound[1],$bound[2],$selection]));
}

/**
 * The part of a form's context that is the same whoever is attacked: the player, stored or with $saved as this page saves them,
 * the settings and the modules. A list reads it once, not once a row (maintenance task 57).
 * @return array{0: string, 1: array<array-key,mixed>, 2: array<array-key,mixed>}
 */
function resurrection_pvp_bound(bool $saved=false): array {
    global $session;
    $settings=db_query('SELECT setting,value FROM '.db_prefix('settings')." WHERE setting IN ('pvp','pvpimmunity','pvpminexp','LOGINTIMEOUT','innname','pvpattgain','pvpdeflose','pvpdefgain','pvpattlose','autofight','autofightfull','maxattacks','enablecompanions') ORDER BY setting");
    $modules=db_query('SELECT modulename,active FROM '.db_prefix('modules').' ORDER BY modulename');
    return [resurrection_pvp_account_hash((int)$session['user']['acctid'],true,$saved),$settings,$modules];
}

/**
 * The context of the form that attacks, for each of these opponents (resurrection_pvp_context()): the shared part and every
 * opponent's account are read once for the page, whatever the number of rows. $inn is the address's: '1' in the inn, else ''.
 * @param list<int> $targets
 * @return array<int,string>
 */
function resurrection_pvp_attack_contexts(array $targets, string $inn, bool $saved=false): array {
    if ($targets===[]) return [];
    $bound=resurrection_pvp_bound($saved);
    $rows=[];
    foreach (db_query('SELECT * FROM '.db_prefix('accounts').' WHERE acctid IN ('.implode(',',array_fill(0,count($targets),'?')).')',true,$targets) as $row) $rows[(int)$row['acctid']]=$row;
    $contexts=[];
    foreach ($targets as $id) $contexts[$id]=resurrection_pvp_seal($bound,resurrection_pvp_row_hash($id,$rows[$id] ?? null),$id.':'.$inn);
    return $contexts;
}

/** The scope of the form that attacks one opponent: a one-use token each, so that a list has a form in every row (maintenance task 57). */
function resurrection_pvp_attack_scope(int $target): string {
    return 'pvp-enter-'.$target;
}

/**
 * The Attack buttons of a list of players (maintenance task 57; until then a link to a page with the button), by acctid: each a
 * form of its own to the address that link had, with its own one-use token, made last (maintenance task 89). The page allows each
 * address. The tokens of a list drawn before for someone who is not on this one go: no page allows their address any more.
 * @param array<int,string> $names acctid => the name, for the button's label
 * @param string $address the addresses, but for the acctid at their end
 * @return array<int,string>
 */
function resurrection_pvp_attack_buttons(array $names, string $address, string $inn): array {
    foreach (array_keys(is_array($_SESSION['actions'] ?? null) ? $_SESSION['actions'] : []) as $scope) {
        if (preg_match('/\Apvp-enter-([0-9]+)\z/',(string)$scope,$old)===1 && !isset($names[(int)$old[1]])) unset($_SESSION['actions'][$scope]);
    }
    $attack=translate_inline('Attack','pvp');
    $contexts=null;
    $made=resurrection_combat_bound(static function () use ($names,$inn,&$contexts): string { $contexts=resurrection_pvp_attack_contexts(array_keys($names),$inn,true); return ''; });
    $buttons=[];
    foreach ($names as $id=>$name) {
        addnav('',$address.$id);
        $buttons[$id]=resurrection_combat_made($address.$id,resurrection_pvp_attack_scope($id),static function () use ($id,$made,&$contexts): ?string { return $made()===null ? null : $contexts[$id]; },'',
            '<button class="'.resurrection_button_class().'"'.resurrection_button_once().' aria-label="'.resurrection_plain_text($attack.' '.$name).'">'.resurrection_plain_text($attack).'</button>');
    }
    return $buttons;
}

/**
 * Spend the token of the form that attacks, as resurrection_consume_action() does for a fight's form: the same checks in the
 * same order, the same page for a form sent twice, and the same 409. Only a refusal for which one of 1.1.2's reasons is true
 * now says that one (maintenance task 57).
 */
function resurrection_pvp_consume_attack(int $target, string $context): void {
    resurrection_require_post();
    resurrection_fight_form_again();
    try { \Resurrection\Security\ActionToken::consume($_SESSION,resurrection_pvp_attack_scope($target),$context,$_POST['action_token'] ?? null); }
    catch (DomainException) {
        resurrection_pvp_refuse_attack($target);
        resurrection_refuse_action(409,'Expired or repeated action.');
    }
    resurrection_fight_form_used((string)$_POST['action_token']);
}

/**
 * Refuse an attack with the reason that is true now, in 1.1.2's words (resurrection_pvp_obstacle(), lib/pvpsupport.php), and the
 * way back to the list the player came from. Nothing was changed. Returns when none is true, or when a fight is stored, whose
 * refusal leads back to it: the caller's own refusal is the answer then.
 */
function resurrection_pvp_refuse_attack(int $target): void {
    global $session;
    if ($session['user']['badguy']!=='' || empty($session['user']['alive']) || $target===(int)$session['user']['acctid']) return;
    $rows=db_query('SELECT level AS creaturelevel,pvpflag,laston,loggedin,alive,locked FROM '.db_prefix('accounts').' WHERE acctid=?',true,[$target]);
    // A locked player is on no list: nothing is said of them.
    $why=!empty($rows[0]['locked']) ? null : resurrection_pvp_obstacle($rows[0] ?? null);
    if ($why===null) return;
    require_once __DIR__.'/village_map.php';
    require_once __DIR__.'/inn_economy.php';
    $words=resurrection_village_plain(translate_inline($why,'pvp'));
    if (httpget('inn')!=='1') $way=['Return to the fields','pvp.php'];
    elseif (resurrection_inn_bribed()) $way=['Return to Listing','inn.php?op=bartender&act=listupstairs'];
    else $way=['Return to the inn','inn.php'];
    // Everything here is translated by now, and is not looked up again.
    $title=translate_inline('PvP Combat!','pvp');
    $way[0]=translate_inline($way[0],'pvp');
    tlschema('notranslate');
    resurrection_refuse_page(409,full_sanitize($words),$title,$words,$way);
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
        // What a buff does may have no words: the fight says nothing of it then (maintenance task 89).
        foreach (['regen','minioncount','lifetap','damageshield'] as $effect) {
            if (isset($buff[$effect])) foreach (['effectmsg','effectnodmgmsg'] as $key) if (!is_string($buff[$key] ?? '')) throw new DomainException('Invalid PvP effect.');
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
