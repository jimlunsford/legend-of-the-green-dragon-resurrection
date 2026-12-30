<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Rude Words (badword.php), maintenance task 82 (docs/UI-DESIGN-SPEC.md, "Rude Words"): whether the word filter is on, a try of it, and its two lists, the
 * words it masks and those it never does, each with one box. badword.php reads and writes the lists; what is here takes them as they are stored. The filter
 * itself is lib/censor.php's. No word of a list stands in sight before a line is opened or a button pressed, and none goes in an address or a log.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/censor.php';

/** The way back to the page. */
const RESURRECTION_WORDS_WAY = ['Back to Rude Words', 'badword.php'];
/** nastywords.words is a TEXT column: a list with the spaces between its words. */
const RESURRECTION_WORDS_BYTES = 65535;
/** What is looked for in the lists is cut at as many letters. */
const RESURRECTION_WORDS_FIND_LENGTH = 120;

// ---------------------------------------------------------------------------------------------------------------------
// A word.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The one box of a form that was sent. Another field, or none, is refused.
 * @throws InvalidArgumentException
 */
function resurrection_word_sent(string $name): string {
    resurrection_content_fields([$name]);
    if (!isset($_POST[$name])) throw new InvalidArgumentException('Missing field.');
    return \Resurrection\Http\Input::string($_POST, $name);
}

/**
 * A word as its list stores it, from what was typed: no space at its ends; a filtered one with a \ before each ', as 1.1.2 stored it, for the words are
 * patterns that stand between two of them; and an allowed one in small letters, which is how the filter looks it up.
 */
function resurrection_word_stored(string $type, string $typed): string {
    // Bytes that are no text are refused as a sign nobody can type is (resurrection_word_wrong()).
    if (preg_match('//u', $typed) !== 1) return "\0";
    $word = (string)preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $typed);
    return $type === 'good' ? strtolower($word) : (string)preg_replace('/(?<!\\\\)\'/', "\\'", $word);
}

/** A stored word as it is typed: without the one \ that stands before a '. */
function resurrection_word_shown(string $stored): string { return (string)preg_replace('/(?<!\\\\)\\\\\'/', "'", $stored); }

/**
 * The words of a list, each once, as they are typed.
 * @param list<string> $words
 * @return list<string>
 */
function resurrection_word_each(array $words): array { return array_values(array_unique(array_map('resurrection_word_shown', $words))); }

/**
 * A list with a word added, or without it, however often it was there.
 * @param list<string> $words
 * @return list<string>
 */
function resurrection_word_applied(string $type, bool $adds, string $word, array $words): array {
    if ($adds) return [...$words, $word];
    $same = static fn (string $stored): string => $type === 'good' ? strtolower($stored) : resurrection_word_shown($stored);
    return array_values(array_filter($words, static fn (string $stored): bool => $same($stored) !== $same($word)));
}

/**
 * Why a word can't be added to a list, or taken out of it, or nothing.
 * @param list<string> $words the list as it is stored
 */
function resurrection_word_wrong(string $type, bool $adds, string $word, array $words): string {
    if (preg_match('/\p{Cc}/u', $word) === 1) return (string)translate_inline("That couldn't be read. Type it again.");
    if ($word === '') return (string)translate_inline('Type a word first.');
    if (preg_match('/[\s\p{Z}]/u', $word) === 1) return (string)translate_inline('One word at a time: this has a space in it.');
    if (!$adds) return count(resurrection_word_applied($type, false, $word, $words)) < count($words) ? '' : (string)translate_inline("It isn't in the list. Type it as it stands there, each * too.");
    if (in_array(resurrection_word_shown($word), resurrection_word_each($words), true)) return (string)translate_inline("It's in the list already.");
    if (strlen(implode(' ', [...$words, $word])) > RESURRECTION_WORDS_BYTES) return (string)translate_inline('The list is full: it has no room for this. Take a word out of it first.');
    return $type === 'nasty' ? resurrection_word_fault($word) : '';
}

/** The pattern the filter makes of a stored word. */
function resurrection_word_pattern(string $stored): string {
    return array_values(array_filter(resurrection_filter_patterns($stored), static fn (string $pattern): bool => $pattern !== ''))[0] ?? '';
}

