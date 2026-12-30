<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/specialty_onboarding.php';
require_once __DIR__ . '/battle_view.php';
require_once __DIR__ . '/../src/Game/ForestCombatState.php';
require_once __DIR__ . '/../src/Game/DragonCombatState.php';
require_once __DIR__ . '/../src/Game/TransmutationState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';

/** @return array{module:string,skill:int,uses:int} */
function resurrection_combat_specialty(bool $lock = false, string $type = 'forest'): array {
    global $session, $companions;
    if (empty($session['loggedin']) || empty($session['user']['alive']) || $session['user']['hitpoints'] <= 0 ||
        $session['user']['specialinc'] !== '') throw new DomainException('Specialty unavailable.');
    // The companions this round reads, as every other combat route checks them.
    \Resurrection\Game\CompanionState::collection($companions);
    // The same contract as the route that owns the value: a Forest fight is one Forest value whichever action reads it,
    // and the Cities road's ("travel", maintenance task 28) is held to the same schema with its own type.
    if ($type === 'dragon') \Resurrection\Game\DragonCombatState::read($session['user']['badguy']);
    else \Resurrection\Game\ForestCombatState::read($session['user']['badguy'], $type === 'travel' ? 'travel' : 'forest');
    $choices = resurrection_specialty_choices($lock);
    $selected = $session['user']['specialty'];
    if (!isset($choices[$selected])) throw new DomainException('Specialty unavailable.');
    $module = $choices[$selected];
    // A registered, unconditional bundled handler is part of combat authority.
    // Otherwise modulehook can silently skip it while battle still advances.
    $hooks = db_query('SELECT `function`,whenactive FROM ' . db_prefix('module_hooks') .
        ' WHERE modulename=? AND location=?' . ($lock ? ' FOR UPDATE' : ''), true, [$module,'apply-specialties']);
    if (count($hooks) !== 1 || $hooks[0]['function'] !== $module . '_dohook' ||
        $hooks[0]['whenactive'] !== '' || !is_callable($module . '_dohook')) {
        throw new DomainException('Specialty handler unavailable.');
    }
    $prefs = resurrection_specialty_preferences([$selected=>$module],$lock)[$module];
    return ['module'=>$module,'skill'=>$prefs['skill'],'uses'=>$prefs['uses']];
}

/** @param array{module:string,skill:int,uses:int} $specialty */
function resurrection_combat_context(array $specialty): string {
    global $session;
    restore_buff_fields();
    // Match common.php hydration, including runtime-flag order, before signing.
    // A battle appends flags in execution order; the potion schema canonicalizes them.
    if (array_key_exists('transmute', $session['bufflist'])) {
        $session['bufflist']['transmute'] = \Resurrection\Game\TransmutationState::read($session['bufflist']['transmute']);
    }
    $session['user']['bufflist'] = \Resurrection\Game\BuffState::encode($session['bufflist'], $session['user']);
    $state = [];
    foreach (['acctid','specialty','badguy','companions','bufflist','hitpoints','maxhitpoints','attack','defense','level','alive','lasthit','specialinc','location'] as $key) $state[$key]=(string)$session['user'][$key];
    $context = hash('sha256',json_encode([$state,$specialty,(bool)getsetting('enablecompanions',true)], JSON_THROW_ON_ERROR));
    calculate_buff_fields();
    return $context;
}

/**
 * The player as the page saves them and the next request reads them (resurrection_forest_as_saved()), with the companions
 * stored as the save stores them: a fight's context reads that column. Each number is the text the next request gets from its
 * column, whatever type this page gave it (charstats() rounds three of them): a fight 1.1.2 stored takes one from here (TrainingCombatState).
 */
function resurrection_combat_as_saved(): void {
    global $session, $companions;
    require_once __DIR__ . '/forest_combat.php';
    resurrection_forest_as_saved();
    foreach (RESURRECTION_FOREST_NUMBERS as $number) $session['user'][$number] = (string)$session['user'][$number];
    $session['user']['companions'] = \Resurrection\Game\CompanionState::encode($companions);
}

/**
 * What a fight's forms are bound to: $context of the player as the page saves them (resurrection_combat_as_saved()), worked out
 * once for them all, when the first of them is made. Null when it cannot be, which the error log explains.
 *
 * @param callable(): string $context
 * @return callable(): ?string
 */
function resurrection_combat_bound(callable $context): callable {
    $bound = false;
    return static function () use ($context, &$bound): ?string {
        if ($bound !== false) return $bound;
        try {
            resurrection_combat_as_saved();
            return $bound = $context();
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
            return $bound = null;
        } finally { restore_buff_fields(); }
    };
}

/**
 * A form of a fight, made last (resurrection_made_last()), so that its first press works whatever else the page changed. One that
 * cannot be bound leaves the rest of the page standing.
 *
 * @param callable(): ?string $bound resurrection_combat_bound()'s
 * @param string $fields its own hidden fields, and $button its <button>, both HTML
 */
function resurrection_combat_made(string $url, string $scope, callable $bound, string $fields, string $button, string $class = ''): string {
    return resurrection_made_last(static function (): void {}, static function () use ($url, $scope, $bound, $fields, $button, $class): string {
        $context = $bound();
        if ($context === null) return '';
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' . ($class === '' ? '' : ' class="' . $class . '"') . '>'
            . resurrection_action_fields($scope, $context) . $fields . $button . '</form>';
    });
}

/**
 * The special abilities' forms for a fight of $type (maintenance task 52: the name over what it costs, and the keys 1 to 4
 * in the order they stand): each posts to $url, by default the route's own page
 * (`$type.php?op=specialty`); a module's route names its own (the Cities road's, maintenance task 28), and its POST
 * uses the scope `$type-specialty`. They are made last, bound to the player as the page saves them (maintenance task 63),
 * so that the first press works when a module changed the player as the page ended.
 */
