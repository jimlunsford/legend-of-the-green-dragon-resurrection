<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/configuration_descriptors.php';
require_once __DIR__ . '/dump_item.php';
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/village_map.php';
/**
 * The help and About (Maintenance task 72, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The help" and "About"): what
 * petition.php's help, Multiple Cities' part of it and about.php share. The words keep the strings they have, codes and all, so
 * that a host's translation still finds them; their colors go here, when a line is shown. Nothing here stores anything:
 * getsetting() writes the default of a setting with no row, so a setting is read by resurrection_setting_now().
 */

/** The help's own address, which its parts lead back to. */
const RESURRECTION_HELP = 'petition.php?op=faq';

/** A setting as the game uses it: the stored value, else the default the game reads it with, inside its range. Writes nothing. */
function resurrection_setting_now(string $name): string {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return (string)resurrection_bounded_setting($name, $settings[$name] ?? resurrection_core_defaults()[$name] ?? '');
}

/** A text of the page's own, translated, as plain text for HTML. */
function resurrection_help_plain(string $text): string {
    return resurrection_plain_text(translate_inline($text));
}

/** A heading the page had, in title case; a host that has translated the old words has its own. Plain text for HTML. */
function resurrection_help_heading(string $before, string $now): string {
    $words = (string)translate_inline($before);
    return resurrection_plain_text(trim((string)full_sanitize($words === $before ? translate_inline($now) : $words)));
}

/**
 * Put a line in a text of paragraphs: the line as output() takes it, its values in place, without its colors. A line's end
 * (`n) ends the paragraph. $html is output()'s: the line holds HTML.
 *
 * @param list<string> $text the paragraphs so far, HTML
 * @param list<mixed> $values
 */
function resurrection_help_line(array &$text, string $line, array $values = [], bool $html = false): void {
    $words = resurrection_village_plain(resurrection_shop_words($line, $values));
    $button = (string)tlbutton_pop();
    foreach (explode('`n', $words) as $number => $part) {
        if ($number > 0 || $text === []) $text[] = '';
        $part = trim($part) === '' ? '' : trim(resurrection_nav_label($part, $html));
        $last = (int)array_key_last($text);
        if ($number === 0) $part = $button . $part;
        if ($part !== '') $text[$last] .= ($text[$last] === '' ? '' : ' ') . $part;
    }
}

/**
 * The paragraphs, on the page.
 *
 * @param list<string> $text resurrection_help_line()'s
 */
function resurrection_help_text(array $text): string {
    $html = '';
    foreach ($text as $paragraph) if ($paragraph !== '') $html .= '<p>' . $paragraph . "</p>\n";
    return $html;
}

/**
 * Ask a question, a line as output() takes it, its values in place: its number goes with its colors when it is shown. $html is
 * output()'s, and $then a second line of the same question.
 *
 * @param array<array-key, array{question: string, answer: list<string>}> $asked the questions so far
 * @param list<mixed> $values
 */
function resurrection_help_ask(array &$asked, string $line, array $values = [], bool $html = false, string $then = ''): void {
    $words = resurrection_shop_words($line, $values) . ($then === '' ? '' : ' ' . resurrection_shop_words($then));
    $words = resurrection_shop_trim(resurrection_village_plain($words));
    // The translator's link stands with the answer: a press on it inside the line would not open the line.
    $button = (string)tlbutton_clear();
    $words = (string)preg_replace('/\A[0-9]+[.)](?:[a-z][.)])?\s+/', '', $words);
    $asked[] = ['question' => implode('<br>', array_map(static fn (string $part): string => trim(resurrection_nav_label($part, $html)), explode('`n', $words))),
        'answer' => $button === '' ? [] : [$button]];
}

/**
 * A line of the answer to the last question, or of the last part of the primer, as resurrection_help_line() takes one.
 *
 * @param array<array-key, array{question: string, answer: list<string>}> $asked
 * @param list<mixed> $values
 */
