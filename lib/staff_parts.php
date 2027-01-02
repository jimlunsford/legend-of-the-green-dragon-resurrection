<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * What a staff page is made of (maintenance task 74; docs/UI-DESIGN-SPEC.md, "Staff screens: the parts"), beside
 * lib/admin_table.php: a heading with room for a link, a list of rows, a find, log lines under their day, tiles and a bar
 * for each day; since maintenance task 75 also who a page is about, a warning, a refusal, a row of buttons and a save that
 * stays in sight; since maintenance task 76 a choice in groups, a count at a heading's end, a button that opens in its row and
 * two buttons on the save's bar; since maintenance task 77 a line that opens, a choice of cards, a form's box with its help, quiet
 * links side by side, a list of names and values, and how long ago; since maintenance task 78 a form's line around any control, and
 * a few words beside the save; since maintenance task 78b a numbered row, a command in a row's line and boxes to tick; since maintenance
 * task 80 a list to choose from and a box of several lines in a form's line; since maintenance task 82b two pages side by side to go between. Each returns markup, which the page prints with rawoutput(). Every
 * text given is plain and already translated, and is escaped here; every address of the game's own is offered to the navigation check. The styles are in
 * assets/ui/staff.css, which only a staff page links.
 */

require_once __DIR__ . '/admin_table.php';
require_once __DIR__ . '/sanitize.php';

/**
 * A part's heading, with room for a link at its end, in a tab of its own when its third value is true, or for a few words
 * ($aside: "1 waiting").
 * @param array{0: string, 1: string, 2?: bool}|null $link [label, address, away]
 */
function resurrection_staff_heading(string $text, ?array $link = null, string $id = '', string $aside = ''): string {
    return "<div class='rz-shead'><h2" . ($id !== '' ? ' id="' . resurrection_admin_text($id) . '"' : '') . '>' . resurrection_admin_text($text) . '</h2>' . ($aside === '' ? '' : '<span>' . resurrection_admin_text($aside) . '</span>')
        . ($link === null ? '' : (empty($link[2]) ? resurrection_admin_link($link[0], $link[1]) : resurrection_staff_away($link[0], $link[1], ''))) . '</div>';
}

/** A link of the game's own that opens in a tab of its own. */
function resurrection_staff_away(string $label, string $href, string $class = 'button'): string {
    addnav('', $href);
    return '<a' . ($class === '' ? '' : ' class="' . resurrection_admin_text($class) . '"') . ' href="' . resurrection_admin_text($href) . '" target="_blank" rel="noopener noreferrer">' . resurrection_admin_text($label) . '</a>';
}

/**
 * A link drawn as a button. $about, what it is for, follows the label for a screen reader where many have the same one; $danger draws it in
 * the damage color, for what cannot be undone (the page it leads to asks first).
 */
function resurrection_staff_button(string $label, string $href, string $about = '', bool $danger = false): string {
    addnav('', $href);
    return '<a class="button' . ($danger ? ' rz-button-danger' : '') . '" href="' . resurrection_admin_text($href) . '"' . ($about === '' ? '' : ' aria-label="' . resurrection_admin_text($label . ': ' . $about) . '"') . '>' . resurrection_admin_text($label) . '</a>';
}

/**
 * A button that posts, a form of its own: $fields are the CSRF and intent fields its write checks. $name is the field the
 * button itself sends, as 1; $danger draws it in the damage color, for what cannot be undone (it still asks on a page first); $once is for
 * a form that is sent once from a page (resurrection_button_once()).
 */
function resurrection_staff_press(string $label, string $url, string $fields, string $about = '', string $name = '', bool $danger = false, bool $once = false): string {
    addnav('', $url);
    return '<form method="POST" action="' . resurrection_admin_text($url) . '">' . $fields . '<button type="submit" class="button' . ($danger ? ' rz-button-danger' : '') . '"' . ($once ? resurrection_button_once() : '')
        . ($name === '' ? '' : ' name="' . resurrection_admin_text($name) . '" value="1"') . ($about === '' ? '' : ' aria-label="' . resurrection_admin_text($label . ': ' . $about) . '"') . '>'
        . resurrection_admin_text($label) . '</button></form>';
}