function resurrection_combat_forms(string $type = 'forest', ?string $url = null): void {
    global $session;
    try { $specialty = resurrection_combat_specialty(false, $type); }
    catch (DomainException) { return; }
    $labels = [
        'DA'=>[1=>'Skeleton Crew',2=>'Voodoo',3=>'Curse Spirit',5=>'Wither Soul'],
        'MP'=>[1=>'Regeneration',2=>'Earth Fist',3=>'Siphon Life',5=>'Lightning Aura'],
        'TS'=>[1=>'Insult',2=>'Poison Blade',3=>'Hidden Attack',5=>'Backstab'],
    ];
    $url ??= $type . '.php?op=specialty'; addnav('',$url);
    // The battle screen's Special Abilities group says how many uses are left (Phase 5 task 10): "1 use left", else
    // "N uses left", each its own string to translate (Phase 6 task 32, F3).
    tlschema('battle');
    resurrection_battle_note('special', (int)$specialty['uses'] === 1 ? translate_inline('1 use left') : sprintf_translate('%s uses left', $specialty['uses']));
    tlschema();
    // The committed-form state, after battle has serialized buffs and companions and the page's hooks have run.
    $bound = resurrection_combat_bound(static function () use ($type): string {
        $locked = resurrection_combat_specialty(false, $type);
        return $type === 'dragon' ? resurrection_dragon_context($locked) : resurrection_combat_context($locked);
    });
    $key = 0;
    foreach ($labels[$session['user']['specialty']] as $level=>$label) {
        if ($specialty['skill'] < $level || $specialty['uses'] < $level) continue;
        resurrection_battle_action('special', resurrection_combat_made($url, $type.'-specialty', $bound, '<input type="hidden" name="level" value="'.$level.'">',
            '<button class="'.resurrection_button_class().'"'.resurrection_button_key((string)++$key).'>'.resurrection_battle_ability((string)translate_inline($label), $level).'</button>'));
    }
}

/**
 * Forest owns the round AND its outcome; do not nest this inside PvP's transaction. Only the POST runs here: the GET of
 * forest.php?op=specialty is the forest's own page (forest.php, Phase 6 task 26, R13).
 */
function resurrection_forest_specialty(): never {
    global $session;
    resurrection_fight_form_again();
    // The round's page is the forest fight, as the ordinary Fight round shows it (Phase 6 task 26, R13; 1.1.2 ran an
    // ability inside the fight, forest.php?op=fight&skill=..&l=..).
    page_header('The Forest');
    try {
        $specialty = resurrection_combat_specialty();
        $context = resurrection_combat_context($specialty);
        resurrection_consume_action('forest-specialty',$context,true);
        if (array_diff(array_keys($_POST),['csrf_token','action_token','level']) !== [] ||
            array_diff(array_keys($_GET),['op','c']) !== []) throw new InvalidArgumentException();
        $level = \Resurrection\Http\Input::choice($_POST,'level',['1','2','3','5'],'');
        if ($level === '') throw new InvalidArgumentException();
        $ended = resurrection_player_mutation(function () use ($context,$level): string {
            global $session, $options, $newenemies;
            $locked = resurrection_combat_specialty(true);
            if (resurrection_combat_context($locked) !== $context || $locked['skill'] < (int)$level || $locked['uses'] < (int)$level) throw new DomainException();
            // Legacy handlers receive only server-selected identity and typed level.
            $_GET = ['op'=>'fight','skill'=>$session['user']['specialty'],'l'=>$level];
            $GLOBALS['module_prefs'] = [];
            $victory = false; $defeat = false;
            require __DIR__ . '/../battle.php';
            // battle.php assigns these include-scope result flags.
            /** @var bool $victory */
            /** @var bool $defeat */
            require_once __DIR__ . '/forestoutcomes.php';
            $ended = '';
            if ($victory) {
                forestvictory($newenemies,$options['denyflawless'] ?? false);
                $session['user']['badguy']='';
                $ended = 'won';
            } elseif ($defeat) {
                forestdefeat($newenemies,'in the forest',false);
                $session['user']['badguy']='';
                $ended = 'lost';
            } else {
                // As the ordinary Forest round, with its helper: the state battle.php wrote must pass before it is committed.
                require_once __DIR__ . '/forest_combat.php';
                resurrection_forest_state();
            }
            restore_buff_fields();
            return $ended;
        });
        // While the fight goes on: the enemies (battle.php), the Fight and Run forms, the abilities with uses left and the
        // autofight forms where the settings allow them; after a win or a loss, what follows one from Fight. Never a
        // Continue to a page with nothing to press (Phase 6 task 26, R13).
        require_once __DIR__ . '/forest_combat.php';
        $over = resurrection_forest_round_navs();
    } catch (InvalidArgumentException) { resurrection_forest_specialty_refuse(400,'Invalid specialty action.'); }
    catch (DomainException) { resurrection_forest_specialty_refuse(409,'Specialty combat is unavailable. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_forest_specialty_refuse(500,'Specialty combat was not completed. Nothing was changed.'); }
    if (!$over) resurrection_forest_after($ended);
    page_footer(); exit;
}

/**
 * A refused Forest specialty round in the game's frame (Phase 6 task 24, R11: forest.php?op=specialty is a kept page,
 * badnav.php's and the new day's Continue): the same status and message, with the forest's way out (lib/forest_combat.php).
 */
function resurrection_forest_specialty_refuse(int $status, string $plain): never {
    require_once __DIR__ . '/forest_combat.php';
    resurrection_forest_refuse($status,$plain);
}
