<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_combat.php';
require_once __DIR__ . '/dragon_outcomes.php';
require_once __DIR__ . '/dragon_view.php';

/** @param array{module:string,skill:int,uses:int}|null $specialty */
function resurrection_dragon_context(?array $specialty = null): string {
    global $session;
    $combat = resurrection_combat_context($specialty ?? ['module'=>'','skill'=>0,'uses'=>0]);
    $state = [];
    // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
    // Read as text, as resurrection_combat_context() reads its own (maintenance task 63): a page that has just written a
    // number (the forest's, with the cave; a fight's round) binds the same form as the next request, which reads it stored.
    foreach (['dragonkills','dragonpoints','slaydragon','gold','gems','experience','charm','age','race','specialmisc','superuser'] as $key) {
        $value = $session['user'][$key];
        $state[$key] = is_array($value) ? $value : (string)$value;
    }
    return hash('sha256', json_encode([$combat,$state], JSON_THROW_ON_ERROR));
}

/**
 * Whether the player may do this of hers. She is met, fought and begun again at level 15; her last page, where the kill is recorded
 * (prologue1), asks no level, since she is dead already (maintenance task 91).
 */
function resurrection_dragon_authority(string $op): void {
    global $session, $companions;
    if (empty($session['loggedin']) ||
        ($op !== 'prologue1' && $session['user']['level'] < 15) || $session['user']['specialinc'] !== '') throw new DomainException();
    // The companions the Dragon rounds read, as every other combat route checks them.
    \Resurrection\Game\CompanionState::collection($companions);
    if (in_array($op,['restart','godmode'],true) && !($session['user']['superuser'] & SU_DEVELOPER)) throw new DomainException();
    if ($op === 'prologue1') {
        \Resurrection\Game\DragonCombatState::victory($session['user']['badguy'], (int)$session['user']['dragonkills']);
    } elseif ($op === 'begin') {
        if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 || $session['user']['badguy'] !== '') throw new DomainException();
    } else {
        if (empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0) throw new DomainException();
        \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    }
}

/**
 * A Dragon form, made last and bound to the player as this page saves them (lib/dragon_view.php); a fight's action joins the
 * battle screen's $group (Phase 5 task 10), the same form either way.
 */
