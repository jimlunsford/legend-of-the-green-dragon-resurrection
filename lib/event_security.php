<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
/**
 * How an event opens, what guards it and how it is answered (maintenance task 64; docs/UI-DESIGN-SPEC.md, "An event's
 * page"). lib/event_view.php draws it.
 *
 * - A search that meets an event answers with it: gold and a gem are paid in the search's own transaction
 *   (resurrection_event_find()); every other event waits in the account, and the answer is a 303 to its place, whose GET
 *   draws it (resurrection_event_opens()).
 * - A GET of an event's place draws the bundled event with its choices and pays nothing. Each choice is a POST, once: the
 *   choices of one event share one token, bound to that event (resurrection_event_intent()), and whichever is pressed
 *   spends it (resurrection_run_event()).
 */

/** The bundled events and the operations each knows; '' and 'search' are its entrance. */
const RESURRECTION_EVENT_OPERATIONS = [
    'crazyaudrey'=>['','search','play','run'], 'fairy'=>['','search','give','dont'],
    'findgem'=>['','search'], 'findgold'=>['','search'], 'foilwench'=>['','search','give','dont'],
    'glowingstream'=>['','search','drink','nodrink'], 'goldmine'=>['','search','mine','no'],
];

function resurrection_secured_event(string $module): bool {
    return isset(RESURRECTION_EVENT_OPERATIONS[$module]);
}

/** Whether a search pays this event as it finds it: gold and a gem have no choices. */
function resurrection_event_found(string $module): bool {
    return in_array($module,['findgem','findgold'],true);
}

/** Whether $op is a choice of a bundled event's, whichever one: an old page or form may still name it. */
function resurrection_event_choice(mixed $op): bool {
    if (!is_string($op) || $op==='' || $op==='search') return false;
    foreach (RESURRECTION_EVENT_OPERATIONS as $operations) if (in_array($op,$operations,true)) return true;
    return false;
}

/**
 * Whether handle_event() accepted a developer's event trigger in this request (maintenance task 22c): a POST with this
 * session's form token from a staff member with the Developer flag (`SU_DEVELOPER`), checked there. A trigger starts
 * its event at the entrance, so a secured event shows its page, as a GET of the place does, and spends nothing: its POST
 * without an action token is not the event's action. handle_event() calls it with true after its check.
 */
function resurrection_event_trigger(bool $accepted = false): bool {
    static $trigger = false;
    if ($accepted) $trigger = true;
    return $trigger;
}

/** Create only from server-selected module metadata or a persisted current event. */
function resurrection_event_context(string $module,string $type): void {
    $_SESSION['event_action']=['module'=>$module,'type'=>$type,'generation'=>bin2hex(random_bytes(32))];
}

/**
 * The event that waits in the account has this session's context: the one it has, or, right after signing in, the one the
 * page badnav.php showed again was made for, so that its first press works; else a new one, and an old form is refused.
 * That page's actions were issued afresh for this session (\Resurrection\Security\KeptPage::replay()); an earlier
 * sign-in's token is never among them.
 */
function resurrection_event_pending(string $module,string $type): void {
    $context=$_SESSION['event_action'] ?? null;
    if (is_array($context)) {
        if (($context['module'] ?? '')!==$module || ($context['type'] ?? '')!==$type) resurrection_event_context($module,$type);
        return;
    }
    $shown=$_SESSION['actions']['forest-event']['context'] ?? null;
    if (is_string($shown) && preg_match('/\A'.preg_quote($module.':'.$type,'/').':([a-f0-9]{64})(?::[a-f0-9]{64})?\z/',$shown,$made)===1) {
        $_SESSION['event_action']=['module'=>$module,'type'=>$type,'generation'=>$made[1]];
        return;
    }
    resurrection_event_context($module,$type);
}

/**
 * What the token of an event's choices is bound to: this event, by its module, its place and its generation, and for the
 * mine what decides its outcome. One for all its choices, so that a press on any of them spends it.
 *
 * @param array{module: string, type: string, generation: string} $context
 */
function resurrection_event_intent(array $context,bool $lock=false): string {
    $intent=$context['module'].':'.$context['type'].':'.$context['generation'];
    if ($context['module']==='goldmine') $intent.=':'.hash('sha256',json_encode(goldmine_authority($lock),JSON_THROW_ON_ERROR));
    return $intent;
}

