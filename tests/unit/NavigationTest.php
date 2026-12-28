<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../../src/Ui/AssetUrl.php';
require_once __DIR__ . '/../../src/Ui/SafeFrame.php';

/**
 * The navigation (Phase 5 task 6, docs/history/phase-5/PHASE5-TASK6-NAVIGATION-20261030.md): navs rendered by the game's own nav code
 * (addnav(), buildnavs(), private_addnav()) through tests/fixtures/nav-render.php, in a PHP process of its own, with no
 * database.
 *
 * The hotkeys are pinned from 98fb6ec, the code before the key badges, whose private_addnav() is 1.1.2's: a label with
 * its key up front ("X?Label", with the key in the label, not in it, already taken, lowercase), a label whose first
 * letter is taken, labels with no free letter or digit, a translated label, labels with color codes, an entity and
 * HTML, popups, and a page that runs out of keys. The new code must give every item the same key.
 *
 * Until Phase 5 task 15 the old skins (jade.htm and Classic.htm) were rendered too, jade.htm's navs byte for byte as at
 * 98fb6ec; the skins are gone, and so is that pin (docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 *
 * In the new template each key shows as a badge equal to the link's accesskey and aria-keyshortcuts, the badge hidden
 * from assistive technology so the link's name is the label alone; the page's key map (read by assets/ui/keys.js)
 * has one entry per key, going where the link goes; and a page with no nav to show has no nav column.
 */
