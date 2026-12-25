<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/inn_economy.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../src/Ui/WayOut.php';
/**
 * The inn's pages (Maintenance task 60, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The inn", "The barkeep" and
 * "A room for the night"): the inn's one group of links, its story, what else the barkeep has, and the room. The routes
 * decide what happens and call these to show it. The markup is this file's, not the template's, so that a host's own copy
 * of an older template has it too.
 */

/**
 * A story in the page's text color, as the village has it (resurrection_shop_story()). A line is the game's words with their
 * codes, or [words, how]: 'kept' keeps its own colors (the lost charm point), 'html' is read as 1.1.2 read it, with its HTML
 * (the room's line with a dash in it). What a hook printed ($heard) stands after it, in its place, with its own colors.
 *
 * @param list<string|array{0: string, 1: 'kept'|'html'}> $lines resurrection_shop_words()'s
 */
function resurrection_inn_story(array $lines, string $heard = '', string $class = 'rz-inn-story'): void {
    $buttons = (string)tlbutton_pop();
    $parts = [];
    foreach ($lines as $line) {
        [$words, $how] = is_array($line) ? $line : [$line, ''];
        if ($how !== 'kept') $words = resurrection_village_plain($words);
        $parts[] = [$words, $how];
    }
    // No empty lines over the story or under it.
    if ($parts !== []) {
        $parts[0][0] = (string)preg_replace('/\A(?:`n|\s)+/', '', $parts[0][0]);
        $last = count($parts) - 1;
        $parts[$last][0] = (string)preg_replace('/(?:`n|\s)+\z/', '', $parts[$last][0]);
    }
    $html = [];
    foreach ($parts as [$words, $how]) $html[] = $how === 'html' ? resurrection_inn_html($words) : resurrection_appoencode_closed($words);
    $html = implode("\n", $html);
    if ($heard !== '') $html .= '<div class="rz-shop-module">' . $heard . '</div>';
    if ($html !== '') rawoutput('<div class="' . $class . '">' . $buttons . $html . '</div>');
}

/** As resurrection_appoencode_closed(), for words that carry HTML of their own, as output() with its last argument true. */
function resurrection_inn_html(string $words): string {
    $outer = $GLOBALS['nestedtags'] ?? [];
    $GLOBALS['nestedtags'] = [];
    $html = appoencode($words, true);
    foreach (['font' => 'span', 'b' => 'b', 'i' => 'i'] as $key => $tag) {
        if (!empty($GLOBALS['nestedtags'][$key])) $html .= "</$tag>";
    }
    $GLOBALS['nestedtags'] = $outer;
    return $html;
}

// ---------------------------------------------------------------------------------------------------------------------
// The inn's menu.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The inn's links as one group, "Things to Do", with "Get a Room (Log Out)" last, after what the modules add: print what this
 * returns on the page. The regrouping is done when the page is made (resurrection_made_last()), when every module has added
 * its links. The mark is what the stylesheet knows the inn's page by.
 */
function resurrection_inn_menu(): string {
    return '<span class="rz-inn-mark" hidden></span>' . resurrection_made_last(static function (): void { resurrection_inn_group(); },
        static fn (): string => '');
}

/**
 * The room's link takes its key where it always did, under "Other", before the links of "Things to do"; only its row moves,
 * to the end of them. So every link keeps the key it had, for a man and for a woman: each row built here, in the page's own
 * order, is put back as it stands (buildnavs() prints it as it is). A way out is left to buildnavs(), which places it last.
 */
