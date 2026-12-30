<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/forest_combat.php';
require_once __DIR__ . '/forest.php';
require_once __DIR__ . '/experience.php';
require_once __DIR__ . '/increment_specialty.php';
require_once __DIR__ . '/systemmail.php';
require_once __DIR__ . '/substitute.php';
require_once __DIR__ . '/taunt.php';
require_once __DIR__ . '/villagenav.php';
require_once __DIR__ . '/extended-battle.php';
require_once __DIR__ . '/../src/Game/TrainingCombatState.php';

/**
 * The masters for a player's level (the session's player unless another account is named, as the user editor's
 * repair path does).
 * @param array<string,mixed>|null $player
 * @return list<array<string,mixed>>
 */
function resurrection_training_masters(?array $player = null): array {
    global $session;
    $player ??= $session['user'];
    $table=db_prefix('masters');
    $rows=db_query("SELECT * FROM $table WHERE creaturelevel=(SELECT MAX(creaturelevel) FROM $table WHERE creaturelevel<=?) ORDER BY creatureid",true,[(int)$player['level']]);
    $masters=[];
    foreach ($rows as $master) {
        foreach (['creaturename','creaturewin','creaturelose','creatureweapon'] as $key) $master[$key]=stripslashes((string)$master[$key]);
        if ($master['creaturename']==='Gadriel the Elven Ranger' && $player['race']==='Elf') {
            $master['creaturewin']='You call yourself an Elf?? Maybe Half-Elf! Come back when you\'ve been better trained.';
            $master['creaturelose']='It is only fitting that another Elf should best me.  You make good progress.';
        }
        \Resurrection\Game\TrainingCombatState::master($master);
        $masters[]=$master;
    }
    return $masters;
}

/** @return array{masters:list<array<string,mixed>>,combat:array<string,mixed>} */
function resurrection_training_state(): array {
    global $session,$companions,$baseaccount;
    if (empty($session['loggedin']) || empty($baseaccount['alive']) || empty($session['user']['alive']) ||
        $session['user']['hitpoints']<=0 || $session['user']['level']<1 || $session['user']['level']>14 ||
        $session['user']['specialinc']!=='') throw new DomainException('Training unavailable.');
    // Check persisted roots before bootstrap normalization can conceal a corrupt collection.
    \Resurrection\Game\BuffState::read($baseaccount['bufflist'],$session['user']);
    \Resurrection\Game\BuffState::collection($session['bufflist'],$session['user']);
    foreach ($session['bufflist'] as $buff) {
        // What a buff does may have no words: the fight says nothing of it then (maintenance task 89).
        foreach (['regen','minioncount','lifetap','damageshield'] as $effect) {
            if (isset($buff[$effect])) foreach (['effectmsg','effectnodmgmsg'] as $key) if (!is_string($buff[$key] ?? '')) throw new DomainException('Invalid training effect message.');
        }
        if (!is_string($buff['name'] ?? null) || !is_string($buff['schema'] ?? null)) throw new DomainException('Invalid training buff presentation.');
    }
    \Resurrection\Game\CompanionState::collection($companions);
    \Resurrection\Game\TrainingCombatState::budget($session['user']);
    $masters=resurrection_training_masters();
    if ($masters===[]) throw new DomainException('No master.');
    $combat=[];
    if ($session['user']['badguy']!=='') $combat=resurrection_training_fight($session['user'],$masters);
    return ['masters'=>$masters,'combat'=>$combat];
}

/**
 * A player's stored Training fight, as the Training route accepts it: against one of the masters for the player's
 * level, after the player has challenged. The experience a challenge needs is asked for once, when it begins, as in 1.1.2
 * (its train.php, 82; maintenance task 84). The user editor's repair path asks the same.
 * @param array<string,mixed> $player
 * @param list<array<string,mixed>> $masters
 * @return array<string,mixed>
 */
