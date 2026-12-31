<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Translating, maintenance task 82b (docs/UI-DESIGN-SPEC.md, "Texts to Translate" and "One text"): the page of the texts that wait (untranslated.php), and one
 * text, which that page and the T beside a text (translatortool.php, a paper) open. Both save by one code, in the language the game speaks to the translator
 * (LANGUAGE). A text is known by its part of the game, the namespace it was collected under or translated for, and by itself; an address names it by a key,
 * since a text can hold 65,535 bytes. How the game finds a translation is lib/translator.php's.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/translator_switch.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';

const RESURRECTION_TEXTS_NAME = 'the texts to translate';
const RESURRECTION_TEXTS_ADDRESS = 'untranslated.php';
/** Texts a page. */
const RESURRECTION_TEXTS_PAGE = 25;
/** untranslated.namespace and translations.uri are varchar(255); intext and outtext are BLOBs. */
const RESURRECTION_PART_BYTES = 255;
const RESURRECTION_TEXT_BYTES = 65535;

// ---------------------------------------------------------------------------------------------------------------------
// Addresses.
// ---------------------------------------------------------------------------------------------------------------------

/** A text's key in an address: the first half of its hash. */
function resurrection_text_key(string $text): string { return substr(hash('sha256', $text), 0, 32); }

/** The key of a stored text, as SQL. */
const RESURRECTION_TEXT_KEY = 'LEFT(SHA2(intext,256),32)';

/** An address of Texts to Translate: a part's list, or, with $op and a text, that text's page or a press of it. */
function resurrection_texts_address(string $part, int $page = 1, string $op = 'list', string $text = ''): string {
    return RESURRECTION_TEXTS_ADDRESS . '?op=' . $op . '&ns=' . rawurlencode($part) . ($text === '' ? '' : '&text=' . resurrection_text_key($text)) . ($page === 1 ? '' : '&page=' . $page);
}

/**
 * The way back from a press that is refused: the part's list, where its address is one a player can come back to.
 * @return array{0: string, 1: string}
 */
function resurrection_texts_way(string $part, int $page = 1): array {
    $address = $part === '' ? RESURRECTION_TEXTS_ADDRESS : resurrection_texts_address($part, $page);
    return ['Back to the List', \Resurrection\Security\NavigationState::validRestorePage($address) ? $address : RESURRECTION_TEXTS_ADDRESS];
}

/**
 * What the T calls the part without a name (tlbutton_push(), lib/translator.php): the game looks up a text that a page shows before it has named its part, such
 * as the title over a fight, under '', and that is where a translation of it has to stand to be found.
 */
const RESURRECTION_PART_UNKNOWN = 'unknown';

/** The T's own address of a text (tlbutton_push(), lib/translator.php). */
function resurrection_text_address(string $part, string $text): string { return 'translatortool.php?u=' . rawurlencode($part === '' ? RESURRECTION_PART_UNKNOWN : $part) . '&t=' . rawurlencode($text); }

/** A part as a page names it. */
function resurrection_text_part_name(string $part): string { return $part === '' ? (string)translate_inline('unknown') : $part; }

/**
 * A value of a request that is text of so many bytes at most.
 * @param array<string, mixed> $source
 * @throws InvalidArgumentException
 */
function resurrection_text_asked(array $source, string $name, int $bytes): string {
    $value = \Resurrection\Http\Input::string($source, $name);
    if (strlen($value) > $bytes || preg_match('//u', $value) !== 1) throw new InvalidArgumentException('Not a text.');
    return $value;
}

// ---------------------------------------------------------------------------------------------------------------------
// The texts.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A language by its name, not its code (maintenance task 20). The names are those players choose from in Preferences (the serverlanguages setting, "code,name"
 * pairs); a code the list does not hold shows as it is. An account that never chose one has none stored ('') and plays in the game's default language.
 */