function resurrection_inn_group(): void {
    global $navbysection, $navschema, $notranslate, $blockednavs;
    $room = 'inn.php?op=room';
    $found = null;
    foreach ($navbysection['Other'] ?? [] as $place => $nav) {
        if (($nav[1] ?? null) === $room) $found = $place;
    }
    if ($found === null || !isset($navbysection['Things to do'])) return;
    $raw = static function (string $row) use (&$notranslate): array {
        $nav = [$row, '!!!addraw!!!'];
        $notranslate[] = $nav;
        return $nav;
    };
    $row = false;
    foreach ($navbysection as $section => $navs) {
        if (count_viable_navs($section) === 0) continue;
        foreach ($navs as $place => $nav) {
            if (!is_array($nav) || !is_string($nav[1] ?? null) || in_array($nav[1], ['', '!!!addraw!!!'], true)) continue;
            if (\Resurrection\Ui\WayOut::leaves(resurrection_nav_english($nav[0]))) continue;
            unset($nav['translate']);
            $built = private_addnav(...array_values($nav));
            if ($section === 'Other' && $place === $found) {
                $row = $built;
                unset($navbysection[$section][$place]);
                break 2;
            }
            if ($built === false) unset($navbysection[$section][$place]);
            else $navbysection[$section][$place] = $raw($built);
        }
    }
    if ($row === false) return;
    $grouped = [];
    foreach ($navbysection as $section => $navs) {
        if ($section === 'Things to do') {
            $navs[] = $raw($row);
            $section = 'Things to Do';
        }
        $grouped[$section] = $navs;
    }
    $navbysection = $grouped;
    $navschema['Things to Do'] = 'inn';
    if (!empty($blockednavs['blockcat']['Things to do'])) $blockednavs['blockcat']['Things to Do'] = true;
}

// ---------------------------------------------------------------------------------------------------------------------
// The barkeep.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * "What Else He Has": the links that stand under the barkeep's name in the menu, whichever module added them, in the page
 * instead. Print what this returns where they go. Each is built as the menu builds it, so it keeps its key, its address and
 * its place among the pages the player may open; the menu no longer has them.
 */
function resurrection_inn_else(string $barkeep): string {
    $name = trim((string)full_sanitize($barkeep));
    // What the first part finds for the second: the links, and any line of text or raw row among them.
    $entries = new \ArrayObject();
    $lines = new \ArrayObject();
    return resurrection_made_last(static function () use ($name, $entries, $lines): void {
        global $navbysection;
        foreach ($navbysection as $section => $navs) {
            $section = (string)$section;
            if (str_starts_with($section, '!array!') || trim((string)full_sanitize($section)) !== $name) continue;
            if (count_viable_navs($section) > 0) {
                foreach ($navs as $nav) {
                    if (!is_array($nav) || $nav === []) continue;
                    unset($nav['translate']);
                    // private_addnav() leaves here what a link became, and nothing for a line that is none.
                    $GLOBALS['resurrection_nav_made'] = null;
                    $built = private_addnav(...array_values($nav));
                    if ($built === false) continue;
                    $made = $GLOBALS['resurrection_nav_made'];
                    if ($made === null) $lines->append($built);
                    else $entries->append($made);
                }
            }
            unset($navbysection[$section]);
        }
    }, static function () use ($entries, $lines): string {
        if (count($entries) === 0 && count($lines) === 0) return '';
        $items = '';
        foreach ($entries as $made) {
            $key = $made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>';
            $items .= '<li>' . $made['button'] . '<a href="' . $made['link'] . '"' . $made['accesskey'] . $made['popup'] . '>' . $key
                . '<span>' . $made['html'] . '</span></a></li>';
        }
        return resurrection_shop_head((string)translate_inline('What Else He Has', 'inn')) . ($items === '' ? '' : '<ul class="rz-also rz-else">' . $items . '</ul>')
            . implode('', $lines->getArrayCopy());
    });
}

/** The barkeep's talk, 1.1.2's words whole, under what he has. */
function resurrection_inn_talk(string $barkeep): void {
    resurrection_inn_story([
        resurrection_shop_words("%s`0 looks at you sort-of sideways like.", [$barkeep]),
        resurrection_shop_words("He never was the sort who would trust a man any farther than he could throw them, which gave dwarves a decided advantage, except in provinces where dwarf tossing was made illegal."),
        resurrection_shop_words("%s`0 polishes a glass, holds it up to the light of the door as another patron opens it to stagger out into the street.", [$barkeep]),
        resurrection_shop_words("He then makes a face, spits on the glass and goes back to polishing it."),
        resurrection_shop_words("\"`%What d'ya want?`0\" he asks gruffly."),
    ]);
}

// ---------------------------------------------------------------------------------------------------------------------
// A room.
// ---------------------------------------------------------------------------------------------------------------------

