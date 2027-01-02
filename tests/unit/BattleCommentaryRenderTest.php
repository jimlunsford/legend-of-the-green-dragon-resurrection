<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;

/**
 * The battle screen and the commentary on real pages (Phase 5 task 10, docs/history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md).
 *
 * Fights are played through their routes as a player plays them: the entry form's GET, its POST, then each Fight, every
 * POST carrying the tokens of the form the previous page printed, in one PHP session kept across the pages. mt_rand is
 * seeded before each page, so a fight (the creature chosen, every roll) is the same each run.
 *
 * In the Resurrection template: the fighter cards (the player, then the foe) with the numbers and bar widths of the
 * state the page saved; Fight as the one primary with Run beside it; the battle log as an ordered list, one item per
 * round, each labelled; the victory or defeat result block. Until Phase 5 task 15 every battle and commentary page was
 * also rendered in a 1.1.2 skin (jade.htm, by its cookie) and compared byte for byte with what cf13929 printed
 * (tests/fixtures/battle-commentary-old-skin.json); the skins are gone, and so are that test and its fixture
 * (docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 *
 * Rendering is TemplateRenderTest's and FormsRenderTest's: the PHP CLI over a symlinked tree. An installed database is
 * used as it is; an empty one is installed here with scripts/install.php --modules=none and emptied again afterwards.
 * The settings changed for the fights, the players, their mail, news and comments, and the clan are restored or removed.
 *
 * Phase 5 task 14 (docs/history/phase-5/PHASE5-TASK14-PORTRAITS-20261105.md): every foe card shows the foe's portrait, 200x240 with
 * the foe's name as its alt text: a forest or graveyard creature its own (by creatureid), a
 * training master the master's (by masterid), the Green Dragon its own, a PvP victim their race portrait; with two
 * foes, each card its own.
 *
 * Maintenance task 52 (docs/history/maintenance/MAINT52-20261223.md): the cards, then Fight and Run, then the round's lines,
 * then the abilities and automatic fighting; the player's card has the portrait of their race and their weapon; the foe is
 * named once, on the page that begins the fight. The cards' numbers and the lines are in tests/tooling/test_fight_page_http.py.
 */
