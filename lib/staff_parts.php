<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * What a staff page is made of (maintenance task 74; docs/UI-DESIGN-SPEC.md, "Staff screens: the parts"), beside
 * lib/admin_table.php: a heading with room for a link, a list of rows, a find, log lines under their day, tiles and a bar
 * for each day. Each returns markup, which the page prints with rawoutput(). Every text given is plain and already
 * translated, and is escaped here; every address of the game's own is offered to the navigation check. The styles are in
 * assets/ui/staff.css, which only a staff page links.
 */

require_once __DIR__ . '/admin_table.php';
require_once __DIR__ . '/sanitize.php';

/**
 * A part's heading, with room for a link at its end.
 * @param array{0: string, 1: string}|null $link [label, address]
 */
function resurrection_staff_heading(string $text, ?array $link = null, string $id = ''): string {
    return "<div class='rz-shead'><h2" . ($id !== '' ? ' id="' . resurrection_admin_text($id) . '"' : '') . '>' . resurrection_admin_text($text) . '</h2>'
        . ($link === null ? '' : resurrection_admin_link($link[0], $link[1])) . '</div>';
}

/** A quiet line of plain text under a part. */
function resurrection_staff_note(string $text): string {
    return "<p class='rz-snote'>" . resurrection_admin_text($text) . '</p>';
}

/**
 * A list of rows (resurrection_staff_row()).
 * @param list<string> $rows
 */
function resurrection_staff_rows(array $rows): string {
    return $rows === [] ? '' : "<ul class='rz-srows'>" . implode('', $rows) . '</ul>';
}

/**
 * One row of a list:
 * - 'name': what it is; with 'href' the name is a link, with 'away' to another site, in a tab of its own;
 * - 'line': what there is to say about it, one line or several;
 * - 'state': its state in words, and whether it is a good one;
 * - 'number': a number, quiet when it is 0, with 'said', the same in words for a screen reader;
 * - 'act': the one button for what is done most: [label, address], or a form's markup (resurrection_admin_post()). A
 *   screen reader hears the row's name after the label;
 * - 'more': what else is done, each a link's or a form's markup, under "More", a line that opens with no script.
 * @param array{name: string, line?: string|list<string>, href?: string, away?: bool, state?: array{0: string, 1: bool}, number?: int, said?: string, act?: array{0: string, 1: string}|string, more?: list<string>} $row
 */
function resurrection_staff_row(array $row): string {
    $name = resurrection_admin_text($row['name']);
    if (isset($row['href'])) {
        if (empty($row['away'])) addnav('', $row['href']);
        $name = '<a href="' . resurrection_admin_text($row['href']) . '"' . (empty($row['away']) ? '' : ' target="_blank" rel="noopener noreferrer"') . '>' . $name . '</a>';
    }
    $out = "<li class='rz-srow'><div class='rz-srow-text'><b>" . $name . '</b>';
    foreach ((array)($row['line'] ?? []) as $line) $out .= '<small>' . resurrection_admin_text($line) . '</small>';
    $out .= '</div>';
    if (isset($row['state'])) $out .= "<span class='rz-state" . ($row['state'][1] ? '' : ' rz-state-bad') . "'>" . resurrection_admin_text($row['state'][0]) . '</span>';
    if (isset($row['number'])) $out .= "<b class='rz-count" . ($row['number'] === 0 ? ' rz-count-none' : '') . "'" . (isset($row['said']) ? " aria-hidden='true'" : '') . '>' . number_format($row['number']) . '</b>'
        . (isset($row['said']) ? "<span class='rz-sr'>" . resurrection_admin_text($row['said']) . '</span>' : '');
    $acts = '';
    if (is_array($row['act'] ?? null)) {
        [$label, $href] = $row['act'];
        addnav('', $href);
        $acts = '<a class="button" href="' . resurrection_admin_text($href) . '" aria-label="' . resurrection_admin_text($label . ': ' . $row['name']) . '">' . resurrection_admin_text($label) . '</a>';
    } elseif (isset($row['act'])) $acts = $row['act'];
    if (($row['more'] ?? []) !== []) {
        $more = translate_inline('More');
        $acts .= "<details class='rz-smore'><summary class='button' aria-label=\"" . resurrection_admin_text($more . ': ' . $row['name']) . '">' . resurrection_admin_text($more) . '</summary><div>'
            . implode('', $row['more']) . '</div></details>';
    }
    return $out . ($acts === '' ? '' : "<div class='rz-srow-acts'>" . $acts . '</div>') . '</li>';
}

/**
 * A find, a GET form: a box, a choice and a button, with 'clear', a link that takes the find away, and 'under', markup
 * under them that is part of the form (a line that opens). A find may have the box or the choice alone.
 * @param array{box?: array{name: string, label: string, value: string, most?: int}, choice?: array{name: string, label: string, options: list<array{0: string, 1: string}>, chosen: string}, button: string, clear?: array{0: string, 1: string}|null, under?: string} $find
 */
