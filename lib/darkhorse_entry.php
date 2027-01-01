<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/player_mutation.php';

/**
 * The places a Dark Horse Tavern game returns to: the event's own page, the forest's, or the Cities road's
 * (runmodule.php?module=cities, maintenance task 28), where the tavern is a travel event. A return is always one of these,
 * never a submitted address.
 */
const RESURRECTION_DARKHORSE_RETURNS = ['forest.php', 'runmodule.php?module=cities'];

/**
 * Where the waiting tavern is (maintenance task 94): the road's page where the session says it was met there and the road
 * still answers, else the forest's. A new sign-in's session says nothing, and the answer is the forest.
 */
function resurrection_darkhorse_place(): string {
    return ($_SESSION['darkhorse_return'] ?? '') === 'runmodule.php?module=cities' && is_module_active('cities')
        ? 'runmodule.php?module=cities' : 'forest.php';
}

/**
 * A Dark Horse Tavern refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out: the tavern's main room while the player is in it (its GET only shows it, through the forest's event or the
 * road's), else the road for a tavern met there (maintenance task 65), else the forest; the village for the dead.
 */
function resurrection_darkhorse_refuse(int $status, string $message): never {
    global $session;
    $return = in_array($_SESSION['darkhorse_return'] ?? '', RESURRECTION_DARKHORSE_RETURNS, true) ? $_SESSION['darkhorse_return'] : 'forest.php';
    $way = ($session['user']['specialinc'] ?? '') === 'module:darkhorse' ? ['Return to the Main Room', appendlink($return, 'op=tavern')]
        : ($return === 'forest.php' ? ['Return to the forest', 'forest.php'] : ['Return to the road', $return]);
    resurrection_refuse_page($status, $message, 'The Forest', $message, !empty($session['user']['alive']) ? $way : null);
}

/**
 * Whether a wager has a bet on the table: it is active and gold is committed. A side of the stones chosen with no bet,
 * which the code before maintenance task 65 stored, is no wager: leaving, another game or a bet forgets it.
 *
 * @param array<string,mixed> $wager DarkHorseState::read()'s
 */
function resurrection_darkhorse_bet(array $wager): bool {
    return (bool)($wager['active'] ?? false) && ($wager['stage'] ?? '') !== 'choose';
}

/**
 * The wager with a bet on the table, or [] with none or one that cannot be read (which the page's own route refuses).
 *
 * @return array<string,mixed>
 */
function resurrection_darkhorse_table(): array {
    global $session;
    require_once __DIR__.'/../src/Game/StonesState.php';
    require_once __DIR__.'/../src/Game/DiceGame.php';
    require_once __DIR__.'/../src/Game/FiveSixGame.php';
    require_once __DIR__.'/../src/Game/DarkHorseState.php';
    try { $wager = \Resurrection\Game\DarkHorseState::read((string)$session['user']['specialmisc'], (int)$session['user']['acctid']); }
    catch (DomainException $error) { return []; }
    return resurrection_darkhorse_bet($wager) ? $wager : [];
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

/**
 * The ride to the tavern, its forest menu's press (maintenance task 65; before: a link to a page with one button). A GET of
 * the address keeps that question and its button, with the way back to the forest, and changes nothing. $title is the
 * tavern's name.
 */
function resurrection_darkhorse_enter(string $title): bool {
    global $session, $REQUEST_URI;
    try { $context=resurrection_darkhorse_mount_context(); }
    catch (DomainException $error) { resurrection_darkhorse_refuse(403, 'Tavern unavailable.'); }
    $url='runmodule.php?module=darkhorse&op=enter';
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        addnav('',$url);
        rawoutput('<form method="POST" action="'.$url.'">'.resurrection_action_fields('darkhorse-enter',$context).'<button class="button rz-button-primary" data-rz-once>'
            .resurrection_plain_text(translate_inline('Enter the tavern')).'</button></form>');
        addnav('The Forest', 'forest.php');
        resurrection_way_out('forest.php', 'The Forest');
        return false;
    }
    require_once __DIR__.'/graveyard_view.php';
    // Sent again, the form gets the room its first press gave.
    resurrection_dead_consume('darkhorse-enter', $context, ['Return to the forest','forest.php'], $title);
    try {
        resurrection_player_mutation(function () use ($context) {
            global $session;
            if (resurrection_darkhorse_mount_context(true)!==$context || !in_array($session['user']['specialinc'],['','module:darkhorse'],true)) throw new DomainException('Entry changed.');
            $session['user']['specialinc']='module:darkhorse';
        });
    } catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern entry changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern entry was not completed.'); }
    // So that the form sent again reaches this route, whose answer is the same room (the event now waits, so the used
    // form's own address is not added for it).
    if (is_string($REQUEST_URI) && $REQUEST_URI !== '') addnav('', $REQUEST_URI);
    return true;
}

/** What leaving is bound to: the account, the address, and the tavern as it stands. */
function resurrection_darkhorse_leave_context(string $url): string {
    global $session;
    return hash('sha256',json_encode([(int)$session['user']['acctid'],$url,$session['user']['specialinc'],$session['user']['specialmisc']],JSON_THROW_ON_ERROR));
}

/**
 * An encounter exit is an explicit mutation; a bet on the table must first be settled or walked away from. With none to
 * settle the door always opens (maintenance task 93): a stored bet that cannot be read is emptied on the way out, in the
 * same transaction, and the debug log says so. The old man and his games still refuse it and leave it as it is, so that a
 * damaged bet never turns into a new one. $url is the address the press was made to, $way where a refused press leads
 * back to.
 *
 * @param array{0: string, 1: string} $way [label, address]
 */
function resurrection_darkhorse_leave(string $url, array $way, string $title): void {
    global $session;
    require_once __DIR__.'/../src/Game/StonesState.php';
    require_once __DIR__.'/../src/Game/DiceGame.php';
    require_once __DIR__.'/../src/Game/FiveSixGame.php';
    require_once __DIR__.'/../src/Game/DarkHorseState.php';
    $unread=false;
    try { $state=\Resurrection\Game\DarkHorseState::read((string)$session['user']['specialmisc'],(int)$session['user']['acctid']); }
    catch (DomainException $error) { $state=[]; $unread=true; }
    if (resurrection_darkhorse_bet($state)) resurrection_darkhorse_refuse(409, 'Resolve the current wager first.');
    require_once __DIR__.'/graveyard_view.php';
    resurrection_dead_consume('darkhorse-leave', resurrection_darkhorse_leave_context($url), $way, $title);
    try {
        resurrection_player_mutation(function () use ($unread) {
            global $session;
            $session['user']['specialinc']='';
            if ($unread) {
                $session['user']['specialmisc']='';
                debuglog('left the Dark Horse Tavern with a stored bet the game could not read, and it was emptied');
            }
        });
    }
    catch (DomainException $error) { resurrection_darkhorse_refuse(409, 'Tavern state changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_darkhorse_refuse(500, 'Tavern exit was not completed.'); }
    unset($_SESSION['darkhorse_return']);
}
