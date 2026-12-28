<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The Game log's view (gamelog.php; maintenance task 17, docs/history/maintenance/MAINT17-20261203.md, "The Game log"): one category, a find
 * in the entries' text and a date range, each a GET parameter, all of them together, paged. 1.1.2's addresses keep
 * working: cat= (a category) and start= (the first entry shown, now counted in pages of RESURRECTION_GAME_LOG_PAGE).
 * Every value is checked before use and bound in the SQL. The evidence doc gives each query's cost against the table's
 * indexes (PRIMARY on logid, `date` on category and date). Since maintenance task 74 the find is one form and the entries
 * are lines under their day (lib/staff_parts.php), on Staff Home too.
 */

require_once __DIR__ . '/staff_parts.php';

/** Entries a page. */
const RESURRECTION_GAME_LOG_PAGE = 50;

/**
 * The filters a request asks for, checked: cat (a category, up to the 255 characters 1.1.2's check allowed), q (a find,
 * up to 100 characters), from and to (dates, YYYY-MM-DD) and start (the first entry shown, an offset). Null when one is
 * not a value this page takes.
 * @param array<string, mixed> $get
 * @return array{cat: string, q: string, from: string, to: string, start: int}|null
 */
function resurrection_game_log_filters(array $get): ?array {
    $filters = ['cat' => '', 'q' => '', 'from' => '', 'to' => '', 'start' => 0];
    foreach (['cat' => 255, 'q' => 100, 'from' => 10, 'to' => 10, 'start' => 9] as $name => $length) {
        if (!array_key_exists($name, $get)) continue;
        $value = $get[$name];
        if (!is_string($value) || strlen($value) > ($name === 'q' ? 400 : $length) || !mb_check_encoding($value, 'UTF-8')) return null;
        if ($name === 'q') {
            $value = trim($value);
            if (mb_strlen($value, 'UTF-8') > $length) return null;
        }
        if ($name === 'start') {
            if ($value === '') continue;
            if (!preg_match('/\A[0-9]{1,9}\z/', $value)) return null;
            $filters['start'] = (int)$value;
            continue;
        }
        if (($name === 'from' || $name === 'to') && $value !== '') {
            if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        }
        $filters[$name] = $value;
    }
    // A range given the wrong way round is read the right way round.
    if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
    return $filters;
}

/**
 * The WHERE clause and its values for the filters (the table is aliased g); with $category false the category is left
 * out (the filter's counts).
 * @param array{cat: string, q: string, from: string, to: string, start: int} $filters
 * @return array{0: string, 1: list<string>}
 */
