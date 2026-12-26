<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/darkhorse_entry.php';
require_once __DIR__ . '/event_view.php';
require_once __DIR__ . '/inn_view.php';
/**
 * The Dark Horse Tavern's pages (maintenance task 65, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The Dark
 * Horse"): the tavern outside and in, the old man and his three games, and the barman. The modules decide, roll and write as
 * they did; this draws. The game's lines stand in the text color, a name in its own. The markup is this file's, not the
 * template's, so that a host's own copy of an older template has it too.
 */

/** The bundled games, by module, in the order the old man's rows and the room's line name them. */
const RESURRECTION_TAVERN_GAMES = ['game_dice', 'game_stones', 'game_fivesix'];

/** The tavern's name, as the host has it, with its codes. */
function resurrection_tavern_name(): string {
    return (string)get_module_setting('tavernname', 'darkhorse');
}

/** The way back: the forest's page or the road's, as the tavern's own pages set it. */
function resurrection_tavern_return(): string {
    $return = $_SESSION['darkhorse_return'] ?? '';
    return in_array($return, RESURRECTION_DARKHORSE_RETURNS, true) ? $return : 'forest.php';
}

/** What the way out of the tavern says: where it leads. Plain English, for addnav()'s translation. */
function resurrection_tavern_outdoors(string $return): string {
    return $return === 'forest.php' ? 'The Forest' : 'The Road';
}

/** The scene of the pages the tavern's games have of their own: the forest's, or the road's there. */
function resurrection_tavern_scene(string $return): void {
    if ($return !== 'forest.php') resurrection_page_scene('road', translate_inline('The Road', 'scenes'));
}

/**
 * page_header() for a page of the tavern's met as a forest or road event: each has its own title, the tavern's name outside
 * and in its room. $title is the place's, for the page a player leaves to.
 */
function resurrection_darkhorse_header(string $title): void {
    $op = httpget('op');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $name = false;
    $words = '';
    switch ($op) {
        case false: case '': case 'search': case 'tavern': $name = true; break;
        case 'oldman': $words = 'The Old Man'; break;
        case 'tables': $words = 'The Tables'; break;
        case 'bartender': $words = httpget('what') === 'colors' ? 'Learn About Colors' : 'Ask About an Enemy'; break;
        case 'leave': case 'leaveleave':
            if (resurrection_darkhorse_table() !== []) $words = 'The Old Man';
            elseif (!$post) $name = true;
            break;
    }
    tlschema('module-darkhorse');
    if ($name) page_header('%s', resurrection_tavern_name());
    elseif ($words !== '') page_header($words);
    else { tlschema(); page_header($title); return; }
    tlschema();
}

// ---------------------------------------------------------------------------------------------------------------------
// Words.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One of the game's lines (resurrection_dead_line()): translated in the current namespace, its colors dropped, a value in
 * its own color.
 *
 * @param list<mixed> $values
 */
function resurrection_tavern_line(string $said, array $values = []): string {
    return resurrection_dead_line($said, $values);
}

/**
 * Lines of the game's story, whole, as paragraphs.
 *
 * @param list<string> $lines resurrection_tavern_line()'s
 */
function resurrection_tavern_story(array $lines, string $class = 'rz-tale rz-cavetale'): void {
    rawoutput(resurrection_event_story($lines, false, $class));
}

/**
 * The answer box: a headline, already translated, the game's lines whole, and what came of it.
 *
 * @param list<string> $lines resurrection_tavern_line()'s
 * @param list<array{0: string, 1: string, 2: string}> $gains
 * @param string $note a line in place of a number, plain text, already translated, or ''
 */
function resurrection_tavern_answer(string $headline, array $lines, array $gains, bool $lost = false, string $note = ''): void {
    $html = resurrection_event_paragraphs($lines);
    if ($note !== '') $html[] = '<b>' . resurrection_plain_text($note) . '</b>';
    rawoutput((string)tlbutton_clear() . resurrection_answer_html([[$headline, $html]], $gains, $lost));
}

