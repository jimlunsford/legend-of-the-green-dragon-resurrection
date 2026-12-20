<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/player_mutation.php';

/**
 * The places a Dark Horse Tavern game returns to: the event's own page, the forest's, or the Cities road's
 * (runmodule.php?module=cities, maintenance task 28), where the tavern is a travel event. A return is always one of these,
 * never a submitted address.
 */
const RESURRECTION_DARKHORSE_RETURNS = ['forest.php', 'travel.php', 'runmodule.php?module=cities'];

/**
 * A Dark Horse Tavern refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out: the tavern's main room while the player is in it (its GET only shows it, through the forest's event or the
 * road's), else the forest; the village for the dead.
 */
function resurrection_darkhorse_refuse(int $status, string $message): never {
    global $session;
    $return = in_array($_SESSION['darkhorse_return'] ?? '', RESURRECTION_DARKHORSE_RETURNS, true) ? $_SESSION['darkhorse_return'] : 'forest.php';
    $way = ($session['user']['specialinc'] ?? '') === 'module:darkhorse' ? ['Return to the Main Room', appendlink($return, 'op=tavern')] : ['Return to the forest', 'forest.php'];
    resurrection_refuse_page($status, $message, 'The Forest', $message, !empty($session['user']['alive']) ? $way : null);
}

/** Mount and preference identity come exclusively from the authenticated account. */
function resurrection_darkhorse_mount_context(bool $lock=false): string {
    global $session;
    $id=filter_var($session['user']['hashorse'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
    if (empty($session['loggedin']) || $id===false || !is_module_active('darkhorse')) throw new DomainException('Tavern unavailable.');
    if ($lock && !db_query('SELECT modulename FROM '.db_prefix('modules').' WHERE modulename=? AND active=1 FOR UPDATE',true,['darkhorse'])) throw new DomainException('Module unavailable.');
    $mount=db_query('SELECT * FROM '.db_prefix('mounts').' WHERE mountid=?'.($lock?' FOR UPDATE':''),true,[$id]);
    $pref=db_query('SELECT value FROM '.db_prefix('module_objprefs').' WHERE objtype=? AND objid=? AND modulename=? AND setting=?'.($lock?' FOR UPDATE':''),true,['mounts',$id,'darkhorse','findtavern']);
    if (count($mount)!==1 || ($pref[0]['value'] ?? '0')!=='1') throw new DomainException('Tavern unavailable.');
    return hash('sha256',json_encode([(int)$session['user']['acctid'],$mount[0],$pref[0]['value']],JSON_THROW_ON_ERROR));
}

function resurrection_darkhorse_enter(): bool {
    global $session;
    try { $context=resurrection_darkhorse_mount_context(); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(403, 'Tavern unavailable.'); }
    $url='runmodule.php?module=darkhorse&op=enter';
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.$url.'">'.resurrection_action_fields('darkhorse-enter',$context).'<button class="button">Enter the tavern</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-enter',$context);
    try {
        resurrection_player_mutation(function () use ($context) {
            global $session;
            if (resurrection_darkhorse_mount_context(true)!==$context || !in_array($session['user']['specialinc'],['','module:darkhorse'],true)) throw new DomainException('Entry changed.');
            $session['user']['specialinc']='module:darkhorse';
        });
    } catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern entry changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern entry was not completed.'); }
    return true;
}

/** An encounter exit is an explicit mutation; an active wager must first be resolved/abandoned. */
function resurrection_darkhorse_leave(string $url): bool {
    global $session;
    require_once __DIR__.'/../src/Game/DarkHorseState.php';
    try {
        $state=\Resurrection\Game\DarkHorseState::read((string)$session['user']['specialmisc'],(int)$session['user']['acctid']);
        if ($state['active'] ?? false) throw new DomainException('Active wager.');
    } catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Resolve the current wager first.'); }
    $context=hash('sha256',json_encode([(int)$session['user']['acctid'],$url,$session['user']['specialinc'],$session['user']['specialmisc']],JSON_THROW_ON_ERROR));
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.resurrection_action_fields('darkhorse-leave',$context).'<button class="button">Leave the tavern</button></form>');
        return false;
    }
    resurrection_consume_action('darkhorse-leave',$context);
    try { resurrection_player_mutation(function () { global $session; $session['user']['specialinc']=''; }); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern state changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern exit was not completed.'); }
    unset($_SESSION['darkhorse_return']);
    return true;
}