function resurrection_game_log_where(array $filters, bool $category = true): array {
    $terms = [];
    $parameters = [];
    if ($category && $filters['cat'] !== '') { $terms[] = 'g.category = ?'; $parameters[] = $filters['cat']; }
    if ($filters['from'] !== '') { $terms[] = 'g.date >= ?'; $parameters[] = $filters['from'] . ' 00:00:00'; }
    if ($filters['to'] !== '') { $terms[] = 'g.date < ?'; $parameters[] = date('Y-m-d', (int)strtotime($filters['to'] . ' +1 day')) . ' 00:00:00'; }
    if ($filters['q'] !== '') { $terms[] = "g.message LIKE ? ESCAPE '!'"; $parameters[] = '%' . strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
    return [$terms === [] ? '' : ' WHERE ' . implode(' AND ', $terms), $parameters];
}

/**
 * How many entries each category holds under the find and the dates.
 * @param array{cat: string, q: string, from: string, to: string, start: int} $filters
 * @return array<string, int>
 */
function resurrection_game_log_categories(array $filters): array {
    [$where, $parameters] = resurrection_game_log_where($filters, false);
    $counts = [];
    foreach (db_query('SELECT g.category, COUNT(*) AS n FROM ' . db_prefix('gamelog') . ' g' . $where . ' GROUP BY g.category', true, $parameters) as $row) {
        $counts[(string)$row['category']] = (int)$row['n'];
    }
    return $counts;
}

/**
 * The page's address for these filters with some changed (a new filter starts at the first page). Empty values are left
 * out, so the page with nothing chosen is gamelog.php and a category alone is 1.1.2's gamelog.php?cat=X.
 * @param array{cat: string, q: string, from: string, to: string, start: int} $filters
 * @param array<string, string|int> $change
 */
function resurrection_game_log_url(array $filters, array $change): string {
    if (!array_key_exists('start', $change)) $change['start'] = 0;
    $query = [];
    foreach (array_merge($filters, $change) as $name => $value) {
        if ($value === '' || ($name === 'start' && (int)$value === 0)) continue;
        $query[$name] = (string)$value;
    }
    $url = $query === [] ? 'gamelog.php' : 'gamelog.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    addnav('', $url);
    return $url;
}

/**
 * The find: the box, "About", every category with how many entries the find and the dates leave in it, and the dates under
 * a line that opens, open while one is set. "Clear" takes all of it away.
 * @param array{cat: string, q: string, from: string, to: string, start: int} $filters
 */
function resurrection_game_log_form(array $filters): string {
    $counts = resurrection_game_log_categories($filters);
    $options = [['', sprintf(translate_inline('Everything (%s)'), number_format(array_sum($counts)))]];
    if ($filters['cat'] !== '' && !isset($counts[$filters['cat']])) $counts[$filters['cat']] = 0;
    ksort($counts, SORT_STRING);
    foreach ($counts as $category => $count) $options[] = [(string)$category, $category . ' (' . number_format($count) . ')'];
    $dates = '';
    foreach (['from' => translate_inline('From'), 'to' => translate_inline('To')] as $name => $label) {
        $dates .= '<div class="rz-field"><label for="rz-find-' . $name . '">' . resurrection_admin_text($label) . '</label><input type="date" name="' . $name . '" id="rz-find-' . $name . '" value="' . resurrection_admin_text($filters[$name]) . '"></div>';
    }
    $dated = $filters['from'] !== '' || $filters['to'] !== '';
    return resurrection_staff_find('gamelog.php', [
        'box' => ['name' => 'q', 'label' => translate_inline('Find in the log'), 'value' => $filters['q'], 'most' => 100],
        'choice' => ['name' => 'cat', 'label' => translate_inline('About'), 'options' => $options, 'chosen' => $filters['cat']],
        'button' => translate_inline('Find'),
        'clear' => $dated || $filters['q'] !== '' || $filters['cat'] !== '' ? [translate_inline('Clear'), 'gamelog.php'] : null,
        'under' => '<details class="rz-fold rz-sfind-more"' . ($dated ? ' open' : '') . '><summary><b>' . resurrection_admin_text(translate_inline('Between Two Dates')) . '</b></summary><div class="rz-sfind-dates">' . $dates . '</div></details>',
    ]);
}

/**
 * The log's rows (date, category, message, who and the account's name) as resurrection_staff_log() takes them.
 * @param list<array<string, mixed>> $rows
 * @return list<array{date: string, words: string, who: string, about: string}>
 */
function resurrection_game_log_entries(array $rows): array {
    return array_map(static fn (array $row): array => ['date' => (string)$row['date'], 'words' => (string)$row['message'],
        'who' => resurrection_game_log_actor((int)$row['who'], $row['name'] === null ? null : (string)$row['name']), 'about' => (string)$row['category']], $rows);
}

/**
 * The line over the list: how many match and which are shown.
 * @param array{cat: string, q: string, from: string, to: string, start: int} $filters
 */
function resurrection_game_log_summary(array $filters, int $total, int $page, int $pages): string {
    if ($total === 0) return translate_inline('No entry matches.');
    $first = min($total, $filters['start'] + 1);
    $last = min($total, $filters['start'] + RESURRECTION_GAME_LOG_PAGE);
    if ($first > $last || $filters['start'] >= $total) return sprintf(translate_inline('%s entries match; this page is past the last of them.'), number_format($total));
    return sprintf($total === 1 ? translate_inline('%s entry matches; showing %s to %s (page %s of %s).') : translate_inline('%s entries match; showing %s to %s (page %s of %s).'),
        number_format($total), number_format($first), number_format($last), number_format($page), number_format($pages));
}

/**
 * Who wrote an entry, in words: the account's name; "The game" for an entry no account wrote (daily maintenance, the
 * mail transport, an installer step: who is 0); a number for an account deleted since. 1.1.2 printed "( )" for both.
 */
function resurrection_game_log_actor(int $who, ?string $name): string {
    if ($who === 0) return translate_inline('The game');
    if ($name === null || $name === '') return sprintf(translate_inline('Account %s (deleted)'), $who);
    return $name;
}
