<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_combat.php';
require_once __DIR__ . '/forest_encounter.php';
require_once __DIR__ . '/inn_economy.php';
require_once __DIR__ . '/battle-skills.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/ForestCombatState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';

/** @return array<string,mixed> */
function resurrection_forest_state(bool $entry = false): array {
    global $session, $companions;
    if (empty($session['loggedin']) || empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 ||
        $session['user']['specialinc'] !== '') throw new DomainException('Forest unavailable.');
    \Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    \Resurrection\Game\CompanionState::collection($companions);
    if ($entry) {
        if ($session['user']['badguy'] !== '') throw new DomainException('Encounter already active.');
        return [];
    }
    return \Resurrection\Game\ForestCombatState::read($session['user']['badguy']);
}

/** Sort maps recursively, preserving enemy indices. Serialization insertion order is not authority. */
function resurrection_forest_canonical(mixed $value): mixed {
    if (!is_array($value)) return $value;
    ksort($value);
    foreach ($value as $key=>$item) $value[$key]=resurrection_forest_canonical($item);
    return $value;
}

function resurrection_forest_context(bool $entry = false): string {
    global $session, $companions;
    $combat=resurrection_forest_state($entry);
    restore_buff_fields();
    $buffs=$session['bufflist'];
    foreach ($buffs as &$buff) unset($buff['fields_calculated'],$buff['tempstats_calculated']);
    unset($buff);
    $player=[];
    foreach (['acctid','hitpoints','maxhitpoints','attack','defense','level','alive','specialinc','location',
        'gold','gems','experience','turns','dragonkills','dragonpoints','seendragon','specialty','lasthit'] as $key) $player[$key]=is_array($session['user'][$key]) ? $session['user'][$key] : (string)$session['user'][$key];
    $settings=[];
    foreach (['enablecompanions'=>true,'instantexp'=>false,'dropmingold'=>0,'forestgemchance'=>25,'forestexploss'=>10,
        'addexp'=>5,'maxattacks'=>4,'autofight'=>0,'autofightfull'=>0,'suicide'=>0,'suicidedk'=>10] as $key=>$default) $settings[$key]=(string)getsetting($key,$default);
    // Effect collection order is gameplay order; only each record's field order is immaterial.
    $orderedBuffs=[]; foreach ($buffs as $id=>$buff) $orderedBuffs[]=[$id,$buff];
    $orderedCompanions=[]; foreach ($companions as $id=>$companion) $orderedCompanions[]=[$id,$companion];
    $context=hash('sha256',json_encode(resurrection_forest_canonical([$combat,$player,$orderedBuffs,$orderedCompanions,$settings]),JSON_THROW_ON_ERROR));
    calculate_buff_fields();
    return $context;
}

/**
 * A form of the Forest's fight, in the battle screen's $group (Phase 5 task 10). It is sent once from a page, and Fight and
 * Run have their keys (maintenance task 52). It is made last, bound by $bound (resurrection_combat_bound(), maintenance task 89).
 * The forms that begin a fight are the searches (resurrection_forest_searches()).
 *
 * @param callable(): ?string $bound
 */
