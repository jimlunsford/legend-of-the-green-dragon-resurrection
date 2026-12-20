<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/** Runs after FreshInstallTest against its disposable schema. */
final class ModuleCertificationTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect(getenv('RESURRECTION_TEST_DB_HOST'), getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        foreach (['modules','output','translator','sanitize','holiday_texts','http','datetime','e_rand','buffs','tempstat','pageparts','debuglog','addnews','arrayutil'] as $library) require_once 'lib/' . $library . '.php';
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['settings'] = null;
        $rows = db_query('SELECT * FROM accounts WHERE login=?', true, ['FixtureAdmin']);
        $user = $rows[0];
        $user['prefs'] = [];
        $user['loggedin'] = true;
        $user['superuser'] = SU_MANAGE_MODULES;
        $GLOBALS['session'] = ['loggedin'=>true, 'user'=>$user, 'bufflist'=>[], 'allowednavs'=>[], 'debug'=>''];
        foreach (['module_settings','module_prefs','modulehook_queries','module_preload','navschema','navbysection','translation_namespace_stack','blocked_modules','unblocked_modules'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['injected_modules'] = [0=>[],1=>[]];
        $GLOBALS['translation_namespace'] = '';
        $GLOBALS['REQUEST_URI'] = 'village.php';
        $GLOBALS['SCRIPT_NAME'] = 'village.php';
        $GLOBALS['resline'] = '';
        $GLOBALS['navsection'] = '';
        $GLOBALS['output'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['blockednavs'] = ['blockpartial'=>[], 'unblockpartial'=>[], 'blockfull'=>[], 'unblockfull'=>[]];
        $_GET = [];
        $_SESSION = [];
        $_POST = ['csrf_token'=>Csrf::token($_SESSION)];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        translator_setup();
    }

    public function testAudreyDeterministicBasketsAndDailyReset(): void
    {
        self::assertTrue(activate_module('crazyaudrey'));
        injectmodule('crazyaudrey');
        $played=get_module_pref('played','crazyaudrey');
        $paid=get_module_pref('paidvisit','crazyaudrey');
        try {
            // Fixed seeds exercise the unchanged historical random sequence, not probabilities.
            foreach ([[0,10,5,15,5],[28,10,5,12,5],[4,10,5,11,5],[1,10,5,9,5],[1,0,5,0,4],[1,0,0,0,0]] as [$seed,$turns,$charm,$expectedTurns,$expectedCharm]) {
                foreach (['forest','module-internal'] as $type) {
                    $GLOBALS['session']['user']['turns']=$turns;
                    $GLOBALS['session']['user']['charm']=$charm;
                    $GLOBALS['session']['user']['specialinc']=$type==='forest'?'module:crazyaudrey':'';
                    set_module_pref('played',0,'crazyaudrey');
                    set_module_pref('paidvisit',1,'crazyaudrey');
                    $_GET=['op'=>'play']; mt_srand($seed);
                    crazyaudrey_baskets($type);
                    self::assertSame($expectedTurns,$GLOBALS['session']['user']['turns']);
                    self::assertSame($expectedCharm,$GLOBALS['session']['user']['charm']);
                    self::assertSame('',$GLOBALS['session']['user']['specialinc']);
                    self::assertEquals($type==='forest'?0:1,get_module_pref('played','crazyaudrey'));
                    self::assertEquals($type==='forest'?1:0,get_module_pref('paidvisit','crazyaudrey'));
                }
            }
            set_module_pref('played',1,'crazyaudrey'); set_module_pref('paidvisit',1,'crazyaudrey');
            modulehook('newday',[],false,'crazyaudrey');
            self::assertEquals(0,get_module_pref('played','crazyaudrey'));
            self::assertEquals(0,get_module_pref('paidvisit','crazyaudrey'));
        } finally {
            mt_srand(); $_GET=[];
            set_module_pref('played',$played,'crazyaudrey'); set_module_pref('paidvisit',$paid,'crazyaudrey');
            deactivate_module('crazyaudrey');
        }
    }

    public function testGlowingStreamEveryShippedOutcome(): void
    {
        self::assertTrue(activate_module('glowingstream')); injectmodule('glowingstream');
        try {
            // Outcome, seed, resulting HP, turns, gems, alive. There are no module settings.
            foreach ([[1,4,0,10,5,false],[2,5,10,9,5,true],[3,15,100,11,5,true],[4,8,50,10,6,true],
                      [5,0,50,11,5,true],[6,1,50,11,5,true],[7,3,50,11,5,true],
                      [8,10,100,10,5,true],[9,2,100,10,5,true],[10,17,100,10,5,true]] as [$outcome,$seed,$hp,$turns,$gems,$alive]) {
                $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],[
                    'hitpoints'=>50,'maxhitpoints'=>100,'turns'=>10,'gems'=>5,'gold'=>100,'experience'=>100,'alive'=>true,'specialinc'=>'module:glowingstream']);
                $_GET=['op'=>'drink']; mt_srand($seed); glowingstream_runevent('forest','forest.php?');
                self::assertEquals($hp,$GLOBALS['session']['user']['hitpoints'],'outcome '.$outcome);
                self::assertSame($turns,$GLOBALS['session']['user']['turns']);
                self::assertSame($gems,$GLOBALS['session']['user']['gems']);
                self::assertSame($alive,$GLOBALS['session']['user']['alive']);
                self::assertSame(100,$GLOBALS['session']['user']['gold']);
                self::assertSame(100,$GLOBALS['session']['user']['experience']);
                self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            }
            foreach ([5,15,10] as $seed) {
                $GLOBALS['session']['user']['hitpoints']=1;
                $GLOBALS['session']['user']['maxhitpoints']=1;
                $GLOBALS['session']['user']['turns']=0;
                mt_srand($seed); glowingstream_runevent('forest','forest.php?');
                self::assertGreaterThanOrEqual(1,$GLOBALS['session']['user']['hitpoints']);
                self::assertGreaterThanOrEqual(0,$GLOBALS['session']['user']['turns']);
            }
            $before=$GLOBALS['session']['user']; $_GET=['op'=>'nodrink'];
            glowingstream_runevent('forest','forest.php?');
            self::assertSame($before,$GLOBALS['session']['user']);
        } finally { mt_srand(); $_GET=[]; deactivate_module('glowingstream'); }
    }

    public function testFairyConfiguredOutcomesCarryAndInvalidState(): void
    {
        self::assertTrue(activate_module('fairy')); self::assertTrue(activate_module('specialtydarkarts'));
        $settings=[]; foreach (['carrydk','hptoaward','fftoaward'] as $key) $settings[$key]=get_module_setting($key,'fairy');
        $extra=get_module_pref('extrahps','fairy');
        $skill=get_module_pref('skill','specialtydarkarts'); $uses=get_module_pref('uses','specialtydarkarts');
        try {
            foreach ([0,1] as $carry) foreach ([1,5] as $amount) {
                set_module_setting('carrydk',$carry,'fairy'); set_module_setting('hptoaward',$amount,'fairy'); set_module_setting('fftoaward',$amount,'fairy');
                foreach ([1=>1,2=>5,3=>2,4=>4,5=>0,6=>3,7=>14] as $outcome=>$seed) {
                    injectmodule('fairy');
                    $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],['hitpoints'=>50,'maxhitpoints'=>100,'turns'=>10,'gems'=>5,'specialty'=>'DA','specialinc'=>'module:fairy']);
                    set_module_pref('extrahps',0,'fairy'); set_module_pref('skill',2,'specialtydarkarts'); set_module_pref('uses',0,'specialtydarkarts');
                    $_GET=['op'=>'give']; mt_srand($seed); fairy_runevent('forest');
                    self::assertEquals(in_array($outcome,[2,3],true)?6:4,$GLOBALS['session']['user']['gems']);
                    self::assertEquals($outcome===1?10+$amount:10,$GLOBALS['session']['user']['turns']);
                    $hp=in_array($outcome,[4,5],true)?$amount:0;
                    self::assertEquals(100+$hp,$GLOBALS['session']['user']['maxhitpoints']);
                    self::assertEquals(50+$hp,$GLOBALS['session']['user']['hitpoints']);
                    self::assertSame($hp,fairy_extra_hp());
                    self::assertEquals($outcome>=6?3:2,get_module_pref('skill','specialtydarkarts'));
                    self::assertEquals($outcome>=6?1:0,get_module_pref('uses','specialtydarkarts'));
                    self::assertSame('',$GLOBALS['session']['user']['specialinc']);
                    $result=modulehook('hprecalc',['total'=>100+$hp,'extra'=>$hp],false,'fairy');
                    self::assertSame(100,$result['total']); self::assertSame($carry?$hp:0,$result['extra']);
                    self::assertSame($carry?$hp:0,fairy_extra_hp());
                }
            }
            injectmodule('fairy');
            foreach (['give','dont'] as $op) {
                $GLOBALS['session']['user']['gems']=0; $GLOBALS['session']['user']['turns']=10;
                $_GET=['op'=>$op]; fairy_runevent('forest');
                self::assertSame(0,$GLOBALS['session']['user']['gems']);
                self::assertSame($op==='give'?9:10,$GLOBALS['session']['user']['turns']);
                self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            }
            foreach (['-1','nonsense','4294967296'] as $invalid) {
                set_module_pref('extrahps',$invalid,'fairy');
                try { fairy_validate_state(); self::fail('Invalid Fairy preference accepted.'); }
                catch (\DomainException $error) { self::assertSame('Invalid fairy HP state.',$error->getMessage()); }
            }
            set_module_pref('extrahps',0,'fairy');
            foreach (['hptoaward'=>['0','6','no'],'fftoaward'=>['-1','6'],'carrydk'=>['2']] as $key=>$badValues) {
                $valid=get_module_setting($key,'fairy');
                foreach ($badValues as $invalid) {
                    set_module_setting($key,$invalid,'fairy');
                    try { fairy_validate_state(); self::fail('Invalid Fairy setting accepted.'); }
                    catch (\DomainException $error) { self::assertSame('Invalid fairy settings.',$error->getMessage()); }
                }
                set_module_setting($key,$valid,'fairy');
            }
        } finally {
            mt_srand(); $_GET=[];
            foreach ($settings as $key=>$value) set_module_setting($key,$value,'fairy');
            set_module_pref('extrahps',$extra,'fairy'); set_module_pref('skill',$skill,'specialtydarkarts'); set_module_pref('uses',$uses,'specialtydarkarts');
            deactivate_module('fairy'); deactivate_module('specialtydarkarts');
        }
    }

    public function testCedrikVitalityCarryAndMalformedPreference(): void
    {
        self::assertTrue(activate_module('cedrikspotions'));
        $old=get_module_setting('carrydk','cedrikspotions');
        $pref=get_module_pref('extrahps','cedrikspotions');
        try {
            foreach ([1,0] as $carry) {
                set_module_setting('carrydk',$carry,'cedrikspotions');
                set_module_pref('extrahps',15,'cedrikspotions');
                $result=modulehook('hprecalc',['total'=>165,'extra'=>15],false,'cedrikspotions');
                self::assertSame(150,$result['total']); self::assertSame($carry?15:0,$result['extra']);
                self::assertSame($carry?15:0,cedrikspotions_extra_hp());
            }
            foreach (['-1','1e2','4294967296','garbage'] as $invalid) {
                set_module_pref('extrahps',$invalid,'cedrikspotions');
                try { cedrikspotions_extra_hp(); self::fail('Accepted invalid vitality state.'); }
                catch (\DomainException $error) { self::assertSame('Invalid vitality state.',$error->getMessage()); }
            }
        } finally { set_module_setting('carrydk',$old,'cedrikspotions'); set_module_pref('extrahps',$pref,'cedrikspotions'); deactivate_module('cedrikspotions'); }
    }

    public function testTransmutationActualCombatRoundsAndExpiration(): void
    {
        require_once 'lib/battle-buffs.php';
        $GLOBALS['badguy']=['istarget'=>true,'dead'=>false,'creaturename'=>'Fixture','creatureweapon'=>'Padded stick'];
        $GLOBALS['count']=0;
        $buff=\Resurrection\Game\TransmutationState::create(2,.5,.75,1);
        apply_buff('transmute',$buff);
        for ($round=2;$round>0;$round--) {
            self::assertSame(.5,activate_buffs('offense')['atkmod']);
            self::assertSame(.75,activate_buffs('defense')['defmod']);
            // Calculating both sides of one combat round consumes just one round.
            expire_buffs();
            if ($round>1) {
                self::assertSame(1,$GLOBALS['session']['bufflist']['transmute']['rounds']);
                $GLOBALS['session']['bufflist']['transmute']=\Resurrection\Game\TransmutationState::read($GLOBALS['session']['bufflist']['transmute']);
            } else self::assertArrayNotHasKey('transmute',$GLOBALS['session']['bufflist']);
        }
        self::assertSame(1,activate_buffs('offense')['atkmod']);
        self::assertSame(1,activate_buffs('defense')['defmod']);
    }

    public function testCombatContextSurvivesTransmutationHydrationAndBindsChanges(): void
    {
        require_once 'lib/specialty_combat.php';
        apply_buff('transmute',\Resurrection\Game\TransmutationState::create(20,.5,.75,1));
        // Combat appends this after fields_calculated; common.php restores it first.
        $GLOBALS['session']['bufflist']['transmute']['used']=0;
        $specialty=['module'=>'','skill'=>0,'uses'=>0];
        $before=resurrection_combat_context($specialty);
        restore_buff_fields();
        $stored=serialize($GLOBALS['session']['bufflist']);
        $GLOBALS['session']['bufflist']=\Resurrection\Security\ScalarState::read($stored);
        $GLOBALS['session']['bufflist']['transmute']=\Resurrection\Game\TransmutationState::read($GLOBALS['session']['bufflist']['transmute']);
        calculate_buff_fields();
        self::assertSame($before,resurrection_combat_context($specialty));
        foreach (['rounds'=>19,'atkmod'=>.75,'defmod'=>.5,'survivenewday'=>0] as $field=>$value) {
            $GLOBALS['session']['bufflist']=\Resurrection\Security\ScalarState::read($stored);
            $GLOBALS['session']['bufflist']['transmute'][$field]=$value;
            calculate_buff_fields();
            self::assertNotSame($before,resurrection_combat_context($specialty));
        }
    }

    public function testGoldmineDeathWithoutMountHasDefinedOutcome(): void
    {
        self::assertTrue(activate_module('racehuman'));
        self::assertTrue(activate_module('goldmine'));
        $goldLoss=get_module_setting('percentgoldloss','goldmine');
        $gemLoss=get_module_setting('percentgemloss','goldmine');
        $chance=get_module_setting('minedeathchance','racehuman');
        try {
            set_module_setting('percentgoldloss',50,'goldmine');
            set_module_setting('percentgemloss',25,'goldmine');
            set_module_setting('minedeathchance',90,'racehuman');
            $GLOBALS['session']['user']=array_replace($GLOBALS['session']['user'],[
                'hashorse'=>0,'race'=>'Human','alive'=>true,'hitpoints'=>100,'experience'=>100,
                'gold'=>1000,'gems'=>20,'turns'=>10,'specialinc'=>'module:goldmine']);
            injectmodule('goldmine');
            $_GET=['op'=>'mine'];
            // Seed zero gives 45 (entry), 20 (collapse), 34 (human death), with no mount.
            // No production random hook or probability changes are introduced.
            mt_srand(0);
            goldmine_runevent('forest');
            self::assertFalse($GLOBALS['session']['user']['alive']);
            self::assertSame(0,$GLOBALS['session']['user']['hitpoints']);
            self::assertSame(0,$GLOBALS['session']['user']['hashorse']);
            self::assertEquals(500,$GLOBALS['session']['user']['gold']);
            self::assertEquals(15,$GLOBALS['session']['user']['gems']);
            self::assertEquals(110,$GLOBALS['session']['user']['experience']);
            self::assertSame('',$GLOBALS['session']['user']['specialinc']);
            self::assertStringContainsString('crushed under a ton of rock',$GLOBALS['output']);
        } finally {
            mt_srand(); $_GET=[];
            set_module_setting('percentgoldloss',$goldLoss,'goldmine');
            set_module_setting('percentgemloss',$gemLoss,'goldmine');
            set_module_setting('minedeathchance',$chance,'racehuman');
            deactivate_module('goldmine'); deactivate_module('racehuman');
        }
    }

    public function testEveryBundledLifecycleAndMetadataRoundTrip(): void
    {
        $expected = resurrection_bundled_modules();
        $files = array_map(static fn($path) => basename($path, '.php'), glob('modules/*.php'));
        sort($files);
        self::assertSame($expected, $files);
        foreach ($expected as $module) {
            self::assertFalse((bool)is_module_active($module), $module);
            self::assertFalse(injectmodule($module), $module);
            $beforeHooks = db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', true, [$module]);
            $beforeEvents = db_query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', true, [$module]);
            self::assertNotEmpty(array_merge($beforeHooks, $beforeEvents), $module);
            self::assertTrue(activate_module($module), $module);
            self::assertTrue((bool)is_module_active($module), $module);
            self::assertTrue(injectmodule($module), $module);
            $info = get_module_info($module);
            self::assertTrue(module_check_requirements($info['requires'] ?? []), $module);
            foreach ($beforeHooks as $hook) self::assertTrue(is_callable($hook['function']), $module . ':' . $hook['location']);
            // Exercise declared defaults, raw storage, and cache reload for each settings/prefs namespace.
            foreach (['settings','prefs'] as $kind) {
                foreach ($info[$kind] ?? [] as $name=>$descriptor) {
                    if (!is_string($name)) continue;
                    $descriptor = is_array($descriptor) ? $descriptor[0] : $descriptor;
                    $parts = explode('|', $descriptor, 2);
                    $getter = $kind === 'settings' ? 'get_module_setting' : 'get_module_pref';
                    $setter = $kind === 'settings' ? 'set_module_setting' : 'set_module_pref';
                    $default = $getter($name, $module);
                    self::assertEquals($parts[1] ?? null, $default, $module . ':' . $name);
                    $raw = "O'Reilly \\ dragon 🐉";
                    $setter($name, $raw, $module);
                    unset($GLOBALS['module_settings'][$module], $GLOBALS['module_prefs'][(int)$GLOBALS['session']['user']['acctid']][$module]);
                    self::assertSame($raw, $getter($name, $module));
                    $setter($name, $default ?? '', $module);
                }
            }
            set_module_setting('certification-preserved', 'configured', $module);
            // Populate real preload state before transitions. Reinstall must be idempotent for registrations.
            mass_module_prepare(array_column($beforeHooks, 'location'));
            self::assertTrue(deactivate_module($module), $module);
            self::assertFalse(injectmodule($module), $module);
            self::assertSame([], $GLOBALS['modulehook_queries']);
            self::assertTrue(activate_module($module), $module);
            self::assertTrue(injectmodule($module), $module);
            self::assertTrue(install_module($module), $module);
            self::assertFalse(injectmodule($module), $module);
            self::assertSame('configured', get_module_setting('certification-preserved', $module));
            self::assertSame($beforeHooks, db_query('SELECT location,`function`,whenactive,priority FROM module_hooks WHERE modulename=? ORDER BY location,`function`', true, [$module]));
            self::assertSame($beforeEvents, db_query('SELECT event_type,event_chance FROM module_event_hooks WHERE modulename=? ORDER BY event_type', true, [$module]));
            self::assertTrue(activate_module($module), $module);
        }
        // All 25 bundled modules active together (maintenance task 26 added Deimos' Haberdashery to 1.1.2's 24).
        self::assertSame('25', db_query('SELECT COUNT(*) AS n FROM modules WHERE active=1')[0]['n']);
        self::assertSame('3', db_query('SELECT COUNT(*) AS n FROM drinks')[0]['n']);
        self::assertSame('1', db_query('SELECT COUNT(*) AS n FROM bounty')[0]['n']);
        self::assertSame([], db_query('SELECT modulename,location,`function`,COUNT(*) AS n FROM module_hooks GROUP BY modulename,location,`function` HAVING COUNT(*)>1'));
        foreach ($expected as $module) self::assertTrue(deactivate_module($module));
    }

    public function testCombinedRaceNamesAndSpecialtyState(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            self::assertSame(['Dwarf'=>'Dwarf','Elf'=>'Elf','Human'=>'Human','Troll'=>'Troll'], modulehook('racenames', []));
            self::assertSame(['DA'=>'specialtydarkarts','MP'=>'specialtymysticpower','TS'=>'specialtythiefskills'], modulehook('specialtymodules', []));
            $GLOBALS['session']['user']['specialty'] = '';
            modulehook('choose-specialty', []);
            foreach (['DA','MP','TS'] as $spec) self::assertStringContainsString('name="setspecialty" value="' . $spec . '"', $GLOBALS['output']);
            foreach (['DA'=>'specialtydarkarts','MP'=>'specialtymysticpower','TS'=>'specialtythiefskills'] as $spec=>$module) {
                $GLOBALS['session']['user']['specialty'] = $spec;
                set_module_pref('skill', 2, $module);
                set_module_pref('uses', 0, $module);
                modulehook('incrementspecialty', ['color'=>'`2']);
                self::assertSame(3, get_module_pref('skill', $module));
                self::assertSame(1, get_module_pref('uses', $module));
                modulehook('newday', ['turnstoday'=>''], false, $module);
                self::assertSame(2, get_module_pref('uses', $module));
                modulehook('fightnav-specialties', ['script'=>'forest.php?'], false, $module);
                self::assertNotEmpty($GLOBALS['navbysection']);
                foreach (['-1','0','4','999999999999999999999', '1 OR 1=1', ['1']] as $invalid) {
                    $_GET = ['skill'=>$spec, 'l'=>$invalid];
                    modulehook('apply-specialties', [], false, $module);
                    self::assertSame(2, get_module_pref('uses', $module));
                }
                foreach (['1','2','3','5'] as $level) {
                    set_module_pref('uses', 10, $module);
                    $_GET = ['skill'=>$spec, 'l'=>$level];
                    modulehook('apply-specialties', [], false, $module);
                    self::assertSame(10 - (int)$level, get_module_pref('uses', $module));
                    if ($spec === 'DA' && $level === '1') {
                        self::assertGreaterThan(0, $GLOBALS['companions']['skeleton_warrior']['hitpoints']);
                    } else {
                        self::assertArrayHasKey(strtolower($spec) . $level, $GLOBALS['session']['bufflist']);
                    }
                }
                $_GET = [];
                modulehook('dragonkill', [], false, $module);
                self::assertSame(0, get_module_pref('skill', $module));
                self::assertSame(0, get_module_pref('uses', $module));
            }
        } finally {
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
        }
    }
    public function testRaceStatisticsLocationsAndBundledEvents(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            $GLOBALS['session']['user']['level'] = 10;
            $GLOBALS['session']['user']['attack'] = 10;
            $GLOBALS['session']['user']['defense'] = 10;
            foreach (['Elf'=>'raceelf', 'Troll'=>'racetroll'] as $race=>$module) {
                $GLOBALS['session']['user']['race'] = $race;
                $GLOBALS['session']['bufflist'] = [];
                modulehook('newday', ['turnstoday'=>''], false, $module);
                $field = $race === 'Elf' ? 'defmod' : 'atkmod';
                self::assertSame(1.3, $GLOBALS['session']['bufflist']['racialbenefit'][$field]);
                self::assertSame(1, $GLOBALS['session']['bufflist']['racialbenefit']['allowinpvp']);
                self::assertSame(1, $GLOBALS['session']['bufflist']['racialbenefit']['allowintrain']);
                $pvpField = $race === 'Elf' ? 'creaturedefense' : 'creatureattack';
                self::assertSame(13.0, modulehook('pvpadjust', ['race'=>$race, 'creaturelevel'=>10, $pvpField=>10], false, $module)[$pvpField]);
                $stat = $race === 'Elf' ? 'defense' : 'attack';
                self::assertSame(13.0, modulehook('adjuststats', ['race'=>$race, 'level'=>10, $stat=>10], false, $module)[$stat]);
            }
            $GLOBALS['session']['user']['race'] = 'Human';
            $GLOBALS['session']['user']['turns'] = 10;
            modulehook('newday', ['turnstoday'=>''], false, 'racehuman');
            self::assertSame(12, $GLOBALS['session']['user']['turns']);
            $GLOBALS['session']['user']['race'] = 'Dwarf';
            self::assertSame(120.0, modulehook('creatureencounter', ['creaturegold'=>100], false, 'racedwarf')['creaturegold']);
            foreach (['Dwarf'=>'racedwarf','Elf'=>'raceelf','Human'=>'racehuman','Troll'=>'racetroll'] as $race=>$module) {
                $GLOBALS['session']['user']['race'] = $race;
                $GLOBALS['output'] = '';
                modulehook('chooserace', [], false, $module);
                self::assertStringContainsString('name="setrace" value="' . $race . '"', $GLOBALS['output']);
                self::assertStringContainsString('method="POST"', $GLOBALS['output']);
                modulehook('setrace', [], false, $module);
                $old = get_module_setting('villagename', $module);
                $new = "O'Reilly \\ village 🐉";
                db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [$old, $GLOBALS['session']['user']['acctid']]);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$old,'new'=>$new], false, $module);
                self::assertSame($new, db_query('SELECT location FROM accounts WHERE acctid=?', true, [$GLOBALS['session']['user']['acctid']])[0]['location']);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$new,'new'=>$old], false, $module);
                self::assertSame([], modulehook('validlocation', [], false, $module)); // Cities is intentionally absent.
                self::assertSame([], modulehook('validforestloc', [], false, $module));
            }
            $GLOBALS['playermount'] = ['mountid'=>1];
            $GLOBALS['session']['user']['hashorse']=1;
            set_module_objpref('mounts', 1, 'findtavern', 0, 'darkhorse');
            $events = module_collect_events('forest');
            self::assertCount(8, $events);
            self::assertSame(100, array_column($events, 'rawchance', 'modulename')['darkhorse']);
            set_module_objpref('mounts', 1, 'findtavern', 1, 'darkhorse');
            self::assertSame(0, array_column(module_collect_events('forest'), 'rawchance', 'modulename')['darkhorse']);
            self::assertCount(4, module_collect_events('travel'));
            self::assertSame(0, resurrection_event_chance('darkhorse', 'require_once("modules/darkhorse.php"); return (darkhorse_tavernmount() ? 0 : 100);'));
            set_module_objpref('mounts', 1, 'findtavern', 0, 'darkhorse');
            modulehook('darkhorsegame', ['return'=>'runmodule.php?module=darkhorse']);
            self::assertNotEmpty($GLOBALS['navbysection']);
            $scripts = db_query("SELECT DISTINCT creatureaiscript FROM creatures WHERE creatureaiscript IS NOT NULL AND creatureaiscript<>''");
            self::assertCount(1, $scripts);
            self::assertTrue(\Resurrection\Game\CreatureAi::supported($scripts[0]['creatureaiscript']));
        } finally {
            db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [LOCATION_FIELDS, $GLOBALS['session']['user']['acctid']]);
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
        }
    }

    public function testCombinedInnDayAndForestParticipation(): void
    {
        foreach (resurrection_bundled_modules() as $module) self::assertTrue(activate_module($module));
        try {
            $GLOBALS['session']['user']['race'] = 'Human';
            $GLOBALS['session']['user']['specialty'] = 'DA';
            $GLOBALS['session']['user']['turns'] = 10;
            $GLOBALS['session']['user']['gold'] = 1000;
            $GLOBALS['session']['user']['gems'] = 10;
            $GLOBALS['session']['user']['hashorse'] = 0;
            foreach (['dag'=>['bounties'], 'drinks'=>['harddrinks','drunkeness'], 'lovers'=>['seenlover'], 'sethsong'=>['been'], 'outhouse'=>['usedouthouse'], 'crazyaudrey'=>['played'], 'game_fivesix'=>['playstoday']] as $module=>$preferences) {
                foreach ($preferences as $preference) set_module_pref($preference, 1, $module);
            }
            modulehook('newday', ['turnstoday'=>'', 'resurrection'=>false]);
            foreach (['dag'=>['bounties'], 'drinks'=>['harddrinks','drunkeness'], 'lovers'=>['seenlover'], 'sethsong'=>['been'], 'outhouse'=>['usedouthouse'], 'crazyaudrey'=>['played'], 'game_fivesix'=>['playstoday']] as $module=>$preferences) {
                foreach ($preferences as $preference) self::assertSame(0, get_module_pref($preference, $module));
            }
            modulehook('inn', []);
            modulehook('inn-desc', []);
            modulehook('forest', []);
            self::assertStringContainsString('Dag Durnick', $GLOBALS['output']);
            $navs = json_encode($GLOBALS['navbysection']);
            foreach (['dag','lovers','sethsong','outhouse'] as $module) self::assertStringContainsString('module=' . $module, $navs);
            $_GET = ['op'=>'bartender', 'act'=>''];
            modulehook('header-inn', []);
            self::assertStringContainsString('module=cedrikspotions', json_encode($GLOBALS['navbysection']));
            set_module_pref('extrahps', 3, 'cedrikspotions');
            set_module_pref('extrahps', 2, 'fairy');
            self::assertSame(95, modulehook('hprecalc', ['total'=>100,'extra'=>5])['total']);
            set_module_pref('drunkeness', 80, 'drinks');
            modulehook('header-graveyard', []);
            self::assertSame(0, get_module_pref('drunkeness', 'drinks'));
            set_module_pref('harddrinks', get_module_setting('hardlimit','drinks'), 'drinks');
            modulehook('ale', []); // Exhausted hard-drink quota text/list path.
            $GLOBALS['badguy'] = ['acctid'=>999999, 'creaturename'=>'Synthetic opponent'];
            $args = ['pvpmessageadd'=>'','badguy'=>$GLOBALS['badguy']];
            self::assertSame($args, modulehook('pvpwin', $args, false, 'dag'));
            $_GET = [];
            injectmodule('findgem');
            findgem_runevent('forest', 'forest.php?');
            self::assertSame(11, $GLOBALS['session']['user']['gems']);
            injectmodule('findgold');
            $gold = $GLOBALS['session']['user']['gold'];
            findgold_runevent('forest', 'forest.php?');
            self::assertGreaterThan($gold, $GLOBALS['session']['user']['gold']);
            foreach (['crazyaudrey','fairy','foilwench','glowingstream','goldmine','darkhorse'] as $module) {
                injectmodule($module);
                $GLOBALS['output'] = '';
                $_GET = [];
                ($module . '_runevent')('forest', 'forest.php?');
                self::assertNotEmpty($GLOBALS['output'], $module);
            }
            injectmodule('foilwench');
            $_GET = ['op'=>'give'];
            $before = get_module_pref('skill', 'specialtydarkarts');
            foilwench_runevent('forest');
            self::assertSame($before + 1, get_module_pref('skill', 'specialtydarkarts'));
            self::assertSame(10, $GLOBALS['session']['user']['gems']);
            injectmodule('goldmine');
            $_GET = ['op'=>'no'];
            goldmine_runevent('forest');
            self::assertSame('', $GLOBALS['session']['user']['specialinc']);
        } finally {
            $_GET = [];
            foreach (resurrection_bundled_modules() as $module) deactivate_module($module);
        }
    }

    /**
     * Deimos' Haberdashery (maintenance task 26, the first module admitted from the archive), active, run as $test with
     * the fixture account's id. The account and the module's settings and preferences are put back after, the
     * debug log lines its purchases wrote are removed, and the module is turned off again, as every other test here
     * leaves the bundled modules.
     * @param \Closure(int): void $test
     */
    private function haberdasher(\Closure $test): void
    {
        require_once 'lib/player_mutation.php';
        require_once 'lib/settings.php';
        $session = $GLOBALS['session'];
        $id = (int)$session['user']['acctid'];
        $account = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $settings = db_query("SELECT setting,value FROM module_settings WHERE modulename='haberdasher'");
        $prefs = db_query("SELECT * FROM module_userprefs WHERE modulename='haberdasher'");
        self::assertTrue(activate_module('haberdasher'));
        self::assertTrue(injectmodule('haberdasher'));
        db_query("DELETE FROM module_userprefs WHERE modulename='haberdasher'");
        $GLOBALS['module_prefs'] = [];
        try {
            $test($id);
        } finally {
            $GLOBALS['session'] = $session;
            // A purchase writes the account row (resurrection_player_mutation()): every column is put back as it was.
            $columns = array_diff(array_keys($account), ['acctid']);
            db_query('UPDATE accounts SET ' . implode(',', array_map(static fn (string $column): string => db_identifier($column) . '=?', $columns)) . ' WHERE acctid=?', true,
                [...array_map(static fn (string $column): mixed => $account[$column], $columns), $id]);
            self::assertSame($account, db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0]);
            db_query("DELETE FROM module_settings WHERE modulename='haberdasher'");
            foreach ($settings as $row) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['haberdasher', $row['setting'], $row['value']]);
            db_query("DELETE FROM module_userprefs WHERE modulename='haberdasher'");
            foreach ($prefs as $row) db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true, [$row['modulename'], $row['setting'], $row['userid'], $row['value']]);
            db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'spent % gold %hat.'", true, [$id]);
            $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = [];
            self::assertTrue(deactivate_module('haberdasher'));
        }
    }

    /** The fixture account with $gold, signed in, as the database holds it (resurrection_player_mutation() checks the two agree). */
    private static function hatCustomer(int $id, int $gold): void
    {
        db_query('UPDATE accounts SET gold=? WHERE acctid=?', true, [$gold, $id]);
        $GLOBALS['baseaccount'] = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $GLOBALS['session']['user'] = $GLOBALS['baseaccount'];
        $GLOBALS['session']['user']['loggedin'] = true;
        $GLOBALS['session']['loggedin'] = true;
        $GLOBALS['session']['bufflist'] = [];
        $GLOBALS['companions'] = [];
        $GLOBALS['buffreplacements'] = [];
        $GLOBALS['module_prefs'] = [];
    }

    /** [gold in the database, the hat's worth, its stored size] */
    private static function hatState(int $id): array
    {
        $GLOBALS['module_prefs'] = [];
        return [(int)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold'], haberdasher_worth($id), haberdasher_stored_size($id, true)];
    }

    public function testHaberdasherDeclaresItsSettingsSoTheFormReadsAndBoundsThem(): void
    {
        // 2.6's declarations, as the archive has them: the multiplier's "float" is a type the settings form refuses, so
        // 2.6's settings page could not open; " int" (a space before the type) reads as int, but unbounded, and a page
        // size of 0 had the customer list's pages loop for ever.
        try {
            \Resurrection\Http\SettingDescriptor::declare(['sizebase' => 'Hatsize multiplier: each level is the previous level times this,float|1.1']);
            self::fail('A float declaration was accepted.');
        } catch (\DomainException $error) { self::assertSame('Unsupported setting declaration.', $error->getMessage()); }
        $old = \Resurrection\Http\SettingDescriptor::declare(['perpage' => "Players to show per page in Deimos' Customer List, int|50"])['perpage'];
        self::assertSame(['int', -2147483647], [$old['type'], $old['min']]);
        self::assertFalse($old['bounded'] ?? false);
        // The port's: every one reads, with 2.6's labels and defaults, and the three that broke the size or the list are bounded.
        require_once 'modules/haberdasher.php';
        $schema = \Resurrection\Http\SettingDescriptor::declare(haberdasher_getmoduleinfo()['settings']);
        $read = array_map(static fn (array $setting): array => [$setting['label'], $setting['type'], $setting['default'], $setting['min'], $setting['max']], $schema);
        self::assertSame([
            'improvemin' => ['Minimum percent to improve hat', 'range', '10', 0.0, 100.0],
            'lowesthat' => ['Price for size 1 hat', 'int', '1000', 1, 2147483647],
            'sizebase' => ['Hatsize multiplier: each level is the previous level times this', 'floatrange', '1.1', 1.01, 10.0],
            'spendall' => ['Users can spend all their gold on their hat', 'bool', '0', -2147483647, 2147483647],
            'losepercent' => ['Percent of hat worth lost on DK (0 for off)', 'range', '0', 0.0, 100.0],
            'perpage' => ["Players to show per page in Deimos' Customer List", 'int', '50', 1, 2147483647],
        ], $read);
        self::assertSame([true, true], [$schema['lowesthat']['bounded'], $schema['perpage']['bounded']]);
        $info = haberdasher_getmoduleinfo();
        self::assertSame(["Deimos' Haberdashery", "`\$Red Yates", '2.6', 'Village', 'core_module'], [$info['name'], $info['author'], $info['version'], $info['category'], $info['download']]);
        self::assertSame(['Haberdasher User Preferences,title', 'hatgold' => "Player's hat is worth,int|0", 'hatsize' => "Player's hat is size,int|0",
            "Editing the size directly won't work as it's immediately recalculated based on worth.,note"], $info['prefs']);
        $this->haberdasher(function (): void {
            self::assertSame(['improvemin' => 10, 'lowesthat' => 1000, 'sizebase' => 1.1, 'spendall' => false, 'losepercent' => 0, 'perpage' => 50], haberdasher_settings());
            // A stored value its declaration refuses closes the shop rather than being guessed at.
            foreach (['perpage' => ['0', '-1', 'x'], 'lowesthat' => ['0', '1.5'], 'sizebase' => ['1', '11', 'x'], 'improvemin' => ['101'], 'losepercent' => ['-1']] as $setting => $values) {
                $kept = get_module_setting($setting, 'haberdasher');
                foreach ($values as $value) {
                    set_module_setting($setting, $value, 'haberdasher');
                    try { haberdasher_settings(); self::fail("$setting $value was read."); }
                    catch (\DomainException $error) { self::assertSame('Invalid haberdasher settings.', $error->getMessage(), "$setting $value"); }
                }
                set_module_setting($setting, $kept, 'haberdasher');
            }
            self::assertSame(50, haberdasher_settings()['perpage']);
        });
    }

    public function testHaberdasherBuysAndUpgradesInOneTransactionAndChangesNothingOnARefusal(): void
    {
        $this->haberdasher(function (int $id): void {
            $lines = static fn (): array => array_column(db_query("SELECT message FROM debuglog WHERE actor=? AND message LIKE 'spent % gold %hat.' ORDER BY id", true, [$id]), 'message');
            // 2.6's refusals in the story change nothing: no gold, more than the player has, less than the starting price.
            self::hatCustomer($id, 0);
            self::assertSame('nogold', haberdasher_purchase('buy', 1000)['result']);
            self::hatCustomer($id, 5000);
            self::assertSame('toomuch', haberdasher_purchase('buy', 5001)['result']);
            $refused = haberdasher_purchase('buy', 999);
            self::assertSame(['toolittle', 1000], [$refused['result'], $refused['starting']]);
            self::assertSame([5000, 0, 0], self::hatState($id));
            self::assertSame(5000, (int)$GLOBALS['session']['user']['gold']);
            // Without "spend all", 0 is no amount, and the purchase is refused.
            try { haberdasher_purchase('buy', 0); self::fail('An amount of 0 was accepted.'); }
            catch (\DomainException $error) { self::assertNotSame(2600, $error->getCode()); }
            // A buy at the starting price: the gold is taken and the size 1 hat made together.
            $bought = haberdasher_purchase('buy', 1000);
            self::assertSame(['bought', 1000, 1, 1000], [$bought['result'], $bought['amount'], $bought['size'], $bought['worth']]);
            self::assertSame([4000, 1000, 1], self::hatState($id));
            self::assertSame(4000, (int)$GLOBALS['session']['user']['gold']);
            // A second buy is refused: 2.6 took the gold again and replaced the hat.
            try { haberdasher_purchase('buy', 2000); self::fail('A second hat was bought.'); }
            catch (\DomainException $error) {
                self::assertSame([2600, 'You did not buy a hat: you already have one. Nothing was changed.'], [$error->getCode(), $error->getMessage()]);
            }
            self::assertSame([4000, 1000, 1], self::hatState($id));
            // An upgrade below the improve percent (10 percent of the hat's 1000) is told in the story; at more, the hat grows.
            $refused = haberdasher_purchase('upgrade', 99);
            self::assertSame(['toolittle', 10], [$refused['result'], $refused['improvemin']]);
            self::assertSame('toomuch', haberdasher_purchase('upgrade', 4001)['result']);
            $upgraded = haberdasher_purchase('upgrade', 1000);
            self::assertSame(['upgraded', 1000, 8, 2000], [$upgraded['result'], $upgraded['amount'], $upgraded['size'], $upgraded['worth']]);
            self::assertSame([3000, 2000, 8], self::hatState($id));
            // With "spend all" on, 0 spends every coin; then there is none to spend.
            set_module_setting('spendall', '1', 'haberdasher');
            $upgraded = haberdasher_purchase('upgrade', 0);
            self::assertSame(['upgraded', 3000, 17, 5000], [$upgraded['result'], $upgraded['amount'], $upgraded['size'], $upgraded['worth']]);
            self::assertSame([0, 5000, 17], self::hatState($id));
            self::assertSame('nogold', haberdasher_purchase('upgrade', 0)['result']);
            self::assertSame(['spent 1000 gold buying a hat.', 'spent 1000 gold upgrading their hat.', 'spent 3000 gold upgrading their hat.'], $lines());
            // An upgrade that would leave the hat below a starting price raised since it was bought: 2.6 took the gold
            // and threw the hat away.
            set_module_setting('lowesthat', '100000', 'haberdasher');
            self::hatCustomer($id, 50000);
            try { haberdasher_purchase('upgrade', 50000); self::fail('The hat was thrown away.'); }
            catch (\DomainException $error) {
                self::assertSame([2600, 'You did not upgrade your hat: it would still be worth less than 100000 gold, the price of the basic model. Nothing was changed.'], [$error->getCode(), $error->getMessage()]);
            }
            self::assertSame([50000, 5000, 17], self::hatState($id));
            set_module_setting('lowesthat', '1000', 'haberdasher');
            // A hat is worth at most 2147483647 gold (with no improve percent, so that a small upgrade reaches the check).
            set_module_pref('hatgold', 2147483000, 'haberdasher', $id);
            $size = haberdasher_sizecalc($id);
            set_module_setting('improvemin', '0', 'haberdasher');
            try { haberdasher_purchase('upgrade', 1000); self::fail('A worth past the column was accepted.'); }
            catch (\DomainException $error) {
                self::assertSame([2600, 'You did not upgrade your hat: a hat can be worth at most 2147483647 gold. Nothing was changed.'], [$error->getCode(), $error->getMessage()]);
            }
            self::assertSame([50000, 2147483000, $size], self::hatState($id));
            self::assertSame(['upgraded', 2147483647], [($top = haberdasher_purchase('upgrade', 647))['result'], $top['worth']]);
            self::assertSame([49353, 2147483647, $size], self::hatState($id));
            set_module_setting('improvemin', '10', 'haberdasher');
            // An upgrade with no hat is refused: 2.6 took the gold and kept no hat.
            db_query("DELETE FROM module_userprefs WHERE modulename='haberdasher' AND userid=?", true, [$id]);
            try { haberdasher_purchase('upgrade', 1000); self::fail('A hat was upgraded that did not exist.'); }
            catch (\DomainException $error) {
                self::assertSame([2600, 'You did not upgrade your hat: you do not have one. Nothing was changed.'], [$error->getCode(), $error->getMessage()]);
            }
            self::assertSame([49353, 0, 0], self::hatState($id));
            // A stored worth or size the game cannot read refuses the purchase and changes nothing.
            foreach (['hatgold' => ['-5', 'x', '1.5'], 'hatsize' => ['-1', 'x']] as $pref => $values) {
                foreach ($values as $value) {
                    db_query("DELETE FROM module_userprefs WHERE modulename='haberdasher' AND userid=?", true, [$id]);
                    set_module_pref($pref, $value, 'haberdasher', $id);
                    self::hatCustomer($id, 50000);
                    try { haberdasher_purchase('buy', 1000); self::fail("$pref $value was read."); }
                    catch (\DomainException $error) { self::assertNotSame(2600, $error->getCode(), "$pref $value"); }
                    self::assertSame(50000, (int)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold']);
                }
            }
            db_query("DELETE FROM module_userprefs WHERE modulename='haberdasher' AND userid=?", true, [$id]);
            // A failure after the gold is taken undoes the whole purchase: the gold, the worth and the debug log line
            // together. A retry then buys the hat once.
            self::hatCustomer($id, 5000);
            $before = $lines();
            db_query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_mt26_hat CHECK (modulename <> 'haberdasher' OR setting <> 'hatsize' OR value <> '8')");
            try {
                try { haberdasher_purchase('buy', 2000); self::fail('The failure was hidden.'); }
                catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
            } finally { db_query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_mt26_hat'); }
            self::assertSame([5000, 0, 0], self::hatState($id));
            self::assertSame(5000, (int)$GLOBALS['session']['user']['gold']);
            self::assertSame($before, $lines());
            self::assertSame([['bought', 8], ['upgraded', 9]], [[($retry = haberdasher_purchase('buy', 2000))['result'], $retry['size']],
                [($retry = haberdasher_purchase('upgrade', 200))['result'], $retry['size']]]);
            self::assertSame([2800, 2200, 9], self::hatState($id));
            // Closed: turned off, or the player dead.
            db_query("UPDATE modules SET active=0 WHERE modulename='haberdasher'");
            try { haberdasher_purchase('upgrade', 1000); self::fail('A closed shop sold a hat.'); }
            catch (\DomainException $error) { self::assertSame('The haberdashery is closed.', $error->getMessage()); }
            db_query("UPDATE modules SET active=1 WHERE modulename='haberdasher'");
            db_query('UPDATE accounts SET alive=0 WHERE acctid=?', true, [$id]);
            try {
                self::hatCustomer($id, 2800);
                try { haberdasher_purchase('upgrade', 1000); self::fail('The dead bought a hat.'); }
                catch (\DomainException $error) { self::assertSame('The haberdashery is closed.', $error->getMessage()); }
            } finally { db_query('UPDATE accounts SET alive=1 WHERE acctid=?', true, [$id]); }
            self::assertSame([2800, 2200, 9], self::hatState($id));
        });
    }

    public function testHaberdasherTakesWholeNumbersOfGoldOnly(): void
    {
        require_once 'modules/haberdasher.php';
        // Whole numbers from 1; with "spend all" on, 0 or nothing too, which mean every coin (0). 2.6 read abs((int)),
        // so "-500" bought a hat for 500 and "1e3" one for 1.
        foreach ([[['amount' => '1000'], false, 1000], [['amount' => '1'], false, 1], [['amount' => '2147483647'], false, 2147483647],
                  [['amount' => '1000'], true, 1000], [['amount' => '0'], true, 0], [['amount' => ''], true, 0], [[], true, 0]] as [$post, $spendall, $expected]) {
            self::assertSame($expected, haberdasher_amount($post, $spendall), var_export($post, true));
        }
        foreach ([[['amount' => ''], false], [[], false], [['amount' => '0'], false], [['amount' => '-500'], false], [['amount' => '-500'], true],
                  [['amount' => '1.5'], true], [['amount' => '1e3'], true], [['amount' => ' 5'], true], [['amount' => '5 '], true], [['amount' => '05'], true],
                  [['amount' => 'abc'], true], [['amount' => ['5']], true], [['amount' => '99999999999999999999'], true]] as [$post, $spendall]) {
            try { haberdasher_amount($post, $spendall); self::fail('Accepted ' . var_export($post, true)); }
            catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
        }
    }

    public function testHaberdasherCustomerListPagesTheBioLineAndTheMarketStreetLink(): void
    {
        require_once 'lib/accounts.php';
        $this->haberdasher(function (int $id): void {
            self::assertSame([], db_query("SELECT userid FROM module_userprefs WHERE modulename='haberdasher' AND setting='hatsize' AND value>0"), 'Fixture invalid: a hat is on the list.');
            $hash = (string)db_query('SELECT password FROM accounts WHERE acctid=?', true, [$id])[0]['password'];
            $accounts = [];
            try {
                foreach (['HatFixtureA' => '3', 'HatFixtureB' => '9', 'HatFixtureC' => '3'] as $login => $size) {
                    $accounts[$login] = resurrection_insert_account($login, $hash, '');
                    db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true, ['haberdasher', 'hatsize', $accounts[$login], $size]);
                }
                // A size of 0 is no hat, and is not listed.
                db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true, ['haberdasher', 'hatsize', $id, '0']);
                $name = static fn (string $login): string => (string)db_query('SELECT name FROM accounts WHERE login=?', true, [$login])[0]['name'];
                $rows = static fn (array $list): array => array_map(static fn (array $row): string => $row['name'] . ':' . (string)(int)$row['hatsize'], $list['rows']);
                // Biggest first, then the older account; two to a page.
                $first = haberdasher_listing(1, 2);
                self::assertSame([3, 1, 0], [$first['total'], $first['page'], $first['offset']]);
                self::assertSame([$name('HatFixtureB') . ':9', $name('HatFixtureA') . ':3'], $rows($first));
                $second = haberdasher_listing(2, 2);
                self::assertSame([3, 2, 2], [$second['total'], $second['page'], $second['offset']]);
                self::assertSame([$name('HatFixtureC') . ':3'], $rows($second));
                // A page past the last shows the last; 2.6 showed an empty table.
                self::assertSame($second, haberdasher_listing(7, 2));
                self::assertSame([3, 1, 0, 3], [...array_values(array_slice(haberdasher_listing(1, 50), 0, 3)), count(haberdasher_listing(1, 50)['rows'])]);
                foreach ([[0, 2], [-1, 2], [1, 0]] as [$page, $perpage]) {
                    try { haberdasher_listing($page, $perpage); self::fail("Page $page of $perpage was read."); }
                    catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
                }
                // The bio line: a size the game can read, and only a hat.
                foreach ([$accounts['HatFixtureB'] => 'Hat Size: 9', $id => null] as $who => $line) {
                    $GLOBALS['output'] = '';
                    modulehook('biostat', ['acctid' => $who], false, 'haberdasher');
                    $shown = trim(html_entity_decode(strip_tags((string)$GLOBALS['output']), ENT_QUOTES));
                    self::assertSame($line ?? '', $shown, (string)$who);
                }
                db_query("UPDATE module_userprefs SET value='x' WHERE modulename='haberdasher' AND setting='hatsize' AND userid=?", true, [$accounts['HatFixtureB']]);
                $GLOBALS['module_prefs'] = []; $GLOBALS['output'] = '';
                modulehook('biostat', ['acctid' => $accounts['HatFixtureB']], false, 'haberdasher');
                self::assertSame('', trim(strip_tags((string)$GLOBALS['output'])), 'a size the game cannot read is not shown');
            } finally {
                foreach ($accounts as $account) {
                    db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$account]);
                    db_query('DELETE FROM accounts WHERE acctid=?', true, [$account]);
                }
            }
            // The shop's link is on Market Street in the capital only (2.6 dropped the other villages).
            $capital = getsetting('villagename', LOCATION_FIELDS);
            foreach ([$capital => true, "O'Reilly \\ village" => false] as $location => $listed) {
                $GLOBALS['navbysection'] = []; $GLOBALS['navschema'] = [];
                $GLOBALS['session']['user']['location'] = $location;
                modulehook('village', ['marketnav' => 'Market Street', 'schemas' => ['marketnav' => 'village']], false, 'haberdasher');
                $navs = json_encode($GLOBALS['navbysection'], JSON_THROW_ON_ERROR);
                self::assertSame($listed, str_contains($navs, 'runmodule.php?module=haberdasher'), $location);
                self::assertSame($listed, str_contains($navs, 'Market Street'), $location);
            }
        });
    }

    public function testHaberdasherDragonKillKeepsOrBurnsTheHatAndTheUserEditorGetsText(): void
    {
        $this->haberdasher(function (int $id): void {
            $kill = static function (): string {
                $GLOBALS['output'] = '';
                modulehook('dragonkilltext', [], false, 'haberdasher');
                return trim(html_entity_decode(strip_tags((string)$GLOBALS['output']), ENT_QUOTES));
            };
            $hat = static function (int $worth) use ($id): void {
                set_module_pref('hatgold', $worth, 'haberdasher', $id);
                haberdasher_sizecalc($id);
            };
            $state = static function () use ($id): array { $GLOBALS['module_prefs'] = []; return [haberdasher_worth($id), haberdasher_stored_size($id, true)]; };
            // losepercent 0, the default: the hat is kept as it was, and nothing is said; a worth the game cannot read is
            // not read at all, as 2.6 did not read it then.
            $hat(5000);
            self::assertSame([5000, 17], $state());
            self::assertSame('', $kill());
            self::assertSame([5000, 17], $state());
            set_module_pref('hatgold', 'x', 'haberdasher', $id);
            self::assertSame('', $kill());
            // Above 0: the hat loses that share of its worth, rounded down, and its size is worked out again.
            set_module_setting('losepercent', '50', 'haberdasher');
            $hat(5001);
            self::assertSame("You find a hat nearby, somewhat burnt, but still wearable.", $kill());
            self::assertSame([2501, 10], $state());
            // At or below the starting price it is burnt and gone (2.6's "<="): 2000 less half is 1000, the price.
            $hat(2000);
            self::assertSame("You find a hat nearby, but it's too badly burnt to be worth wearing.", $kill());
            self::assertSame([0, 0], $state());
            // No hat: nothing happens.
            self::assertSame('', $kill());
            self::assertSame([0, 0], $state());
            // A worth the game cannot read, where it would be read, is left as it is and logged, and the kill goes on
            // (maintenance task 26's follow-up; the full kill is testHaberdasherNeverRefusesADragonKill...).
            set_module_pref('hatgold', 'x', 'haberdasher', $id);
            $logged = self::failureLines(static function () use ($kill): void { self::assertSame('', $kill()); });
            self::assertSame([self::haberdasherFailure("if (\$worth === false) throw new DomainException('Invalid hat worth.');")], $logged);
            self::assertSame('x', self::rawHat($id)['hatgold']);
            set_module_pref('hatgold', 0, 'haberdasher', $id);
            // The user editor (resurrection_user_module_save()) checks what validateprefs returns as text: the size the
            // worth gives, and no worth below the starting price, as 2.6 worked them out.
            $validate = static fn (array $args): array => modulehook('validateprefs', $args, true, 'haberdasher');
            self::assertSame(['hatgold' => '5000', 'hatsize' => '17'], $validate(['hatgold' => '5000', 'hatsize' => '1']));
            self::assertSame(['hatgold' => '1000', 'hatsize' => '1'], $validate(['hatgold' => '1000', 'hatsize' => '0']));
            self::assertSame(['hatgold' => '0', 'hatsize' => '0'], $validate(['hatgold' => '999', 'hatsize' => '3']));
            self::assertSame(['hatgold' => '0', 'hatsize' => '0'], $validate(['hatgold' => '-5', 'hatsize' => '3']));
            // Only a numeric size is worked out, and only with a worth, as in 2.6.
            self::assertSame(['hatgold' => '5000', 'hatsize' => 'x'], $validate(['hatgold' => '5000', 'hatsize' => 'x']));
            self::assertSame(['hatsize' => '4'], $validate(['hatsize' => '4']));
            // Settings the game cannot read: the editor is told, and the hat is not changed.
            set_module_setting('sizebase', 'x', 'haberdasher');
            self::assertSame("Deimos' Haberdashery's settings cannot be read, so the hat was not changed.", $validate(['hatgold' => '5000', 'hatsize' => '1'])['validation_error'] ?? null);
        });
    }

    /**
     * Maintenance task 26's follow-up: the haberdashery never refuses a Dragon kill. Its dragonkilltext hook runs inside
     * the Dragon's own transaction (lib/dragon_outcomes.php), where a DomainException undid the kill for every player
     * (dragon.php answered "Dragon state changed or is unavailable. Nothing was changed."). Settings the game cannot
     * read, stored directly as the settings form cannot store them, now leave the hat exactly as it is, write one
     * failure line with no player value in it, and the kill completes. At 1ec423c each kill here threw "Invalid
     * haberdasher settings." and the Dragon was not slain.
     */
    public function testHaberdasherNeverRefusesADragonKillOverSettingsTheGameCannotRead(): void
    {
        $this->haberdasher(function (int $id): void {
            set_module_setting('losepercent', '50', 'haberdasher');
            set_module_pref('hatgold', 5000, 'haberdasher', $id);
            haberdasher_sizecalc($id);
            self::assertSame(['hatgold' => '5000', 'hatsize' => '17'], self::rawHat($id));
            // A multiplier the form refuses, and a loss percent it refuses: each is read before the hat is touched.
            foreach (['sizebase' => 'x', 'losepercent' => 'x'] as $setting => $value) {
                $kept = get_module_setting($setting, 'haberdasher');
                set_module_setting($setting, $value, 'haberdasher');
                $kills = (int)db_query('SELECT dragonkills FROM accounts WHERE acctid=?', true, [$id])[0]['dragonkills'];
                $logged = self::failureLines(static function () use ($id): void { self::dragonKill($id); });
                self::assertSame($kills + 1, (int)db_query('SELECT dragonkills FROM accounts WHERE acctid=?', true, [$id])[0]['dragonkills'], "$setting $value");
                self::assertSame(['hatgold' => '5000', 'hatsize' => '17'], self::rawHat($id), "$setting $value");
                self::assertSame([self::haberdasherFailure("throw new DomainException('Invalid haberdasher settings.', 0, \$error);")], $logged, "$setting $value");
                self::assertStringNotContainsString('5000', $logged[0]);
                set_module_setting($setting, $kept, 'haberdasher');
            }
            // Settings it can read: the kill burns the hat as before (half of 5001, rounded down, is lost).
            set_module_pref('hatgold', 5001, 'haberdasher', $id);
            $logged = self::failureLines(static function () use ($id): void {
                self::assertStringContainsString('You find a hat nearby, somewhat burnt, but still wearable.', self::dragonKill($id));
            });
            self::assertSame([], $logged);
            self::assertSame(['hatgold' => '2501', 'hatsize' => '10'], self::rawHat($id));
        });
    }

    /**
     * Maintenance task 26's follow-up: with a loss percent above 0, a hat's worth the game cannot read leaves the hat as
     * it is, is logged, and the kill completes. At 1ec423c the kill threw "Invalid hat worth." and was undone.
     */
    public function testHaberdasherNeverRefusesADragonKillOverAHatWorthTheGameCannotRead(): void
    {
        $this->haberdasher(function (int $id): void {
            set_module_setting('losepercent', '50', 'haberdasher');
            set_module_pref('hatgold', 'x', 'haberdasher', $id);
            set_module_pref('hatsize', 17, 'haberdasher', $id);
            $kills = (int)db_query('SELECT dragonkills FROM accounts WHERE acctid=?', true, [$id])[0]['dragonkills'];
            $logged = self::failureLines(static function () use ($id): void {
                self::assertStringNotContainsString('You find a hat nearby', self::dragonKill($id));
            });
            self::assertSame($kills + 1, (int)db_query('SELECT dragonkills FROM accounts WHERE acctid=?', true, [$id])[0]['dragonkills']);
            self::assertSame(['hatgold' => 'x', 'hatsize' => '17'], self::rawHat($id));
            self::assertSame([self::haberdasherFailure("if (\$worth === false) throw new DomainException('Invalid hat worth.');")], $logged);
        });
    }

    /**
     * A real Dragon kill for the fixture account, as dragon.php runs it: resurrection_dragon_complete() inside
     * resurrection_player_mutation(), with the session hydrated as lib/forcednavigation.php hydrates it. Returns the
     * page's text. The news and debug log lines the kill writes are removed; haberdasher() puts the account back.
     */
    private static function dragonKill(int $id): string
    {
        // The name and title helpers load the database wrapper, which installs the application's error handler once.
        $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
        foreach (['dragon_outcomes', 'names', 'titles'] as $library) require_once 'lib/' . $library . '.php';
        if ($installs) restore_error_handler();
        self::hatCustomer($id, 100);
        $user = &$GLOBALS['session']['user'];
        $GLOBALS['session']['bufflist'] = \Resurrection\Game\BuffState::read($user['bufflist'], $user);
        $GLOBALS['companions'] = \Resurrection\Game\CompanionState::read($user['companions']);
        $user['dragonpoints'] = \Resurrection\Game\DragonPointState::history($user['dragonpoints']);
        $user['prefs'] = \Resurrection\Security\PreferenceState::read($user['prefs']);
        unset($user);
        $news = (int)(db_query('SELECT MAX(newsid) AS id FROM news')[0]['id'] ?? 0);
        $debug = (int)(db_query('SELECT MAX(id) AS id FROM debuglog')[0]['id'] ?? 0);
        $GLOBALS['output'] = '';
        try {
            resurrection_player_mutation(static function (): void { resurrection_dragon_complete(false); });
            return trim(html_entity_decode(strip_tags((string)$GLOBALS['output']), ENT_QUOTES));
        } finally {
            db_query('DELETE FROM news WHERE newsid>? AND accountid=?', true, [$news, $id]);
            db_query("DELETE FROM debuglog WHERE id>? AND actor=? AND message LIKE 'slew the dragon%'", true, [$debug, $id]);
            $GLOBALS['output'] = '';
        }
    }

    /** The hat's preferences as the database holds them, unread. */
    private static function rawHat(int $id): array
    {
        $rows = db_query("SELECT setting,value FROM module_userprefs WHERE modulename='haberdasher' AND userid=? AND setting IN ('hatgold','hatsize') ORDER BY setting", true, [$id]);
        return array_column($rows, 'value', 'setting');
    }

    /**
     * The lines FailureLog::record() writes while $run runs, from a log file of its own.
     * @return list<string>
     */
    private static function failureLines(\Closure $run): array
    {
        $log = (string)tempnam(sys_get_temp_dir(), 'rz-haberdasher-');
        $saved = ini_set('error_log', $log);
        try {
            $run();
            $lines = (array)file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        } finally {
            ini_set('error_log', (string)$saved);
            @unlink($log);
        }
        // error_log() to a file starts each line with a date in brackets; the line itself follows it.
        return array_values(array_map(static fn (string $line): string => (string)preg_replace('/^\[[^\]]*\] /', '', $line), $lines));
    }

    /** The failure line for the DomainException the haberdasher throws at $statement, its one line in the module. */
    private static function haberdasherFailure(string $statement): string
    {
        $source = (string)file_get_contents('modules/haberdasher.php');
        $lines = array_keys(array_filter(explode("\n", $source), static fn (string $line): bool => str_contains($line, $statement)));
        self::assertCount(1, $lines, $statement);
        $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? 'cli')));
        return 'Resurrection: ' . preg_replace('/[^A-Za-z0-9_.\/\\\\-]/', '?', $page) . ' failed: DomainException at modules/haberdasher.php:' . ($lines[0] + 1);
    }

    /**
     * Maintenance task 22 (docs/MAINT22-20261204.md; task 21's "found, not changed" item 4): a buff text holding a word in
     * angle brackets, such as a name with <b>, no longer stops the page. calculate_buff_fields(), which page_header()
     * runs on every page, keeps such a text as written, works out the buff's other fields as before and writes one debug
     * log line naming the buff, once; the page's end puts the expressions back and the next page works them out again
     * without a second line. A number field the game cannot read never gets that far: the buff schema refuses it first.
     * At 8750686 the name's <b> threw "Unsupported game expression." and every page stopped.
     */
    public function testABuffTextHoldingAWordInAngleBracketsKeepsItsTextAndTheBuffWorks(): void
    {
        $acctid = (int)$GLOBALS['session']['user']['acctid'];
        $lines = static fn (): array => array_column(db_query("SELECT message FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%' ORDER BY id", true, [$acctid]), 'message');
        db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%'", true, [$acctid]);
        $GLOBALS['session']['user']['defense'] = 10;
        $GLOBALS['session']['user']['level'] = 5;
        $expression = '(<defense>?(1+((1+floor(<level>/5))/<defense>)):0)';
        $GLOBALS['session']['bufflist'] = ['mt22' => ['name' => '`!Holy Shield <b>bold</b>', 'rounds' => 3, 'defmod' => $expression,
            'roundmsg' => 'The shield <glows>.', 'wearoff' => 'The shield fades.', 'schema' => 'module-test']];
        try {
            calculate_buff_fields();
            $buff = $GLOBALS['session']['bufflist']['mt22'];
            self::assertSame('`!Holy Shield <b>bold</b>', $buff['name']);
            self::assertSame('The shield <glows>.', $buff['roundmsg']);
            self::assertSame('The shield fades.', $buff['wearoff']);
            self::assertEqualsWithDelta(1.2, $buff['defmod'], 1e-9);
            self::assertTrue($buff['fields_calculated']);
            self::assertSame(['Buff mt22 (Holy Shield <b>bold</b>): a text holding a word in angle brackets, kept as written: name, roundmsg.'], $lines());
            restore_buff_fields();
            self::assertSame($expression, $GLOBALS['session']['bufflist']['mt22']['defmod']);
            self::assertArrayNotHasKey('fields_calculated', $GLOBALS['session']['bufflist']['mt22']);
            calculate_buff_fields();
            self::assertEqualsWithDelta(1.2, $GLOBALS['session']['bufflist']['mt22']['defmod'], 1e-9);
            self::assertCount(1, $lines());
            // A number field holding an expression the game cannot read is refused by the schema, before any field.
            restore_buff_fields();
            $GLOBALS['session']['bufflist'] = ['mt22n' => ['name' => 'Odd', 'rounds' => 1, 'atkmod' => '<b>']];
            try {
                calculate_buff_fields();
                self::fail('A number the game cannot read was accepted.');
            } catch (\DomainException $error) {
                self::assertSame('Unsupported game expression.', $error->getMessage());
            }
        } finally {
            restore_buff_fields();
            $GLOBALS['session']['bufflist'] = [];
            db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'Buff mt22%'", true, [$acctid]);
        }
    }

}