function resurrection_training_fight(array $player, array $masters): array {
    $combat=\Resurrection\Security\ScalarState::read($player['badguy']);
    $id=$combat['enemies'][0]['creatureid'] ?? null;
    if (!is_int($id) && !is_string($id)) throw new DomainException('Invalid master identity.');
    $selected=null;
    foreach ($masters as $master) if ((string)$master['creatureid']===(string)$id) $selected=$master;
    if ($selected===null || !$player['seenmaster']) throw new DomainException('Invalid master.');
    return \Resurrection\Game\TrainingCombatState::read($player['badguy'],$player,$selected);
}

function resurrection_training_context(): string {
    global $session,$companions;
    restore_buff_fields();
    try {
        $state=resurrection_training_state(); $player=[];
        // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
        foreach (['acctid','level','experience','hitpoints','maxhitpoints','attack','defense','soulpoints','alive','seenmaster',
            'race','specialty','dragonkills','dragonpoints','gold','gems','turns','location','specialinc','age','sex',
            'name','referer','refererawarded','lasthit'] as $key) $player[$key]=is_array($session['user'][$key])?$session['user'][$key]:(string)$session['user'][$key];
        $buffs=[]; foreach ($session['bufflist'] as $id=>$buff) { unset($buff['fields_calculated'],$buff['tempstats_calculated']); $buffs[]=[$id,$buff]; }
        $ordered=[]; foreach ($companions as $id=>$companion) $ordered[]=[$id,$companion];
        $settings=[]; foreach (['multimaster'=>1,'automaster'=>1,'companionslevelup'=>1,'enablecompanions'=>true,
            'referminlevel'=>4,'refereraward'=>25,'displaymasternews'=>1,'autofight'=>0,'autofightfull'=>0,'maxattacks'=>4] as $key=>$default) $settings[$key]=(string)getsetting($key,$default);
        $prefs=db_query('SELECT modulename,setting,value FROM '.db_prefix('module_userprefs').' WHERE userid=? ORDER BY modulename,setting',true,[(int)$session['user']['acctid']]);
        return hash('sha256',json_encode(resurrection_forest_canonical([$state,$player,$buffs,$ordered,$settings,$prefs]),JSON_THROW_ON_ERROR));
    } finally { calculate_buff_fields(); }
}

/**
 * A form of a master's fight, in the battle screen's $group (Phase 5 task 10), made last, bound by $bound
 * (resurrection_combat_bound(), maintenance task 89). The challenges are resurrection_training_challenge()'s.
 *
 * @param callable(): ?string $bound
 */