/**
 * Buttons side by side under a part (resurrection_staff_button(), resurrection_staff_press()).
 * @param list<string> $buttons
 */
function resurrection_staff_acts(array $buttons): string {
    return $buttons === [] ? '' : "<div class='rz-letteracts rz-sacts'>" . implode('', $buttons) . '</div>';
}

/** Who a page is about: their picture (markup), what they are, and a quiet line; then $links, resurrection_staff_links()'s, beside them, under them on a phone. */
function resurrection_staff_who(string $picture, string $what, string $line, string $links = ''): string {
    return "<div class='rz-from rz-swho'>" . $picture . '<p><b>' . resurrection_admin_text($what) . '</b><span>' . resurrection_admin_text($line) . '</span></p>' . $links . '</div>';
}

/**
 * Something to know before anything is changed here: what is so, in bold, and what follows from it. $good is for what is well as it is, and $link, markup,
 * leads to where it can be changed (maintenance task 82).
 */
function resurrection_staff_warning(string $so, string $then, bool $good = false, string $link = ''): string {
    return "<p class='rz-warnline" . ($good ? ' rz-warnline-good' : '') . "'><b>" . resurrection_admin_text($so) . '</b> ' . resurrection_admin_text($then) . ($link === '' ? '' : ' ' . $link) . '</p>';
}

/**
 * Why nothing was saved, at the top of the page, with a link to each box it is about. The comma or the period after a name is in the
 * link with it, so that it never stands on a line of its own (maintenance task 78b); only the name looks like the link.
 * @param list<array{0: string, 1: string}> $boxes [the box's label, its id]
 */
function resurrection_staff_refused(string $why, array $boxes = []): string {
    $links = [];
    foreach ($boxes as $place => $box) {
        $links[] = '<a href="#' . resurrection_admin_text($box[1]) . '"><span>' . resurrection_admin_text($box[0]) . '</span>' . ($place === count($boxes) - 1 ? '.' : ',') . '</a>';
    }
    return "<p class='rz-form-refused rz-srefused' role='alert'>" . resurrection_admin_text($why) . ($links === [] ? '' : ' ' . implode(' ', $links)) . '</p>';
}

/**
 * A long form's one save, which stays in sight at the foot of the screen while the form is: the form's last part.
 *
 * On a form of ticked rows (maintenance task 76) $ticked is the button's words with a %s for how many boxes are ticked, which a
 * script puts in ("Delete 2"; data-rz-ticked in assets/ui/behaviors.js), and $beside is the bar's other button, [label, the
 * field it sends, as 1]. Such a form is sent once (data-rz-once).
 *
 * $counts (maintenance task 78) is what stands beside the button by the script while nothing, one thing and more is changed, the last
 * with a %s for how many ("2 changes not saved"; data-rz-changes on the form, assets/ui/showform.js).
 *
 * $said (maintenance task 82b) are a few words that stand beside the button, what to know before it is pressed.
 * $over (maintenance task 99) is markup that stands in the bar over its buttons: what the press asks for first.
 * @param array{0: string, 1: string}|null $beside
 * @param array{0: string, 1: string, 2: string}|null $counts
 */
function resurrection_staff_save(string $label, string $ticked = '', ?array $beside = null, ?array $counts = null, string $said = '', string $over = ''): string {
    $once = $ticked === '' ? '' : resurrection_button_once();
    return "<div class='rz-ssave" . ($beside === null ? '' : ' rz-ssave-two') . "'>" . $over . "<button type='submit' class='" . resurrection_button_class(true) . "'" . ($ticked === '' ? '' : ' data-rz-ticked="' . resurrection_admin_text($ticked) . '"') . $once . '>'
        . resurrection_admin_text($label) . '</button>' . ($beside === null ? '' : "<button type='submit' class='button' name=\"" . resurrection_admin_text($beside[1]) . '" value="1"' . $once . '>' . resurrection_admin_text($beside[0]) . '</button>')
        . ($counts === null ? '' : '<p class="rz-ssave-said" data-rz-changes-said data-rz-none="' . resurrection_admin_text($counts[0]) . '" data-rz-one="' . resurrection_admin_text($counts[1]) . '" data-rz-many="' . resurrection_admin_text($counts[2]) . '" aria-live="polite" hidden></p>') . ($said === '' ? '' : '<p class="rz-ssave-said">' . resurrection_admin_text($said) . '</p>') . '</div>';
}