function resurrection_staff_find(string $action, array $find): string {
    addnav('', $action);
    $out = '<form class="rz-sfind" action="' . resurrection_admin_text($action) . '" method="GET"' . (isset($find['box']) ? ' role="search"' : '') . '><div class="rz-sfind-row">';
    if (isset($find['box'])) {
        $box = $find['box'];
        $id = resurrection_admin_text('rz-find-' . $box['name']);
        $out .= '<div class="rz-field rz-sfind-box"><label for="' . $id . '">' . resurrection_admin_text($box['label']) . '</label><input type="search" name="' . resurrection_admin_text($box['name'])
            . '" id="' . $id . '"' . (isset($box['most']) ? ' maxlength="' . $box['most'] . '"' : '') . ' value="' . resurrection_admin_text($box['value']) . '"></div>';
    }
    if (isset($find['choice'])) {
        $choice = $find['choice'];
        $id = resurrection_admin_text('rz-find-' . $choice['name']);
        $out .= '<div class="rz-field rz-sfind-choice"><label for="' . $id . '">' . resurrection_admin_text($choice['label']) . '</label><select name="' . resurrection_admin_text($choice['name']) . '" id="' . $id . '">';
        foreach ($choice['options'] as [$value, $words]) {
            $out .= '<option value="' . resurrection_admin_text($value) . '"' . ($value === $choice['chosen'] ? ' selected' : '') . '>' . resurrection_admin_text($words) . '</option>';
        }
        $out .= '</select></div>';
    }
    $out .= '<button type="submit" class="button">' . resurrection_admin_text($find['button']) . '</button>';
    if (isset($find['clear'])) {
        addnav('', $find['clear'][1]);
        $out .= '<a class="button" href="' . resurrection_admin_text($find['clear'][1]) . '">' . resurrection_admin_text($find['clear'][0]) . '</a>';
    }
    return $out . '</div>' . ($find['under'] ?? '') . '</form>';
}

/**
 * A stored entry's words as they were written: its color codes taken out, the end of a line kept as one, everything else
 * as text, not yet escaped.
 */
function resurrection_staff_log_words(string $stored): string {
    return trim((string)full_sanitize(str_replace(["\r\n", "\r", '`n'], "\n", $stored)));
}

/**
 * Log lines under their day, in the order given: "Today", "Yesterday", or the day in words, its year when it is another.
 * A line is the time, the entry, and under it who and what about. The exact time and how long ago are in the time element.
 * @param list<array{date: string, words: string, who: string, about: string}> $entries 'date' and 'words' as stored
 * @param int $level the days' heading: 2, or 3 under a part's own heading
 */
function resurrection_staff_log(array $entries, int $now, int $level = 2): string {
    require_once __DIR__ . '/dhms.php';
    $today = date('Y-m-d', $now);
    $yesterday = date('Y-m-d', (int)strtotime('-1 day', $now));
    $out = '';
    $day = null;
    foreach ($entries as $entry) {
        $when = strtotime($entry['date']);
        $its = $when === false ? $entry['date'] : date('Y-m-d', $when);
        if ($its !== $day) {
            $words = match (true) {
                $when === false => $its,
                $its === $today => translate_inline('Today'),
                $its === $yesterday => translate_inline('Yesterday'),
                // As the Daily News names a day, each name in the namespace of the game's other dates.
                default => translate_inline(date('l', $when), 'datetime') . ', ' . translate_inline(date('F', $when), 'datetime') . date(' j', $when)
                    . (date('Y', $when) === date('Y', $now) ? '' : date(', Y', $when)),
            };
            $out .= ($day === null ? '' : '</ul>') . "<h{$level} class='rz-slog-day'>" . resurrection_admin_text($words) . "</h{$level}><ul class='rz-slog'>";
            $day = $its;
        }
        $out .= '<li>' . ($when === false ? '<span></span>' : '<time datetime="' . date('Y-m-d\TH:i:s', $when) . '" title="' . resurrection_admin_text($entry['date'] . ', ' . resurrection_readable_age((float)($now - $when))) . '">'
            . resurrection_admin_text(date('g:i a', $when)) . '</time>')
            . '<div><p>' . resurrection_admin_text(resurrection_staff_log_words($entry['words'])) . '</p><small>'
            . resurrection_admin_text(implode(' · ', array_filter([trim((string)full_sanitize($entry['who'])), trim((string)full_sanitize($entry['about']))], static fn (string $text): bool => $text !== ''))) . '</small></div></li>';
    }
    return $out === '' ? '' : $out . '</ul>';
}

/**
 * Tiles, each a number over its name.
 * @param list<array{0: string, 1: string}> $tiles [name, number]
 */
function resurrection_staff_tiles(array $tiles): string {
    $out = '';
    foreach ($tiles as [$name, $number]) $out .= '<div><dt>' . resurrection_admin_text($name) . '</dt><dd>' . resurrection_admin_text($number) . '</dd></div>';
    return "<dl class='rz-facts rz-sfacts'>" . $out . '</dl>';
}

/**
 * A bar for each day (or anything else that is counted), as long as its number is beside the largest: the name, the bar,
 * the number, which a screen reader hears in words, and a last number of its own where there is one, such as a running total.
 * @param list<array{name: string, number: int, said: string, last?: string}> $bars
 */
function resurrection_staff_bars(array $bars): string {
    $most = max([1, ...array_column($bars, 'number')]);
    $out = '';
    foreach ($bars as $bar) {
        // A bar's length is a class: the Content Security Policy refuses a style of its own. A number that is not 0 has a bar.
        $length = $bar['number'] <= 0 ? 0 : max(1, (int)floor($bar['number'] / $most * 100));
        $out .= '<li><span>' . resurrection_admin_text($bar['name']) . '</span><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-' . $length . '"></div></div>'
            . '<b aria-hidden="true">' . number_format($bar['number']) . '</b><span class="rz-sr">' . resurrection_admin_text($bar['said']) . '</span>'
            . (isset($bar['last']) ? '<small>' . resurrection_admin_text($bar['last']) . '</small>' : '') . '</li>';
    }
    return "<ul class='rz-bars" . (isset($bars[0]['last']) ? ' rz-bars-last' : '') . "'>" . $out . '</ul>';
}