function resurrection_language_name(string $code): string {
    $list = explode(',', (string)getsetting('serverlanguages', 'en,English'));
    $names = [];
    for ($i = 0; $i + 1 < count($list); $i += 2) $names[trim($list[$i])] = trim($list[$i + 1]);
    if ($code !== '') return $names[$code] ?? ($code === 'en' ? 'English' : $code);
    $default = (string)getsetting('defaultlanguage', 'en');
    return (string)sprintf_translate("%s (the game's default)", $names[$default] ?? ($default === 'en' ? 'English' : $default));
}

/** The language the game speaks to the translator, which what they translate is stored for (translator_setup(), lib/translator.php). */
function resurrection_own_language(): string { return (string)constant('LANGUAGE'); }

/** The same by its name. */
function resurrection_own_language_name(): string {
    global $session;
    return resurrection_language_name((string)($session['user']['prefs']['language'] ?? ''));
}

/** How many texts wait: in the translator's language, or with $others in every other. */
function resurrection_texts_waiting(bool $others = false): int {
    return (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('untranslated') . ' WHERE (language=?)=?', true, [resurrection_own_language(), $others ? 0 : 1])[0]['n'];
}

/** What waits, in one line: "3 texts wait in Français.", or that nothing does. */
function resurrection_texts_said(int $waiting): string {
    if ($waiting === 0) return (string)(resurrection_own_language() === 'en' && (string)getsetting('defaultlanguage', 'en') === 'en' ? translate_inline("Nothing waits. The game runs in English, the language it's written in.") : sprintf_translate('Nothing waits in %s.', resurrection_own_language_name()));
    return (string)($waiting === 1 ? sprintf_translate('1 text waits in %s.', resurrection_own_language_name()) : sprintf_translate('%s texts wait in %s.', number_format($waiting), resurrection_own_language_name()));
}

/**
 * The text that waits next, by its part and then by itself, after the one given, or the first of all; null at the end.
 * @return array{part: string, text: string}|null
 */
function resurrection_texts_next(?string $part = null, string $text = ''): ?array {
    $rows = db_query('SELECT namespace,intext FROM ' . db_prefix('untranslated') . ' WHERE language=? AND (?=0 OR namespace>? OR (namespace=? AND intext>?)) ORDER BY namespace,intext LIMIT 1', true,
        [resurrection_own_language(), $part === null ? 0 : 1, (string)$part, (string)$part, $text]);
    return $rows === [] ? null : ['part' => (string)$rows[0]['namespace'], 'text' => (string)$rows[0]['intext']];
}

/** Where "Save and Do the Next" and "Skip This One" lead: the next that waits, or, where none does, the list. */
function resurrection_texts_next_address(string $part, string $text, int $page): string {
    $next = resurrection_texts_next($part, $text);
    return $next === null ? resurrection_texts_address($part, $page) : resurrection_texts_address($next['part'], 1, 'text', $next['text']);
}

/**
 * The parts of the game that have a text waiting or a translation in the translator's language, by name, each with how many wait.
 * @return array<string, int>
 */
function resurrection_text_parts(): array {
    $parts = [];
    foreach (db_query('SELECT namespace,COUNT(*) AS n FROM ' . db_prefix('untranslated') . ' WHERE language=? GROUP BY namespace', true, [resurrection_own_language()]) as $row) $parts['.' . $row['namespace']] = (int)$row['n'];
    // The database takes two names in other letters for one, so the choice has it once.
    $known = array_flip(array_map(static fn (string $part): string => mb_strtolower($part, 'UTF-8'), array_keys($parts)));
    foreach (db_query('SELECT uri FROM ' . db_prefix('translations') . ' WHERE language=? GROUP BY uri', true, [resurrection_own_language()]) as $row) if (!isset($known[mb_strtolower('.' . $row['uri'], 'UTF-8')])) $parts['.' . $row['uri']] = 0;
    uksort($parts, static fn (string $a, string $b): int => strnatcasecmp($a, $b) ?: strcmp($a, $b));
    return $parts;
}

