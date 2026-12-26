<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/graveyard_view.php';
require_once __DIR__ . '/dragon_combat.php';
/**
 * The pages of the Green Dragon (Maintenance task 63, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The pages of
 * the Green Dragon"): her cave, her fight's forms, her fall, yours, and what she says. The route (lib/dragon_combat.php, and
 * the forest's for the cave) decides and writes; this draws. The game's lines stand in the text color, a name in its own.
 * The markup is this file's, not the template's, so that a host's own copy of an older template has it too.
 */

/**
 * Story lines told in paragraphs: an empty line of 1.1.2's (`n`n) ends one. Nothing with no words.
 *
 * @param list<string> $lines resurrection_dead_line()'s
 */
function resurrection_dragon_tale(array $lines, string $class = 'rz-tale'): string {
    $buttons = (string)tlbutton_clear();
    $html = '';
    foreach (preg_split('/(?:`n[ \t\r\n]*){2,}/', implode("\n", $lines)) ?: [] as $paragraph) {
        $paragraph = resurrection_shop_trim($paragraph);
        if ($paragraph !== '') $html .= '<p>' . resurrection_appoencode_closed($paragraph) . '</p>';
    }
    return $html === '' ? '' : '<div class="' . $class . '">' . $buttons . $html . '</div>';
}

// ---------------------------------------------------------------------------------------------------------------------
// The forms: made last, bound to the player as the page saves them.
// ---------------------------------------------------------------------------------------------------------------------

/** resurrection_dragon_context() of the player as the page saves them (resurrection_combat_as_saved()). */
function resurrection_dragon_saved_context(): string {
    resurrection_combat_as_saved();
    return resurrection_dragon_context();
}

/**
 * A Dragon form's markup, made last. A form that cannot be bound leaves the rest of the page standing.
 *
 * @param callable(): string $context what its token is bound to
 * @param string $extra its own hidden fields; $button its <button>, both HTML
 */
