<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\PvpState;

final class PvpStateTest extends TestCase
{
    /**
     * A fight as 1.1.0 stored it, with a hash of the opponent's account (victimhash).
     *
     * @return array{enemies: list<array<string, mixed>>, options: array<string, mixed>}
     */
    private static function fight(): array
    {
        $state=['enemies'=>[['acctid'=>2,'creaturelevel'=>5,'creaturehealth'=>10,'pvpmaxhp'=>10,'creatureattack'=>2,'creaturedefense'=>1,
            'creatureexp'=>1000,'creaturegold'=>25,'playerstarthp'=>50,'fightstartdate'=>1780000000,
            'pvpflag'=>'2026-09-13 00:00:00','creaturename'=>"O'Reilly 🐉",'creatureweapon'=>'Fists','location'=>'Degolburg']],
            'options'=>['type'=>'pvp','owner'=>1,'target'=>2,'encounter'=>str_repeat('a',32),'reservation'=>'2026-09-13 00:00:00']];
        $state['options']['victimhash']=str_repeat('b',64);
        $state['options']['enemyhash']=PvpState::enemyHash($state['enemies'][0]);
        return $state;
    }

    public function testOwnedSingleTargetAndInvalidBusinessState(): void
    {
        $state=self::fight();
        self::assertSame($state,PvpState::read(serialize($state),1));
        $bad=[];
        foreach (['owner'=>2,'target'=>1,'type'=>'forest','encounter'=>'bad','victimhash'=>'bad','enemyhash'=>'bad','reservation'=>'bad','maxattacks'=>0,'didsurprise'=>[],'experience'=>[999]] as $k=>$v) {
            $copy=$state; $copy['options'][$k]=$v; $bad[]=$copy;
        }
        foreach (['creaturehealth','creatureattack','creaturedefense','creatureexp','creaturegold','creaturelevel'] as $key) {
            foreach ([[],new \stdClass(),-1,INF,NAN,'1e999','bad','1e2','-0'] as $value) {
                $copy=$state; $copy['enemies'][0][$key]=$value; $bad[]=$copy;
            }
        }
        $copy=$state; $copy['enemies'][0]['dead']=true; $bad[]=$copy;
        $copy=$state; $copy['enemies'][0]['acctid']=3; $bad[]=$copy;
        $copy=$state; $copy['enemies'][0]['creaturename']=str_repeat('x',256); $bad[]=$copy;
        $copy=$state; $copy['enemies']=[]; $bad[]=$copy;
        foreach (['creaturehealth'=>11,'istarget'=>false,'dead'=>true,'bodyguardlevel'=>6,'creatureaiscript'=>'evil'] as $key=>$value) { $copy=$state; $copy['enemies'][0][$key]=$value; $bad[]=$copy; }
        $copy=$state; $copy['enemies'][]=$copy['enemies'][0]; $bad[]=$copy;
        foreach ($bad as $invalid) {
            try { PvpState::read(serialize($invalid),1); self::fail('Invalid combat accepted.'); }
            catch (\DomainException) { self::assertTrue(true); }
        }
    }

    /**
     * Maintenance task 54b: a fight goes on whatever the opponent does, so a new one stores no hash of the opponent's account. One
     * stored before has it, and is taken as it is, in the form it always had; the opponent's own hash is asked for still.
     */
    public function testAFightHoldsNoHashOfTheOpponentsAccountAndAnOlderOneIsTakenWithIt(): void
    {
        $old=self::fight();
        self::assertSame($old,PvpState::read(serialize($old),1));
        $new=$old; unset($new['options']['victimhash']);
        self::assertSame($new,PvpState::read(serialize($new),1));
        foreach ([null,'',0,true,['b'],'bad',str_repeat('b',63),str_repeat('b',65),str_repeat('B',64),str_repeat('b',64)."\n"] as $value) {
            foreach (['victimhash','enemyhash'] as $key) {
                $copy=$old; $copy['options'][$key]=$value;
                try { PvpState::read(serialize($copy),1); self::fail($key.' accepted: '.json_encode($value)); }
                catch (\DomainException $error) { self::assertSame('Invalid PvP snapshot.',$error->getMessage()); }
            }
        }
        // Without the opponent's own hash there is nothing to hold them to, with the other or without it.
        foreach ([$old,$new] as $copy) {
            unset($copy['options']['enemyhash']);
            try { PvpState::read(serialize($copy),1); self::fail('A fight with no hash of its opponent accepted.'); }
            catch (\DomainException $error) { self::assertSame('Invalid PvP snapshot.',$error->getMessage()); }
        }
        // The opponent in it is who was attacked: any other value of theirs is refused, but for what a round moves.
        foreach (['creaturegold'=>26,'creatureexp'=>1001,'creatureattack'=>3,'creaturedefense'=>2,'creaturelevel'=>6,'creaturename'=>'Another','location'=>'Elsewhere'] as $key=>$value) {
            $copy=$new; $copy['enemies'][0][$key]=$value;
            try { PvpState::read(serialize($copy),1); self::fail($key.' changed and accepted.'); }
            catch (\DomainException $error) { self::assertSame('PvP opponent changed.',$error->getMessage()); }
        }
        $copy=$new; $copy['enemies'][0]=['creaturehealth'=>3,'diddamage'=>1,'istarget'=>true,'dead'=>false]+$copy['enemies'][0];
        self::assertSame($copy,PvpState::read(serialize($copy),1));
    }
}
