<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/inn_economy.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../src/Ui/WayOut.php';
/**
 * The inn's pages (Maintenance task 60, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The inn", "The barkeep" and
 * "A room for the night"): the inn's one group of links, its story, what else the barkeep has, and the room. Maintenance
 * task 61 (approved by Jim on 2026-12-22 and 2026-12-23; "A bribe" and the entries after it): a bribe and what it buys,
 * and the pages of the two the player may court. The routes decide what happens and call these to show it. The markup is
 * this file's, not the template's, so that a host's own copy of an older template has it too.
 */

/**
 * A story in the page's text color, as the village has it (resurrection_shop_story()). A line is the game's words with their
 * codes, or [words, how]: 'kept' keeps its own colors (the lost charm point), 'html' is read as 1.1.2 read it, with its HTML
 * (the room's line with a dash in it), 'samples' both (the barkeep's color samples). What a hook printed ($heard) stands
 * after it, in its place, with its own colors.
 *
 * @param list<string|array{0: string, 1: 'kept'|'html'|'samples'}> $lines resurrection_shop_words()'s
 */
function resurrection_inn_story(array $lines, string $heard = '', string $class = 'rz-inn-story'): void {
    $buttons = (string)tlbutton_pop();
    $parts = [];
    foreach ($lines as $line) {
        [$words, $how] = is_array($line) ? $line : [$line, ''];
        if ($how !== 'kept' && $how !== 'samples') $words = resurrection_village_plain($words);
        $parts[] = [$words, $how];
    }
    // No empty lines over the story or under it.
    if ($parts !== []) {
        $parts[0][0] = (string)preg_replace('/\A(?:`n|\s)+/', '', $parts[0][0]);
        $last = count($parts) - 1;
        $parts[$last][0] = (string)preg_replace('/(?:`n|\s)+\z/', '', $parts[$last][0]);
    }
    $html = [];
    foreach ($parts as [$words, $how]) $html[] = $how === 'html' || $how === 'samples' ? resurrection_inn_html($words) : resurrection_appoencode_closed($words);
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
            $items .= '<li>' . $made['button'] . resurrection_nav_tag($made, $key . '<span>' . $made['html'] . '</span>') . '</li>';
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

/** What the press would take now: nothing for a room already paid for today; for a paid night, the nights there are. */
function resurrection_inn_room_cost(string $pay): string {
    global $session;
    if ($pay === '3') return (string)resurrection_inn_room_nights();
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
        if (!resurrection_inn_own_token('inn-room-' . $pay)) return;
        $balance = (int)$session['user'][$pay === '2' ? 'goldinbank' : 'gold'];
        $lines = $pay !== '3' && !$session['user']['boughtroomtoday'] && $balance < (int)resurrection_inn_room_cost($pay)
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
 * A quiet way to pay beside a paid night (maintenance task 87): what it does over what it costs, its own form with its
 * one-use token, made last as the gold button is.
 */
function resurrection_inn_room_quiet(string $pay, string $words, string $note, string $key): string {
    $url = 'inn.php?op=room&pay=' . $pay;
    return resurrection_made_last(static function () use ($url, $key): void {
        if (!is_blocked($url)) addnav('', $url);
        resurrection_hold_key($key);
    }, static function () use ($url, $pay, $words, $note, $key): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $price = resurrection_inn_room_cost($pay);
        $fields = resurrection_action_fields('inn-room-' . $pay, resurrection_shop_as_saved(static fn (): string => resurrection_inn_room_bound($pay, $price)));
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $fields . '<button type="submit" class="' . resurrection_button_class() . '"'
            . resurrection_button_key($key) . resurrection_button_once() . '><span class="rz-two"><b>' . resurrection_plain_text($words) . '</b> <small>' . resurrection_plain_text($note) . '</small></span></button></form>';
    });
}

/**
 * The room under its title: what it is for, the button from the purse, or the price and how short it is, the button from the
 * bank where the account holds enough, then 1.1.2's story with what innrooms prints in its place. With $nights paid for
 * ahead at the lodge (maintenance task 87) the gold button uses one, and the two others stand quiet beside each other, each
 * where it can pay. Where the room is paid for already, 1.1.2's line and the way to it.
 *
 * @param array{expense:int, bank:int, fee:string, percent:bool} $prices
 */
function resurrection_inn_room_page(array $prices, string $barkeep, int $nights = 0): void {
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
    if ($nights > 0) {
        rawoutput(resurrection_inn_room_button('3', (string)translate_inline('Use a Paid Night'), resurrection_shop_format('%s left from the lodge', [number_format($nights)])));
        $quiet = '';
        if (!$short) $quiet .= resurrection_inn_room_quiet('1', (string)translate_inline('Take the Room'), resurrection_shop_format('%s gold', [number_format($expense)]), 'T');
        if ($banked >= $bankexpense) $quiet .= resurrection_inn_room_quiet('2', (string)translate_inline('Pay from the Bank'), resurrection_shop_format('%s gold', [number_format($bankexpense)]), 'P');
        if ($quiet !== '') rawoutput('<div class="rz-daybar rz-lodgebar">' . $quiet . '</div>');
    } elseif (!$short) {
        rawoutput(resurrection_inn_room_button('1', (string)translate_inline('Take the Room'), resurrection_shop_format('%s gold', [number_format($expense)])));
    } else {
        $price = resurrection_shop_format('%s gold', [number_format($expense)]);
        $missing = resurrection_shop_missing($expense - $gold, 0, false);
        rawoutput('<div class="rz-inn-short">' . resurrection_shop_short(resurrection_plain_text($price), $missing, 'inn.php?op=room&pay=1',
            translate_inline('Take the Room') . ', ' . $price . ', ' . $missing) . '</div>');
    }
    if ($nights === 0 && $banked >= $bankexpense) {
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

// ---------------------------------------------------------------------------------------------------------------------
// Links of a section of the menu, in the page (maintenance task 61).
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The links under $section of the menu, in the page instead: made last, each built as the menu builds it, so that it keeps
 * its key, its address and its place among the pages the player may open; the menu no longer has them. $show gets what each
 * became (private_addnav()'s $resurrection_nav_made). Print what this returns where they go.
 *
 * @param callable(list<array<string, string>>): string $show
 */
function resurrection_inn_pulled(string $section, callable $show): string {
    $entries = new \ArrayObject();
    return resurrection_made_last(static function () use ($section, $entries): void {
        global $navbysection;
        foreach ($navbysection[$section] ?? [] as $nav) {
            if (!is_array($nav) || $nav === []) continue;
            unset($nav['translate']);
            $GLOBALS['resurrection_nav_made'] = null;
            if (private_addnav(...array_values($nav)) === false) continue;
            if ($GLOBALS['resurrection_nav_made'] !== null) $entries->append($GLOBALS['resurrection_nav_made']);
        }
        unset($navbysection[$section]);
    }, static fn (): string => count($entries) === 0 ? '' : $show($entries->getArrayCopy()));
}

/**
 * The links under $section as two buttons a row, each with its line from $notes, by its address, and its key: what the
 * barkeep offers after a bribe, and the two things to ask of a friend.
 *
 * @param array<string, string> $notes address => a line, plain text, already translated
 */
function resurrection_inn_choices(string $section, array $notes): string {
    return resurrection_inn_pulled($section, static function (array $entries) use ($notes): string {
        $ways = '';
        foreach ($entries as $made) {
            $address = (string)preg_replace('/[?&]c=[0-9-]+\z/', '', html_entity_decode($made['link'], ENT_QUOTES, 'UTF-8'));
            $ways .= $made['button'] . resurrection_next_link($made['link'], $made['key'],
                resurrection_next_words((string)$made['text'], $notes[$address] ?? ''), false);
        }
        return '<div class="rz-inn-choices">' . resurrection_template_part('next', ['ways' => $ways]) . '</div>';
    });
}

/** The links under $section as quiet links with their keys, as the barkeep's are. */
function resurrection_inn_quiet(string $section): string {
    return resurrection_inn_pulled($section, static function (array $entries): string {
        $items = '';
        foreach ($entries as $made) {
            $key = $made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>';
            $items .= '<li>' . $made['button'] . resurrection_nav_tag($made, $key . '<span>' . $made['html'] . '</span>') . '</li>';
        }
        return '<ul class="rz-also rz-else">' . $items . '</ul>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// A bribe.
// ---------------------------------------------------------------------------------------------------------------------

/** Whether what was posted is this session's own token for the form of $scope: a real button, whatever changed since. */
function resurrection_inn_own_token(string $scope): bool {
    $entry = $_SESSION['actions'][$scope] ?? null;
    $token = $_POST['action_token'] ?? null;
    return is_array($entry) && is_string($token) && hash_equals((string)($entry['token'] ?? ''), $token);
}

/**
 * For resurrection_shop_consume(), once a form's token has been refused: when it was this session's own token for that
 * button and only the account under it is different now, the refusal says what is true, in the lines $lines gives, with
 * the way back to the page it was pressed on. Anything else returns, and gets the refusal of any old form.
 *
 * @param callable(): list<string> $lines resurrection_shop_words()'s
 * @param array{0: string, 1: string} $way
 */
function resurrection_inn_why(string $scope, string $title, callable $lines, array $way): callable {
    return static function () use ($scope, $title, $lines, $way): void {
        global $session;
        if (!resurrection_inn_own_token($scope)) return;
        resurrection_shop_refuse($title, $lines(), !empty($session['user']['alive']) ? [(string)translate_inline($way[0]), $way[1]] : null);
    };
}

/** Why an offer was refused: the purse is short of it now, or something else changed. */
function resurrection_inn_bribe_why(string $type, int $amount, string $barkeep): callable {
    return resurrection_inn_why("inn-bribe-$type-$amount", (string)translate_inline('Loosen His Tongue', 'inn'), static function () use ($type, $amount, $barkeep): array {
        global $session;
        return $session['user'][$type === 'gem' ? 'gems' : 'gold'] < $amount ? resurrection_inn_bribe_short($type, $amount, $barkeep)
            : [(string)translate_inline('Your situation changed. Return to the bartender and try again.', 'inn')];
    }, RESURRECTION_INN_BRIBE_WAY);
}

/** Why a specialty's button was refused: something changed. */
function resurrection_inn_specialty_why(string $key): callable {
    return resurrection_inn_why('inn-specialty-' . $key, (string)translate_inline('Switch Specialty', 'inn'),
        static fn (): array => [(string)translate_inline('Your situation changed. Return to the bartender and try again.', 'inn')], RESURRECTION_INN_SPECIALTY_WAY);
}

/** "1 Gem", "3 Gems", "1,000 Gold": plain text, translated. */
function resurrection_inn_bribe_words(string $type, int $amount): string {
    if ($type === 'gem') return $amount === 1 ? (string)translate_inline('1 Gem') : resurrection_shop_format('%s Gems', [number_format($amount)]);
    return resurrection_shop_format('%s Gold', [number_format($amount)]);
}

/** What a bribe's button is bound to: the amount it says, and the account as resurrection_inn_bribe_context() reads it. */
function resurrection_inn_bribe_bound(string $type, int $amount): string {
    return resurrection_shop_context((string)$amount, [resurrection_inn_bribe_context(), $type, $amount]);
}

/**
 * 1.1.2's two lines for a purse that is short of an offer, as the answer says them.
 *
 * @return list<string> resurrection_shop_words()'s
 */
function resurrection_inn_bribe_short(string $type, int $amount, string $barkeep): array {
    return [
        $type === 'gem' ? resurrection_shop_words("You don't have %s gems!", [$amount]) : resurrection_shop_words("You don't have %s gold!", [$amount]),
        resurrection_shop_words("`n`n%s`0 stands there staring at you blankly.", [$barkeep]),
    ];
}

/**
 * One offer of the six, with its number for a key: a button that pays it, one press; where the purse is short, a quiet link
 * to the same address with how short it is, and no button.
 */
function resurrection_inn_bribe_offer(string $type, int $amount, string $key): string {
    $url = "inn.php?op=bartender&act=bribe&type=$type&amt=$amount";
    $words = resurrection_inn_bribe_words($type, $amount);
    $name = resurrection_shop_format('Offer %s', [$words]);
    return resurrection_made_last(static function () use ($url, $key): void {
        if (!is_blocked($url)) addnav('', $url);
        resurrection_hold_key($key);
    }, static function () use ($url, $type, $amount, $key, $words, $name): string {
        global $session, $quickkeys;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $have = (int)resurrection_shop_as_saved(static fn (): string => (string)$session['user'][$type === 'gem' ? 'gems' : 'gold']);
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($have < $amount) {
            $missing = resurrection_shop_missing($type === 'gold' ? $amount - $have : 0, $type === 'gem' ? $amount - $have : 0, false);
            // The key shows the same answer the link does, when no link has it.
            $mine = !isset($quickkeys[$key]);
            if ($mine) $quickkeys[$key] = ['go', $url];
            return '<a class="rz-inn-cant" href="' . $escape($url) . '"' . ($mine ? " accesskey=\"$key\" aria-keyshortcuts=\"$key\"" : '') . ' aria-label="'
                . $escape($name . ', ' . full_sanitize($missing)) . '">' . ($mine ? '<span class="rz-key" aria-hidden="true">' . $escape($key) . '</span>' : '')
                . resurrection_next_words($words, $missing) . '</a>';
        }
        $fields = resurrection_action_fields("inn-bribe-$type-$amount", resurrection_shop_as_saved(static fn (): string => resurrection_inn_bribe_bound($type, $amount)));
        return resurrection_template_part('nextform', ['main' => '', 'action' => $escape($url), 'fields' => $fields, 'class' => resurrection_button_class(),
            'attributes' => resurrection_button_key($key) . resurrection_button_once() . ' aria-label="' . $escape($name) . '"', 'words' => resurrection_next_words($words)]);
    });
}

/** What a bribe can get here, only what the host has on, and that he keeps it either way. HTML. */
function resurrection_inn_bribe_lead(string $barkeep): string {
    $upstairs = (bool)getsetting('pvp', 1);
    $switching = (bool)getsetting('allowspecialswitch', true);
    if ($upstairs && $switching) $said = "Pay %s`0 and he may tell you `bwho's sleeping upstairs`b, let you `bswitch your specialty`b, or teach you `bcolors`b.";
    elseif ($upstairs) $said = "Pay %s`0 and he may tell you `bwho's sleeping upstairs`b or teach you `bcolors`b.";
    elseif ($switching) $said = "Pay %s`0 and he may let you `bswitch your specialty`b or teach you `bcolors`b.";
    else $said = "Pay %s`0 and he may teach you `bcolors`b.";
    return '<p class="rz-lead">' . resurrection_appoencode_closed(resurrection_shop_words($said, [$barkeep])) . ' '
        . resurrection_plain_text(translate_inline('More is better. He keeps it either way.')) . '</p>';
}

/**
 * The bribe's page: with $opening, what a bribe can get and 1.1.2's question over the offers, and its story under them;
 * after an answer the six offers alone. Three of gems and three of gold, keys 1 to 6.
 */
function resurrection_inn_bribe_page(string $barkeep, bool $opening): void {
    global $session;
    if ($opening) {
        rawoutput(resurrection_inn_bribe_lead($barkeep));
        rawoutput('<p class="rz-inn-ask">' . resurrection_plain_text(resurrection_shop_words('How much would you like to offer him?')) . '</p>');
    }
    $tiers = resurrection_inn_bribe_tiers((int)$session['user']['level']);
    $key = 1;
    foreach (['gem' => ['Gems, You Have %s', 'gems'], 'gold' => ['Gold, You Have %s', 'gold']] as $type => [$head, $purse]) {
        rawoutput(resurrection_shop_head(resurrection_shop_format($head, [number_format((int)$session['user'][$purse])])));
        $ways = '';
        foreach ($tiers[$type] as $amount) $ways .= resurrection_inn_bribe_offer($type, $amount, (string)$key++);
        rawoutput('<div class="rz-inn-offers">' . resurrection_template_part('nextthree', ['ways' => $ways]) . '</div>');
    }
    if ($opening) resurrection_inn_story([
        resurrection_shop_words("While you know that you won't always get what you want, sometimes the way to a man's information is through your purse."),
        resurrection_shop_words("It's also always been said that more is better.`n`n"),
    ]);
}

// ---------------------------------------------------------------------------------------------------------------------
// The colors.
// ---------------------------------------------------------------------------------------------------------------------

/** The fourteen marks 1.1.2's lesson names, in its order. */
const RESURRECTION_INN_COLORS = ['1', '2', '3', '4', '5', '6', '7', '!', '@', '#', '$', '%', '^', '&'];

/**
 * Each mark beside "Words" in its color, or beside $word, text with no codes (the player's name at the lodge, maintenance
 * task 87b).
 *
 * @param list<string> $codes the marks, Cedrik's fourteen unless the page teaches more
 */
function resurrection_inn_color_tiles(array $codes = RESURRECTION_INN_COLORS, ?string $word = null): string {
    $word ??= (string)translate_inline('Words');
    $tiles = '';
    foreach ($codes as $code) {
        $tiles .= '<li><code>`' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</code> ' . resurrection_appoencode_closed('`' . $code . $word) . '</li>';
    }
    return '<ul class="rz-colors">' . $tiles . '</ul>';
}

/**
 * HTML with every span, div, b, i and em it opens closed inside it, and none closed that it did not open: what was typed in
 * the colors' box may open the middle (`c), a float (`>) or a key's mark (`H) and never close them.
 */
function resurrection_inn_balanced(string $html): string {
    $open = [];
    $html = (string)preg_replace_callback('#<(/?)(span|div|b|i|em)\b[^>]*>#', static function (array $tag) use (&$open): string {
        if ($tag[1] === '') {
            $open[] = $tag[2];
            return $tag[0];
        }
        if (end($open) !== $tag[2]) return '';
        array_pop($open);
        return $tag[0];
    }, $html);
    while ($open !== []) $html .= '</' . array_pop($open) . '>';
    return $html;
}

/**
 * The box to try the colors in, 1.1.2's "You can practice below:" over it, what was typed still in it, posting to the page's
 * own address; and once something was typed, 1.1.2's "You entered ..." and "It looks like ...". $label, already translated,
 * and $button, in English, where a page has its own (the barman's, maintenance task 65).
 */
function resurrection_inn_color_box(string $action, string $typed, string $label = '', string $button = 'Show Me'): string {
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<form class="rz-inn-try" action="' . $escape($action) . '" method="POST"><div class="rz-field"><label for="input">'
        . resurrection_plain_text($label !== '' ? $label : resurrection_shop_words('You can practice below:')) . '</label><input name="testtext" id="input" autocomplete="off" value="' . $escape($typed)
        . '"></div><button type="submit" class="' . resurrection_button_class() . '">' . resurrection_plain_text(translate_inline($button)) . '</button></form>';
    if ($typed === '') return $html;
    $shown = prevent_colors(htmlentities($typed, ENT_COMPAT, getsetting('charset', 'ISO-8859-1')));
    $entered = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', (string)translate('You entered %s`n')), [$shown]);
    // A mark alone at the end is shown as the mark it is: appoencode() would read past the end of the words.
    if ((strlen($typed) - strlen(rtrim($typed, '`'))) % 2 === 1) $typed .= '`';
    $looks = resurrection_shop_words('It looks like %s`n', [$typed]);
    return $html . '<div class="rz-tried"><p>' . resurrection_inn_html(resurrection_shop_trim($entered)) . '</p><p>'
        . resurrection_inn_balanced(resurrection_appoencode_closed(resurrection_shop_trim($looks))) . '</p></div>';
}

// ---------------------------------------------------------------------------------------------------------------------
// A new specialty.
// ---------------------------------------------------------------------------------------------------------------------

/** What each bundled specialty does in a few words, from the abilities the new day's page lists (lib/newday_page.php). */
const RESURRECTION_INN_SPECIALTIES = [
    'DA' => 'The dead fight beside you',
    'MP' => 'Healing, an earthen fist and lightning',
    'TS' => 'Tricks, poison and a backstab',
];

/**
 * What a specialty's button is bound to: which one, and the account and the choices as resurrection_inn_specialty_context()
 * reads them.
 *
 * @param array<string, string> $choices
 */
function resurrection_inn_specialty_bound(string $key, array $choices): string {
    return resurrection_shop_context('', [resurrection_inn_specialty_context($choices), $key]);
}

/**
 * One specialty's own form: its name over what it does, sent once, made last.
 *
 * @param array<string, string> $choices
 */
function resurrection_inn_specialty_button(string $url, string $key, string $name, array $choices): string {
    $name = trim((string)full_sanitize($name));
    $note = (string)translate_inline(RESURRECTION_INN_SPECIALTIES[$key]);
    $label = resurrection_shop_format('Switch to %s', [$name]) . ', ' . $note;
    $hotkey = substr($name, 0, 1);
    return resurrection_made_last(static function () use ($url, $hotkey): void {
        if (!is_blocked($url)) addnav('', $url);
        if (preg_match('/\A[A-Za-z]\z/', $hotkey) === 1) resurrection_hold_key($hotkey);
    }, static function () use ($url, $key, $name, $note, $label, $hotkey, $choices): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('inn-specialty-' . $key, resurrection_shop_as_saved(static fn (): string => resurrection_inn_specialty_bound($key, $choices)))
            . '<input type="hidden" name="specialty" value="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '">';
        return resurrection_template_part('nextform', ['main' => '', 'action' => htmlspecialchars($url, ENT_QUOTES, 'UTF-8'), 'fields' => $fields,
            'class' => resurrection_button_class(), 'attributes' => resurrection_button_key($hotkey) . resurrection_button_once() . ' aria-label="'
                . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"', 'words' => resurrection_next_words($name, $note)]);
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The two the player may court.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One try's form, or the married visit's: what it is over what it can cost, sent once, made last. The seven tries share
 * one token, so one try spends it for all. $context gives what it is bound to; $choice is null for the visit, whose button
 * is the gold one.
 *
 * @param callable(): string $context
 */
function resurrection_inn_try(string $url, ?int $choice, string $label, string $note, callable $context): string {
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $choice, $label, $note, $context): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('lovers', resurrection_shop_as_saved($context))
            . '<input type="hidden" name="action" value="' . ($choice === null ? 'visit' : 'flirt') . '">'
            . ($choice === null ? '' : '<input type="hidden" name="flirt" value="' . $choice . '">');
        return resurrection_template_part('nextform', ['main' => $choice === null ? ' rz-next-main' : '', 'action' => htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
            'fields' => $fields, 'class' => resurrection_button_class($choice === null), 'attributes' => resurrection_button_once(),
            'words' => resurrection_next_words($label, $note)]);
    });
}
