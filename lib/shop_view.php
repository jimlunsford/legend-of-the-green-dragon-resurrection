<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/village_map.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/../src/Ui/Art.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
/**
 * The shops (Maintenance task 58, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The shops' card and row"): what
 * the weapon shop, the armor shop, the stables and the camp share. A page shows what the player has (the card), then what
 * is for sale (a row each, one function makes it), then the story. A press is answered at the top, and a press that was
 * refused because something changed says why. The markup is this file's, not the template's, so that a host's own copy of an
 * older template has it too.
 */

/** A name from the game's or a host's data, with its own colors, its HTML escaped, and the holiday's words as a page shows it. */
function resurrection_shop_name(string $name): string {
    return resurrection_appoencode_closed(holidayize($name, 'output'));
}

/** A line about a row or a card, plain text with no codes, escaped. */
function resurrection_shop_plain(string $text): string {
    return resurrection_plain_text(holidayize($text, 'output'));
}

/**
 * The game's words as output() would say them: translated in the current namespace, their values in place, with their
 * color codes. $values are output()'s.
 *
 * @param list<mixed> $values
 */
function resurrection_shop_words(string $said, array $values = []): string {
    $words = (string)translate($said);
    if ($values !== []) $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $values);
    return holidayize($words, 'output');
}

/**
 * The words of a text that may be a list of lines, as 1.1.2 printed each: a line of a list is translated and its values put
 * in by sprintf_translate(), a text of one string by output()'s rule.
 *
 * @param string|array<array-key, mixed> $text
 * @return list<string> resurrection_shop_words()'s
 */
function resurrection_shop_lines(string|array $text): array {
    if (!is_array($text)) return [resurrection_shop_words($text)];
    return array_values(array_map(static fn (mixed $line): string => holidayize((string)sprintf_translate($line), 'output'), $text));
}

/** Words without the empty lines around them. */
function resurrection_shop_trim(string $words): string {
    return (string)preg_replace('/\A(?:`n|\s)+|(?:`n|\s)+\z/', '', $words);
}

/**
 * A story, whole, in the page's text color as the village has it: no color of its own, its lines and bold and italics as they
 * were. The translator's links stand before it. What $hook prints stands after it, in its place, with its own colors. $class
 * is the block's: the camp's and the surgeon's lines over their rows are not the story.
 *
 * @param list<string> $lines resurrection_shop_words()'s
 */
function resurrection_shop_story(array $lines, ?callable $hook = null, string $class = 'rz-shop-story'): string {
    $buttons = (string)tlbutton_pop();
    $words = resurrection_shop_trim(implode("\n", $lines));
    $html = $words === '' ? '' : resurrection_appoencode_closed(resurrection_village_plain($words));
    $heard = $hook === null ? '' : resurrection_village_heard($hook);
    if ($heard !== '') $html .= '<div class="rz-shop-module">' . $heard . '</div>';
    return $html === '' ? '' : '<div class="' . $class . '">' . $buttons . $html . '</div>';
}

/** A figure with its comma, as a page shows it; a module's half stays. */
function resurrection_shop_number(mixed $value): string {
    if (!is_numeric($value)) return (string)$value;
    $value = (float)$value;
    return floor($value) === $value ? number_format($value) : rtrim(rtrim(number_format($value, 2), '0'), '.');
}

/** "2,430 gold", "4 gems", "573 gold, 1 gem", or nothing: a price of nothing is not shown. */
function resurrection_shop_amounts(int $gold, int $gems = 0): string {
    $parts = [];
    if ($gold > 0) $parts[] = resurrection_shop_format('%s gold', [number_format($gold)]);
    if ($gems > 0) $parts[] = $gems === 1 ? translate_inline('1 gem') : resurrection_shop_format('%s gems', [number_format($gems)]);
    return implode(', ', $parts);
}