/** The page a part belongs to, which is found by the texts of each of its parts (translate_loadnamespace()). */
function resurrection_text_page(string $part): string { return (string)strstr($part . '?', '?', true); }

/**
 * The translations a save of this text would touch, as 1.1.2 selected them: the translator's language, the same text (a table of a host's own may compare it in
 * any letters) and the part or its page.
 * @return list<array<string, mixed>>
 */
function resurrection_text_translations(string $part, string $text, bool $lock = false): array {
    $bound = [resurrection_own_language(), $text, resurrection_text_page($part), $part];
    return $lock ? db_query('SELECT * FROM ' . db_prefix('translations') . ' WHERE language=? AND intext=? AND (uri=? OR uri=?) ORDER BY tid FOR UPDATE', true, $bound)
        : db_query('SELECT * FROM ' . db_prefix('translations') . ' WHERE language=? AND intext=? AND (uri=? OR uri=?) ORDER BY tid', true, $bound);
}

/**
 * Whether the text waits in this part.
 */
function resurrection_text_waits(string $part, string $text, bool $lock = false): bool {
    $bound = [$text, resurrection_own_language(), $part];
    return ($lock ? db_query('SELECT language FROM ' . db_prefix('untranslated') . ' WHERE intext=? AND language=? AND namespace=? FOR UPDATE', true, $bound)
        : db_query('SELECT language FROM ' . db_prefix('untranslated') . ' WHERE intext=? AND language=? AND namespace=?', true, $bound)) !== [];
}

/**
 * The text an address names in a part, waiting or translated, or null.
 */
function resurrection_text_by_key(string $part, string $key): ?string {
    $rows = db_query('SELECT intext FROM ' . db_prefix('untranslated') . ' WHERE language=? AND namespace=? AND ' . RESURRECTION_TEXT_KEY . '=? LIMIT 1', true, [resurrection_own_language(), $part, $key])
        ?: db_query('SELECT intext FROM ' . db_prefix('translations') . ' WHERE language=? AND (uri=? OR uri=?) AND ' . RESURRECTION_TEXT_KEY . '=? LIMIT 1', true, [resurrection_own_language(), resurrection_text_page($part), $part, $key]);
    return $rows === [] ? null : (string)$rows[0]['intext'];
}

/** A text's first words, for a row or a line that names it; as it stands where it is all codes. */
function resurrection_text_name(string $text, int $most = 60): string {
    // The one color whose % a collected text may have twice.
    $text = str_replace('`%%', '`%', $text);
    $words = resurrection_staff_first_words($text, $most);
    return $words !== '' ? $words : (resurrection_staff_first_words($text, $most, true) ?: (string)translate_inline('A text of spaces alone'));
}

// ---------------------------------------------------------------------------------------------------------------------
// The marks in a text.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * How many values a text needs for the game to format it, by the game's own reader of formats (src/Compatibility/LegacySprintf.php); null for one it can't
 * format whatever it's given.
 */
function resurrection_text_values(string $format): ?int {
    $fits = static fn (int $count): bool => \Resurrection\Compatibility\LegacySprintf::rewrite($format, $count) !== null;
    // Given more it still fits, so the smallest is found by halves.
    $low = 0;
    $high = PHP_INT_MAX >> 1;
    if (!$fits($high)) return null;
    while ($low < $high) {
        $middle = intdiv($low + $high, 2);
        if ($fits($middle)) $high = $middle;
        else $low = $middle + 1;
    }
    return $low;
}

/**
 * What is wrong with a translation's marks, or nothing: one that asks for more values than the text it is for takes can't be formatted, and the game shows
 * nothing where the text stood. A text without a mark of its own, a % and a letter or a number between, is never formatted, so neither is its translation.
 */