/** The Cities road's base link for its travel events (modules/cities.php, maintenance task 28). */
const RESURRECTION_CITIES_ROAD = 'runmodule.php?module=cities&';

/** The places a bundled event runs at, by their base links. */
const RESURRECTION_EVENT_PLACES = ['forest.php?',RESURRECTION_CITIES_ROAD];

/**
 * The way back to an event's place, whose GET draws the event while it waits; null for any other, the village.
 * @return array{0: string, 1: string}|null
 */
function resurrection_event_way(string $baseLink): ?array {
    global $session;
    if (empty($session['user']['alive'])) return null;
    return match ($baseLink) {
        'forest.php?' => ['Return to the forest', 'forest.php'],
        RESURRECTION_CITIES_ROAD => ['Return to the road', rtrim(RESURRECTION_CITIES_ROAD, '&')],
        default => null,
    };
}

/**
 * A forest event's refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out, back to the forest, whose GET shows the event still pending or the forest; for an event on the Cities road, back
 * to the road, whose GET shows the same (maintenance task 28); the village for an event elsewhere, the Shades for the dead.
 * $back false is for a page that could not be drawn: its place would refuse it again, so the way is the village.
 */
function resurrection_event_refuse(int $status, string $message, string $baseLink = 'forest.php?', bool $back = true): never {
    resurrection_refuse_page($status, $message, $baseLink === 'forest.php?' ? 'The Forest' : 'Something Special!', $message,
        $back ? resurrection_event_way($baseLink) : null);
}

/**
 * Spend the token of an event's choices, with the checks and statuses of resurrection_consume_action(): the same form sent
 * again gets the page its first press gave, and a refused press leads back to the event.
 */
function resurrection_event_consume(string $intent, string $baseLink): void {
    resurrection_require_post();
    resurrection_fight_form_again();
    try { \Resurrection\Security\ActionToken::consume($_SESSION,'forest-event',$intent,$_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409,'Expired or repeated action.',resurrection_event_way($baseLink)); }
    resurrection_fight_form_used((string)$_POST['action_token']);
}

/**
 * Dispatch a single current-event action. A GET, and a developer's trigger (resurrection_event_trigger(), maintenance task
 * 22c), draw the event at its entrance with its choices, whichever of its addresses was opened, and change nothing in the
 * game; gold or a gem that waits shows one button. A POST is one of its choices, once: the event is cleared in the same
 * transaction that pays it, and the page is its end (resurrection_event_over()).
 */
function resurrection_run_event(string $module,string $type,string $baseLink,callable $run): void {
    global $session;
    require_once __DIR__ . '/event_view.php';
    $context=$_SESSION['event_action'] ?? null;
    if (empty($session['loggedin']) || !is_module_active($module) || !is_array($context) ||
        ($context['module'] ?? '')!==$module || ($context['type'] ?? '')!==$type ||
        !in_array($baseLink,RESURRECTION_EVENT_PLACES,true)) {
        resurrection_event_refuse(403, 'Event unavailable.', $baseLink);
    }
    try { $op=\Resurrection\Http\Input::choice($_GET,'op',RESURRECTION_EVENT_OPERATIONS[$module],''); }
    catch (InvalidArgumentException $error) { resurrection_event_refuse(400, 'Invalid event action.', $baseLink); }
    // Selection can arrive from forest search; the selected event begins at its own entrance.
    if ($op==='search') $op='';
    $found=resurrection_event_found($module);
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || resurrection_event_trigger()) {
        $session['user']['specialinc']='module:'.$module;
        httpset('op','');
        try {
            // A mine that cannot be read has no page: its buttons would be refused.
            resurrection_event_intent($context);
            resurrection_event_begin($baseLink,static fn (): string => resurrection_event_intent($context));
            if ($found) resurrection_event_look();
            else $run();
        } catch (DomainException $error) { resurrection_event_refuse(409, 'Event state changed.', $baseLink, false); }
        catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_event_refuse(500, 'Event could not be completed. Nothing was changed.', $baseLink, false); }
        // One that ends as it opens (Foilwench, for a player with no specialty).
        if (resurrection_event_told()) { unset($_SESSION['event_action'],$_SESSION['event_opened']); resurrection_event_over(); }
        return;
    }
    try { $intent=resurrection_event_intent($context); }
    catch (DomainException $error) { resurrection_event_refuse(409, 'Invalid mine state.', $baseLink); }
    resurrection_event_consume($intent,$baseLink);
    // An event with choices is answered by one of them.
    if ($op==='' && !$found) resurrection_event_refuse(400, 'Invalid event action.', $baseLink);
    resurrection_event_begin($baseLink);
    try {
        resurrection_player_mutation(function () use ($run,$op,$intent,$context) {
            global $session;
            if ($intent!==resurrection_event_intent($context,true)) throw new DomainException('Mine state changed.');
            $session['user']['specialinc']='';
            httpset('op',$op);
            resurrection_event_counted($run);
        });
    } catch (DomainException $error) { resurrection_event_refuse(409, 'Event state changed.', $baseLink); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_event_refuse(500, 'Event could not be completed. Nothing was changed.', $baseLink); }
    if ($session['user']['specialinc']==='') unset($_SESSION['event_action'],$_SESSION['event_opened']);
    resurrection_event_over();
}