function resurrection_training_form(string $op,string $label,callable $bound,string $rounds,string $group,bool $primary=false): void {
    $url='train.php?op='.$op; addnav('',$url);
    resurrection_battle_action($group,resurrection_combat_made($url,'training-'.$op,$bound,$rounds!==''?'<input type="hidden" name="rounds" value="'.$rounds.'">':'',
        '<button class="'.resurrection_button_class($primary).'"'.resurrection_battle_attributes($group,$op).'>'.htmlspecialchars(translate_inline($label),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</button>'));
}

/**
 * The form that begins a master's fight, as a part the page makes last (resurrection_made_last(), maintenance task 54), its two
 * functions: a challenge, or a truant's fight ($op). It is the POST it always was, with a token that fits the player as the
 * page saves them. $html makes it of its address, its fields and its button's attributes. A player who may not challenge by
 * then gets none.
 *
 * @param callable(string, string, string): string $html
 * @return array{0: callable(): void, 1: callable(): string}
 */
function resurrection_training_challenge(string $op,string $key,callable $html): array {
    $url='train.php?op='.$op;
    return [static function () use ($url,$key): void { addnav('',$url); resurrection_hold_key($key); }, static function () use ($op,$url,$key,$html): string {
        global $session;
        try {
            resurrection_forest_as_saved();
            if ($session['user']['seenmaster'] || $session['user']['badguy']!=='') return '';
            return $html($url,resurrection_action_fields('training-'.$op,resurrection_training_context()),resurrection_button_key($key).resurrection_button_once());
        }
        // The rest of the page stands without it.
        catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); return ''; }
        finally { restore_buff_fields(); }
    }];
}

/** What a master's page says, as HTML: translated, its names and numbers put in as values, its color codes closed in it. */
function resurrection_training_words(string $text,string ...$values): string {
    return resurrection_appoencode_closed($values===[] ? translate_inline($text) : sprintf_translate($text,...$values));
}

/** The experience the player still needs to challenge a master of their level: none once they are ready. */
function resurrection_training_needs(): int {
    global $session;
    return max(0,(int)ceil(exp_for_next_level($session['user']['level'],$session['user']['dragonkills'])-$session['user']['experience']));
}

/** Whether the player may challenge a master now, whatever their experience: no fight stored, none challenged today, no new day due. */
function resurrection_training_open(): bool {
    global $session;
    return $session['user']['badguy']==='' && !$session['user']['seenmaster'] && !is_new_day();
}

/** Whether the masters hunt the player down (village.php): with automaster on, experience for a level beyond the next one. */
function resurrection_training_truant(): bool {
    global $session;
    return getsetting('automaster',1) && $session['user']['experience']>exp_for_next_level($session['user']['level']+1,$session['user']['dragonkills']);
}

/**
 * A master's portrait, or the unknown one for a master a host added. The name stands beside it, so it has no words of its own.
 * @param array<string,mixed> $master
 */
function resurrection_training_portrait(array $master): string {
    $art=\Resurrection\Ui\Art::master($master['creatureid'],full_sanitize((string)$master['creaturename']));
    return $art===null ? '' : resurrection_template_part('masterportrait',['src'=>htmlspecialchars($art['src'],ENT_QUOTES,'UTF-8'),'width'=>(string)$art['width'],'height'=>(string)$art['height']]);
}

/**
 * The yard (maintenance task 54): the player's master, how far off the challenge is, in words and as a bar, the challenge, and
 * under them the story with the master's answer in it, which 1.1.2 gave to a question of its own. A level with several
 * masters, a host's, shows its first; the challenge picks one of them.
 *
 * @param array<string,mixed> $master
 */
function resurrection_training_yard(array $master): void {
    global $session;
    $name=$master['creaturename'].'`0'; $needs=resurrection_training_needs();
    $required=exp_for_next_level($session['user']['level'],$session['user']['dragonkills']);
    rawoutput(resurrection_template_part('master',['portrait'=>resurrection_training_portrait($master),
        'name'=>resurrection_training_words('%s, Your Master',$name),
        'line'=>resurrection_training_words('Level %s, `i%s`i',(string)(int)$master['creaturelevel'],$master['creatureweapon'].'`0'),
        'need'=>$needs>0 ? resurrection_training_words("`b%s`b more experience before you're ready to challenge %s.",number_format($needs),$name)
            : resurrection_training_words("You're ready to challenge %s.",$name),
        'percent'=>resurrection_charpanel_percent((float)$session['user']['experience'],(float)$required)]));
    if (!$session['user']['seenmaster']) {
        [$text,$note]=[resurrection_plain_text(translate_inline($needs>0 ? 'Challenge Now Anyway' : 'Challenge Master')),
            resurrection_plain_text(translate_inline(getsetting('multimaster',1)==1 ? 'One challenge a day, unless you win.' : 'One challenge a day.'))];
        rawoutput(resurrection_made_last(...resurrection_training_challenge('challenge','M',static fn (string $url,string $fields,string $attributes): string =>
            resurrection_template_part('challenge',['action'=>$url,'fields'=>$fields,'class'=>resurrection_button_class($needs===0),'attributes'=>$attributes,'text'=>$text,'note'=>$note]))));
    } else output("You think that, perhaps, you've seen enough of your master for today, the lessons you learned earlier prevent you from so willingly subjecting yourself to that sort of humiliation again.`n`n");
    output("The sound of conflict surrounds you. The clang of weapons in grisly battle inspires your warrior heart. ");
    output("`n`n`^%s`0 stands ready to evaluate you.",$master['creaturename']);
    output("You approach `^%s`0 timidly and inquire as to your standing in the class.",$master['creaturename']);
    if ($needs===0) output("`n`n`^%s`0 says, \"Gee, your muscles are getting bigger than mine...\"",$master['creaturename']);
    else output("`n`n`^%s`0 states that you will need `%%s`0 more experience before you are ready to challenge him in battle.",$master['creaturename'],$required-$session['user']['experience']);
    villagenav();
}

/**
 * A truant's page (maintenance task 54): village.php sends here the player the masters hunt down. 1.1.2's words (its train.php,
 * 143 to 147), and one way on, the fight. The healing, the hook and the news are its POST's, so the line about the potion
 * only says what that press will do.
 *
 * @param array<string,mixed> $master
 */
function resurrection_training_truant_page(array $master): void {
    global $session;
    $name=$master['creaturename'];
    $said=[implode(' ',[resurrection_training_words("`^%s`0 has heard of your prowess as a warrior, and heard of rumors that you think you are so much more powerful than he that you don't even need to fight him to prove anything.",$name),
        resurrection_training_words("His ego is understandably bruised, and so he has come to find you."),
        resurrection_training_words("`^%s`0 demands an immediate battle from you, and your own pride prevents you from refusing the demand.",$name)])];
    if ($session['user']['hitpoints']<$session['user']['maxhitpoints']) $said[]=resurrection_training_words("Being a fair person, your master gives you a healing potion before the fight begins.");
    foreach ($said as $words) rawoutput(resurrection_template_part('daystory',['words'=>$words]));
    $words=resurrection_next_words(translate_inline('Fight Your Master'));
    resurrection_battle_next(resurrection_next_links([],resurrection_training_challenge('autochallenge','F',
        static fn (string $url,string $fields): string => resurrection_next_form($url,$fields,$words,'F',true))));
}

/** The yard at level 15, where no master is left (maintenance task 54): all 1.1.2 said (its train.php, 265 to 270), and the way back. */
function resurrection_training_memories(): never {
    rawoutput(resurrection_template_part('daystory',['words'=>implode(' ',array_map('resurrection_training_words',[
        "You stroll into the battle grounds.","Younger warriors huddle together and point as you pass by.","You know this place well.",
        "Bluspring hails you, and you grasp her hand firmly.","There is nothing left for you here but memories.",
        "You remain a moment longer, and look at the warriors in training before you turn to return to the village."]))]));
    resurrection_battle_next(resurrection_next_way());
    villagenav();
    page_footer(); exit;
}

/**
 * What follows a master's fight, once it is saved, or a challenge made too early (maintenance task 54; until then links to the
 * yard and the village, twice). The way on is the forest, with the fights left today, or the village when none is left or
 * there is no forest here; a player ready for the next master, who may challenge him today, may do that first. After a win
 * the new master is shown. $ended is what the transaction returned: 'won', 'lost' or 'early'.
 */
function resurrection_training_after(string $ended): void {
    global $session;
    if ($ended==='won') {
        // The account's own numbers: what a buff lent them is off again here.
        resurrection_outcome_end([['hitpoints',number_format((int)$session['user']['maxhitpoints']),translate_inline('most hit points')],
            ['attack','+1',translate_inline('attack')],['defense','+1',translate_inline('defense')]],false);
    } elseif ($ended==='lost') resurrection_outcome_end([],true);
    // What the hooks here print comes after the battle screen.
    resurrection_battle_close();
    $again=null;
    if ($ended==='won' && $session['user']['level']<15 && resurrection_training_needs()===0 && resurrection_training_open()) {
        $words=resurrection_next_words(translate_inline('Challenge Master'));
        $again=resurrection_training_challenge('challenge','M',static fn (string $url,string $fields): string => resurrection_next_form($url,$fields,$words,'M',true));
    }
    $turns=(int)$session['user']['turns'];
    if ($turns>0 && resurrection_forest_here() && !is_blocked('forest.php')) {
        tlschema('forest'); $note=sprintf_translate(resurrection_forest_fights_left($turns),number_format($turns)); tlschema();
        resurrection_battle_next(resurrection_next_links([['forest.php','F',translate_inline('Go to the Forest'),$note]],$again));
    } else resurrection_battle_next(resurrection_next_way($again===null ? '' : resurrection_made_last(...$again)));
    if ($ended==='won' && $session['user']['level']<15) resurrection_battle_next(resurrection_training_new_master());
    villagenav();
}

/** The master of the level just reached, or nothing when the masters cannot be read: the win stands without them. */
function resurrection_training_new_master(): string {
    try { $masters=resurrection_training_masters(); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); return ''; }
    if ($masters===[]) return '';
    $master=$masters[0]; $needs=resurrection_training_needs();
    return resurrection_template_part('newmaster',['portrait'=>resurrection_training_portrait($master),
        'name'=>resurrection_training_words('Your new master is %s.',$master['creaturename'].'`0'),
        'text'=>resurrection_training_words('Level %s, %s.',(string)(int)$master['creaturelevel'],$master['creatureweapon'].'`0').' '.
            ($needs>0 ? resurrection_training_words("%s more experience and you're ready.",number_format($needs)) : resurrection_training_words("You're ready now."))]);
}