function resurrection_text_marks(string $text, string $translation): string {
    // `% is a color. output_notl() doubles its % before it formats a text; a text that came through sprintf_translate() was collected with it doubled, and what
    // is stored for that is formatted as it stands.
    $doubled = str_contains($text, '`%%');
    if (preg_match('/%(?:[0-9]+\$)?[0-9]*(?:\.[0-9]+)?[a-zA-Z]/', str_replace(['`%%', '`%', '%%'], ' ', $text)) !== 1) return '';
    $as = static fn (string $format): string => $doubled ? $format : str_replace('`%', '`%%', $format);
    $has = resurrection_text_values($as($text));
    if ($has === null || \Resurrection\Compatibility\LegacySprintf::rewrite($as($translation), $has) !== null) return '';
    $asks = resurrection_text_values($as($translation));
    if ($asks === null) return (string)translate_inline("The game can't read a mark in this. Write each as the text has it, and %% for a % of its own.");
    return (string)sprintf_translate($has === 1 ? 'The text has %s mark such as %%s, and this asks for %s. Write %%%% for a %% of its own.' : 'The text has %s marks such as %%s, and this asks for %s. Write %%%% for a %% of its own.', number_format($has), number_format($asks));
}

// ---------------------------------------------------------------------------------------------------------------------
// What a save and a delete write.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Store a translation (until maintenance task 82b translatortool.php's own code): the one row of this very text is written over, every one of several is, under the
 * page then, and with none, or only the same text in other letters, there is a new one. The text leaves the ones that wait. In the caller's transaction, with
 * $rows locked.
 * @param list<array<string, mixed>> $rows resurrection_text_translations()'s
 */
function resurrection_text_store(string $part, string $text, string $translation, array $rows): void {
    global $session, $logd_version;
    $author = (string)$session['user']['login'];
    $exact = array_values(array_filter($rows, static fn (array $row): bool => (string)$row['intext'] === $text));
    // 1.1.2's version value on insert, trailing space included.
    if ($exact === []) db_query('INSERT INTO ' . db_prefix('translations') . ' (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)', true, [resurrection_own_language(), $part, $text, $translation, $author, $logd_version . ' ']);
    $uri = count($rows) === 1 ? $part : resurrection_text_page($part);
    foreach ($exact as $row) db_query('UPDATE ' . db_prefix('translations') . ' SET author=?, version=?, uri=?, outtext=? WHERE tid=?', true, [$author, $logd_version, $uri, $translation, (int)$row['tid']]);
    resurrection_text_leave($text);
}

/** Take a text off the ones that wait in each part in which the game now finds a translation of it (translate_loadnamespace()). */
function resurrection_text_leave(string $text): void {
    $found = array_column(db_query('SELECT uri FROM ' . db_prefix('translations') . ' WHERE language=? AND intext=?', true, [resurrection_own_language(), $text]), 'uri');
    foreach (db_query('SELECT namespace FROM ' . db_prefix('untranslated') . ' WHERE intext=? AND language=?', true, [$text, resurrection_own_language()]) as $row) {
        if (array_intersect([translator_page($row['namespace']), translator_uri($row['namespace'])], $found) !== []) db_query('DELETE FROM ' . db_prefix('untranslated') . ' WHERE intext=? AND language=? AND namespace=?', true, [$text, resurrection_own_language(), $row['namespace']]);
    }
}

/** What the game kept of the translations of a part and of every other part of its page, which find the page's own. */
function resurrection_text_uncache(string $part): void { massinvalidate((string)preg_replace('/[^A-Za-z0-9.-]/', '', 'translations-' . resurrection_text_page($part))); }

/**
 * Run a write of one text under its lock: with no row yet there is nothing in the database that two translators at once would wait for.
 * @template T
 * @param callable(): T $write
 * @return T
 */
function resurrection_text_locked(string $text, callable $write): mixed {
    $lock = 'resurrection-text-' . resurrection_text_key(resurrection_own_language() . ' ' . $text);
    if ((int)(db_query('SELECT GET_LOCK(?, 10) AS held', true, [$lock])[0]['held'] ?? 0) !== 1) throw new RuntimeException('The text is being saved.');
    try { return resurrection_player_mutation($write); }
    finally { db_query('SELECT RELEASE_LOCK(?) AS held', true, [$lock]); }
}

