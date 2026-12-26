<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// Presentation only. All allocation authority is in dragon_points.php.
require_once __DIR__ . '/../shop_view.php';
require_once __DIR__ . '/../../src/Ui/Art.php';
/**
 * Dragon Points (Maintenance task 63, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Dragon Points"): a row for
 * each kind, with what it does and how often it was chosen; with one point each row is a press, with several each has a
 * number and one button spends them together. The form is made last, of the player as the page saves them.
 */

/** The four kinds of the game, in the order shown: its icon, its words here and 1.1.2's label. */
const RESURRECTION_DRAGON_KINDS = [
    'hp' => ['hitpoints', '+5 Hit Points', 'Max Hitpoints + 5'],
    'ff' => ['turns', '+1 Forest Fight', 'Forest Fights + 1'],
    'at' => ['attack', '+1 Attack', 'Attack + 1'],
    'de' => ['defense', '+1 Defense', 'Defense + 1'],
];

/**
 * A kind's words: the new ones for one of the game's kinds as the game has it, else its label as the module or a host's
 * translation has it. Plain text.
 */
function resurrection_dragon_point_label(string $type, string $label): string {
    $known = RESURRECTION_DRAGON_KINDS[$type] ?? null;
    $had = (string)translate_inline($label);
    if ($known === null || $label !== $known[2]) return trim(full_sanitize($had));
    $said = (string)translate_inline($known[1]);
    // A host who has translated the old words and not yet the new ones sees the old.
    return trim(full_sanitize($said === $known[1] && $had !== $label ? $had : $said));
}

/**
 * The points left to spend as the account's own numbers hold them (a buff counts in none of them).
 *
 * @return array{maxhitpoints: int, attack: int, defense: int}
 */
function resurrection_dragon_point_numbers(): array {
    global $session;
    restore_buff_fields();
    $numbers = ['maxhitpoints'=>(int)$session['user']['maxhitpoints'], 'attack'=>(int)$session['user']['attack'],
        'defense'=>(int)$session['user']['defense']];
    calculate_buff_fields();
    return $numbers;
}

/**
 * The token's context of the player as this page saves them: its numbers as the account's columns hold them.
 *
 * @param array{desc:array<string,string>,buy:array<string,bool>} $schema
 */
function resurrection_dragon_point_saved_context(array $schema): string {
    global $session;
    restore_buff_fields();
    foreach (['maxhitpoints', 'attack', 'defense', 'dragonkills'] as $key) {
        if (is_float($session['user'][$key])) $session['user'][$key] = (int)round($session['user'][$key]);
    }
    return resurrection_dragon_point_context($schema);
}

/** "1 dragon point", "4 dragon points". */
function resurrection_dragon_points_count(int $points): string {
    return $points === 1 ? (string)translate_inline('1 dragon point') : resurrection_shop_format('%s dragon points', [number_format($points)]);
}

/**
 * A new text with HTML values: translated, its codes dropped, escaped, then the values put in.
 *
 * @param list<string> $values
 */
function resurrection_dragon_points_html(string $text, array $values): string {
    $format = htmlspecialchars(full_sanitize((string)translate_inline($text)), ENT_QUOTES, 'UTF-8');
    return (string)\Resurrection\Compatibility\LegacySprintf::format($format, $values);
}

/**
 * The rows: the game's four kinds first, then a module's, then the spends the game does not know.
 *
 * @param array{desc:array<string,string>,buy:array<string,bool>} $schema
 * @param array<string,mixed> $sent a bulk form's numbers as they were sent
 * @param ?string $context the one-point forms' token is bound to it
 */