/** @return list<array{0: string, 1: string, 2: string}> gold won or lost, as an answer's number */
function resurrection_tavern_gain(int $change): array {
    return $change === 0 ? [] : [['gold', resurrection_event_signed($change), translate_inline('gold')]];
}

// ---------------------------------------------------------------------------------------------------------------------
// The tavern, outside and in.
// ---------------------------------------------------------------------------------------------------------------------

/** Outside: the story whole, then "Enter the Tavern", a link, and "Leave This Place", one press. */
function resurrection_tavern_outside(string $from, bool $mounted): void {
    $iname = resurrection_tavern_name();
    $lines = [
        resurrection_tavern_line('A cluster of trees nearby looks familiar...'),
        resurrection_tavern_line("You're sure you've seen this place before."),
        resurrection_tavern_line("As you approach the grove, a strange mist creeps in around you; your mind begins to buzz, and you're no longer sure exactly how you got here."),
    ];
    if ($mounted) {
        require_once __DIR__ . '/mountname.php';
        [$name] = getmountname();
        $lines[] = resurrection_tavern_line('%s`0 seems to have known the way, however.', [$name]);
    }
    $lines[] = resurrection_tavern_line('`n`nThe mist clears, and before you is a log building with smoke trailing from its chimney.');
    $lines[] = resurrection_tavern_line('A sign over the door says `7"%s."`0', [$iname]);
    resurrection_tavern_story($lines);
    $bet = resurrection_darkhorse_table() !== [];
    $url = $from . 'op=leaveleave';
    $leave = ['url' => $url, 'label' => 'Leave This Place', 'note' => '', 'key' => 'L'] + ($bet ? ['go' => true] : []);
    rawoutput(resurrection_event_bar([['url' => $from . 'op=tavern', 'label' => 'Enter the Tavern', 'note' => '', 'key' => 'E', 'go' => true], $leave],
        'darkhorse-leave', static fn (): string => resurrection_darkhorse_leave_context($url)));
}

/**
 * What the room's first door says: the games that are on, or the gold on the table.
 *
 * @param array<string,mixed> $wager resurrection_darkhorse_table()'s
 */
function resurrection_tavern_games_line(array $wager): string {
    if ($wager !== []) return resurrection_shop_format('Your %s gold is on the table', [number_format((int)$wager['wager'])]);
    $on = array_values(array_filter(RESURRECTION_TAVERN_GAMES, static fn (string $game): bool => is_module_active($game)));
    $lines = [
        'game_dice' => 'Dice, for your gold', 'game_stones' => 'Stones, for your gold', 'game_fivesix' => 'Five sixes, for your gold',
        'game_dice game_stones' => 'Dice or stones, for your gold', 'game_dice game_fivesix' => 'Dice or five sixes, for your gold',
        'game_stones game_fivesix' => 'Stones or five sixes, for your gold', 'game_dice game_stones game_fivesix' => 'Dice, stones, or five sixes, for your gold',
    ];
    $key = implode(' ', $on);
    return isset($lines[$key]) ? translate_inline($lines[$key]) : '';
}

/** One door of the room: its name over a line, with its key. */
function resurrection_tavern_door(string $url, string $key, string $name, string $line): string {
    addnav('', $url);
    $words = '<b>' . resurrection_plain_text(translate_inline($name)) . '</b>' . ($line === '' ? '' : ' <small>' . resurrection_plain_text($line) . '</small>');
    return resurrection_dead_place($url, $key, static fn (string $href, string $keys, string $badge): string =>
        '<li><a href="' . $href . '"' . $keys . '><span>' . $words . '</span>' . $badge . '</a></li>');
}

/**
 * The room: its doors, then the story whole. The way out stands beside the title: a press, or with a bet on the table a link
 * to what is asked then.
 */
