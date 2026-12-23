<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/newday_daily.php';

/**
 * The shipped race identities, resolved only through active installed modules.
 * @return array<string, string>
 */
function resurrection_race_choices(bool $lock = false): array {
    $bundled = ['racehuman'=>'Human', 'raceelf'=>'Elf', 'racedwarf'=>'Dwarf', 'racetroll'=>'Troll'];
    $rows = db_query('SELECT modulename,active FROM ' . db_prefix('modules') .
        ' WHERE modulename IN (?,?,?,?) ORDER BY modulename' . ($lock ? ' FOR UPDATE' : ''), true, array_keys($bundled));
    $choices = [];
    foreach ($rows as $row) {
        if ((int)$row['active'] === 1 && injectmodule($row['modulename'])) {
            $choices[$bundled[$row['modulename']]] = $row['modulename'];
        }
    }
    return $choices;
}

/** The race 1.1.2 gave a player when no race module was installed (lib/newday/setrace.php). */
const RESURRECTION_RACE_FALLBACK = 'Human';

/** @param array<string, string> $choices */
function resurrection_race_context(array $choices): string {
    global $session;
    $state = [];
    foreach (['acctid','race','specialty','lasthit','age','dragonkills','dragonpoints','specialinc','location','alive'] as $key) {
        $state[$key] = $session['user'][$key];
    }
    return hash('sha256', json_encode([$state,$choices,getsetting('villagename', LOCATION_FIELDS)], JSON_THROW_ON_ERROR));
}

/** The fields of a race's own form, or of the one Continue when no race module is active (RESURRECTION_RACE_FALLBACK). */
function resurrection_race_fields(string $race, string $context): string {
    return resurrection_action_fields('race-onboarding', $context) . '<input type="hidden" name="onboarding" value="race">' .
        '<input type="hidden" name="setrace" value="' . htmlspecialchars($race, ENT_QUOTES, 'UTF-8') . '">';
}

function resurrection_race_eligible(): void {
    global $session;
    if (empty($session['loggedin']) || empty($session['user']['acctid']) ||
        !in_array($session['user']['race'], ['', '0', RACE_UNKNOWN], true) ||
        $session['user']['specialinc'] !== '' ||
        count($session['user']['dragonpoints']) < (int)$session['user']['dragonkills']) {
        throw new DomainException('Race selection is unavailable.');
    }
}

/**
 * Shared HTTP choice boundary; the four race hooks keep their own story/runtime. A good choice answers with a 303 to
 * newday.php, whose page shows what its hook printed (Maintenance task 51); when it leaves nothing to choose and a day
 * is due, the same press begins that day (resurrection_newday_after_choice()).
 */
function resurrection_race_onboarding(): never {
    try {
        resurrection_race_eligible();
        $choices = resurrection_race_choices();
        $context = resurrection_race_context($choices);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_consume_action('race-onboarding', $context);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','onboarding','setrace']) !== [] ||
                array_diff(array_keys($_GET), ['continue','resurrection','c']) !== []) throw new InvalidArgumentException('Unexpected field.');
            \Resurrection\Http\Input::choice($_POST, 'onboarding', ['race'], '');
            $race = \Resurrection\Http\Input::choice($_POST, 'setrace', $choices === [] ? [RESURRECTION_RACE_FALLBACK] : array_keys($choices), '');
            $words = resurrection_day_printed(static fn () => resurrection_player_mutation(function () use ($race, $context) {
                global $session;
                resurrection_race_eligible();
                $locked = resurrection_race_choices(true);
                $village = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=? FOR UPDATE', true, ['villagename']);
                if (count($village) !== 1) throw new DomainException('Village setting changed.');
                $GLOBALS['settings']['villagename'] = $village[0]['value'];
                if (resurrection_race_context($locked) !== $context) throw new DomainException('Race state changed.');
                if ($locked === []) {
                    // 1.1.2's fallback: no race module to tell, so no setrace hook.
                    if ($race !== RESURRECTION_RACE_FALLBACK) throw new DomainException('Race state changed.');
                } elseif (!isset($locked[$race])) throw new DomainException('Race state changed.');
                $session['user']['race'] = $race;
                $session['user']['location'] = getsetting('villagename', LOCATION_FIELDS);
                if ($locked !== []) modulehook('setrace', [], false, $locked[$race]);
            }));
        } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // With no race module active, 1.1.2 made the player Human and went on (lib/newday/setrace.php, "No Races
            // Installed"); so does this page, by its one Continue, a POST form, so it is never a dead end (Phase 6 task 28).
            resurrection_newday_show('race', $choices, static fn (string $race): string => resurrection_race_fields($race, $context));
        } else {
            resurrection_require_post();
            exit;
        }
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid race selection.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'Race selection is unavailable.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'Race selection was not completed. Nothing was changed.');
    }
    // Outside the try: the choice is made, and nothing after it may say that it is not.
    resurrection_newday_after_choice('race', $race, $words);
}
