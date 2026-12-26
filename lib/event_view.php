<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/event_security.php';
require_once __DIR__ . '/graveyard_view.php';
require_once __DIR__ . '/../src/Ui/WayOut.php';
/**
 * The bundled events' pages (Maintenance task 64, approved by Jim on 2026-12-22 and 2026-12-26; docs/UI-DESIGN-SPEC.md, "An
 * event's page" and "How an event ends"): the fairy, Foilwench, the stream, the mine, Crazy Audrey, gold and a gem. A module
 * tells its story with resurrection_event_asks() and its end with resurrection_event_ends(); lib/event_security.php decides
 * and pays, and this draws. The outhouses, Audrey in the village and Seth's song share its parts. The game's lines stand in
 * the text color, a name in its own. The markup is this file's, not the template's, so that a host's own copy of an older
 * template has it too.
 */

/** The titles of the events that have a page of their own, each translated in its module's namespace. */
const RESURRECTION_EVENT_TITLES = [
    'fairy' => 'A Fairy', 'foilwench' => "Foilwench's Hut", 'glowingstream' => 'A Glowing Stream', 'goldmine' => 'An Old Mine', 'crazyaudrey' => 'Crazy Audrey',
];

/** What an event can change of the player, in the order it is shown: the account's column, its icon, and its word for one and for more. */
const RESURRECTION_EVENT_NUMBERS = [
    'gold' => ['gold', 'gold', 'gold'], 'gems' => ['gems', 'gem', 'gems'], 'turns' => ['turns', 'forest fight', 'forest fights'],
    'hitpoints' => ['hitpoints', 'hit point', 'hit points'], 'maxhitpoints' => ['hitpoints', 'most hit points', 'most hit points'],
    'charm' => ['spirits', 'charm', 'charm'], 'experience' => ['experience', 'experience', 'experience'],
];

/**
 * page_header() for a page on which an event may stand: the title of the event that waits, or that a developer's trigger
 * starts in this request, when it has a page of its own, the Dark Horse Tavern's among them (resurrection_darkhorse_header());
 * else $title, a host's event's too.
 */
function resurrection_event_header(string $title, ?string $event = null): void {
    global $session;
    if ($event === null) {
        $event = (string)$session['user']['specialinc'];
        $trigger = httpget('eventhandler');
        if (is_string($trigger) && $trigger !== '' && ($session['user']['superuser'] & SU_DEVELOPER)) $event = str_replace('-', ':', $trigger);
    }
    $module = str_starts_with($event, 'module:') ? explode(':', $event)[1] : '';
    // The Dark Horse Tavern's pages have titles of their own (maintenance task 65).
    if ($module === 'darkhorse' && is_module_active('darkhorse')) {
        require_once __DIR__ . '/darkhorse_view.php';
        resurrection_darkhorse_header($title);
        return;
    }
    if (!isset(RESURRECTION_EVENT_TITLES[$module])) {
        page_header($title);
        return;
    }
    tlschema('module-' . $module);
    page_header(RESURRECTION_EVENT_TITLES[$module]);
    tlschema();
}

// ---------------------------------------------------------------------------------------------------------------------
// Words.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The game's lines as paragraphs of HTML: an empty line of 1.1.2's (`n`n) ends one, a single line's end is a space, or stays
 * where $verse says the lines are verses. A line is resurrection_dead_line()'s, or ['html' => ...], what a hook printed, which
 * is a paragraph of its own.
 *
 * @param list<string|array{html: string}> $lines
 * @return list<string>
 */
function resurrection_event_paragraphs(array $lines, bool $verse = false): array {
    $html = $said = [];
    $told = static function () use (&$said, &$html, $verse): void {
        foreach (preg_split('/(?:`n[ \t\r\n]*){2,}/', implode("\n", $said)) ?: [] as $paragraph) {
            if (!$verse) $paragraph = (string)preg_replace('/\s*`n\s*/', ' ', $paragraph);
            $paragraph = resurrection_shop_trim($paragraph);
            if ($paragraph !== '') $html[] = resurrection_appoencode_closed($paragraph);
        }
        $said = [];
    };
    foreach ($lines as $line) {
        if (is_string($line)) { $said[] = $line; continue; }
        $told();
        if ($line['html'] !== '') $html[] = $line['html'];
    }
    $told();
    return $html;
}