final class BattleCommentaryRenderTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic battle render player password';
    /** Settings for the fights: automatic fighting offered, no forest or graveyard event in place of a fight. */
    private const array SETTINGS = ['autofight' => '1', 'autofightfull' => '1', 'forestchance' => '0', 'gravechance' => '0'];

    private static string $tree = '';
    private static string $work = '';
    private static bool $installed = false;
    /** @var array<string, list<array{value: string}>> */
    private static array $saved = [];
    private static int $sequence = 0;
    /** @var array<string, int> */
    private static array $steps = [];
    /** @var array<string, array<string, mixed>> the account's state after each page of the last fight */
    private array $states = [];

    public static function setUpBeforeClass(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $root = (string)realpath(self::ROOT);
        self::$work = sys_get_temp_dir() . '/resurrection-battle-render-' . bin2hex(random_bytes(6));
        self::$tree = self::$work . '/tree';
        mkdir(self::$tree . '/.sessions', 0700, true);
        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
            symlink($root . '/' . $entry, self::$tree . '/' . $entry);
        }
        file_put_contents(self::$tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
        chmod(self::$tree . '/dbconnect.php', 0600);
        $state = self::php('echo resurrection_install_state();');
        if ($state === 'empty') {
            [$code, $out, $err] = self::process([PHP_BINARY, 'scripts/install.php', '--modules=none', self::$tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'BattleRenderAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic battle render admin password'] + getenv());
            if ($code !== 0) { throw new \RuntimeException('Install failed: ' . $err . $out); }
            self::$installed = true;
        } elseif ($state !== 'installed') {
            throw new \RuntimeException('The disposable test database must be empty or installed, not ' . $state);
        }
        // The game clock is pinned too (GameClock, Phase 5 task 11): a run that crosses a game-day boundary (00:00, 06:00,
        // 12:00 or 18:00 UTC on the installer's clock) no longer sends the fights to a new day.
        $settings = self::SETTINGS + GameClock::settings();
        $names = var_export(array_keys($settings), true);
        self::$saved = json_decode(self::php('$s = []; foreach (' . $names . ' as $n) $s[$n] = db_query("SELECT value FROM settings WHERE setting=?", true, [$n]); echo json_encode($s);'), true);
        foreach ($settings as $name => $value) { self::php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree === '') { return; }
        try {
            if (self::$installed) {
                self::php('foreach (array_column(db_query("SHOW TABLES"), "Tables_in_resurrection_test") as $t) db_query("DROP TABLE " . db_identifier($t));');
            } else {
                $restore = '';
                foreach (self::$saved as $name => $rows) {
                    $restore .= 'db_query("DELETE FROM settings WHERE setting=?", true, [' . var_export($name, true) . ']);';
                    foreach ($rows as $row) {
                        $restore .= ' db_query("INSERT INTO settings (setting, value) VALUES (?, ?)", true, [' . var_export($name, true) . ', ' . var_export($row['value'], true) . ']);';
                    }
                }
                if ($restore !== '') { self::php($restore); }
            }
        } finally {
            self::remove(self::$work);
            self::$tree = '';
        }
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
    }

    /** A forest fight, three Fight presses after the encounter: the cards, the action bar and the log of each round. */
    public function testForestFightShowsCardsActionsAndTheRoundLog(): void
    {
        $this->withPlayer('RzForest', ['level' => 5, 'hitpoints' => 500, 'maxhitpoints' => 500, 'attack' => 1, 'defense' => 12], function (array $s): void {
            $pages = $this->forestFight($s, null, 3);
            foreach ($pages as $label => $page) {
                if ($label === 'forest entry') { continue; }
                $document = $this->document($page);
                $state = $this->states[$label];
                self::assertNotSame('', $state['badguy'], $label . ': the fight goes on');
                $this->assertCards($document, $state, $label);
                $this->assertActionBar($document, true, $label);
            }
            $document = $this->document($pages['fight 3']);
            $rounds = $this->rounds($document);
            self::assertCount(1, $rounds, 'one Fight, one round');
            self::assertNotSame([], $rounds[0]);
            // The encounter page's log opens with the encounter line, and no Fight divider is left.
            $entry = $this->document($pages['encounter']);
            $intro = $entry->querySelector('.rz-battle-log .rz-battle-intro .rz-battle-line');
            self::assertNotNull($intro);
            self::assertStringStartsWith('You have encountered ', trim($intro->textContent));
            self::assertStringContainsString('which lunges at you with ', $intro->textContent);
            foreach ($pages as $label => $page) {
                // Maintenance task 52: once, on the page that begins the fight, and no longer again every round.
                self::assertSame($label === 'encounter' ? 1 : 0, substr_count($page, 'which lunges at you with '), $label);
                self::assertStringNotContainsString('~ ~ ~ Fight ~ ~ ~', $page, $label);
                self::assertStringNotContainsString('Next round:', $page, $label);
                self::assertStringNotContainsString('End of Round:', $page, $label);
            }
        });
    }

    /** "For 5 Rounds": the log is an ordered list, one item per round fought, with no round label. */
    public function testAutomaticFightingLogsEachRoundAsAListItem(): void
    {
        $this->withPlayer('RzAuto', ['level' => 5, 'hitpoints' => 500, 'maxhitpoints' => 500, 'attack' => 1, 'defense' => 12], function (array $s): void {
            $this->forestFight($s, null, 0);
            $page = $this->submit($s, 'forest.php?op=fight', 'five');
            $document = $this->document($page);
            $list = $document->querySelector('.rz-battle-log ol.rz-battle-rounds');
            self::assertNotNull($list);
            self::assertCount(5, $this->rounds($document));
            $items = $this->elements($list);
            self::assertCount(5, $items);
            foreach ($items as $item) {
                self::assertSame('LI', $item->tagName);
                self::assertGreaterThan(0, $item->querySelectorAll('.rz-battle-line')->length);
            }
            $this->assertCards($document, $this->state($s), 'five rounds');
        });
    }

    /**
     * A win: the answer, headed by the foe, with the gold and the experience large, over the round's lines and the forest's
     * searches (maintenance task 53; until then a block headed Victory, with a line for each, after the last round).
     */
    public function testForestWinShowsTheVictoryResultBlock(): void
    {
        $this->withPlayer('RzWin', ['level' => 1, 'hitpoints' => 500, 'maxhitpoints' => 500, 'attack' => 400, 'defense' => 50], function (array $s): void {
            $pages = $this->forestFight($s, 'victory', 6);
            $document = $this->document(end($pages));
            // The cards, the result, what to do next, then this round's lines, and nothing after them.
            $parts = $this->elements($document->querySelector('.rz-battle'));
            self::assertSame(['rz-fighters', 'rz-answer', 'rz-next rz-next-ways', 'rz-fightbar rz-placebar', 'rz-battle-log'], array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), $parts));
            $result = $parts[1];
            $foe = $document->querySelector('.rz-fighter-foe');
            self::assertNotNull($foe);
            self::assertSame('You Have Slain ' . trim((string)$foe->querySelector('.rz-fighter-name')?->textContent) . '!', trim((string)$result->querySelector('h2')?->textContent), 'victory result block');
            self::assertStringNotContainsString('You have slain ', $result->textContent);
            $gains = [];
            foreach ($result->querySelectorAll('.rz-gains li') as $gain) { $gains[trim((string)$gain->querySelector('.rz-gain-words')?->textContent)] = trim((string)$gain->querySelector('.rz-gain-number')?->textContent); }
            self::assertArrayHasKey('experience', $gains);
            foreach ($gains as $gain) { self::assertMatchesRegularExpression('/\A\+[0-9][0-9,]*\z/', $gain); }
            // The foe's card says it is dead; no fight action is left, only the searches.
            self::assertStringContainsString('rz-fighter-down', (string)$foe->getAttribute('class'));
            self::assertStringContainsString('DEAD', $foe->textContent);
            self::assertNull($document->querySelector('.rz-battle form:not([action="forest.php?op=search"]), .rz-fightbar:not(.rz-placebar), .rz-battle-group'));
            self::assertSame(2, $document->querySelectorAll('.rz-battle form')->length, 'level 1 has two searches');
            self::assertSame('', $this->state($s)['badguy']);
        });
    }

    /**
     * A loss: the answer in the damage color, headed by the foe, with the death text, over its two ways on and the round's
     * lines (maintenance task 53; until then a block headed Defeat, after them).
     */
    public function testForestLossShowsTheDefeatResultBlock(): void
    {
        $this->withPlayer('RzLoss', ['level' => 5, 'hitpoints' => 1, 'maxhitpoints' => 50, 'attack' => 1, 'defense' => 0], function (array $s): void {
            $pages = $this->forestFight($s, 'defeat', 6);
            $document = $this->document(end($pages));
            $parts = $this->elements($document->querySelector('.rz-battle'));
            self::assertSame(['rz-fighters', 'rz-answer rz-answer-lost', 'rz-next rz-next-ways', 'rz-battle-log'], array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), $parts), 'defeat result block');
            $result = $parts[1];
            self::assertSame('You Have Been Slain by ' . trim((string)$document->querySelector('.rz-fighter-foe .rz-fighter-name')?->textContent), trim((string)$result->querySelector('h2')?->textContent));
            self::assertStringContainsString('All gold on hand has been lost!', $result->textContent);
            self::assertMatchesRegularExpression("/You may begin fighting again tomorrow\\.\\s+That's in [0-9]+h [0-9]+m\\./", $result->textContent);
            self::assertSame(['Go to the Land of the Shades', 'Daily News'], array_map(static fn (\Dom\Element $e): string => trim((string)$e->querySelector('b')?->textContent), $this->elements($parts[2])));
            $player = $document->querySelector('.rz-fighter-player');
            self::assertNotNull($player);
            // Maintenance task 52: a fight that began with hit points shows them to its end, and the player has none left. Since
            // maintenance task 83 the card is a fallen foe's: it says so, and its class makes it gray.
            self::assertSame(['HP', '0 / 50 · DEAD'], [trim((string)$player->querySelector('.rz-fighterbar-label')?->textContent), trim((string)$player->querySelector('.rz-fighterbar-value')?->textContent)]);
            self::assertSame('rz-fighter rz-fighter-player rz-fighter-down', $player->getAttribute('class'));
            self::assertSame(['0', '2'], [$this->bar($player), substr((string)$player->querySelector('.rz-fighterbar-was')?->getAttribute('class'), strlen('rz-fighterbar-was rz-fill-'))]);
            self::assertStringNotContainsString('rz-fighter-down', (string)$document->querySelector('.rz-fighter-foe')?->getAttribute('class'));
            // What it takes is in the text color, bold where 1.1.2's was (maintenance task 83).
            self::assertNull($result->querySelector('p:nth-last-of-type(-n+3) [class^="col"], p[class], [style]'));
            self::assertNull($document->querySelector('.rz-battle form, .rz-fightbar, .rz-battle-group'));
            self::assertSame(0, (int)$this->state($s)['alive']);
        });
    }

    /**
     * resurrection_battle_say() (maintenance task 83): a line of a fight's in the page's text color. Its text is looked up as it is
     * written, and then loses its colors, a translation's too; bold, the middle and the line's end stay; a name keeps the colors of
     * its own, closed after it; no color runs into the line or out of it.
     */
    public function testAFightsOwnLineIsInTheTextColorAndANameInItsOwn(): void
    {
        $met = '`@You met `^%s`@ with `%%s`@!`0`n';
        $cases = [
            'no colors of their own' => [[], $met, ['Ettin <b>Warrior', 'a rake'], 'You met Ettin &lt;b&gt;Warrior with a rake!<br>'],
            'a name in one color, closed and left open' => [[], $met, ['`@Green`0', '`#A sharp'], "You met <span class='colLtGreen'>Green</span> with <span class='colLtCyan'>A sharp</span>!<br>"],
            'a name in three colors' => [[], $met, ['`4Page `@Ma`^ren', 'a rake'],
                "You met <span class='colDkRed'>Page </span><span class='colLtGreen'>Ma</span><span class='colLtYellow'>ren</span> with a rake!<br>"],
            'numbers, and a line that leaves its color open' => [[], '`#You are awarded `^%s`# experience! `n(%s + %s = %s) ', [22, 89, 22, 111.0], 'You are awarded 22 experience! <br> (89 + 22 = 111)'],
            'bold and in the middle' => [[], '`c`b`$You receive an extra turn!`0`b`c`n', [], "<div class='rz-center'><b>You receive an extra turn!</b></div><br>"],
            'a percent sign' => [[], '`4%s%% of experience has been lost!`n', [15], '15% of experience has been lost!<br>'],
            'a translation with the colors' => [[$met => '`@Du triffst `^%s`@ mit `%%s`@!`0`n'], $met, ['`@Green', 'Harke'], "Du triffst <span class='colLtGreen'>Green</span> mit Harke!<br>"],
            'a translation without them' => [[$met => 'Du triffst %s mit %s!`n'], $met, ['`@Green', 'Harke'], "Du triffst <span class='colLtGreen'>Green</span> mit Harke!<br>"],
            'a translation with colors of its own, the last left open, its values turned round' => [[$met => '`b`!Mit `Q%2$s`! triffst`b du %1$s, `$ja`n'], $met, ['Ettin', 'Harke'], '<b>Mit Harke triffst</b> du Ettin, ja<br>'],
        ];
        $given = json_decode(self::php('foreach (["datetime", "modules", "holiday_texts", "output", "sanitize", "translator", "battle_view"] as $l) require_once "lib/" . $l . ".php";'
            . ' $session = ["user" => ["prefs" => [], "superuser" => 0]]; $given = [];'
            . ' foreach (json_decode(' . var_export(json_encode($cases, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true) . ', true) as $label => [$translations, $text, $values]) {'
            . ' $translation_namespace = "fixture"; $translation_table = ["fixture" => $translations]; $output = ""; $nestedtags = [];'
            // Between a line that left its color open and one that has none, as a module's may.
            . ' output_notl("`5Before "); resurrection_battle_say($text, ...$values); output_notl("after");'
            . ' $block_new_output = true; resurrection_battle_say($text, ...$values); $block_new_output = false; $given[$label] = $output; }'
            . ' echo json_encode($given, JSON_THROW_ON_ERROR);'), true, 8, JSON_THROW_ON_ERROR);
        // Each piece ends with a line's end of its own; spaces beside one mean nothing.
        $tidy = static fn (string $html): string => str_replace([' <br>', '<br> '], '<br>', trim((string)preg_replace('/\s+/', ' ', $html)));
        foreach ($cases as $label => [, , , $wanted]) {
            self::assertSame($tidy("<span class='colDkMagenta'>Before </span>" . $wanted . ' after'), $tidy($given[$label]), $label);
        }
    }

    /** A graveyard torment: the same components, with the soul's wording. */
    public function testGraveyardTormentUsesTheSameComponents(): void
    {
        $fields = ['level' => 3, 'alive' => 0, 'hitpoints' => 0, 'soulpoints' => 65, 'gravefights' => 10, 'deathpower' => 0];
        $this->withPlayer('RzGrave', $fields, function (array $s): void {
            $pages = $this->graveyardFight($s, 2);
            $document = $this->document($pages['fight 2']);
            $state = $this->state($s);
            self::assertNotSame('', $state['badguy'], 'the torment goes on');
            $this->assertCards($document, $state, 'torment', 'graveyard');
            // The dead are told "Torment" and "Flee", as 1.1.2 told them (maintenance task 62).
            $this->assertActionBar($document, true, 'torment', ['Torment', 'Flee']);
            self::assertCount(1, $this->rounds($document));
            $foe = $state['enemies'][0];
            self::assertSame($foe['creatureweapon'], trim((string)$document->querySelector('.rz-fighter-foe .rz-fighter-sub i')?->textContent));
            $entry = $this->document($pages['encounter']);
            self::assertStringStartsWith('You have encountered ', trim((string)$entry->querySelector('.rz-battle-intro .rz-battle-line')?->textContent));
        });
    }

    /** A training master fight: the same components, with Fight and no Run (training never offered one). */
    public function testTrainingMasterFightUsesTheSameComponents(): void
    {
        $fields = ['level' => 1, 'experience' => 200, 'seenmaster' => 0, 'hitpoints' => 300, 'maxhitpoints' => 300, 'attack' => 1, 'defense' => 30];
        $this->withPlayer('RzTrain', $fields, function (array $s): void {
            $pages = $this->trainingFight($s, 2);
            $document = $this->document($pages['fight 2']);
            $state = $this->state($s);
            self::assertNotSame('', $state['badguy'], 'the master fight goes on');
            $this->assertCards($document, $state, 'training', 'train');
            $this->assertActionBar($document, false, 'training');
            self::assertCount(1, $this->rounds($document));
            $foe = $document->querySelector('.rz-fighter-foe');
            self::assertNotNull($foe);
            self::assertSame($state['enemies'][0]['trainingmaxhp'], $this->hp($foe)[1]);
        });
    }

    /** Phase 5 task 14: a forest fight with two foes shows two cards, each with its own creature's portrait. */
    public function testTwoForestFoesShowTwoPortraits(): void
    {
        $multi = ['multifightdk' => '0', 'multichance' => '100', 'multibasemin' => '2', 'multibasemax' => '2', 'allowpackofmonsters' => '0'];
        $this->withSettings($multi, function (): void {
            $this->withPlayer('RzPair', ['level' => 5, 'hitpoints' => 500, 'maxhitpoints' => 500, 'attack' => 1, 'defense' => 12], function (array $s): void {
                $pages = $this->forestFight($s, null, 1);
                $state = $this->states['fight 1'];
                self::assertCount(2, $state['enemies'], 'two foes');
                self::assertNotSame($state['enemies'][0]['creatureid'], $state['enemies'][1]['creatureid']);
                $document = $this->document($pages['fight 1']);
                $this->assertCards($document, $state, 'two foes');
                $sources = [];
                foreach ($document->querySelectorAll('.rz-fighter-foe img.rz-fighter-portrait') as $image) { $sources[] = $image->getAttribute('src'); }
                self::assertCount(2, array_unique($sources));
                $this->assertCards($this->document($pages['encounter']), $this->states['encounter'], 'two foes, encounter');
            });
        });
    }

    /** Phase 5 task 14: the Green Dragon's card shows its portrait. */
    public function testGreenDragonShowsItsPortrait(): void
    {
        $this->withPlayer('RzDragon', ['level' => 15, 'hitpoints' => 5000, 'maxhitpoints' => 5000, 'attack' => 1, 'defense' => 100], function (array $s): void {
            $this->page($s, 'dragon.php', null, true);
            $page = $this->submit($s, 'dragon.php?op=begin');
            $state = $this->state($s);
            self::assertNotSame('', $state['badguy'], 'the dragon fight goes on');
            self::assertSame('The Green Dragon', $state['enemies'][0]['plainname']);
            $this->assertCards($this->document($page), $state, 'dragon', 'dragon');
            $page = $this->submit($s, 'dragon.php?op=fight');
            $this->assertCards($this->document($page), $this->state($s), 'dragon round', 'dragon');
        });
    }

    /** Phase 5 task 14: a PvP victim's card shows their race portrait. */
    public function testPvpFightShowsTheVictimsRacePortrait(): void
    {
        $this->withSettings(['pvp' => '1', 'pvpimmunity' => '5'], function (): void {
            $victim = (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account("RzVictim", ' . var_export(self::PASSWORD, true) . ');'
                . ' db_query("UPDATE accounts SET level=5, maxhitpoints=10000, hitpoints=250, attack=40, defense=20, alive=1, loggedin=0, locked=0, slaydragon=0, age=20, dragonkills=0, pk=0, pvpflag=?, location=?, race=?, badguy=? WHERE acctid=?", true, ["2000-01-01 00:00:00", "Degolburg", "Elf", "", $id]); echo $id;');
            self::assertGreaterThan(0, $victim);
            try {
                $fields = ['level' => 5, 'hitpoints' => 500, 'maxhitpoints' => 500, 'attack' => 1, 'defense' => 20, 'playerfights' => 10, 'location' => 'Degolburg', 'age' => 20];
                $this->withPlayer('RzAttacker', $fields, function (array $s) use ($victim): void {
                    // The attack form is bound to both accounts as they are: a first page view first, which fills a new
                    // account's preferences, so the form's view does not change the attacker it was issued for.
                    $this->page($s, 'village.php', null, true);
                    $this->page($s, 'pvp.php?act=attack&name=' . $victim, null, true);
                    $page = $this->submit($s, 'pvp.php?act=attack');
                    $state = $this->state($s);
                    self::assertNotSame('', $state['badguy'], 'the PvP fight goes on');
                    self::assertSame('Elf', $state['enemies'][0]['race']);
                    $this->assertCards($this->document($page), $state, 'pvp', 'pvp');
                    self::assertSame(self::v('assets/portraits/race/elf.svg'), $this->document($page)->querySelector('.rz-fighter-foe img')?->getAttribute('src'));
                });
            } finally {
                self::php('foreach (["mail" => "msgto=? OR msgfrom=?", "news" => "accountid=? OR accountid=?"] as $t => $w) db_query("DELETE FROM " . db_identifier($t) . " WHERE " . $w, true, [' . $victim . ', ' . $victim . ']);'
                    . ' foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $victim . ']);');
            }
        });
    }

    /**
     * The village's comments as a list of rows (maintenance task 36): each its portrait, its head line (the name, the
     * clan tag, the time stamp) and its words, an emote's action among them, a moderator's "Take It Down" in its dots ("Delete" until maintenance task 99, on their own line too), the
     * viewer's own marked; the pager, only the pages there are; the talk form's label and its Post; no script calls
     * addEvent. Phase 5 task 10 pinned 1.1.2's sentence ("says," and the quoted text), the Del form first and five pager
     * labels; until maintenance task 55 each new comment had its own "New", the action stood on the head line, the clan
     * tag had 1.1.2's brackets, and the pager said Newer with no newer page; until maintenance task 96 "Del" stood at a row's end, the
     * newest comment was the last, and the box, under the list, had Send.
     */
    public function testCommentaryIsAListWithAPagerAndALabelledForm(): void
    {
        $this->withPlayer('RzTalk', ['superuser' => 16], function (array $s): void {
            $this->withComments($s, function () use ($s): void {
                $page = $this->page($s, 'village.php');
                $document = $this->document($page);
                $list = $document->querySelector('.rz-content ul.rz-comments');
                self::assertNotNull($list);
                $items = [];
                foreach ($this->elements($list) as $child) {
                    self::assertSame('LI', $child->tagName);
                    $items[] = $child;
                }
                self::assertCount(25, $items, 'the village shows 25 comments');
                $texts = [];
                foreach ($items as $item) {
                    // The head line, then the text line when there is one.
                    $line = static fn (?\Dom\Element $e): ?string => $e === null ? null : preg_replace('/\s+/', ' ', trim($e->textContent));
                    $texts[] = implode(' | ', array_filter([$line($item->querySelector('.rz-comment-head')), $line($item->querySelector('.rz-comment-text'))], 'is_string'));
                    // The viewer's own comments are marked, and only theirs.
                    $own = str_contains((string)$item->querySelector('.rz-comment-name')?->textContent, 'RzTalkFriend') ? 'rz-comment rz-post' : 'rz-comment rz-comment-own rz-post';
                    self::assertSame($own, $item->getAttribute('class'));
                }
                $joined = implode("\n", $texts);
                self::assertStringNotContainsString('says,', $joined);
                self::assertStringNotContainsString('"', $joined);
                self::assertMatchesRegularExpression('#^Farmboy RzTalk \[10/30 \d\d:\d\d[ap]m\] \| Good morning, village\.$#m', $joined);
                self::assertMatchesRegularExpression('#^Farmboy RzTalkFriend RZB \[10/30 \d\d:\d\d[ap]m\] \| waves to the crowd\.$#m', $joined);
                self::assertMatchesRegularExpression('#^Farmboy RzTalkFriend RZB \[10/30 \d\d:\d\d[ap]m\] \| dances a little jig\.$#m', $joined);
                self::assertMatchesRegularExpression('#^Farmboy RzTalk \[10/30 \d\d:\d\d[ap]m\] \| is thinking about dragons\.$#m', $joined);
                // Every item: the portrait (an empty frame: these players have no race yet), then the body, with a moderator's Delete among the
                // dots at the right of its head line.
                foreach ($items as $item) {
                    $parts = $this->elements($item);
                    self::assertSame(['A', 'DIV'], array_map(static fn (\Dom\Element $e): string => $e->tagName, $parts));
                    // The portrait leads to the player's page as the name does (maintenance task 98), and is read once.
                    self::assertSame(['rz-post-face', 'true', '-1', $item->querySelector('a.rz-comment-name')?->getAttribute('href')], [$parts[0]->getAttribute('class'), $parts[0]->getAttribute('aria-hidden'), $parts[0]->getAttribute('tabindex'), $parts[0]->getAttribute('href')]);
                    self::assertMatchesRegularExpression('/\Abio\.php\?char=[1-9][0-9]*\z/', (string)$parts[0]->getAttribute('href'));
                    self::assertSame(['rz-comment-portrait rz-comment-portrait-none'], array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), $this->elements($parts[0])));
                    self::assertSame('rz-comment-body', $parts[1]->getAttribute('class'));
                    self::assertSame(['rz-post-top', 'rz-comment-text', 'rz-post-acts'], array_map(static fn (\Dom\Element $e): string => explode(' ', (string)$e->getAttribute('class'))[0], $this->elements($parts[1])));
                    $menu = $parts[1]->querySelectorAll('.rz-post-top > details.rz-post-more > ul.rz-post-menu > li > button[form="rz-press-village"]');
                    self::assertSame(str_contains((string)$item->getAttribute('class'), 'rz-comment-own') ? ['Pin to Your Page', 'Take Down'] : ['Follow RzTalkFriend', 'Block RzTalkFriend', 'Report This', 'Take It Down'],
                        array_map(static fn (\Dom\Element $e): string => $e->textContent, iterator_to_array($menu)));
                    // The last of them: a moderator's own way, or on the viewer's own line their "Take Down" (maintenance task 99; "Delete" on both until then).
                    $line = substr((string)$item->getAttribute('id'), strlen('rz-line-'));
                    self::assertSame(str_contains((string)$item->getAttribute('class'), 'rz-comment-own') ? ['press', 'takedown:' . $line] : ['removecomment', $line], [$menu[$menu->length - 1]->getAttribute('name'), $menu[$menu->length - 1]->getAttribute('value')]);
                    $time = $parts[1]->querySelector('.rz-comment-head > time.rz-comment-time');
                    self::assertNotNull($time);
                    self::assertMatchesRegularExpression('/\A2026-10-30T\d\d:\d0:00[+-]\d\d:\d\d\z/', (string)$time->getAttribute('datetime'));
                }
                // The author's name, whose color is the stylesheet's (white in 1.1.2), the bio link 1.1.2 printed.
                self::assertNotNull($list->querySelector('.rz-comment-head > a.rz-comment-name[href^="bio.php?char="]'));
                self::assertNull($list->querySelector('.rz-comment-name [class^="col"]'));
                // No mark on a new comment, and this session, made without a sign-in, has no line over them either.
                self::assertNull($list->querySelector('img[src="images/new.gif"], .rz-comment-new, .rz-comment-since'));
                self::assertDoesNotMatchRegularExpression('/\bNew\b/', (string)$list->textContent);

                $pager = $document->querySelector('nav.rz-pager');
                self::assertNotNull($pager);
                self::assertSame('Comment pages', $pager->getAttribute('aria-label'));
                // Every button of every post is the one form's, which posts where the box does.
                $press = $document->querySelector('form#rz-press-village[method="POST"][hidden]');
                self::assertSame($document->querySelector('form.rz-talkform')?->getAttribute('action'), $press?->getAttribute('action'));
                self::assertNotNull($press?->querySelector('input[name="csrf_token"]'));
                $labels = [];
                foreach ($this->elements($pager) as $child) { $labels[] = [$child->tagName, trim(strip_tags($child->textContent))]; }
                self::assertSame([['A', 'Older'], ['NOSCRIPT', 'Refresh']], $labels, 'on the newest page there is no newer one, and Refresh is for a browser without scripts');
                foreach ($pager->querySelectorAll('a') as $link) {
                    self::assertSame('button', $link->getAttribute('class'));
                    self::assertStringStartsWith('village.php?', (string)$link->getAttribute('href'));
                }
                self::assertSame(1, $document->querySelectorAll('.rz-talkplace .rz-button-primary:not(details *)')->length, 'one primary of the page\'s own: Post');
                // The page's other gold button is its map's, the forest (maintenance task 56).
                self::assertSame(1, $document->querySelectorAll('.rz-map a.rz-button-primary[href^="forest.php"]')->length);
                self::assertSame(2, $document->querySelectorAll('.rz-button-primary:not(details *)')->length);
                // And one in each post's box for a reply, closed until it is asked for.
                self::assertSame(25, $document->querySelectorAll('.rz-post details.rz-post-reply:not([open]) .rz-button-primary')->length);
                $form = $document->querySelector('form.rz-talkform');
                self::assertNotNull($form);
                self::assertSame('Post', $form->querySelector('.rz-button-primary')?->getAttribute('value'));
                $label = $document->querySelector('label[for="inputinsertcommentary"]');
                self::assertNotNull($label);
                self::assertSame('Speak', trim($label->textContent), 'the village\'s own label');
                self::assertNull($label->querySelector('*'), 'in the stylesheet\'s color: 1.1.2\'s green and its line breaks are gone');
                self::assertNotNull($form->querySelector('#inputinsertcommentary'));
                self::assertStringNotContainsString('addEvent', $page);
                self::assertStringNotContainsString('previewtext_draft', $page);
            });
        });
    }

    /**
     * Maintenance task 36: one comment of each kind, each its parts in order. A plain comment: the portrait, the head
     * line (name, clan tag, time), then the text. An emote (":", "::", "/me"): the same, its action where the text stands,
     * in italics (maintenance task 55; until then after the name on the head line). A comment in an area with its own talk
     * line (stored as :`3<verb>, "`#<text>`3"): the verb beside the name, the text under it. A game master's /game line:
     * no portrait and no name, marked rz-comment-game. The viewer's own: rz-comment-own. A race portrait for a known
     * race, alt text its name; an empty frame for an unknown one. No part has a color of its own but the clan tag's
     * border, its rank's, whatever the page round the talk has (the village's own words are green).
     */
    public function testEachKindOfCommentIsARowWithItsPartsInOrder(): void
    {
        $this->withPlayer('RzKinds', ['race' => 'Dwarf'], function (array $s): void {
            $this->withPlayer('RzKindsElf', ['race' => 'Elf', 'loggedin' => 0], function (array $elf) use ($s): void {
                $this->withPlayer('RzKindsBlob', ['race' => '', 'loggedin' => 0], function (array $blob) use ($s, $elf): void {
                    $this->withClan('RZK', 10, [$elf['acctid']], function () use ($s, $elf, $blob): void {
                        $this->withVillage($s, ['timestamp' => 2], [[$elf['acctid'], 'Plain words here.'], [$elf['acctid'], ':waves.'], [$elf['acctid'], '::is thinking.'],
                            [$elf['acctid'], '/me bows.'], [$elf['acctid'], ':`3sings, "`#A merry tune.`3"'], [0, '/gameThe wind howls.'],
                            [$s['acctid'], 'My own words.'], [$blob['acctid'], 'Who am I?']], function () use ($s): void {
                            $rows = $this->rows($this->document($this->page($s, 'village.php')));
                            self::assertCount(8, $rows);
                            // The newest first since maintenance task 96; here as they were said.
                            $rows = array_reverse($rows);
                            $elfPortrait = ['IMG', 'rz-comment-portrait', self::v('assets/portraits/race/elf.svg'), 'Elf'];
                            $head = ['A rz-plain-link rz-comment-name', 'SPAN rz-comment-clan colLtCyan'];
                            $meta = ['TIME rz-comment-time'];
                            $expected = [
                                ['rz-comment rz-post', $elfPortrait, [...$head, ...$meta], 'Farmboy RzKindsElf RZK ~', 'rz-comment-text', 'Plain words here.'],
                                ['rz-comment rz-post', $elfPortrait, [...$head, ...$meta], 'Farmboy RzKindsElf RZK ~', 'rz-comment-text rz-comment-action', 'waves.'],
                                ['rz-comment rz-post', $elfPortrait, [...$head, ...$meta], 'Farmboy RzKindsElf RZK ~', 'rz-comment-text rz-comment-action', 'is thinking.'],
                                ['rz-comment rz-post', $elfPortrait, [...$head, ...$meta], 'Farmboy RzKindsElf RZK ~', 'rz-comment-text rz-comment-action', 'bows.'],
                                ['rz-comment rz-post', $elfPortrait, [...$head, 'SPAN rz-comment-verb', ...$meta], 'Farmboy RzKindsElf RZK sings ~', 'rz-comment-text', 'A merry tune.'],
                                ['rz-comment rz-comment-game rz-post', null, $meta, '~', 'rz-comment-text', 'The wind howls.'],
                                ['rz-comment rz-comment-own rz-post', ['IMG', 'rz-comment-portrait', self::v('assets/portraits/race/dwarf.svg'), 'Dwarf'], ['A rz-plain-link rz-comment-name', ...$meta], 'Farmboy RzKinds ~', 'rz-comment-text', 'My own words.'],
                                ['rz-comment rz-post', ['SPAN', 'rz-comment-portrait rz-comment-portrait-none', null, null], ['A rz-plain-link rz-comment-name', ...$meta], 'Farmboy RzKindsBlob ~', 'rz-comment-text', 'Who am I?'],
                            ];
                            foreach ($rows as $n => $row) { self::assertSame($expected[$n], $row, 'row ' . $n); }
                            $document = $this->document((string)file_get_contents(self::$work . '/last-' . $s['id'] . '.html'));
                            $items = array_reverse(iterator_to_array($document->querySelectorAll('.rz-content ul.rz-comments > li')));
                            self::assertSame('sings', $items[4]->querySelector('.rz-comment-verb')?->textContent);
                            $colored = array_filter(iterator_to_array($document->querySelectorAll('.rz-content ul.rz-comments *')), static fn (\Dom\Element $e): bool => preg_match('/(?:^| )col[A-Z]/', (string)$e->getAttribute('class')) === 1);
                            self::assertSame(array_fill(0, 5, 'rz-comment-clan colLtCyan'), array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), array_values($colored)), 'the five tags alone');
                            self::assertSame('RZK', $items[0]->querySelector('.rz-comment-clan > .rz-comment-tag')?->innerHTML);
                            self::assertSame('true', $items[7]->querySelector('.rz-comment-portrait-none')?->getAttribute('aria-hidden'));
                            self::assertSame('200', $items[0]->querySelector('img')?->getAttribute('width'));
                            self::assertSame('240', $items[0]->querySelector('img')?->getAttribute('height'));
                        });
                    });
                });
            });
        });
    }

    /**
     * Maintenance task 36: a name, a clan tag, a comment and an area's verb holding markup, a quote, an ampersand, a
     * color code and a backtick each reach the row escaped (HTMLEntities, then appoencode() for the color codes): in the
     * head line and in the text, no element of theirs, their color codes as colors, a backtick as itself, and no
     * attribute holding a player's value.
     */
    public function testPlayerTextIsEscapedInEveryPartOfTheRow(): void
    {
        $this->withPlayer('RzEscape', [], function (array $s): void {
            $this->withPlayer('RzEscapeFriend', ['race' => 'Elf', 'loggedin' => 0], function (array $friend) use ($s): void {
                self::php('db_query("UPDATE accounts SET name=? WHERE acctid=?", true, [' . var_export('Rz<script>alert(1)</script>"q"&amp;`4Red``', true) . ', ' . $friend['acctid'] . ']);');
                $this->withClan('<"&`4', 31, [$friend['acctid']], function () use ($s, $friend): void {
                    $this->withVillage($s, ['timestamp' => 0], [
                        [$friend['acctid'], '<script>alert(2)</script> "q" & `4red`0 tick`z end`'],
                        [$friend['acctid'], ':`3sing<script>alert(3)</script> "q" & `4red`0 `z, "`#Verb <i>text</i> & "q"`3"'],
                    ], function () use ($s): void {
                        $page = $this->page($s, 'village.php');
                        // The list's opening tag carries the chat feed's attributes since maintenance task 37.
                        $start = strpos($page, "<ul class='rz-comments rz-posts'");
                        self::assertNotFalse($start);
                        $raw = substr($page, $start, strpos($page, "<div class='rz-talkfoot'>", $start) - $start);
                        $document = $this->document($page);
                        $list = $document->querySelector('.rz-content ul.rz-comments');
                        self::assertNotNull($list);
                        $items = array_reverse(iterator_to_array($list->querySelectorAll('li.rz-post')));
                        self::assertCount(2, $items);
                        // No element and no script of the players'.
                        self::assertSame(0, $list->querySelectorAll('script, i')->length);
                        self::assertDoesNotMatchRegularExpression('/<(?:script|i)\b/i', $raw);
                        foreach (['alert(1)', 'alert(2)', 'alert(3)'] as $marker) { self::assertStringContainsString('&lt;script&gt;' . $marker, $raw); }
                        // Every ampersand in the text starts an entity (the bio link's query is the game's own).
                        self::assertDoesNotMatchRegularExpression('/&(?![a-z]+;|#[0-9]+;)/i', (string)preg_replace('/<[^>]*>/', '', $raw));
                        // The head line: the name and the clan tag as text, their color codes as colors.
                        foreach ($items as $item) {
                            $name = $item->querySelector('.rz-comment-head > a.rz-comment-name');
                            self::assertSame('Rz<script>alert(1)</script>"q"&amp;Red`', $name?->textContent);
                            self::assertSame('Red`', $name?->querySelector('.colDkRed')?->textContent);
                            // The tag without 1.1.2's brackets, whose color, the founder's rank's, its border has; its own code a color.
                            self::assertSame('<"&', $item->querySelector('.rz-comment-clan')?->textContent);
                            self::assertSame('rz-comment-clan colLtRed', $item->querySelector('.rz-comment-clan')->getAttribute('class'));
                            self::assertSame(['colDkRed'], array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), $this->elements($item->querySelector('.rz-comment-clan > .rz-comment-tag'))));
                        }
                        // The text, and the verb.
                        self::assertSame('<script>alert(2)</script> "q" & red tick`z end`', $items[0]->querySelector('.rz-comment-text')?->textContent);
                        self::assertSame('red', $items[0]->querySelector('.rz-comment-text .colDkRed')?->textContent);
                        self::assertSame('sing<script>alert(3)</script> "q" & red `z', $items[1]->querySelector('.rz-comment-verb')?->textContent);
                        self::assertSame('red', $items[1]->querySelector('.rz-comment-verb .colDkRed')?->textContent);
                        self::assertSame('Verb <i>text</i> & "q"', $items[1]->querySelector('.rz-comment-text')?->textContent);
                        // No attribute holds a player's value: each is the game's own (classes, the bio link, Art's portrait).
                        foreach ($list->querySelectorAll('*') as $element) {
                            foreach ($element->attributes as $attribute) {
                                self::assertDoesNotMatchRegularExpression('/alert|script|[<>"`]|Verb|tick|sing/', $attribute->value, $element->tagName . ' ' . $attribute->name);
                            }
                        }
                    });
                });
            });
        });
    }

    /**
     * Maintenance task 36: the commentary pager is Older (1.1.2's Previous), Refresh and Newer (1.1.2's Next), each
     * 1.1.2's link; First Unseen and Last Page are gone. Since maintenance task 55 Older and Newer are there only when
     * they lead to a page (until then their labels stood there marked unavailable, and with exactly a page of comments
     * Older led to an empty one). Since maintenance task 96 Refresh, always there, is for a browser without scripts alone, the
     * last, and the list has its address for the feed's own line; and at the right of them stands what the talk is made with.
     */
    public function testCommentPagerIsOlderNewerAndRefreshWithoutScripts(): void
    {
        $this->withPlayer('RzPager', [], function (array $s): void {
            $this->withComments($s, function () use ($s): void {
                $pager = static function (\Dom\HTMLDocument $document): array {
                    $items = [];
                    $foot = $document->querySelector('.rz-content .rz-posts + .rz-talkfoot, .rz-content .rz-talkfoot');
                    self::assertSame('Powered by Bonumark Stream', $foot?->lastElementChild?->textContent);
                    self::assertSame('https://bonumark.org/', $foot?->querySelector('p.rz-poweredby > a')?->getAttribute('href'));
                    // What a browser with scripts has of it, and what one without them has more.
                    $shown = (string)preg_replace('#<noscript>.*?</noscript>#s', '', $foot->innerHTML);
                    foreach ([$shown, strtr($foot->innerHTML, ['<noscript>' => '', '</noscript>' => ''])] as $html) {
                        foreach (\Dom\HTMLDocument::createFromString('<!DOCTYPE html>' . html_entity_decode($html), LIBXML_NOERROR)->querySelectorAll('nav.rz-pager[aria-label="Comment pages"] > a.button') as $child) {
                            $items[trim($child->textContent)] = [$child->getAttribute('href'), $html !== $shown && !str_contains($shown, '>' . $child->textContent . '<')];
                        }
                    }
                    self::assertMatchesRegularExpression('/\Avillage\.php\?refresh=1&c=[0-9]+-[0-9]+#village\z/', (string)$items['Refresh'][0]);
                    self::assertSame($items['Refresh'][0], $document->querySelector('.rz-content ul.rz-comments')?->getAttribute('data-rz-feed-refresh'));
                    self::assertTrue($items['Refresh'][1]);
                    $items['Refresh'] = true;
                    return $items;
                };
                $older = ['village.php?comscroll=1&refresh=1#village', false];
                $newer = ['village.php?comscroll=0&refresh=1#village', false];
                self::assertSame(['Older' => $older, 'Refresh' => true], $pager($this->document($this->page($s, 'village.php'))));
                $second = $this->document($this->page($s, 'village.php?comscroll=1&refresh=1'));
                self::assertCount(5, $second->querySelectorAll('.rz-content ul.rz-comments > li'), 'the five oldest of thirty');
                self::assertSame(['Newer' => $newer, 'Refresh' => true], $pager($second));
                $back = $this->document($this->page($s, 'village.php?comscroll=0&refresh=1'));
                self::assertSame(25, $back->querySelectorAll('.rz-content ul.rz-comments > li')->length);
                self::assertSame(['Older' => $older, 'Refresh' => true], $pager($back), 'the page it came from is still there');
                // Fifty-one comments: the page between has both. Then exactly a page of them, and none at all.
                self::php('for ($i = 0; $i < 21; $i++) db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, ["village", ' . $s['acctid'] . ', "More.", "2026-10-30 20:00:00"]);');
                self::assertSame(['Older' => ['village.php?comscroll=2&refresh=1#village', false], 'Newer' => $newer, 'Refresh' => true],
                    $pager($this->document($this->page($s, 'village.php?comscroll=1&refresh=1', null, true))));
                foreach ([25 => true, 0 => false] as $left => $rows) {
                    self::php('$all = db_query("SELECT commentid FROM commentary WHERE section=? ORDER BY commentid", true, ["village"]); foreach (array_slice($all, ' . $left . ') as $row) db_query("DELETE FROM commentary WHERE commentid=?", true, [$row["commentid"]]);');
                    $page = $this->document($this->page($s, 'village.php', null, true));
                    self::assertSame($left, $page->querySelectorAll('.rz-content ul.rz-comments > li')->length);
                    self::assertSame(['Refresh' => true], $pager($page), $left . ' comments');
                }
            });
        });
    }

    /**
     * Maintenance task 36: a player who never set the time stamp preference sees Relative Time (1.1.2: None), in a
     * <time> element with the comment's postdate, and Preferences shows Relative Time chosen; a player who chose None
     * sees none. Relative Time is one number since maintenance task 55 ("56d"; "56d3h" until then).
     */
    public function testTimestampsDefaultToRelativeTime(): void
    {
        $this->withPlayer('RzClock', [], function (array $s): void {
            $this->withVillage($s, [], [[$s['acctid'], 'What time is it?']], function () use ($s): void {
                $item = $this->document($this->page($s, 'village.php'))->querySelector('.rz-content ul.rz-comments > li');
                $time = $item?->querySelector('.rz-comment-head > time.rz-comment-time');
                self::assertNotNull($time);
                self::assertMatchesRegularExpression('/\A[1-9][0-9]*d\z/', $time->textContent);
                self::assertSame(date('c', (int)strtotime('2026-10-30 08:00:00')), $time->getAttribute('datetime'));
                $prefs = $this->document($this->page($s, 'prefs.php', null, true));
                // Rows to pick since maintenance task 73, a list until then; one is chosen.
                self::assertSame(1, $prefs->querySelectorAll('input[type="radio"][name="timestamp"][checked]')->length);
                self::assertSame('2', $prefs->querySelector('input[type="radio"][name="timestamp"][checked]')?->getAttribute('value'));
                self::assertSame(['2', '1', '0'], array_map(static fn (\Dom\Element $o): string => (string)$o->getAttribute('value'), iterator_to_array($prefs->querySelectorAll('[name="timestamp"]'))));
            });
            $this->withVillage($s, ['timestamp' => 0], [[$s['acctid'], 'No clock for me.']], function () use ($s): void {
                $item = $this->document($this->page($s, 'village.php', null, true))->querySelector('.rz-content ul.rz-comments > li');
                self::assertNotNull($item);
                self::assertNull($item->querySelector('time'));
            });
        });
    }

    /**
     * Maintenance task 36: the moderation page uses the same rows, each with its checkbox and its Ban link at
     * its end and the section's name in its head line. A game master's /game line is
     * listed there too, with an empty ban reason: until this task the page failed on it (its reason was never set).
     * Maintenance task 76: the whole row is its box's label, the box says whose line it is, and every place is in one list,
     * each a choice under "Where" (until then a heading link for each).
     */
    public function testModerationRowsKeepTheirControlsAndListAGameMastersLine(): void
    {
        $this->withPlayer('RzModerator', ['superuser' => 80], function (array $s): void {
            $this->withVillage($s, ['timestamp' => 0], [[0, '/gameThe wind howls.'], [$s['acctid'], 'Order in the square.']], function () use ($s): void {
                $document = $this->document($this->page($s, 'moderate.php?op=said', null, true));
                $items = [];
                foreach ($document->querySelectorAll('.rz-content ul.rz-comments > li') as $item) {
                    if (preg_match('/The wind howls\.|Order in the square\./', (string)$item->textContent) === 1) { $items[] = $item; }
                }
                self::assertCount(2, $items);
                self::assertSame('rz-comment rz-comment-game rz-mrow', $items[0]->getAttribute('class'));
                self::assertSame('rz-comment rz-comment-own rz-mrow', $items[1]->getAttribute('class'));
                foreach ($items as $n => $item) {
                    [$label] = $this->elements($item);
                    self::assertSame('LABEL', $label->tagName);
                    $parts = $this->elements($label);
                    $mod = end($parts);
                    self::assertSame('rz-comment-mod', $mod->getAttribute('class'), 'the controls at the row\'s end');
                    $box = $mod->querySelector('input[type="checkbox"][name^="comment["]');
                    self::assertNotNull($box);
                    self::assertSame($box->getAttribute('id'), $label->getAttribute('for'));
                    self::assertSame(['The game: The wind howls.', 'Farmboy RzModerator: Order in the square.'][$n], $box->getAttribute('aria-label'));
                    // Nobody owns the game's own line, so there is nobody to ban beside it (maintenance task 77).
                    self::assertSame([null, 'Ban'][$n], $mod->querySelector('a.rz-comment-ban')?->textContent);
                    self::assertMatchesRegularExpression('/\A[^(].+ Square\z/', (string)$item->querySelector('.rz-comment-head > .rz-comment-section')?->textContent);
                }
                self::assertStringNotContainsString('userid=0', (string)$document->saveHTML(), 'no link leads to a ban of nobody');
                self::assertStringContainsString('&reason=Farmboy%20RzModerator%20says%2C%20%22Order%20in%20the%20square.%22', (string)$items[1]->querySelector('a.rz-comment-ban')?->getAttribute('href'));
                self::assertNotNull($document->querySelector('.rz-content select[name="area"] optgroup[label="The Game"] > option[value="village"]'));
            });
        });
    }

    /**
     * The village's rows, each as [class, portrait [tag, class, src, alt] or null, the head line's parts as "TAG class",
     * the head line's text with the time as "~", the class of the words under it, the words].
     *
     * @return list<array{0: string, 1: list<?string>|null, 2: list<string>, 3: string, 4: string, 5: string}>
     */
    private function rows(\Dom\HTMLDocument $document): array
    {
        $rows = [];
        foreach ($document->querySelectorAll('.rz-content ul.rz-comments > li') as $item) {
            $parts = $this->elements($item);
            $portrait = null;
            if ($parts !== [] && $parts[0]->getAttribute('class') === 'rz-post-face') {
                // A player's portrait leads to their page, as their name does (maintenance task 98); the game's own line has none.
                $way = array_shift($parts);
                self::assertSame($item->querySelector('a.rz-comment-name')?->getAttribute('href'), $way->getAttribute('href'));
                $inside = $this->elements($way);
                self::assertCount(1, $inside);
                $first = $inside[0];
                $portrait = [$first->tagName, $first->getAttribute('class'), $first->getAttribute('src'), $first->getAttribute('alt')];
            }
            self::assertCount(1, $parts, 'the body after the portrait, and nothing else for a player');
            self::assertSame('rz-comment-body', $parts[0]->getAttribute('class'));
            $body = $this->elements($parts[0]);
            // The head line with the dots at its right, the words, and the buttons under them (maintenance task 96).
            self::assertSame(['rz-post-top', 'rz-post-acts'], [$body[0]->getAttribute('class'), $body[2]->getAttribute('class')]);
            $body = [$body[0]->querySelector('.rz-post-who > .rz-comment-head'), $body[1]];
            self::assertNotNull($body[0]);
            $head = array_map(static fn (\Dom\Element $e): string => $e->tagName . ' ' . $e->getAttribute('class'), $this->elements($body[0]));
            $time = $body[0]->querySelector('time');
            $line = preg_replace('/\s+/', ' ', trim(str_replace($time === null ? "\0" : $time->textContent, '~', $body[0]->textContent)));
            $rows[] = [(string)$item->getAttribute('class'), $portrait, $head, (string)$line, (string)$body[1]->getAttribute('class'), trim($body[1]->textContent)];
        }
        return $rows;
    }

    /**
     * Runs $test with these comments in the village, [author, text] at 2026-10-30 08:00 and a minute apart, and the
     * viewer's preferences merged with $prefs (the time stamp preference left unset unless $prefs names it); removes
     * the game's own comments (author 0) afterwards. withPlayer() removes each player's.
     *
     * @param array<string, mixed> $s
     * @param array<string, mixed> $prefs
     * @param list<array{0: int, 1: string}> $comments
     */
    private function withVillage(array $s, array $prefs, array $comments, callable $test): void
    {
        $insert = 'db_query("DELETE FROM commentary WHERE section=?", true, ["village"]);';
        foreach ($comments as $n => [$author, $text]) {
            $insert .= ' db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, ["village", ' . $author . ', ' . var_export($text, true) . ', "' . sprintf('2026-10-30 08:%02d:00', $n) . '"]);';
        }
        self::php($insert . ' $r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); $a = $r[0];'
            . ' $p = $a["prefs"] === "" ? [] : unserialize($a["prefs"], ["allowed_classes" => false]); unset($p["timestamp"]); $p = array_merge($p, ' . var_export($prefs, true) . ');'
            . ' db_query("UPDATE accounts SET prefs=?, recentcomments=? WHERE acctid=?", true, [serialize($p), "2026-10-30 07:00:00", ' . $s['acctid'] . ']);');
        try {
            $test();
        } finally {
            self::php('db_query("DELETE FROM commentary WHERE author=0 AND section=?", true, ["village"]);');
        }
    }

    /**
     * Runs $test with a clan of this short name whose members have this rank, then removes it.
     *
     * @param list<int> $members
     */
    private function withClan(string $short, int $rank, array $members, callable $test): void
    {
        $clan = (int)self::php('db_query("INSERT INTO clans (clanname, clanshort, clanmotd, clandesc, motdauthor, descauthor, customsay) VALUES (?, ?, ?, ?, 0, 0, ?)", true, ["Row Render Clan", ' . var_export($short, true) . ', "", "", ""]);'
            . ' echo db_query("SELECT clanid FROM clans WHERE clanname=?", true, ["Row Render Clan"])[0]["clanid"];');
        self::php('db_query("UPDATE accounts SET clanid=?, clanrank=? WHERE acctid IN (' . implode(',', array_map('intval', $members)) . ')", true, [' . $clan . ', ' . $rank . ']);');
        try {
            $test();
        } finally {
            self::php('db_query("DELETE FROM clans WHERE clanid=?", true, [' . $clan . ']);');
        }
    }

    // The fights.

    /**
     * The forest: the search form, the encounter, then up to $presses Fight presses, stopping at the outcome asked
     * for (or failing if it never comes).
     *
     * @param array<string, mixed> $s
     * @return array<string, string>
     */
    private function forestFight(array $s, ?string $until, int $presses): array
    {
        $this->states = [];
        $pages = ['forest entry' => $this->page($s, 'forest.php?op=search', null, true)];
        $pages['encounter'] = $this->submit($s, 'forest.php?op=search');
        $this->states['encounter'] = $this->state($s);
        for ($i = 1; $i <= $presses; $i++) {
            if ($until !== null && $this->ended($s, $until)) { break; }
            $pages['fight ' . $i] = $this->submit($s, 'forest.php?op=fight');
            $this->states['fight ' . $i] = $this->state($s);
        }
        if ($until !== null) { self::assertTrue($this->ended($s, $until), 'the fight ended in ' . $until); }
        return $pages;
    }

    /** @param array<string, mixed> $s @return array<string, string> */
    private function graveyardFight(array $s, int $presses): array
    {
        $this->states = [];
        $pages = ['entry' => $this->page($s, 'graveyard.php', null, true)];
        $pages['encounter'] = $this->submit($s, 'graveyard.php?op=search');
        for ($i = 1; $i <= $presses; $i++) { $pages['fight ' . $i] = $this->submit($s, 'graveyard.php?op=fight'); $this->states['fight ' . $i] = $this->state($s); }
        return $pages;
    }

    /** @param array<string, mixed> $s @return array<string, string> */
    private function trainingFight(array $s, int $presses): array
    {
        $this->states = [];
        $pages = ['entry' => $this->page($s, 'train.php', null, true)];
        $pages['encounter'] = $this->submit($s, 'train.php?op=challenge');
        for ($i = 1; $i <= $presses; $i++) { $pages['fight ' . $i] = $this->submit($s, 'train.php?op=fight'); $this->states['fight ' . $i] = $this->state($s); }
        return $pages;
    }

    /** @param array<string, mixed> $s */
    private function ended(array $s, string $until): bool
    {
        $state = $this->state($s);
        if ($state['badguy'] !== '') { return false; }
        return $until === 'victory' ? (int)$state['alive'] === 1 : (int)$state['alive'] === 0;
    }

    // Assertions.

    /**
     * The player's card and each foe's: name, level, weapon, and hitpoints "current / max" with the bar's width, as the
     * state the page saved has them.
     *
     * @param array<string, mixed> $state
     */
    private function assertCards(\Dom\HTMLDocument $document, array $state, string $label, string $fight = 'forest'): void
    {
        // Maintenance task 52: your side, then theirs (one list of cards until then).
        $sides = $this->elements($document->querySelector('.rz-battle > .rz-fighters'));
        self::assertSame(['rz-fighters-side', 'rz-fighters-side'], array_map(static fn (\Dom\Element $e): string => (string)$e->getAttribute('class'), $sides), $label);
        $yours = $sides[0]->querySelectorAll('section.rz-fighter');
        $cards = $sides[1]->querySelectorAll('section.rz-fighter');
        self::assertSame([1, count($state['enemies'])], [$yours->length, $cards->length], $label);
        $player = $yours->item(0);
        self::assertStringContainsString('rz-fighter-player', (string)$player->getAttribute('class'), $label);
        self::assertSame($state['plainname'], trim((string)$player->querySelector('.rz-fighter-name')?->textContent), $label);
        // The weapon beside the level, but in the graveyard, where it is not used.
        self::assertSame('Level ' . $state['level'] . ($fight === 'graveyard' ? '' : ' · ' . $state['plainweapon']),
            trim((string)$player->querySelector('.rz-fighter-sub')?->textContent), $label);
        $alive = (int)$state['alive'] === 1;
        $mine = $alive ? [(int)$state['hitpoints'], (int)$state['maxhitpoints']] : [(int)$state['soulpoints'], (int)$state['level'] * 5 + 50];
        self::assertSame($alive ? 'HP' : 'Soul', trim((string)$player->querySelector('.rz-fighterbar-label')?->textContent), $label);
        self::assertSame($mine, $this->hp($player), $label);
        self::assertSame($this->width($mine[0], $mine[1]), $this->bar($player), $label);
        // Maintenance task 52: the player's card has the portrait of their race (none until then); each foe's has its own.
        self::assertSame([self::v('assets/portraits/race/unknown.svg'), 'Not chosen yet'], [$player->querySelector('img')?->getAttribute('src'), $player->querySelector('img')?->getAttribute('alt')], $label);
        $standing = count(array_filter($state['enemies'], static fn (array $enemy): bool => $enemy['creaturehealth'] > 0));
        foreach ($state['enemies'] as $index => $enemy) {
            $card = $cards->item($index);
            self::assertStringContainsString('rz-fighter-foe', (string)$card->getAttribute('class'), $label);
            // With more than one foe standing, the target's card says "Your target" ("Target" after its name until maintenance task 52).
            $marked = $standing > 1 && !empty($enemy['istarget']);
            self::assertSame($marked ? 'Your target' : null, $card->querySelector('.rz-fighter-mark')?->textContent, $label);
            self::assertSame($marked, str_contains((string)$card->getAttribute('class'), 'rz-fighter-target'), $label);
            self::assertSame($enemy['plainname'], trim((string)$card->querySelector('.rz-fighter-name')?->textContent), $label);
            $sub = $card->querySelector('.rz-fighter-sub');
            self::assertNotNull($sub);
            self::assertStringStartsWith('Level ' . $enemy['creaturelevel'], trim($sub->textContent), $label);
            self::assertSame($enemy['plainweapon'], trim((string)$sub->querySelector('i')?->textContent), $label);
            $max = $enemy['creaturemaxhealth'] ?? $enemy['trainingmaxhp'] ?? $enemy['pvpmaxhp'] ?? ($alive ? null : (int)$state['level'] * 5 + 50);
            self::assertNotNull($max, $label . ': the foe\'s maximum is known');
            // A PvP victim's numbers are the accounts table's, stored as text.
            [$health, $max] = [(float)$enemy['creaturehealth'], (float)$max];
            self::assertSame([(int)round($health), (int)round($max)], $this->hp($card), $label);
            self::assertSame($this->width($health, $max), $this->bar($card), $label);
            $this->assertPortrait($card, $this->portraitFor($enemy, $fight), $enemy['plainname'], $label);
        }
    }

    /** A picture's address as the game prints it (maintenance task 44): its path and the version of its bytes. */
    private static function v(string $path): string
    {
        return $path . '?v=' . substr((string)hash_file('sha256', self::ROOT . '/' . $path), 0, 12);
    }

    /**
     * The portrait a foe's card must show, worked out here from the foe as the state stores it, not from Art: a forest
     * or graveyard creature's by creatureid, a master's by masterid, the Green Dragon's, a PvP victim's race portrait.
     *
     * @param array<string, mixed> $enemy
     */
    private function portraitFor(array $enemy, string $fight): string
    {
        $path = match ($fight) {
            'forest', 'graveyard' => 'assets/portraits/creature/' . (int)$enemy['creatureid'] . '.svg',
            'train' => 'assets/portraits/master/' . (int)$enemy['creatureid'] . '.svg',
            'dragon' => 'assets/portraits/creature/green-dragon.svg',
            'pvp' => 'assets/portraits/race/' . strtolower((string)$enemy['race']) . '.svg',
        };
        self::assertFileExists(self::ROOT . '/' . $path);
        return self::v($path);
    }

    /** The card's one portrait: beside the name and level, 200x240, the foe's name as it shows as the alt text. */
    private function assertPortrait(\Dom\Element $card, string $src, string $alt, string $label): void
    {
        $images = $card->querySelectorAll('img');
        self::assertSame(1, $images->length, $label);
        $image = $card->querySelector('.rz-fighter > img.rz-fighter-portrait');
        self::assertNotNull($image, $label);
        self::assertSame([$src, $alt, '200', '240'], [$image->getAttribute('src'), $image->getAttribute('alt'),
            $image->getAttribute('width'), $image->getAttribute('height')], $label);
        self::assertNotSame('', trim($alt), $label);
        self::assertSame($image->nextElementSibling, $card->querySelector('.rz-fighter > .rz-fighter-text'), $label);
    }

    /** Fight, the one primary, with Run beside it (when the fight has Run), each with its key; the automatic fighting group. */
    private function assertActionBar(\Dom\HTMLDocument $document, bool $run, string $label, array $words = ['Fight', 'Run']): void
    {
        $primaries = $document->querySelectorAll('.rz-button-primary');
        self::assertSame(1, $primaries->length, $label . ': one primary');
        $main = $document->querySelector('.rz-battle > .rz-fightbar');
        self::assertNotNull($main, $label);
        $buttons = [];
        foreach ($main->querySelectorAll('form button') as $button) {
            $buttons[] = [$button->querySelector('.rz-key')?->textContent, trim((string)$button->lastChild?->textContent), str_contains((string)$button->getAttribute('class'), 'rz-button-primary')];
        }
        self::assertSame($run ? [['F', $words[0], true], ['R', $words[1], false]] : [['F', $words[0], true]], $buttons, $label);
        $auto = $document->querySelector('.rz-battle > .rz-battle-group[aria-labelledby="rz-battle-auto"]');
        self::assertNotNull($auto, $label);
        self::assertSame('Automatic Fighting', trim((string)$auto->querySelector('h2')?->textContent), $label);
        self::assertSame(3, $auto->querySelectorAll('form button.button')->length, $label);
        self::assertSame(['5', '0', 'U'], array_map(static fn ($key): string => trim((string)$key->textContent), iterator_to_array($auto->querySelectorAll('form button .rz-key'))), $label);
        self::assertSame(0, $auto->querySelectorAll('.rz-button-primary')->length, $label);
        // The cards, the bar, automatic fighting, the log: in that order (the bar and the groups together, before the log, until
        // maintenance task 52; automatic fighting after the log until task 89b).
        $order = [];
        foreach ($this->elements($document->querySelector('.rz-battle')) as $child) {
            $order[] = $child->getAttribute('aria-labelledby') === 'rz-battle-auto' ? 'automatic' : explode(' ', (string)$child->getAttribute('class'))[0];
        }
        self::assertSame(['rz-fighters', 'rz-fightbar', 'automatic', 'rz-battle-log'], array_values(array_unique($order)), $label);
    }

    /** @return list<list<string>> each round's lines' text; no round carries a label */
    private function rounds(\Dom\HTMLDocument $document): array
    {
        $rounds = [];
        foreach ($document->querySelectorAll('.rz-battle-log > ol.rz-battle-rounds > li.rz-battle-round') as $item) {
            self::assertNull($item->querySelector('.rz-battle-roundlabel, h1, h2, h3, h4, h5, h6'), 'no round label');
            self::assertDoesNotMatchRegularExpression('/\bRound \d/', $item->textContent, 'no "Round N"');
            $lines = [];
            foreach ($item->querySelectorAll('.rz-battle-line') as $line) { $lines[] = trim($line->textContent); }
            $rounds[] = $lines;
        }
        return $rounds;
    }

    /**
     * The element's child elements, in order. Dom\ParentNode::$children exists only from PHP 8.5; this walks
     * firstElementChild and nextElementSibling, which PHP 8.4 has too.
     *
     * @return list<\Dom\Element>
     */
    private function elements(?\Dom\Element $parent): array
    {
        $children = [];
        for ($child = $parent?->firstElementChild; $child !== null; $child = $child->nextElementSibling) { $children[] = $child; }
        return $children;
    }

    /** @return list<int> the card's "current / max" */
    private function hp(\Dom\Element $card): array
    {
        $value = trim((string)$card->querySelector('.rz-fighterbar-value')?->textContent);
        self::assertMatchesRegularExpression('#^\d+ / \d+$#', $value);
        return array_map('intval', explode(' / ', $value));
    }

    private function bar(\Dom\Element $card): string
    {
        $fill = $card->querySelector('.rz-fighterbar-track > .rz-fighterbar-fill');
        self::assertNotNull($fill);
        // The fill's width is its class, rz-fill-0 to rz-fill-100 (Phase 6 task 3; until then style="width: N%").
        self::assertNull($fill->getAttribute('style'));
        self::assertSame(1, preg_match('/^rz-fighterbar-fill rz-fill-([0-9]+)$/', (string)$fill->getAttribute('class'), $m));
        return $m[1];
    }

    /** The whole percent of the fill class: the nearest, but never empty unless empty, never full unless full. */
    private function width(int|float $current, int|float $max): string
    {
        $percent = max(0, min(100, $current / $max * 100));
        $step = (int)round($percent);
        return (string)($step === 0 && $percent > 0 ? 1 : ($step === 100 && $percent < 100 ? 99 : $step));
    }

    // Players, comments and pages.

    /**
     * Creates a player with these account fields, runs $test with a session for them, and removes them, their mail,
     * news and comments afterwards.
     *
     * @param array<string, int|string> $fields
     */
    private function withPlayer(string $login, array $fields, callable $test): void
    {
        $fields += ['loggedin' => 1, 'turns' => 10, 'gold' => 100, 'laston' => date('Y-m-d H:i:s'), 'lasthit' => date('Y-m-d H:i:s', time() + 60)];
        $set = implode(', ', array_map(fn ($k) => $k . '=?', array_keys($fields)));
        $id = (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', ' . var_export(self::PASSWORD, true) . ');'
            . ' db_query("UPDATE accounts SET ' . $set . ' WHERE acctid=?", true, array_merge(' . var_export(array_values($fields), true) . ', [$id])); echo $id;');
        self::assertGreaterThan(0, $id);
        $row = json_decode(self::php('echo json_encode(db_query("SELECT authversion, superuser FROM accounts WHERE acctid=?", true, [' . $id . '])[0]);'), true);
        $s = ['id' => 'rzbattle' . bin2hex(random_bytes(8)), 'acctid' => $id, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
        try {
            $test($s);
        } finally {
            self::php('foreach (["mail" => "msgto=? OR msgfrom=?", "news" => "accountid=? OR accountid=?", "commentary" => "author=? OR author=?"] as $t => $w) db_query("DELETE FROM " . db_identifier($t) . " WHERE " . $w, true, [' . $id . ', ' . $id . ']);'
                . ' foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $id . ']);');
            foreach (glob(self::$tree . '/.sessions/sess_' . $s['id']) ?: [] as $file) { unlink($file); }
        }
    }

    /**
     * Runs $test with these settings, then puts back what each was (or removes it).
     *
     * @param array<string, string> $settings
     */
    private function withSettings(array $settings, callable $test): void
    {
        $names = var_export(array_keys($settings), true);
        $saved = json_decode(self::php('$s = []; foreach (' . $names . ' as $n) $s[$n] = db_query("SELECT value FROM settings WHERE setting=?", true, [$n]); echo json_encode($s);'), true);
        foreach ($settings as $name => $value) { self::php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }
        try {
            $test();
        } finally {
            $restore = '';
            foreach ($saved as $name => $rows) {
                $restore .= 'db_query("DELETE FROM settings WHERE setting=?", true, [' . var_export($name, true) . ']);';
                foreach ($rows as $row) {
                    $restore .= ' db_query("INSERT INTO settings (setting, value) VALUES (?, ?)", true, [' . var_export($name, true) . ', ' . var_export($row['value'], true) . ']);';
                }
            }
            self::php($restore);
        }
    }

    /**
     * Thirty comments in the village (25 shown), from the viewer and from a second player in a clan: a greeting, an
     * emote, a /me, a :: emote and colored text among them, at fixed times; the viewer shows time stamps.
     *
     * @param array<string, mixed> $s
     */
    private function withComments(array $s, callable $test): void
    {
        $friend = (int)self::php('require_once "lib/accounts.php"; db_query("INSERT INTO clans (clanname, clanshort, clanmotd, clandesc, motdauthor, descauthor, customsay) VALUES (?, ?, ?, ?, 0, 0, ?)", true, ["Render Brigade", "RZB", "", "", ""]);'
            . ' $rows = db_query("SELECT clanid FROM clans WHERE clanshort=?", true, ["RZB"]); $clan = (int)$rows[0]["clanid"];'
            . ' $id = resurrection_create_account("RzTalkFriend", ' . var_export(self::PASSWORD, true) . '); db_query("UPDATE accounts SET clanid=?, clanrank=? WHERE acctid=?", true, [$clan, 10, $id]); echo $id;');
        $comments = [];
        for ($i = 1; $i <= 25; $i++) { $comments[] = [$i % 2 ? $friend : $s['acctid'], 'Small talk number ' . $i . '.']; }
        $comments = array_merge($comments, [[$s['acctid'], 'Good morning, village.'], [$friend, ':waves to the crowd.'], [$friend, '/me dances a little jig.'],
            [$s['acctid'], '::is thinking about dragons.'], [$friend, '`@The green smoke rises.']]);
        $insert = '';
        foreach ($comments as $n => [$author, $text]) {
            $insert .= 'db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, ["village", ' . $author . ', ' . var_export($text, true) . ', "' . sprintf('2026-10-30 %02d:%02d:00', 8 + intdiv($n, 6), ($n % 6) * 10) . '"]);';
        }
        self::php($insert . ' $r = db_query("SELECT prefs FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . ']); $a = $r[0];'
            . ' $p = $a["prefs"] === "" ? [] : unserialize($a["prefs"], ["allowed_classes" => false]); $p["timestamp"] = 1;'
            . ' db_query("UPDATE accounts SET prefs=?, recentcomments=? WHERE acctid=?", true, [serialize($p), "2026-10-30 10:00:00", ' . $s['acctid'] . ']);');
        try {
            $test();
        } finally {
            self::php('db_query("DELETE FROM commentary WHERE author=?", true, [' . $friend . ']); db_query("DELETE FROM clans WHERE clanshort=?", true, ["RZB"]);'
                . ' foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $friend . ']);');
        }
    }

    /**
     * POSTs the form on the session's last page whose action starts with $action (with $rounds, the automatic
     * fighting form for that many rounds), its hidden fields as the browser sends them.
     *
     * @param array<string, mixed> $s
     */
    private function submit(array $s, string $action, ?string $rounds = null): string
    {
        $last = (string)file_get_contents(self::$work . '/last-' . $s['id'] . '.html');
        $document = $this->document($last);
        foreach ($document->querySelectorAll('form') as $form) {
            if (!str_starts_with((string)$form->getAttribute('action'), $action)) { continue; }
            $fields = [];
            foreach ($form->querySelectorAll('input[type="hidden"]') as $input) { $fields[(string)$input->getAttribute('name')] = (string)$input->getAttribute('value'); }
            if (($fields['rounds'] ?? null) !== $rounds) { continue; }
            return $this->page($s, (string)$form->getAttribute('action'), $fields);
        }
        self::fail('No form ' . $action . ($rounds === null ? '' : ' (' . $rounds . ')') . " on the last page:\n" . substr($last, 0, 3000));
    }

    /**
     * One request in the player's session: a GET, or a POST of $post. The first request may set the account's allowed
     * navigation to its own URL, as the link that led there would have.
     *
     * @param array<string, mixed> $s
     * @param array<string, string>|null $post
     */
    private function page(array $s, string $url, ?array $post = null, bool $allow = false): string
    {
        if ($allow || !is_file(self::$work . '/last-' . $s['id'] . '.html')) {
            self::php('db_query("UPDATE accounts SET allowednavs=?, restorepage=? WHERE acctid=?", true, [serialize([' . var_export($url, true) . ' => true]), "", ' . $s['acctid'] . ']);');
        }
        [$script, $query] = array_pad(explode('?', html_entity_decode($url), 2), 2, '');
        parse_str($query, $get);
        $uri = '/' . $script . ($query === '' ? '' : '?' . $query);
        // The same seed for the same step of the same scenario, every run.
        self::$steps[$s['id']] = (self::$steps[$s['id']] ?? 0) + 1;
        $seed = 20261031 + self::$steps[$s['id']] * 7919;
        self::$sequence++;
        file_put_contents(self::$work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => " . var_export($post === null ? 'GET' : 'POST', true) . ", 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            "\$_POST = " . var_export($post ?? [], true) . ";\n" .
            "session_save_path(" . var_export(self::$tree . '/.sessions', true) . "); session_id(" . var_export($s['id'], true) . "); session_start();\n" .
            "if (!isset(\$_SESSION['session'])) \$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$s['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$s['authversion']}, 'auth_privileges' => {$s['superuser']}];\n" .
            "mt_srand($seed);\n" .
            "require '$script';\n");
        [$code, $out, $err] = self::process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . self::$tree . '/.sessions', self::$work . '/page.php'], self::$tree);
        self::assertSame(0, $code, $url . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $url);
        self::assertStringContainsString('</html>', $out, $url . ': ' . substr($out, 0, 2000));
        file_put_contents(self::$work . '/last-' . $s['id'] . '.html', $out);
        if (getenv('RESURRECTION_BATTLE_RENDER_DUMP')) {
            file_put_contents(getenv('RESURRECTION_BATTLE_RENDER_DUMP') . '/' . sprintf('%03d', self::$sequence) . '-' . preg_replace('/[^a-z0-9]+/i', '-', $url) . '.html', $out);
        }
        return $out;
    }

    /**
     * The account's state as the page saved it, with each foe's name and weapon as plain text.
     *
     * @param array<string, mixed> $s
     * @return array<string, mixed>
     */
    private function state(array $s): array
    {
        $state = json_decode(self::php('require_once "lib/sanitize.php"; $a = db_query("SELECT name, weapon, level, alive, hitpoints, maxhitpoints, soulpoints, badguy FROM accounts WHERE acctid=?", true, [' . $s['acctid'] . '])[0];'
            . ' $b = $a["badguy"] === "" ? [] : unserialize($a["badguy"], ["allowed_classes" => false]); $e = $b["enemies"] ?? [];'
            . ' foreach ($e as $i => $x) { $e[$i]["plainname"] = trim(full_sanitize($x["creaturename"])); $e[$i]["plainweapon"] = trim(full_sanitize($x["creatureweapon"])); }'
            . ' $a["plainname"] = trim(full_sanitize($a["name"])); $a["plainweapon"] = trim(full_sanitize($a["weapon"])); $a["enemies"] = array_values($e); echo json_encode($a);'), true);
        self::assertIsArray($state);
        return $state;
    }

    private function document(string $page): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR);
    }

    // Processes.

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private static function php(string $code): string
    {
        $preamble = 'require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = self::process([PHP_BINARY, '-r', $preamble . ' ' . $code], self::$tree);
        if ($exit !== 0 || $err !== '') { throw new \RuntimeException("exit $exit: $err$out"); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private static function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('proc_open failed'); }
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { self::remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