function resurrection_help_say(array &$asked, string $line, array $values = [], bool $html = false): void {
    $last = array_key_last($asked);
    if ($last !== null) resurrection_help_line($asked[$last]['answer'], $line, $values, $html);
}

/**
 * Questions, each a line that opens its answer on the page, with no script; $first: the first one stands open.
 *
 * @param list<array{question: string, answer: list<string>}> $questions
 */
function resurrection_help_questions(array $questions, bool $first = false): string {
    $html = '';
    foreach ($questions as $number => $asked) {
        $html .= '<details class="rz-fold"' . ($first && $number === 0 ? ' open' : '') . '><summary><b>' . $asked['question'] . '</b></summary>' . "\n" . '<div class="rz-tale">'
            . resurrection_help_text($asked['answer']) . "</div></details>\n";
    }
    return '<div class="rz-folds">' . $html . '</div>';
}

/**
 * The primer: a link to each of its parts, two in a row, $welcome, then each part under its heading, HTML, and two quiet links.
 *
 * @param array<string, array{question: string, answer: list<string>}> $parts by the end of each heading's id
 */
function resurrection_help_parts(array $parts, string $welcome): string {
    global $session;
    $links = $text = '';
    foreach ($parts as $id => $part) {
        $links .= '<li><a href="#rz-primer-' . $id . '">' . $part['question'] . "</a></li>\n";
        $text .= '<h2 id="rz-primer-' . $id . '">' . $part['question'] . "</h2>\n" . resurrection_help_text($part['answer']);
    }
    [$back, $words] = empty($session['loggedin']) ? ['home.php', 'Home'] : ['badnav.php', 'Back to the Game'];
    return '<ul class="rz-also rz-also-two rz-parts">' . $links . '</ul><div class="rz-tale rz-primer">' . $welcome . $text . '</div>'
        . '<div class="rz-foot"><ul class="rz-also rz-people-links"><li><a href="' . RESURRECTION_HELP . '">' . resurrection_help_plain('Help') . '</a></li><li><a href="' . $back . '">' . resurrection_help_plain($words) . '</a></li></ul></div>';
}

/** A part of the help: its title, and the way back to the help beside it. */
function resurrection_help_header(string $title): void {
    paper_header($title);
    resurrection_way_out(RESURRECTION_HELP, 'Help');
}

/**
 * The help's topics, each a row that is one link: its address, its title and what it is about, plain text, translated.
 *
 * @param list<array{0: string, 1: string, 2: string}> $topics
 */
function resurrection_help_topics(array $topics): string {
    $html = '';
    foreach ($topics as [$link, $title, $about]) {
        $html .= '<li><a href="' . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"><b>' . resurrection_plain_text($title) . '</b><small>'
            . resurrection_plain_text($about) . "</small></a></li>\n";
    }
    return '<ul class="rz-topics">' . $html . '</ul>';
}

/**
 * What faq-toc gave back as topics, which stand under the help's own: Multiple Cities gives its part so. Anything that is no
 * topic is left out.
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function resurrection_help_given(mixed $args): array {
    $topics = is_array($args) && is_array($args['topics'] ?? null) ? $args['topics'] : [];
    $given = [];
    foreach ($topics as $topic) {
        if (is_array($topic) && is_string($topic[0] ?? null) && is_string($topic[1] ?? null) && $topic[0] !== '') $given[] = [$topic[0], $topic[1], is_string($topic[2] ?? null) ? $topic[2] : ''];
    }
    return $given;
}

// ---------------------------------------------------------------------------------------------------------------------
// About.
// ---------------------------------------------------------------------------------------------------------------------

/** About's four choices: each one's address and its words. */
const RESURRECTION_ABOUT_CHOICES = ['about.php' => 'The Game', 'about.php?op=setup' => 'Its Settings', 'about.php?op=listmodules' => 'Its Modules', 'about.php?op=license' => 'License'];