/** What is paid and what comes back: the price less the trade-in, "2 gems, 500 gold back" where each way has a part. */
function resurrection_shop_price(int $gold, int $gems = 0): string {
    $pay = resurrection_shop_amounts(max(0, $gold), max(0, $gems));
    $back = resurrection_shop_amounts(max(0, -$gold), max(0, -$gems));
    if ($back !== '') $back = resurrection_shop_format('%s back', [$back]);
    return implode(', ', array_filter([$pay, $back], static fn (string $part): bool => $part !== ''));
}

/** How short the player is: "840 short" where the price is in one money, "100 gold, 2 gems short" where it is in two. */
function resurrection_shop_missing(int $gold, int $gems, bool $both): string {
    $gold = max(0, $gold);
    $gems = max(0, $gems);
    if ($gold === 0 && $gems === 0) return '';
    if (!$both) return resurrection_shop_format('%s short', [number_format(max($gold, $gems))]);
    return resurrection_shop_format('%s short', [resurrection_shop_amounts($gold, $gems)]);
}

/**
 * A new text of the shops', translated in the page's namespace, its values in place.
 * @param list<mixed> $values
 */
function resurrection_shop_format(string $text, array $values): string {
    return (string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline($text), $values);
}

/** The words inside a button: what it does over its price, or alone. $price is HTML. */
function resurrection_shop_face(string $verb, string $price): string {
    return '<span>' . resurrection_plain_text($verb) . '</span>' . ($price === '' ? '' : ' <small>' . $price . '</small>');
}

/** What a button says to a screen reader: what it does, to what, and what it costs. Plain text. */
function resurrection_shop_label(string $verb, string $name, string $price): string {
    $label = $verb . ' ' . trim(full_sanitize($name));
    return $price === '' ? $label : $label . ', ' . trim(full_sanitize($price));
}

/**
 * A row's or the card's button that buys: the POST it was, with its one-use token and a scope of its own, sent once from a
 * page. It is made last (resurrection_made_last()), of the player as the page saves them, so that the first press works
 * whatever else the page changed; $context gives what the token is bound to. A blocked address has no button. $hidden is what
 * the button carries besides, a field each (the name it buys at the lodge, maintenance task 87).
 *
 * @param callable(): string $context
 * @param array<string, string> $hidden
 */
function resurrection_shop_form(string $url, string $scope, callable $context, string $face, string $label, string $class = '', array $hidden = []): string {
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $scope, $context, $face, $label, $class, $hidden): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        try {
            $bound = resurrection_shop_as_saved($context);
        } catch (Throwable $error) {
            // The rest of the page stands without it.
            \Resurrection\Http\FailureLog::record($error);
            return '';
        }
        $fields = '';
        foreach ($hidden as $name => $value) $fields .= '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="rz-buy">' . resurrection_action_fields($scope, $bound) . $fields
            . '<button type="submit" class="' . trim(resurrection_button_class() . ' ' . $class) . '"' . resurrection_button_once()
            . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $face . '</button></form>';
    });
}

/** What $bound gives of the player as this page saves them, which the next request reads (resurrection_forest_as_saved()). */
function resurrection_shop_as_saved(callable $bound): string {
    require_once __DIR__ . '/forest_combat.php';
    resurrection_forest_as_saved();
    // The next request reads its tokens with what the buffs lend on.
    calculate_buff_fields();
    try {
        return (string)$bound();
    } finally {
        restore_buff_fields();
    }
}

/** A button that leads on: a link, which the page allows. Blocked, it is not there. */
function resurrection_shop_link(string $url, string $face, string $label, string $class = ''): string {
    if (is_blocked($url)) return '';
    addnav('', $url);
    return '<a class="' . trim(resurrection_button_class() . ' ' . $class) . '" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" aria-label="'
        . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $face . '</a>';
}

/**
 * What stands where the button would for what cannot be bought: what it costs and how short the player is, in gray. With
 * $link it is a quiet link to that address. $price and $short are HTML.
 */