/**
 * A page's story in paragraphs, after what the translator adds; nothing with no words.
 *
 * @param list<string|array{html: string}> $lines resurrection_event_paragraphs()'s
 */
function resurrection_event_story(array $lines, bool $verse = false, string $class = 'rz-tale rz-cavetale'): string {
    $buttons = (string)tlbutton_clear();
    $paragraphs = resurrection_event_paragraphs($lines, $verse);
    return $paragraphs === [] ? '' : '<div class="' . $class . '">' . $buttons . '<p>' . implode('</p><p>', $paragraphs) . '</p></div>';
}

/** What was printed before the event was met (a player who sobers up, a forestsearch hook's words), in its own colors. */
function resurrection_event_heard(string $heard): string {
    return $heard === '' ? '' : '<div class="rz-shop-module rz-event-heard">' . $heard . '</div>';
}

/** What the page printed since $printed, taken back out of it, without the empty lines around it; a color it left open ends with it. */
function resurrection_event_since(string $printed): string {
    global $output, $nestedtags;
    output_notl('`0');
    if (!str_starts_with((string)$output, $printed)) return '';
    $heard = substr((string)$output, strlen($printed));
    foreach (['b', 'i'] as $tag) {
        if (empty($nestedtags[$tag])) continue;
        $heard .= "</$tag>";
        $nestedtags[$tag] = false;
    }
    $output = $printed;
    // An empty line at the end may stand inside the color it was printed in.
    return (string)preg_replace('/\A(?:\s|<br\s*\/?>)+|(?:\s|<br\s*\/?>)+(?=(?:<\/(?:span|b|i)>|\s)*\z)/i', '', $heard);
}

/** When the next day begins, after an event's own line about tomorrow: the words of a loss in the forest. */
function resurrection_event_tomorrow(): string {
    tlschema('forest');
    $said = resurrection_dead_line("That's in %sh %sm.", resurrection_newday_left());
    tlschema();
    return $said;
}

// ---------------------------------------------------------------------------------------------------------------------
// The numbers, read from the account.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The player's numbers now.
 * @return array<string, int>
 */
function resurrection_event_account(): array {
    global $session;
    $now = [];
    foreach (array_keys(RESURRECTION_EVENT_NUMBERS) as $column) $now[$column] = (int)round((float)$session['user'][$column]);
    return $now;
}

/** A change with its sign, as the answer's numbers show it. */
function resurrection_event_signed(int $change): string {
    return ($change < 0 ? "\u{2212}" : '+') . number_format(abs($change));
}

/**
 * What changed, as the answer's numbers (resurrection_gains_html()): the difference in the account, and nothing for what
 * stayed as it was.
 *
 * @param array<string, int> $before resurrection_event_account()'s
 * @param array<string, int> $after
 * @return list<array{0: string, 1: string, 2: string}>
 */
function resurrection_event_gains(array $before, array $after): array {
    $gains = [];
    tlschema('events');
    foreach (RESURRECTION_EVENT_NUMBERS as $column => [$icon, $one, $more]) {
        $change = $after[$column] - $before[$column];
        if ($change !== 0) $gains[] = [$icon, resurrection_event_signed($change), translate_inline(abs($change) === 1 ? $one : $more)];
    }
    tlschema();
    return $gains;
}

/**
 * The answer: a headline, already translated, the game's lines whole, and what changed.
 *
 * @param list<string|array{html: string}> $lines resurrection_event_paragraphs()'s
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_event_answer(string $headline, array $lines, array $gains, bool $lost = false): void {
    rawoutput((string)tlbutton_clear() . resurrection_answer_html([[$headline, resurrection_event_paragraphs($lines)]], $gains, $lost));
    resurrection_answer_opens();
}

// ---------------------------------------------------------------------------------------------------------------------
// What a module says of its event.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * This request's event begins: its place's base link and, for a page with choices, what their token is bound to.
 *
 * @param (callable(): string)|null $context
 */
