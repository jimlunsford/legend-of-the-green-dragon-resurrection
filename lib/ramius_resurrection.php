<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__.'/dragon_points.php';
require_once __DIR__.'/newday_daily.php';
require_once __DIR__.'/../src/Game/GraveyardCombatState.php';
require_once __DIR__.'/../src/Game/RamiusState.php';
use Resurrection\Game\NewDayState;
use Resurrection\Game\RamiusState;

/**
 * A refusal of Ramius's question or resurrection in the game's frame (Phase 6 task 27, no dead ends): the same status
 * and message, with one way out: the graveyard for the dead (its GET only shows it), else the village. A refused press
 * ($pressed) leads back to the mausoleum, where it was pressed (maintenance task 62).
 */
function resurrection_ramius_refuse(int $status, string $message, bool $pressed = false): never {
    global $session;
    $way = null;
    if (!empty($session['loggedin']) && empty($session['user']['alive'])) {
        $way = $pressed ? ['Return to the Mausoleum', 'graveyard.php?op=enter'] : ['Return to the graveyard', 'graveyard.php'];
    }
    resurrection_refuse_page($status, $message, 'The Graveyard', $message, $way);
}

/** Reject duplicate/nested/normalized query names before dispatch or prerequisite writes. */
function resurrection_ramius_query(string $route): void {
    try {
        $raw = (string)($_SERVER['QUERY_STRING'] ?? '');
        if ($raw !== '') \Resurrection\Game\DragonPointState::transport($raw, $_GET);
        if ($route === 'newday') {
            if (array_key_exists('resurrection', $_GET) &&
                ($_GET['resurrection'] !== 'true' || array_diff(array_keys($_GET), ['resurrection','continue','c']) !== [])) {
                throw new InvalidArgumentException('Invalid resurrection query.');
            }
        } elseif (array_diff(array_keys($_GET), ['op','c']) !== []) throw new InvalidArgumentException('Invalid favor query.');
    } catch (InvalidArgumentException $error) {
        resurrection_ramius_refuse(400, 'Invalid resurrection route.');
    }
}

/** @return array<string,mixed> */
function resurrection_ramius_sources(bool $lock = false): array {
    global $settings;
    $sources = resurrection_newday_sources($lock);
    $settings += ['resurrectionturns'=>-6, 'deathoverlord'=>'`$Ramius'];
    RamiusState::setting($settings['resurrectionturns']);
    if (!is_string($settings['deathoverlord']) || strlen($settings['deathoverlord']) > 4096) throw new DomainException('Invalid death overlord.');
    $sources['settings'] += ['resurrectionturns'=>$settings['resurrectionturns'], 'deathoverlord'=>$settings['deathoverlord']];
    // The historical ritual visited the Graveyard header before New Day. Its
    // shipped Drinks preference write now belongs to this same transaction.
    $headers = db_query('SELECT h.modulename,h.location,h.`function`,h.whenactive,h.priority FROM '.db_prefix('module_hooks').' h '.
        'INNER JOIN '.db_prefix('modules').' m ON m.modulename=h.modulename WHERE m.active=1 '.
        "AND h.location='header-graveyard' ORDER BY h.priority,h.modulename".($lock ? ' FOR UPDATE' : ''));
    $GLOBALS['modulehook_queries']['header-graveyard'] = $headers;
    $sources['graveyardHeader'] = $headers;
    return $sources;
}

function resurrection_ramius_validate(bool $favor = true): void {
    global $baseaccount, $session, $companions;
    resurrection_newday_validate();
    RamiusState::eligible($baseaccount, gmdate('Y-m-d', gametime()), $favor);
    RamiusState::eligible($session['user'], gmdate('Y-m-d', gametime()), $favor);
    \Resurrection\Game\CompanionState::read($baseaccount['companions']);
    \Resurrection\Game\CompanionState::collection($companions);
}

/** The mausoleum's button that brings you back: the POST it was, with $face in it and $label for a screen reader. */
function resurrection_ramius_form_html(string $context, string $face, string $label): string {
    return '<form method="POST" action="newday.php?resurrection=true">'.resurrection_action_fields('ramius-resurrection', $context).
        '<input type="hidden" name="resurrection" value="ramius"><button type="submit" class="'.resurrection_button_class().'"'.resurrection_button_once().
        ' aria-label="'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'.$face.'</button></form>';
}