/** What a room's form is bound to: the price its button says, and the account as resurrection_inn_room_context() reads it. */
function resurrection_inn_room_bound(string $pay, string $price): string {
    return resurrection_shop_context($price, [resurrection_inn_room_context($pay)]);
}

/** What the press would take now: nothing for a room already paid for today. */
function resurrection_inn_room_cost(string $pay): string {
    global $session;
    if ($session['user']['boughtroomtoday']) return '0';
    $prices = resurrection_inn_room_prices((int)$session['user']['level']);
    return (string)($pay === '2' ? $prices['bank'] : $prices['expense']);
}

/**
 * Aah, so that's how it is: the barkeep's two lines for a purse, or an account, that is short.
 *
 * @return list<string>
 */
function resurrection_inn_room_short(string $barkeep): array {
    return [
        resurrection_shop_words("\"Aah, so that's how it is,\" %s`0 says as he puts the key he had retrieved back on to its hook behind his counter.", [$barkeep]),
        resurrection_shop_words("Perhaps you'd like to get sufficient funds before you attempt to engage in local commerce."),
    ];
}

/**
 * For resurrection_shop_consume(), once a room's token has been refused: when it was this session's own token for this form
 * and only the account under it is different now, the answer says what is true: the money is short, or the situation changed.
 * Anything else returns, and gets the refusal of any old form.
 */
function resurrection_inn_room_why(string $pay, string $title, string $barkeep): callable {
    return static function () use ($pay, $title, $barkeep): void {
        global $session;
        $scope = 'inn-room-' . $pay;
        $entry = $_SESSION['actions'][$scope] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) return;
        $balance = (int)$session['user'][$pay === '2' ? 'goldinbank' : 'gold'];
        $lines = !$session['user']['boughtroomtoday'] && $balance < (int)resurrection_inn_room_cost($pay)
            ? resurrection_inn_room_short($barkeep)
            : [(string)translate_inline('Your situation changed. Return to the inn and ask again.', 'inn')];
        resurrection_shop_refuse($title, $lines, ['Return to the room', 'inn.php?op=room']);
    };
}

/**
 * The gold button that takes the room, or goes to one already paid for: a POST with its one-use token, sent once, made last so
 * that it fits the account as the page saves it.
 */
function resurrection_inn_room_button(string $pay, string $words, string $note): string {
    $url = 'inn.php?op=room&pay=' . $pay;
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
        resurrection_hold_key('G');
    }, static function () use ($url, $pay, $words, $note): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $price = resurrection_inn_room_cost($pay);
        $fields = resurrection_action_fields('inn-room-' . $pay, resurrection_shop_as_saved(static fn (): string => resurrection_inn_room_bound($pay, $price)));
        return resurrection_template_part('next', ['ways' => resurrection_next_form($url, $fields, resurrection_next_words($words, $note), 'G', true)]);
    });
}

/** "Pay from the Bank, 102 Gold", gold when it is the only way to pay, with what the bank takes on top beside it. */
function resurrection_inn_room_bank(int $cost, string $hint, bool $primary): string {
    $url = 'inn.php?op=room&pay=2';
    // Translated here, in the inn's namespace: the part is made when the page is.
    $words = resurrection_shop_format('Pay from the Bank, %s Gold', [number_format($cost)]);
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
        resurrection_hold_key('P');
    }, static function () use ($url, $words, $hint, $primary): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $price = resurrection_inn_room_cost('2');
        $fields = resurrection_action_fields('inn-room-2', resurrection_shop_as_saved(static fn (): string => resurrection_inn_room_bound('2', $price)));
        return '<div class="rz-daybar rz-inn-bank"><form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $fields
            . '<button type="submit" class="' . resurrection_button_class($primary) . ' rz-button-big"' . resurrection_button_key('P') . resurrection_button_once() . '>'
            . resurrection_plain_text($words) . '</button></form>' . ($hint === '' ? '' : '<span class="rz-hint">' . resurrection_plain_text($hint) . '</span>') . '</div>';
    });
}

/**
 * The room under its title: what it is for, the button from the purse, or the price and how short it is, the button from the
 * bank where the account holds enough, then 1.1.2's story with what innrooms prints in its place. Where it is paid for
 * already, 1.1.2's line and the way to it.
 *
 * @param array{expense:int, bank:int, fee:string, percent:bool} $prices
 */