/**
 * Two pages or more that are one thing's kinds, side by side at the top of each, the one that is open marked.
 * @param list<array{0: string, 1: string, 2: bool}> $picks [words, address, open]
 */
function resurrection_staff_picks(string $label, array $picks): string {
    $out = '';
    foreach ($picks as [$words, $href, $open]) {
        addnav('', $href);
        $out .= '<li><a href="' . resurrection_admin_text($href) . '"' . ($open ? ' aria-current="page"' : '') . '>' . resurrection_admin_text($words) . '</a></li>';
    }
    return '<ul class="rz-pickrow" aria-label="' . resurrection_admin_text($label) . '">' . $out . '</ul>';
}

/** A quiet line of plain text under a part. */
function resurrection_staff_note(string $text): string {
    return "<p class='rz-snote'>" . resurrection_admin_text($text) . '</p>';
}

/**
 * A list of rows (resurrection_staff_row()), or of steps, one after the other, whose rows have a 'number' of their own ($numbered).
 * @param list<string> $rows
 */
function resurrection_staff_rows(array $rows, bool $numbered = false): string {
    $list = $numbered ? 'ol' : 'ul';
    return $rows === [] ? '' : "<$list class='rz-srows'>" . implode('', $rows) . "</$list>";
}

/** The number at the beginning of a step's row, for its 'picture'; $done draws it in the color of what is well. A screen reader has the list's own. */
function resurrection_staff_number(int $number, bool $done = false): string {
    return "<span class='rz-stepn" . ($done ? ' rz-stepn-done' : '') . "' aria-hidden='true'>" . $number . '</span>';
}

/**
 * A row's line, plain text, or one with something to type in it as it stands, [the line with a %s in its place, what to type].
 * @param string|array{0: string, 1: string} $line
 */
function resurrection_staff_row_line(string|array $line): string {
    return is_string($line) ? resurrection_admin_text($line) : str_replace('%s', '<code>' . resurrection_admin_text($line[1]) . '</code>', resurrection_admin_text($line[0]));
}

/**
 * One row of a list:
 * - 'picture': markup before the name, a player's portrait (lib/account_list.php), or a step's number (resurrection_staff_number());
 * - 'name': what it is; with 'href' the name is a link, with 'away' to another site, in a tab of its own;
 * - 'in': the row is the way in: its words are the link, whole, and on a phone 'act' is not shown beside "More";
 * - 'line': what there is to say about it, one line or several, each as resurrection_staff_row_line() takes it (one alone is text);
 * - 'state': its state in words, and whether it is a good one; of a row that is the way in, at the end of its first line, and
 *   of any other when its third value is true;
 * - 'number': a number, quiet when it is 0, with 'said', the same in words for a screen reader;
 * - 'act': the one button for what is done most: [label, address], or a form's markup (resurrection_admin_post()). A
 *   screen reader hears the row's name after the label;
 * - 'opens': a button that opens on something to fill in first, [label, markup]: a line in the row that opens with no script,
 *   under the words and as wide as they are (maintenance task 76: "Take It Down", on its reason);
 * - 'more': what else is done, each a link's or a form's markup, under "More", a line that opens with no script;
 * - 'about': whose row it is, for a screen reader, where the name does not say it.
 * @param array{name: string, about?: string, picture?: string, in?: bool, line?: string|list<string|array{0: string, 1: string}>, href?: string, away?: bool, state?: array{0: string, 1: bool, 2?: bool}, number?: int, said?: string, act?: array{0: string, 1: string}|string, opens?: array{0: string, 1: string}, more?: list<string>} $row
 */
