<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/holiday_texts.php';
require_once __DIR__ . '/village_map.php';
require_once __DIR__ . '/../src/Security/NewsArguments.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
/**
 * A line of news (Maintenance task 71, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "A line of news"), for the Daily
 * News (news.php) and a player's page (bio.php), and a day in words, for the news and the Message of the Day.
 *
 * The words are the stored line's, letter for letter, translated in its own namespace with its values in place, as
 * sprintf_translate() makes them. What changed is how they look:
 *
 * - The line stands in the page's text color. Its sentence's color is the one that most of its own words that begin with a small
 *   letter have, its verbs and its little words. What the line colors apart from that (a name, a place, a thing) is bold, in the
 *   text color too; a number is not.
 * - A value keeps the colors it brought along (a player's own name), and they end with it.
 * - What stands after the line's end (`n), the winner's or the loser's words, is a paragraph under it, without any color.
 */

/** What stands around a value while its line is read: two characters no text of the game's has. */
const RESURRECTION_NEWS_FROM = "\x02";
const RESURRECTION_NEWS_TO = "\x03";

/**
 * A stored line's words with their codes, translated, each value between the two marks; null where its arguments fail their
 * schema. The translator's T links stand as 1.1.2 has them: all of a line's before it.
 *
 * @param array<string, mixed> $row a row of the news table
 * @return array{button: string, words: string}|null
 */
function resurrection_news_words(array $row): ?array {
    try { $values = \Resurrection\Security\NewsArguments::read($row['arguments']); }
    catch (DomainException) { return null; }
    tlschema((string)$row['tlschema']);
    if ((string)$row['arguments'] > '') {
        $format = (string)translate(str_replace('`%', '`%%', (string)$row['newstext']));
        foreach ($values as $place => $value) if (is_array($value)) $values[$place] = sprintf_translate(...$value);
        $plain = (string)\Resurrection\Compatibility\LegacySprintf::format($format, $values);
        $marked = (string)preg_replace('/%(?:%(*SKIP)(*FAIL)|(?:[0-9]+\$)?(?:[-+ 0]|\'.)*[0-9]*(?:\.[0-9]+)?l?[bcdeEfFgGhHosuxX])/s',
            RESURRECTION_NEWS_FROM . '$0' . RESURRECTION_NEWS_TO, $format);
        $words = (string)\Resurrection\Compatibility\LegacySprintf::format($marked, $values);
        // The marks may change nothing: where they did (a stray % that PHP 5 read in its own way), the line goes without them.
        if (resurrection_news_unmarked($words) !== $plain) $words = resurrection_news_unmarked($plain);
    } else $words = resurrection_news_unmarked((string)translate((string)$row['newstext']));
    $button = (string)tlbutton_clear();
    tlschema();
    return ['button' => $button, 'words' => (string)holidayize($words, 'output')];
}

function resurrection_news_unmarked(string $words): string {
    return str_replace([RESURRECTION_NEWS_FROM, RESURRECTION_NEWS_TO], '', $words);
}

/**
 * The words in two: the line, in runs of one color each, and what stands after its end. An end of a line inside a value is the
 * value's own.
 *
 * @return array{runs: list<array{color: string, parts: list<array{text: string, value: bool, bold: bool, italic: bool}>}>, said: string}
 */