/**
 * Why the filter can't use a word, in plain words, or nothing: it has a \K in it (resurrection_filter_moves()), PHP can't read the pattern it makes of it, the
 * pattern stands for no letters, or it finds what the filter has masked (resurrection_filter_finds_mask()).
 */
function resurrection_word_fault(string $stored): string {
    $pattern = resurrection_word_pattern($stored);
    if (resurrection_filter_moves($pattern)) return (string)translate_inline("\\K can't be used in a word.");
    try {
        // lib/errorhandling.php throws on the warning PHP has for a pattern it can't read, behind an @ too.
        foreach (['a', 'z', '0'] as $letter) {
            $found = @preg_match($pattern, $letter, $match);
            if ($found === false) return resurrection_word_broken($stored);
            if ($found === 1 && ($match[1] ?? '') === '') return trim($stored, '*') === '' ? resurrection_word_broken($stored) : (string)translate_inline('This can stand for nothing at all. It needs a letter that has to be there.');
        }
        if (resurrection_filter_finds_mask($pattern)) return (string)translate_inline('This finds what the filter has masked already, again and again. It needs a letter that has to be there.');
    } catch (ErrorException) { return resurrection_word_broken($stored); }
    return '';
}

/** What is wrong with a word that is no pattern, as far as it can be told from its marks. */
function resurrection_word_broken(string $stored): string {
    $word = resurrection_word_shown($stored);
    if (trim($word, '*') === '') return (string)translate_inline('A * stands for what comes before or after a word, so it needs letters beside it.');
    $open = 0;
    for ($at = 0; $at < strlen($word); $at++) {
        if ($word[$at] === '\\') {
            if ($at === strlen($word) - 1) return (string)translate_inline('A \ needs a mark after it. Write \\\\ for the mark itself.');
            $at++;
        } elseif ($word[$at] === '[') {
            if (preg_match('/\G\[\^?\]?(?:[^\]\\\\]|\\\\.)*\]/s', $word, $class, 0, $at) !== 1) return (string)translate_inline('A [ needs a ] after it. Write \[ for the mark itself.');
            $at += strlen($class[0]) - 1;
        } elseif ($word[$at] === '(') $open++;
        elseif ($word[$at] === ')' && $open-- === 0) return (string)translate_inline('A ) needs a ( before it. Write \) for the mark itself.');
    }
    if ($open > 0) return (string)translate_inline('A ( needs a ) after it. Write \( for the mark itself.');
    if (preg_match('/(?:\A\*?|[(|])([+?])/', $word, $mark) === 1) return (string)sprintf_translate('A %s needs a letter before it. Write \%s for the mark itself.', $mark[1], $mark[1]);
    return (string)translate_inline("The filter can't read this. Write a \\ before each mark that is to stand for itself.");
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Rude Words. $answer is what a press is answered with: 'tried', the words to try; 'find', what to look for in the lists; or 'wrong', the list whose box
 * needs looking at, with 'why' and what was 'typed' in it, which is a refusal (400).
 * @param list<string> $nasty
 * @param list<string> $good
 * @param array{tried?: string, find?: string, wrong?: string, why?: string, typed?: string} $answer
 */
function resurrection_word_page(array $nasty, array $good, array $answer): never {
    global $session, $REQUEST_URI;
    // What was typed is this request's alone. A later sign-in goes by the page's own address.
    if ($answer !== []) $session['user']['restorepage'] = $REQUEST_URI = 'badword.php';
    $wrong = $answer['wrong'] ?? '';
    if ($wrong !== '') {
        http_response_code(400);
        header('Cache-Control: no-store');
    }
    $box = static fn (string $type): array => $wrong === $type ? ['value' => mb_scrub(str_replace("\0", '', $answer['typed'] ?? ''), 'UTF-8'), 'wrong' => $answer['why'] ?? ''] : ['value' => '', 'wrong' => ''];
    page_header('Rude Words');
    addnav('', 'badword.php');
    if ($wrong !== '') rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was changed. Look at:'), [[(string)($wrong === 'good' ? translate_inline('Always Allowed') : translate_inline('Filtered')), 'badword-' . $wrong]]));
    rawoutput(resurrection_word_state() . resurrection_word_unread($nasty));

    $tried = $answer['tried'] ?? '';
    rawoutput(resurrection_word_form(['id' => 'badword-test', 'name' => 'word', 'label' => (string)translate_inline('Try some words'), 'value' => mb_scrub(str_replace("\0", '', $tried), 'UTF-8'), 'fields' => resurrection_csrf_field(),
        'buttons' => [[(string)translate_inline('Try'), 'badword.php?op=test', '']]]) . (trim($tried) === '' ? '' : resurrection_word_tried(mb_scrub($tried, 'UTF-8'), $nasty, $good)));

    $find = mb_substr(trim(mb_scrub($answer['find'] ?? '', 'UTF-8')), 0, RESURRECTION_WORDS_FIND_LENGTH, 'UTF-8');
    $filtered = (string)translate_inline('Filtered');
    rawoutput(resurrection_staff_heading($filtered, null, '', resurrection_word_count($nasty)) . resurrection_word_form(['id' => 'badword-nasty', 'name' => 'word', 'label' => (string)translate_inline('A word'), 'fields' => resurrection_action_fields('badword-nasty', 'words'), 'plain' => true,
        'buttons' => [[(string)translate_inline('Add'), 'badword.php?op=add', $filtered], [(string)translate_inline('Remove'), 'badword.php?op=remove', $filtered]],
        'help' => translate_inline('A * at the start or the end stands for anything, so orc* also catches orcs.') . ' ' . translate_inline('The words are patterns, so more marks mean something: a . is any one letter, a ? says that the letter before it may be missing, a + that it may come again, and a | stands between two words that are both meant. So do ( ) [ ] { } ^ and $. A \ before a mark makes it no more than that mark.')]
        + $box('nasty')) . resurrection_word_all($nasty, $find, true));

    $allowed = (string)translate_inline('Always Allowed');
    rawoutput(resurrection_staff_heading($allowed, null, '', resurrection_word_count($good)) . resurrection_word_form(['id' => 'badword-good', 'name' => 'word', 'label' => (string)translate_inline('A word'), 'fields' => resurrection_action_fields('badword-good', 'words'), 'plain' => true,
        'buttons' => [[(string)translate_inline('Add'), 'badword.php?op=addgood', $allowed], [(string)translate_inline('Remove'), 'badword.php?op=removegood', $allowed]],
        'help' => (string)translate_inline('A word here is never masked, whatever catches it. It is the whole word, letter by letter, in capitals or not: a * is no more than a * here.')]
        + $box('good')) . resurrection_word_all($good, $find, $nasty === []));
    page_footer();
    exit;
}

/**
 * "182 words", "1 word", "None".
 * @param list<string> $words
 */
function resurrection_word_count(array $words): string {
    $count = count(resurrection_word_each($words));
    return (string)match ($count) { 0 => translate_inline('None'), 1 => translate_inline('1 word'), default => sprintf_translate('%s words', number_format($count)) };
}

/** Whether the filter is on, and for what, with the way to its setting for staff who may open it. */
function resurrection_word_state(): string {
    global $session;
    $link = '';
    if (((int)$session['user']['superuser'] & SU_EDIT_CONFIG) !== 0) {
        require_once __DIR__ . '/game_settings.php';
        $address = resurrection_game_settings_address('chat', 'soap');
        addnav('', $address);
        $link = '<a href="' . resurrection_admin_text($address) . '">' . resurrection_admin_text((string)translate_inline('Settings')) . '</a>';
    }
    if (getsetting('soap', 1)) return "<p class='rz-snote rz-snote-links'>" . resurrection_admin_text((string)translate_inline('The filter is on, for talk, bios, player mail and new names.')) . ($link === '' ? '' : ' ' . $link) . '</p>';
    [$label, $group] = resurrection_word_setting();
    return resurrection_staff_warning((string)translate_inline('The filter is off, and nothing is masked.'), (string)sprintf_translate('"%s" in Settings, under "%s", turns it on.', $label, $group), false, $link);
}

/**
 * The filter's setting and its group as Settings names them, read from the layout it draws.
 * @return array{0: string, 1: string}
 */
function resurrection_word_setting(): array {
    require_once __DIR__ . '/configuration_descriptors.php';
    $group = '';
    foreach (resurrection_core_layout() as $key => $value) {
        if (is_int($key) && str_ends_with((string)$value, ',title')) $group = substr((string)$value, 0, -6);
        elseif ($key === 'soap') return [(string)translate_inline(explode(',', (string)$value)[0]), (string)translate_inline($group)];
    }
    return ['', ''];
}

/**
 * The stored words that the filter passes over, each with what is wrong with it and "Remove"; nothing without one.
 * @param list<string> $nasty
 */
function resurrection_word_unread(array $nasty): string {
    $rows = [];
    foreach (array_unique($nasty) as $word) {
        $fault = resurrection_word_fault($word);
        if ($fault === '') continue;
        $shown = resurrection_word_shown($word);
        $rows[] = resurrection_staff_row(['name' => $shown, 'line' => $fault, 'act' => resurrection_staff_press((string)translate_inline('Remove'), 'badword.php?op=remove',
            resurrection_action_fields('badword-nasty', 'words') . '<input type="hidden" name="word" value="' . resurrection_admin_text($word) . '">', $shown)]);
    }
    if ($rows === []) return '';
    return "<div class='rz-sunread'>" . resurrection_staff_warning((string)(count($rows) === 1 ? translate_inline("The filter can't use one of its words.") : sprintf_translate("The filter can't use %s of its words.", number_format(count($rows)))),
        (string)(count($rows) === 1 ? translate_inline('It is passed over, and the others are masked as ever.') : translate_inline('They are passed over, and the others are masked as ever.'))) . resurrection_staff_rows($rows) . '</div>';
}

/**
 * One box and its buttons: 'fields' is markup, the form's own; a button is [its words, the address it sends to, what it is for, where another has the same
 * words]; 'help' and 'wrong' are tied to the box; 'plain' is for a box whose letters a phone or a browser shouldn't change; 'type' is search for a find,
 * and 'clear' the address that takes it away.
 * @param array{id: string, name: string, label: string, value: string, fields: string, buttons: non-empty-list<array{0: string, 1: string, 2: string}>, help?: string, wrong?: string, plain?: bool, type?: string, clear?: string} $form
 */
function resurrection_word_form(array $form): string {
    $id = resurrection_admin_text($form['id']);
    $help = $form['help'] ?? '';
    $wrong = $form['wrong'] ?? '';
    $buttons = '';
    foreach ($form['buttons'] as $place => [$label, $address, $about]) {
        addnav('', $address);
        $buttons .= '<button type="submit" class="button"' . ($place === 0 ? '' : ' formaction="' . resurrection_admin_text($address) . '"') . ($about === '' ? '' : ' aria-label="' . resurrection_admin_text($label . ': ' . $about) . '"') . '>' . resurrection_admin_text($label) . '</button>';
    }
    if (isset($form['clear'])) $buttons .= resurrection_staff_button((string)translate_inline('Clear'), $form['clear']);
    return '<form class="rz-sfind rz-swordform' . ($wrong === '' ? '' : ' rz-badfield') . '" method="POST" action="' . resurrection_admin_text($form['buttons'][0][1]) . '"' . (($form['type'] ?? '') === 'search' ? ' role="search"' : '') . '>' . $form['fields']
        . '<div class="rz-sfind-row"><div class="rz-field rz-sfind-box"><label for="' . $id . '">' . resurrection_admin_text($form['label']) . '</label><input type="' . resurrection_admin_text($form['type'] ?? 'text') . '" name="' . resurrection_admin_text($form['name']) . '" id="' . $id . '"'
        . (empty($form['plain']) ? '' : ' autocapitalize="none" autocomplete="off" spellcheck="false"') . resurrection_staff_told($form['id'], $help !== '', false, $wrong !== '') . ' value="' . resurrection_admin_text($form['value']) . '"></div>' . $buttons . '</div>'
        . ($wrong === '' ? '' : "<p class='rz-set-refused' id='$id-wrong'>" . resurrection_admin_text($wrong) . '</p>') . ($help === '' ? '' : "<p class='rz-snote' id='$id-help'>" . resurrection_admin_text($help) . '</p>') . '</form>';
}

/**
 * What a player would read of some words, whoever tries them and while the filter is off too: which of them were caught, and by which word of the list, and
 * which an allowed word saved.
 * @param list<string> $nasty
 * @param list<string> $good
 */
function resurrection_word_tried(string $text, array $nasty, array $good): string {
    $patterns = $lines = [];
    foreach (array_unique($nasty) as $word) $patterns[$word] = resurrection_word_pattern($word);
    $read = resurrection_filter($text, $patterns, $good);
    foreach ($read['finds'] as $find) {
        $by = resurrection_word_shown((string)$find['by']);
        $lines[] = (string)($find['masked'] === null ? sprintf_translate('"%s" is always allowed. Without that, "%s" would catch it.', $find['word'], $by) : sprintf_translate('"%s" is caught by "%s".', $find['word'], $by));
    }
    $out = "<div class='rz-tried rz-swordtried' role='status'>" . (getsetting('soap', 1) ? '' : '<p>' . resurrection_admin_text((string)translate_inline("The filter is off, so players read it as it is. This is what it does when it's on:")) . '</p>');
    $out .= $read['changed'] ? '<p><b>' . resurrection_admin_text((string)translate_inline('Masked.')) . '</b> ' . resurrection_admin_text((string)sprintf_translate('A player reads: %s', full_sanitize($read['text']))) . '</p>'
        : '<p><b>' . resurrection_admin_text((string)translate_inline('Passes.')) . '</b> ' . resurrection_admin_text((string)translate_inline('Nothing in it is filtered.')) . '</p>';
    if ($lines !== []) $out .= '<ul><li>' . implode('</li><li>', array_map('resurrection_admin_text', array_unique($lines))) . '</li></ul>';
    return $out . '</div>';
}

/**
 * A list, on a line that opens with no script and says why it is closed: every word by its first letter, or with a find those that have it in them, the line
 * open. The first of the two lines has the find for both lists ($finds). A list without a word has no line.
 * @param list<string> $words
 */
function resurrection_word_all(array $words, string $find, bool $finds): string {
    $each = resurrection_word_each($words);
    if ($each === []) return '';
    $letters = static fn (string $word): string => ltrim($word, '*\\');
    usort($each, static fn (string $a, string $b): int => [$letters($a), $a] <=> [$letters($b), $b]);
    $shown = $find === '' ? $each : array_values(array_filter($each, static fn (string $word): bool => mb_stripos($word, $find, 0, 'UTF-8') !== false));
    $groups = [];
    foreach ($shown as $word) {
        $first = mb_strtoupper(mb_substr($letters($word), 0, 1, 'UTF-8'), 'UTF-8');
        $groups[$first === '' ? '*' : $first][] = '<span>' . resurrection_admin_text($word) . '</span>';
    }
    $in = !$finds ? '' : resurrection_word_form(['id' => 'badword-find', 'name' => 'find', 'label' => (string)translate_inline('Find a word in both lists'), 'value' => $find, 'fields' => resurrection_csrf_field(), 'type' => 'search', 'plain' => true,
        'buttons' => [[(string)translate_inline('Find'), 'badword.php?op=find', '']]] + ($find === '' ? [] : ['clear' => 'badword.php']));
    $in .= $shown === [] ? resurrection_staff_note((string)translate_inline('No word in this list has that in it.')) : "<div class='rz-swordlist'>" . resurrection_staff_fields(array_map(static fn (int|string $first, array $spans): array => [(string)$first, implode(' ', $spans)], array_keys($groups), $groups)) . '</div>';
    $all = count($each);
    $said = $find === '' ? translate_inline('Hidden, so nobody reads them by accident') : sprintf_translate(count($shown) === 1 ? '%s has "%s" in it' : '%s have "%s" in them', number_format(count($shown)), $find);
    return resurrection_staff_fold((string)($all === 1 ? translate_inline('See It') : sprintf_translate('See All %s', number_format($all))), (string)$said, $in, $find !== '');
}
