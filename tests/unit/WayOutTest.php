<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Resurrection\Ui\WayOut;
require_once __DIR__ . '/../../src/Ui/WayOut.php';

/**
 * The way out of a page (Maintenance task 47, docs/history/maintenance/MAINT47-20261223.md): which of a page's own navs
 * stands beside its title, what it says, and what is left in the menu. The navs are built by the game's own code, in a
 * process of its own (tests/fixtures/nav-render.php), as a signed-in player's page builds them.
 */
final class WayOutTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /**
     * The pages of the game, by the navs they add (their texts and links as the code has them): the way out's label, its
     * link and its whole text, or null for none.
     *
     * @return array<string, array{0: list<list<mixed>>, 1: array{0: string, 1: string, 2: string}|null}>
     */
    public static function pages(): array
    {
        $village = [['V?Return to %s', 'Degolburg'], 'village.php'];
        return [
            'the inn' => [[['Things to do'], ['Converse with patrons', 'inn.php?op=converse'], ['B?Talk to Cedrik the Barkeep', 'inn.php?op=bartender'], ['Other'], $village],
                ['Degolburg', 'village.php', 'Return to Degolburg']],
            'the weapon shop: only the way out' => [[$village], ['Degolburg', 'village.php', 'Return to Degolburg']],
            'a page in the inn' => [[['I?Return to the Inn', 'inn.php'], ['Other'], $village], ['The Inn', 'inn.php', 'Return to the Inn']],
            'a mercenary hired' => [[$village, ['Return to the camp', 'mercenarycamp.php?skip=1']], ['The camp', 'mercenarycamp.php?skip=1', 'Return to the camp']],
            'the graveyard' => [[['S?Return to the Shades', 'shades.php'], ['Places'], ['M?Enter the Mausoleum', 'graveyard.php?op=enter']], ['The Shades', 'shades.php', 'Return to the Shades']],
            'the mausoleum' => [[['G?Return to the Graveyard', 'graveyard.php'], ['Places'], ['S?Land of the Shades', 'shades.php'], ['G?Return to the Graveyard', 'graveyard.php']],
                ['The Graveyard', 'graveyard.php', 'Return to the Graveyard']],
            'haunting' => [[['S?Return to the Shades', 'shades.php'], ['M?Return to the Mausoleum', 'graveyard.php?op=enter']], ['The Mausoleum', 'graveyard.php?op=enter', 'Return to the Mausoleum']],
            // Its potions are buttons in the page since maintenance task 54: under "Potions" is what a module adds.
            'the healer with something to heal' => [[['Potions'], ['A Strange Brew', 'runmodule.php?module=brew'], ['`bReturn`b'], ['F?Back to the Forest', 'forest.php'], $village],
                ['The Forest', 'forest.php', 'Back to the Forest']],
            'the healer from elsewhere' => [[['R?Return whence you came', 'village.php']], ['Back', 'village.php', 'Return whence you came']],
            "Thornquill's Gallery: a module's link, by the player's location" => [[['The easel', 'runmodule.php?module=gallery&op=easel'], [['V?Return to %s', 'Degolburg'], 'runmodule.php?module=gallery&op=leave']],
                ['Degolburg', 'runmodule.php?module=gallery&op=leave', 'Return to Degolburg']],
            'a bio from the warrior list' => [[['Return to the warrior list', 'list.php']], ['The warrior list', 'list.php', 'Return to the warrior list']],
            'a bio from anywhere else' => [[['Return whence you came', 'clan.php?op=membership']], ['Back', 'clan.php?op=membership', 'Return whence you came']],
            'the village' => [[['City Gates'], ['F?Forest', 'forest.php'], ['Other'], ['P?Preferences', 'prefs.php']], null],
            'a forest fight' => [[], null],
            'a new day' => [[['Continue', 'news.php']], null],
            // Nearness and order.
            'the village added last still gives way to a nearer place' => [[['Return to the Lobby', 'clan.php'], $village], ['The Lobby', 'clan.php', 'Return to the Lobby']],
            'of two equally near, the one added last' => [[['Return to the Lobby', 'clan.php'], ['Return to the camp', 'mercenarycamp.php']], ['The camp', 'mercenarycamp.php', 'Return to the camp']],
            'of the village and the Shades, the one added last' => [[$village, ['S?Return to the Shades', 'shades.php']], ['The Shades', 'shades.php', 'Return to the Shades']],
            'the village with a query' => [[['Return to the Lobby', 'clan.php'], ['Return to the village', 'village.php?op=x']], ['The Lobby', 'clan.php', 'Return to the Lobby']],
            // The text, not a part of it: a nav that only mentions a return, and a color code before it.
            'a nav that does not start so' => [[['Never Return to Degolburg', 'forest.php'], ['Return', 'list.php'], ['Returning', 'hof.php'], ['Return to ', 'news.php']], null],
            'a color code' => [[['`^Return to the camp`0', 'mercenarycamp.php']], ['The camp', 'mercenarycamp.php', 'Return to the camp']],
            'a popup is no way out' => [[['Return to the F.A.Q.', 'petition.php?op=faq', false, true]], null],
            'a heading is no way out' => [[['Return to the start'], ['Forest', 'forest.php']], null],
        ];
    }

    /**
     * @param list<list<mixed>> $navs
     * @param array{0: string, 1: string, 2: string}|null $expected
     */
    #[DataProvider('pages')]
    public function testThePagesGiveTheirWayOut(array $navs, ?array $expected): void
    {
        $page = $this->render(['navs' => $navs, 'location' => 'Degolburg']);
        self::assertSame($expected, $this->wayout($page));
        // One nav allowed for each link the page added, as without the way out: the same ones, no other.
        $before = $this->render(['navs' => $navs, 'location' => 'Degolburg', 'leave' => false]);
        self::assertSame($this->places($before['allowednavs']), $this->places($page['allowednavs']));
        self::assertSame(count($before['allowednavs']), count($page['allowednavs']));
        // And the same keys, link by link.
        self::assertSame($this->keys($before['html']), $this->keys($page['html'] !== '' ? $page['html'] : (string)$page['wayout']));
    }

    public function testInTheMenuEveryWayOutComesLastUnderLeave(): void
    {
        $page = $this->render(['location' => 'Degolburg', 'navs' => [['Return to the Lobby', 'clan.php'], ['Things to do'], ['Drink', 'inn.php?op=drink'], ['V?Return to Degolburg', 'village.php'], ['Other'],
            ['Return to the camp', 'mercenarycamp.php'], ['Places'], ['News', 'news.php']]]);
        // "Other" had only a way out: the heading goes. The three ways out keep the page's order.
        self::assertSame(['Things to do', 'Drink', 'Places', 'News', 'Leave', 'Return to the Lobby', 'Return to Degolburg', 'Return to the camp'], $this->rows($page['html']));
        // The chosen one's row alone is marked, for the widths that show it beside the title; the heading stays, for the others.
        self::assertSame(1, substr_count($page['html'], 'class="rz-navout"'));
        self::assertSame(['Return to the camp'], $this->rows($this->marked($page['html'])));
        self::assertSame(['The camp', 'mercenarycamp.php', 'Return to the camp'], $this->wayout($page));
        // Its key stays with the row, so the page has it once.
        self::assertStringNotContainsString('accesskey', (string)$page['wayout']);
    }

    public function testTheHeadingGoesWithTheRowWhenNothingElseIsUnderIt(): void
    {
        $page = $this->render(['location' => 'Degolburg', 'navs' => self::pages()['the inn'][0]]);
        self::assertSame(['Things to do', 'Converse with patrons', 'Talk to Cedrik the Barkeep', 'Leave', 'Return to Degolburg'], $this->rows($page['html']));
        self::assertSame(['Leave', 'Return to Degolburg'], $this->rows($this->marked($page['html'])));
    }

    public function testAPageWithOnlyItsWayOutHasNoMenuAndKeepsTheKey(): void
    {
        $page = $this->render(['location' => 'Degolburg', 'navs' => [['Other'], [['V?Return to %s', 'Degolburg'], 'village.php']]]);
        self::assertSame('', $page['html']);
        self::assertSame(['', ''], $page['column']);
        self::assertStringContainsString(' accesskey="V" aria-keyshortcuts="V"', (string)$page['wayout']);
        self::assertSame(['village.php'], $this->places($page['allowednavs']));
        self::assertStringContainsString('"V","go","village.php', (string)$page['script'], 'the key script knows it');
        // With a module's block in the menu there is a menu, and the row is in it.
        $ad = $this->render(['location' => 'Degolburg', 'navs' => [[['V?Return to %s', 'Degolburg'], 'village.php']], 'navad' => '<p>Ad</p>']);
        self::assertSame(['Leave', 'Return to Degolburg'], $this->rows($ad['html']));
        self::assertStringNotContainsString('accesskey', (string)$ad['wayout']);
        // Two ways out are a menu.
        $two = $this->render(['location' => 'Degolburg', 'navs' => [['Return to the Lobby', 'clan.php'], ['V?Return to Degolburg', 'village.php']]]);
        self::assertSame(['Leave', 'Return to the Lobby', 'Return to Degolburg'], $this->rows($two['html']));
        self::assertSame('The Lobby', $this->wayout($two)[0] ?? null);
    }

    public function testABlockedNavIsNoWayOut(): void
    {
        $navs = [['Forest', 'forest.php'], ['V?Return to Degolburg', 'village.php'], ['Return to the camp', 'mercenarycamp.php']];
        $page = $this->render(['location' => 'Degolburg', 'navs' => $navs, 'block' => ['mercenarycamp.php']]);
        self::assertSame(['Degolburg', 'village.php', 'Return to Degolburg'], $this->wayout($page));
        self::assertSame(['Forest', 'Leave', 'Return to Degolburg'], $this->rows($page['html']));
        self::assertSame(['forest.php', 'village.php'], $this->places($page['allowednavs']));
        $none = $this->render(['location' => 'Degolburg', 'navs' => $navs, 'block' => ['mercenarycamp.php', 'village.php']]);
        self::assertNull($this->wayout($none));
        self::assertSame(['Forest'], $this->rows($none['html']));
    }

    public function testATranslatedTextShowsWhole(): void
    {
        $page = $this->render(['location' => 'Degolburg', 'navs' => [['Forest', 'forest.php'], ['I?Return to the Inn', 'inn.php'], ['Return whence you came', 'list.php']],
            'translations' => ['I?Return to the Inn' => 'G?Zurück zum Gasthaus', 'Return whence you came' => 'Zurück', 'Leave' => 'Verlassen']]);
        // Picked by its English text; shown and named in the player's words, uncut.
        self::assertSame(['Zurück', 'list.php', 'Zurück'], $this->wayout($page));
        self::assertSame(['Forest', 'Verlassen', 'Zurück zum Gasthaus', 'Zurück'], $this->rows($page['html']));
        $inn = $this->render(['navs' => [['I?Return to the Inn', 'inn.php']], 'translations' => ['I?Return to the Inn' => 'G?Zurück zum Gasthaus']]);
        self::assertSame(['Zurück zum Gasthaus', 'inn.php', 'Zurück zum Gasthaus'], $this->wayout($inn));
    }

    public function testAPageCanNameItsOwnWayOut(): void
    {
        $navs = [['Forest', 'forest.php'], ['The hall', 'clan.php'], ['V?Return to Degolburg', 'village.php']];
        // A link the page has a nav to: that nav, once, now under Leave.
        $page = $this->render(['location' => 'Degolburg', 'navs' => $navs, 'wayout' => ['clan.php', 'Clan hall']]);
        self::assertSame(['Clan hall', 'clan.php', 'The hall'], $this->wayout($page));
        self::assertSame(['Forest', 'Leave', 'The hall', 'Return to Degolburg'], $this->rows($page['html']));
        self::assertSame(['forest.php', 'clan.php', 'village.php'], $this->places($page['allowednavs']));
        // A link it has no nav to: one nav is added, and allowed, once.
        $added = $this->render(['location' => 'Degolburg', 'navs' => $navs, 'wayout' => ['runmodule.php?module=x', ['The %s', 'Observatory']]]);
        self::assertSame(['The Observatory', 'runmodule.php?module=x', 'The Observatory'], $this->wayout($added));
        self::assertSame(['Forest', 'The hall', 'Leave', 'Return to Degolburg', 'The Observatory'], $this->rows($added['html']));
        self::assertSame(['forest.php', 'clan.php', 'village.php', 'runmodule.php?module=x'], $this->places($added['allowednavs']));
        // Its label is translated once.
        $german = $this->render(['navs' => $navs, 'wayout' => ['list.php', 'The list'], 'translations' => ['The list' => 'Die Liste', 'Die Liste' => 'twice']]);
        self::assertSame(['Die Liste', 'list.php', 'Die Liste'], $this->wayout($german));
        // A blocked link is not shown: the usual rules pick.
        $blocked = $this->render(['location' => 'Degolburg', 'navs' => $navs, 'block' => ['clan.php'], 'wayout' => ['clan.php', 'Clan hall']]);
        self::assertSame(['Degolburg', 'village.php', 'Return to Degolburg'], $this->wayout($blocked));
        // On its own it is the page's only link: no menu.
        $alone = $this->render(['navs' => [], 'wayout' => ['list.php', 'The list']]);
        self::assertSame('', $alone['html']);
        self::assertSame(['The list', 'list.php', 'The list'], $this->wayout($alone));
    }

    public function testTheControlIsPlainEscapedMarkup(): void
    {
        $page = $this->render(['navs' => [['`%Return to "Tom & Jerry\'s" <b>bar</b>`0', 'inn.php?a=1&b=2']]]);
        self::assertMatchesRegularExpression('#\A<a class="rz-wayout" href="inn\.php\?a=1&amp;b=2&amp;c=[^"]+" accesskey="[^"]+" aria-keyshortcuts="[^"]+"  aria-label="Return to &quot;Tom &amp; Jerry&\#0?39;s&quot; [^"<>]*">'
            . '<svg class="rz-wayout-icon" width="22" height="22" [^>]*aria-hidden="true" focusable="false"><path d="[^"]+"/></svg><span class="rz-wayout-label">&quot;Tom &amp; Jerry&\#0?39;s&quot; [^<]*</span></a>\n\z#', (string)$page['wayout']);
    }

    public function testTheLabels(): void
    {
        self::assertSame(['The warrior list', 'The Forest', 'Your bio', 'Élan', 'Back'], array_map(WayOut::label(...),
            ['Return to the warrior list', 'Back to the Forest', 'Return to your bio', 'Return to élan', 'Return whence you came']));
        // The village by the player's own location, whatever the link; not another place's name, nor an empty one.
        self::assertTrue(WayOut::far('runmodule.php?module=x', 'Return to Romar', 'Romar'));
        self::assertFalse(WayOut::far('runmodule.php?module=x', 'Return to Romar', 'Degolburg'));
        self::assertFalse(WayOut::far('inn.php', 'Return whence you came', ''));
        self::assertTrue(WayOut::far('village.php?c=1-2', 'Return whence you came', ''));
        self::assertNull(WayOut::pick([], 'Degolburg'));
    }

    /**
     * The way out beside the title: its label, its link (without the counter) and its accessible name.
     *
     * @param array<string, mixed> $page
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function wayout(array $page): ?array
    {
        if ($page['wayout'] === '') { return null; }
        self::assertSame(1, preg_match('#\A<a class="rz-wayout" href="([^"]*)"[^>]* aria-label="([^"]*)">.*<span class="rz-wayout-label">([^<]*)</span></a>\n\z#s', (string)$page['wayout'], $m), (string)$page['wayout']);
        $decode = static fn (string $text): string => html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        return [$decode($m[3]), $this->places([$decode($m[1])])[0], $decode($m[2])];
    }

    /** @param list<string> $links @return list<string> the links without the counter the game adds, each once */
    private function places(array $links): array
    {
        return array_values(array_unique(array_map(static fn (string $link): string => (string)preg_replace('/[?&]c=[0-9]+-[0-9]+/', '', $link), $links)));
    }

    /** @return list<string> the menu's headings and rows as they read, in order */
    private function rows(string $html): array
    {
        preg_match_all('#<h2 class="rz-navhead">(.*?)</h2>|<span class="rz-navlabel">(.*?)</span></a>#s', $html, $found, PREG_SET_ORDER);
        return array_map(static fn (array $row): string => trim(html_entity_decode(strip_tags($row[2] ?? $row[1]), ENT_QUOTES, 'UTF-8')), $found);
    }

    /** What the menu holds only for the widths without the way out beside the title. */
    private function marked(string $html): string
    {
        self::assertSame(1, preg_match('#<div class="rz-navout">(.*?)</div>#s', $html, $m));
        return $m[1];
    }

    /** @return array<string, string> each link and its key, sorted: the rows may move, the keys may not */
    private function keys(string $html): array
    {
        preg_match_all('#<a (?:class="rz-wayout" )?href="([^"]*)"([^>]*)>#', $html, $links, PREG_SET_ORDER);
        $keys = [];
        foreach ($links as $n => [, $href, $attributes]) {
            $keys[$this->places([html_entity_decode($href, ENT_QUOTES, 'UTF-8')])[0] . '#' . count(array_filter(array_slice($links, 0, $n), static fn (array $l): bool => $l[1] === $href))] = preg_match('/ accesskey="([^"]*)"/', $attributes, $m) ? $m[1] : '';
        }
        ksort($keys);
        return $keys;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function render(array $input): array
    {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', 'tests/fixtures/nav-render.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, (string)realpath(self::ROOT));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($input + ['leave' => true], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame([0, ''], [proc_close($process), $err], $err . $out);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out);
        self::assertSame('', $page['output']);
        return $page;
    }
}