function resurrection_dragon_form(string $op, string $label, string $rounds = '', string $group = '', bool $primary = false): void {
    $url = 'dragon.php?op='.$op;
    addnav('', $url);
    $form = resurrection_dragon_made($url, 'dragon-'.$op, 'resurrection_dragon_saved_context', $rounds === '' ? '' : '<input type="hidden" name="auto" value="'.$rounds.'">',
        '<button class="'.resurrection_button_class($primary).'"'.resurrection_battle_attributes($group,$rounds === '' ? $op : $rounds).'>'.htmlspecialchars(translate_inline($label), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</button>');
    if ($group === '') rawoutput($form); else resurrection_battle_action($group, $form);
}

/**
 * What follows a round or a page that shows the stored fight: her fall and its one way on, your loss and its two, or the
 * fight's forms. Whether the fight goes on.
 */
function resurrection_dragon_forms(): bool {
    global $session;
    try {
        resurrection_dragon_authority('prologue1');
        // The Dragon is slain: the way on stands under the answer, and what a hook prints after it follows the screen.
        resurrection_battle_next(resurrection_dragon_closer());
        resurrection_battle_close();
        return false;
    } catch (DomainException) { /* Live combat is a different validated state. */ }
    if (empty($session['user']['alive'])) {
        resurrection_battle_next(resurrection_next_links([
            ['shades.php', 'L', translate_inline('Go to the Land of the Shades'), translate_inline('Earn favor while you wait')],
            ['news.php', 'D', translate_inline('Daily News'), ''],
        ]));
        resurrection_battle_close();
        return false;
    }
    resurrection_dragon_authority('fight');
    resurrection_dragon_form('fight','Fight','','main',true);
    foreach (resurrection_battle_automatic(false) as $rounds=>$label) resurrection_dragon_form('fight',$label,$rounds,'auto');
    resurrection_combat_forms('dragon');
    if ($session['user']['superuser'] & SU_DEVELOPER) {
        resurrection_dragon_form('godmode','GOD MODE','','other');
        resurrection_dragon_form('restart','Restart encounter','','other');
    }
    return true;
}

/** Round, terminal message/news and durable outcome are one player transaction. */
function resurrection_dragon_round(string $op, string $level, string $auto): void {
    global $session, $badguy, $newenemies;
    if (in_array($op,['begin','restart'],true)) resurrection_dragon_create();
    $state = \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    $state['options']['dragonEncounter'] ??= bin2hex(random_bytes(16));
    $encounter = $state['options']['dragonEncounter'];
    $session['user']['badguy'] = serialize($state);
    $_GET = ['op'=>in_array($op,['begin','restart'],true) ? '' : 'fight'];
    if ($op === 'specialty') $_GET += ['skill'=>$session['user']['specialty'],'l'=>$level];
    if ($op === 'godmode') $_GET['skill'] = 'godmode';
    if ($auto !== '') $_GET['auto'] = $auto;
    $GLOBALS['module_prefs'] = [];
    $victory = false; $defeat = false;
    require __DIR__ . '/../battle.php';
    /** @var bool $victory */
    /** @var bool $defeat */
    if ($victory) {
        // Shield can kill both combatants. The historical Dragon prologue,
        // unlike Forest's mushroom recovery, restores health at completion.
        $session['user']['alive'] = $session['user']['hitpoints'] > 0;
        $flawless = $newenemies[0]['diddamage'] != 1;
        // Her fall is the answer, as a win in the forest is (maintenance task 63).
        resurrection_outcome_begin();
        resurrection_outcome_heading(resurrection_dragon_fall_headline());
        foreach (resurrection_dragon_fall_lines() as $line) output_notl('%s`n', $line);
        resurrection_outcome_end([], false);
        addnews('`&%s has slain the hideous creature known as `@The Green Dragon`&.  All across the land, people rejoice!', $session['user']['name']);
        $session['user']['badguy'] = serialize(['dragonVictory'=>$flawless,'dragonkills'=>(int)$session['user']['dragonkills'],'dragonEncounter'=>$encounter]);
    } elseif ($defeat) {
        $foe = (string)($newenemies[0]['creaturename'] ?? translate_inline("`@The Green Dragon`0"));
        $taunt = select_taunt_array();
        if ($session['user']['sex']) {
            addnews('`%%s`5 has been slain when she encountered `@The Green Dragon`5!!!  Her bones now litter the cave entrance, just like the bones of those who came before.`n%s',$session['user']['name'],$taunt);
        } else {
            addnews('`%%s`5 has been slain when he encountered `@The Green Dragon`5!!!  His bones now litter the cave entrance, just like the bones of those who came before.`n%s',$session['user']['name'],$taunt);
        }
        debuglog("lost {$session['user']['gold']} gold when they were slain");
        $gold = (int)$session['user']['gold'];
        $session['user']['alive'] = false;
        $session['user']['gold'] = 0;
        $session['user']['hitpoints'] = 0;
        $session['user']['badguy'] = '';
        // Your loss is the answer, as a loss in the forest is (maintenance task 63): the gold lost as a number.
        resurrection_outcome_begin();
        resurrection_outcome_heading(sprintf_translate('You Have Been Slain by %s', $foe));
        output('`b`&You have been slain by `@The Green Dragon`&!!!`n');
        // The bold 1.1.2 opened and never closed ends with its line.
        output_notl('`b`0');
        resurrection_battle_say('`4All gold on hand has been lost!`n');
        resurrection_battle_say('You may begin fighting again tomorrow.');
        // The time the page's footer shows (resurrection_newday_text()).
        resurrection_battle_say("That's in %sh %sm.", ...resurrection_newday_left());
        resurrection_outcome_end($gold > 0 ? [['gold', "\u{2212}".number_format($gold), translate_inline('gold')]] : [], true);
    } else {
        // As the Forest, Training, Graveyard and PvP rounds: the state battle.php wrote must pass before it is committed.
        resurrection_dragon_authority('fight');
    }
    restore_buff_fields();
}

/**
 * The way out of a Dragon refusal (Phase 6 task 27, no dead ends): the slain Dragon's epilogue while it waits, the fight
 * while one is stored and valid, the cave's entrance while the player may begin, else null (the village; the Shades for
 * the dead). Each is a GET that only shows its page.
 * @return array{0: string, 1: string}|null
 */
function resurrection_dragon_way(): ?array {
    global $session;
    // dragon.php with no op shows the stored fight, else the cave's entrance.
    foreach ([['prologue1', 'Continue', 'dragon.php?op=prologue1'], ['fight', 'Return to the fight', 'dragon.php'],
        ['begin', 'Return to the cave', 'dragon.php']] as [$op, $label, $address]) {
        if ($op === 'fight' && ($session['user']['badguy'] ?? '') === '') continue;
        try { resurrection_dragon_authority($op); return [$label, $address]; }
        catch (Throwable) { /* not this state */ }
    }
    return null;
}

/**
 * Spend a Dragon form's one-use token, as resurrection_consume_action() does for a fight's form: the same checks in the same
 * order, the same page for a form sent twice, and the same 409, with the way back to where the form stood (maintenance task
 * 63: a press refused at the cave's inside led to the village).
 */
function resurrection_dragon_consume(string $op, string $context): void {
    resurrection_require_post();
    resurrection_fight_form_again();
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, 'dragon-'.$op, $context, $_POST['action_token'] ?? null);
    } catch (DomainException) {
        resurrection_refuse_action(409, 'Expired or repeated action.', resurrection_dragon_way());
    }
    resurrection_fight_form_used((string)$_POST['action_token']);
}