/**
 * GET never heals, starts a fight, spends a daily challenge or settles advancement: train.php?op=question and
 * train.php?op=challenge, where 1.1.2's links led, are the yard (maintenance task 54), and train.php?op=autochallenge is a
 * truant's page for a truant and the yard for anyone else.
 */
function resurrection_training(): never {
    global $session,$companions;
    resurrection_fight_form_again();
    $ended='';
    try {
        $op=\Resurrection\Http\Input::choice($_GET,'op',['','question','challenge','autochallenge','fight','run'],'');
        $get=($_SERVER['REQUEST_METHOD'] ?? '')==='GET';
        // Every page of the yard a GET shows begins a due new day first, before the training state is checked, as 1.1.2's
        // train.php called checkday() and as task 23 ordered the forest's search: nothing is spent, and the new day's
        // Continue returns here (Phase 6 task 26, R12: the yard kept as the return page showed the Challenge form on the
        // old game day, and pressing it gave a bare 409). Unfinished onboarding is not a rollover; its yard is shown as
        // before, and its Challenge is refused below.
        // The page leaves checkday()'s mark whatever it shows (a fight's round too), so that a replay after the rollover
        // (badnav.php, as a sign-in does) begins the new day first, and its Continue comes back here.
        if ($get) resurrection_checkday_on_rollover();
        else output_notl('<!--CheckNewDay()-->',true);
        // A Challenge posted after the rollover (from a page loaded before it) is refused before its action is spent,
        // with one way out: the yard, whose GET begins the new day and whose Continue comes back to it. seenmaster is
        // not set.
        if (!$get && in_array($op,['challenge','autochallenge'],true) && resurrection_day_rolled_over()) {
            resurrection_require_post();
            resurrection_training_refuse(409,'Training unavailable. Nothing was changed.');
        }
        page_header("Bluspring's Warrior Training");
        if ($get && $session['user']['level']>=15 && $session['user']['badguy']==='') resurrection_training_memories();
        $context=resurrection_training_context();
        restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields();
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') {
            if (!in_array($op,['challenge','autochallenge','fight','run'],true)) throw new InvalidArgumentException();
            resurrection_consume_action('training-'.$op,$context,true);
            $rounds=\Resurrection\Http\Input::choice($_POST,'rounds',['','five','ten','full'],'');
            if ($rounds!=='' && (!in_array($op,['fight','run'],true) || !getsetting('autofight',0) ||
                ($rounds==='full' && !getsetting('autofightfull',0)))) throw new InvalidArgumentException();
            $GLOBALS['mail_notifications']=[];
            try {
                $ended=resurrection_player_mutation(function () use ($op,$context,$rounds): string {
                    global $session,$companions,$badguy;
                    if (resurrection_training_context()!==$context) throw new DomainException('Stale training.');
                    restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields();
                    try {
                        if (in_array($op,['challenge','autochallenge'],true)) {
                            if ($state['combat']!==[] || !resurrection_training_open()) throw new DomainException('Challenge unavailable.');
                            if ($op==='autochallenge' && !resurrection_training_truant()) throw new DomainException('Not truant.');
                            $master=$state['masters'][e_rand(0,count($state['masters'])-1)];
                            if ($op==='autochallenge') {
                                if ($session['user']['hitpoints']<$session['user']['maxhitpoints']) $session['user']['hitpoints']=$session['user']['maxhitpoints'];
                                modulehook('master-autochallenge');
                                if (getsetting('displaymasternews',1)) addnews('`3%s`3 was hunted down by their master, `^%s`3, for being truant.',$session['user']['name'],$master['creaturename']);
                            }
                            $session['user']['seenmaster']=1;
                            debuglog('Challenged master, setting seenmaster to 1');
                            if ($session['user']['experience']<exp_for_next_level($session['user']['level'],$session['user']['dragonkills'])) {
				// No fight, so a box of its own (maintenance task 54), the lines as they were.
				resurrection_outcome_begin();
				resurrection_outcome_heading(translate_inline("You Are Disarmed"));
				output("You ready your %s and %s and approach `^%s`0.`n`n",$session['user']['weapon'],$session['user']['armor'],$master['creaturename']);
				output("A small crowd of onlookers has gathered, and you briefly notice the smiles on their faces, but you feel confident. ");
				output("You bow before `^%s`0, and execute a perfect spin-attack, only to realize that you are holding NOTHING!", $master['creaturename']);
				output("`^%s`0 stands before you holding your weapon.",$master['creaturename']);
				output("Meekly you retrieve your %s, and slink out of the training grounds to the sound of boisterous guffaws.",$session['user']['weapon']);
				resurrection_outcome_end([],true);
                                return 'early';
                            }
                            restore_buff_fields(); $budget=\Resurrection\Game\TrainingCombatState::budget($session['user']); calculate_buff_fields();
                            $attack=min(e_rand(0,$budget),round($budget*.25));
                            $defense=min(e_rand(0,$budget-$attack),round($budget*.25));
                            $master['creatureattack']+=$attack; $master['creaturedefense']+=$defense;
                            $master['creaturehealth']+=($budget-$attack-$defense)*5;
                            $master['trainingmaxhp']=$master['creaturehealth']; $master['playerstarthp']=$session['user']['hitpoints'];
                            $master['dead']=false; $master['istarget']=true; $master['diddamage']=0;
                            $session['user']['badguy']=serialize(['enemies'=>[$master],'options'=>['type'=>'train',
                                'traininglevel'=>(int)$session['user']['level'],'encounter'=>bin2hex(random_bytes(16))]]);
                        } elseif ($state['combat']===[]) throw new DomainException('No master combat.');
                        // The round continues the fight as read: a 1.1.2 fight is upgraded once here (the same bytes otherwise).
                        else $session['user']['badguy']=serialize($state['combat']);
                        $_GET=['op'=>in_array($op,['challenge','autochallenge'],true)?'challenge':'fight','auto'=>$rounds];
                        if ($op==='run') output('Your pride prevents you from running from this conflict!');
                        suspend_buffs('allowintrain',"`&Your pride prevents you from using extra abilities during the fight!`0`n"); suspend_companions('allowintrain');
                        $victory=false; $defeat=false;
                        require __DIR__ . '/../battle.php';
                        /** @var bool $victory */
                        /** @var bool $defeat */
                        require __DIR__ . '/training_outcomes.php';
                        if ($victory || $defeat) {
                            unsuspend_buffs('allowintrain',"`&You now feel free to make use of your buffs again!`0`n"); unsuspend_companions('allowintrain');
                            $session['user']['badguy']='';
                            return $victory ? 'won' : 'lost';
                        }
                        restore_buff_fields(); resurrection_training_state(); calculate_buff_fields();
                        return '';
                    } finally { restore_buff_fields(); }
                });
                $notifications=$GLOBALS['mail_notifications'];
            } finally { unset($GLOBALS['mail_notifications']); }
            foreach ($notifications as $notification) {
                try { resurrection_systemmail_notification(...$notification); } catch (Throwable) { /* Committed game state is authoritative. */ }
            }
            if ($ended==='') { restore_buff_fields(); $state=resurrection_training_state(); calculate_buff_fields(); }
        }
        if ($ended==='') {
            if ($state['combat']!==[]) {
                $GLOBALS['enemycounter']=1; $GLOBALS['options']=$state['combat']['options']; show_enemies($state['combat']['enemies']);
                $bound=resurrection_combat_bound('resurrection_training_context');
                resurrection_training_form('fight','Fight',$bound,'','main',true);
                if (getsetting('autofight',0)) {
                    foreach (['five'=>'For 5 Rounds','ten'=>'For 10 Rounds'] as $rounds=>$label) resurrection_training_form('fight',$label,$bound,$rounds,'auto');
                    if (getsetting('autofightfull',0)) resurrection_training_form('fight','Until End',$bound,'full','auto');
                }
            } elseif ($op==='autochallenge' && resurrection_training_open() && resurrection_training_truant()) resurrection_training_truant_page($state['masters'][0]);
            else resurrection_training_yard($state['masters'][0]);
            page_footer(); exit;
        }
    } catch (InvalidArgumentException) { resurrection_training_refuse(400,'Invalid training action.'); }
    catch (DomainException) { resurrection_training_refuse(409,'Training unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_training_refuse(500,'Training action was not completed. Nothing was changed.'); }
    // Outside the refusals: what the fight did is saved, whatever a hook does now.
    resurrection_training_after($ended);
    page_footer(); exit;
}

/** Whether a master fight is stored that this route continues (maintenance task 52, resurrection_fight_way()). */
function resurrection_training_fight_stored(): bool {
    restore_buff_fields();
    try { return resurrection_training_state()['combat']!==[]; }
    catch (Throwable) { return false; }
    finally { calculate_buff_fields(); }
}

/**
 * The way out of a refused training page (Phase 6 task 26, R12): the yard while the game day has rolled over (its GET
 * begins the new day, whose Continue comes back to it); else back to the master fight while one is stored and valid;
 * else the yard while training works for the player; else null, the village (the Shades for the dead) of
 * resurrection_refuse_page().
 *
 * @return array{0: string, 1: string}|null
 */
function resurrection_training_way(): ?array {
    global $session;
    if (empty($session['loggedin'])) return null;
    if (resurrection_day_rolled_over()) return ['Begin the new day','train.php'];
    try {
        restore_buff_fields();
        try { $state=resurrection_training_state(); }
        finally { calculate_buff_fields(); }
    } catch (Throwable) { return null; }
    return $state['combat']!==[] ? ['Return to the fight','train.php?op=fight'] : ['Return to the training yard','train.php'];
}

/** A training refusal in the game's frame (Phase 6 task 26, R12): the same status and message, with the way out. */
function resurrection_training_refuse(int $status, string $plain): never {
    resurrection_refuse_page($status,$plain,"Bluspring's Warrior Training",$plain,resurrection_training_way());
}
