<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * What just happened (Maintenance task 48; docs/UI-DESIGN-SPEC.md, "What just happened"): two small parts a page shows
 * once something has been done.
 *
 * - The done note, one line with a green edge: resurrection_done_note() shows it on this page, and
 *   resurrection_done_note_keep() keeps it for the player's next page, for an action that answers with a redirect.
 * - The answer, a box with the game's own lines and what they brought or cost: resurrection_answer().
 *
 * Both are read out by a screen reader when they appear (role="status").
 */

/** The done note's HTML: plain text, any color codes taken out, escaped. */
function resurrection_done_note_html(string $text): string {
    require_once __DIR__ . '/sanitize.php';
    $text = trim((string)full_sanitize($text));
    return $text === '' ? '' : '<p class="rz-donenote" role="status">' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>\n";
}

/** Show the done note here, now. $text is already translated. */
function resurrection_done_note(string $text): void {
    rawoutput(resurrection_done_note_html($text));
}

/**
 * Keep the done note for this player's next page, which shows it once, at the top of its story or its popup, and
 * forgets it (resurrection_done_note_take()). It lives in the session only. A visitor without a session gets none
 * started for it, so nothing is kept for them. A second note before that page replaces the first.
 */
function resurrection_done_note_keep(string $text): void {
    if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['done_note'] = $text;
}

/**
 * The kept done note's HTML, forgotten as it is taken: page_footer() and popup_footer() put it at the top. A refusal and
 * a page that is never kept leave it waiting for the next page.
 */
function resurrection_done_note_take(): string {
    if (session_status() !== PHP_SESSION_ACTIVE || defined('RESURRECTION_REFUSAL_PRESENTATION') || defined('RESURRECTION_QUIET_FOOTER')) return '';
    $text = $_SESSION['done_note'] ?? null;
    unset($_SESSION['done_note']);
    return is_string($text) ? resurrection_done_note_html($text) : '';
}

/** A page without its done notes, for the copy badnav.php shows again: what was just done is not done once more. */
function resurrection_done_note_strip(string $page): string {
    return preg_replace('#<p class="rz-donenote" role="status">[^<]*</p>\n?#', '', $page) ?? $page;
}

/**
 * The answer: what an action brought about, in a box with a gold edge, or the damage color's for something lost ($lost).
 * $headline is plain text. $lines are the game's own lines, whole, already translated, their color codes kept. $gains is
 * what was gained or lost, each [icon, number, words]: an icon of assets/icons/ by its name ('gold', 'weapon'; one that
 * does not exist shows no icon), the number as it is shown, and the words under it.
 *
 * @param list<string> $lines
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_answer(string $headline, array $lines, array $gains = [], bool $lost = false): void {
    rawoutput(resurrection_answer_html([[$headline, array_map('resurrection_appoencode_closed', $lines)]], $gains, $lost));
}

/**
 * This page opens with an answer the player goes on from, a fight won or what the healer just did (Maintenance task 54): at
 * --breakpoint-stack and below its menu stands under the story, so that what to do next is on the first screen.
 */
function resurrection_answer_opens(): void {
    $GLOBALS['resurrection_answer_opens'] = true;
}

/**
 * The answer's box as HTML (Maintenance task 53: a fight's win and loss, whose lines the page printed). $parts is what it
 * says, each [headline, lines]: a headline is plain text, and a line is HTML, whole, every tag it opens closed in it. One
 * that holds a block of its own (a centered line, a module's table) is a <div>, any other a <p>.
 *
 * @param list<array{0: string, 1: list<string>}> $parts
 * @param list<array{0: string, 1: string, 2: string}> $gains
 * @param string $after HTML under the numbers (what you keep after the dragon, maintenance task 63)
 */
function resurrection_answer_html(array $parts, array $gains = [], bool $lost = false, string $after = ''): string {
    require_once __DIR__ . '/../src/Ui/Art.php';
    $html = '<section class="rz-answer' . ($lost ? ' rz-answer-lost' : '') . '" role="status">';
    foreach ($parts as [$headline, $lines]) {
        $html .= '<h2>' . resurrection_plain_text($headline) . '</h2>';
        foreach ($lines as $line) {
            $block = preg_match('/<(?:div|p|table|ul|ol|dl|pre|form|section|fieldset|details|hr|h[1-6])\b/i', $line) === 1;
            $html .= $block ? '<div class="rz-answer-line">' . $line . '</div>' : '<p>' . $line . '</p>';
        }
    }
    return $html . resurrection_gains_html($gains) . $after . '</section>';
}

/**
 * What was gained or lost, side by side, each [icon, number, words], or nothing: the answer's numbers, and those a torment
 * that was fled cost (Maintenance task 62).
 *
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_gains_html(array $gains): string {
    require_once __DIR__ . '/../src/Ui/Art.php';
    if ($gains === []) return '';
    $html = '<ul class="rz-gains">';
    foreach ($gains as [$name, $number, $words]) {
        $icon = \Resurrection\Ui\Art::icon($name);
        $html .= '<li>' . ($icon === null ? '' : '<img class="rz-gain-icon" src="' . htmlspecialchars($icon['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="28" height="28">')
            . '<span class="rz-gain-text"><b class="rz-gain-number">' . resurrection_plain_text($number) . '</b> <span class="rz-gain-words">' . resurrection_plain_text($words) . '</span></span></li>';
    }
    return $html . '</ul>';
}
