<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Taunts (taunt.php), maintenance task 82 (docs/UI-DESIGN-SPEC.md, "Taunts" and "One taunt"): the list with its find; one taunt's page and a new one's,
 * with how it reads; and what a save writes. Until then the list was a table, and every save put the name of who pressed over who wrote the taunt. Which
 * taunt a monster says is lib/taunt.php's.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/substitute.php';

/** What is looked for is cut at as many letters. */
const RESURRECTION_TAUNT_FIND_LENGTH = 120;

/**
 * What an address or a find looks for in the taunts' words; '' for every taunt.
 * @param array<string, mixed> $from
 * @throws InvalidArgumentException
 */
function resurrection_taunt_asked(array $from): string {
    $q = \Resurrection\Http\Input::string($from, 'q');
    if (strlen($q) > RESURRECTION_TAUNT_BYTES || preg_match('//u', $q) !== 1 || str_contains($q, "\0")) throw new InvalidArgumentException('Invalid find.');
    return mb_substr(trim($q), 0, RESURRECTION_TAUNT_FIND_LENGTH, 'UTF-8');
}

/**
 * An address of Taunts: a list's own, or, with $words, one that comes back to it.
 * @param array<string, string|int> $words
 */
function resurrection_taunt_address(string $q, array $words = []): string {
    $words += $q === '' ? [] : ['q' => $q];
    return 'taunt.php' . ($words === [] ? '' : '?' . http_build_query($words, '', '&', PHP_QUERY_RFC3986));
}

/**
 * The way back to a list.
 * @return array{0: string, 1: string}
 */
function resurrection_taunt_way(string $q): array { return ['Back to Taunts', resurrection_taunt_address($q)]; }

/** A taunt's words as they are stored, their colors out, on one line; or that there are none. */
function resurrection_taunt_words(mixed $stored): string {
    $words = trim((string)preg_replace('/\s+/u', ' ', mb_scrub((string)full_sanitize(str_replace('`n', ' ', (string)$stored)), 'UTF-8')));
    return $words === '' ? (string)translate_inline('No words') : $words;
}

/** Its first words, for a line that names it. */
function resurrection_taunt_name(mixed $stored): string { return resurrection_staff_first_words(resurrection_taunt_words($stored)); }

/** Taunts: what they are, the find, a row for each, and the codes. What is looked for is text, and is looked for in the words as they stand here. */
function resurrection_taunt_list(string $q): void {
    $rows = db_query("SELECT * FROM " . db_prefix("taunts") . " ORDER BY tauntid", true);
    $found = $q === '' ? $rows : array_values(array_filter($rows, static fn (array $row): bool => (string)$row['taunt'] !== '' && mb_stripos(resurrection_taunt_words($row['taunt']), $q, 0, 'UTF-8') !== false));
    page_header('Taunts');
    // What is looked for has nothing to do with a new one.
    resurrection_staff_title_act('taunt.php?op=edit', (string)translate_inline('Add One'));
    rawoutput(resurrection_staff_note((string)translate_inline('What a monster says over a dead player. It goes in the news.')));
    rawoutput(resurrection_staff_find('taunt.php?op=search', ['post' => true, 'box' => ['name' => 'q', 'label' => (string)translate_inline('Find in the words'), 'value' => $q, 'most' => RESURRECTION_TAUNT_FIND_LENGTH],
        'button' => (string)translate_inline('Find'), 'clear' => $q === '' ? null : [(string)translate_inline('Clear'), 'taunt.php']]));
    $count = count($found);
    if ($q !== '') rawoutput(resurrection_staff_note((string)($count === 0 ? sprintf_translate('No taunt has "%s" in it.', $q) : ($count === 1 ? sprintf_translate('1 taunt has "%s" in it.', $q) : sprintf_translate('%s taunts have "%s" in them.', number_format($count), $q)))));
    elseif ($rows === []) rawoutput(resurrection_staff_note((string)translate_inline('There are no taunts.')));
    rawoutput(resurrection_staff_rows(array_map(static function (array $row) use ($q): string {
        $id = (int)$row['tauntid'];
        $name = resurrection_taunt_name($row['taunt']);
        $by = trim((string)full_sanitize((string)$row['editor']));
        $edit = resurrection_taunt_address($q, ['op' => 'edit', 'tauntid' => $id]);
        return resurrection_staff_row(['name' => resurrection_taunt_words($row['taunt']), 'about' => $name, 'href' => $edit, 'in' => true, 'act' => [(string)translate_inline('Edit'), $edit],
            'more' => [resurrection_staff_press((string)translate_inline('Delete'), resurrection_taunt_address($q, ['op' => 'del', 'tauntid' => $id]), resurrection_action_fields('taunt-del-' . $id, resurrection_content_context('del', $row)), $name, '', true)]]
            + ($by === '' ? [] : ['line' => (string)sprintf_translate('By %s', $by)]));
    }, $found)) . resurrection_taunt_codes());
}