/**
 * One text: its page, and what a save writes. Its "row" is the text in its part with whether it waits, its translation, and the rows that hold one.
 */
final class ResurrectionTextEditor extends ResurrectionEditor {
    /** @param bool $listed whether it was opened from the list, whose page is $at, where the text has to be; else by the T beside it, on a paper */
    public function __construct(private readonly string $part, private readonly string $text, private readonly bool $listed, private readonly int $at = 1) {
        parent::__construct('translations', 'tid', 'text-' . substr(hash('sha256', $part . "\0" . $text), 0, 32), RESURRECTION_TEXTS_NAME, self::way($part, $text, $listed, $at), '');
    }

    /**
     * The way back from a press that is refused.
     * @return array{0: string, 1: string}
     */
    public static function way(string $part, string $text, bool $listed, int $page): array { return $listed ? resurrection_texts_way($part, $page) : ['Back to the Text', resurrection_text_address($part, $text)]; }

    /** The text's page. */
    public function show(): never { $this->open(1); }

    protected function asked(): int { return 1; }

    protected function row(int $id): ?array { return $this->found(false); }

    /** @return array{part: string, text: string, waits: string, rows: string, trans: string, tid: int}|null */
    private function found(bool $lock): ?array {
        $waits = resurrection_text_waits($this->part, $this->text, $lock);
        $rows = resurrection_text_translations($this->part, $this->text, $lock);
        if ($this->listed && !$waits && $rows === []) return null;
        // Of several the game keeps the last it reads.
        $exact = array_filter($rows, fn (array $row): bool => (string)$row['intext'] === $this->text);
        return ['part' => $this->part, 'text' => $this->text, 'waits' => $waits ? '1' : '', 'trans' => $exact === [] ? '' : (string)end($exact)['outtext'], 'tid' => 1,
            'rows' => json_encode(array_map(static fn (array $row): array => [(string)$row['tid'], (string)$row['uri'], (string)$row['intext'], (string)$row['outtext']], $rows), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)];
    }

    protected function boxes(?array $row): array {
        $has = $row !== null && $row['trans'] !== '';
        $bytes = resurrection_editor_bytes(RESURRECTION_TEXT_BYTES);
        return ['trans' => ['id' => 'text-trans', 'label' => (string)translate_inline('Your translation'), 'kind' => 'lines', 'rows' => 6, 'help' => (string)translate_inline('Keep marks such as `@ and %s where they belong.'),
                'problem' => fn (string $value): string => trim($value) === '' && trim($this->text) !== '' ? (string)($has ? translate_inline('Write a translation. "Delete" takes the one there is away.') : translate_inline('Write a translation first.'))
                    : ($bytes($value) ?: resurrection_text_marks($this->text, $value))],
            // A text that waits though it has this very translation, one that was put in the table by hand, leaves the ones that wait with the save.
            'waits' => ['id' => 'text-waits', 'label' => '', 'kind' => 'text', 'apart' => true, 'sent' => static fn (): string => '', 'drawn' => static fn (): string => '']];
    }

    protected function stored(array $row): array { return ['trans' => $row['trans'], 'waits' => $row['waits']]; }

    /** The T's page has no key for its text, which may be stored nowhere. A browser sends each line break as two signs, so both fields are encoded. */
    protected function besides(): array { return $this->listed ? [] : ['uri' => rawurlencode($this->part === '' ? RESURRECTION_PART_UNKNOWN : $this->part), 'text' => rawurlencode($this->text)]; }

    protected function presses(): array { return $this->listed ? ['next'] : []; }

