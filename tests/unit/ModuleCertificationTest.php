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
            // What it says is its answer since maintenance task 64, shown once the event is saved.
            self::assertSame('Crushed Under a Ton of Rock',$GLOBALS['resurrection_event']['end']['headline']);
            self::assertStringContainsString('crushed under a ton of rock',implode("\n",$GLOBALS['resurrection_event']['end']['lines']));
        } finally {
            mt_srand(); $_GET=[];
            set_module_setting('percentgoldloss',$goldLoss,'goldmine');
            set_module_setting('percentgemloss',$gemLoss,'goldmine');
            set_module_setting('minedeathchance',$chance,'racehuman');
            deactivate_module('goldmine'); deactivate_module('racehuman');
        }
    }

    /** The record beside docs/BUNDLED-MODULE-CERTIFICATION.md lists each module's hooks as its install registers them (maintenance task 89b: the board's lacked bioactions). */
    public function testTheRecordListsTheHooksEachModuleRegisters(): void
    {
        $record = json_decode((string)file_get_contents('docs/BUNDLED-MODULE-CERTIFICATION.json'), true, 512, JSON_THROW_ON_ERROR);
        $line = static fn (array $hook): string => implode(' | ', [$hook['location'], $hook['callback'], (int)$hook['priority'], $hook['whenactive']]);
        $listed = $registered = [];
        foreach ($record['modules'] as $module) {
            $listed[$module['module']] = array_map($line, $module['hook_registrations']);
            $registered[$module['module']] = array_map($line, db_query('SELECT location,`function` AS callback,priority,whenactive FROM module_hooks WHERE modulename=?', true, [$module['module']]));
            sort($listed[$module['module']]);
            sort($registered[$module['module']]);
        }
        self::assertCount(29, $listed);
        self::assertSame($registered, $listed);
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
        // All 29 bundled modules active together (maintenance task 26 added Deimos' Haberdashery to 1.1.2's 24,
        // maintenance task 28 Multiple Cities, maintenance task 31 Thornquill's Gallery, maintenance task 87 The Lodge's Book, and maintenance task 39 The
        // Crier's Board).
        self::assertSame('29', db_query('SELECT COUNT(*) AS n FROM modules WHERE active=1')[0]['n']);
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
            // Each hook tells its own line and nothing else; the page gives it its form (maintenance task 51,
            // lib/newday_page.php; test_new_day_http.py holds the forms).
            foreach (['Killing a lot of woodland creatures', 'Dabbling in mystical forces', 'Stealing from the rich and giving to yourself'] as $line) {
                self::assertSame(1, substr_count($GLOBALS['output'], $line));
            }
            self::assertStringNotContainsString('<form', $GLOBALS['output']);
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
                // The story alone; the page gives it its form (maintenance task 51).
                self::assertStringContainsString(get_module_setting('villagename', $module), $GLOBALS['output']);
                self::assertStringNotContainsString('<form', $GLOBALS['output']);
                modulehook('setrace', [], false, $module);
                $old = get_module_setting('villagename', $module);
                $new = "O'Reilly \\ village 🐉";
                db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [$old, $GLOBALS['session']['user']['acctid']]);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$old,'new'=>$new], false, $module);
                self::assertSame($new, db_query('SELECT location FROM accounts WHERE acctid=?', true, [$GLOBALS['session']['user']['acctid']])[0]['location']);
                modulehook('changesetting', ['setting'=>'villagename','module'=>$module,'old'=>$new,'new'=>$old], false, $module);
                // With Multiple Cities on (bundled since maintenance task 28, and on here with every bundled module), each
                // race's village is a place and a forest location; 1.1.2 shipped the race modules without it, and these
                // were empty.
                self::assertSame([$old=>'village-' . $race], modulehook('validlocation', [], false, $module));
                self::assertSame([$old=>'village-' . $race], modulehook('validforestloc', [], false, $module));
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

    /**
     * Maintenance task 66: a worth that is exactly a step is that step's size (2.6 divided two logarithms and landed a hair
     * under: 1,100 gold at 1,000 and 1.1 was size 1), and the least upgrade is the smallest whole amount that reaches the
     * percentage (2.6 refused 77 as under 7 percent of 1,100).
     */
    public function testHaberdasherSizesEachStepExactlyAndTakesTheSmallestLeastUpgrade(): void
    {
        $this->haberdasher(function (int $id): void {
            foreach ([[1000, 11, 10], [500, 21, 20], [300, 6, 5]] as [$start, $num, $den]) {
                $settings = ['lowesthat'=>$start, 'sizebase'=>$num / $den] + haberdasher_settings();
                // Exact whole-number arithmetic: size n once the worth reaches start * (num/den)^(n-1).
                $size = static function (int $gold) use ($start, $num, $den): int {
                    for ($n = 0; $n < 12 && $start * $num ** $n <= $gold * $den ** $n; $n++);
                    return $n;
                };
                for ($k = 0; $k < 10; $k++) {
                    $step = intdiv($start * $num ** $k + $den ** $k - 1, $den ** $k);
                    foreach ([$step, $step - 1] as $gold) self::assertSame($size($gold), haberdasher_rawsizecalc($gold, $settings), "$gold at $start and $num/$den");
                }
            }
            foreach ([7=>77, 10=>110, 33=>363] as $percent=>$least) {
                self::assertSame($least, haberdasher_least('upgrade', 1100, ['improvemin'=>$percent] + haberdasher_settings()), "$percent percent of 1100");
            }
            self::assertSame(1000, haberdasher_least('buy', 0, haberdasher_settings()));
            set_module_setting('improvemin', '7', 'haberdasher');
            set_module_pref('hatgold', 1100, 'haberdasher', $id);
            set_module_pref('hatsize', 2, 'haberdasher', $id);
            self::hatCustomer($id, 100);
            self::assertSame('toolittle', haberdasher_purchase('upgrade', 76)['result']);
            $upgraded = haberdasher_purchase('upgrade', 77);
            self::assertSame(['upgraded', 1177, 2], [$upgraded['result'], $upgraded['worth'], $upgraded['size']]);
            self::assertSame([23, 1177, 2], self::hatState($id));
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
                foreach ([$accounts['HatFixtureB'] => 'Hat size: 9', $id => null] as $who => $line) {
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
     * words the kill gives the speech page. The news and debug log lines the kill writes are removed; haberdasher() puts the account back.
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
            $kill = [];
            resurrection_player_mutation(static function () use (&$kill): void { $kill = resurrection_dragon_complete(false); });
            // The kill hands its words to the speech page (maintenance task 63): the tale, what the hooks printed and the rest.
            $said = implode("\n", [...$kill['tale'], $kill['between'], ...$kill['woke'], $kill['heard'], ...$kill['lines'], $kill['granted']]);
            self::assertStringContainsString('You wake up in the midst of some trees.', $said);
            return trim(html_entity_decode(strip_tags($said), ENT_QUOTES));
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
     * Maintenance task 22 (docs/history/maintenance/MAINT22-20261204.md; task 21's "found, not changed" item 4): a buff text holding a word in
     * angle brackets, such as a name with <b>, no longer stops the page. calculate_buff_fields(), which page_header()
     * runs on every page, keeps such a text as written, works out the buff's other fields as before and writes one debug
     * log line naming the buff, once; the page's end puts the expressions back and the next page works them out again
     * without a second line. A number field the game cannot read never gets that far: the buff schema refuses it first.
     * At 8750686 the name's <b> threw "Unsupported game expression." and every page stopped.
     */
    /**
     * Multiple Cities (maintenance task 28, the second module admitted from the archive), active with the Dwarf and Human
     * race modules, whose villages (Qexelcrag and Romar) are the places a trip goes, run as $test with the fixture
     * account's id. The account, every account's location, the module's settings, preferences and object preferences,
     * the debug log lines its hooks wrote and the three modules' states are put back after, as every other test here
     * leaves the bundled modules.
     * @param \Closure(int): void $test
     */
    private function cities(\Closure $test): void
    {
        $session = $GLOBALS['session'];
        $id = (int)$session['user']['acctid'];
        $account = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $locations = db_query('SELECT acctid,location FROM accounts');
        $kept = [];
        foreach (['module_settings', 'module_userprefs', 'module_objprefs'] as $table) $kept[$table] = db_query('SELECT * FROM ' . db_identifier($table) . " WHERE modulename='cities'");
        $active = array_column(db_query("SELECT modulename,active FROM modules WHERE modulename IN ('cities','racedwarf','racehuman')"), 'active', 'modulename');
        foreach (['cities', 'racedwarf', 'racehuman'] as $module) { self::assertTrue(activate_module($module)); self::assertTrue(injectmodule($module)); }
        $GLOBALS['module_prefs'] = []; $GLOBALS['module_settings'] = []; $GLOBALS['module_objprefs'] = [];
        $GLOBALS['session']['user']['location'] = getsetting('villagename', LOCATION_FIELDS);
        try {
            $test($id);
        } finally {
            $GLOBALS['session'] = $session;
            $columns = array_diff(array_keys($account), ['acctid']);
            db_query('UPDATE accounts SET ' . implode(',', array_map(static fn (string $column): string => db_identifier($column) . '=?', $columns)) . ' WHERE acctid=?', true,
                [...array_map(static fn (string $column): mixed => $account[$column], $columns), $id]);
            foreach ($locations as $row) db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [$row['location'], $row['acctid']]);
            foreach ($kept as $table => $rows) {
                db_query('DELETE FROM ' . db_identifier($table) . " WHERE modulename='cities'");
                foreach ($rows as $row) db_query('INSERT INTO ' . db_identifier($table) . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES ('
                    . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            }
            db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'Lost % because of being truant from master.'", true, [$id]);
            foreach ($active as $module => $state) if ((int)$state === 0) self::assertTrue(deactivate_module($module));
            $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = []; $GLOBALS['module_objprefs'] = [];
        }
    }

    /** The links villagetext blocks for the player at $location with the home city $home, and the hook's arguments. */
    /**
     * The navs the village text blocks at $location for a character whose home is $home, and the text's arguments: Cities'
     * hook alone, or with $only false every active module's, in the order the game runs them.
     */
    private static function citiesVillage(string $location, string $home, string|false $only = 'cities'): array
    {
        $GLOBALS['session']['user']['location'] = $location;
        set_module_pref('homecity', $home, 'cities');
        $GLOBALS['blockednavs'] = ['blockpartial'=>[], 'unblockpartial'=>[], 'blockfull'=>[], 'unblockfull'=>[]];
        $args = modulehook('villagetext', ['text'=>'', 'schemas'=>[]], false, $only);
        $blocked = array_keys($GLOBALS['blockednavs']['blockfull']);
        sort($blocked);
        return [$blocked, $args];
    }

    public function testCitiesKeepsItsInfoHooksSettingsAndTheirPair(): void
    {
        require_once 'modules/cities.php';
        require_once 'lib/module_manager.php';
        $info = cities_getmoduleinfo();
        // 1.0's, as the archive has them (its file, sha256 61cb3afe...f2ff4d9, is named in the module's own comment).
        self::assertSame(['Multiple Cities', '1.0', 'Eric Stevens', 'Village', 'core_module', true, true],
            [$info['name'], $info['version'], $info['author'], $info['category'], $info['download'], $info['allowanonymous'], $info['override_forced_nav']]);
        self::assertSame(['Cities Settings,title', 'allowance'=>'Daily Travel Allowance,int|3', 'coward'=>'Penalise Cowardice for running away?,bool|1',
            'travelspecialchance'=>'Chance for a special during travel,int|7', 'safechance'=>'Chance to be waylaid on a safe trip,range,1,100,1|50',
            'dangerchance'=>'Chance to be waylaid on a dangerous trip,range,1,100,1|66'], $info['settings']);
        self::assertSame(['Cities User Preferences,title', 'traveltoday'=>'How many times did they travel today?,int|0', 'homecity'=>"User's current home city.|"], $info['prefs']);
        self::assertSame(['Cities Mount Preferences,title', 'extratravel'=>'How many free travels does this mount give?,int|0'], $info['prefs-mounts']);
        self::assertSame(['Cities Drink Preferences,title', 'servedcapital'=>'Is this drink served in the capital?,bool|1'], $info['prefs-drinks']);
        self::assertStringContainsString('61cb3afe1d7035c19bc49da109b2c8c25d80bed601dd7ae1dfa9c50e1f2ff4d9', (string)file_get_contents('modules/cities.php'));
        self::assertSame('1.0', resurrection_bundled_module_versions()['cities']);
        self::assertContains('cities', resurrection_bundled_modules());
        self::assertNotContains('cities', resurrection_recommended_modules());
        // Its 14 hooks, as 1.0 adds them, villagenav (maintenance task 42) and scene (maintenance task 44), and no event
        // of its own.
        self::assertSame(['camplocs', 'charstats', 'cities-usetravel', 'count-travels', 'drinks-check', 'faq-toc', 'master-autochallenge', 'mountfeatures',
            'newday', 'scene', 'stablelocs', 'travel', 'validatesettings', 'village', 'villagenav', 'villagetext'],
            array_column(db_query("SELECT location FROM module_hooks WHERE modulename='cities' ORDER BY location"), 'location'));
        self::assertSame([], db_query("SELECT event_type FROM module_event_hooks WHERE modulename='cities'"));
        // The settings form reads every setting, with 1.0's labels and defaults.
        $schema = \Resurrection\Http\SettingDescriptor::declare($info['settings']);
        self::assertSame(['allowance'=>['int','3'], 'coward'=>['bool','1'], 'travelspecialchance'=>['int','7'], 'safechance'=>['range','50'], 'dangerchance'=>['range','66']],
            array_map(static fn (array $setting): array => [$setting['type'], $setting['default']], $schema));
        // 1.0's validatesettings refused a danger chance below the safe chance; the settings form no longer runs that
        // hook, and refuses the same save itself, as a pair. The hook's own check is kept as 1.0 wrote it.
        require_once 'lib/typed_editor.php';
        self::assertSame([['safechance', 'dangerchance']], resurrection_settings_pairs('cities'));
        foreach ([['50', '66'], ['50', '50'], ['1', '100']] as [$safe, $danger]) {
            resurrection_settings_rules('cities', $schema, ['safechance'=>$safe, 'dangerchance'=>$danger]);
        }
        try { resurrection_settings_rules('cities', $schema, ['safechance'=>'67', 'dangerchance'=>'66']); self::fail('A danger chance below the safe chance was accepted.'); }
        catch (\DomainException $error) { self::assertSame('Reversed range.', $error->getMessage()); }
        self::assertSame('Danger chance must be equal to or greater than the safe chance.',
            cities_dohook('validatesettings', ['safechance'=>67, 'dangerchance'=>66])['validation_error']);
        self::assertArrayNotHasKey('validation_error', cities_dohook('validatesettings', ['safechance'=>66, 'dangerchance'=>66]));
        // The uninstall question names what its own step does (lib/module_manager.php).
        self::assertSame('cities', RESURRECTION_MODULE_UNINSTALL_STEPS['cities']);
    }

    /**
     * Maintenance task 44: Cities answers the scene hook on its own pages only: the travel page's scene, or the road's
     * once a road page says so (cities_road_scene()). Signed out (home.php asks the hook too) it says nothing and reads
     * nothing of the player.
     */
    public function testCitiesNamesTheTravelPagesAndTheRoadsScenes(): void
    {
        require_once 'modules/cities.php';
        $this->cities(function (int $id): void {
            $asked = static fn (string $script, string $module): array => (function () use ($script, $module): array {
                $_GET = $module === '' ? [] : ['module' => $module];
                return modulehook('scene', ['script' => $script, 'scene' => 'fallback', 'alt' => 'x'], false, 'cities');
            })();
            $get = $_GET;
            try {
                cities_road_scene(false);
                self::assertSame('travel', $asked('runmodule.php', 'cities')['scene']);
                cities_road_scene(true);
                self::assertSame('road', $asked('runmodule.php', 'cities')['scene']);
                foreach ([['runmodule.php', 'gallery'], ['runmodule.php', ''], ['village.php', 'cities'], ['home.php', '']] as [$script, $module]) {
                    self::assertSame(['script' => $script, 'scene' => 'fallback', 'alt' => 'x'], $asked($script, $module), "$script $module");
                }
                // Signed out: no PHP message, and the arguments unchanged.
                $session = $GLOBALS['session'];
                // As common.php leaves a signed-out visitor's session.
                $GLOBALS['session'] = ['loggedin' => false, 'user' => ['loggedin' => false, 'superuser' => 0]];
                set_error_handler(static function (int $level, string $message, string $file, int $line): bool { throw new \ErrorException($message, 0, $level, $file, $line); });
                try {
                    self::assertSame(['script' => 'home.php', 'scene' => 'village', 'alt' => 'x'],
                        modulehook('scene', ['script' => 'home.php', 'scene' => 'village', 'alt' => 'x'], false, 'cities'));
                } finally {
                    restore_error_handler();
                    $GLOBALS['session'] = $session;
                }
            } finally {
                cities_road_scene(false);
                $_GET = $get;
            }
        });
    }

    public function testCitiesVillageNavigationAtHomeInTheCapitalAndElsewhere(): void
    {
        $this->cities(function (int $id): void {
            $capital = getsetting('villagename', LOCATION_FIELDS);
            // At home: the inn, the stables, the rock, the Hall of Fame and the camp are the capital's (1.0).
            self::assertSame(['hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'stables.php'], self::citiesVillage('Qexelcrag', 'Qexelcrag')[0]);
            // In the capital, with a home the game can reach: the forest, the trainer and the weapon and armor shops are
            // the home city's (1.0), and the capital's own text and names.
            [$blocked, $args] = self::citiesVillage($capital, 'Qexelcrag');
            self::assertSame(['armor.php', 'forest.php', 'train.php', 'weapons.php'], $blocked);
            self::assertSame([['%s, the Capital City', $capital], 'Combat Avenue', 'Store Street', 'Ale Alley', '', "`n`QThe clock on the inn reads `^%s.`0`n"],
                [$args['title'], $args['fightnav'], $args['marketnav'], $args['tavernnav'], $args['newestplayer'], $args['clock']]);
            self::assertSame($capital, $args['text'][1]);
            // A character with no home city the game can reach (none, or one whose race module is off) keeps them: they
            // are found nowhere else (Jim's decision of 2026-12-20). 1.0 blocked them for every visitor.
            foreach (['', 'Glukmoore'] as $home) self::assertSame([], self::citiesVillage($capital, $home)[0], $home);
            self::assertFalse(cities_home_reachable());
            set_module_pref('homecity', 'Romar', 'cities');
            self::assertTrue(cities_home_reachable());
            // Elsewhere: the trainer, the inn, the stables, the rock, the clan halls, the Hall of Fame and the camp (1.0).
            self::assertSame(['clan.php', 'hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'stables.php', 'train.php'], self::citiesVillage('Romar', 'Qexelcrag')[0]);
            self::assertSame(['clan.php', 'hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'stables.php', 'train.php'], self::citiesVillage('Romar', '')[0]);
            // With every active module's village text: the Human module opens Romar's stables again (racehuman.php's
            // unblocknav(), as 1.1.2's). The clan halls stay blocked (maintenance task 42).
            self::assertSame(['clan.php', 'hof.php', 'inn.php', 'mercenarycamp.php', 'rock.php', 'train.php'], self::citiesVillage('Romar', 'Qexelcrag', false)[0]);
            // The villagenav hook (lib/villagenav.php, run before the warrior list's Clan Hall link): blocks the halls only
            // in a village that is neither the capital nor home, never where the location is no place (the inn).
            $inn = getsetting('innname', LOCATION_INN);
            foreach ([[$capital, 'Qexelcrag', []], ['Qexelcrag', 'Qexelcrag', []], ['Romar', 'Qexelcrag', ['clan.php']], [$inn, 'Qexelcrag', []]] as [$location, $home, $expected]) {
                $GLOBALS['session']['user']['location'] = $location;
                set_module_pref('homecity', $home, 'cities');
                $GLOBALS['blockednavs'] = ['blockpartial'=>[], 'unblockpartial'=>[], 'blockfull'=>[], 'unblockfull'=>[]];
                self::assertSame([], modulehook('villagenav', [], false, 'cities'), $location);
                self::assertSame($expected, array_keys($GLOBALS['blockednavs']['blockfull']), $location);
            }
            // The village hook: the capital's Combat Avenue and healer, the gates' Travel link; a village ends a journey.
            $GLOBALS['session']['user']['location'] = 'Qexelcrag';
            set_module_pref('paidcost', 1, 'cities'); set_module_pref('destination', 'Romar', 'cities');
            $GLOBALS['navbysection'] = [];
            modulehook('village', ['schemas'=>['fightnav'=>'', 'gatenav'=>''], 'fightnav'=>'Combat Avenue', 'gatenav'=>'Village Gates'], false, 'cities');
            self::assertStringContainsString('runmodule.php?module=cities&op=travel', json_encode($GLOBALS['navbysection'], JSON_UNESCAPED_SLASHES));
            self::assertSame(['0', ''], [(string)get_module_pref('paidcost', 'cities'), (string)get_module_pref('destination', 'cities')]);
            self::assertSame('', cities_journey());
            // The travel hook: the capital by the safer road; the superuser's link only with the Edit Users flag.
            foreach ([0, SU_EDIT_USERS] as $flags) {
                $GLOBALS['session']['user']['superuser'] = $flags;
                $GLOBALS['navbysection'] = [];
                modulehook('travel', [], false, 'cities');
                $navs = json_encode($GLOBALS['navbysection'], JSON_UNESCAPED_SLASHES);
                self::assertStringContainsString('runmodule.php?module=cities&op=travel&city=' . urlencode($capital) . '"', $navs);
                self::assertSame($flags !== 0, str_contains($navs, '&city=' . urlencode($capital) . '&su=1'), (string)$flags);
            }
        });
    }

    public function testCitiesTravelAllowanceTruancyTheNewDayAndTheOtherHooks(): void
    {
        $this->cities(function (int $id): void {
            $capital = getsetting('villagename', LOCATION_FIELDS);
            set_module_setting('allowance', 3, 'cities');
            set_module_objpref('mounts', 1, 'extratravel', 2, 'cities');
            set_module_pref('traveltoday', 1, 'cities');
            // The allowance and a mount's extra travels; a caller that starts from nothing (cities-usetravel's) too.
            foreach ([[], ['available'=>0, 'used'=>0]] as $start) {
                $GLOBALS['playermount'] = ['mountid'=>1];
                $counted = modulehook('count-travels', $start, false, 'cities');
                self::assertEquals([5, 1], [$counted['available'], $counted['used']]);
                $GLOBALS['playermount'] = [];
                $counted = modulehook('count-travels', $start, false, 'cities');
                self::assertEquals([3, 1], [$counted['available'], $counted['used']]);
            }
            self::assertEquals(['Travel'=>2], modulehook('mountfeatures', ['id'=>1, 'features'=>[]], false, 'cities')['features']);
            // A travel is spent first, then a forest fight, then nothing (1.0).
            $GLOBALS['session']['user']['turns'] = 1;
            set_module_pref('traveltoday', 2, 'cities');
            $texts = ['traveltext'=>'A travel spent.', 'foresttext'=>'A forest fight spent.', 'nonetext'=>'Nothing left.'];
            foreach ([['travel', true, 3, 1, 'A travel spent.'], ['forest', true, 3, 0, 'A forest fight spent.'], ['none', false, 3, 0, 'Nothing left.']] as [$type, $success, $travels, $turns, $said]) {
                $GLOBALS['output'] = '';
                $used = modulehook('cities-usetravel', $texts, false, 'cities');
                self::assertSame([$type, $success, $travels, $turns], [$used['type'], $used['success'], (int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
                self::assertStringContainsString($said, $GLOBALS['output']);
            }
            // The master's truant penalty: away from home a travel goes (else a forest fight); at home nothing.
            set_module_pref('traveltoday', 0, 'cities');
            set_module_pref('homecity', 'Qexelcrag', 'cities');
            $GLOBALS['session']['user']['turns'] = 5;
            $GLOBALS['session']['user']['location'] = 'Qexelcrag';
            modulehook('master-autochallenge', [], false, 'cities');
            self::assertSame([0, 5], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
            $GLOBALS['session']['user']['location'] = $capital;
            $GLOBALS['output'] = '';
            modulehook('master-autochallenge', [], false, 'cities');
            self::assertSame([1, 5], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
            self::assertStringContainsString('you feel a little less inclined to be gallivanting around the countryside today', $GLOBALS['output']);
            self::assertSame('1', db_query("SELECT COUNT(*) AS n FROM debuglog WHERE actor=? AND message='Lost a travel because of being truant from master.'", true, [$id])[0]['n']);
            // The new day: the travels come back, unless the new day is a resurrection's; a journey stays, its Continue free.
            set_module_pref('traveltoday', 3, 'cities');
            set_module_pref('paidcost', 1, 'cities'); set_module_pref('destination', 'Romar', 'cities');
            modulehook('newday', ['resurrection'=>'true'], false, 'cities');
            self::assertSame(3, (int)get_module_pref('traveltoday', 'cities'));
            modulehook('newday', ['resurrection'=>false], false, 'cities');
            self::assertSame([0, 'Romar'], [(int)get_module_pref('traveltoday', 'cities'), cities_journey()]);
            // The capital's stables and camp, the FAQ's entry, and the drinks the capital serves.
            self::assertSame([$capital=>'The City of ' . $capital], modulehook('stablelocs', [], false, 'cities'));
            self::assertSame([$capital=>'The City of ' . $capital], modulehook('camplocs', [], false, 'cities'));
            $GLOBALS['output'] = '';
            // A topic of the help's own list since maintenance task 72, and nothing printed.
            self::assertSame(['topics'=>[['runmodule.php?module=cities&op=faq', 'Travel and the Other Villages', 'How to get about, and what it costs.']]],
                modulehook('faq-toc', ['topics'=>[]], false, 'cities'));
            self::assertSame('', trim($GLOBALS['output']));
            set_module_objpref('drinks', 1, 'servedcapital', 0, 'cities');
            self::assertSame('0', (string)modulehook('drinks-check', ['drinkid'=>1, 'allowdrink'=>1], false, 'cities')['allowdrink']);
            $GLOBALS['session']['user']['location'] = 'Romar';
            self::assertSame(1, modulehook('drinks-check', ['drinkid'=>1, 'allowdrink'=>1], false, 'cities')['allowdrink']);
        });
    }

    public function testCitiesMasterTruancyTakesNothingFromACharacterWithNoReachableHome(): void
    {
        $this->cities(function (int $id): void {
            $capital = getsetting('villagename', LOCATION_FIELDS);
            $GLOBALS['session']['user']['turns'] = 5;
            // No home city the game can reach (none, or one no module names as a place): nothing is taken, wherever they stand.
            foreach (['', 'Nowhereville'] as $home) {
                set_module_pref('homecity', $home, 'cities');
                set_module_pref('traveltoday', 0, 'cities');
                self::assertFalse(cities_home_reachable());
                foreach ([$capital, 'Romar'] as $where) {
                    $GLOBALS['session']['user']['location'] = $where;
                    $GLOBALS['output'] = '';
                    modulehook('master-autochallenge', [], false, 'cities');
                    self::assertSame([0, 5, ''], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns'], $GLOBALS['output']]);
                }
            }
            self::assertSame('0', db_query("SELECT COUNT(*) AS n FROM debuglog WHERE actor=? AND message LIKE 'Lost % because of being truant from master.'", true, [$id])[0]['n']);
            // A home city that is a place, and the character away from it: a travel goes, then a forest fight, as in 1.0.
            set_module_pref('homecity', 'Qexelcrag', 'cities');
            self::assertTrue(cities_home_reachable());
            set_module_setting('allowance', 1, 'cities');
            $GLOBALS['session']['user']['location'] = $capital;
            modulehook('master-autochallenge', [], false, 'cities');
            self::assertSame([1, 5], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
            modulehook('master-autochallenge', [], false, 'cities');
            self::assertSame([1, 4], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
            // At that home, nothing.
            $GLOBALS['session']['user']['location'] = 'Qexelcrag';
            modulehook('master-autochallenge', [], false, 'cities');
            self::assertSame([1, 4], [(int)get_module_pref('traveltoday', 'cities'), $GLOBALS['session']['user']['turns']]);
        });
    }

    public function testCitiesHomeCityFromTheRaceModuleAndQexelcragAsAPlace(): void
    {
        $this->cities(function (int $id): void {
            $capital = getsetting('villagename', LOCATION_FIELDS);
            // A new character (no Dragon kills, age 0): the race module sets the home city, puts the character there and
            // names them the village's newest (racedwarf.php's setrace).
            $GLOBALS['session']['user'] = array_replace($GLOBALS['session']['user'], ['race'=>'Dwarf', 'age'=>0, 'dragonkills'=>0, 'location'=>$capital]);
            set_module_pref('homecity', '', 'cities');
            modulehook('setrace', [], false, 'racedwarf');
            self::assertSame(['Qexelcrag', 'Qexelcrag', (string)$id], [(string)get_module_pref('homecity', 'cities'), $GLOBALS['session']['user']['location'], (string)get_module_setting('newest-Qexelcrag', 'cities')]);
            // An existing character: the home city is set, the character stays where they are.
            $GLOBALS['session']['user'] = array_replace($GLOBALS['session']['user'], ['race'=>'Human', 'age'=>12, 'dragonkills'=>2, 'location'=>$capital]);
            modulehook('setrace', [], false, 'racehuman');
            self::assertSame(['Romar', $capital], [(string)get_module_pref('homecity', 'cities'), $GLOBALS['session']['user']['location']]);
            // A home city that no longer matches the race is put right as the character plays (racedwarf_checkcity()).
            $GLOBALS['session']['user']['race'] = 'Dwarf';
            modulehook('creatureencounter', ['creaturegold'=>10], false, 'racedwarf');
            self::assertSame('Qexelcrag', (string)get_module_pref('homecity', 'cities'));
            // With Cities on, the race villages are places: the travel page's, the stables' and the camps'.
            self::assertSame([$capital, 'Qexelcrag', 'Romar'], array_keys(cities_places()));
            self::assertSame(['Qexelcrag'=>'village-Dwarf', 'Romar'=>'village-Human'], modulehook('validlocation', []));
            self::assertArrayHasKey('Qexelcrag', modulehook('camplocs', []));
            // So the Dwarf module's Grizzly Bear, stored at Qexelcrag (docs/RELEASE-NOTES-1.1.0.md), is at a place, and the
            // village there links the camp that offers it. 1.0's village text blocks the camp's link at home and in the
            // other cities; the Dwarf module's own village text opens it again in Qexelcrag, for every visitor
            // (racedwarf.php's unblocknav(), as 1.1.2's), and runs after Cities' (hooks of one priority run in module name
            // order). The village's page and the camp's offer are test_module_cities_travel_road_fight_event_and_replay's.
            self::assertSame([['companionlocation'=>'Qexelcrag']], db_query("SELECT companionlocation FROM companions WHERE name='Grizzly Bear'"));
            $GLOBALS['session']['user']['race'] = 'Dwarf';
            $order = array_column(db_query("SELECT h.modulename FROM module_hooks h JOIN modules m ON m.modulename=h.modulename WHERE h.location='villagetext' AND m.active=1 ORDER BY h.priority, h.modulename"), 'modulename');
            self::assertLessThan(array_search('racedwarf', $order, true), array_search('cities', $order, true));
            foreach (['Qexelcrag', 'Romar'] as $home) {
                self::assertContains('mercenarycamp.php', self::citiesVillage('Qexelcrag', $home)[0], $home);
                self::assertNotContains('mercenarycamp.php', self::citiesVillage('Qexelcrag', $home, false)[0], $home);
                self::assertContains('mercenarycamp.php', self::citiesVillage('Romar', $home, false)[0], $home);
            }
            self::assertNotContains('mercenarycamp.php', self::citiesVillage($capital, 'Qexelcrag', false)[0]);
        });
    }

    public function testCitiesUninstallMovesEveryoneButTheInnToTheCapital(): void
    {
        require_once 'lib/module_manager.php';
        $this->cities(function (int $id): void {
            $capital = getsetting('villagename', LOCATION_FIELDS);
            $inn = getsetting('innname', LOCATION_INN);
            db_query('UPDATE accounts SET location=?', true, [$capital]);
            db_query('UPDATE accounts SET location=? WHERE acctid=?', true, ["O'Reilly \\ Qexelcrag", $id]);
            $others = db_query('SELECT acctid FROM accounts WHERE acctid<>? ORDER BY acctid LIMIT 1', true, [$id]);
            if ($others !== []) db_query('UPDATE accounts SET location=? WHERE acctid=?', true, [$inn, $others[0]['acctid']]);
            // The uninstall question says what its own step does, with the count.
            self::assertSame(['Its own uninstall step moves every character who is not in the inn to ' . full_sanitize($capital) . ' (1 account elsewhere now).'],
                resurrection_module_uninstall_losses('cities')[2]);
            // The step: bound values (1.0 quoted the names with addslashes()), and the signed-in player's own location
            // too (1.0 named $session without declaring it global).
            $GLOBALS['session']['user']['location'] = "O'Reilly \\ Qexelcrag";
            self::assertTrue(cities_uninstall());
            self::assertSame($capital, $GLOBALS['session']['user']['location']);
            self::assertSame($capital, db_query('SELECT location FROM accounts WHERE acctid=?', true, [$id])[0]['location']);
            if ($others !== []) self::assertSame($inn, db_query('SELECT location FROM accounts WHERE acctid=?', true, [$others[0]['acctid']])[0]['location']);
            self::assertSame('0', db_query('SELECT COUNT(*) AS n FROM accounts WHERE location<>? AND location<>?', true, [$capital, $inn])[0]['n']);
            $GLOBALS['session']['user']['location'] = $inn;
            self::assertTrue(cities_uninstall());
            self::assertSame($inn, $GLOBALS['session']['user']['location']);
            self::assertStringNotContainsString('addslashes', (string)file_get_contents('modules/cities.php'));
        });
    }

    public function testCitiesRoadFightIsItsOwnRouteHeldToTheForestSchema(): void
    {
        require_once 'src/Game/ForestCombatState.php';
        require_once 'lib/stored_state_repair.php';
        $enemy = ['creatureid'=>1, 'creaturename'=>'Fixture', 'creatureweapon'=>'Stick', 'creaturelevel'=>1, 'creaturehealth'=>10, 'creatureattack'=>1,
            'creaturedefense'=>1, 'creaturegold'=>0, 'creatureexp'=>1, 'playerstarthp'=>10, 'diddamage'=>0, 'creaturemaxhealth'=>10];
        $road = serialize(['enemies'=>[$enemy], 'options'=>['type'=>'travel', 'encounter'=>str_repeat('a1', 16)]]);
        $forest = serialize(['enemies'=>[$enemy], 'options'=>['type'=>'forest']]);
        self::assertSame('travel', \Resurrection\Game\ForestCombatState::read($road, 'travel')['options']['type']);
        self::assertSame('forest', \Resurrection\Game\ForestCombatState::read($forest)['options']['type']);
        // Neither route continues the other's fight, and no other route reads this schema.
        foreach ([[$road, 'forest', 'Invalid Forest combat options.'], [$forest, 'travel', 'Invalid Forest combat options.'], [$road, 'dragon', 'Invalid Forest combat route.'],
                  [serialize(['enemies'=>[$enemy + ['type'=>'forest']], 'options'=>['type'=>'travel']]), 'travel', 'Invalid combat identity.']] as [$stored, $type, $message]) {
            try { \Resurrection\Game\ForestCombatState::read($stored, $type); self::fail($type . ' read another route\'s fight.'); }
            catch (\DomainException $error) { self::assertSame($message, $error->getMessage()); }
        }
        // The user editor's repair (the host guide, section 12): a road fight is sound while Cities is on, and no route
        // continues it while Cities is off.
        $row = ['acctid'=>(int)$GLOBALS['session']['user']['acctid'], 'badguy'=>$road, 'dragonkills'=>0];
        try { resurrection_repair_fight($row); self::fail('A road fight was read with Cities off.'); }
        catch (\DomainException $error) { self::assertSame('No route continues this stored fight.', $error->getMessage()); }
        $this->cities(function () use ($row): void {
            resurrection_repair_fight($row);
            self::assertNull(resurrection_repair_failure('badguy', $row));
        });
        // The road's Dark Horse visit returns to the road, its links joined to the road's address.
        require_once 'lib/darkhorse_entry.php';
        self::assertSame(['forest.php', 'runmodule.php?module=cities'], RESURRECTION_DARKHORSE_RETURNS);
        self::assertSame('runmodule.php?module=cities&op=tavern', appendlink('runmodule.php?module=cities', 'op=tavern'));
        // A secured travel event runs on the road (resurrection_run_event()'s list of places).
        self::assertSame('runmodule.php?module=cities&', RESURRECTION_CITIES_ROAD);
        self::assertSame(['forest.php?', RESURRECTION_CITIES_ROAD], RESURRECTION_EVENT_PLACES);
        self::assertStringContainsString('!in_array($baseLink,RESURRECTION_EVENT_PLACES,true)', (string)file_get_contents('lib/event_security.php'));
    }

    public function testCitiesFaqDropsOnlyTheLinesForSurfacesThisGameLacks(): void
    {
        // Jim's decision of 2026-12-20: answer 4's c) (the LoGD Net link) and question 6 (paying for more travels) go,
        // what followed is re-lettered and renumbered, and the rest is 1.0's word for word.
        $source = (string)file_get_contents('modules/cities.php');
        foreach (['LoGD Net', 'pay for more travels', "d) Are you sure", "`^7. I'm on"] as $gone) self::assertStringNotContainsString($gone, $source);
        foreach (["resurrection_help_say(\$asked, \"b) It's in another village, try travelling.`n\");", "resurrection_help_say(\$asked, \"c) Are you sure you didn't just see that feature in a dream?`n`n\");",
                  "resurrection_help_ask(\$asked, \"`^5. I've used up my free travels and forest fights. How do I travel now?`n\");",
                  "resurrection_help_say(\$asked, \"`@We hope you like where you've ended up, because you're stuck there until the next new day.`n`n\");",
                  "resurrection_help_ask(\$asked, \"`^6. I'm on %s.\", array(\$newbieisland), false, \"Why can't I see"] as $kept) self::assertStringContainsString($kept, $source);
    }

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

    /**
     * Thornquill's Gallery (maintenance task 31, the first module Phoenix 2:33 LLC built for the game), active, run as
     * $test with the fixture account's id. The account, the module's settings and preferences and the titles table are
     * put back after, the debug log lines its purchases wrote are removed, and the module is turned off again, as every
     * other test here leaves the bundled modules.
     * @param \Closure(int): void $test
     */
    private function gallery(\Closure $test): void
    {
        require_once 'lib/player_mutation.php';
        require_once 'lib/settings.php';
        $session = $GLOBALS['session'];
        $id = (int)$session['user']['acctid'];
        $account = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $settings = db_query("SELECT setting,value FROM module_settings WHERE modulename='gallery'");
        $prefs = db_query("SELECT * FROM module_userprefs WHERE modulename='gallery'");
        $titles = db_query('SELECT * FROM titles ORDER BY titleid');
        self::assertTrue(activate_module('gallery'));
        self::assertTrue(injectmodule('gallery'));
        db_query("DELETE FROM module_userprefs WHERE modulename='gallery'");
        $GLOBALS['module_prefs'] = [];
        try {
            $test($id);
        } finally {
            $GLOBALS['session'] = $session;
            $columns = array_diff(array_keys($account), ['acctid']);
            db_query('UPDATE accounts SET ' . implode(',', array_map(static fn (string $column): string => db_identifier($column) . '=?', $columns)) . ' WHERE acctid=?', true,
                [...array_map(static fn (string $column): mixed => $account[$column], $columns), $id]);
            self::assertSame($account, db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0]);
            db_query("DELETE FROM module_settings WHERE modulename='gallery'");
            foreach ($settings as $row) db_query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['gallery', $row['setting'], $row['value']]);
            db_query("DELETE FROM module_userprefs WHERE modulename='gallery'");
            foreach ($prefs as $row) db_query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', true, [$row['modulename'], $row['setting'], $row['userid'], $row['value']]);
            db_query('DELETE FROM titles');
            foreach ($titles as $row) db_query('INSERT INTO titles (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            db_query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'spent % gold on a % at Thornquill''s Gallery.'", true, [$id]);
            $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = [];
            self::assertTrue(deactivate_module('gallery'));
        }
    }

    /** The fixture account signed in with $gold, $kills dragon kills, at $level, of $race, as the database holds it. */
    private static function galleryPatron(int $id, int $gold, int $kills = 0, int $level = 1, string $race = 'Human', int $sex = 0): void
    {
        db_query("UPDATE accounts SET dragonkills=?, level=?, race=?, sex=?, alive=1, ctitle='' WHERE acctid=?", true, [$kills, $level, $race, $sex, $id]);
        self::hatCustomer($id, $gold);
    }

    /** The gallery's preferences for the fixture account, as the database holds them, unread. */
    private static function galleryPrefs(int $id): array
    {
        $rows = db_query("SELECT setting,value FROM module_userprefs WHERE modulename='gallery' AND userid=? ORDER BY setting", true, [$id]);
        return array_column($rows, 'value', 'setting');
    }

    /**
     * Maintenance task 31: the gallery's file starts with Jim's license header, word for word; its info is the decision's
     * (gallery 1.2 since maintenance task 98, Village, Jim Lunsford's own); its four prices are settings the form reads and
     * bounds, with the decision's defaults (the link level, one of them from task 32 to task 98, is the game's), and a stored value the form refuses
     * closes the shop.
     */
    public function testGalleryDeclaresItsHeaderInfoAndBoundedPriceSettings(): void
    {
        require_once 'modules/gallery.php';
        $header = ["Thornquill's Gallery, a module for Legend of the Green Dragon: Resurrection.", 'Copyright (c) 2026 Jim Lunsford.',
            'A Phoenix 2:33 LLC Project.', '',
            'You may use, change and share this module under either of these licenses, as you choose:',
            '- the GNU Affero General Public License, version 3 or (at your option) any later version, with the additional permission below; or',
            '- Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of Legend of the Green Dragon 1.1.2.', '',
            'Additional permission under GNU AGPL version 3 section 7: If you modify this module, or any covered work, by combining it with Legend of the Green Dragon 1.1.2 or a work based on it, such as Legend of the Green Dragon: Resurrection (or a modified version of either), containing parts covered by the terms of Creative Commons Attribution-NonCommercial-ShareAlike 2.0, Jim Lunsford grants you additional permission to convey the resulting work and to run it so that users interact with it over a network.'];
        $lines = explode("\n", (string)file_get_contents('modules/gallery.php'));
        self::assertSame('<?php', $lines[0]);
        self::assertSame($header, array_map(static fn (string $line): string => (string)preg_replace('/\A\/\/ ?/', '', $line), array_slice($lines, 1, count($header))));
        $info = gallery_getmoduleinfo();
        self::assertSame(["Thornquill's Gallery", 'Jim Lunsford', '1.2', 'Village'], [$info['name'], $info['author'], $info['version'], $info['category']]);
        self::assertArrayNotHasKey('prefs', $info);
        $schema = \Resurrection\Http\SettingDescriptor::declare($info['settings']);
        self::assertSame(['titleprice' => ['5000', 0, 2147483647], 'levelprice' => ['100', 0, 6628035], 'raceprice' => ['1000', 0, 2147483647], 'dragonprice' => ['50000', 0, 2147483647]],
            array_map(static fn (array $descriptor): array => [$descriptor['default'], $descriptor['min'], $descriptor['max']], $schema));
        // The highest price the level setting allows, at the kit's highest level (18), still fits a whole number of gold.
        self::assertSame(18, max(array_column(gallery_kit()['creature'], 'level')));
        self::assertLessThanOrEqual(2147483647, 18 * 18 * 6628035);
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 0);
            self::assertSame(['titleprice' => 5000, 'levelprice' => 100, 'raceprice' => 1000, 'dragonprice' => 50000], gallery_settings());
            foreach (['titleprice' => [0, 2147483647], 'levelprice' => [0, 6628035], 'raceprice' => [0, 2147483647], 'dragonprice' => [0, 2147483647]] as $setting => [$low, $high]) {
                $kept = get_module_setting($setting, 'gallery');
                foreach ([$low, $high] as $value) {
                    set_module_setting($setting, (string)$value, 'gallery');
                    self::assertSame($value, gallery_settings()[$setting], "$setting $value");
                }
                foreach ([(string)($low - 1), (string)($high + 1), 'x', '1.5', ''] as $value) {
                    set_module_setting($setting, $value, 'gallery');
                    try { gallery_settings(); self::fail("$setting $value was read."); }
                    catch (\DomainException $error) { self::assertSame('Invalid gallery settings.', $error->getMessage(), "$setting $value"); }
                    // A price that cannot be read closes the shop before anything is taken.
                    try { gallery_choose('r:elf'); self::fail("$setting $value sold a portrait."); }
                    catch (\DomainException $error) { self::assertSame('Invalid gallery settings.', $error->getMessage()); }
                }
                set_module_setting($setting, $kept, 'gallery');
            }
            self::assertSame(['titleprice' => 5000, 'levelprice' => 100, 'raceprice' => 1000, 'dragonprice' => 50000], gallery_settings());
        });
    }

    /**
     * Maintenance task 31: each price is the decision's. A creature or master costs its level (the kit's, the art's own)
     * times its level times 100; another race 1,000; the Green Dragon 50,000. A changed setting changes the price.
     */
    public function testGalleryPricesEachPortraitFromTheKitAndItsSettings(): void
    {
        require_once 'modules/gallery.php';
        $kit = gallery_kit();
        self::assertCount(288, $kit['creature']);
        self::assertCount(14, $kit['master']);
        $settings = ['titleprice' => 5000, 'levelprice' => 100, 'raceprice' => 1000, 'dragonprice' => 50000];
        $atLevel = static function (int $level) use ($kit): string {
            foreach ($kit['creature'] as $id => $creature) if ($creature['level'] === $level) return (string)$id;
            self::fail("No creature at level $level.");
        };
        foreach ([1 => 100, 5 => 2500, 10 => 10000, 15 => 22500, 18 => 32400] as $level => $price) {
            self::assertSame($price, gallery_price(['c', $atLevel($level)], $settings), "level $level");
        }
        foreach ($kit['master'] as $id => $master) self::assertSame($master['level'] ** 2 * 100, gallery_price(['m', (string)$id], $settings));
        self::assertSame(100, gallery_price(['m', '1'], $settings));
        self::assertSame(19600, gallery_price(['m', '14'], $settings));
        self::assertSame(1000, gallery_price(['r', 'elf'], $settings));
        self::assertSame(50000, gallery_price(['d', ''], $settings));
        self::assertSame(250, gallery_price(['c', $atLevel(5)], ['levelprice' => 10] + $settings));
        self::assertSame(7, gallery_price(['r', 'troll'], ['raceprice' => 7] + $settings));
        self::assertSame(0, gallery_price(['d', ''], ['dragonprice' => 0] + $settings));
        // The level is the kit's even where the editable creatures table says otherwise.
        $id = $atLevel(5);
        $kept = db_query('SELECT creaturelevel FROM creatures WHERE creatureid=?', true, [$id])[0]['creaturelevel'];
        db_query('UPDATE creatures SET creaturelevel=12 WHERE creatureid=?', true, [$id]);
        try { self::assertSame(2500, gallery_price(['c', $id], $settings)); }
        finally { db_query('UPDATE creatures SET creaturelevel=? WHERE creatureid=?', true, [$kept, $id]); }
    }

    /**
     * Maintenance task 31: each kind of unlock. A creature is unlocked only by the gallery's own record of a won fight
     * (forest, graveyard, the road), never by a training, PvP or dragon fight, nor by a creature the kit did not draw; a
     * master by a won training fight, a level in this cycle above its level, or a dragon kill; the Green Dragon by a
     * dragon kill; a race from the start. The unlock is kept.
     */
    public function testGalleryUnlocksEachKindOfPortraitByItsDeed(): void
    {
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 0, 0, 1);
            $victory = static fn (array $foe): mixed => modulehook('battle-victory', $foe, false, 'gallery');
            $unlocked = static function (string $key) use ($id): bool {
                return gallery_unlocked((array)gallery_key($key), gallery_prefs($id), $GLOBALS['session']['user']);
            };
            foreach (['r:human', 'r:elf', 'r:dwarf', 'r:troll'] as $race) self::assertTrue($unlocked($race), $race);
            self::assertFalse($unlocked('c:7'));
            self::assertFalse($unlocked('m:1'));
            self::assertFalse($unlocked('d'));
            // A won forest fight, as battle.php passes the foe: the hook gives the foe back as it came.
            $foe = ['creatureid' => '7', 'creaturename' => 'Renamed in the editor', 'type' => 'forest'];
            self::assertSame($foe, $victory($foe));
            self::assertSame(['u:c:7' => '1'], self::galleryPrefs($id));
            self::assertTrue($unlocked('c:7'));
            foreach (['graveyard' => '9', 'travel' => 10] as $type => $creature) $victory(['creatureid' => $creature, 'type' => $type]);
            self::assertTrue($unlocked('c:9'));
            self::assertTrue($unlocked('c:10'));
            // PvP and the dragon unlock nothing; training unlocks the master its foe is (masters.creatureid), never the
            // creature of that id; a creature the kit did not draw unlocks nothing.
            foreach ([['creatureid' => '11', 'type' => 'pvp'], ['creatureid' => '12', 'type' => 'dragon'], ['creatureid' => '13', 'type' => 'train'],
                      ['creatureid' => '999', 'type' => 'forest'], ['creatureid' => '15', 'type' => 'train'], ['creatureid' => 'x', 'type' => 'forest'], ['type' => 'forest']] as $foe) $victory($foe);
            self::assertSame(['u:c:10' => '1', 'u:c:7' => '1', 'u:c:9' => '1', 'u:m:13' => '1'], self::galleryPrefs($id));
            self::assertFalse($unlocked('c:13'));
            // A won training fight unlocks its master, by the masters table's creatureid.
            $victory(['creatureid' => '3', 'type' => 'train']);
            self::assertSame('1', self::galleryPrefs($id)['u:m:3']);
            self::assertTrue($unlocked('m:3'));
            self::assertFalse($unlocked('m:4'));
            // A level in this cycle above a master's: every master below it, not its own level's.
            self::galleryPatron($id, 0, 0, 6);
            self::assertTrue($unlocked('m:5'));
            self::assertFalse($unlocked('m:6'));
            // A dragon kill: every master, and the Green Dragon. The recorded unlocks stay.
            self::galleryPatron($id, 0, 1, 1);
            foreach (range(1, 14) as $master) self::assertTrue($unlocked('m:' . $master), "m:$master");
            self::assertTrue($unlocked('d'));
            self::assertTrue($unlocked('c:7'));
            self::assertFalse($unlocked('c:8'));
            self::assertSame(['unlocked' => 3, 'owned' => 0], gallery_counts($id));
        });
    }

    /**
     * Maintenance task 31: recording an unlock never changes or refuses a fight. When the gallery's data cannot be
     * written (here a constraint the preferences table refuses it with), the hook gives the foe back unchanged, writes
     * one failure line with no player value, and the fight goes on.
     */
    public function testGalleryNeverStopsAFightWhenItsDataFails(): void
    {
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 0);
            db_query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_mt31_gallery CHECK (modulename <> 'gallery' OR setting <> 'u:c:7')");
            try {
                $foe = ['creatureid' => '7', 'creaturename' => 'Thieving Kender', 'type' => 'forest'];
                $returned = null;
                $logged = self::failureLines(static function () use ($foe, &$returned): void { $returned = modulehook('battle-victory', $foe, false, 'gallery'); });
                self::assertSame($foe, $returned);
                self::assertCount(1, $logged);
                self::assertMatchesRegularExpression('/\AResurrection: [A-Za-z0-9_.\/?-]+ failed: RuntimeException at lib\/dbwrapper_pdo\.php:\d+\z/', $logged[0]);
                self::assertSame([], self::galleryPrefs($id));
            } finally {
                db_query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_mt31_gallery');
            }
            // And a kit it cannot read is the same: logged, and the fight goes on.
            self::assertSame(['creatureid' => '8', 'type' => 'forest'], gallery_dohook('battle-victory', ['creatureid' => '8', 'type' => 'forest']));
        });
    }

    /**
     * Maintenance task 31: a portrait is bought once, in one transaction, with gold on hand, and kept; refusals take
     * nothing: not enough gold, a locked portrait, the locked Green Dragon. One already owned is hung again, free; the
     * player's own race is free. The one shown goes through the playerportrait hook while the player owns it.
     */
    public function testGalleryBuysAPortraitOnceAndHangsOwnedOnesFree(): void
    {
        $this->gallery(function (int $id): void {
            $state = static fn (): array => [(int)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold'], self::galleryPrefs($id)];
            $hook = static fn (): mixed => modulehook('playerportrait', ['kind' => 'race', 'id' => 'Human'], false, 'gallery');
            self::galleryPatron($id, 999);
            self::assertSame(['kind' => 'race', 'id' => 'Human'], $hook());
            // Not enough gold: nothing taken.
            self::assertSame(['result' => 'nogold', 'price' => 1000, 'name' => 'Elf'], gallery_choose('r:elf'));
            self::assertSame([999, []], $state());
            // A creature not beaten, a master not passed and the Green Dragon before a kill: locked, unnamed.
            self::assertSame(['result' => 'locked', 'price' => 0, 'name' => ''], gallery_choose('c:7'));
            self::assertSame(['result' => 'locked', 'price' => 0, 'name' => ''], gallery_choose('m:2'));
            self::assertSame(['result' => 'dragonlocked', 'price' => 0, 'name' => ''], gallery_choose('d'));
            self::assertSame([999, []], $state());
            // Not on the wall at all: refused before anything is read.
            foreach (['c:999', 'm:15', 'r:goblin', 'x', '', 'o:d', 'c:07'] as $key) {
                try { gallery_choose($key); self::fail("$key was chosen."); }
                catch (\DomainException $error) { self::assertSame(['There is no such portrait on the wall. Nothing was changed.', 3100], [$error->getMessage(), $error->getCode()], $key); }
            }
            // Bought: the price taken once, the portrait kept and shown.
            self::galleryPatron($id, 2500);
            self::assertSame(['result' => 'bought', 'price' => 1000, 'name' => 'Elf'], gallery_choose('r:elf'));
            self::assertSame([1500, ['o:r:elf' => '1', 'shown' => 'r:elf']], $state());
            self::assertSame(['kind' => 'race', 'id' => 'elf'], $hook());
            // Chosen again: already owned, hung free.
            self::assertSame(['result' => 'owned', 'price' => 0, 'name' => 'Elf'], gallery_choose('r:elf'));
            self::assertSame([1500, ['o:r:elf' => '1', 'shown' => 'r:elf']], $state());
            // The player's own race: free, and the race portrait shows again.
            self::assertSame(['result' => 'ownrace', 'price' => 0, 'name' => 'Human'], gallery_choose('r:human'));
            self::assertSame([1500, ['o:r:elf' => '1', 'shown' => '']], $state());
            self::assertSame(['kind' => 'race', 'id' => 'Human'], $hook());
            // A beaten creature, at its level's price (creature 7 is level 2: 400), and then switching between owned
            // ones is free.
            self::assertSame(2, gallery_kit()['creature']['7']['level']);
            modulehook('battle-victory', ['creatureid' => '7', 'type' => 'forest'], false, 'gallery');
            self::galleryPatron($id, 1500);
            self::assertSame(['result' => 'bought', 'price' => 400, 'name' => gallery_kit()['creature']['7']['name']], gallery_choose('c:7'));
            self::assertSame(1100, $state()[0]);
            self::assertSame(['kind' => 'creature', 'id' => '7'], $hook());
            self::assertSame('owned', gallery_choose('r:elf')['result']);
            self::assertSame(['kind' => 'race', 'id' => 'elf'], $hook());
            self::assertSame(1100, $state()[0]);
            // The Green Dragon after a kill, at 50,000.
            self::galleryPatron($id, 50000, 1);
            self::assertSame(['result' => 'bought', 'price' => 50000, 'name' => 'The Green Dragon'], gallery_choose('d'));
            self::assertSame(0, $state()[0]);
            self::assertSame(['kind' => 'dragon', 'id' => ''], $hook());
            self::assertSame(['unlocked' => 1, 'owned' => 3], gallery_counts($id));
            // A shown portrait the player does not own (a staff edit) is not shown: the race portrait is.
            db_query("UPDATE module_userprefs SET value='m:9' WHERE modulename='gallery' AND userid=? AND setting='shown'", true, [$id]);
            self::assertSame(['kind' => 'race', 'id' => 'Human'], $hook());
            // An injected failure after the gold is taken rolls the whole purchase back, and a retry commits once.
            self::galleryPatron($id, 5000, 1);
            db_query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_mt31_shown CHECK (modulename <> 'gallery' OR setting <> 'shown' OR value <> 'r:troll')");
            try {
                $before = $state();
                try { gallery_choose('r:troll'); self::fail('The failure was hidden.'); }
                catch (\RuntimeException $error) { self::assertSame(['Database operation failed.', $before], [$error->getMessage(), $state()]); }
            } finally {
                db_query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_mt31_shown');
            }
            self::assertSame('bought', gallery_choose('r:troll')['result']);
            self::assertSame(4000, $state()[0]);
            // Closed: the module off, or the player dead, sells nothing.
            db_query("UPDATE modules SET active=0 WHERE modulename='gallery'");
            try { gallery_choose('r:dwarf'); self::fail('A closed gallery sold a portrait.'); }
            catch (\DomainException $error) { self::assertSame('The gallery is closed.', $error->getMessage()); }
            db_query("UPDATE modules SET active=1 WHERE modulename='gallery'");
            db_query('UPDATE accounts SET alive=0 WHERE acctid=?', true, [$id]);
            self::hatCustomer($id, 4000);
            try { gallery_choose('r:dwarf'); self::fail('The dead bought a portrait.'); }
            catch (\DomainException $error) { self::assertSame('The gallery is closed.', $error->getMessage()); }
            self::assertSame(4000, $state()[0]);
        });
    }

    /**
     * Maintenance task 31: the rolls. A player with no dragon kill has none; one with kills has every title at a kill
     * count below theirs, in their gender, but the one they show. A title costs 5,000 from gold on hand, and shows
     * until their next dragon kill, which gives them that kill's title. While staff have set a custom title the rolls
     * sell nothing, and a title whose name would not fit is refused before any gold is taken.
     */
    public function testGalleryRollsSellAnEarlierTitleUntilTheNextDragonKill(): void
    {
        $this->gallery(function (int $id): void {
            // The name and title helpers load the database wrapper, which installs the application's error handler once.
            $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
            foreach (['names', 'titles'] as $library) require_once 'lib/' . $library . '.php';
            if ($installs) restore_error_handler();
            $titles = static fn (array $player): array => array_column(gallery_rolls($player), 'title');
            self::galleryPatron($id, 10000, 0);
            self::assertSame([], gallery_rolls($GLOBALS['session']['user']));
            self::galleryPatron($id, 10000, 3);
            $user = ['dragonkills' => 3, 'sex' => 0, 'title' => 'Gladiator'];
            self::assertSame(['Farmboy', 'Page', 'Squire'], $titles($user));
            self::assertSame(['Farmgirl', 'Page', 'Squire'], $titles(['sex' => 1] + $user));
            self::assertSame(['Farmboy', 'Squire'], $titles(['title' => 'Page'] + $user));
            db_query("UPDATE accounts SET title='Gladiator', name=? WHERE acctid=?", true, ['Gladiator ' . db_query('SELECT login FROM accounts WHERE acctid=?', true, [$id])[0]['login'], $id]);
            self::galleryPatron($id, 4999, 3);
            $farmboy = gallery_rolls($GLOBALS['session']['user'])[0]['titleid'];
            // Not enough gold: nothing taken, nothing renamed.
            $before = db_query('SELECT gold,title,name FROM accounts WHERE acctid=?', true, [$id])[0];
            self::assertSame('nogold', gallery_buy_title($farmboy)['result']);
            self::assertSame($before, db_query('SELECT gold,title,name FROM accounts WHERE acctid=?', true, [$id])[0]);
            // Bought: 5,000 taken once, the title and the name rebuilt around it.
            self::galleryPatron($id, 6000, 3);
            $bought = gallery_buy_title($farmboy);
            $login = (string)db_query('SELECT login FROM accounts WHERE acctid=?', true, [$id])[0]['login'];
            self::assertSame(['result' => 'bought', 'price' => 5000, 'name' => 'Farmboy ' . $login . '`0'], $bought);
            self::assertSame(['gold' => '1000', 'title' => 'Farmboy', 'name' => 'Farmboy ' . $login . '`0'], db_query('SELECT gold,title,name FROM accounts WHERE acctid=?', true, [$id])[0]);
            // The one shown now is not on the rolls, nor one at the player's own kill count or above: refused, nothing taken.
            self::galleryPatron($id, 6000, 3);
            foreach ([$farmboy, 4, 999999] as $titleid) {
                try { gallery_buy_title($titleid); self::fail("Title $titleid was sold."); }
                catch (\DomainException $error) { self::assertSame(['You did not buy a title: that title is not on your rolls. Nothing was changed.', 3100], [$error->getMessage(), $error->getCode()]); }
            }
            self::assertSame('6000', db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold']);
            // A title whose name would not fit accounts.name is refused before any gold is taken.
            db_query("INSERT INTO titles (dk,ref,male,female) VALUES (0,'fixture-mt31',?,?)", true, [str_repeat('W', 25), str_repeat('W', 25)]);
            $long = (int)db_insert_id();
            db_query('UPDATE accounts SET name=? WHERE acctid=?', true, ['Farmboy ' . str_repeat('n', 40), $id]);
            self::galleryPatron($id, 6000, 3);
            try { gallery_buy_title($long); self::fail('A title too long for the name was sold.'); }
            catch (\DomainException $error) { self::assertSame('You did not buy a title: your name with that title would be too long. Nothing was changed.', $error->getMessage()); }
            self::assertSame('6000', db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold']);
            db_query("DELETE FROM titles WHERE ref='fixture-mt31'");
            db_query('UPDATE accounts SET name=? WHERE acctid=?', true, ['Farmboy ' . $login . '`0', $id]);
            // While staff have set a custom title, the rolls sell nothing.
            db_query("UPDATE accounts SET ctitle='Staff Made' WHERE acctid=?", true, [$id]);
            self::hatCustomer($id, 6000);
            self::assertSame('custom', gallery_buy_title($farmboy + 1)['result']);
            self::assertSame(['6000', 'Farmboy'], array_values(db_query('SELECT gold,title FROM accounts WHERE acctid=?', true, [$id])[0]));
            db_query("UPDATE accounts SET ctitle='' WHERE acctid=?", true, [$id]);
            // The title shows until the next dragon kill, which gives the new kill count's title.
            self::assertSame('Farmboy', db_query('SELECT title FROM accounts WHERE acctid=?', true, [$id])[0]['title']);
            db_query('UPDATE accounts SET dragonkills=3 WHERE acctid=?', true, [$id]);
            self::dragonKill($id);
            self::assertSame(['4', 'Legionnaire'], array_values(db_query('SELECT dragonkills,title FROM accounts WHERE acctid=?', true, [$id])[0]));
        });
    }

    /** What the output buffer holds, as plain text, and then emptied. */
    private static function galleryText(): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '</p>', '</li>'], "\n", (string)$GLOBALS['output'])), ENT_QUOTES, 'UTF-8');
        $GLOBALS['output'] = '';
        return trim((string)preg_replace('/\n+/', "\n", $text));
    }

    /** A bio page's target row for the fixture account, as bio.php hands the hooks. */
    private static function galleryTarget(int $id): array
    {
        return db_query('SELECT acctid,login,name,level,sex,race,dragonkills,bestdragonage FROM accounts WHERE acctid=?', true, [$id])[0];
    }

    /** Runs the nasty and good word lists as $nasty and $good (the filter's two rows), then puts the table back. */
    private static function galleryWords(string $nasty, string $good, \Closure $test): void
    {
        $rows = db_query('SELECT * FROM nastywords ORDER BY type');
        db_query('DELETE FROM nastywords');
        db_query("INSERT INTO nastywords (type,words) VALUES ('nasty',?),('good',?)", true, [$nasty, $good]);
        invalidatedatacache('nastywordlist');
        invalidatedatacache('goodwordlist');
        try {
            $test();
        } finally {
            db_query('DELETE FROM nastywords');
            foreach ($rows as $row) db_query('INSERT INTO nastywords (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
            invalidatedatacache('nastywordlist');
            invalidatedatacache('goodwordlist');
        }
    }

    /**
     * Maintenance task 32: the bio page's honors (the biostat hook), from what the game already records. Each line, its
     * count and when it shows: the fewest days to a dragon kill only with a kill and a recorded best; creatures beaten
     * out of the kit's 288 from the u:c: records; portraits owned out of 307, the o: records plus the player's own race,
     * counted once; the kill counts of the titles table at or below the player's kills. Nothing shows while the module
     * is off.
     */
    public function testGalleryHonorsShowWhatTheGameRecords(): void
    {
        require_once 'modules/gallery.php';
        $this->gallery(function (int $id): void {
            $show = function () use ($id): string {
                $GLOBALS['session']['user']['prefs'] = [];
                $GLOBALS['output'] = '';
                modulehook('biostat', self::galleryTarget($id), false, 'gallery');
                return self::galleryText();
            };
            $count = static fn (int $kills): int => count(array_unique(array_column(db_query('SELECT dk FROM titles WHERE dk<=?', true, [$kills]), 'dk')));
            self::assertCount(288, gallery_kit()['creature']);
            self::assertSame(307, count(gallery_kit()['creature']) + count(gallery_kit()['master']) + 5);
            // A new player: no kill, so no "fewest days"; their own race is theirs; the first title is reached.
            self::galleryPatron($id, 0, 0, 1, 'Human');
            db_query('UPDATE accounts SET bestdragonage=25 WHERE acctid=?', true, [$id]);
            self::assertSame("Creatures beaten: 0 of 288\nPortraits owned: 1 of 307\nTitles reached: " . $count(0), $show());
            // On a player's page they are the page's numbers, in their order, and nothing is printed (maintenance task 57).
            $given = function () use ($show): array {
                $GLOBALS['resurrection_bio_numbers'] = [];
                try {
                    self::assertSame('', $show());
                    return array_column($GLOBALS['resurrection_bio_numbers'], 'value', 'label');
                } finally { $GLOBALS['resurrection_bio_numbers'] = null; }
            };
            self::assertSame(['Creatures beaten' => '0 of 288', 'Portraits owned' => '1 of 307', 'Titles reached' => (string)$count(0)], $given());
            // Beaten creatures are the u:c: records only (a master's, u:m:, is not a creature).
            foreach (['7', '8', '9'] as $creature) modulehook('battle-victory', ['creatureid' => $creature, 'type' => 'forest'], false, 'gallery');
            set_module_pref('u:m:3', '1', 'gallery', $id);
            self::assertStringContainsString('Creatures beaten: 3 of 288', $show());
            // Owned portraits: another race's record adds one; the own race's record (bought as another race once) not twice.
            set_module_pref('o:r:elf', '1', 'gallery', $id);
            self::assertStringContainsString('Portraits owned: 2 of 307', $show());
            set_module_pref('o:r:human', '1', 'gallery', $id);
            set_module_pref('o:c:7', '1', 'gallery', $id);
            self::assertStringContainsString('Portraits owned: 3 of 307', $show());
            // A race with no portrait has no race of its own to count.
            db_query("UPDATE accounts SET race='Mutant' WHERE acctid=?", true, [$id]);
            self::assertStringContainsString('Portraits owned: 3 of 307', $show());
            db_query("UPDATE accounts SET race='Elf' WHERE acctid=?", true, [$id]);
            self::assertStringContainsString('Portraits owned: 3 of 307', $show());
            db_query("UPDATE accounts SET race='Troll' WHERE acctid=?", true, [$id]);
            self::assertStringContainsString('Portraits owned: 4 of 307', $show());
            // With a kill: the best is shown first, and the titles reached rise with the kills.
            db_query('UPDATE accounts SET dragonkills=3 WHERE acctid=?', true, [$id]);
            $text = $show();
            self::assertStringStartsWith("Fastest dragon kill: 25 days\nCreatures beaten: 3 of 288", $text);
            self::assertStringEndsWith('Titles reached: ' . $count(3), $text);
            self::assertSame(['Fastest dragon kill', '25 days'], [array_key_first($given()), $given()['Fastest dragon kill']]);
            db_query('UPDATE accounts SET bestdragonage=1 WHERE acctid=?', true, [$id]);
            self::assertSame('1 day', $given()['Fastest dragon kill']);
            self::assertGreaterThan($count(0), $count(3));
            // A kill with no best recorded (0) shows no days.
            db_query('UPDATE accounts SET bestdragonage=0 WHERE acctid=?', true, [$id]);
            self::assertStringNotContainsString('Fastest dragon kill', $show());
            // The module off: no line at all.
            self::assertTrue(deactivate_module('gallery'));
            $GLOBALS['output'] = '';
            $GLOBALS['session']['user']['prefs'] = [];
            modulehook('biostat', self::galleryTarget($id));
            self::assertStringNotContainsString('Creatures beaten', self::galleryText());
            self::assertTrue(activate_module('gallery'));
            self::assertTrue(injectmodule('gallery'));
        });
    }

    /** What resurrection_page_examine() says of one field: the fault's words, or 'new: ' and what would be stored, or 'nothing new'. */
    private static function pageField(string $field, string $typed): string
    {
        [$faults, $changes] = resurrection_page_examine([$field => $typed]);
        return $faults !== [] ? $faults[$field][1] : (array_key_exists($field, $changes) ? 'new: ' . $changes[$field] : 'nothing new');
    }

    /**
     * Maintenance task 32, and the core's since maintenance task 98 (lib/player_page.php): the motto's rule (at most 60 characters after
     * comment_sanitize(), counted with mb_strlen(), no control characters, valid text) and the link rules, each: 200 characters, no
     * space or control character, a URL, https, a host with a dot, no user name or password, and nothing the word filter would change,
     * by its own lists.
     */
    public function testTheMottoAndLinkRulesOfAPlayersPage(): void
    {
        require_once 'lib/player_page.php';
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 0, 0, 5);
            $motto = static fn (string $typed): string => self::pageField('motto', $typed);
            self::assertSame('nothing new', $motto(''));
            self::assertSame('nothing new', $motto('   '));
            self::assertSame('new: ' . str_repeat('a', 60), $motto(' ' . str_repeat('a', 60) . ' '));
            // Characters, not bytes: 60 two-byte characters fit, 61 do not.
            self::assertSame('new: ' . str_repeat('é', 60), $motto(str_repeat('é', 60)));
            self::assertSame('Your motto is too long: 60 characters at most. Nothing was changed.', $motto(str_repeat('é', 61)));
            self::assertSame('Your motto is too long: 60 characters at most. Nothing was changed.', $motto(str_repeat('a', 61)));
            // The limit is counted after comment_sanitize(): a stray backtick is written twice there, so 58 + "`z" is 61.
            self::assertSame('new: ' . str_repeat('a', 57) . '``z', $motto(str_repeat('a', 57) . '`z'));
            self::assertSame('Your motto is too long: 60 characters at most. Nothing was changed.', $motto(str_repeat('a', 58) . '`z'));
            // A colour code the game knows is kept as typed.
            self::assertSame('new: `@Hail `^the`0 road', $motto('`@Hail `^the`0 road'));
            foreach (["two\nlines", "tab\there", "nul\0", "del\x7f"] as $typed) self::assertStringContainsString('control characters', $motto($typed));
            self::assertStringContainsString('not valid text', $motto("bad \xC3\x28 utf8"));

            foreach (['https://example.com', 'https://www.example.com/a/b?c=d&e=f#g', 'https://example.com:8443/x', 'https://a.b', 'https://exa-mple.co.uk/~me',
                'https://example.com/' . str_repeat('a', 200 - strlen('https://example.com/'))] as $link) {
                self::assertNull(resurrection_page_link_error($link), $link);
            }
            $refused = [
                'http://example.com' => 'must start with https://', 'HTTPS://example.com' => 'must start with https://', 'ftp://example.com' => 'must start with https://',
                'javascript:alert(1)' => 'is not a valid address', 'example.com' => 'is not a valid address', 'https://' => 'is not a valid address',
                'https://localhost' => 'must have a host name with a dot in it', 'https://example' => 'must have a host name with a dot in it',
                'https://user@example.com' => 'cannot hold a user name or password', 'https://user:pass@example.com' => 'cannot hold a user name or password',
                'https://exa mple.com' => 'cannot hold spaces or control characters', "https://example.com/a\x01b" => 'cannot hold spaces or control characters',
                "https://example.com/a\tb" => 'cannot hold spaces or control characters',
                'https://example.com/' . str_repeat('a', 181) => 'is longer than 200 characters',
                "https://exämple.com" => 'is not a valid address'];
            foreach ($refused as $link => $why) self::assertSame($why, resurrection_page_link_error((string)$link), (string)$link);

            // The word filter's own lists, matched as soap() matches them: an address it would change is refused.
            self::galleryWords('badword', '', function (): void {
                self::assertSame('is not allowed', resurrection_page_link_error('https://example.com/badword'));
                self::assertSame('is not allowed', resurrection_page_link_error('https://badword.example.com'));
                self::assertNull(resurrection_page_link_error('https://example.com/goodword'));
                self::assertTrue(resurrection_filter_changes('see badword now'));
                self::assertFalse(resurrection_filter_changes('see goodword now'));
            });
            // A word on the good list is an exception, as it is to soap().
            self::galleryWords('badword', 'badword', function (): void {
                self::assertNull(resurrection_page_link_error('https://example.com/badword'));
            });
            // A moderator's text passes soap() unchanged and its notice prints; the link check does not bend, and does not
            // touch the session's superuser flags.
            self::galleryWords('badword', '', function (): void {
                $flags = $GLOBALS['session']['user']['superuser'];
                $GLOBALS['session']['user']['superuser'] = SU_EDIT_COMMENTS;
                $GLOBALS['session']['user']['prefs'] = [];
                $GLOBALS['output'] = '';
                self::assertSame('see badword now', soap('see badword now'));
                self::assertStringContainsString('lenient', self::galleryText());
                self::assertSame('is not allowed', resurrection_page_link_error('https://example.com/badword'));
                self::assertSame('', self::galleryText());
                self::assertSame(SU_EDIT_COMMENTS, $GLOBALS['session']['user']['superuser']);
                $GLOBALS['session']['user']['superuser'] = 0;
                self::assertNotSame('see badword now', soap('see badword now'));
                self::assertSame('is not allowed', resurrection_page_link_error('https://example.com/badword'));
                $GLOBALS['session']['user']['superuser'] = $flags;
            });
        });
    }

    /**
     * Maintenance task 32, and the core's since maintenance task 98: a player's page shows the motto through soap(), without the word "Motto"; links
     * show only at the link level or with a dragon kill, each an escaped link with rel="nofollow ugc noopener noreferrer"
     * and its address without https:// as the text, and a link the word filter would change since is not shown. The gallery prints none of it.
     */
    public function testAPlayersPageShowsTheMottoAndTheLinks(): void
    {
        require_once 'lib/player_page.php';
        require_once 'lib/admin_authority.php';
        $this->gallery(function (int $id): void {
            $show = function () use ($id): array {
                // A player looks at the page (the fixture account is staff, whom the word filter lets through).
                $GLOBALS['session']['user']['prefs'] = [];
                $flags = $GLOBALS['session']['user']['superuser'];
                $GLOBALS['session']['user']['superuser'] = 0;
                try { $own = resurrection_page_own(db_query('SELECT acctid,name,level,dragonkills,bio FROM accounts WHERE acctid=?', true, [$id])[0], resurrection_page_kept($id)); }
                finally { $GLOBALS['session']['user']['superuser'] = $flags; }
                return [$own['motto'], resurrection_page_links($own['links'])];
            };
            try {
                db_query("UPDATE accounts SET bio='' WHERE acctid=?", true, [$id]);
                self::galleryPatron($id, 0, 0, 5);
                self::assertSame(['', ''], $show());
                resurrection_page_write($id, ['motto' => 'Hail <b>the</b> road', 'link1' => 'https://example.com/?a=1&b=2', 'link2' => "https://example.org/x'y", 'link3' => '']);
                [$motto, $links] = $show();
                self::assertSame('Hail &lt;b&gt;the&lt;/b&gt; road', $motto);
                self::assertStringContainsString("<a href='https://example.com/?a=1&amp;b=2' rel='nofollow ugc noopener noreferrer'>example.com/?a=1&amp;b=2</a>", $links);
                self::assertStringContainsString("href='https://example.org/x&#039;y'", $links);
                self::assertSame(2, substr_count($links, 'rel=\'nofollow ugc noopener noreferrer\''));
                // The motto is shown through the word filter, as the words are.
                self::galleryWords('road', '', function () use ($show): void {
                    self::assertStringNotContainsString('road', strip_tags($show()[0]));
                    self::assertStringContainsString('Hail', $show()[0]);
                });
                // A link the filter would change now is not shown; the others are.
                self::galleryWords('example.org', '', function () use ($show): void {
                    $links = $show()[1];
                    self::assertStringNotContainsString('example.org', $links);
                    self::assertStringContainsString('example.com', $links);
                });
                // The level gate: below the link level, no links; a dragon kill opens them at any level.
                self::galleryPatron($id, 0, 0, 4);
                [$motto, $links] = $show();
                self::assertSame('', $links);
                self::assertStringContainsString('Hail', $motto);
                self::galleryPatron($id, 0, 1, 1);
                self::assertStringContainsString('example.com', $show()[1]);
                self::galleryPatron($id, 0, 0, 5);
                self::assertStringContainsString('example.com', $show()[1]);
                savesetting('linklevel', '6');
                self::assertSame('', $show()[1]);
                savesetting('linklevel', '5');
                // A motto that staff stopped shows nothing, and nor do words, whenever it was done (maintenance task 99; the blocked marker until then).
                resurrection_page_write($id, ['motto' => \RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1], true);
                self::assertSame('', $show()[0]);
                self::assertStringContainsString('example.com', $show()[1], 'the links stay');
                $words = static function (string $bio, ?string $time) use ($id): string {
                    db_query('UPDATE accounts SET bio=?,biotime=? WHERE acctid=?', true, [$bio, $time, $id]);
                    return resurrection_page_own(db_query('SELECT acctid,name,level,dragonkills,bio,biotime FROM accounts WHERE acctid=?', true, [$id])[0], resurrection_page_kept($id))['words'];
                };
                self::assertSame(['Hail.', 'Hail.', ''], [$words('Hail.', null), $words('Hail.', '2026-12-01 10:00:00'), $words(\RESURRECTION_BIO_BLOCKED, \RESURRECTION_BIO_BLOCKED_TIME)]);
                $words('', null);
                // The gallery prints nothing among who they are, on or off, and the page is the same without it.
                $GLOBALS['output'] = '';
                modulehook('bioinfo', self::galleryTarget($id), false, 'gallery');
                self::assertSame('', (string)$GLOBALS['output']);
                $on = $show();
                self::assertTrue(deactivate_module('gallery'));
                self::assertSame($on, $show());
                self::assertTrue(activate_module('gallery'));
                self::assertTrue(injectmodule('gallery'));
            } finally {
                savesetting('linklevel', '5');
                db_query('DELETE FROM account_pages WHERE acctid=?', true, [$id]);
            }
        });
    }

    /**
     * Maintenance task 32, and the core's since maintenance task 98: the player's save. Only the posted fields change and an empty one is stored empty; a
     * blocked motto refuses the save and changes nothing; links below the link level are refused; an unknown field is
     * refused; and a failure after the first write undoes the whole save.
     */
    public function testEditYourPageSavesOnlyAsTheRulesAllow(): void
    {
        require_once 'lib/player_page.php';
        require_once 'lib/admin_authority.php';
        $this->gallery(function (int $id): void {
            $csrf = $_POST['csrf_token'];
            $save = function (array $fields) use ($id, $csrf): array|string {
                $faults = resurrection_page_save(['csrf_token' => $csrf, 'action_token' => \Resurrection\Security\ActionToken::issue($_SESSION, 'page-edit', (string)$id), 'from' => ''] + $fields);
                return $faults === [] ? 'saved' : array_map(static fn (array $fault): string => $fault[0] . ':' . $fault[1], $faults);
            };
            $kept = static fn (): array => array_filter(array_diff_key(db_query('SELECT motto,mottoblocked,link1,link2,link3,link4,link5 FROM account_pages WHERE acctid=?', true, [$id])[0] ?? [], ['acctid' => 1]), static fn (mixed $value): bool => (string)$value !== '' && (string)$value !== '0');
            $changed = static fn (): ?string => db_query('SELECT changed FROM account_pages WHERE acctid=?', true, [$id])[0]['changed'] ?? null;
            try {
                self::galleryPatron($id, 0, 0, 5);
                self::assertSame('saved', $save(['motto' => '  Hail the road ', 'link1' => 'https://example.com', 'link2' => ' https://example.org/a ', 'link3' => '', 'link4' => '', 'link5' => '']));
                self::assertSame(['motto' => 'Hail the road', 'link1' => 'https://example.com', 'link2' => 'https://example.org/a'], $kept());
                self::assertMatchesRegularExpression('/\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\z/', (string)$changed());
                // Only what is posted changes: the motto alone leaves the links; a link field alone leaves the motto.
                self::assertSame('saved', $save(['motto' => 'New']));
                self::assertSame(['motto' => 'New', 'link1' => 'https://example.com', 'link2' => 'https://example.org/a'], $kept());
                self::assertSame('saved', $save(['link2' => '']));
                self::assertSame(['motto' => 'New', 'link1' => 'https://example.com'], $kept());
                // The same values again change nothing, the time included, and neither does a banner change that.
                db_query("UPDATE account_pages SET changed='2020-01-02 03:04:05' WHERE acctid=?", true, [$id]);
                self::assertSame('saved', $save(['motto' => 'New', 'link1' => 'https://example.com']));
                self::assertSame('saved', $save(['banner' => 'forest']));
                self::assertSame('2020-01-02 03:04:05', $changed());
                // A page with no motto and no link has no time: it is not on the staff's list.
                self::assertSame('saved', $save(['motto' => '', 'link1' => '']));
                self::assertSame([[], null], [$kept(), $changed()]);
                // What the player typed is refused with its reason, each part its own, and nothing is written.
                self::assertSame(['link2' => '400:Link 2 is not a valid address. Nothing was changed.'], $save(['motto' => 'Kept?', 'link1' => 'https://example.com', 'link2' => 'nonsense']));
                self::assertSame([], $kept());
                self::assertSame(['motto' => '400:Your motto is too long: 60 characters at most. Nothing was changed.', 'link5' => '400:Link 5 is longer than 200 characters. Nothing was changed.'],
                    $save(['motto' => str_repeat('a', 61), 'link5' => 'https://example.com/' . str_repeat('a', 200)]));
                // Not a field of the page: refused.
                foreach ([['motto' => 'x', 'link6' => 'https://example.com'], ['motto' => 'x', 'bio' => 'y'], ['motto' => ['x']]] as $fields) {
                    self::assertSame(['' => '400:That form holds something this page does not take. Nothing was changed.'], $save($fields));
                }
                self::assertSame([], $kept());
                // Links open at the link level, or with a dragon kill; a motto alone is fine below it.
                self::galleryPatron($id, 0, 0, 4);
                self::assertSame(['links' => '409:Links open at level 5. Nothing was changed.'], $save(['motto' => 'x', 'link1' => 'https://example.com']));
                self::assertSame([], $kept());
                self::assertSame('saved', $save(['motto' => 'Low']));
                self::galleryPatron($id, 0, 1, 1);
                self::assertSame('saved', $save(['link1' => 'https://example.com']));
                savesetting('linklevel', '15');
                self::galleryPatron($id, 0, 0, 14);
                self::assertSame(['links' => '409:Links open at level 15. Nothing was changed.'], $save(['link1' => 'https://example.net']));
                savesetting('linklevel', '5');
                // A blocked motto: the save is refused whole and changes nothing, links included; links alone still save.
                self::galleryPatron($id, 0, 0, 5);
                resurrection_page_write($id, ['motto' => \RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1], true);
                $before = $kept();
                self::assertSame(['motto' => '409:You cannot modify your motto. It has been blocked by the administrators! Nothing was changed.'], $save(['motto' => 'Free at last', 'link1' => 'https://example.net']));
                self::assertSame($before, $kept());
                self::assertSame('saved', $save(['link1' => 'https://example.net']));
                self::assertEquals(['motto' => \RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1, 'link1' => 'https://example.net'], $kept());
                db_query('DELETE FROM account_pages WHERE acctid=?', true, [$id]);
                // With the gallery off the page saves the same (until maintenance task 98 that closed it), and takes no portrait.
                self::assertTrue(deactivate_module('gallery'));
                self::assertSame('saved', $save(['motto' => 'x']));
                self::assertSame(['' => '400:That form holds something this page does not take. Nothing was changed.'], $save(['portrait' => 'r:human']));
                self::assertTrue(activate_module('gallery'));
                self::assertTrue(injectmodule('gallery'));
                db_query('DELETE FROM account_pages WHERE acctid=?', true, [$id]);
                // A failure after the first write undoes the whole save: no portrait, no motto, no link, no time.
                db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','o:c:7',?,'1'),('gallery','u:c:7',?,'1')", true, [$id, $id]);
                $GLOBALS['module_prefs'] = [];
                db_query("ALTER TABLE account_pages ADD CONSTRAINT fixture_mt98_link CHECK (link2 <> 'https://example.com/fail')");
                $whole = ['portrait' => 'c:7', 'motto' => 'Half', 'words' => 'Said.', 'link1' => 'https://example.com', 'link2' => 'https://example.com/fail'];
                try {
                    try { $save($whole); self::fail('The failure was hidden.'); }
                    catch (\RuntimeException $error) { self::assertSame('Database operation failed.', $error->getMessage()); }
                    self::assertSame([[], ['o:c:7' => '1', 'u:c:7' => '1'], ''], [$kept(), self::galleryPrefs($id), (string)db_query('SELECT bio FROM accounts WHERE acctid=?', true, [$id])[0]['bio']]);
                } finally {
                    db_query('ALTER TABLE account_pages DROP CONSTRAINT fixture_mt98_link');
                }
                $GLOBALS['module_prefs'] = [];
                self::assertSame('saved', $save(['motto' => 'Whole'] + $whole));
                self::assertSame(['Whole', 'c:7', 'Said.'], [$kept()['motto'], self::galleryPrefs($id)['shown'], (string)db_query('SELECT bio FROM accounts WHERE acctid=?', true, [$id])[0]['bio']]);
            } finally {
                savesetting('linklevel', '5');
                db_query('DELETE FROM account_pages WHERE acctid=?', true, [$id]);
            }
        });
    }

    /**
     * Maintenance task 98: the gallery gives the portraits a player owns (the hook ownportraits) and takes the one they choose (chooseportrait): the list is what the wall sells free,
     * nothing of somebody else's, and what isn't owned is refused and changes nothing.
     */
    public function testTheGalleryGivesThePortraitsOwnedAndTakesAChoice(): void
    {
        require_once 'lib/player_page.php';
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 50, 1, 5, 'Dwarf');
            $asked = static fn (): array => modulehook('ownportraits', ['acctid' => $id, 'portraits' => [], 'note' => '']);
            self::assertSame(['r:dwarf'], array_keys($asked()['portraits']));
            self::assertSame(['kind' => 'race', 'id' => 'dwarf', 'name' => 'Dwarf', 'worn' => true], $asked()['portraits']['r:dwarf']);
            self::assertSame("The ones you own. Thornquill's Gallery, on Market Street, paints more.", $asked()['note']);
            foreach (['u:c:7', 'o:c:7', 'u:c:9', 'o:m:3', 'o:d', 'o:r:elf'] as $owned) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,'1')", true, [$owned, $id]);
            db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','o:c:9',?,'1'),('gallery','shown',?,'c:7')", true, [$id + 900000, $id]);
            $GLOBALS['module_prefs'] = [];
            $kit = gallery_kit();
            $list = resurrection_page_portraits()['list'] ?? [];
            // The one worn, the race's, the others by name.
            $others = ['m:3' => $kit['master']['3']['name'], 'd' => 'The Green Dragon', 'r:elf' => 'Elf'];
            uasort($others, 'strnatcasecmp');
            self::assertSame(['c:7' => $kit['creature']['7']['name'], 'r:dwarf' => 'Dwarf', ...$others], array_map(static fn (array $one): string => $one['name'], $list));
            self::assertSame(['c:7'], array_keys(array_filter($list, static fn (array $one): bool => $one['worn'])));
            $choose = static fn (string $key): array => modulehook('chooseportrait', ['acctid' => $id, 'portrait' => $key, 'done' => false, 'refused' => '']);
            foreach (['c:9', 'c:99999', 'x', '', 'r:troll'] as $none) {
                $answer = $choose($none);
                self::assertSame([false, 'c:7'], [$answer['done'], self::galleryPrefs($id)['shown']], $none);
            }
            self::assertTrue($choose('m:3')['done']);
            self::assertSame('m:3', self::galleryPrefs($id)['shown']);
            // Nothing is paid for it.
            self::assertSame('50', (string)db_query('SELECT gold FROM accounts WHERE acctid=?', true, [$id])[0]['gold']);
            db_query("DELETE FROM module_userprefs WHERE modulename='gallery' AND userid=?", true, [$id + 900000]);
            self::assertTrue(deactivate_module('gallery'));
            self::assertNull(resurrection_page_portraits(), 'no module answers: the part is not there');
            self::assertTrue(activate_module('gallery'));
            self::assertTrue(injectmodule('gallery'));
        });
    }

    /**
     * Maintenance task 32, the core's since maintenance task 98 and one act since task 99: what staff write and mail when they take parts off a page, put them back and let a player write again, word
     * for word, and that an act refuses a page it does not fit (a repeat, a part that isn't there, a form that was shown another page).
     */
    public function testStaffActionsOnMottosAndLinksPlanTheirWritesAndMailsAndRefuseWhatDoesNotFit(): void
    {
        require_once 'lib/moderation_acts.php';
        $this->gallery(function (int $id): void {
            self::galleryPatron($id, 0, 0, 5);
            $player = (int)(db_query("SELECT acctid FROM accounts WHERE login='StaffsPlayer'")[0]['acctid'] ?? 0);
            if ($player === 0) {
                db_query("INSERT INTO accounts (login,name,password,laston,regdate,restorepage,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,emailaddress,emailverified,emailvalidation) VALUES ('StaffsPlayer','Page `^Staffs`0','x',NOW(),NOW(),'','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','','','','')");
                $player = (int)db_insert_id();
            }
            $seen = static fn (): string => resurrection_page_seen(resurrection_pages_stand([$player])[$player]);
            $letter = static function () use ($player): ?array {
                $row = db_query('SELECT messageid,msgfrom,subject,body FROM mail WHERE msgto=? ORDER BY messageid DESC LIMIT 1', true, [$player])[0] ?? null;
                if ($row === null) return null;
                db_query('DELETE FROM mail WHERE messageid=?', true, [$row['messageid']]);
                $says = static fn (string $stored): string => str_replace('`n', "\n", (string)translate_mail(\Resurrection\Security\MailContent::stored($stored) ?? $stored));
                return [$row['msgfrom'], $says($row['subject']), $says($row['body'])];
            };
            $held = static fn (): array => array_intersect_key(db_query('SELECT * FROM account_pages WHERE acctid=?', true, [$player])[0], ['motto' => 1, 'mottoblocked' => 1, 'link1' => 1, 'link2' => 1]);
            $refuses = static function (\Closure $act): bool {
                try { $act(); } catch (\ResurrectionPageChanged) { return true; }
                return false;
            };
            try {
                resurrection_page_write($player, ['motto' => 'Hail', 'link2' => 'https://example.com']);
                $shown = $seen();
                self::assertSame(['name' => 'Page `^Staffs`0', 'told' => true], resurrection_page_take_down($player, ['motto', 'links'], 'No lists of names.', $shown));
                self::assertEquals(['motto' => \RESURRECTION_BIO_BLOCKED, 'mottoblocked' => 1, 'link1' => '', 'link2' => ''], $held());
                self::assertSame(['0', 'Staff took down part of your page', "Staff took this off your page:\n\nYour motto: \"Hail\"\nYour links: \"example.com\"\n\nWhy: No lists of names.\n\nYou can't write a new motto until staff let you. You can add new links.\n\n"
                    . "If you think that's wrong, say so with Petition for Help."], $letter());
                // A repeat, a part that isn't there, and a form that was shown another page.
                self::assertTrue($refuses(static fn () => resurrection_page_take_down($player, ['motto', 'links'], 'x', $shown)));
                self::assertTrue($refuses(static fn () => resurrection_page_take_down($player, ['motto'], 'x', $seen())));
                resurrection_page_write($player, ['link1' => 'https://example.org']);
                self::assertTrue($refuses(static fn () => resurrection_page_take_down($player, ['links', 'words'], 'x', $seen())));
                self::assertTrue($refuses(static fn () => resurrection_page_take_down($player, ['links'], 'x', $shown)));
                self::assertTrue($refuses(static fn () => resurrection_page_take_down($player, [], 'x', $seen())));
                self::assertNull($letter());
                self::assertSame(['result' => 'let', 'name' => 'Page `^Staffs`0'], resurrection_page_let_write('motto', $player));
                self::assertEquals(['motto' => '', 'mottoblocked' => 0, 'link1' => 'https://example.org', 'link2' => ''], $held());
                self::assertSame(['0', 'Your motto has been unblocked', 'The system administrators have decided to unblock your motto.  You can once again enter a motto.'], $letter());
                self::assertSame('already', resurrection_page_let_write('motto', $player)['result']);
                self::assertSame('already', resurrection_page_let_write('words', $player)['result']);
                self::assertNull($letter());
                // The words alone, and back.
                db_query("UPDATE accounts SET bio='I hunt.',biotime='2026-12-01 10:00:00' WHERE acctid=?", true, [$player]);
                resurrection_page_take_down($player, ['words'], 'Why.', $seen());
                self::assertSame([['bio' => \RESURRECTION_BIO_BLOCKED, 'biotime' => \RESURRECTION_BIO_BLOCKED_TIME]], db_query('SELECT bio,biotime FROM accounts WHERE acctid=?', true, [$player]));
                self::assertStringContainsString("Your words: \"I hunt.\"\n\nWhy: Why.\n\nYou can't write new words until staff let you.\n\n", $letter()[2]);
                self::assertSame('let', resurrection_page_let_write('words', $player)['result']);
                self::assertSame([['bio' => '', 'biotime' => null]], db_query('SELECT bio,biotime FROM accounts WHERE acctid=?', true, [$player]));
                self::assertSame(['0', 'Your bio has been unblocked', 'The system administrators have decided to unblock your bio.  You can once again enter a bio entry.'], $letter());
                // Each of them one line of the debug log.
                self::assertSame(['took down the motto and the links on their page', 'unblocked the motto', 'took down the words on their page', 'unblocked the words on their page'],
                    array_map(static fn (array $row): string => explode('`0 ', (string)$row['message'])[1], db_query('SELECT message FROM debuglog WHERE target=? ORDER BY id', true, [$player])));
            } finally {
                db_query('DELETE FROM mail WHERE msgto=?', true, [$player]);
                db_query('DELETE FROM debuglog WHERE target=?', true, [$player]);
                db_query('DELETE FROM moderatedpages WHERE acctid=?', true, [$player]);
                db_query('DELETE FROM account_pages WHERE acctid=?', true, [$player]);
                db_query('DELETE FROM accounts WHERE acctid=?', true, [$player]);
            }
        });
    }

    /**
     * Maintenance task 31: valid_dk_title() accepts a title from any kill count at or below the player's, so the title
     * editor's rebuild (resurrection_title_rebuild()) leaves a title bought back from the rolls alone. 1.1.2's accepted
     * only the best rank's titles, and the rebuild reset every other title. A title above the player's kill count, or
     * in the other gender only, is still reset.
     */
    public function testValidDkTitleKeepsALowerRankTitleAndTheRebuildLeavesIt(): void
    {
        $this->gallery(function (int $id): void {
            $installs = !in_array(realpath('lib/errorhandling.php'), get_included_files(), true);
            foreach (['names', 'titles', 'content_editor', 'player_mutation'] as $library) require_once 'lib/' . $library . '.php';
            if ($installs) restore_error_handler();
            self::assertTrue(valid_dk_title('Farmboy', 3, 0));
            self::assertTrue(valid_dk_title('Squire', 3, 0));
            self::assertTrue(valid_dk_title('Gladiator', 3, 0));
            self::assertTrue(valid_dk_title('Farmgirl', 3, 1));
            self::assertFalse(valid_dk_title('Farmgirl', 3, 0));
            self::assertFalse(valid_dk_title('Legionnaire', 3, 0));
            self::assertFalse(valid_dk_title('Nobody', 3, 0));
            $accounts = db_query('SELECT acctid,name,title FROM accounts ORDER BY acctid');
            $login = (string)db_query('SELECT login FROM accounts WHERE acctid=?', true, [$id])[0]['login'];
            try {
                db_query("UPDATE accounts SET dragonkills=3, sex=0, ctitle='', title='Farmboy', name=? WHERE acctid=?", true, ['Farmboy ' . $login . '`0', $id]);
                self::hatCustomer($id, 0);
                $GLOBALS['output'] = '';
                $result = resurrection_title_rebuild();
                self::assertFalse($result['failed']);
                self::assertSame(['Farmboy', 'Farmboy ' . $login . '`0'], array_values(db_query('SELECT title,name FROM accounts WHERE acctid=?', true, [$id])[0]));
                // A title above the kill count is reset to one of the kill count's own.
                db_query("UPDATE accounts SET title='Legionnaire', name=? WHERE acctid=?", true, ['Legionnaire ' . $login . '`0', $id]);
                self::hatCustomer($id, 0);
                // The rebuild's output reads the signed-in player's preferences, as a page has them.
                $GLOBALS['session']['user']['prefs'] = \Resurrection\Security\PreferenceState::read($GLOBALS['session']['user']['prefs']);
                self::assertFalse(resurrection_title_rebuild()['failed']);
                self::assertSame('Gladiator', db_query('SELECT title FROM accounts WHERE acctid=?', true, [$id])[0]['title']);
            } finally {
                $GLOBALS['output'] = '';
                foreach ($accounts as $row) db_query('UPDATE accounts SET name=?, title=? WHERE acctid=?', true, [$row['name'], $row['title'], $row['acctid']]);
            }
        });
    }

    /** A picture's address as the game prints it (maintenance task 44): its path and the version of its bytes. */
    private static function v(string $path): string
    {
        return $path . '?v=' . substr((string)hash_file('sha256', __DIR__ . '/../../' . $path), 0, 12);
    }

    /**
     * Maintenance task 31: the playerportrait hook's answer is a kind and an id, which core resolves through Art; the
     * alt text names what it shows. Anything core cannot resolve (an answer that is not an array, an unknown kind, an
     * unseeded or malformed id, a race with no portrait, a path or markup) falls back to the player's race portrait.
     */
    public function testThePortraitHookFallsBackToTheRacePortraitForAnythingItCannotResolve(): void
    {
        require_once 'modules/gallery.php';
        $race = \Resurrection\Ui\Art::portrait('Human', 'Human');
        self::assertNotNull($race);
        $chosen = static fn (mixed $answer): ?array => resurrection_portrait_chosen($answer, 'Human', 'Human');
        foreach ([null, false, 'creature', [], ['kind' => 'race', 'id' => 'Human'], ['kind' => 'race', 'id' => 'Goblin'], ['kind' => 'race', 'id' => ['elf']],
                  ['kind' => 'creature', 'id' => '999'], ['kind' => 'creature', 'id' => '0'], ['kind' => 'creature', 'id' => '07'], ['kind' => 'creature', 'id' => '../race/elf'],
                  ['kind' => 'creature', 'id' => 'green-dragon'], ['kind' => 'creature'], ['kind' => 'master', 'id' => '15'], ['kind' => 'master', 'id' => 1.5],
                  ['kind' => 'path', 'id' => 'assets/portraits/race/elf.svg'], ['kind' => '<img>', 'id' => '1'], ['kind' => 'dragon ', 'id' => ''], ['id' => '1']] as $answer) {
            self::assertSame($race, $chosen($answer), var_export($answer, true));
        }
        $kit = gallery_kit();
        self::assertSame(['src' => self::v('assets/portraits/creature/7.svg'), 'alt' => $kit['creature']['7']['name'], 'width' => 200, 'height' => 240], $chosen(['kind' => 'creature', 'id' => '7']));
        self::assertSame(['src' => self::v('assets/portraits/creature/7.svg'), 'alt' => $kit['creature']['7']['name'], 'width' => 200, 'height' => 240], $chosen(['kind' => 'creature', 'id' => 7]));
        self::assertSame(['src' => self::v('assets/portraits/master/3.svg'), 'alt' => $kit['master']['3']['name'], 'width' => 200, 'height' => 240], $chosen(['kind' => 'master', 'id' => '3']));
        self::assertSame(['src' => self::v('assets/portraits/creature/green-dragon.svg'), 'alt' => 'The Green Dragon', 'width' => 200, 'height' => 240], $chosen(['kind' => 'dragon', 'id' => '']));
        self::assertSame(['src' => self::v('assets/portraits/race/elf.svg'), 'alt' => 'Elf', 'width' => 200, 'height' => 240], $chosen(['kind' => 'race', 'id' => 'elf']));
        // The race beside the portrait stays the player's: the template's race field is the race's name, not the hook's.
        $source = (string)file_get_contents('lib/pageparts.php');
        self::assertStringContainsString('"race"=>htmlspecialchars($racename, ENT_QUOTES|ENT_SUBSTITUTE, "UTF-8"),', $source);
        self::assertStringContainsString('modulehook("playerportrait", array("kind"=>"race", "id"=>$race))', $source);
    }

    /**
     * Maintenance task 36: the playerportrait hook answers for the account core names (acctid: a comment's author),
     * and without acctid for the signed-in player, as the character panel asks it. The commentary asks it once per
     * author on a page and keeps the answer for the rest of it; an author whose race has no portrait and whom no module
     * gave one has none (the empty frame).
     */
    public function testThePortraitHookAnswersForTheAccountItIsGiven(): void
    {
        $this->gallery(function (int $id): void {
            require_once 'lib/accounts.php';
            require_once 'lib/commentary.php';
            $author = resurrection_create_account('RzPortraitAuthor', 'Synthetic portrait author password');
            $blob = resurrection_create_account('RzPortraitBlob', 'Synthetic portrait author password');
            try {
                self::galleryPatron($id, 0);
                db_query("UPDATE accounts SET race='Human' WHERE acctid=?", true, [$author]);
                db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','o:r:troll',?,'1'),('gallery','shown',?,'r:troll'),('gallery','o:r:elf',?,'1'),('gallery','shown',?,'r:elf')",
                    true, [$author, $author, $id, $id]);
                $hook = static fn (array $args): mixed => modulehook('playerportrait', $args, false, 'gallery');
                // Without acctid: the signed-in player's portrait. With it: that account's, whoever is signed in.
                self::assertSame(['kind' => 'race', 'id' => 'elf'], $hook(['kind' => 'race', 'id' => 'Human']));
                self::assertSame(['kind' => 'race', 'id' => 'troll', 'acctid' => $author], $hook(['kind' => 'race', 'id' => 'Human', 'acctid' => $author]));
                self::assertSame(['kind' => 'race', 'id' => 'elf', 'acctid' => $id], $hook(['kind' => 'race', 'id' => 'Human', 'acctid' => $id]));
                // An account that shows nothing, or none at all: the answer is left as core asked it.
                self::assertSame(['kind' => 'race', 'id' => 'Human', 'acctid' => $blob], $hook(['kind' => 'race', 'id' => 'Human', 'acctid' => $blob]));
                self::assertSame(['kind' => 'race', 'id' => 'Human', 'acctid' => 0], $hook(['kind' => 'race', 'id' => 'Human', 'acctid' => 0]));
                // The commentary: the author's own portrait, then the same answer for the rest of the page.
                $troll = ['src' => self::v('assets/portraits/race/troll.svg'), 'alt' => 'Troll', 'width' => 200, 'height' => 240];
                self::assertSame($troll, resurrection_comment_portrait($author, 'Human'));
                db_query("UPDATE module_userprefs SET value='r:elf' WHERE modulename='gallery' AND userid=? AND setting='shown'", true, [$author]);
                db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','o:r:elf',?,'1')", true, [$author]);
                self::assertSame($troll, resurrection_comment_portrait($author, 'Human'), 'asked once per author on the page');
                self::assertSame(['src' => self::v('assets/portraits/race/elf.svg'), 'alt' => 'Elf', 'width' => 200, 'height' => 240], resurrection_comment_portrait($id, 'Human'));
                // No portrait of their own and none chosen: the race's, or none for a race without one.
                self::assertSame(['src' => self::v('assets/portraits/race/dwarf.svg'), 'alt' => 'Dwarf', 'width' => 200, 'height' => 240], resurrection_comment_portrait($blob, 'Dwarf'));
                self::assertNull(resurrection_comment_portrait($blob + 1000000, ''));
                self::assertNull(resurrection_comment_portrait($blob + 1000001, 'Goblin'));
                // The character panel's call stays as it was: no acctid.
                self::assertStringContainsString('modulehook("playerportrait", array("kind"=>"race", "id"=>$race))', (string)file_get_contents('lib/pageparts.php'));
                self::assertStringContainsString('modulehook("playerportrait", array("kind"=>"race", "id"=>$race, "acctid"=>$author))', (string)file_get_contents('lib/commentary.php'));
            } finally {
                foreach (['accounts_output', 'accounts', 'module_userprefs'] as $table) {
                    db_query('DELETE FROM ' . db_identifier($table) . ' WHERE ' . ($table === 'module_userprefs' ? 'userid' : 'acctid') . ' IN (?, ?)', true, [$author, $blob]);
                }
            }
        });
    }

    /**
     * Maintenance task 31: the capital's Market Street link, beside the haberdashery's, with a hotkey (y) no other
     * capital link uses; and the gallery's uninstall entry, which needs no step of its own.
     */
    public function testGalleryLinksFromMarketStreetWithItsOwnHotkey(): void
    {
        $this->gallery(function (int $id): void {
            require_once 'lib/module_manager.php';
            self::assertSame('', RESURRECTION_MODULE_UNINSTALL_STEPS['gallery']);
            $GLOBALS['session']['user']['location'] = getsetting('villagename', LOCATION_FIELDS);
            $GLOBALS['navbysection'] = []; $GLOBALS['navsection'] = '';
            gallery_dohook('village', ['marketnav' => 'Market Street', 'schemas' => ['marketnav' => 'village']]);
            $navs = json_encode($GLOBALS['navbysection']);
            self::assertStringContainsString('y?Thornquill', (string)$navs);
            self::assertStringContainsString('runmodule.php?module=gallery', (string)$navs);
            $GLOBALS['navbysection'] = []; $GLOBALS['navsection'] = '';
            $GLOBALS['session']['user']['location'] = 'Elsewhere';
            gallery_dohook('village', ['marketnav' => 'Market Street', 'schemas' => ['marketnav' => 'village']]);
            self::assertStringNotContainsString('gallery', (string)json_encode($GLOBALS['navbysection']));
            // No other link the capital shows uses y: village.php's own and the bundled modules' village hooks.
            $hotkeys = [];
            foreach (['village.php', ...glob('modules/*.php')] as $file) {
                preg_match_all('/addnav\(\s*(?:array\(\s*)?"([^"?]{1})\?/', (string)file_get_contents($file), $found);
                foreach ($found[1] as $key) $hotkeys[strtolower($key)][] = $file;
            }
            self::assertSame(['modules/gallery.php'], array_values(array_unique($hotkeys['y'])));
        });
    }
}
