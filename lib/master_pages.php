<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Masters (masters.php), maintenance task 80 (docs/UI-DESIGN-SPEC.md, "Masters" and "One master"): the list, by level, with what a level without a
 * master means for its players; one master's page and a new one's; and what a save writes. Until then a master moved to another level kept the
 * numbers of the one he left, as in 1.1.2.
 */

require_once __DIR__ . '/editor_pages.php';

/** The way back to the list. */
const RESURRECTION_MASTERS_WAY = ['Back to Masters', 'masters.php'];

/** A stored text as training shows it (resurrection_training_masters()): 1.1.2 stored it with slashes. */
function resurrection_master_text(mixed $stored): string {
    return stripslashes((string)$stored);
}

/**
 * The numbers of a master of a level: 1.1.2's formulas for a new one.
 * @return array{creaturehealth: int, creatureattack: int, creaturedefense: int}
 */
function resurrection_master_level_numbers(int $level): array {
    return ['creaturehealth' => $level === 1 ? 12 : $level * 11, 'creatureattack' => $level * 2, 'creaturedefense' => $level * 2];
}

/**
 * What players without a master of their own level meet: the nearest one below, as training picks him (resurrection_training_masters()), or nobody when
 * there is none.
 * @param list<int> $levels the levels that have a master
 * @return array{below: list<int>, nobody: list<int>} the levels from 1 to 14 without one, by which it is
 */
function resurrection_master_missing(array $levels): array {
    $missing = ['below' => [], 'nobody' => []];
    foreach (array_diff(range(1, RESURRECTION_MASTER_MAX_LEVEL), $levels) as $level) $missing[min([...$levels, RESURRECTION_CONTENT_MAX_LEVEL]) < $level ? 'below' : 'nobody'][] = $level;
    return $missing;
}

/**
 * Levels in words: "level 5", "levels 2, 5 and 9".
 * @param non-empty-list<int> $levels
 */
function resurrection_master_levels(array $levels): string {
    $last = array_pop($levels);
    return (string)($levels === [] ? sprintf_translate('level %s', $last) : sprintf_translate('levels %s and %s', implode(', ', $levels), $last));
}

/** Masters: the levels that have none first, then a row for each. */
function resurrection_master_list(): void {
    $rows = db_query("SELECT * FROM " . db_prefix("masters") . " ORDER BY creaturelevel,creatureid", true);
    page_header('Masters');
    resurrection_staff_title_act('masters.php?op=edit&id=0', (string)translate_inline('Add One'));
    ['below' => $below, 'nobody' => $nobody] = resurrection_master_missing(array_map(static fn (array $row): int => (int)$row['creaturelevel'], $rows));
    if ($nobody !== []) rawoutput(resurrection_staff_warning((string)sprintf_translate('There is no master for %s.', resurrection_master_levels($nobody)), (string)translate_inline("Players there have nobody to challenge, so they can't go on.")));
    if ($below !== []) rawoutput(resurrection_staff_warning((string)sprintf_translate('There is no master for %s.', resurrection_master_levels($below)), (string)translate_inline('Players there challenge the nearest one below.')));
    mass_module_prepare(['creatureportrait']);
    $shown = array_map(static function (array $row): string {
        $id = (int)$row['creatureid'];
        $name = resurrection_editor_name(resurrection_master_text($row['creaturename']));
        $weapon = trim((string)full_sanitize(resurrection_master_text($row['creatureweapon'])));
        return resurrection_staff_row(['picture' => resurrection_editor_portrait($row, \Resurrection\Ui\Art::FIGHT_TRAINING), 'name' => $name, 'href' => 'masters.php?op=edit&id=' . $id, 'in' => true,
            'line' => (string)($weapon === '' ? sprintf_translate('Level %s', (int)$row['creaturelevel']) : sprintf_translate('Level %s, %s', (int)$row['creaturelevel'], $weapon)), 'act' => [(string)translate_inline('Edit'), 'masters.php?op=edit&id=' . $id],
            'more' => [resurrection_staff_press((string)translate_inline('Delete'), 'masters.php?op=del&id=' . $id, resurrection_action_fields('master-del-' . $id, resurrection_content_context('del', $row)), $name, '', true)]]);
    }, $rows);
    rawoutput(resurrection_staff_rows($shown) . resurrection_staff_note(translate_inline('You can change the names, weapons and messages of all of the Training Masters.') . ' '
        . translate_inline('It is suggested, that you do not toy around with this, unless you know what you are doing.')));
}

/** Delete: the question, then the list. */
function resurrection_master_delete(): never {
    $name = '';
    resurrection_content_delete('masters', 'creatureid', 'id', 'master', 'the masters editor', static function (array $row, array $intent) use (&$name): void {
        $id = (int)$row['creatureid'];
        $level = (int)$row['creaturelevel'];
        $name = resurrection_editor_name(resurrection_master_text($row['creaturename']));
        $weapon = trim((string)full_sanitize(resurrection_master_text($row['creatureweapon'])));
        $others = array_map(static fn (array $other): int => (int)$other['creaturelevel'], db_query('SELECT creaturelevel FROM ' . db_prefix('masters') . ' WHERE creatureid<>?', true, [$id]));
        $missing = resurrection_master_missing($others);
        $only = match (true) {
            in_array($level, $missing['nobody'], true) => [(string)sprintf_translate("This is the only master of level %s. Until there is another, its players have nobody to challenge, so they can't go on.", $level)],
            in_array($level, $missing['below'], true) => [(string)sprintf_translate('This is the only master of level %s. Until there is another, its players challenge the nearest one below.', $level)],
            default => [],
        };
        if (!array_key_exists('confirmed', $_POST)) { page_header('Masters'); resurrection_staff_way_out('masters.php', (string)translate_inline('Masters')); }
        resurrection_staff_question('masters.php?op=del&id=' . $id, 'Masters', (string)sprintf_translate('Delete %s?', $name),
            (string)($weapon === '' ? sprintf_translate('Level %s', $level) : sprintf_translate('Level %s, %s', $level, $weapon)),
            [(string)translate_inline('It is deleted for good, with its weapon and its lines.'), ...$only], (string)translate_inline('Delete the master'), 'masters.php', $intent);
    }, RESURRECTION_MASTERS_WAY);
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', $name), 'masters.php');
}