/** The four choices in a row, as the Crier's Board has its own; the first is the page they stand on. */
function resurrection_about_choices(): string {
    $html = '';
    foreach (RESURRECTION_ABOUT_CHOICES as $link => $words) {
        if (is_blocked($link)) continue;
        addnav('', $link);
        $html .= '<a class="button" href="' . $link . '"' . ($link === 'about.php' ? ' aria-current="page"' : '') . '><span>' . resurrection_help_plain($words) . '</span></a>';
    }
    return '<nav class="rz-boardtabs rz-aboutnav" aria-label="' . resurrection_help_plain('About') . '">' . $html . '</nav>';
}

/** The page's way out: an ordinary nav too, so that a template without a place beside the title has it in the menu. */
function resurrection_about_way(string $link, string $label): void {
    addnav(\Resurrection\Ui\WayOut::LEAVE);
    addnav($label, $link);
    resurrection_way_out($link, $label);
}

/**
 * Around the authors' own code, before each of its two parts (lib/about/about_default.php): "1", their text, whose colors the
 * page's style leaves out, and "2", the server's own words, which keep theirs. With no such words the part is not shown, its
 * line among it. '' ends the last one.
 */
function resurrection_about_part(string $part): void {
    global $settings;
    // Theirs is getsetting(), which would write a row where there is none.
    if (!is_array($settings)) loadsettings();
    $settings['impressum'] ??= '';
    // A color the part before left open ends with it.
    output_notl('`0');
    if ($part !== '1') rawoutput('</div>');
    if ($part === '1') rawoutput("<div class='rz-about-authors'>");
    if ($part === '2') rawoutput("<div class='rz-about-host'" . (trim(resurrection_setting_now('impressum')) === '' ? ' hidden' : '') . '>');
}

/**
 * A module as Its Modules lists it: its name, its version, "Download" or what is said in its place, and its author's credit
 * under them, as the module wrote it, its lines and links too, without colors.
 *
 * @param array<string, mixed> $row a row of the modules table
 */