function resurrection_event_begin(string $link, ?callable $context = null): void {
    $GLOBALS['resurrection_event'] = ['link' => $link, 'context' => $context, 'end' => null, 'before' => [], 'after' => []];
}

/**
 * This request's event; one that no dispatch began stands in the forest, and its buttons, bound to nothing, are refused.
 * @return array{link: string, context: callable(): string}
 */
function resurrection_event_now(): array {
    $event = $GLOBALS['resurrection_event'] ?? null;
    return ['link' => $event['link'] ?? 'forest.php?', 'context' => $event['context'] ?? static fn (): string => ''];
}

/** Run what changes the player, between two readings of the account. */
function resurrection_event_counted(callable $run): void {
    $GLOBALS['resurrection_event']['before'] = resurrection_event_account();
    $run();
    $GLOBALS['resurrection_event']['after'] = resurrection_event_account();
}

/**
 * What this request's event, visit or song changed, as the answer's numbers (resurrection_event_counted()'s two readings).
 * @return list<array{0: string, 1: string, 2: string}>
 */
function resurrection_event_changed(): array {
    return resurrection_event_gains($GLOBALS['resurrection_event']['before'], $GLOBALS['resurrection_event']['after']);
}

/**
 * An event's page: its story whole, then its choices, each one press, the first in gold. A choice is its operation, its
 * words in English, a second line under them, already translated, or '', and its key.
 *
 * @param list<string|array{html: string}> $lines resurrection_event_paragraphs()'s
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $choices
 */
function resurrection_event_asks(array $lines, array $choices, bool $verse = false): void {
    $event = resurrection_event_now();
    output_notl('`0');
    rawoutput(resurrection_event_story($lines, $verse));
    $ways = [];
    foreach ($choices as [$op, $label, $note, $key]) $ways[] = ['url' => $event['link'] . 'op=' . rawurlencode($op), 'label' => $label, 'note' => $note, 'key' => $key];
    rawoutput(resurrection_event_bar($ways, 'forest-event', $event['context']));
}

/** Gold or a gem that waits: the one button, under "Something Special!", which finds it. */
function resurrection_event_look(): void {
    $event = resurrection_event_now();
    tlschema('events');
    rawoutput(resurrection_event_bar([['url' => $event['link'] . 'op=', 'label' => 'Look Closer', 'note' => '', 'key' => 'L']], 'forest-event', $event['context']));
    tlschema();
}

/** Whether this request's event has said how it ended. */
function resurrection_event_told(): bool {
    return ($GLOBALS['resurrection_event']['end'] ?? null) !== null;
}

/**
 * How an event ended, said inside its transaction and shown after it (resurrection_event_over()):
 *
 * - headline: plain text, already translated; '' for words with no answer, which stand as the page's story.
 * - lines: the event's own words for the answer, resurrection_event_paragraphs()'s.
 * - lost: whether it is the red answer.
 * - tale: the lines that led there, where they are long; they stand under what to do next.
 * - over: HTML over the answer (Audrey's baskets).
 *
 * @param list<string|array{html: string}> $lines
 * @param list<string|array{html: string}> $tale
 */
function resurrection_event_ends(string $headline, array $lines, bool $lost = false, array $tale = [], string $over = ''): void {
    $GLOBALS['resurrection_event']['end'] = ['headline' => $headline, 'lines' => $lines, 'lost' => $lost, 'tale' => $tale, 'over' => $over];
}

// ---------------------------------------------------------------------------------------------------------------------
// The two ways.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Two buttons side by side, or one across, each one press: on a phone they stand where Fight and Run do (.rz-cavebar). Each
 * is a POST with the page's one token for $scope, made last and bound to what $context gives then, so that a press on either
 * spends it and the first press works whatever else the page changed; or a link, where `go` says that it changes nothing.
 * The addresses are allowed here and now: handle_event() asks whether the page has a way on before the buttons are made.
 *
 * @param list<array{url: string, label: string, note: string, key: string, go?: bool, fields?: string}> $ways `label` in
 *        English, `note` already translated, `fields` HTML that goes with the form
 * @param callable(): string $context
 */