function resurrection_dragon_made(string $url, string $scope, callable $context, string $extra, string $button): string {
    return resurrection_made_last(static function (): void {}, static function () use ($url, $scope, $context, $extra, $button): string {
        try { $bound = (string)$context(); }
        catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); return ''; }
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . resurrection_action_fields($scope, $bound)
            . $extra . $button . '</form>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The cave.
// ---------------------------------------------------------------------------------------------------------------------

/** 1.1.2's approach to the cave, whole, in the page's text color; the one waiting at the inn keeps their own. */
function resurrection_dragon_cave_story(): string {
    require_once __DIR__ . '/partner.php';
    return resurrection_dragon_tale([
        resurrection_dead_line("`\$You approach the blackened entrance of a cave deep in the forest, though the trees are scorched to stumps for a hundred yards all around."),
        resurrection_dead_line("A thin tendril of smoke escapes the roof of the cave's entrance, and is whisked away by a suddenly cold and brisk wind."),
        resurrection_dead_line("The mouth of the cave lies up a dozen feet from the forest floor, set in the side of a cliff, with debris making a conical ramp to the opening."),
        resurrection_dead_line("Stalactites and stalagmites near the entrance trigger your imagination to inspire thoughts that the opening is really the mouth of a great leech.`n`n"),
        resurrection_dead_line("You cautiously approach the entrance of the cave, and as you do, you hear, or perhaps feel a deep rumble that lasts thirty seconds or so, before silencing to a breeze of sulfur-air which wafts out of the cave."),
        resurrection_dead_line("The sound starts again, and stops again in a regular rhythm.`n`n"),
        resurrection_dead_line("You clamber up the debris pile leading to the mouth of the cave, your feet crunching on the apparent remains of previous heroes, or perhaps hors d'oeuvres.`n`n"),
        resurrection_dead_line("Every instinct in your body wants to run, and run quickly, back to the warm inn, and the even warmer %s`\$.", [get_partner()]),
        resurrection_dead_line("What do you do?`0"),
    ], 'rz-tale rz-cavetale');
}

/**
 * The two ways from the cave's entrance, each one press: in, a POST that starts the fight, or away, a POST that flees to the
 * inn. On a phone they stand where Fight and Run do. Both are made last; the flight offered when the cave was shown is
 * offered again of the player as saved, so that the first press works whatever else the page changed. GET keeps both
 * addresses, each with its button: a refused press, a new sign-in and an old link lead there.
 */
function resurrection_dragon_cave_ways(): string {
    $begin = 'dragon.php?op=begin';
    $flee = 'inn.php?op=fleedragon';
    $enter = translate_inline('Enter the Cave');
    $away = translate_inline('Run Away Like a Baby');
    return resurrection_made_last(static function () use ($begin, $flee): void {
        foreach (['dragon.php' => null, $begin => 'E', $flee => 'R'] as $link => $key) {
            if (is_blocked($link)) continue;
            addnav('', $link);
            if ($key !== null) resurrection_hold_key($key);
        }
    }, static function () use ($begin, $flee, $enter, $away): string {
        global $session;
        try {
            $context = resurrection_dragon_saved_context();
            resurrection_inn_flee_offer();
            $price = (int)$session['user']['charm'] > 0 ? translate_inline('1 charm') : '';
            $ways = '';
            if (!is_blocked($begin) && !empty($session['allowednavs'][$begin])) {
                $ways .= '<form method="POST" action="' . $begin . '">' . resurrection_action_fields('dragon-begin', $context)
                    . '<button class="' . resurrection_button_class(true) . '"' . resurrection_button_key('E') . resurrection_button_once() . '>'
                    . resurrection_plain_text($enter) . '</button></form>';
            }
            if (!is_blocked($flee) && !empty($session['allowednavs'][$flee])) {
                $label = $price === '' ? trim(full_sanitize($away)) : resurrection_dead_label($away, $price);
                $ways .= '<form method="POST" action="' . $flee . '">' . resurrection_action_fields('inn-fleedragon', resurrection_inn_flee_context())
                    . '<button class="' . resurrection_button_class() . '"' . resurrection_button_key('R') . resurrection_button_once()
                    . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
                    . resurrection_next_words($away, $price) . '</button></form>';
            }
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
            return '';
        } finally {
            restore_buff_fields();
        }
        return $ways === '' ? '' : '<div class="rz-fightbar rz-cavebar">' . $ways . '</div>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The fight.
// ---------------------------------------------------------------------------------------------------------------------

/** The story of the cave's inside, whole: where the fight is about to begin, and on the first page of one begun. */
function resurrection_dragon_inside(): string {
    return resurrection_dragon_tale([
        resurrection_dead_line('`$Fighting down every urge to flee, you cautiously enter the cave entrance, intent on catching the great green dragon sleeping, so that you might slay it with a minimum of pain.'),
        resurrection_dead_line('Sadly, this is not to be the case, for as you round a corner within the cave you discover the great beast sitting on its haunches on a huge pile of gold, picking its teeth with a rib.'),
    ], 'rz-daystory rz-cavetale');
}

/** The one thing to know while the fight goes on: there is no way out of it. Last on every page of the fight. */
function resurrection_dragon_tail(): string {
    return resurrection_dead_story([resurrection_dead_line("The creature's tail blocks the only exit to its lair!")], 'rz-daystory rz-lair-exit');
}

/** After the fight's screen: the story of the cave's inside on a fight's first page, then the tail line. */
function resurrection_dragon_after(bool $begun): void {
    resurrection_battle_close();
    if ($begun) rawoutput(resurrection_dragon_inside());
    rawoutput(resurrection_dragon_tail());
}

// ---------------------------------------------------------------------------------------------------------------------
// Her fall.
// ---------------------------------------------------------------------------------------------------------------------

/** "You Have Slain the Green Dragon!": the headline of her fall, as the answer's, plain. */
function resurrection_dragon_fall_headline(): string {
    return (string)translate_inline('You Have Slain the Green Dragon!');
}

/**
 * Her final blow, in the game's words, and the land's joy.
 *
 * @return list<string>
 */
function resurrection_dragon_fall_lines(): array {
    return [
        resurrection_dead_line('`&With a mighty final blow, `@The Green Dragon`& lets out a tremendous bellow and falls at your feet, dead at last.'),
        resurrection_dead_line('All across the land, people rejoice!'),
    ];
}

/** "Go Closer", the one way on from her fall: one POST, gold, made last. */
function resurrection_dragon_closer(): string {
    $url = 'dragon.php?op=prologue1';
    if (is_blocked($url)) return '';
    addnav('', $url);
    $said = translate_inline('Go Closer');
    return '<div class="rz-next rz-next-ways">' . resurrection_dragon_made($url, 'dragon-prologue1', 'resurrection_dragon_saved_context', '',
        '<button class="' . resurrection_button_class(true) . '"' . resurrection_button_key('C') . resurrection_button_once() . '>'
        . resurrection_plain_text($said) . '</button>') . '</div>';
}

/** Her fall by GET (a reload, a refusal's way): the same answer and the same button. */
function resurrection_dragon_fall_page(): void {
    resurrection_answer(resurrection_dragon_fall_headline(), resurrection_dragon_fall_lines());
    resurrection_answer_opens();
    rawoutput(resurrection_dragon_closer());
}

// ---------------------------------------------------------------------------------------------------------------------
// What she says.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The speech page, of what resurrection_dragon_complete() printed and read (lib/dragon_outcomes.php): "Victory!", the whole
 * tale, what the dragonkilltext hook printed, the answer with what the kill gave and what you keep, then the news.
 *
 * @param array<string, mixed> $kill
 */
function resurrection_dragon_speech_page(array $kill): void {
    global $session;
    page_header('Victory!');
    if ($kill['flawless']) {
        rawoutput('<p class="rz-flawless">' . resurrection_plain_text(trim(full_sanitize((string)translate_inline('`b`c`&~~ Flawless Fight ~~`0`c`b`n`n')))) . '</p>');
    }
    // One tale, unless a hook of the reset printed between its two halves.
    if ($kill['between'] === '') rawoutput(resurrection_dragon_tale([...$kill['tale'], '`n`n', ...$kill['woke']]));
    else {
        rawoutput(resurrection_dragon_tale($kill['tale']));
        rawoutput(resurrection_dead_module($kill['between']));
        rawoutput(resurrection_dragon_tale($kill['woke']));
    }
    rawoutput(resurrection_dead_module($kill['heard']));

    $lines = array_map('resurrection_appoencode_closed', $kill['lines']);
    if ($kill['granted'] !== '') $lines[] = $kill['granted'];
    $gained = $kill['gained'];
    $gains = [];
    if ($gained['points'] !== 0) $gains[] = ['experience', number_format($gained['points']), translate_inline($gained['points'] === 1 ? 'dragon point' : 'dragon points')];
    $gains[] = ['hitpoints', number_format($gained['hitpoints']), translate_inline($gained['hitpoints'] === 1 ? 'hit point' : 'hit points')];
    $gains[] = ['gold', number_format($gained['gold']), translate_inline('gold to start')];
    if ($gained['charm'] !== 0) $gains[] = ['spirits', resurrection_dragon_signed($gained['charm']), translate_inline('charm')];
    if ($gained['gems'] > 0) $gains[] = ['gems', '+' . number_format($gained['gems']), translate_inline($gained['gems'] === 1 ? 'gem' : 'gems')];
    rawoutput((string)tlbutton_clear() . resurrection_answer_html(
        [[sprintf_translate('You Are Now Known as %s!', $session['user']['name']), $lines]], $gains, false, resurrection_dragon_kept($kill['kept'])));
    resurrection_answer_opens();
    rawoutput(resurrection_next_links([['news.php', 'I', translate_inline('It Is a New Day'), '']]));
}

/** A change with its sign, as the answer's numbers show it. */
function resurrection_dragon_signed(int $change): string {
    return ($change < 0 ? "\u{2212}" : '+') . number_format(abs($change));
}

/**
 * "You keep your 18 gems, your mount and your clan.": only what is true for this player; nothing with nothing kept.
 *
 * @param array{gems: int, mount: bool, clan: bool} $kept
 */
function resurrection_dragon_kept(array $kept): string {
    $parts = [];
    if ($kept['gems'] === 1) $parts[] = translate_inline('your gem');
    elseif ($kept['gems'] > 1) $parts[] = resurrection_shop_format('your %s gems', [number_format($kept['gems'])]);
    if ($kept['mount']) $parts[] = translate_inline('your mount');
    if ($kept['clan']) $parts[] = translate_inline('your clan');
    if ($parts === []) return '';
    $last = array_pop($parts);
    $what = $parts === [] ? $last : resurrection_shop_format('%s and %s', [implode(', ', $parts), $last]);
    return '<p class="rz-keep">' . resurrection_plain_text(resurrection_shop_format('You keep %s.', [$what])) . '</p>';
}