function resurrection_inn_room_page(array $prices, string $barkeep): void {
    global $session;
    if ($session['user']['boughtroomtoday']) {
        resurrection_inn_story([resurrection_shop_words("You already paid for a room for the day.")]);
        rawoutput(resurrection_inn_room_button('1', (string)translate_inline('Go to Your Room'), ''));
        return;
    }
    $expense = $prices['expense'];
    $bankexpense = $prices['bank'];
    $gold = (int)$session['user']['gold'];
    $banked = (int)$session['user']['goldinbank'];
    // The hook first, as 1.1.2 asked it before its own words; what it prints stands there, under the buttons.
    $heard = resurrection_village_heard(static function (): void { modulehook("innrooms"); });
    rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline("Sleep here and it's far harder for anyone to attack you than in the fields. Taking the room logs you out.")) . '</p>');
    $short = $gold < $expense;
    if (!$short) {
        rawoutput(resurrection_inn_room_button('1', (string)translate_inline('Take the Room'), resurrection_shop_format('%s gold', [number_format($expense)])));
    } else {
        $price = resurrection_shop_format('%s gold', [number_format($expense)]);
        $missing = resurrection_shop_missing($expense - $gold, 0, false);
        rawoutput('<div class="rz-inn-short">' . resurrection_shop_short(resurrection_plain_text($price), $missing, 'inn.php?op=room&pay=1',
            translate_inline('Take the Room') . ', ' . $price . ', ' . $missing) . '</div>');
    }
    if ($banked >= $bankexpense) {
        $hint = '';
        if ($bankexpense != $expense) {
            $hint = $prices['percent'] ? resurrection_shop_format('%s more, for the transaction.', [$prices['fee']])
                : resurrection_shop_format('%s gold more, for the transaction.', [number_format($bankexpense - $expense)]);
        }
        rawoutput(resurrection_inn_room_bank($bankexpense, $hint, $short));
    }
    $lines = [resurrection_shop_words("You stroll over to the bartender and request a room.")];
    $lines[] = resurrection_shop_words("He eyes you up and says, \"It will cost `\$%s`0 gold for the night in a standard room.", [$expense]);
    if ($banked >= $bankexpense && $bankexpense != $expense) {
        $lines[] = resurrection_shop_words("And since you are such a fine person, I'll even offer you a rate of `\$%s`0 gold if you pay direct from the bank.", [$bankexpense]);
        if ($prices['percent']) {
            $lines[] = resurrection_shop_words("That includes a %s transaction fee.", [$prices['fee']]);
        } else {
            $lines[] = resurrection_shop_words("That includes a transaction fee of %s gold.", [$prices['fee']]);
        }
    }
    $lines[] = [resurrection_shop_words("`n`n\"Also, let me tell you about our new 'Bodyguard Assistance Program' &#151; BAP.  You see, you hire one of my guards here, and they'll protect you should anyone happen to, er, pick the locks of your room,\" he says as he gestures to a series of men sitting at one of the inn's tables drinking ale."), 'html'];
    foreach ([
        "They range in size from a skinny shifty-eyed fellow who appears barely able to lift his stein to a great bear of a fellow.",
        "This bruiser has a tattoo of a heart with \"Mom\" written across it on his huge bicep, and goes to take a sip from his ale, but instead crushes his stein, squirting it all over the skinny fellow who doesn't voice any objection for obvious reasons.",
        "\"We call it the BAP program because when someone tries to sneak into your room, BAP BAP BAP, our guys go to work.",
        "There's only two conditions: you pay your fee up front, and the guard you choose gets to keep a portion of the rewards from any fights.\"",
        "`n`nNot wanting to part with your money when the fields offer a place to sleep, you debate the issue.",
        "You realize, however, that the inn is a considerably safer place to sleep.",
        "It is far harder for vagabonds to get you in your room while you sleep.",
        "Also, those bodyguards sound pretty safe to you.",
    ] as $line) $lines[] = resurrection_shop_words($line);
    // What innrooms printed, then the story, as 1.1.2 had them.
    if ($heard !== '') rawoutput('<div class="rz-shop-module rz-inn-rooms">' . $heard . '</div>');
    resurrection_inn_story($lines);
}