function resurrection_tavern_room(string $from): void {
    $wager = resurrection_darkhorse_table();
    $doors = resurrection_tavern_door($from . 'op=oldman', 'P', 'Play the Old Man', resurrection_tavern_games_line($wager))
        . resurrection_tavern_door($from . 'op=bartender', 'A', 'Ask About an Enemy', translate_inline('The barman knows. 100 gold a name'))
        . resurrection_tavern_door($from . 'op=bartender&what=colors', 'C', 'Learn About Colors', translate_inline('For your name and what you say'));
    // A blocked talk section has no door to the tables.
    $args = modulehook('blockcommentarea', ['section' => 'darkhorse']);
    if (!isset($args['block']) || $args['block'] != 'yes') {
        $doors .= resurrection_tavern_door($from . 'op=tables', 'R', 'Read the Tables', translate_inline('What others carved, and room for yours'));
    }
    rawoutput('<ul class="rz-tavern-doors">' . $doors . '</ul>');
    resurrection_tavern_story([
        resurrection_tavern_line('You stand near the entrance of the tavern and survey the scene before you.'),
        resurrection_tavern_line('Whereas most taverns are noisy and raucous, this one is quiet and nearly empty.'),
        resurrection_tavern_line('In the corner, an old man plays with some dice.'),
        resurrection_tavern_line('You notice that the tables have been etched on by previous adventurers who have found this place before, and behind the bar, a stick of an old man hobbles around, polishing glasses, as though there were anyone here to use them.'),
    ]);
    $url = $from . 'op=leave';
    $outdoors = resurrection_tavern_outdoors(substr($from, 0, -1));
    // A link of the menu, so that a host's older template, without the title's way out, has it there.
    addnav($outdoors, $url);
    resurrection_way_out($url, $outdoors);
    if ($wager === []) resurrection_nav_press($url, 'darkhorse-leave', resurrection_darkhorse_leave_context($url));
}

/** "The Tavern" beside the title of every page inside: a link of the menu's, which the frame shows there. */
function resurrection_tavern_back(string $url): void {
    addnav('The Tavern', $url);
    resurrection_way_out($url, 'The Tavern');
}

// ---------------------------------------------------------------------------------------------------------------------
// A bet on the table.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a bet on the table asks, in place of whatever was to happen: "Back to the Game", or "Walk Away", once, which gives
 * the old man the gold.
 *
 * @param array<string,mixed> $wager resurrection_darkhorse_table()'s
 */
function resurrection_tavern_question(string $return, array $wager): void {
    $game = (string)$wager['game'];
    $gold = number_format((int)$wager['wager']);
    $walk = appendlink($return, 'op=oldman');
    tlschema('module-darkhorse');
    rawoutput('<p class="rz-lead">' . resurrection_plain_text(resurrection_shop_format('You have %s gold on the table. Walk away now, and the old man keeps it.', [$gold])) . '</p>');
    rawoutput(resurrection_event_bar([
        ['url' => 'runmodule.php?module=' . $game, 'label' => 'Back to the Game', 'note' => '', 'key' => 'B', 'go' => true],
        ['url' => $walk, 'label' => 'Walk Away', 'note' => resurrection_shop_format('Lose your %s gold', [$gold]), 'key' => 'W',
            'fields' => '<input type="hidden" name="game" value="' . htmlspecialchars($game, ENT_QUOTES, 'UTF-8') . '">'],
    ], 'darkhorse_abandon', static function (): string {
        global $session;
        return hash('sha256', (string)$session['user']['specialmisc']);
    }));
    resurrection_tavern_back(appendlink($return, 'op=tavern'));
    tlschema();
}

/**
 * The question as a page of its own, for another game opened with a bet on the table.
 *
 * @param array<string,mixed> $wager
 */