final class NavigationTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** The navs: each entry is one addnav() call. */
    private const array NAVS = [
        ['Gates'],
        ['D?Talk to Dag Durnick', 'inn.php?op=bartender'],
        ['Q?Return to the Village', 'village.php'],
        ['q?Quiet corner', 'inn.php?op=corner'],
        ['v?Return home', 'home.php'],
        ['!?`&&#149; __GOD MODE', 'forest.php?op=fight&skill=godmode', true],
        ['T?Train', 'train.php'],
        ['Streets'],
        ['Forest', 'forest.php'],
        ['Fight the Master', 'train.php?op=challenge'],
        ['Visit the Tavern', 'inn.php'],
        ['Bank', 'bank.php'],
        ['`@Green `^Dragon', 'dragon.php'],
        ['&#149; Mercenary Camp', 'mercenarycamp.php', true],
        ['<b>Hall of Fame</b>', 'hof.php', true],
        // A window of a host's own (maintenance task 70; the mail until then, whose link is an ordinary one now).
        ['Mail', 'runmodule.php?module=fixture', false, true, '550x300'],
        ['Open a window', 'list.php', false, true, ''],
        ['Help'],
        ['Read the help', ''],
        ['', 'hidden.php?op=secret'],
        ['Exhaust'],
        ['Armor Shop', 'armor.php'],
        ['Weapons Shop', 'weapons.php'],
        ['Healer', 'healer.php'],
        ['Jewelry', 'jewelry.php'],
        ['Kitchen', 'kitchen.php'],
        ['Lodge', 'lodge.php'],
        ['News', 'news.php'],
        ['Oracle', 'oracle.php'],
        ['Prison', 'prison.php'],
        ['Riddles', 'riddles.php'],
        ['Stables', 'stables.php'],
        ['Undertaker', 'undertaker.php'],
        ['Vault', 'vault.php'],
        ['Xylophone', 'xylo.php'],
        ['Yard', 'yard.php'],
        ['Zoo', 'zoo.php'],
        ['Clock', 'clock.php'],
        ['Ice', 'ice.php'],
        ['Pier 9', 'pier.php'],
        ['0 to 8 in 1 2 3', 'count.php'],
        ['4 5 6 7', 'more.php'],
        ['Go', 'go.php'],
        ['!!!', 'bang.php'],
        ['Digits 12345678', 'digits.php?n=1'],
        ['Digits 12345678', 'digits.php?n=2'],
        ['Digits 12345678', 'digits.php?n=3'],
        ['Digits 12345678', 'digits.php?n=4'],
        ['Digits 12345678', 'digits.php?n=5'],
        ['Digits 12345678', 'digits.php?n=6'],
        ['Digits 12345678', 'digits.php?n=7'],
        ['Last one', 'last.php'],
        ['Zebra', 'zebra.php'],
    ];
    /** The translated label (translate() as the translation tables would answer). */
    private const array TRANSLATIONS = ['Visit the Tavern' => 'Besuche die Taverne', 'Bank' => '`^Ye Olde `2Bank'];

    /**
     * Each nav item's key, in order (null: no key), as 98fb6ec chose them. Notes: "Q?Return to the Village" has no Q
     * in its label, so 1.1.2 prefixes "(Q) " and the key is Q; "q?Quiet corner" asks for q, already taken by Q, so the
     * first free letter is used; "v?Return home" asks for a lowercase v that is not in the label, and 1.1.2's search
     * then lands on the "(" of the "(V) " prefix it added, so the key is "("; "Stables" and the others with no key have
     * no free letter or digit; "Digits 12345678" takes the free digits one by one until the page runs out of keys.
     */
    private const array PINNED_KEYS = ['D', 'Q', 'u', '(', '!', 'T', 'F', 'i', 'B', 'Y', 'G', 'M', 'H', 'a', 'O', 'r', 'W', 'e',
        'J', 'K', 'L', 'N', 'c', 'P', 's', null, null, 'V', 'X', null, 'Z', null, null, '9', '0', '4', null, null,
        '1', '2', '3', '5', '6', '7', '8', null, null];
    /** The access keys the page used (the $accesskeys global), in the order taken, as 98fb6ec took them. */
    private const array PINNED_ACCESSKEYS = ['d', 'q', 'u', '(', '!', 't', 'f', 'i', 'b', 'y', 'g', 'm', 'h', 'a', 'o', 'r', 'w', 'e',
        'j', 'k', 'l', 'n', 'c', 'p', 's', 'v', 'x', 'z', '9', '0', '4', '1', '2', '3', '5', '6', '7', '8'];

    public function testEveryNavKeepsTheKey98fb6ecGaveIt(): void
    {
        $page = $this->render();
        self::assertSame(self::PINNED_KEYS, array_column($this->items($page['html']), 'accesskey'));
        self::assertSame(self::PINNED_ACCESSKEYS, $page['accesskeys']);
    }

    public function testEachKeyShowsAsABadgeBeforeAPlainLabel(): void
    {
        $page = $this->render();
        $items = $this->items($page['html']);
        self::assertCount(47, $items);
        foreach ($items as $item) {
            // The badge, the accesskey and aria-keyshortcuts carry the same key; no key, none of them, and an empty badge.
            self::assertSame($item['accesskey'], $item['shortcut'], $item['link']);
            self::assertSame($item['accesskey'] ?? '', html_entity_decode($item['badge'], ENT_QUOTES), $item['link']);
            // The link holds the hidden badge and the label, nothing else: its accessible name is the label alone.
            self::assertSame('<span class="rz-key" aria-hidden="true">' . $item['badge'] . '</span><span class="rz-navlabel">' . $item['label'] . '</span>', $item['content']);
            // The label shows plain: no in-label marking, no "(X) " prefix, and every tag it opens closed in it.
            self::assertStringNotContainsString('navhi', $item['label'], $item['link']);
            self::assertDoesNotMatchRegularExpression('/\(.\) /', $item['label'], $item['link']);
            self::assertSame(substr_count($item['label'], '<span'), substr_count($item['label'], '</span>'), $item['link']);
            self::assertStringStartsNotWith('</', $item['label'], $item['link']);
        }
        $labels = array_column($items, 'label', 'link');
        self::assertSame('Talk to Dag Durnick', $labels['inn.php?op=bartender&c=7']);
        self::assertSame('Return to the Village', $labels['village.php?c=7']);
        self::assertSame('Return home', $labels['home.php?c=7']);
        self::assertSame("<span class='colLtWhite'>&#149; GOD MODE</span>", $labels['forest.php?op=fight&skill=godmode&c=7']);
        self::assertSame('Besuche die Taverne', $labels['inn.php?c=7']);
        self::assertSame("<span class='colLtYellow'>Ye Olde </span><span class='colDkGreen'>Bank</span>", $labels['bank.php?c=7']);
        self::assertSame('<b>Hall of Fame</b>', $labels['hof.php?c=7']);
        self::assertSame('Stables', $labels['stables.php?c=7']);
        // The popups keep their target; the popup's size is data for assets/ui/behaviors.js, which opens it as 1.1.2's
        // onClick did (Phase 6 task 3).
        self::assertStringContainsString("class=\"rz-navitem nav\" target='_blank' data-rz-popup=\"550x300\"><span class=\"rz-key\" aria-hidden=\"true\">a</span>", $page['html']);
        self::assertStringNotContainsString('onClick', $page['html']);
        self::assertStringContainsString("class=\"rz-navitem nav\" target='_blank'><span class=\"rz-key\" aria-hidden=\"true\">O</span>", $page['html']);
        // Headings and help text, the hidden nav allowed but not shown.
        self::assertStringContainsString('<h2 class="rz-navhead">Gates</h2>', $page['html']);
        self::assertStringContainsString('<div class="rz-navhelp">Read the help</div>', $page['html']);
        self::assertStringNotContainsString('hidden.php', $page['html']);
        self::assertContains('hidden.php?op=secret', $page['allowednavs']);
    }

    /**
     * A link to one of the papers (maintenance task 70) opens in the same tab, whoever adds it and however: no window, no counter,
     * which the mail would not take, and its key goes there.
     */
    public function testALinkToAPaperIsAnOrdinaryOne(): void
    {
        $papers = ['mail.php', 'mail.php?op=write&to=Maren', 'motd.php', 'petition.php?op=faq', 'runmodule.php?module=cities&op=faq'];
        $windows = ['runmodule.php?module=cities&op=travel', 'mail.php.example', 'translatortool.php?u=mail.php', 'https://elsewhere.example/mail.php'];
        foreach ([[false], [false, true], [false, true, ''], [false, true, '300x200']] as $how) {
            foreach (array_merge($papers, $windows) as $link) {
                $page = $this->render([['Go'], array_merge(['P?Paper', $link], $how)]);
                $paper = in_array($link, $papers, true);
                $html = '<a href="' . htmlspecialchars($link, ENT_QUOTES);
                if ($paper) {
                    self::assertStringContainsString($html . '"  accesskey="P" aria-keyshortcuts="P"  class="rz-navitem nav" >', $page['html'], $link);
                    self::assertSame([['P', 'go', $link]], $page['keys'], $link);
                } else {
                    self::assertSame(count($how) > 1, str_contains($page['html'], "target='_blank'"), $link);
                    self::assertSame(count($how) > 1 ? ($how[2] ?? '500x300') === '' ? 'open' : 'popup' : 'go', $page['keys'][0][1], $link);
                }
            }
        }
    }

    public function testTheKeyMapHasOneEntryPerKeyGoingWhereTheLinkGoes(): void
    {
        $page = $this->render();
        $items = array_values(array_filter($this->items($page['html']), fn (array $item) => $item['accesskey'] !== null));
        self::assertIsArray($page['keys']);
        self::assertCount(count($items), $page['keys']);
        self::assertSame(array_map(fn (array $item) => strtoupper((string)$item['accesskey']), $items), array_column($page['keys'], 0));
        foreach ($items as $n => $item) {
            $entry = $page['keys'][$n];
            self::assertSame($item['href'], $entry[2], $item['link']);
            if ($item['href'] === 'runmodule.php?module=fixture') {
                self::assertSame(['A', 'popup', 'runmodule.php?module=fixture', 'runmodulephpmodulefixture', 'scrollbars=yes,resizable=yes,width=550,height=300'], $entry);
            } elseif ($item['href'] === 'list.php') {
                self::assertSame(['O', 'open', 'list.php'], $entry);
            } else {
                self::assertSame('go', $entry[1], $item['link']);
            }
        }
        // The map rides in {script} as data, on the static script (its data-rz-keys attribute since Phase 6 task 3); no
        // inline key handler and no script element without a src.
        $script = (string)$page['script'];
        self::assertSame(1, preg_match("#\\A<script src=\"" . preg_quote(\Resurrection\Ui\AssetUrl::versioned('assets/ui/keys.js'), '#') . "\" defer data-rz-keys='([^']*)'></script>\\z#s", $script, $json), $script);
        self::assertSame($page['keys'], json_decode($json[1], true));
        foreach (['onkeypress', 'keyevent', 'window.location', 'window.open', '<!--', '&', '<b>'] as $absent) {
            self::assertStringNotContainsString($absent, $json[1], $absent);
        }
        // page_footer() removes every {tag} left in the page; the map has none for it to remove.
        self::assertSame($script, preg_replace("/{[^} \t\n\r]*}/i", '', $script));
        $braces = $this->render([['Brace', 'brace.php?x={y}']]);
        self::assertSame($braces['script'], preg_replace("/{[^} \t\n\r]*}/i", '', (string)$braces['script']));
        self::assertStringContainsString('brace.php?x=\\u007by\\u007d', (string)$braces['script']);
        self::assertSame([['B', 'go', 'brace.php?x={y}&c=7-' . substr($braces['keys'][0][2], -6)]], $braces['keys']);
        // No key, no map and no script.
        $none = $this->render([['!!!', 'bang.php'], ['', 'hidden.php']]);
        self::assertSame([], $none['keys']);
        self::assertSame('', $none['script']);
    }

    public function testTranslatorButtonsStayBeforeTheLink(): void
    {
        $page = $this->render([['Forest', 'forest.php'], ['Bank', 'bank.php']], true);
        self::assertSame(2, substr_count($page['html'], "<a href='translatortool.php' class='t-button'>T</a><a href=\""));
        // The translated Bank label ("`^Ye Olde `2Bank") takes its key from the translation.
        self::assertSame(['F', 'Y'], array_column($this->items($page['html']), 'accesskey'));
    }

    /**
     * A page that asked for its navs as a map (maintenance task 56, the village): the same navs, built once and in their
     * places, and handed over with their headings in place of the menu, whose rows they are byte for byte.
     */
    public function testNavsHandedOverForAMapAreTheMenusOwn(): void
    {
        $blocked = ['block' => ['bank.php', 'armor.php'], 'blockcat' => ['Help']];
        foreach ([[], ['translator' => true], $blocked, ['leave' => true, 'location' => 'Degolburg'], ['leave' => true, 'location' => 'Degolburg', 'navad' => '<p>Ad</p>']] as $n => $more) {
            $navs = [...self::NAVS, ['Return to the Lobby', 'clan.php'], ['A line'], ['`#Text`0 of a module', ''], ['<i>Raw</i>', '!!!addraw!!!', true]];
            $menu = $this->render($navs, more: $more);
            $page = $this->render($navs, more: $more + ['map' => true]);
            // The two are drawn one after the other, and an address carries the time it was drawn, to the second.
            foreach (['keys', 'accesskeys', 'allowednavs', 'script'] as $same) { self::assertSame($this->timeless($menu[$same]), $this->timeless($page[$same]), "$n $same"); }
            self::assertNull($menu['map']);
            $rows = '';
            foreach ($page['map'] as $group) {
                self::assertNotSame([], $group['navs']);
                $rows .= $group['heading'] . implode('', array_column($group['navs'], 'row')) . "\n";
                foreach ($group['navs'] as $entry) {
                    if ($entry['made'] === null) {
                        self::assertContains($entry['nav'][1], ['', '!!!addraw!!!']);
                        continue;
                    }
                    $made = $entry['made'];
                    self::assertStringContainsString('<a href="' . $made['link'] . '" ' . $made['accesskey'] . ' class="rz-navitem nav" ' . $made['popup'] . '><span class="rz-key" aria-hidden="true">' . $made['key'] . '</span><span class="rz-navlabel">' . $made['html'] . '</span></a>', $entry['row']);
                    self::assertSame(isset($more['translator']), $made['button'] !== '' && str_starts_with($entry['row'], $made['button']));
                }
            }
            // The page's one way out, the nearest place, stands beside the title; any other is on the map.
            if (isset($more['leave'])) {
                self::assertStringContainsString('aria-label="Return to the Lobby"', $page['wayout']);
                self::assertStringNotContainsString('clan.php', $rows);
                self::assertStringContainsString('village.php', $rows);
                self::assertSame(isset($more['navad']), str_contains($page['html'], 'clan.php'));
                self::assertStringNotContainsString('village.php', $page['html']);
            } else {
                self::assertSame('', $page['html']);
                self::assertSame($this->timeless($menu['html']), $this->timeless($rows));
            }
            if ($more === $blocked) { self::assertDoesNotMatchRegularExpression('/bank\.php|armor\.php|Read the help/', $rows); }
        }
    }

    /**
     * A nav that is a press (maintenance task 64): the template's own row with a button in its form in place of the link, in the
     * same place, with the same words, key and entry in the allowed navs; every other row is byte for byte what it was.
     */
    public function testANavThatIsAPressIsTheSameRowAsAForm(): void
    {
        $press = ['train.php?op=challenge', 'fixture-scope', '7:2026-12-26 00:00:00'];
        $bare = static fn (string $html): array => preg_split('/(?=<h2 |<a |<form method|<div class="rz-navhelp)/', $html) ?: [];
        $older = '<a {accesskey} href="{link}" class="nav" {popup}><b>{key}</b> {text}</a><br>';
        foreach ([[], ['translator' => true], ['navitem' => $older], ['navitem' => \Resurrection\Ui\SafeFrame::parts()['navitem']]] as $n => $more) {
            $was = $this->render(more: $more);
            $page = $this->render(more: $more + ['presses' => [$press]]);
            foreach (['accesskeys', 'allowednavs'] as $same) { self::assertSame($this->timeless($was[$same]), $this->timeless($page[$same]), "$n $same"); }
            $token = $page['actions']['fixture-scope']['token'];
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
            self::assertSame($press[2], $page['actions']['fixture-scope']['context']);
            [$before, $after] = [array_map($this->timeless(...), $bare($was['html'])), array_map($this->timeless(...), $bare($page['html']))];
            self::assertCount(count($before), $after);
            $differ = array_keys(array_diff_assoc($after, $before));
            self::assertCount(1, $differ, "$n");
            [$link, $form] = [$before[$differ[0]], $after[$differ[0]]];
            // The key the link had, i, is the button's: its page presses it, and Alt with it still works without a script.
            self::assertMatchesRegularExpression('~\A<form method="POST" action="train\.php\?op=challenge&amp;c=7" class="rz-navpress"><input type="hidden" name="csrf_token" value="[a-f0-9]{64}">'
                . '<input type="hidden" name="action_token" value="' . $token . '"><button type="submit"[^>]* accesskey="i" aria-keyshortcuts="i" data-rz-key="I" data-rz-nav data-rz-once>(.*?)</button></form>~s', $form, "$n");
            self::assertStringNotContainsString('href', $form);
            // The same words in the same row: only the tags around them changed.
            $words = static fn (string $row): string => (string)preg_replace('~<a [^>]*>|</a>|<form.*?<button[^>]*>|</button></form>~s', '|', $row);
            self::assertSame($words($link), $words($form), "$n");
            self::assertSame(1, preg_match('/class="([^"]*)"/', $link, $classes));
            self::assertStringContainsString('<button type="submit" class="' . $classes[1] . '"', $form);
            // Its key presses, every other goes where it went.
            $keys = $this->timeless($was['keys']);
            foreach ($keys as $at => $key) { if ($key[0] === 'I') { $keys[$at] = ['I', 'press']; } }
            self::assertSame($keys, $this->timeless($page['keys']), "$n");
            if (isset($more['translator'])) { self::assertStringContainsString("class='t-button'>T</a><form method=\"POST\" action=\"train.php?op=challenge", $page['html']); }
        }
        // On a map it is handed over with its fields, and a page can put it where it likes, as a link or as a press.
        $page = $this->render(more: ['presses' => [$press], 'map' => true]);
        $made = array_column(array_merge(...array_column($page['map'], 'navs')), 'made');
        $pressed = array_values(array_filter($made, static fn (?array $nav): bool => ($nav['press'] ?? '') !== ''));
        self::assertCount(1, $pressed);
        self::assertStringContainsString($page['actions']['fixture-scope']['token'], $pressed[0]['press']);
        // A blocked one is not there, and gives no token; one that opens a popup stays a link.
        $page = $this->render(more: ['presses' => [$press, ['runmodule.php?module=fixture', 'fixture-popup', 'x']], 'block' => [$press[0]]]);
        self::assertSame([], $page['actions']);
        self::assertStringNotContainsString('<form', $page['html']);
    }

    /**
     * The way out beside the title that is a press (maintenance task 65): the template's own part with a button in its form in
     * place of the link, with the same class, name, picture and words, in the game's template and in the safe frame. With no
     * other link it has the key; with one, the menu's row keeps it.
     */
    public function testAWayOutThatIsAPressIsTheSameControlAsAForm(): void
    {
        $press = ['forest.php?op=leave', 'fixture-scope', 'bound'];
        $wayout = ['leave' => true, 'wayout' => ['forest.php?op=leave', 'The Forest']];
        foreach ([[], ['waypart' => \Resurrection\Ui\SafeFrame::parts()['wayout']]] as $n => $part) {
            foreach ([[['Go'], ['The Forest', 'forest.php?op=leave']], [['Go'], ['Stay', 'stay.php'], ['The Forest', 'forest.php?op=leave']]] as $navs) {
                $alone = count($navs) === 2;
                $was = $this->render($navs, more: $part + $wayout);
                $page = $this->render($navs, more: $part + $wayout + ['presses' => [$press]]);
                $token = $page['actions']['fixture-scope']['token'];
                self::assertSame($this->timeless($was['allowednavs']), $this->timeless($page['allowednavs']), "$n");
                self::assertMatchesRegularExpression('~\A<form method="POST" action="forest\.php\?op=leave&amp;c=7" class="rz-navpress rz-wayout-press"><input type="hidden" name="csrf_token" value="[a-f0-9]{64}">'
                    . '<input type="hidden" name="action_token" value="' . $token . '"><button type="submit" class="rz-wayout"[^>]*>(.*?)</button></form>\s*\z~s', $this->timeless($page['wayout']), "$n");
                self::assertStringNotContainsString('href', $page['wayout']);
                self::assertStringContainsString('aria-label="The Forest"', $page['wayout']);
                // The same picture and words as the link's.
                $inside = static fn (string $html): string => (string)preg_replace('~\A.*?<svg~s', '<svg', (string)preg_replace('~</(?:a|button)>(?:</form>)?\s*\z~', '', $html));
                self::assertSame($inside($was['wayout']), $inside($page['wayout']), "$n");
                self::assertSame($alone, str_contains($page['wayout'], 'data-rz-key="'), "$n key");
                self::assertStringContainsString('data-rz-once', $page['wayout']);
            }
        }
    }

    /** The village's lines lose their colors by a list of the codes appoencode() makes a color of: the same ones. */
    public function testTheVillageKnowsEveryColorCode(): void
    {
        $output = (string)file_get_contents(self::ROOT . '/lib/output.php');
        self::assertSame(1, preg_match('/static \$colors = array\((.*?)\n\s*\);/s', $output, $colors));
        self::assertGreaterThan(40, preg_match_all('/"(\\\\?.)" => "col[A-Za-z]+"/', $colors[1], $codes));
        $map = (string)file_get_contents(self::ROOT . '/lib/village_map.php');
        self::assertSame(1, preg_match("/const RESURRECTION_COLOR_CODES = '([^']+)';/", $map, $known));
        $expected = array_map(static fn (string $code): string => substr($code, -1), $codes[1]);
        $found = str_split($known[1]);
        sort($expected); sort($found);
        self::assertSame($expected, $found);
    }

    public function testAPageWithNoNavHasNoNavColumn(): void
    {
        $navs = $this->render([['Forest', 'forest.php']]);
        // The nav column's id is the phone tab bar's Go target (Phase 5 task 8).
        self::assertSame(['<nav class="rz-nav" id="rz-nav" aria-label="Navigation"><div class="rz-card rz-nav-panel">' . "\n", "</div></nav>\n"], $navs['column']);
        // Only hidden navs (a forest fight's are its forms and allowed links): no column, no empty card.
        self::assertSame(['', ''], $this->render([['', 'forest.php?op=fight']])['column']);
        self::assertSame(['', ''], $this->render([])['column']);
        // Something in the {navad} slot shows the column.
        self::assertSame($navs['column'], $this->render([], false, '<div>ad</div>')['column']);
    }

    /** Maintenance task 88: a visitor's navs are the same rows with the same keys, and no address has the counter. */
    public function testAVisitorsNavsAreTheSameWithNoCounterInAnyAddress(): void
    {
        $player = $this->render();
        $visitor = $this->render(null, false, '', ['visitor' => true]);
        $counter = '/(?:\?|&amp;|&|\\\\u0026)c=7-\d{6}/';
        $bare = static function (mixed $value) use (&$bare, $counter): mixed {
            if (is_string($value)) return preg_replace($counter, '', $value);
            if (!is_array($value)) return $value;
            $out = [];
            foreach ($value as $key => $one) $out[$key] = $bare($one);
            return $out;
        };
        self::assertStringContainsString('href="village.php"', $visitor['html']);
        self::assertStringContainsString('href="inn.php?op=bartender"', $visitor['html']);
        self::assertDoesNotMatchRegularExpression('/[?&;]c=/', (string)json_encode($visitor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::assertMatchesRegularExpression($counter, $player['html']);
        foreach (['html', 'accesskeys', 'keys', 'script', 'column'] as $part) self::assertSame($bare($player[$part]), $visitor[$part], $part);
        self::assertSame(array_values(array_unique($bare($player['allowednavs']))), $visitor['allowednavs']);
        // appendcount(), whose links a page prints itself.
        foreach ([[true, 'motd.php?refresh=1&c=7-T', 'list.php?c=7-T'], [false, 'motd.php?refresh=1', 'list.php']] as [$loggedin, $refresh, $list]) {
            $code = 'function modulehook($n, $a = []) { return $a; } $session = ["loggedin" => ' . var_export($loggedin, true) . ', "counter" => 7]; require "lib/output.php";'
                . ' echo json_encode([appendcount("motd.php?refresh=1"), appendcount("list.php")], JSON_UNESCAPED_SLASHES);';
            exec('cd ' . escapeshellarg((string)realpath(self::ROOT)) . ' && ' . escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg($code) . ' 2>&1', $out, $status);
            self::assertSame(0, $status, implode("\n", $out));
            self::assertSame([$refresh, $list], preg_replace('/-\d{6}\z/', '-T', json_decode((string)array_pop($out), true)));
            $out = [];
        }
    }

    /**
     * Renders navs through tests/fixtures/nav-render.php from the tree's root.
     *
     * @param list<list<mixed>>|null $navs
     * @return array{html: string, accesskeys: list<string>, keys: list<list<string>>|null, script: string|null, column: list<string>|null, allowednavs: list<string>, output: string}
     */
    private function render(?array $navs = null, bool $translator = false, string $navad = '', array $more = []): array
    {
        $input = json_encode($more + ['translator' => $translator, 'translations' => self::TRANSLATIONS,
            'navs' => $navs ?? self::NAVS, 'navad' => $navad], JSON_THROW_ON_ERROR);
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/nav-render.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        self::assertSame('', $err);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out);
        // Nothing the nav code printed into the page (a template warning would be).
        self::assertSame('', $page['output']);
        return $page;
    }

    /** A render's value with the time taken out of every address in it, as items() takes it out of a link. */
    private function timeless(mixed $value): mixed
    {
        if (is_string($value)) return preg_replace('/(c=\d+)-\d{6}/', '$1', $value);
        if (!is_array($value)) return $value;
        $out = [];
        foreach ($value as $key => $one) $out[$this->timeless($key)] = $this->timeless($one);
        return $out;
    }

    /**
     * The nav links: their URL (link: the time in it dropped; href: as followed), accesskey, aria-keyshortcuts, badge,
     * label and content.
     *
     * @return list<array{link: string, href: string, accesskey: string|null, shortcut: string|null, badge: string, label: string, content: string}>
     */
    private function items(string $html): array
    {
        preg_match_all('#<a href="([^"]*)"([^>]*)>(.*?)</a>#s', $html, $links, PREG_SET_ORDER);
        $items = [];
        foreach ($links as [, $href, $attributes, $content]) {
            if (str_starts_with($href, 'translatortool.php')) { continue; }
            $href = html_entity_decode($href, ENT_QUOTES);
            preg_match('/accesskey="([^"]*)"/', $attributes, $key);
            preg_match('/aria-keyshortcuts="([^"]*)"/', $attributes, $shortcut);
            preg_match('#\A<span class="rz-key" aria-hidden="true">(.*?)</span><span class="rz-navlabel">(.*)</span>\z#s', $content, $parts);
            $items[] = ['link' => (string)preg_replace('/-\d{6}\z/', '', $href), 'href' => $href,
                'accesskey' => isset($key[1]) ? html_entity_decode($key[1], ENT_QUOTES) : null,
                'shortcut' => isset($shortcut[1]) ? html_entity_decode($shortcut[1], ENT_QUOTES) : null,
                'badge' => $parts[1] ?? '', 'label' => $parts[2] ?? '', 'content' => $content];
        }
        return $items;
    }
}