/**
 * A search or a trip has met gold or a gem: it is paid here, inside that search's own transaction, so that everything the
 * search did stands or falls with it. module_events() calls it; the route shows it with resurrection_event_found_page()
 * once the transaction is saved.
 */
function resurrection_event_find(string $module,string $type,string $baseLink): void {
    global $session;
    require_once __DIR__ . '/event_view.php';
    if (!injectmodule($module,false)) throw new DomainException('Event unavailable.');
    resurrection_event_begin($baseLink);
    tlschema('module-'.$module);
    try { resurrection_event_counted(static function () use ($module,$type,$baseLink): void { ($module.'_runevent')($type,$baseLink); }); }
    finally { tlschema(); }
    // It is over, as handle_event() leaves an event that has ended.
    $session['user']['specialmisc']='';
    $GLOBALS['resurrection_event_met']=['module'=>$module,'type'=>$type,'link'=>$baseLink];
}

/**
 * The search or the trip that met an event answers with it: a 303 to the event's place, whose GET draws it outside any
 * transaction. $heard is what was printed before the event was met (HTML), which stands on top of its page. The form's own
 * address stays allowed, for the form alone (resurrection_event_opened_again()).
 */
function resurrection_event_opens(string $location,string $heard=''): never {
    global $session,$REQUEST_URI;
    $address=is_string($REQUEST_URI) ? $REQUEST_URI : '';
    $_SESSION['event_opened']=['account'=>(int)$session['user']['acctid'],'event'=>(string)$session['user']['specialinc'],
        'form'=>hash('sha256',is_string($_POST['action_token'] ?? null) ? $_POST['action_token'] : ''),'address'=>$address,'heard'=>$heard];
    resurrection_event_go($location,$address);
}

/**
 * The 303 to an event's place, with the search's own address still allowed beside it. Both are allowed here and not as links:
 * one that a module blocks on the search's page (blocknav()) is no link of this answer's.
 */
function resurrection_event_go(string $location,string $address): never {
    global $session;
    $session['allowednavs'][$location]=true;
    if ($address!=='') $session['allowednavs'][$address]=true;
    resurrection_done_go($location);
}

/**
 * What resurrection_event_opens() kept of the event that waits now, for this account; null for any other event.
 * @return array{account: int, event: string, form: string, address: string, heard: string}|null
 */
function resurrection_event_opened(string $event): ?array {
    global $session;
    $opened=$_SESSION['event_opened'] ?? null;
    return is_array($opened) && $event!=='' && ($opened['account'] ?? null)===(int)($session['user']['acctid'] ?? 0) && ($opened['event'] ?? null)===$event ? $opened : null;
}

/**
 * The first thing an event's place does with a POST while an event waits: the form of the search that met it, sent again,
 * gets the same answer, and nothing is drawn, spent or saved twice. Any other form goes on to the event, which refuses it.
 */
function resurrection_event_opened_again(string $location): void {
    global $session;
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || !resurrection_refusal_framed()) return;
    $opened=resurrection_event_opened((string)($session['user']['specialinc'] ?? ''));
    $token=$_POST['action_token'] ?? null;
    if ($opened===null || !is_string($token) || !hash_equals((string)$opened['form'],hash('sha256',$token)) ||
        !\Resurrection\Security\Csrf::valid($_SESSION,$_POST['csrf_token'] ?? null)) return;
    resurrection_event_go($location,$opened['address']);
}