function resurrection_about_module(array $row): string {
    $download = trim((string)$row['download']);
    $side = '';
    if (preg_match('/\A(?:https?|ftps?):/i', $download) === 1) {
        $side = "<a class='rz-tap' href='" . htmlspecialchars($download, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' target='_blank' rel='noopener noreferrer' aria-label='"
            . resurrection_plain_text(resurrection_shop_format('Download: %s', [full_sanitize((string)$row['formalname'])])) . "'>" . resurrection_help_plain('Download') . '</a>';
    } elseif ($download !== '' && $download !== 'core_module') {
        // Whatever else a maker wrote there: "not publicly released", "contact admin".
        $side = "<span class='rz-mod-ask'>" . resurrection_help_plain('`$Contact Admin for Release') . '</span>';
    }
    $credit = trim(resurrection_nav_label(resurrection_village_plain((string)$row['moduleauthor']), true));
    return '<li><b>' . resurrection_plain_text((string)$row['formalname']) . "</b> <span class='rz-mod-version'>" . resurrection_plain_text((string)$row['version']) . '</span> ' . $side
        . ($credit === '' ? '' : '<small>' . $credit . '</small>') . "</li>\n";
}

/** "1 day", "180 days", or "For good" where 0 keeps it. */
function resurrection_about_days(int $days): string {
    if ($days <= 0) return (string)translate_inline('For good');
    return $days === 1 ? (string)translate_inline('1 day') : resurrection_shop_format('%s days', [number_format($days)]);
}

/** A length of time in whole hours and minutes, "4 hours, 48 minutes"; less than a minute says so. */
function resurrection_about_lasts(int $seconds): string {
    $names = translate_inline(['hour' => 'hour', 'hours' => 'hours', 'minute' => 'minute', 'minutes' => 'minutes'], 'datetime');
    $minutes = intdiv(max(0, $seconds), 60);
    $parts = [];
    foreach (['hour' => intdiv($minutes, 60), 'minute' => $minutes % 60] as $name => $count) {
        if ($count > 0) $parts[] = number_format($count) . ' ' . $names[$count === 1 ? $name : $name . 's'];
    }
    return $parts === [] ? (string)translate_inline('less than a minute') : implode(', ', $parts);
}

/**
 * Its Settings, as the game uses them now: each heading with its rows, a name and a value, plain text, translated.
 *
 * @return list<array{title: string, rows: list<array{0: string, 1: string}>}>
 */
function resurrection_about_settings(): array {
    $now = static fn (string $name): string => resurrection_setting_now($name);
    $number = static fn (string $name): string => number_format((int)resurrection_setting_now($name));
    $said = static fn (string $words): string => (string)translate_inline($words);
    $yes = static fn (string $name): string => (string)translate_inline(resurrection_setting_now($name) ? 'Yes' : 'No', 'showform');
    $percent = static fn (string $name): string => resurrection_shop_number(resurrection_setting_now($name)) . '%';
    // A letter's most, rounded as the letter's page rounds it (resurrection_mail_most()): the setting counts bytes.
    $bytes = (int)$now('mailsizelimit');
    $round = 10 ** max(0, strlen((string)$bytes) - 2);
    $letters = intdiv($bytes, $round) * $round;

    $fighting = [['Players can attack each other', $yes('pvp')]];
    if ($now('pvp')) array_push($fighting, ['Attacks a day', $number('pvpday')], ['Days a new player is safe', $number('pvpimmunity')], ['Experience that ends the safety', $number('pvpminexp')]);
    $bank = [['Most forest fights left that still earn interest', $number('fightsforinterest')], ['Lowest interest', $percent('mininterest')], ['Highest interest', $percent('maxinterest')],
        ['Gold you can borrow, for each level', $number('borrowperlevel')], ['Players can send gold', $yes('allowgoldtransfer')]];
    if ($now('allowgoldtransfer')) array_push($bank, ['Level to send gold from', $number('mintransferlev')], ['Most in one gift, for each level of who gets it', $number('transferperlevel')],
        ['Gifts a player can get a day', $number('transferreceive')], ['Most you can send a day, for each of your levels', $number('maxtransferout')]);
    $minutes = (int)$now('LOGINTIMEOUT') / 60;
    $groups = [
        'Fighting Other Players' => $fighting,
        'Starting Out' => [['Gold to start with', $number('newplayerstartgold')], ['Forest fights a day', $number('turns')], ['Rude words in talk', $said($now('soap') ? 'Filtered' : 'Not Filtered')]],
        'New Days' => [['Game days in a real day', $number('daysperday')], ['Extra uses of your specialty a day', $number('specialtybonus')], ['Creatures always drop at least a quarter of their gold', $yes('dropmingold')]],
        'The Bank' => $bank,
        'Mail' => [['Longest letter', $letters === 1 ? $said('about 1 letter') : resurrection_shop_format('about %s letters', [number_format($letters)])],
            ['Letters that fill a mailbox', $now('onlyunreadmails') ? resurrection_shop_format('%s unread', [$number('inboxlimit')]) : $number('inboxlimit')], ['Days a letter is kept', $number('oldmail')]],
        'How Long Things Are Kept' => [['Talk in the open', $said('For good')], ['Talk in closed rooms, and news', resurrection_about_days((int)$now('expirecontent'))], ['A character nobody ever played', resurrection_about_days((int)$now('expiretrashacct'))],
            ['A character at level 1 with no dragon kills', resurrection_about_days((int)$now('expirenewacct'))], ['Any other character nobody plays', resurrection_about_days((int)$now('expireoldacct'))],
            ["Time until you're logged out", resurrection_shop_format('%s minutes', [resurrection_shop_number(round($minutes, 1))])]],
    ];
    $shown = [];
    foreach ($groups as $heading => $rows) $shown[] = ['title' => $said($heading), 'rows' => array_map(static fn (array $row): array => [$said($row[0]), $row[1]], $rows)];
    return $shown;
}

/**
 * What the modules add through showsettings, as text: the titles, names and values they give, in their order. A setting is
 * written as showform() takes it, "Name,viewonly" under "Title,title". The value is the module's own, else the stored setting of
 * that name, as before; one that is not there leaves the row with its name alone.
 *
 * @return list<array{title: string, rows: list<array{0: string, 1: ?string}>}> a note is a row whose value is null
 */
function resurrection_about_module_settings(mixed $args): array {
    global $settings;
    $groups = [];
    foreach (is_array($args) && is_array($args['settings'] ?? null) ? $args['settings'] : [] as $key => $setting) {
        $values = is_array($setting) ? array_values($setting) : [$setting];
        $info = explode(',', (string)array_shift($values));
        $type = trim($info[1] ?? '');
        if (in_array($type, ['invisible', 'hidden', 'password'], true)) continue;
        $name = trim((string)full_sanitize($values === [] ? (string)translate_inline($info[0]) : resurrection_shop_format($info[0], $values)));
        if ($type === 'title') { $groups[] = ['title' => $name, 'rows' => []]; continue; }
        if ($groups === []) $groups[] = ['title' => (string)translate_inline('Other Settings'), 'rows' => []];
        $value = (is_array($args['values'] ?? null) ? $args['values'] : [])[$key] ?? $settings[$key] ?? '';
        if ($type === 'bool') $text = (string)translate_inline($value ? 'Yes' : 'No', 'showform');
        else {
            $text = (string)dump_item($value);
            // A list of values, as text.
            if (is_array($value) || $text !== (string)$value) $text = str_replace([resurrection_presentation('indent'), '</div>', '`n'], ['', '', ' '], $text);
            $text = trim((string)full_sanitize(str_replace('`n', ' ', $text)));
        }
        $groups[(int)array_key_last($groups)]['rows'][] = [$name, $type === 'note' ? null : $text];
    }
    return array_values(array_filter($groups, static fn (array $group): bool => $group['rows'] !== []));
}

/**
 * The Clock: the day's length, the game's time and the server's, the last new day and the next.
 *
 * @param array<string, mixed> $details gametimedetails()
 * @return list<array{0: string, 1: string}>
 */
function resurrection_about_clock(array $details): array {
    $now = time();
    $left = (int)round((float)$details['realsecstotomorrow']);
    return array_map(static fn (array $row): array => [(string)translate_inline($row[0]), $row[1]], [
        ['How long a game day lasts', resurrection_about_lasts((int)round((float)$details['dayduration']))],
        ['The time in the game', getgametime()],
        ["The server's time", translate_inline(date('F', $now), 'datetime') . ' ' . date('j, g:i a', $now)],
        ['The last new day', date('g:i a', $now - (int)round((float)$details['realsecssofartoday']))],
        ['The next new day', resurrection_shop_format('%s, in %s', [date('g:i a', $now + $left), resurrection_about_lasts($left)])],
    ]);
}

/**
 * Rows of a name and a value under a heading, plain text.
 *
 * @param list<array{0: string, 1: ?string}> $rows
 */
function resurrection_about_rows(string $heading, array $rows): string {
    $html = "<h2 class='rz-wares-head'>" . resurrection_plain_text($heading) . '</h2>';
    $open = false;
    foreach ($rows as [$name, $value]) {
        if ($value === null) {
            $html .= ($open ? '</dl>' : '') . "<p class='rz-hint'>" . resurrection_plain_text($name) . '</p>';
            $open = false;
            continue;
        }
        $html .= ($open ? '' : "<dl class='rz-vals'>") . '<div><dt>' . resurrection_plain_text($name) . '</dt><dd>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</dd></div>\n";
        $open = true;
    }
    return $html . ($open ? '</dl>' : '');
}