function resurrection_tavern_question_page(array $wager): never {
    $return = resurrection_tavern_return();
    tlschema('module-darkhorse');
    page_header('The Old Man');
    resurrection_tavern_scene($return);
    resurrection_tavern_question($return, $wager);
    tlschema();
    page_footer();
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The old man's games.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The links a game added under "Old Man" (the darkhorsegame hook), each a row in the page: a bundled game's with what it is
 * and what it costs, any other with its link's words and "Play".
 */
function resurrection_tavern_games(): string {
    return resurrection_inn_pulled('Old Man', static function (array $entries): string {
        tlschema('module-darkhorse');
        // The bundled games stand in the places the hook gave them, in the order of the list above; a host's game keeps its own.
        $rows = [];
        $bundled = [];
        foreach ($entries as $place => $made) {
            $game = resurrection_tavern_game_of($made);
            if (in_array($game, RESURRECTION_TAVERN_GAMES, true)) $bundled[$place] = (int)array_search($game, RESURRECTION_TAVERN_GAMES, true);
            $rows[$place] = resurrection_tavern_game_row($made);
        }
        $places = array_keys($bundled);
        asort($bundled);
        $ordered = $rows;
        foreach (array_keys($bundled) as $n => $from) $ordered[$places[$n]] = $rows[$from];
        $rows = implode('', $ordered);
        tlschema();
        return $rows === '' ? '' : '<ul class="rz-wares rz-tavern-games">' . $rows . '</ul>';
    });
}

/**
 * The module a link of the old man's leads to, or ''.
 *
 * @param array<string, string> $made what private_addnav() left of the link
 */
function resurrection_tavern_game_of(array $made): string {
    $address = html_entity_decode((string)$made['link'], ENT_QUOTES, 'UTF-8');
    parse_str((string)parse_url($address, PHP_URL_QUERY), $query);
    return str_starts_with($address, 'runmodule.php?') && is_string($query['module'] ?? null) ? $query['module'] : '';
}

/** @param array<string, string> $made what private_addnav() left of the game's link */
function resurrection_tavern_game_row(array $made): string {
    $game = resurrection_tavern_game_of($made);
    $line = $note = '';
    if ($game === 'game_dice') {
        $name = translate_inline('Dice');
        $line = translate_inline('Keep a roll or pass, up to three times. Then he does. The higher die wins.');
        $note = translate_inline('You set the bet');
    } elseif ($game === 'game_stones') {
        $name = translate_inline('Stones');
        $line = translate_inline('He draws pairs from a bag. Take the like pairs or the unlike. More stones wins.');
        $note = translate_inline('You set the bet');
    } elseif ($game === 'game_fivesix') {
        $name = translate_inline('Five Sixes');
        $line = resurrection_shop_format('Roll five dice. Five sixes takes the pot, now %s gold. Four pays a tenth, three a twentieth.',
            [number_format((int)get_module_setting('jackpot', 'game_fivesix'))]);
        $note = resurrection_shop_format('%s gold', [number_format((int)get_module_setting('cost', 'game_fivesix'))]);
    } else {
        // A host's own game, which only adds a link.
        $name = trim((string)full_sanitize((string)$made['text']));
    }
    $play = (string)translate_inline('Play');
    $label = trim($play . ' ' . full_sanitize($name)) . ($note === '' ? '' : ', ' . full_sanitize($note));
    $button = (string)preg_replace_callback('/<(a|button)\b/', static fn (array $tag): string => $tag[0] . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"',
        resurrection_nav_tag($made, resurrection_shop_face($play, $note === '' ? '' : resurrection_plain_text($note)), 'button'), 1);
    return resurrection_shop_row(['name' => resurrection_plain_text($name), 'line' => resurrection_plain_text($line), 'side' => $made['button'] . $button]);
}

/**
 * The head of a game's page: its title, the strip for a picture, and "The Tavern" beside the title. The page allows the
 * game's own address, whether or not it has a button to press.
 */
function resurrection_tavern_game_page(string $title, string $return, string $url): void {
    page_header($title);
    addnav('', $url);
    resurrection_tavern_scene($return);
    rawoutput('<span class="rz-tavern-game" hidden></span>');
    resurrection_tavern_back(appendlink($return, 'op=tavern'));
}

/** "Other Games", a quiet link back to the old man. */
function resurrection_tavern_other_games(string $return): void {
    $url = appendlink($return, 'op=oldman');
    addnav('', $url);
    $words = resurrection_plain_text(translate_inline('Other Games'));
    rawoutput(resurrection_dead_place($url, 'O', static fn (string $href, string $keys, string $badge): string =>
        '<ul class="rz-also rz-else rz-tavern-else"><li><a href="' . $href . '"' . $keys . '>' . $badge . '<span>' . $words . '</span></a></li></ul>'));
}

/**
 * Why a bet cannot be taken, by what was typed and the purse: 'ask' for no number, 'purse' for more than the player has,
 * 'room' for a win the purse could not hold; null for one that can, and for a value no form of the game sends.
 */
function resurrection_tavern_bet_problem(mixed $typed, int $gold): ?string {
    if ($typed === null) return 'ask';
    if (!is_string($typed)) return null;
    if ($gold <= 0) return 'purse';
    if (preg_match('/\A[1-9][0-9]*\z/', $typed) !== 1) return 'ask';
    if (strlen($typed) > 10 || (int)$typed > $gold) return 'purse';
    return (int)$typed > 2147483647 - $gold ? 'room' : null;
}

/** 1.1.2's words for a purse with no gold, in place of the box. */
function resurrection_tavern_empty(): void {
    resurrection_tavern_story([
        resurrection_tavern_line("`3The old man reaches out with his stick and pokes your coin purse.  \"`!Empty?!?!  How can you bet with no money??`3\" he shouts."),
        resurrection_tavern_line('With that, he turns back to his dice, apparently having already forgotten his anger.'),
    ]);
}

/** 1.1.2's words for a bet of more than the player has, whole. */
function resurrection_tavern_purse(string $typed, int $gold): void {
    resurrection_tavern_story([
        resurrection_tavern_line('`3The old man reaches out with his stick and pokes your coin purse.'),
        resurrection_tavern_line("\"`!I don't believe you have `^%s`! gold!`3\" he declares.`n`n", [$typed]),
        resurrection_tavern_line('Desperate to really show him good, you open up your purse and spill out its contents: `^%s`3 gold.`n`n', [$gold]),
        resurrection_tavern_line("Embarrassed, you think you'll head back to the tavern."),
    ]);
}

/**
 * The box for a bet, "Your Bet" with what the player has beside it, and what sends it: $inline beside the box, $under
 * below. $why, plain text, marks the box and says under it what is wrong.
 */
function resurrection_tavern_bet_box(string $url, string $fields, string $typed, string $why, int $gold, string $inline = '', string $under = ''): void {
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    addnav('', $url);
    rawoutput('<form method="POST" action="' . $escape($url) . '" class="rz-bet">' . $fields
        . '<div class="rz-bet-head"><label for="rz-bet">' . resurrection_plain_text(translate_inline('Your Bet')) . '</label> <span id="rz-bet-have">'
        . resurrection_plain_text(resurrection_shop_format('You have %s gold', [number_format($gold)])) . '</span></div>'
        . '<div class="rz-bet-row"><input id="rz-bet" name="bet" type="text" inputmode="numeric" autocomplete="off" maxlength="20" value="' . $escape(mb_substr($typed, 0, 20, 'UTF-8')) . '"'
        . ($why === '' ? '' : ' aria-invalid="true" aria-describedby="rz-bet-why"') . '>' . $inline . '</div>'
        . ($why === '' ? '' : '<p class="rz-bet-why" id="rz-bet-why">' . resurrection_plain_text($why) . '</p>')
        . $under . '</form>');
}

/** One of a game's buttons, sent once: $name and $value go with it, $words resurrection_next_words()'s. */
function resurrection_tavern_button(string $name, string $value, string $words, string $key, bool $primary, string $described = ''): string {
    resurrection_hold_key($key);
    return '<button type="submit" name="' . $name . '" value="' . $value . '" class="' . resurrection_button_class($primary) . '"' . resurrection_button_key($key)
        . resurrection_button_once() . ($described === '' ? '' : ' aria-describedby="' . $described . '"') . '>' . $words . '</button>';
}

/** A die, drawn here; to a screen reader it is its number. */
function resurrection_tavern_die(int $value, string $class = ''): string {
    $at = [
        1 => [[44, 44]], 2 => [[22, 22], [66, 66]], 3 => [[22, 22], [44, 44], [66, 66]], 4 => [[22, 22], [22, 66], [66, 22], [66, 66]],
        5 => [[22, 22], [22, 66], [44, 44], [66, 22], [66, 66]], 6 => [[22, 22], [22, 44], [22, 66], [66, 22], [66, 44], [66, 66]],
    ];
    $pips = '';
    foreach ($at[$value] ?? [] as [$x, $y]) $pips .= '<circle class="rz-die-pip" cx="' . $x . '" cy="' . $y . '" r="7.5"/>';
    return '<svg class="rz-die' . ($class === '' ? '' : ' ' . $class) . '" viewBox="0 0 88 88" width="88" height="88" role="img" aria-label="' . $value . '" focusable="false">'
        . '<rect class="rz-die-face" x="3" y="3" width="82" height="82" rx="14"/>' . $pips . '</svg>';
}

/** The old man's die before he has rolled. */
function resurrection_tavern_no_die(): string {
    return '<span class="rz-nodie" aria-hidden="true">?</span>';
}

/**
 * The table of a game of dice: the player's die and the old man's, each with what it says and one line more.
 *
 * @param array{0: string, 1: string, 2: string} $mine [die, words, note], die as HTML, the rest plain text, translated
 * @param array{0: string, 1: string, 2: string} $his
 */
function resurrection_tavern_table(array $mine, array $his): void {
    $seat = static fn (array $who, string $class): string => '<div class="rz-seat' . $class . '">' . $who[0] . '<p><b>' . resurrection_plain_text($who[1]) . '</b>'
        . ($who[2] === '' ? '' : ' <span>' . resurrection_plain_text($who[2]) . '</span>') . '</p></div>';
    rawoutput('<div class="rz-dicetable">' . $seat($mine, ' rz-seat-you') . $seat($his, '') . '</div>');
}

/** "For 200 gold", with the id a button that plays for it names. */
function resurrection_tavern_stake(int $gold): void {
    $format = htmlspecialchars(full_sanitize((string)translate_inline('For %s gold')), ENT_QUOTES, 'UTF-8');
    rawoutput('<p class="rz-stake" id="rz-stake">' . (string)\Resurrection\Compatibility\LegacySprintf::format($format, ['<b>' . number_format($gold) . '</b>']) . '</p>');
}

/** The buttons of a game in progress, where Fight and Run stand on a phone. */
function resurrection_tavern_choices(string $url, string $fields, string $buttons): void {
    addnav('', $url);
    rawoutput('<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="rz-tavern-choices">' . $fields . '<div class="rz-fightbar rz-cavebar">' . $buttons . '</div></form>');
}

/**
 * The pair he drew, its colors in words, and whose it is.
 *
 * @param list<string> $pair 'red' or 'blue', twice
 */
function resurrection_tavern_pair(array $pair, bool $yours): void {
    $names = ['red' => translate_inline('Red'), 'blue' => translate_inline('Blue')];
    $stones = '';
    foreach ($pair as $color) $stones .= '<span class="rz-stone rz-stone-' . ($color === 'red' ? 'red' : 'blue') . '">' . resurrection_plain_text($names[$color] ?? $color) . '</span>';
    $like = $pair[0] === $pair[1];
    $whose = translate_inline($like ? ($yours ? 'A like pair. Yours.' : 'A like pair. His.') : ($yours ? 'An unlike pair. Yours.' : 'An unlike pair. His.'));
    rawoutput('<div class="rz-stones"><p>' . resurrection_plain_text(translate_inline('He draws')) . '</p><div>' . $stones . '</div><p><b>' . resurrection_plain_text($whose) . '</b></p></div>');
}

/** Your stones, his, and what is left in the bag. */
function resurrection_tavern_piles(int $mine, int $his, int $red, int $blue): void {
    $tile = static fn (string $words, int $number): string => '<div><dt>' . resurrection_plain_text($words) . '</dt><dd>' . $number . '</dd></div>';
    rawoutput('<dl class="rz-facts rz-facts-three">' . $tile(translate_inline('Your stones'), $mine) . $tile(translate_inline('His stones'), $his)
        . $tile(resurrection_shop_format('In the bag: %s red, %s blue', [$red, $blue]), $red + $blue) . '</dl>');
}

// ---------------------------------------------------------------------------------------------------------------------
// The barman.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The box a name is asked for in, under its heading once something has been asked.
 */
function resurrection_tavern_name_box(string $url, string $typed, bool $again, bool $focus): void {
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if ($again) rawoutput('<h2 class="rz-wares-head">' . resurrection_plain_text(translate_inline('Ask About Someone Else')) . '</h2>');
    addnav('', $url);
    rawoutput('<form method="POST" action="' . $escape($url) . '" class="rz-bankform rz-enemy-find"><div class="rz-field"><label for="name">' . resurrection_plain_text(translate_inline('Name'))
        . '</label><input id="name" name="name" type="text" autocomplete="off" value="' . $escape($typed) . '"></div><button type="submit" class="' . resurrection_button_class() . '">'
        . resurrection_plain_text(translate_inline('Find')) . '</button></form>');
    if ($focus) rawoutput(resurrection_focus_marker('name'));
}

/**
 * Who he found, a row each, with "Ask" over its price: one press buys. The rows share one token, bound to what stands on
 * the page; the name comes with the press.
 *
 * @param list<array<string,mixed>> $people acctid, name, race, level and login
 */
function resurrection_tavern_people(array $people, string $from, string $context): void {
    $rows = [];
    $ask = (string)translate_inline('Ask');
    $price = resurrection_shop_format('%s gold', [100]);
    foreach ($people as $person) {
        $url = $from . 'op=bartender&what=enemies&who=' . rawurlencode((string)$person['login']);
        $do = '';
        if (!resurrection_player_is_me((int)$person['acctid']) && !is_blocked($url)) {
            addnav('', $url);
            $label = resurrection_shop_format('Ask about %s', [trim((string)full_sanitize((string)$person['name']))]) . ', ' . $price;
            $do = '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . resurrection_action_fields('darkhorse_information', $context)
                . '<button type="submit" class="' . resurrection_button_class() . '"' . resurrection_button_once() . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '">' . resurrection_plain_text($ask) . ' <small>' . resurrection_plain_text($price) . '</small></button></form>';
        }
        $rows[] = resurrection_player_row(['acctid' => $person['acctid'], 'name' => $person['name'], 'race' => $person['race'],
            'line' => [resurrection_player_level($person['level'], $person['race'])], 'do' => $do]);
    }
    if ($rows !== []) rawoutput('<div class="rz-tavern-people">' . resurrection_player_rows($rows) . '</div>');
}

/**
 * What he knows of one player: the portrait, the name, "Level 9 Elf" and six tiles.
 *
 * @param array<string,mixed> $row the account's, as the adjuststats hook gave it
 */
function resurrection_tavern_known(array $row): void {
    $art = resurrection_comment_portrait((int)$row['acctid'], (string)($row['race'] ?? ''));
    $portrait = $art === null ? '<span class="rz-who-none" aria-hidden="true"></span>'
        : '<img class="rz-from-img" src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="' . $art['width'] . '" height="' . $art['height'] . '">';
    $tile = static fn (string $words, mixed $value, bool $number = false): string => '<div><dt>' . resurrection_plain_text(translate_inline($words)) . '</dt><dd>'
        . ($number ? resurrection_plain_text(resurrection_shop_number($value)) : resurrection_comment_markup((string)$value)) . '</dd></div>';
    rawoutput('<div class="rz-from rz-enemy">' . $portrait . '<p><b>' . resurrection_comment_markup((string)$row['name']) . '</b> <span>'
        . resurrection_plain_text(resurrection_player_level($row['level'], $row['race'])) . '</span></p></div>'
        . '<dl class="rz-facts">' . $tile('Hit points', $row['maxhitpoints'], true) . $tile('Gold on hand', $row['gold'], true) . $tile('Attack', $row['attack'], true)
        . $tile('Defense', $row['defense'], true) . $tile('Weapon', $row['weapon']) . $tile('Armor', $row['armor']) . '</dl>');
}