/** The ritual's address by GET and its POST share presentation protection and one settlement authority. */
function resurrection_ramius(string $stage): never {
    global $session, $baseaccount, $playermount, $companions;
    define('RESURRECTION_NEWDAY_PRESENTATION', true);
    define('RESURRECTION_RAMIUS_PRESENTATION', true);
    require_once __DIR__.'/graveyard_view.php';
    $pressed = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    // The same form sent again gets the page its first press gave, before anything else.
    if ($pressed) resurrection_fight_form_again();
    try {
        $sources = resurrection_ramius_sources();
        try { resurrection_ramius_validate($stage !== 'question'); }
        catch (DomainException $error) {
            // Too little favor for a press: his words for it say why.
            if ($pressed && $stage !== 'question' && !empty($session['loggedin']) && empty($session['user']['alive']) && (int)$session['user']['deathpower'] < 100) {
                resurrection_ramius_why();
            }
            throw $error;
        }
        $context = resurrection_newday_context($sources);
        if ($pressed) {
            resurrection_dead_consume('ramius-resurrection', $context, ['Return to the Mausoleum', 'graveyard.php?op=enter'], 'The Graveyard');
            if ($stage !== 'resurrection' || basename($_SERVER['SCRIPT_NAME']) !== 'newday.php' ||
                strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') {
                throw new InvalidArgumentException('Invalid resurrection transport.');
            }
            \Resurrection\Game\DragonPointState::transport((string)file_get_contents('php://input'), $_POST);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','resurrection']) !== [] ||
                ($_POST['resurrection'] ?? null) !== 'ramius') throw new InvalidArgumentException('Invalid resurrection fields.');
            $day = [];
            require_once __DIR__.'/newday_page.php';
            resurrection_day_printed(function () use ($context, &$day): void {
                resurrection_player_mutation(function () use ($context, &$day): void {
                    global $session, $baseaccount, $playermount, $companions;
                    $sources = resurrection_ramius_sources(true);
                    resurrection_ramius_validate();
                    if (resurrection_newday_context($sources) !== $context) throw new DomainException('Resurrection state changed.');
                    $before = $session['user'];
                    $today = gmdate('Y-m-d', gametime());
                    $turnsperday = NewDayState::integer(getsetting('turns', 10));
                    $mininterest = NewDayState::rate(getsetting('mininterest', 1))/100 + 1;
                    $maxinterest = NewDayState::rate(getsetting('maxinterest', 10))/100 + 1;
                    tlschema('newday');
                    modulehook('header-graveyard');
                    modulehook('newday-intercept', []);
                    $day['before'] = resurrection_day_take();
                    require __DIR__.'/ramius_outcomes.php';
                    $day['story'] = resurrection_day_take();
                    restore_buff_fields();
                    resurrection_newday_validate();
                    \Resurrection\Game\BuffState::collection($session['bufflist'], $session['user']);
                    NewDayState::integer($session['user']['deathpower']);
                    if ($session['user']['deathpower'] !== (int)$before['deathpower'] - 100 ||
                        (int)$session['user']['resurrections'] !== (int)$before['resurrections'] + 1 ||
                        (int)$session['user']['age'] !== (int)$before['age'] + 1 ||
                        $session['user']['alive'] !== true || (int)$session['user']['hitpoints'] !== (int)$session['user']['maxhitpoints'] ||
                        $session['user']['spirits'] !== -6) throw new DomainException('Invalid resurrection outcome.');
                    foreach (['lastnewday','playerfights','soulpoints','gravefights'] as $key) {
                        if ($session['user'][$key] !== $before[$key]) throw new DomainException('Resurrection changed a daily-only field.');
                    }
                    if (gmdate('Y-m-d', gametime()) !== $today) throw new DomainException('Game day changed during resurrection.');
                    $day += resurrection_newday_numbers();
                });
            });
            resurrection_resurrected_page($day);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') resurrection_ramius_refuse(405, 'Use a resurrection form.');
        // The ritual's address for a dead player who has just been asked for a race, a specialty or Dragon Points: the
        // mausoleum's row, with its form (maintenance task 62; until then the ritual's page with one button).
        tlschema('graveyard');
        page_header('The Mausoleum');
        // The way back, beside the title (maintenance task 63; until then the page had none).
        addnav('Places');
        addnav('G?Return to the Graveyard', 'graveyard.php');
        rawoutput(resurrection_mausoleum_worth());
        rawoutput(resurrection_mausoleum_head());
        rawoutput(resurrection_shop_rows([resurrection_mausoleum_return_row()]));
        page_footer();
    } catch (InvalidArgumentException $error) {
        resurrection_ramius_refuse(400, 'Invalid resurrection form. Nothing was changed.', $pressed);
    } catch (DomainException $error) {
        resurrection_ramius_refuse(409, 'Ramius resurrection is unavailable. Complete any due New Day or encounter first. Nothing was changed.', $pressed);
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_ramius_refuse(500, 'Resurrection was not completed. Nothing was changed.', $pressed);
    }
    exit;
}

/** Why a press is refused with less than a resurrection's favor: his answer to it, as the mausoleum says it. */
function resurrection_ramius_why(): never {
    tlschema('graveyard');
    $words = resurrection_mausoleum_answer();
    tlschema();
    resurrection_dead_refuse('The Graveyard', $words, ['Return to the Mausoleum', 'graveyard.php?op=enter']);
}

/**
 * "Resurrected!": the new day's look (maintenance task 62; lib/newday_page.php): the day's first lines, what it brought as
 * a list, the way on; under it the ritual's words, then every other line the day printed.
 *
 * @param array<string, mixed> $day
 */
function resurrection_resurrected_page(array $day): void {
    global $deathoverlord;
    page_header('Resurrected!');
    $village = resurrection_day_village();
    resurrection_page_scene('village', $village);
    // Its list and its button stand on the first screen (assets/ui/resurrection.css).
    rawoutput(RESURRECTION_DEAD_TIGHT);
    rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_trim($day['opening'])]));
    rawoutput(resurrection_day_list($day));
    rawoutput(resurrection_day_bar(''));
    addnav(['Go On to %s', $village], 'village.php?c=1');
    tlschema('graveyard');
    $deathoverlord = resurrection_dead_lord();
    $ritual = resurrection_day_printed(static function () use ($deathoverlord): void {
        require __DIR__.'/graveyard/case_resurrection.php';
    });
    tlschema();
    resurrection_day_story($ritual);
    resurrection_day_story($day['before']);
    resurrection_day_story($day['heading'].$day['story']);
    page_footer();
}