function resurrection_shop_short(string $price, string $short, ?string $link = null, string $label = ''): string {
    $inner = ($price === '' ? '' : '<b>' . $price . '</b> ') . ($short === '' ? '' : '<span>' . resurrection_plain_text($short) . '</span>');
    if ($link === null || is_blocked($link)) return '<p class="rz-short">' . $inner . '</p>';
    addnav('', $link);
    return '<a class="rz-short rz-short-link" href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" aria-label="'
        . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $inner . '</a>';
}

/**
 * One row for something for sale, or to heal: its name, one line about what it does, its description where it has one, and at
 * its right the button, or the words that stand in its place.
 *
 * - art: HTML, a picture before its words (a dragon point's icon), or ''.
 * - name: HTML, resurrection_shop_name()'s.
 * - line: HTML, the one line about it, or ''.
 * - more: HTML, its description, or ''.
 * - side: HTML, what stands at the row's end.
 * - far: it cannot be bought: its name is gray.
 *
 * @param array{art?: string, name: string, line?: string, more?: string, side: string, far?: bool} $what
 */
function resurrection_shop_row(array $what): string {
    $more = $what['more'] ?? '';
    $line = $what['line'] ?? '';
    return '<li class="rz-ware' . ($more === '' ? '' : ' rz-ware-tall') . (empty($what['far']) ? '' : ' rz-ware-far') . '">' . ($what['art'] ?? '') . '<div class="rz-ware-text"><b>' . $what['name'] . '</b>'
        . ($line === '' ? '' : '<p>' . $line . '</p>') . ($more === '' ? '' : '<p class="rz-ware-more">' . $more . '</p>') . '</div>' . $what['side'] . '</li>';
}

/** @param list<string> $rows resurrection_shop_row()'s */
function resurrection_shop_rows(array $rows): string {
    return $rows === [] ? '' : '<ul class="rz-wares">' . implode('', $rows) . '</ul>';
}

/** A heading over rows, plain text, already translated. */
function resurrection_shop_head(string $text): string {
    return '<h2 class="rz-wares-head">' . resurrection_shop_plain($text) . '</h2>';
}

/** A line in the page under or over what is for sale. $html is HTML. */
function resurrection_shop_note(string $html, string $class = 'rz-banknote'): string {
    return '<p class="' . $class . '">' . $html . '</p>';
}

/** Where gold is what is short on the page and there is gold in the bank, what is in it. */
function resurrection_shop_bank(bool $goldshort): string {
    global $session;
    $banked = (int)($session['user']['goldinbank'] ?? 0);
    if (!$goldshort || $banked <= 0) return '';
    return resurrection_shop_note(resurrection_plain_text(resurrection_shop_format('You have %s gold in the bank.', [number_format($banked)])));
}

/**
 * The card for what the player has: its icon, its name and one line about it, and beside them $aside, what they can spend or
 * do. $name and $line are HTML; $aside is HTML, or ''.
 */