/** One master's page, a new one's, and what a save writes. */
final class ResurrectionMasterEditor extends ResurrectionEditor {
    public function __construct() {
        parent::__construct('masters', 'creatureid', 'master', 'the masters editor', RESURRECTION_MASTERS_WAY, '');
    }

    /** A new master's page. */
    public function add(): never {
        $this->draw(null, ['name' => '', 'level' => '1', 'weapon' => '', 'lose' => '', 'win' => '']);
    }

    protected function boxes(?array $row): array {
        $levels = array_map(static fn (int $level): array => [(string)$level, (string)$level], range(1, RESURRECTION_MASTER_MAX_LEVEL));
        // A level of a host's own stays as it is stored until another is chosen.
        $own = $row === null ? '1' : (string)$row['creaturelevel'];
        if (!in_array($own, array_column($levels, 0), true)) array_unshift($levels, [$own, $own === '' ? (string)translate_inline('None') : $own]);
        // Training formats a speech that holds one of the codes, so a % beside them would stop the fight's page.
        $formats = static fn (string $speech): string => resurrection_taunt_sample($speech, false) !== null ? '' : (string)translate_inline('Write a % twice, %%, when it is no part of a code: this speech has a code in it.');
        return [
            'name' => ['id' => 'master-name', 'label' => (string)translate_inline('Name'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creaturename'], 'nameless' => (string)translate_inline('Give the master a name.')],
            'level' => ['id' => 'master-level', 'label' => (string)translate_inline('Level'), 'kind' => 'choice', 'options' => $levels, 'outside' => (string)sprintf_translate('Choose a level from %s to %s.', 1, RESURRECTION_MASTER_MAX_LEVEL), 'help' => (string)translate_inline("A new level sets the master's numbers.")],
            'weapon' => ['id' => 'master-weapon', 'label' => (string)translate_inline('Weapon'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creatureweapon']],
            'lose' => ['id' => 'master-lose', 'label' => (string)translate_inline('When the player wins'), 'kind' => 'lines', 'most' => RESURRECTION_CREATURE_TEXT['creaturelose'], 'problem' => $formats],
            'win' => ['id' => 'master-win', 'label' => (string)translate_inline('When the player loses'), 'kind' => 'lines', 'most' => RESURRECTION_CREATURE_TEXT['creaturewin'], 'problem' => $formats],
        ];
    }

    protected function stored(array $row): array {
        return ['name' => (string)$row['creaturename'], 'level' => (string)$row['creaturelevel'], 'weapon' => (string)$row['creatureweapon'], 'lose' => (string)$row['creaturelose'], 'win' => (string)$row['creaturewin']];
    }

    protected function write(?array $row, array $typed, array $changed): string {
        $values = [];
        foreach (['name' => 'creaturename', 'weapon' => 'creatureweapon', 'lose' => 'creaturelose', 'win' => 'creaturewin'] as $box => $column) if (in_array($box, $changed, true)) $values[$column] = $typed[$box];
        // The three numbers go with the level: a master whose level stays keeps the ones he has, whatever they are.
        if (in_array('level', $changed, true)) $values += ['creaturelevel' => (int)$typed['level']] + resurrection_master_level_numbers((int)$typed['level']);
        resurrection_master_write($row, $values);
        return (string)sprintf_translate($row === null ? 'Added: %s.' : 'Saved: %s.', resurrection_editor_name(resurrection_master_text($typed['name'])));
    }

    protected function landed(array $typed): string {
        return 'masters.php';
    }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['creatureid'];
        $page = ['out' => [(string)translate_inline('Masters'), 'masters.php'], 'address' => 'masters.php?op=edit&id=' . $id, 'save' => 'masters.php?op=save&id=' . $id,
            'under' => resurrection_staff_fold((string)translate_inline('Words That Stand for Others'), (string)translate_inline('%w is the player, %x their weapon'),
                resurrection_substitution_codes((string)translate_inline('The following codes are supported in both speeches (case matters):'), (string)translate_inline('master')))];
        if ($row === null) $this->form($page + ['title' => 'A New Master'], null, $values, $answer);
        $health = (int)$row['creaturehealth'];
        $numbers = (string)sprintf_translate($health === 1 ? '%s hit point, %s attack, %s defense' : '%s hit points, %s attack, %s defense', number_format($health), number_format((int)$row['creatureattack']), number_format((int)$row['creaturedefense']));
        $this->form($page + ['name' => resurrection_editor_name(resurrection_master_text($row['creaturename'])),
            'who' => resurrection_staff_who(resurrection_editor_portrait($row, \Resurrection\Ui\Art::FIGHT_TRAINING, true), (string)sprintf_translate('Level %s', (int)$row['creaturelevel']), $numbers)], $row, $values, $answer);
    }
}