function resurrection_event_bar(array $ways, string $scope, callable $context): string {
    foreach ($ways as $place => $way) {
        $ways[$place]['label'] = (string)translate_inline($way['label']);
        addnav('', $way['url']);
    }
    return resurrection_made_last(static function () use ($ways): void {
        global $accesskeys, $quickkeys;
        foreach ($ways as $way) {
            if (is_blocked($way['url'])) continue;
            addnav('', $way['url']);
            if (empty($way['go'])) resurrection_hold_key($way['key']);
            elseif (empty($accesskeys[strtolower($way['key'])])) {
                $accesskeys[strtolower($way['key'])] = 1;
                $quickkeys[$way['key']] = ['go', $way['url']];
            }
        }
    }, static function () use ($ways, $scope, $context): string {
        global $session, $quickkeys;
        $html = '';
        foreach ($ways as $place => $way) {
            if (is_blocked($way['url']) || empty($session['allowednavs'][$way['url']])) continue;
            $url = htmlspecialchars($way['url'], ENT_QUOTES, 'UTF-8');
            $class = resurrection_button_class($place === 0);
            $words = $way['note'] === '' ? resurrection_plain_text($way['label']) : resurrection_next_words($way['label'], $way['note']);
            if (!empty($way['go'])) {
                $mine = ($quickkeys[$way['key']] ?? null) === ['go', $way['url']];
                $html .= '<a class="' . $class . '" href="' . $url . '"' . ($mine ? ' accesskey="' . $way['key'] . '" aria-keyshortcuts="' . $way['key'] . '"' : '') . '>'
                    . ($mine ? resurrection_template_part('nextkey', ['key' => $way['key']]) : '') . $words . '</a>';
                continue;
            }
            try { $bound = (string)$context(); }
            // The rest of the page stands without it.
            catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); continue; }
            $label = $way['note'] === '' ? '' : ' aria-label="' . htmlspecialchars(resurrection_dead_label($way['label'], $way['note']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            $html .= '<form method="POST" action="' . $url . '">' . resurrection_action_fields($scope, $bound) . ($way['fields'] ?? '')
                . '<button class="' . $class . '"' . resurrection_button_key($way['key']) . resurrection_button_once() . $label . '>' . $words . '</button></form>';
        }
        return $html === '' ? '' : '<div class="rz-fightbar rz-cavebar">' . $html . '</div>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The end.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Where a refused press of a visit's leads back to, [label, address] for resurrection_dead_consume(): where it was made, or the
 * Shades for the dead.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_event_back(string $label, string $address): array {
    global $session;
    return empty($session['user']['alive']) ? ['Return to the Shades', 'shades.php'] : [$label, $address];
}

/** The mark the stylesheet knows an ended event's page by: its picture is the strip a fight's page has. */
const RESURRECTION_EVENT_OVER = '<span class="rz-event-over" hidden></span>';

/**
 * How the event ended, on the page, once it is saved: what stands over the answer, then the answer with what changed. A
 * player who died has a lost fight's two ways on, and the tale under them; for anyone else what to do next follows, the
 * searches in the forest (forest()), the journey on the road, and the tale under it (resurrection_event_tale()).
 */
function resurrection_event_over(string $heard = ''): void {
    global $session;
    $event = $GLOBALS['resurrection_event'] ?? null;
    $end = $event['end'] ?? null;
    if ($end === null) return;
    output_notl('`0');
    rawoutput(resurrection_event_heard($heard) . RESURRECTION_EVENT_OVER . $end['over']);
    if ($end['headline'] === '') rawoutput(resurrection_event_story($end['lines']));
    else resurrection_event_answer($end['headline'], $end['lines'], resurrection_event_changed(), $end['lost']);
    $tale = resurrection_event_story($end['tale']);
    rawoutput(resurrection_event_late($event['link']));
    if (empty($session['user']['alive'])) {
        // The page has a way on: handle_event() asks, and no forest follows.
        addnav('', 'shades.php');
        tlschema('forest');
        rawoutput(resurrection_next_links([
            ['shades.php', 'L', translate_inline('Go to the Land of the Shades'), translate_inline('Earn favor while you wait')],
            ['news.php', 'D', translate_inline('Daily News'), ''],
        ]));
        tlschema();
        rawoutput($tale);
        $tale = '';
    }
    $GLOBALS['resurrection_event_tale'] = $tale;
}

/** The ended event's tale, HTML or '', for what follows its answer; null when no bundled event ended in this request. */
function resurrection_event_tale(): ?string {
    return $GLOBALS['resurrection_event_tale'] ?? null;
}

/**
 * The page a choice gives also allows the addresses of the event's other choices, so that the other button, pressed as the
 * first one's page came, gets that same page. As links they lead to the event's place, as every address of an event's does.
 */
function resurrection_event_late(string $link): string {
    global $REQUEST_URI;
    $others = [];
    if (!in_array($link, RESURRECTION_EVENT_PLACES, true)) return '';
    foreach (RESURRECTION_EVENT_OPERATIONS as $operations) {
        if (!in_array(httpget('op'), array_slice($operations, 2), true)) continue;
        foreach (array_slice($operations, 2) as $op) $others[$link . 'op=' . $op] = true;
    }
    // Its own is resurrection_fight_form_address()'s.
    unset($others[(string)$REQUEST_URI]);
    if ($others === []) return '';
    return resurrection_made_last(static function () use ($others): void {
        foreach (array_keys($others) as $url) addnav('', $url);
    }, static fn (): string => '');
}

/**
 * The page of a search or a trip that found gold or a gem, once it is saved: what was printed before it, the answer, then
 * what the runevent hook says, which runs here, after the transaction, as for every event.
 */
function resurrection_event_found_page(string $heard = ''): void {
    global $navsection;
    ['module' => $module, 'type' => $type, 'link' => $link] = $GLOBALS['resurrection_event_met'];
    tlschema('module-' . $module);
    resurrection_event_over($heard);
    tlschema();
    $section = $navsection;
    $op = httpget('op');
    httpset('op', '');
    modulehook("runevent_$module", ['type' => $type, 'baselink' => $link, 'get' => httpallget(), 'post' => httpallpost()]);
    httpset('op', $op);
    $navsection = $section;
}

/**
 * The menu's links as quiet links in the page (maintenance task 64: the healer and the outhouse under the searches of an
 * event that ended), made last, each built as the menu builds it, so that it keeps its key, its address and its place among
 * the pages the player may open; the menu no longer has them, and its way out stands beside the title.
 */
function resurrection_event_quiet(): string {
    $entries = new \ArrayObject();
    return resurrection_made_last(static function () use ($entries): void {
        global $navbysection;
        foreach ($navbysection as $section => $navs) {
            if (count_viable_navs($section) === 0) continue;
            foreach ($navs as $place => $nav) {
                if (!is_array($nav) || !is_string($nav[1] ?? null) || in_array($nav[1], ['', '!!!addraw!!!'], true)) continue;
                if (\Resurrection\Ui\WayOut::leaves(resurrection_nav_english($nav[0]))) continue;
                unset($nav['translate']);
                $GLOBALS['resurrection_nav_made'] = null;
                $built = private_addnav(...array_values($nav));
                unset($navbysection[$section][$place]);
                if ($built !== false && $GLOBALS['resurrection_nav_made'] !== null) $entries->append($GLOBALS['resurrection_nav_made']);
            }
        }
    }, static function () use ($entries): string {
        $items = '';
        foreach ($entries as $made) {
            $key = $made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>';
            $items .= '<li>' . $made['button'] . resurrection_nav_tag($made, $key . '<span>' . $made['html'] . '</span>') . '</li>';
        }
        return $items === '' ? '' : '<ul class="rz-also rz-also-two">' . $items . '</ul>';
    });
}