function resurrection_forest_form(string $op,string $label,callable $bound,string $fields,string $group,bool $primary=false): void {
    $url='forest.php?op='.$op; addnav('',$url);
    resurrection_battle_action($group,resurrection_combat_made($url,'forest-'.$op,$bound,$fields,
        '<button class="'.resurrection_button_class($primary).'"'.resurrection_battle_attributes($group,$op).'>'.htmlspecialchars(translate_inline($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button>'));
}

/** Whether the player can search: alive, with no fight stored and no event open, and buffs and companions the search can read. */
function resurrection_forest_can_search(): bool {
    try { resurrection_forest_state(true); }
    catch (Throwable) { return false; }
    return true;
}

/** How many forest fights are left today, in English with a place for the number: a search says it, and a way that leads there. */
function resurrection_forest_fights_left(int $turns): string {
    return $turns===1 ? '1 forest fight left today' : '%s forest fights left today';
}

/**
 * What the player can look for in the forest now, in the order it is shown: each search under 1.1.2's conditions, none
 * with no forest fights left, then the Green Dragon ($dragon: whether the forest is a place to seek it, forest()). One
 * whose address a module blocks (blocknav(), as it blocked 1.1.2's link) is not among them. Each is the form's op and
 * type, its words and a second line under them, both in English, and its key, 1.1.2's.
 *
 * @return list<array{op: string, type: string, text: string, note: string, key: string}>
 */
function resurrection_forest_offers(bool $dragon): array {
    global $session;
    if (!resurrection_forest_can_search()) return [];
    $user=$session['user']; $offers=[];
    if ((int)$user['turns']>0) {
        $offers[]=['op'=>'search','type'=>'','text'=>'Look for Something to Kill','note'=>resurrection_forest_fights_left((int)$user['turns']),'key'=>'L'];
        if ($user['level']>1) $offers[]=['op'=>'search','type'=>'slum','text'=>'Go Slumming','note'=>'Weaker foes','key'=>'S'];
        $offers[]=['op'=>'search','type'=>'thrill','text'=>'Go Thrillseeking','note'=>'Tougher foes','key'=>'T'];
        if (getsetting('suicide',0) && getsetting('suicidedk',10)<=$user['dragonkills']) {
            $offers[]=['op'=>'search','type'=>'suicide','text'=>'Search Suicidally','note'=>'The toughest foes','key'=>'*'];
        }
    }
    if ($dragon && $user['level']>=15 && $user['seendragon']==0) $offers[]=['op'=>'dragon','type'=>'','text'=>'Seek Out the Green Dragon','note'=>'','key'=>'G'];
    return array_values(array_filter($offers,static fn (array $offer): bool => !is_blocked('forest.php?op='.$offer['op']) &&
        ($offer['type']==='' || !is_blocked('forest.php?op='.$offer['op'].'&type='.$offer['type']))));
}

/**
 * The searches (maintenance task 53): one block of buttons where forest() is asked for the forest, under a win and on the
 * page of a flight. Each is the POST that starts it, so one press does; until then a link led to a page that held that one
 * button. They are made last (resurrection_made_last()), so that the first press works whatever else the page changed. With
 * no forest fights left the game says so in their place. A player who cannot search gets none.
 */
function resurrection_forest_searches(bool $dragon): void {
    resurrection_battle_next(resurrection_made_last(static function () use ($dragon): void {
        foreach (resurrection_forest_offers($dragon) as $offer) { addnav('','forest.php?op='.$offer['op']); resurrection_hold_key($offer['key']); }
    }, static function () use ($dragon): string {
        try { return resurrection_forest_searches_html($dragon); }
        // The rest of the page stands without them.
        catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); return ''; }
        finally { restore_buff_fields(); }
    }));
}

/** The searches' block. */
function resurrection_forest_searches_html(bool $dragon): string {
    global $session;
    if (!resurrection_forest_can_search()) return '';
    resurrection_forest_as_saved();
    $context=resurrection_forest_context(true);
    tlschema('forest');
    $ways='';
    if ((int)$session['user']['turns']<=0) {
        $ways.=resurrection_template_part('nextnone',['text'=>resurrection_appoencode_closed(translate_inline(RESURRECTION_FOREST_TIRED))]);
    }
    foreach (resurrection_forest_offers($dragon) as $offer) {
        $first=$offer['op']==='search' && $offer['type']==='';
        $ways.=resurrection_template_part('nextform',['main'=>$first ? ' rz-next-main' : '','action'=>'forest.php?op='.$offer['op'],
            'fields'=>resurrection_action_fields('forest-'.$offer['op'],$context).($offer['op']==='search' ? '<input type="hidden" name="type" value="'.$offer['type'].'">' : ''),
            'class'=>resurrection_button_class($first),'attributes'=>resurrection_button_key($offer['key']).resurrection_button_once(),
            'words'=>resurrection_next_words(translate_inline($offer['text']),$offer['note']==='' ? '' : sprintf_translate($offer['note'],number_format((int)$session['user']['turns'])))]);
    }
    tlschema();
    return $ways==='' ? '' : resurrection_template_part('next',['ways'=>$ways]);
}

/** What 1.1.2 said to a search with no forest fights left (its forest.php, line 58). */
const RESURRECTION_FOREST_TIRED="`\$`bYou are too tired to search the forest any longer today.  Perhaps tomorrow you will have more energy.`b`0";

/** The numbers of the player that a search's and a fight's contexts read. */
const RESURRECTION_FOREST_NUMBERS=['hitpoints','maxhitpoints','attack','defense','level','gold','gems','experience','turns','dragonkills','seendragon'];

/**
 * The player as the page's save stores them and the next request reads them (lib/saveuser.php, common.php): the buffs and
 * companions through their schemas, and each number of the search's context as its column holds it. A token made of this
 * state fits the next request, whatever wrote a value on this page and in what type.
 */
function resurrection_forest_as_saved(): void {
    global $session,$companions;
    restore_buff_fields();
    $session['bufflist']=\Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    $companions=\Resurrection\Game\CompanionState::collection($companions);
    foreach (RESURRECTION_FOREST_NUMBERS as $key) {
        if (preg_match('/\A(?:0|[1-9][0-9]*)\z/',(string)$session['user'][$key])!==1) $session['user'][$key]=(int)round((float)$session['user'][$key]);
    }
}

function resurrection_forest_forms(): void {
    $bound=resurrection_combat_bound(static fn (): string => resurrection_forest_context());
    resurrection_forest_form('fight','Fight',$bound,'','main',true);
    resurrection_forest_form('run','Run',$bound,'','main');
    if (getsetting('autofight',0)) {
        foreach (['five'=>'For 5 Rounds','ten'=>'For 10 Rounds'] as $rounds=>$label) resurrection_forest_form('fight',$label,$bound,'<input type="hidden" name="rounds" value="'.$rounds.'">','auto');
        if (getsetting('autofightfull',0)==1) resurrection_forest_form('fight','Until current enemy dies',$bound,'<input type="hidden" name="rounds" value="full">','auto');
    }
    resurrection_combat_forms();
    resurrection_forest_targets($bound);
}

/**
 * The foes you could turn to (maintenance task 52; 1.1.2 listed them as links under "Targets"): with more than one foe
 * standing, each one that may be a target and is not yours has a form on its card, whose one field is its place.
 *
 * @param callable(): ?string $bound
 */
function resurrection_forest_targets(callable $bound): void {
    require_once __DIR__ . '/extended-battle.php';
    $enemies=autosettarget(resurrection_forest_state()['enemies']);
    if (count(array_filter($enemies,'resurrection_battle_stands'))<2) return;
    $url='forest.php?op=newtarget'; addnav('',$url);
    tlschema('battle');
    foreach ($enemies as $place=>$enemy) {
        if (!empty($enemy['istarget']) || !resurrection_forest_may_target($enemy)) continue;
        resurrection_battle_target($place,resurrection_combat_made($url,'forest-newtarget',$bound,'<input type="hidden" name="target" value="'.(int)$place.'">',
            '<button class="'.resurrection_button_class().'" aria-label="'.
            htmlspecialchars(sprintf_translate('Target %s',trim(full_sanitize((string)$enemy['creaturename']))),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.
            htmlspecialchars(translate_inline('Target'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button>','rz-fighter-pick'));
    }
    tlschema();
}

/**
 * Whether a foe stands and may be a target, as battle.php chooses one.
 * @param array<string,mixed> $enemy
 */
function resurrection_forest_may_target(array $enemy): bool {
    return resurrection_battle_stands($enemy) && (!isset($enemy['cannotbetarget']) || !$enemy['cannotbetarget']);
}

/**
 * Turn to the foe at $place, inside the round's transaction: that foe is the target afterwards, and no other. No round, no
 * roll, no turn: 1.1.2's new target ran none either (battle.php, "newtarget"). Nothing but the flag changes.
 */
function resurrection_forest_turn_to(int $place): void {
    global $session;
    $state=resurrection_forest_state();
    if (!isset($state['enemies'][$place]) || !resurrection_forest_may_target($state['enemies'][$place])) throw new DomainException('No such target.');
    foreach ($state['enemies'] as $index=>$enemy) {
        if ($index===$place) $state['enemies'][$index]['istarget']=true;
        elseif (!empty($enemy['istarget'])) $state['enemies'][$index]['istarget']=false;
    }
    $session['user']['badguy']=createstring($state);
    resurrection_forest_state();
}

/**
 * What follows a forest round that has not ended the fight, the Fight round's and a special ability's alike (Phase 6 task
 * 26, R13): the fight's forms (resurrection_forest_forms()); during an event, the event's own navs. Whether that is all.
 */
function resurrection_forest_round_navs(): bool {
    global $session;
    if ($session['user']['specialinc']!=='') return true;
    if ($session['user']['badguy']==='') return false;
    resurrection_forest_forms();
    return true;
}

/**
 * What follows the end of a forest fight, once it is saved (maintenance task 53; until then links to the forest and the
 * village). After a win, the searches and the forest's menu, as 1.1.2 had them, with no story; after a flight, the
 * forest's page; after an event that ended in the forest, the searches under its words. After a loss forestdefeat() has
 * said where to go. $ended is what the round's transaction returned: 'won', 'lost', 'fled' or ''.
 */
function resurrection_forest_after(string $ended): void {
    if ($ended==='lost') return;
    require_once __DIR__ . '/forest.php';
    // What the forest's hooks print comes after the battle screen.
    resurrection_battle_close();
    forest($ended!=='fled',$ended!=='');
}

/** The forest's page, for a GET of its searches' addresses and a search with no forest fights left. */
function resurrection_forest_page(): never {
    require_once __DIR__ . '/forest.php';
    page_header('The Forest');
    forest();
    page_footer(); exit;
}

/**
 * The forest's page is about to show: a new day that is due begins first, so that no search it shows is one the new day
 * would refuse; its Continue comes back here. Not while a fight is stored, whose page is the fight's, nor while an event
 * is open.
 */
function resurrection_forest_day(): void {
    global $session;
    if ($session['user']['badguy']==='' && $session['user']['specialinc']==='') resurrection_checkday_on_rollover();
}

/** The stored fight as it stands: its fighters and its forms, with no round. */
function resurrection_forest_show(): void {
    require_once __DIR__ . '/extended-battle.php';
    $state=resurrection_forest_state();
    $GLOBALS['enemycounter']=count($state['enemies']);
    $GLOBALS['options']=$state['options'];
    show_enemies(autosettarget($state['enemies']));
    resurrection_forest_forms();
}

/** Whether the game day has rolled over since the player's last new day (resurrection_day_rolled_over(), lib/datetime.php). */
function resurrection_forest_day_rolled_over(): bool {
    return resurrection_day_rolled_over();
}

/** GET is presentation only. Invalid state is preserved for the user editor's repair (the host guide, section 12). */
function resurrection_forest_combat(): never {
    global $session, $companions;
    resurrection_fight_form_again();
    $op=httpget('op');
    if ($op === '') $op='fight';
    try {
        if (!is_string($op) || !in_array($op,['search','fight','run','newtarget','dragon'],true)) throw new InvalidArgumentException();
        if (array_diff(array_keys($_GET),['op','c','type','auto','newtarget']) !== []) throw new InvalidArgumentException();
        $entry=in_array($op,['search','dragon'],true);
        // A search after the game day rolled over begins the new day, as 1.1.2's search link did (checkday()); its form
        // never offers a search the POST then refuses, and a search posted after the rollover is refused before its
        // action is spent, in the game's frame with the way back (Phase 6 task 22, R10). Unfinished onboarding (no race
        // or specialty) is not a rollover: its search keeps the refusal below, as before. The check comes before the
        // forest state's, as 1.1.2's checkday() came first: a dead, 0 HP or mid-fight player's search after the rollover
        // begins the new day too, not the plain refusal (Phase 6 task 23, Jim's rc.2 server, 2026-11-16). Maintenance task
        // 53: the Green Dragon's button is refused then too, and the refusal says why, and leads to the forest's page,
        // whose GET begins the new day and whose Continue comes back there; while a fight is stored, below.
        if ($entry && resurrection_forest_day_rolled_over()) {
            if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') { if ($op==='search') checkday(); }
            elseif ($session['user']['badguy']==='') {
                resurrection_require_post();
                tlschema('refusal');
                resurrection_refuse_page(409,'A new day has begun.','Not Now','A new day has begun.',['Begin the new day','forest.php']);
            }
        }
        // A search while a fight is stored (Phase 6 task 24, R11: the new day's Continue to the search link that began
        // it): its link shows that fight, the page forest.php shows, with nothing spent or reset; a search posted is
        // refused in the game's frame with the way back to the fight. 1.1.2's search replaced the fight with a new one,
        // so a search was a way out of any fight; the stored fight stays the player's.
        if ($op==='search' && $session['user']['badguy']!=='' && $session['user']['specialinc']==='') {
            if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') { $op='fight'; $entry=false; }
            else {
                resurrection_require_post();
                resurrection_refuse_action(409,'Forest combat unavailable. Nothing was changed.',
                    resurrection_forest_way());
            }
        }
        // A GET of a search's or the Green Dragon's address is the forest's page, with every search on it (maintenance task
        // 53; until then a page with that one button), and nothing is spent. A player who cannot search gets it without them.
        if ($entry && ($_SERVER['REQUEST_METHOD'] ?? '')==='GET' && $session['user']['badguy']==='') {
            \Resurrection\Http\Input::choice($_GET,'type',['','slum','thrill','suicide'],'');
            resurrection_forest_day();
            resurrection_forest_page();
        }
        $state=resurrection_forest_state($entry);
        // A search with no forest fights left is the forest's page, which says so where the searches would stand, as
        // 1.1.2's did (its forest.php, line 58), never a refusal; nothing is spent (Phase 6 task 24).
        if ($op==='search' && (int)$session['user']['turns']<=0) {
            resurrection_require_post();
            resurrection_forest_page();
        }
        // The cave is a page of its own, the Green Dragon's (maintenance task 63); the forest's hooks run on it as before.
        page_header($op==='dragon' ? "The Dragon's Cave" : 'The Forest');
        $context=resurrection_forest_context($entry);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            resurrection_forest_show();
            page_footer(); exit;
        }
        resurrection_consume_action('forest-'.$op,$context,true);
        if (array_diff(array_keys($_GET),['op','c']) !== [] ||
            array_diff(array_keys($_POST),$op==='newtarget' ? ['csrf_token','action_token','target'] : ['csrf_token','action_token','type','rounds']) !== []) throw new InvalidArgumentException();
        if ($op==='newtarget') {
            $place=\Resurrection\Http\Input::integer($_POST,'target',-1);
            if ($place<0) throw new InvalidArgumentException();
            resurrection_player_mutation(function () use ($context,$place) {
                try {
                    if (resurrection_forest_context()!==$context) throw new DomainException();
                    resurrection_forest_turn_to($place);
                } finally { restore_buff_fields(); }
            });
            resurrection_forest_show();
            page_footer(); exit;
        }
        $type=\Resurrection\Http\Input::choice($_POST,'type',['','slum','thrill','suicide'],'');
        $rounds=\Resurrection\Http\Input::choice($_POST,'rounds',['','five','ten','full'],'');
        if (($type!=='' && $op!=='search') || ($rounds!=='' && ($op!=='fight' || !getsetting('autofight',0))) ||
            ($rounds==='full' && getsetting('autofightfull',0)!=1)) throw new InvalidArgumentException();
        if ($op==='search' && is_new_day()) throw new DomainException('Begin the new day first.');
        if ($op==='dragon') require_once __DIR__ . '/dragon_view.php';
        $heard='';
        $ended=resurrection_player_mutation(function () use ($context,$entry,$op,$type,$rounds,&$heard): string {
            global $session,$companions,$options,$newenemies;
            if (resurrection_forest_context($entry)!==$context) throw new DomainException();
            try {
            $_GET=['op'=>$op,'type'=>$type,'auto'=>$rounds];
            if ($op==='dragon') {
                if ($session['user']['level']<15 || $session['user']['seendragon']) throw new DomainException();
                $session['user']['seendragon']=1;
                // This encounter, and only it, may flee to the inn once.
                resurrection_inn_flee_offer();
                rawoutput(resurrection_dragon_cave_story());
                return 'dragon';
            }
            if ($op==='search') {
                if ($session['user']['turns']<=0 || ($type==='slum' && $session['user']['level']<=1) ||
                    ($type==='suicide' && (!getsetting('suicide',0) || $session['user']['dragonkills']<getsetting('suicidedk',10)))) throw new DomainException();
                $printed=(string)$GLOBALS['output'];
                if (!resurrection_forest_encounter()) {
                    // An event: what was printed before it stands on top of its page (maintenance task 64).
                    require_once __DIR__ . '/event_view.php';
                    $heard=resurrection_event_since($printed);
                    return $session['user']['specialinc']!=='' ? 'event' : 'found';
                }
                resurrection_forest_state();
            }
            if ($op==='run' && e_rand()%3===0) {
                unsuspend_buffs();
                foreach ($companions as $key=>$companion) if (!empty($companion['expireafterfight'])) unset($companions[$key]);
                $session['user']['badguy']='';
                output('`c`b`&You have successfully fled your opponent!`0`b`c`n');
                return 'fled';
            }
            if ($op==='run') resurrection_battle_say('`c`b`$You failed to flee your opponent!`0`b`c');
            $victory=false; $defeat=false;
            require __DIR__ . '/../battle.php';
            /** @var bool $victory */
            /** @var bool $defeat */
            require_once __DIR__ . '/forestoutcomes.php';
            if ($victory) { forestvictory($newenemies,$options['denyflawless'] ?? false); $session['user']['badguy']=''; return 'won'; }
            if ($defeat) { forestdefeat($newenemies,'in the forest',false); $session['user']['badguy']=''; return 'lost'; }
            resurrection_forest_state();
            return '';
            } finally { restore_buff_fields(); }
        });
        // The cave's two ways are its only ones: 1.1.2 had no way back to the forest or the village there.
        if ($ended==='dragon') { rawoutput(resurrection_dragon_cave_ways()); $over=true; }
        elseif ($ended==='event' || $ended==='found') $over=true;
        else $over=resurrection_forest_round_navs();
    } catch (InvalidArgumentException) { resurrection_forest_refuse(400,'Invalid Forest action.'); }
    catch (DomainException) { resurrection_forest_refuse(409,'Forest combat unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_forest_refuse(500,'Forest action was not completed. Nothing was changed.'); }
    // Outside the refusals: the fight's end is saved, whatever a hook of the forest does now, and so is what a search met.
    if ($ended==='event') resurrection_event_opens('forest.php',$heard);
    if ($ended==='found') {
        require_once __DIR__ . '/forest.php';
        resurrection_event_found_page($heard);
        forest(true,false,(string)resurrection_event_tale());
    } elseif (!$over) resurrection_forest_after($ended);
    page_footer(); exit;
}

/**
 * The way out of a refused forest page (Phase 6 task 24, R11): back to the stored fight (its page, forest.php?op=fight)
 * while one is stored and valid, the forest while the forest works for the player, else null, the village (the Shades
 * for the dead) of resurrection_refuse_page() and resurrection_refuse_action().
 *
 * @return array{0: string, 1: string}|null
 */
function resurrection_forest_way(): ?array {
    global $session;
    $fight=$session['user']['badguy']!=='';
    try { resurrection_forest_state(!$fight); }
    catch (Throwable) { return null; }
    return $fight ? ['Return to the fight','forest.php?op=fight'] : ['Return to the forest','forest.php'];
}

/** A forest refusal in the game's frame (Phase 6 task 24, R11): the same status and message, with the way out. */
function resurrection_forest_refuse(int $status, string $plain): never {
    resurrection_refuse_page($status,$plain,'The Forest',$plain,resurrection_forest_way());
}