function resurrection_staff_row(array $row): string {
    $name = resurrection_admin_text($row['name']);
    $about = $row['about'] ?? $row['name'];
    $in = !empty($row['in']) && isset($row['href']);
    if (isset($row['href'])) {
        if (empty($row['away'])) addnav('', $row['href']);
        if (!$in) $name = '<a href="' . resurrection_admin_text($row['href']) . '"' . (empty($row['away']) ? '' : ' target="_blank" rel="noopener noreferrer"') . '>' . $name . '</a>';
    }
    $state = isset($row['state']) ? "<span class='rz-state" . ($row['state'][1] ? '' : ' rz-state-bad') . "'>" . resurrection_admin_text($row['state'][0]) . '</span>' : '';
    $out = "<li class='rz-srow" . ($in ? ' rz-srow-in' : '') . "'>" . ($row['picture'] ?? '') . ($in ? "<a class='rz-srow-text' href=\"" . resurrection_admin_text((string)$row['href']) . '">' : "<div class='rz-srow-text'>") . '<b>' . $name . '</b>';
    $inline = $in || !empty($row['state'][2]);
    foreach ((array)($row['line'] ?? []) as $place => $line) $out .= '<small>' . resurrection_staff_row_line($line) . ($inline && $place === 0 && $state !== '' ? ' ' . $state : '') . '</small>';
    $out .= $in ? '</a>' : '</div>' . ($inline ? '' : $state);
    if (isset($row['number'])) $out .= "<b class='rz-count" . ($row['number'] === 0 ? ' rz-count-none' : '') . "'" . (isset($row['said']) ? " aria-hidden='true'" : '') . '>' . number_format($row['number']) . '</b>'
        . (isset($row['said']) ? "<span class='rz-sr'>" . resurrection_admin_text($row['said']) . '</span>' : '');
    $acts = '';
    if (is_array($row['act'] ?? null)) {
        [$label, $href] = $row['act'];
        addnav('', $href);
        $acts = '<a class="button" href="' . resurrection_admin_text($href) . '" aria-label="' . resurrection_admin_text($label . ': ' . $about) . '">' . resurrection_admin_text($label) . '</a>';
    } elseif (isset($row['act'])) $acts = $row['act'];
    if (isset($row['opens'])) {
        $acts .= "<details class='rz-sopens'><summary class='button' aria-label=\"" . resurrection_admin_text($row['opens'][0] . ': ' . $about) . '">' . resurrection_admin_text($row['opens'][0]) . '</summary><div>' . $row['opens'][1] . '</div></details>';
    }
    if (($row['more'] ?? []) !== []) {
        $more = translate_inline('More');
        $acts .= "<details class='rz-smore'><summary class='button' aria-label=\"" . resurrection_admin_text($more . ': ' . $about) . '">' . resurrection_admin_text($more) . '</summary><div>'
            . implode('', $row['more']) . '</div></details>';
    }
    return $out . ($acts === '' ? '' : "<div class='rz-srow-acts'>" . $acts . '</div>') . '</li>';
}

/**
 * A find, a GET form (a POST with 'post', where what is typed may be somebody's: it stays out of the address): a box, a choice
 * and a button, with 'clear', a link that takes the find away, and 'under', markup
 * under them that is part of the form (a line that opens). A find may have the box or the choice alone. An option whose second
 * value is a list is a group: its name, then its own options (maintenance task 76).
 * @param array{box?: array{name: string, label: string, value: string, most?: int}, choice?: array{name: string, label: string, options: list<array{0: string, 1: string|list<array{0: string, 1: string}>}>, chosen: string}, button: string, clear?: array{0: string, 1: string}|null, under?: string, post?: bool} $find
 */