    protected function store(int $id, string $shown, callable $write, ?callable $first): ?string {
        return resurrection_text_locked($this->text, function () use ($shown, $write): ?string {
            $row = $this->found(true);
            if ($row === null) throw new OutOfBoundsException('Text not found.');
            if (resurrection_content_context('edit', $row) !== $shown) throw new ResurrectionContentChanged($row);
            return $write($row);
        });
    }

    protected function write(?array $row, array $typed, array $changed): string {
        if (in_array('trans', $changed, true)) resurrection_text_store($this->part, $this->text, $typed['trans'], resurrection_text_translations($this->part, $this->text, true));
        else resurrection_text_leave($this->text);
        return (string)sprintf_translate('Saved: %s', resurrection_text_name($this->text, 40));
    }

    protected function after(int $id): void { resurrection_text_uncache($this->part); }

    protected function landed(array $typed): string {
        if (!$this->listed) return resurrection_text_address($this->part, $this->text);
        return isset($_POST['next']) ? resurrection_texts_next_address($this->part, $this->text, $this->at) : resurrection_texts_address($this->part, $this->at);
    }

    /** An address of this text's: its page, or a press of it. */
    private function address(string $op): string {
        if ($this->listed) return resurrection_texts_address($this->part, $this->at, $op, $this->text);
        return $op === 'text' ? resurrection_text_address($this->part, $this->text) : "translatortool.php?op=$op";
    }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $foot = [];
        if ($this->listed) $foot[] = resurrection_staff_button((string)translate_inline('Skip This One'), $this->address('skip'));
        if (($row['trans'] ?? '') !== '') $foot[] = resurrection_staff_press((string)translate_inline('Delete'), $this->address('del'), $this->deletes($row), (string)translate_inline('this translation'), '', true);
        // A long text scrolls in its own place, by the keys too.
        $long = mb_strlen($this->text, 'UTF-8') > 600;
        $this->form(['title' => 'One Text', 'address' => $this->address('text'), 'save' => $this->address('save'), 'foot' => resurrection_staff_acts($foot),
            'who' => "<div class='rz-stext'>" . resurrection_staff_field(['id' => 'text-part', 'label' => (string)translate_inline('Part of the game'), 'read' => true, 'control' => "<p class='rz-stored-value'>" . resurrection_admin_text(resurrection_text_part_name($this->part)) . '</p>'])
                . resurrection_staff_field(['id' => 'text-english', 'label' => (string)translate_inline('In English'), 'read' => true, 'class' => 'rz-sfield-wide', 'control' => "<p class='rz-stored-value rz-stext-words' lang='en'" . ($long ? " tabindex='0' role='region' aria-label='" . resurrection_admin_text((string)translate_inline('In English')) . "'" : '') . '>' . resurrection_admin_text($this->text) . '</p>']) . '</div>']
            + ($this->listed ? ['out' => ['The List', resurrection_texts_address($this->part, $this->at)], 'beside' => [(string)translate_inline('Save and Do the Next'), 'next']] : []), $row, $values, $answer);
    }

    /**
     * The fields of "Delete", bound to the translation as it is.
     * @param array<string, mixed>|null $row
     */
    private function deletes(?array $row): string {
        $fields = resurrection_action_fields($this->scope . '-del', resurrection_content_context('del', $row ?? []));
        foreach ($this->besides() as $name => $value) $fields .= '<input type="hidden" name="' . $name . '" value="' . $value . '">';
        return $fields;
    }

    /** "Delete": the question, then the list, or the text's own page, where the T opened it. */
    public function delete(): never {
        resurrection_content_require_form(RESURRECTION_TEXTS_NAME, $this->way);
        try {
            resurrection_content_fields(['confirmed', ...array_keys($this->besides())]);
            $row = $this->found(false);
            if ($row === null || $row['trans'] === '') throw new OutOfBoundsException('No translation.');
        } catch (Throwable $error) { resurrection_content_failure($error, RESURRECTION_TEXTS_NAME, $this->way); }
        $intent = [$this->scope . '-del', resurrection_content_context('del', $row)];
        resurrection_content_spend($intent[0], $intent[1], $this->way);
        $back = $this->address('text');
        if (($_POST['confirmed'] ?? null) !== '1') {
            if ($this->listed) page_header('One Text');
            else paper_header('One Text');
            resurrection_editor_frame();
            resurrection_editor_way_out($back, (string)translate_inline('The Text'));
        }
        $name = resurrection_text_name($this->text);
        resurrection_staff_question($this->address('del'), 'One Text', (string)translate_inline('Delete This Translation?'), $name, [(string)translate_inline('It is deleted for good: the game shows the English text again.')],
            (string)translate_inline('Delete the translation'), $back, $intent, $this->besides(), !$this->listed);
        try {
            resurrection_text_locked($this->text, function () use ($row): void {
                $now = $this->found(true);
                if ($now === null || resurrection_content_context('del', $now) !== resurrection_content_context('del', $row)) throw new DomainException('Translation changed.');
                db_query('DELETE FROM ' . db_prefix('translations') . ' WHERE language=? AND intext=? AND (uri=? OR uri=?)', true, [resurrection_own_language(), $this->text, resurrection_text_page($this->part), $this->part]);
            });
        } catch (Throwable $error) { resurrection_content_failure($error, RESURRECTION_TEXTS_NAME, $this->way); }
        resurrection_text_uncache($this->part);
        resurrection_editor_done((string)sprintf_translate('Deleted: %s', resurrection_text_name($this->text, 40)), $this->listed ? resurrection_texts_address($this->part, $this->at) : $back);
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/** Texts to Translate: what waits, the T's switch, collecting, and the parts of the game, with the texts of $part under them when one is asked for. */
function resurrection_texts_page(?string $part, int $page): void {
    page_header('Texts to Translate');
    $waiting = resurrection_texts_waiting();
    $said = resurrection_texts_said($waiting);
    $first = $waiting === 0 ? null : resurrection_texts_next();
    if ($first !== null) rawoutput(resurrection_staff_rows([resurrection_staff_row(['name' => $said, 'act' => [(string)translate_inline('Start'), resurrection_texts_address($first['part'], 1, 'text', $first['text'])]])]));
    else {
        $others = resurrection_texts_waiting(true);
        rawoutput(resurrection_staff_note($said . ($others === 0 ? '' : ' ' . ($others === 1 ? sprintf_translate('%s text waits in another language. To translate it, choose that language in Preferences.', '1')
            : sprintf_translate('%s texts wait in other languages. To translate them, choose that language in Preferences.', number_format($others))))));
    }
    rawoutput(resurrection_staff_heading((string)translate_inline('Translate Where You See It')) . resurrection_staff_rows([resurrection_translator_switch_row(RESURRECTION_TEXTS_ADDRESS)])
        . resurrection_staff_heading((string)translate_inline('Collect What Has No Translation')) . resurrection_staff_rows([resurrection_collect_switch_row(RESURRECTION_TEXTS_ADDRESS)]));
    $parts = resurrection_text_parts();
    rawoutput(resurrection_staff_heading((string)translate_inline('Translate a List')));
    if ($parts === []) { rawoutput(resurrection_staff_note((string)translate_inline('No part of the game has a text waiting or a translation in your language.'))); return; }
    $options = [];
    foreach ($parts as $name => $count) {
        $words = resurrection_text_part_name(substr($name, 1));
        $options[] = [substr($name, 1), $count === 0 ? $words : (string)sprintf_translate($count === 1 ? '%s, 1 waits' : '%s, %s wait', $words, number_format($count))];
    }
    $chosen = $options[0][0];
    foreach ($options as [$name]) if ($part !== null && mb_strtolower($name, 'UTF-8') === mb_strtolower($part, 'UTF-8')) $chosen = $name;
    rawoutput(resurrection_staff_find(RESURRECTION_TEXTS_ADDRESS, ['choice' => ['name' => 'ns', 'label' => (string)translate_inline('Part of the game'), 'options' => $options, 'chosen' => $chosen], 'button' => (string)translate_inline('Show'),
        'under' => "<input type='hidden' name='op' value='list'>"]));
    if ($part !== null) rawoutput(resurrection_texts_list($part, $page));
}

/** A part's texts: those that wait, then those that have a translation, 25 a page. */
function resurrection_texts_list(string $part, int $page): string {
    $bound = [resurrection_own_language(), $part];
    $waiting = array_column(db_query('SELECT ' . RESURRECTION_TEXT_KEY . ' AS textkey FROM ' . db_prefix('untranslated') . ' WHERE language=? AND namespace=? ORDER BY intext', true, $bound), 'textkey');
    // One that waits all the same is among those alone.
    $done = array_values(array_diff(array_unique(array_column(db_query('SELECT ' . RESURRECTION_TEXT_KEY . ' AS textkey FROM ' . db_prefix('translations') . ' WHERE language=? AND uri=? ORDER BY intext', true, $bound), 'textkey')), $waiting));
    $total = count($waiting) + count($done);
    $name = resurrection_text_part_name($part);
    if ($total === 0) return resurrection_staff_note((string)sprintf_translate('Nothing waits in %s, and nothing there is translated.', $name));
    $pages = (int)ceil($total / RESURRECTION_TEXTS_PAGE);
    $page = min($page, $pages);
    $from = ($page - 1) * RESURRECTION_TEXTS_PAGE;
    $here = array_slice($waiting, $from, RESURRECTION_TEXTS_PAGE);
    $there = array_slice($done, max(0, $from - count($waiting)), RESURRECTION_TEXTS_PAGE - count($here));
    $texts = [];
    foreach ($here === [] ? [] : db_query('SELECT intext,' . RESURRECTION_TEXT_KEY . ' AS textkey FROM ' . db_prefix('untranslated') . ' WHERE language=? AND namespace=? AND FIND_IN_SET(' . RESURRECTION_TEXT_KEY . ',?)>0', true, [...$bound, implode(',', $here)]) as $row) $texts[$row['textkey']] = $row;
    foreach ($there === [] ? [] : db_query('SELECT intext,outtext,author,' . RESURRECTION_TEXT_KEY . ' AS textkey FROM ' . db_prefix('translations') . ' WHERE language=? AND uri=? AND FIND_IN_SET(' . RESURRECTION_TEXT_KEY . ',?)>0', true, [...$bound, implode(',', $there)]) as $row) $texts[$row['textkey']] = $row;
    $rows = static fn (array $shown): string => resurrection_staff_rows(array_map(static function (string $key) use ($texts, $part, $page): string {
        $row = $texts[$key];
        $by = trim((string)full_sanitize((string)($row['author'] ?? '')));
        $lines = isset($row['outtext']) ? [resurrection_text_name((string)$row['outtext'], 120), ...($by === '' ? [] : [(string)sprintf_translate('By %s', $by)])] : [];
        return resurrection_staff_row(['name' => resurrection_text_name((string)$row['intext'], 120), 'href' => resurrection_texts_address($part, $page, 'text', (string)$row['intext']), 'in' => true, 'line' => $lines]);
    }, $shown));
    $said = match (count($waiting)) { 0 => sprintf_translate('Nothing waits in %s.', $name), 1 => sprintf_translate('1 text waits in %s.', $name), default => sprintf_translate('%s texts wait in %s.', number_format(count($waiting)), $name) };
    return resurrection_staff_note((string)$said) . $rows($here) . ($there === [] ? '' : resurrection_staff_heading((string)translate_inline('Translated Already'), null, '', number_format(count($done))) . $rows($there))
        . resurrection_admin_pager($page, $pages, static fn (int $n): string => resurrection_texts_address($part, $n), (string)translate_inline('Pages of texts'));
}
