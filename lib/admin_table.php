<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/*
 * Staff lists as real tables (maintenance task 15; docs/UI-DESIGN-SPEC.md, "Admin tables"). A list has a caption and a
 * header row of <th scope="col"> cells; each body cell carries its column's name in data-label, which the stylesheet
 * shows above the value when a row becomes a card on a phone; a row's actions are named buttons and links in one
 * Actions column. The helpers return markup: the page prints it with rawoutput() and the values with output_notl(), as
 * before, so colour codes and escaping stay as each page had them.
 */

/** The text of a label, escaped once for an attribute or for markup. */
function resurrection_admin_text(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A list's opening: the table, its caption and its header row.
 * @param string $caption the caption, already translated (plain text)
 * @param list<string|array{0: string, 1: string}> $columns each a plain label, or [label, href] for a column whose
 *        heading is a link (a sort); labels are already translated
 */
function resurrection_admin_table_open(string $caption, array $columns, string $class = ''): string {
    // The box scrolls, not the page, if a list must be wider than the screen; the table inside takes the box's width.
    $out = "<div class='rz-admin-scroll'><table class='rz-admin-table" . ($class !== '' ? ' ' . resurrection_admin_text($class) : '') . "'>"
        . "<caption>" . resurrection_admin_text($caption) . "</caption><thead><tr class='trhead'>";
    foreach ($columns as $column) {
        if (is_array($column)) {
            $out .= "<th scope='col'><a href=\"" . resurrection_admin_text($column[1]) . "\">" . resurrection_admin_text($column[0]) . "</a></th>";
        } else {
            $out .= "<th scope='col'>" . resurrection_admin_text($column) . "</th>";
        }
    }
    return $out . "</tr></thead><tbody>";
}

/** A body row's opening, in the game's zebra. */
function resurrection_admin_row(int $index, string $class = ''): string {
    return "<tr class='" . ($index % 2 ? 'trlight' : 'trdark') . ($class !== '' ? ' ' . resurrection_admin_text($class) : '') . "'>";
}

/** A body cell's opening, named for its column (the label shown above the value on a phone). */
function resurrection_admin_cell(string $label, string $class = ''): string {
    return "<td data-label=\"" . resurrection_admin_text($label) . "\"" . ($class !== '' ? " class='" . resurrection_admin_text($class) . "'>" : ">");
}

/** The Actions cell's opening: its buttons and links sit in one wrapping row. */
function resurrection_admin_actions(string $label): string {
    return resurrection_admin_cell($label, 'rz-row-actions') . "<div class='rz-actions'>";
}

/** The Actions cell's close. */
function resurrection_admin_actions_close(): string {
    return "</div></td>";
}

/** A group heading inside a list (one tbody a group): a header cell that spans the row. */
function resurrection_admin_group(string $name, int $columns): string {
    return "</tbody><tbody><tr class='rz-admin-group'><th scope='rowgroup' colspan='" . max(1, $columns) . "'>" . resurrection_admin_text($name) . "</th></tr>";
}

/**
 * A list's filter (maintenance task 16; the bans' spans of task 15): a row of chips, each a link to an address the list
 * always answered, the chosen one marked by aria-current. Every chip is offered to the navigation check.
 * @param list<array{0: string, 1: string, 2: bool}> $chips [label, address, chosen], labels already translated
 */
function resurrection_admin_filter(string $name, string $label, array $chips): string {
    $out = "<nav class='rz-filter' aria-label=\"" . resurrection_admin_text($name) . "\"><span class='rz-filter-label' aria-hidden='true'>"
        . resurrection_admin_text($label) . "</span>";
    foreach ($chips as [$text, $href, $chosen]) {
        addnav('', $href);
        $out .= "<a class='rz-filter-chip' href=\"" . resurrection_admin_text($href) . "\"" . ($chosen ? " aria-current='true'" : '') . ">"
            . resurrection_admin_text($text) . "</a>";
    }
    return $out . "</nav>";
}

/** A link among a row's actions, offered to the navigation check. */
function resurrection_admin_link(string $label, string $href): string {
    addnav('', $href);
    return "<a href=\"" . resurrection_admin_text($href) . "\">" . resurrection_admin_text($label) . "</a>";
}

/**
 * A POST button among a row's actions: its form carries $fields (the CSRF and intent fields the page's write checks).
 * The action is offered to the navigation check. Maintenance task 20: it no longer asks in the browser (its fourth
 * argument, a data-rz-confirm question, is gone); a one-way action asks on a page from the server instead, through
 * resurrection_staff_question() in its handler.
 */
function resurrection_admin_post(string $label, string $url, string $fields): string {
    addnav('', $url);
    return "<form method='POST' action=\"" . resurrection_admin_text($url) . "\">" . $fields . "<button type='submit'>"
        . resurrection_admin_text($label) . "</button></form>";
}

/**
 * Maintenance task 20 (docs/history/maintenance/MAINT20-20261204.md; docs/UI-DESIGN-SPEC.md, "Staff screens"): a one-way staff action asks
 * on a page from the server, and nowhere else. The action's handler calls this once it has checked the request (its CSRF
 * token, and its one-use intent, spent, where the action has one) and before it changes anything.
 *
 * - The answer to the question, the same POST with confirmed=1, returns here, and the action goes on.
 * - Any other request (the first press of the button) shows the question and ends the page: nothing has changed. The
 *   question names the thing ($thing) and says what is lost ($lines, plain text, a paragraph each). Its button, named for
 *   what it does ($button), posts back to $url with $hidden (the action's own fields, as the button posted them), a fresh
 *   CSRF token, a fresh one-use intent for the same action and state where the action has one ($intent, [scope,
 *   context]), and confirmed=1; Cancel, beside it, is a link back to $back, where the staff member was.
 * - The question is a raised card with a border (Maintenance task 48): the question its heading, the button that acts
 *   outlined in the damage color, Cancel beside it.
 * - A confirmed value other than 1 is refused (400), with the way back, before anything changes.
 *
 * $title is the page's title for the refusal; $popup draws the question on a page outside forced navigation: a paper (the
 * mail, the Message of the day; maintenance task 70), or a host's own window.
 *
 * $own is what a drawn question has of its own (maintenance task 73, a player deleting their character): 'said', HTML in place of
 * $thing and $lines; 'cancel', the words of the link back; 'after', HTML under the card, a line that opens; 'once', its button is pressed
 * once (resurrection_button_once()).
 *
 * Maintenance task 78b: a line that is a list is drawn as one, and a hidden field whose value is a list is sent as one, each value in a
 * field of that name (Modules, several at once).
 * @param list<string|list<string>> $lines
 * @param array{0: string, 1: string}|null $intent
 * @param array<string, string|list<string>> $hidden
 * @param array{said?: string, cancel?: string, after?: string, once?: bool} $own
 */
function resurrection_staff_question(string $url, string $title, string $question, string $thing, array $lines, string $button, string $back,
    ?array $intent = null, array $hidden = [], bool $popup = false, array $own = []): void {
    if (array_key_exists('confirmed', $_POST)) {
        if ($_POST['confirmed'] === '1') return;
        $way = [translate_inline('Go back'), $back];
        if ($popup) resurrection_refuse_popup(400, 'Invalid request.', $title, 'That answer is not one the question offered. Nothing was changed.', $way);
        resurrection_refuse_page(400, 'Invalid request.', $title, 'That answer is not one the question offered. Nothing was changed.', $way);
    }
    addnav('', $url);
    addnav('', $back);
    $fields = $intent === null ? resurrection_csrf_field() : resurrection_action_fields($intent[0], $intent[1]);
    foreach ($hidden as $name => $values) {
        foreach ((array)$values as $value) $fields .= "<input type='hidden' name=\"" . resurrection_admin_text($name) . "\" value=\"" . resurrection_admin_text($value) . "\">";
    }
    $out = "<section class='rz-ask rz-staff-question' aria-labelledby='rz-staff-question-title'><h2 id='rz-staff-question-title'>"
        . resurrection_admin_text($question) . "</h2>" . ($own['said'] ?? "<p class='rz-ask-name'><strong>" . resurrection_admin_text($thing) . "</strong></p>");
    foreach (isset($own['said']) ? [] : $lines as $line) $out .= resurrection_staff_question_line($line);
    $out .= "<form action=\"" . resurrection_admin_text($url) . "\" method='POST' class='rz-askbar'>" . $fields
        . "<input type='hidden' name='confirmed' value='1'><button type='submit' class='button rz-button-danger'" . (empty($own['once']) ? '' : resurrection_button_once()) . ">" . resurrection_admin_text($button) . "</button> "
        . "<a class='button' href=\"" . resurrection_admin_text($back) . "\">" . resurrection_admin_text($own['cancel'] ?? translate_inline('Cancel')) . "</a></form></section>" . ($own['after'] ?? '');
    rawoutput($out);
    if ($popup && resurrection_paper_active()) paper_footer();
    if ($popup) popup_footer();
    page_footer();
}

/**
 * A question's line, a paragraph, or a list.
 * @param string|list<string> $line
 */
function resurrection_staff_question_line(string|array $line): string {
    if (is_string($line)) return "<p>" . resurrection_admin_text($line) . "</p>";
    return "<ul class='rz-ask-list'>" . implode('', array_map(static fn (string $item): string => '<li>' . resurrection_admin_text($item) . '</li>', $line)) . '</ul>';
}

/** Why a row has no button for an action (an active mount cannot be deleted): said in the row, in words. */
function resurrection_admin_note(string $text): string {
    return "<span class='rz-action-note'>" . resurrection_admin_text($text) . "</span>";
}

/** An empty list's one row, in words. */
function resurrection_admin_empty(string $text, int $columns): string {
    return resurrection_admin_row(0) . "<td colspan='" . max(1, $columns) . "' class='rz-admin-empty'>" . resurrection_admin_text($text) . "</td></tr>";
}

/** The line over a list (.rz-admin-summary): its count in words and which rows are shown. */
function resurrection_admin_summary(string $text): string {
    return "<p class='rz-admin-summary'>" . resurrection_admin_text($text) . "</p>";
}

/** A list's close. */
function resurrection_admin_table_close(): string {
    return "</tbody></table></div>";
}

/**
 * Page links for a staff list: Previous, the page numbers around this one, and Next, each a link offered to the
 * navigation check. $link builds a page's address from its number. Each link carries the stylesheet's tap-target class
 * (maintenance task 42): a one-digit page number alone is narrower than 44px on a phone. $ends names the two ends, already
 * translated (the game log's Newer and Older, maintenance task 74).
 * @param callable(int): string $link
 * @param array{0: string, 1: string}|null $ends
 */
function resurrection_admin_pager(int $page, int $pages, callable $link, string $label, ?array $ends = null): string {
    if ($pages <= 1) return '';
    $out = "<nav class='rz-pager rz-admin-pager' aria-label=\"" . resurrection_admin_text($label) . "\">";
    $item = static function (string $text, ?string $href, bool $current = false): string {
        if ($href === null) return "<span class='button rz-pager-off' aria-disabled='true'>" . resurrection_admin_text($text) . "</span>";
        addnav('', $href);
        return "<a class='rz-tap button" . ($current ? " rz-pager-current" : '') . "' href=\"" . resurrection_admin_text($href) . "\"" . ($current ? " aria-current='page'" : '') . ">" . resurrection_admin_text($text) . "</a>";
    };
    $out .= $item($ends[0] ?? translate_inline('Previous'), $page > 1 ? $link($page - 1) : null);
    $first = max(1, $page - 3);
    $last = min($pages, $page + 3);
    if ($first > 1) $out .= $item('1', $link(1)) . ($first > 2 ? "<span class='rz-pager-gap' aria-hidden='true'>&hellip;</span>" : '');
    for ($n = $first; $n <= $last; $n++) $out .= $item((string)$n, $link($n), $n === $page);
    if ($last < $pages) $out .= ($last < $pages - 1 ? "<span class='rz-pager-gap' aria-hidden='true'>&hellip;</span>" : '') . $item((string)$pages, $link($pages));
    $out .= $item($ends[1] ?? translate_inline('Next'), $page < $pages ? $link($page + 1) : null);
    return $out . "</nav>";
}