function resurrection_staff_find(string $action, array $find): string {
    addnav('', $action);
    $out = '<form class="rz-sfind" action="' . resurrection_admin_text($action) . '" method="' . (empty($find['post']) ? 'GET' : 'POST') . '"' . (isset($find['box']) ? ' role="search"' : '') . '><div class="rz-sfind-row">';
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
        $option = static fn (string $value, string $words): string => '<option value="' . resurrection_admin_text($value) . '"' . ($value === $choice['chosen'] ? ' selected' : '') . '>' . resurrection_admin_text($words) . '</option>';
        foreach ($choice['options'] as [$value, $words]) {
            if (is_string($words)) { $out .= $option($value, $words); continue; }
            $out .= '<optgroup label="' . resurrection_admin_text($value) . '">';
            foreach ($words as [$inner, $said]) $out .= $option($inner, $said);
            $out .= '</optgroup>';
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

/** A line that opens with no script: its name and a few words on what is in it, then $inside, markup. $id is for a link that leads to it. */
function resurrection_staff_fold(string $name, string $said, string $inside, bool $open = false, string $id = ''): string {
    return "<details class='rz-fold rz-sline'" . ($id === '' ? '' : ' id="' . resurrection_admin_text($id) . '"') . ($open ? ' open' : '') . '><summary><b>' . resurrection_admin_text($name) . '</b>' . ($said === '' ? '' : ' <span>' . resurrection_admin_text($said) . '</span>') . "</summary><div class='rz-sline-in'>" . $inside . '</div></details>';
}

/**
 * Quiet links side by side.
 * @param list<array{0: string, 1: string}> $links [label, address]
 */
function resurrection_staff_links(array $links): string {
    $out = '';
    foreach ($links as [$label, $href]) {
        addnav('', $href);
        $out .= '<a class="rz-quietlink" href="' . resurrection_admin_text($href) . '">' . resurrection_admin_text($label) . '</a>';
    }
    return $out === '' ? '' : "<p class='rz-slinks'>" . $out . '</p>';
}

/**
 * Names and their values, each value markup.
 * @param list<array{0: string, 1: string}> $fields
 */
function resurrection_staff_fields(array $fields): string {
    $out = '';
    foreach ($fields as [$name, $value]) $out .= '<dt>' . resurrection_admin_text($name) . '</dt><dd>' . $value . '</dd>';
    return $out === '' ? '' : "<dl class='rz-fields'>" . $out . '</dl>';
}

/**
 * What a control is told by, for a screen reader: its help, why it needs something, and what is wrong with it, those there are of
 * resurrection_staff_field()'s, as attributes.
 */
function resurrection_staff_told(string $id, bool $help, bool $why, bool $wrong): string {
    $id = resurrection_admin_text($id);
    $said = array_keys(array_filter([$id . '-help' => $help, $id . '-why' => $why, $id . '-wrong' => $wrong]));
    return ($said === [] ? '' : " aria-describedby='" . implode(' ', $said) . "'") . ($wrong ? " aria-invalid='true'" : '');
}

/**
 * One line of a form around its control, as a form in lines has its fields (showform()'s $folds): the label and its help, and the
 * control beside them, under them on a phone. 'control' is markup, with the 'id' and resurrection_staff_told()'s attributes in its tag.
 * 'help' is plain text, or markup in 'link', a last sentence with a link in it, too. 'marks' stand beside the label in words, 'why' is a
 * line under them on what needs doing, and 'wrong' what is wrong with what was typed. 'class' and 'row' are the line's own class and
 * id. A line that is only read ('read') has a value in place of a control and no label to press.
 * @param array{id: string, label: string, control: string, help?: string, link?: string, marks?: list<string>, why?: string, wrong?: string, class?: string, row?: string, read?: bool} $field
 */
function resurrection_staff_field(array $field): string {
    $id = resurrection_admin_text($field['id']);
    $wrong = $field['wrong'] ?? '';
    $why = $field['why'] ?? '';
    $help = resurrection_admin_text($field['help'] ?? '') . ($field['link'] ?? '');
    $tag = empty($field['read']) ? ["<label for='$id'>", '</label>'] : ['<b>', '</b>'];
    return "<div class='rz-sfield" . ($wrong === '' ? '' : ' rz-badfield') . (isset($field['class']) ? ' ' . resurrection_admin_text($field['class']) : '') . "'" . (isset($field['row']) ? sprintf(" id='%s'", resurrection_admin_text($field['row'])) : '')
        . "><div class='rz-sfield-name'>" . $tag[0] . resurrection_admin_text($field['label']) . $tag[1]
        . implode('', array_map(static fn (string $mark): string => " <span class='rz-smark'>" . resurrection_admin_text($mark) . '</span>', $field['marks'] ?? []))
        . ($help === '' ? '' : "<span class='rz-form-help' id='$id-help'>" . $help . '</span>') . ($why === '' ? '' : "<span class='rz-form-help rz-swhy' id='$id-why'>" . resurrection_admin_text($why) . '</span>')
        . "</div><div class='rz-sfield-set'>" . $field['control'] . ($wrong === '' ? '' : "<p class='rz-set-refused' id='$id-wrong'>" . resurrection_admin_text($wrong) . '</p>') . '</div></div>';
}

/**
 * One box of a form in such a line. $wrong is what is wrong with what was typed, and 'why' what there is to know about it.
 * 'more' is the box's own attributes, markup, and 'class' the line's.
 * @param array{id: string, name: string, label: string, help?: string, value: string, wrong?: string, why?: string, more?: string, class?: string} $box
 */
function resurrection_staff_box(array $box): string {
    return resurrection_staff_field(['control' => "<input type='text' name='" . resurrection_admin_text($box['name']) . "' id='" . resurrection_admin_text($box['id']) . "' value=\"" . resurrection_admin_text($box['value']) . '"'
        . resurrection_staff_told($box['id'], ($box['help'] ?? '') !== '', ($box['why'] ?? '') !== '', ($box['wrong'] ?? '') !== '') . (isset($box['more']) ? ' ' . $box['more'] : '') . '>'] + array_intersect_key($box, array_flip(['id', 'label', 'help', 'why', 'wrong', 'class'])));
}

/**
 * A box of several lines in a form's line, as resurrection_staff_box() has one of a single line. The first new line after the tag would be
 * dropped by the browser, so one is added.
 * @param array{id: string, name: string, label: string, help?: string, value: string, wrong?: string, why?: string, class?: string} $box
 */
function resurrection_staff_lines(array $box, int $rows = 3): string {
    return resurrection_staff_field(['control' => "<textarea name='" . resurrection_admin_text($box['name']) . "' id='" . resurrection_admin_text($box['id']) . "' rows='" . $rows . "'"
        . resurrection_staff_told($box['id'], ($box['help'] ?? '') !== '', ($box['why'] ?? '') !== '', ($box['wrong'] ?? '') !== '') . ">\n" . resurrection_admin_text($box['value']) . '</textarea>'] + array_intersect_key($box, array_flip(['id', 'label', 'help', 'why', 'wrong', 'class'])));
}

/**
 * A list to choose from in a form's line. A value that is none of the options, one that was sent, stands first as it is.
 * @param array{id: string, name: string, label: string, help?: string, value: string, options: list<array{0: string, 1: string}>, wrong?: string, why?: string, class?: string} $choice [value, words] each
 */
function resurrection_staff_choice(array $choice): string {
    $options = $choice['options'];
    if (!in_array($choice['value'], array_column($options, 0), true)) array_unshift($options, [$choice['value'], (string)sprintf_translate('%s (not a valid choice)', $choice['value'])]);
    $out = "<select name='" . resurrection_admin_text($choice['name']) . "' id='" . resurrection_admin_text($choice['id']) . "'" . resurrection_staff_told($choice['id'], ($choice['help'] ?? '') !== '', ($choice['why'] ?? '') !== '', ($choice['wrong'] ?? '') !== '') . '>';
    foreach ($options as [$value, $words]) $out .= '<option value="' . resurrection_admin_text($value) . '"' . ($value === $choice['value'] ? ' selected' : '') . '>' . resurrection_admin_text($words) . '</option>';
    return resurrection_staff_field(['control' => $out . '</select>'] + array_intersect_key($choice, array_flip(['id', 'label', 'help', 'why', 'wrong', 'class'])));
}

/**
 * A choice of a few, each a card that is its radio button's label, whole: its name and a line about it. $wrong is what is wrong with what was
 * chosen, and $why what there is to know about it (maintenance task 80), as a box in a form's line has them.
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $cards [value, the button's id, name, line]
 */
function resurrection_staff_kinds(string $legend, string $name, array $cards, string $chosen, string $wrong = '', string $why = ''): string {
    $out = '';
    foreach ($cards as [$value, $id, $words, $line]) {
        $out .= "<label><input type='radio' name='" . resurrection_admin_text($name) . "' id='" . resurrection_admin_text($id) . "' value='" . resurrection_admin_text($value) . "'" . ($value === $chosen ? ' checked' : '') . '><span><b>'
            . resurrection_admin_text($words) . '</b><small>' . resurrection_admin_text($line) . '</small></span></label>';
    }
    $said = array_keys(array_filter([$name . '-why' => $why !== '', $name . '-wrong' => $wrong !== '']));
    return "<fieldset class='rz-kinds" . ($wrong === '' ? '' : ' rz-badfield') . "'" . ($said === [] ? '' : " aria-describedby='" . resurrection_admin_text(implode(' ', $said)) . "'") . '><legend>' . resurrection_admin_text($legend) . '</legend>'
        . ($why === '' ? '' : "<p class='rz-form-help rz-swhy' id='" . resurrection_admin_text($name) . "-why'>" . resurrection_admin_text($why) . '</p>') . $out
        . ($wrong === '' ? '' : "<p class='rz-set-refused' id='" . resurrection_admin_text($name) . "-wrong'>" . resurrection_admin_text($wrong) . '</p>') . '</fieldset>';
}

/**
 * Boxes to tick, a line each: what it is, and a quiet word or two about it. $legend names them for a screen reader.
 * @param list<array{0: string, 1: string, 2: string}> $boxes [value, name, word]
 */
function resurrection_staff_ticks(string $legend, string $name, array $boxes): string {
    $out = '';
    foreach ($boxes as [$value, $words, $said]) {
        $out .= "<label><input type='checkbox' name='" . resurrection_admin_text($name) . "' value=\"" . resurrection_admin_text($value) . '"><span>' . resurrection_admin_text($words)
            . ($said === '' ? '' : ' <small>' . resurrection_admin_text($said) . '</small>') . '</span></label>';
    }
    return "<fieldset class='rz-sticks'><legend class='rz-sr'>" . resurrection_admin_text($legend) . '</legend>' . $out . '</fieldset>';
}

/** How long ago something was, in one unit, to stand in a line: "just now", "a minute ago", "3 hours ago", "2 days ago"; '' for a time that is none. */
function resurrection_staff_ago(?string $stored, int $now): string {
    $when = $stored === null || $stored === '' || str_starts_with($stored, '0000') ? false : strtotime($stored);
    if ($when === false) return '';
    foreach ([[86400, 'a day ago', '%s days ago'], [3600, 'an hour ago', '%s hours ago'], [60, 'a minute ago', '%s minutes ago']] as [$length, $one, $many]) {
        $count = intdiv($now - $when, $length);
        if ($count > 0) return $count === 1 ? (string)translate_inline($one) : (string)sprintf_translate($many, number_format($count));
    }
    return (string)translate_inline('just now');
}

/** A text with a capital at its beginning, where it begins a sentence. */
function resurrection_staff_begins(string $text): string {
    return mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($text, 1, null, 'UTF-8');
}

/** The first words of a text, on one line and without color codes, or with them ($codes): cut between two words, or inside one that is too long, with "..." after. */
function resurrection_staff_first_words(string $text, int $most = 40, bool $codes = false): string {
    $text = trim((string)preg_replace('/\s+/u', ' ', mb_scrub($codes ? $text : (string)full_sanitize(str_replace('`n', ' ', $text)), 'UTF-8')));
    if (mb_strlen($text, 'UTF-8') <= $most) return $text;
    $cut = mb_substr($text, 0, $most + 1, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
    return rtrim(mb_substr($cut, 0, $space === false || $space < intdiv($most, 2) ? $most : $space, 'UTF-8'), ' .,;:') . '...';
}