function resurrection_dragon_point_rows(array $schema, int $unspent, array $sent, ?string $context, string $url): string {
    global $session;
    $numbers = resurrection_dragon_point_numbers();
    $chosen = array_fill_keys(array_keys($schema['desc']), 0);
    foreach ($session['user']['dragonpoints'] as $type) $chosen[isset($chosen[$type]) ? $type : 'unknown']++;
    $types = array_keys($schema['desc']);
    $order = [...array_values(array_intersect(array_keys(RESURRECTION_DRAGON_KINDS), $types)),
        ...array_values(array_diff($types, array_keys(RESURRECTION_DRAGON_KINDS), ['unknown'])), 'unknown'];
    $rows = [];
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    foreach ($order as $type) {
        if ($type === 'unknown' && $chosen[$type] === 0) continue;
        $buyable = !empty($schema['buy'][$type]);
        $label = resurrection_dragon_point_label($type, $schema['desc'][$type]);
        $about = [];
        if ($buyable) {
            if ($type === 'ff') $about[] = resurrection_plain_text(translate_inline('Every day, from today'));
            elseif (isset(RESURRECTION_DRAGON_KINDS[$type])) {
                [$field, $step] = ['hp'=>['maxhitpoints', 5], 'at'=>['attack', 1], 'de'=>['defense', 1]][$type];
                $about[] = resurrection_plain_text(resurrection_shop_format('%s becomes %s', [number_format($numbers[$field]), number_format($numbers[$field] + $step)]));
            }
        }
        $times = $chosen[$type];
        $about[] = resurrection_plain_text($times === 0 ? translate_inline('Not chosen yet') : ($times === 1 ? translate_inline('Chosen once before')
            : resurrection_shop_format('Chosen %s times before', [number_format($times)])));
        $icon = \Resurrection\Ui\Art::icon(RESURRECTION_DRAGON_KINDS[$type][0] ?? '');
        $art = $icon === null ? '<span class="rz-point-icon"></span>' : '<img class="rz-point-icon" src="' . $escape($icon['src']) . '" alt="" width="32" height="32">';
        $id = 'dk-' . $type;
        $name = $escape($label);
        $side = '';
        if ($buyable && $unspent === 1 && $context !== null) {
            $side = '<form method="POST" action="' . $escape($url) . '">' . resurrection_action_fields('dragon-points', $context)
                . '<input type="hidden" name="allocation" value="single"><input type="hidden" name="type" value="' . $escape($type) . '">'
                . '<button class="' . resurrection_button_class() . '"' . resurrection_button_once() . ' aria-label="'
                . $escape(resurrection_shop_label((string)translate_inline('Choose'), $label, resurrection_dragon_points_count(1))) . '">'
                . resurrection_plain_text(translate_inline('Choose')) . '</button></form>';
        } elseif ($buyable && $unspent > 1) {
            $name = '<label for="' . $escape($id) . '">' . $name . '</label>';
            $value = is_string($sent[$type] ?? null) ? $sent[$type] : '0';
            $side = '<input class="rz-point-set" id="' . $escape($id) . '" name="' . $escape($type) . '" type="number" min="0" max="' . $unspent
                . '" step="1" value="' . $escape($value) . '" required aria-describedby="' . $escape($id) . '-about">';
        }
        $rows[] = resurrection_shop_row(['art'=>$art, 'name'=>$name, 'line'=>'<span id="' . $escape($id) . '-about">' . implode('<br>', $about) . '</span>',
            'side'=>$side]);
    }
    return $rows === [] ? '' : '<ul class="rz-wares rz-points">' . implode('', $rows) . '</ul>';
}

/**
 * The form, or one a row, of the player as the page saves them.
 *
 * @param array{desc:array<string,string>,buy:array<string,bool>} $schema
 * @param array<string,mixed> $sent
 */
function resurrection_dragon_point_forms(array $schema, int $unspent, array $sent, string $url): string {
    try { $context = resurrection_dragon_point_saved_context($schema); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); return ''; }
    if ($unspent === 1) return resurrection_dragon_point_rows($schema, $unspent, $sent, $context, $url);
    // The points-left counter (assets/ui/behaviors.js).
    $counter = static fn (string $text): string => htmlspecialchars(full_sanitize($text), ENT_QUOTES, 'UTF-8');
    return '<form id="dkForm" method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" data-rz-points-left="' . $unspent
        . '" data-rz-points-target="amtLeft" data-rz-points-text="' . $counter((string)translate_inline('%s left to place.'))
        . '" data-rz-points-done="' . $counter(resurrection_shop_format('All %s placed. They are spent together.', [number_format($unspent)]))
        . '" data-rz-points-over="' . $counter((string)translate_inline('%s too many.')) . '">'
        . resurrection_action_fields('dragon-points', $context) . '<input type="hidden" name="allocation" value="bulk">'
        . resurrection_dragon_point_rows($schema, $unspent, $sent, null, $url)
        . '<div class="rz-daybar rz-spend"><button class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>'
        . resurrection_plain_text(resurrection_shop_format('Spend %s Points', [number_format($unspent)]))
        . '</button><span class="rz-hint" id="amtLeft" aria-live="polite">' . resurrection_plain_text(translate_inline('They are spent together.'))
        . '</span></div></form>';
}

/**
 * The page. $placed is a total sent that was not the points there are: the form comes back as it was sent, with what is
 * wrong on top, and status 400.
 *
 * @param array{desc:array<string,string>,buy:array<string,bool>} $schema
 * @param array<string,mixed> $sent
 */
function resurrection_dragon_points_page(array $schema, int $unspent, string $url, array $sent = [], ?int $placed = null): never {
    if ($placed !== null) http_response_code(400);
    page_header('Dragon Points');
    addnav('', $url);
    if ($placed !== null) {
        rawoutput('<div class="rz-refused" role="alert">' . resurrection_plain_text(resurrection_shop_format(
            'You placed %s of your %s points. Nothing was changed.', [number_format($placed), number_format($unspent)])) . '</div>');
    }
    // The page is tight where the window is low: the rows stand on the first screen (assets/ui/resurrection.css).
    rawoutput('<span class="rz-tight" hidden></span>');
    rawoutput('<p class="rz-lead">' . (string)tlbutton_clear() . resurrection_dragon_points_html(
        'You have %s to spend. You earn one each time you slay the dragon, and what you choose is permanent.',
        ['<b>' . htmlspecialchars(resurrection_dragon_points_count($unspent), ENT_QUOTES, 'UTF-8') . '</b>']) . '</p>');
    rawoutput(resurrection_made_last(static function (): void {},
        static fn (): string => resurrection_dragon_point_forms($schema, $unspent, $sent, $url)));
    page_footer();
    exit;
}