function resurrection_news_parts(string $words): array {
    $runs = [];
    $color = '';
    $bold = $italic = false;
    $said = '';
    preg_match_all('/' . RESURRECTION_NEWS_FROM . '([^' . RESURRECTION_NEWS_TO . ']*)' . RESURRECTION_NEWS_TO . '|`(.)|[^`' . RESURRECTION_NEWS_FROM . ']+|./s',
        $words, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
    foreach ($tokens as $token) {
        $text = (string)$token[0][0];
        $value = ($token[1][0] ?? null) !== null;
        $code = (string)($token[2][0] ?? '');
        if ($value) $text = (string)$token[1][0];
        elseif ($code !== '' && strpos(RESURRECTION_COLOR_CODES . '0', $code) !== false) {
            $color = $code === '0' ? '' : $code;
            continue;
        } elseif ($code === 'n') {
            if ($runs === []) continue;
            $said = resurrection_news_unmarked(substr($words, $token[0][1] + 2));
            break;
        } elseif ($code === 'b') { $bold = !$bold; continue; }
        elseif ($code === 'i' || $code === 'h') { $italic = !$italic; continue; }
        // The middle, the sides and the menu's highlight have no place in a line.
        elseif ($code !== '' && strpos('cH<>', $code) !== false) continue;
        if ($text === '') continue;
        $last = count($runs) - 1;
        if ($last < 0 || $runs[$last]['color'] !== $color) $runs[++$last] = ['color' => $color, 'parts' => []];
        $end = count($runs[$last]['parts']) - 1;
        $before = $runs[$last]['parts'][$end] ?? null;
        // A letter of several bytes after a mark that is no code comes in pieces: they are put together again.
        if (!$value && $before !== null && !$before['value'] && $before['bold'] === $bold && $before['italic'] === $italic) $runs[$last]['parts'][$end]['text'] .= $text;
        else $runs[$last]['parts'][] = ['text' => $text, 'value' => $value, 'bold' => $bold, 'italic' => $italic];
    }
    return ['runs' => $runs, 'said' => $said];
}

/** How many letters a text has, or how many words that begin with a small one ($small); numbers, signs and codes are none. */
function resurrection_news_letters(string $text, bool $small = false): int {
    return (int)preg_match_all($small ? "/(?<![\\p{L}\\p{M}'])\\p{Ll}/u" : '/\p{L}/u', mb_scrub((string)full_sanitize($text), 'UTF-8'));
}

/**
 * The line and what was said after it, as HTML; `said` is '' where nothing was. `plain` is the line's words alone.
 *
 * @return array{line: string, said: string, plain: string}
 */
function resurrection_news_html(string $words): array {
    ['runs' => $runs, 'said' => $said] = resurrection_news_parts($words);
    // The sentence's color: the one with the most words that begin with a small letter, then the most letters, then the first.
    $weight = [];
    foreach ($runs as $run) {
        $weight[$run['color']] ??= [0, 0];
        foreach ($run['parts'] as $part) {
            if ($part['value']) continue;
            $weight[$run['color']][0] += resurrection_news_letters($part['text'], true);
            $weight[$run['color']][1] += resurrection_news_letters($part['text']);
        }
    }
    $sentence = $weight === [] ? '' : (string)array_search(max($weight), $weight, true);
    $line = $plain = '';
    foreach ($runs as $run) {
        $html = $own = '';
        foreach ($run['parts'] as $part) {
            $own .= $part['text'];
            $text = resurrection_nav_label($part['text']);
            if ($part['italic']) $text = '<i>' . $text . '</i>';
            if ($part['bold']) $text = '<b>' . $text . '</b>';
            $html .= $text;
        }
        $line .= (string)$run['color'] !== $sentence && resurrection_news_letters($own) > 0 ? '<b>' . $html . '</b>' : $html;
        $plain .= (string)full_sanitize($own);
    }
    $said = (string)preg_replace('/\A(?:`n|\s)+|(?:`n|\s)+\z/', '', (string)preg_replace('/`[cH<>]/', '', resurrection_village_plain($said)));
    return ['line' => trim($line), 'said' => trim((string)full_sanitize($said)) === '' ? '' : resurrection_nav_label($said), 'plain' => trim($plain)];
}

/**
 * A stored line of news as the page shows it: `html`, with the translator's links, and `plain`, its words without what was
 * said after them; null where its arguments cannot be read.
 *
 * @param array<string, mixed> $row
 * @return array{html: string, plain: string}|null
 */
function resurrection_news_line(array $row): ?array {
    $stored = resurrection_news_words($row);
    if ($stored === null) return null;
    $shown = resurrection_news_html($stored['words']);
    return ['html' => '<div class="rz-newsline">' . $stored['button'] . $shown['line'] . "</div>\n" . ($shown['said'] === '' ? '' : '<p class="rz-newssaid">' . $shown['said'] . "</p>\n"),
        'plain' => $shown['plain']];
}

/** A text's first words, for a button's name. */
function resurrection_news_first_words(string $text): string {
    $words = preg_split('/\s+/', trim($text)) ?: [];
    $first = implode(' ', array_slice($words, 0, 6));
    $short = mb_strimwidth($first, 0, 60, '', 'UTF-8');
    return $short . (count($words) > 6 || $short !== $first ? '...' : '');
}

/**
 * A day in words, "Tuesday, December 22", its year only when it is not this one; without $weekday "December 22". Each name goes
 * through the translator in the namespace of the game's other dates.
 */
function resurrection_news_day_words(DateTimeInterface $day, bool $weekday = false): string {
    return ($weekday ? translate_inline($day->format('l'), 'datetime') . ', ' : '') . translate_inline($day->format('F'), 'datetime') . ' ' . $day->format('j')
        . ($day->format('Y') === date('Y') ? '' : ', ' . $day->format('Y'));
}