function resurrection_shop_card(string $icon, string $name, string $line, string $aside): string {
    $art = \Resurrection\Ui\Art::icon($icon);
    return '<div class="rz-yours">' . ($art === null ? '' : '<img class="rz-yours-icon" src="' . htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="40" height="40">')
        . '<div class="rz-yours-text"><b>' . $name . '</b>' . ($line === '' ? '' : '<p>' . $line . '</p>') . '</div>' . $aside . '</div>';
}

/**
 * A press's answer at the top of the page (resurrection_answer_html()), after what the translator adds. $heard, what a hook
 * printed, stands before the lines; $after, what one printed that follows them (maintenance task 87), after them.
 * @param list<string> $lines
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_shop_answer(string $headline, array $lines, array $gains = [], bool $lost = false, string $heard = '', string $after = ''): void {
    rawoutput((string)tlbutton_pop());
    $said = array_filter(array_map('resurrection_shop_trim', $lines), static fn (string $line): bool => $line !== '');
    $html = array_values(array_map('resurrection_appoencode_closed', $said));
    // What a hook printed while the press was carried out stands first in the box, as it stood over the words.
    if ($heard !== '') array_unshift($html, $heard);
    if ($after !== '') $html[] = $after;
    rawoutput(resurrection_answer_html([[$headline, $html]], $gains, $lost));
    resurrection_answer_opens();
}

// ---------------------------------------------------------------------------------------------------------------------
// A press that is refused.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What a form is bound to, with the price its button said: the price stands before the hash of it all, so that a request for
 * something that is gone meanwhile can still be checked against the price the form showed (resurrection_shop_price_shown()).
 *
 * @param list<mixed> $state
 */
function resurrection_shop_context(string $price, array $state): string {
    return $price . '@' . hash('sha256', json_encode([...$state, $price], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The price this session's form of $scope showed, or '' with none. It is checked with the rest when the token is spent. */
function resurrection_shop_price_shown(string $scope): string {
    $context = $_SESSION['actions'][$scope]['context'] ?? null;
    return is_string($context) && str_contains($context, '@') ? substr($context, 0, strrpos($context, '@')) : '';
}

/**
 * Spend a shop form's one-use token, as resurrection_consume_action() does for a fight's form: the same checks in the same
 * order, the same page for a form sent twice, and the same 409. Only a refusal for which one of the game's reasons is true
 * now says that one: $why ends the request with it, or returns.
 *
 * @param callable(): void $why
 */
function resurrection_shop_consume(string $scope, string $context, callable $why): void {
    resurrection_require_post();
    resurrection_fight_form_again();
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null);
    } catch (DomainException) {
        $why();
        resurrection_refuse_action(409, 'Expired or repeated action.');
    }
    resurrection_fight_form_used((string)$_POST['action_token']);
}

/**
 * A refused press's reason on the small page: status 409, nothing changed, the game's own lines whole, and $way, [label,
 * address], back to the shop; null is the village. $title and $lines are already translated.
 *
 * @param list<string> $lines resurrection_shop_words()'s
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_shop_refuse(string $title, array $lines, ?array $way): never {
    $words = implode('`n`n', array_filter(array_map('resurrection_shop_trim', $lines), static fn (string $line): bool => $line !== ''));
    // Everything here is translated by now, and is not looked up again.
    tlschema('notranslate');
    resurrection_refuse_page(409, full_sanitize($words), $title, $words, $way);
}

// ---------------------------------------------------------------------------------------------------------------------
// An amount of gold typed (maintenance task 65's box for a bet, shared since task 66).
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A box for an amount of gold, with what the player has beside its label, what was typed still in it, and under it what is
 * wrong with that ($why) and then $under. $inline is what stands beside the box, its button. $label is already translated;
 * "You have %s gold" is translated here, in the page's namespace.
 */
function resurrection_amount_box(string $url, string $fields, string $typed, string $why, int $gold, string $inline, string $under, string $label, string $name, string $id): void {
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    addnav('', $url);
    rawoutput('<form method="POST" action="' . $escape($url) . '" class="rz-bet">' . $fields
        . '<div class="rz-bet-head"><label for="' . $id . '">' . resurrection_plain_text($label) . '</label> <span id="' . $id . '-have">'
        . resurrection_plain_text(resurrection_shop_format('You have %s gold', [number_format($gold)])) . '</span></div>'
        . '<div class="rz-bet-row"><input id="' . $id . '" name="' . $name . '" type="text" inputmode="numeric" autocomplete="off" maxlength="20" value="' . $escape(mb_substr($typed, 0, 20, 'UTF-8')) . '"'
        . ($why === '' ? '' : ' aria-invalid="true" aria-describedby="' . $id . '-why"') . '>' . $inline . '</div>'
        . ($why === '' ? '' : '<p class="rz-bet-why" id="' . $id . '-why">' . resurrection_plain_text($why) . '</p>')
        . $under . '</form>');
}