/** A Dragon refusal in the game's frame (Phase 6 task 27): the same status and message, with the way out. */
function resurrection_dragon_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'The Green Dragon!', $message, resurrection_dragon_way());
}

function resurrection_dragon_controller(): void {
    global $session;
    resurrection_fight_form_again();
    try {
        $op = \Resurrection\Http\Input::choice($_GET,'op',['','begin','fight','run','specialty','prologue1','godmode','restart'],'');
        if (array_diff(array_keys($_GET),['op','c','nointro']) !== [] ||
            (isset($_GET['nointro']) && !in_array($_GET['nointro'],['0','1'],true))) throw new InvalidArgumentException();
        if ($op === '') $op = $session['user']['badguy'] === '' ? 'begin' : 'fight';
        resurrection_dragon_authority($op);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            if ($op === 'begin') {
                if (empty($_GET['nointro'])) rawoutput(resurrection_dragon_inside());
                resurrection_dragon_form('begin','Confront the Green Dragon');
            } elseif ($op === 'prologue1') {
                resurrection_dragon_fall_page();
            } else {
                if ($op === 'specialty') resurrection_combat_specialty(false,'dragon');
                // The stored fight's fighters (maintenance task 52: until then its page showed the player's card alone).
                require_once __DIR__ . '/extended-battle.php';
                $state = \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
                $GLOBALS['options'] = $state['options'];
                show_enemies($state['enemies']);
                if (resurrection_dragon_forms()) resurrection_dragon_after(false);
            }
            return;
        }
        $specialty = $op === 'specialty' ? resurrection_combat_specialty(false,'dragon') : null;
        $context = resurrection_dragon_context($specialty);
        resurrection_dragon_consume($op,$context);
        $allowed = ['csrf_token','action_token'];
        if ($op === 'specialty') $allowed[] = 'level';
        if ($op === 'fight') $allowed[] = 'auto';
        if (array_diff(array_keys($_POST),$allowed) !== []) throw new InvalidArgumentException();
        $level = $op === 'specialty' ? \Resurrection\Http\Input::choice($_POST,'level',['1','2','3','5'],'') : '';
        if ($op === 'specialty' && $level === '') throw new InvalidArgumentException();
        $auto = $op === 'fight' ? \Resurrection\Http\Input::choice($_POST,'auto',['','five','ten','full'],'') : '';
        if (!resurrection_battle_takes($auto, false)) throw new DomainException();
        $kill = [];
        resurrection_player_mutation(function () use ($op,$level,$auto,$context,&$kill) {
            global $session;
            resurrection_dragon_authority($op);
            $locked = $op === 'specialty' ? resurrection_combat_specialty(true,'dragon') : null;
            if (resurrection_dragon_context($locked) !== $context || ($locked !== null &&
                ($locked['skill'] < (int)$level || $locked['uses'] < (int)$level))) throw new DomainException();
            if ($op === 'prologue1') {
                $outcome = \Resurrection\Game\DragonCombatState::victory($session['user']['badguy'],(int)$session['user']['dragonkills']);
                $kill = resurrection_dragon_complete($outcome['dragonVictory']);
                restore_buff_fields();
            } else resurrection_dragon_round($op,$level,$auto);
        });
        if ($op === 'prologue1') resurrection_dragon_speech_page($kill);
        else {
            // The first page of a fight begun tells the cave's inside, under the round.
            $begun = in_array($op,['begin','restart'],true);
            if (resurrection_dragon_forms()) resurrection_dragon_after($begun);
            elseif ($begun) { resurrection_battle_close(); rawoutput(resurrection_dragon_inside()); }
        }
    } catch (InvalidArgumentException) { resurrection_dragon_refuse(400, 'Invalid Dragon action.'); }
    catch (DomainException) { resurrection_dragon_refuse(409, 'Dragon state changed or is unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_dragon_refuse(500, 'Dragon action was not completed. Nothing was changed.'); }
}
