<?php
declare(strict_types=1);
namespace Resurrection\Game;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

use Resurrection\Security\ScalarState;

/** The single shipped Dragon, including its pre-envelope legacy representation. */
final class DragonCombatState
{
    /** @return array<string,mixed> */
    public static function read(mixed $encoded): array
    {
        $state = ScalarState::read($encoded);
        if (!is_array($state)) throw new \DomainException('Invalid Dragon state.');
        if (isset($state['creaturename'])) $state = ['enemies'=>[$state], 'options'=>['type'=>'dragon']];
        if (array_diff(array_keys($state), ['enemies','options']) !== [] ||
            !is_array($state['enemies'] ?? null) || array_keys($state['enemies']) !== [0] ||
            !is_array($state['options'] ?? null)) throw new \DomainException('Invalid Dragon encounter.');
        $options = $state['options'];
        if (($options['type'] ?? null) !== 'dragon' ||
            array_diff(array_keys($options), ['type','maxattacks','didsurprise','dragonEncounter']) !== []) {
            throw new \DomainException('Invalid Dragon options.');
        }
        if (array_key_exists('dragonEncounter',$options)) self::encounter($options['dragonEncounter']);
        if (array_key_exists('maxattacks',$options)) self::number($options['maxattacks'], 1, 100);
        if (array_key_exists('didsurprise',$options)) self::flag($options['didsurprise']);
        $enemy = $state['enemies'][0];
        if (!is_array($enemy) || array_diff(array_keys($enemy), ['creaturename','creatureweapon',
            'creaturelevel','creatureattack','creaturedefense','creaturehealth','diddamage','type',
            'dead','istarget','playerstarthp','killedplayer','creaturemaxhealth']) !== []) throw new \DomainException('Invalid Dragon fields.');
        foreach (['creaturename','creatureweapon'] as $key) {
            if (!is_string($enemy[$key] ?? null) || $enemy[$key] === '' || strlen($enemy[$key]) > 4096) {
                throw new \DomainException('Invalid Dragon text.');
            }
        }
        foreach (['creaturelevel','creaturehealth','creatureattack','creaturedefense'] as $key) {
            self::number($enemy[$key] ?? null, in_array($key,['creaturelevel','creaturehealth'],true) ? 1 : 0);
        }
        if ((float)$enemy['creaturelevel'] !== 18.0 || ($enemy['type'] ?? null) !== 'dragon') {
            throw new \DomainException('Invalid Dragon identity.');
        }
        self::flag($enemy['diddamage'] ?? null);
        foreach (['dead','istarget','killedplayer'] as $key) if (array_key_exists($key,$enemy)) self::flag($enemy[$key]);
        if (array_key_exists('playerstarthp',$enemy)) self::number($enemy['playerstarthp'], 1);
        // The Dragon's starting hitpoints, recorded since Phase 5 task 10 for the battle screen's foe card.
        if (array_key_exists('creaturemaxhealth',$enemy)) self::number($enemy['creaturemaxhealth'], 1);
        if (!empty($enemy['dead']) || !empty($enemy['killedplayer'])) throw new \DomainException('Terminal Dragon.');
        return $state;
    }

    /** @return array{dragonVictory:bool,dragonkills:int,dragonEncounter:string} */
    public static function victory(mixed $encoded, int $kills): array
    {
        $state = ScalarState::read($encoded);
        if (!is_array($state) || count($state) !== 3 || !is_bool($state['dragonVictory'] ?? null) ||
            ($state['dragonkills'] ?? null) !== $kills) throw new \DomainException('No pending Dragon victory.');
        self::encounter($state['dragonEncounter'] ?? null);
        return ['dragonVictory'=>$state['dragonVictory'], 'dragonkills'=>$kills, 'dragonEncounter'=>$state['dragonEncounter']];
    }

    /**
     * The kill that waits to be recorded, with the player's new number of kills, as staff have just set it (maintenance task 91), so that
     * victory() still finds it the player's; null for a stored value that is no such kill.
     */
    public static function recount(mixed $encoded, int $kills): ?string
    {
        $state = ScalarState::read($encoded);
        if (!is_array($state) || !is_int($state['dragonkills'] ?? null)) return null;
        try { $waiting = self::victory($encoded, $state['dragonkills']); }
        catch (\DomainException) { return null; }
        return serialize(array_replace($waiting, ['dragonkills'=>$kills]));
    }

    private static function encounter(mixed $value): void
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{32}$/D',$value)) throw new \DomainException('Invalid Dragon encounter identity.');
    }

    private static function number(mixed $value, int $min, int $max = 2147483647): void
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) ||
            (is_string($value) && !preg_match('/^(0|[1-9][0-9]*)(\.[0-9]+)?$/D',$value)) ||
            !is_numeric($value) || !is_finite((float)$value) || $value < $min || $value > $max) {
            throw new \DomainException('Invalid Dragon statistic.');
        }
    }

    private static function flag(mixed $value): void
    {
        if (!in_array($value,[false,true,0,1,'0','1'],true)) throw new \DomainException('Invalid Dragon flag.');
    }
}