/** The codes, on a line that opens. */
function resurrection_taunt_codes(): string {
    return resurrection_staff_fold((string)translate_inline('Words That Stand for Others'), (string)translate_inline('%w is the player, %x their weapon'),
        resurrection_substitution_codes((string)translate_inline("The following codes are supported (case matters):"), (string)translate_inline("monster")));
}

/** Delete: the question, then the list as it was. */
function resurrection_taunt_delete(string $q): never {
    $way = resurrection_taunt_way($q);
    $name = '';
    resurrection_content_delete('taunts', 'tauntid', 'tauntid', 'taunt', 'the taunt editor', static function (array $row, array $intent) use ($q, $way, &$name): void {
        $name = resurrection_taunt_name($row['taunt']);
        if (!array_key_exists('confirmed', $_POST)) { page_header('Taunts'); resurrection_staff_way_out($way[1], (string)translate_inline('Taunts')); }
        resurrection_staff_question(resurrection_taunt_address($q, ['op' => 'del', 'tauntid' => (int)$row['tauntid']]), 'Taunts', (string)translate_inline("Delete This Taunt?"), resurrection_taunt_words($row['taunt']),
            [(string)translate_inline("It is deleted for good: the monsters no longer say it when they kill a player.")], (string)translate_inline("Delete the taunt"), $way[1], $intent);
    }, $way);
    resurrection_editor_done((string)sprintf_translate('Deleted: %s', $name), $way[1]);
}

/** One taunt's page, a new one's, and what a save writes. */
final class ResurrectionTauntEditor extends ResurrectionEditor {
    /** @param string $q what the list it was opened from looks for */
    public function __construct(private readonly string $q = '') {
        parent::__construct('taunts', 'tauntid', 'taunt', 'the taunt editor', resurrection_taunt_way($q), 'tauntid');
    }

    /** A new taunt's page. */
    public function add(): never { $this->draw(null, ['taunt' => '']); }

    protected function boxes(?array $row): array {
        $bytes = resurrection_editor_bytes(RESURRECTION_TAUNT_BYTES);
        return ['taunt' => ['id' => 'taunt-text', 'label' => (string)translate_inline('The words'), 'kind' => 'lines', 'nameless' => (string)translate_inline('Give it words. Spaces and color codes alone are none.'),
            'help' => (string)translate_inline('As the news has them, with who says them: "I told you so," laughs %W.'),
            // The news, the mail and the forest format it, so a % beside no code would stop their pages.
            'problem' => static fn (string $value): string => $bytes($value) ?: (resurrection_taunt_formats($value) ? '' : (string)translate_inline('Write a % twice, %%, when it is no part of a code.'))]];
    }

    protected function stored(array $row): array { return ['taunt' => (string)$row['taunt']]; }

    protected function write(?array $row, array $typed, array $changed): string {
        global $session;
        // Who wrote it changes only when its words do.
        resurrection_taunt_write($row, $typed['taunt'], (string)$session['user']['login']);
        return (string)sprintf_translate($row === null ? 'Added: %s' : 'Saved: %s', resurrection_taunt_name($typed['taunt']));
    }

    protected function landed(array $typed): string { return 'taunt.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['tauntid'];
        $this->form(['title' => $row === null ? 'A New Taunt' : 'One Taunt', 'out' => [(string)translate_inline('Taunts'), resurrection_taunt_address($this->q)], 'save' => resurrection_taunt_address($this->q, ['op' => 'save']),
            'address' => resurrection_taunt_address($this->q, ['op' => 'edit'] + ($row === null ? [] : ['tauntid' => $id])), 'under' => $this->reads($values['taunt'], isset($answer['wrong'])) . resurrection_taunt_codes()], $row, $values, $answer);
    }

    /** How a taunt reads, against a made-up monster and with the one who reads it for the player; nothing for one that is refused or has no words. */
    private function reads(string $taunt, bool $refused): string {
        if (!resurrection_editor_named($taunt)) return '';
        $said = resurrection_taunt_sample($taunt);
        if ($said === null) return $refused ? '' : resurrection_staff_warning((string)translate_inline("How it reads can't be shown."), (string)translate_inline('A % in it is no part of a code. Write it twice, %%.'));
        return "<div class='rz-tried rz-sreads'><p><b>" . resurrection_admin_text((string)translate_inline('How It Reads')) . '</b></p><p>' . resurrection_nav_label((string)preg_replace('/`[cH<>]/', '', $said)) . '</p></div>';
    }
}
