<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Companions (companions.php), maintenance task 81 (docs/UI-DESIGN-SPEC.md, "Companions" and "One companion"): the list by kind, one companion's
 * page and a new one's, and what a save writes. What a press does to a row is lib/mount_companion_editor.php's; the list's kinds and the question
 * before a delete are lib/mount_pages.php's.
 */

require_once __DIR__ . '/mount_pages.php';

/** The way back to the list. */
const RESURRECTION_COMPANION_WAY = ['Back to Companions', 'companions.php'];
/** The healer's and the magician's levels: 0 to 30, as 1.1.2's form had them. */
const RESURRECTION_COMPANION_LEVELS = \Resurrection\Game\CompanionState::MAX_ABILITY_LEVEL;

/**
 * A companion's stored abilities, or null for ones that can't be read: something else than the four, or a yes or no that is neither. A level the
 * choice doesn't have is shown as it is.
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function resurrection_companion_abilities_stored(array $row): ?array {
    try { $abilities = \Resurrection\Security\ScalarState::read($row['abilities']); }
    catch (Throwable) { return null; }
    if (!is_array($abilities) || array_filter($abilities, static fn (mixed $value): bool => !is_scalar($value)) !== []) return null;
    try { \Resurrection\Game\CompanionState::abilities(array_diff_key($abilities, ['heal' => 1, 'magic' => 1])); }
    catch (DomainException) { return null; }
    return $abilities;
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/** Companions: a heading for each kind, and a row for each companion. */
function resurrection_companion_list(): never {
    page_header('Companions');
    resurrection_staff_title_act('companions.php?op=add', (string)translate_inline('Add One'));
    $places = resurrection_object_locations('camplocs');
    $kinds = [];
    foreach (db_query('SELECT * FROM ' . db_prefix('companions') . ' ORDER BY category, name', true) as $row) {
        $kind = (string)$row['category'];
        if ($kinds === [] || $kinds[count($kinds) - 1][0] !== $kind) $kinds[] = [$kind, []];
        $kinds[count($kinds) - 1][1][] = resurrection_companion_row($row, $places);
    }
    resurrection_object_kinds($kinds, (string)translate_inline('There are no companions.'), (string)translate_inline('To delete one, stop hiring it out first. Players who have it along keep it.'));
    page_footer();
    exit;
}

/**
 * A companion's row: the way in, and under "More" what else is done with it, each press bound to the companion as it is listed.
 * @param array<string, mixed> $row
 * @param array<int|string, mixed> $places
 */
function resurrection_companion_row(array $row, array $places): string {
    $id = (int)$row['companionid'];
    $on = (int)$row['companionactive'] !== 0;
    $name = resurrection_editor_name($row['name']);
    $line = [resurrection_object_price((int)$row['companioncostgems'], (int)$row['companioncostgold']) . '.'];
    $nowhere = resurrection_object_location_nowhere($places, (string)$row['companionlocation']);
    if ($nowhere !== '') $line[] = $nowhere . '.';
    $press = static fn (string $label, string $op, array $extra = [], bool $danger = false): string => resurrection_staff_press($label, "companions.php?op=$op&id=$id", resurrection_action_fields("companion-$op-$id", resurrection_object_action_context($op, $row, $extra)), $name, '', $danger);
    $more = [$press((string)translate_inline('Take It Along'), 'take', resurrection_companion_take_state()),
        $on ? $press((string)translate_inline('Stop Hiring It Out'), 'deactivate') : $press((string)translate_inline('Hire It Out'), 'activate')];
    if (!$on) $more[] = $press((string)translate_inline('Delete'), 'del', [], true);
    $edit = "companions.php?op=edit&id=$id";
    return resurrection_staff_row(['name' => $name, 'href' => $edit, 'in' => true, 'line' => $line, 'state' => [(string)($on ? translate_inline('For hire') : translate_inline('Not for hire')), $on],
        'act' => [(string)translate_inline('Edit'), $edit], 'more' => $more]);
}

/** "Hire It Out" and "Stop Hiring It Out". */
function resurrection_companion_turn(int $id, bool $on): never {
    $row = resurrection_object_set_active('companions', 'companionid', 'companion', 'companionactive', $id, $on ? 1 : 0, RESURRECTION_COMPANION_WAY);
    resurrection_editor_done((string)sprintf_translate($on ? '%s is for hire now.' : "%s isn't for hire any more.", resurrection_editor_name($row['name'])), 'companions.php');
}

/** "Take It Along": who comes along, or that nobody does. */
function resurrection_companion_taken(int $id): never {
    [$name, $came] = resurrection_companion_take($id, RESURRECTION_COMPANION_WAY);
    resurrection_editor_done((string)sprintf_translate($came ? '%s comes along with you now.' : "%s can't come along: you have as many companions as a player may have. Nothing was changed.", resurrection_editor_name($name)), 'companions.php');
}

/** Delete: the question, then the list. */
function resurrection_companion_removed(int $id): never {
    $row = resurrection_object_delete('companions', 'companionid', 'companion', $id, RESURRECTION_COMPANION_WAY, static function (array $row, array $intent) use ($id): void {
        resurrection_object_asks('companions.php?op=del&id=' . $id, 'Companions', $row['name'], $row['category'],
            [(string)translate_inline("It is deleted for good, with its settings for modules: nobody can hire it again. Players who have it as a companion now keep it.")],
            (string)translate_inline("Delete the companion"), 'companions.php', $intent);
    });
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', resurrection_editor_name($row['name'])), 'companions.php');
}

// ---------------------------------------------------------------------------------------------------------------------
// One companion.
// ---------------------------------------------------------------------------------------------------------------------

/** One companion's page, a new one's, and what a save writes. */
final class ResurrectionCompanionEditor extends ResurrectionEditor {
    /** The yes or no ones, each a column of its own. */
    private const RULES = ['cannotdie', 'cannotbehealed', 'allowinshades', 'allowinpvp', 'allowintrain'];
    /** The whole numbers, each a column of its own. */
    private const NUMBERS = ['companioncostdks', 'companioncostgems', 'companioncostgold', 'maxhitpoints', 'maxhitpointsperlevel', 'attack', 'attackperlevel', 'defense', 'defenseperlevel'];

    /** @param string $opens the module whose line is asked for */
    public function __construct(private readonly string $opens = '') {
        parent::__construct('companions', 'companionid', 'companion', 'the companion editor', RESURRECTION_COMPANION_WAY, '', 'companions');
    }

    /** A new companion's page. That it can't be healed is what 1.1.2's form began with; its strength is what the table gives one that says nothing. */
    public function add(): never {
        $values = ['name' => '', 'description' => '', 'category' => '', 'companionlocation' => 'all', 'jointext' => '', 'dyingtext' => '', 'does' => 'neither', 'heal' => '0', 'magic' => '0',
            'maxhitpoints' => '10', 'maxhitpointsperlevel' => '10', 'attack' => '1', 'defense' => '1'];
        foreach (self::NUMBERS as $column) $values[$column] ??= '0';
        foreach (self::RULES as $column) $values[$column] = $column === 'cannotbehealed' ? '1' : '0';
        $this->draw(null, $values);
    }

    protected function boxes(?array $row): array {
        $most = RESURRECTION_CONTENT_MAX_LEVEL;
        $choose = (string)translate_inline('Choose from what stands here.');
        $hired = resurrection_object_location_choice(resurrection_object_locations('camplocs'), $row === null ? null : (string)$row['companionlocation']);
        $whole = static fn (string $name, string $label, string $help, int $high = RESURRECTION_CONTENT_MAX_LEVEL): array => ['id' => 'companion-' . $name, 'label' => $label, 'kind' => 'text', 'help' => $help, 'problem' => resurrection_editor_whole(0, $high)];
        $rule = static fn (string $name, string $label, string $help): array => ['id' => 'companion-' . $name, 'label' => $label, 'kind' => 'choice', 'help' => $help, 'outside' => $choose, 'options' => [['0', (string)translate_inline('No')], ['1', (string)translate_inline('Yes')]]];
        $levels = [['0', (string)translate_inline('No')]];
        for ($level = 1; $level <= RESURRECTION_COMPANION_LEVELS; $level++) $levels[] = [(string)$level, (string)($level === 1 ? translate_inline('1 hit point') : sprintf_translate('%s hit points', $level))];
        $does = [['neither', (string)translate_inline('Neither')], ['fights', (string)translate_inline('Fights')], ['defends', (string)translate_inline('Defends')]];
        // Both is what the form could never store: it stays where it is stored.
        if ($row !== null && $this->does($row) === 'both') $does[] = ['both', (string)translate_inline('Both')];
        return [
            'name' => ['id' => 'companion-name', 'label' => (string)translate_inline('Name'), 'kind' => 'text', 'most' => 255, 'nameless' => (string)translate_inline('Give it a name.'), 'problem' => resurrection_editor_bytes(\Resurrection\Game\CompanionState::NAME_LENGTH),
                'help' => (string)translate_inline('Up to 255 letters, color codes among them. It needs one.')],
            'description' => ['id' => 'companion-description', 'label' => (string)translate_inline('What it says of itself'), 'kind' => 'lines', 'problem' => resurrection_editor_bytes(\Resurrection\Game\CompanionState::TEXT_LENGTH),
                'help' => (string)translate_inline('Players read it before they hire one. Empty says nothing.')],
            'category' => ['id' => 'companion-category', 'label' => (string)translate_inline('Kind'), 'kind' => 'text', 'most' => 255, 'help' => (string)translate_inline('It stands before its numbers where it is for hire. Empty says nothing.')],
            'companionlocation' => ['id' => 'companion-companionlocation', 'label' => (string)translate_inline('For hire in'), 'kind' => 'choice', 'options' => $hired['options'], 'outside' => $choose,
                'help' => $hired['help'] !== '' ? $hired['help'] : (string)translate_inline('Where the camp hires it out: in one place, or everywhere.')],
            'companioncostdks' => $whole('companioncostdks', (string)translate_inline('Dragon kills'), (string)translate_inline('It is for hire to players with this many or more, up to 127. 0 is everybody.'), 127),
            'companioncostgems' => $whole('companioncostgems', (string)translate_inline('Gems'), (string)translate_inline('0 is none.')),
            'companioncostgold' => $whole('companioncostgold', (string)translate_inline('Gold'), (string)translate_inline('0 is none.')),
            'maxhitpoints' => $whole('maxhitpoints', (string)translate_inline('Hit points'), (string)translate_inline('What it has beside what each level adds. At level 1 the two together are 1 at least.')),
            'maxhitpointsperlevel' => $whole('maxhitpointsperlevel', (string)translate_inline('Hit points a level adds'), (string)translate_inline("Once for each level the player has, the first too. 0 adds nothing.")),
            'attack' => $whole('attack', (string)translate_inline('Attack'), (string)translate_inline('How hard it hits, and its spells too. 0 is none.')),
            'attackperlevel' => $whole('attackperlevel', (string)translate_inline('Attack a level adds'), (string)translate_inline('0 adds nothing.')),
            'defense' => $whole('defense', (string)translate_inline('Defense'), (string)translate_inline('How well it keeps from being hit. 0 is none.')),
            'defenseperlevel' => $whole('defenseperlevel', (string)translate_inline('Defense a level adds'), (string)translate_inline('0 adds nothing.')),
            'does' => ['id' => 'companion-does', 'label' => (string)translate_inline('Fights or defends'), 'kind' => 'choice', 'options' => $does, 'outside' => $choose,
                'help' => (string)translate_inline("One that fights strikes after the player does. One that defends stands before the player and takes the foe's blow for them. It acts once a round, so one that heals or casts does that instead.")],
            'heal' => ['id' => 'companion-heal', 'label' => (string)translate_inline('Heals'), 'kind' => 'choice', 'options' => $levels, 'outside' => $choose,
                'help' => (string)translate_inline('How many it heals a round at most: the player first, then another companion. It does nothing else then, and the foe strikes at it.')],
            'magic' => ['id' => 'companion-magic', 'label' => (string)translate_inline('Casts'), 'kind' => 'choice', 'options' => $levels, 'outside' => $choose,
                'help' => (string)translate_inline('How many each spell costs it. The spell strikes as hard as its attack does, not harder for costing more.')],
            'cannotdie' => $rule('cannotdie', (string)translate_inline("Can't die"), (string)translate_inline('Yes: without hit points it is out of the fight and stays with the player. No: it is gone.')),
            'cannotbehealed' => $rule('cannotbehealed', (string)translate_inline("Can't be healed"), (string)translate_inline("Yes: the camp and the healer don't heal it, and one that heals heals nobody but the player.")),
            'allowinshades' => $rule('allowinshades', (string)translate_inline('Goes to the Shades'), (string)translate_inline('Yes: it fights beside the player while they are dead.')),
            'allowinpvp' => $rule('allowinpvp', (string)translate_inline('Fights other players'), (string)translate_inline('No: it stands back when a player attacks another.')),
            'allowintrain' => $rule('allowintrain', (string)translate_inline('Fights masters'), (string)translate_inline('No: it stands back in training.')),
            'jointext' => ['id' => 'companion-jointext', 'label' => (string)translate_inline('When it joins'), 'kind' => 'lines', 'problem' => resurrection_editor_bytes(\Resurrection\Game\CompanionState::TEXT_LENGTH), 'help' => (string)translate_inline('The player reads it when they hire it. Empty says nothing.')],
            'dyingtext' => ['id' => 'companion-dyingtext', 'label' => (string)translate_inline('When it dies'), 'kind' => 'text', 'most' => 255, 'help' => (string)translate_inline('The player reads it then. Empty says that it catches its last breath.')],
        ];
    }

    /**
     * Whether a stored companion fights or defends: the choice's word, or '' where its abilities can't be read.
     * @param array<string, mixed> $row
     */
    private function does(array $row): string {
        $stored = resurrection_companion_abilities_stored($row);
        if ($stored === null) return '';
        return [['neither', 'defends'], ['fights', 'both']][empty($stored['fight']) ? 0 : 1][empty($stored['defend']) ? 0 : 1];
    }

    protected function stored(array $row): array {
        $stored = ['does' => $this->does($row)];
        foreach (['name', 'description', 'category', 'companionlocation', 'jointext', 'dyingtext', ...self::NUMBERS] as $column) $stored[$column] = (string)$row[$column];
        foreach (self::RULES as $column) $stored[$column] = (int)$row[$column] === 0 ? '0' : '1';
        $abilities = resurrection_companion_abilities_stored($row);
        // What can't be read is none of the choices, so that a save asks for one.
        foreach (['heal', 'magic'] as $level) $stored[$level] = $abilities === null ? '' : (string)($abilities[$level] ?? '0');
        return $stored;
    }

    /** The camp hires out nothing that has no hit points at level 1. Until maintenance task 81 it was saved, and the player met the refusal. */
    protected function between(array $typed, ?array $row, array $wrong): array {
        if (isset($wrong['maxhitpoints']) || isset($wrong['maxhitpointsperlevel']) || (int)$typed['maxhitpoints'] + (int)$typed['maxhitpointsperlevel'] > 0) return [];
        return ['maxhitpoints' => (string)translate_inline('It would have none at level 1. Give it 1 at least, here or for each level.'), 'maxhitpointsperlevel' => (string)translate_inline('It would have none at level 1. Give it 1 at least, here or above.')];
    }

    protected function write(?array $row, array $typed, array $changed): string {
        $values = $abilities = [];
        foreach ($changed as $name) {
            if ($name === 'does') {
                // Only what is another of the two is written, so that what 1.1.2 stored for a no stays.
                $was = $row === null ? '' : $this->does($row);
                foreach (['fight' => ['fights', 'both'], 'defend' => ['defends', 'both']] as $key => $yes) {
                    $on = in_array($typed['does'], $yes, true);
                    if ($was === '' || in_array($was, $yes, true) !== $on) $abilities[$key] = $on ? '1' : false;
                }
            } elseif ($name === 'heal' || $name === 'magic') $abilities[$name] = $typed[$name];
            else $values[$name] = in_array($name, [...self::NUMBERS, ...self::RULES], true) ? (int)$typed[$name] : $typed[$name];
        }
        // The abilities are one stored text, as a mount's buff is.
        if ($abilities !== []) $values['abilities'] = resurrection_companion_abilities($row === null ? null : resurrection_companion_abilities_stored($row), $abilities);
        $this->added = resurrection_object_write('companions', 'companionid', $row, $row === null ? $values + ['companionactive' => 0] : $values);
        $name = resurrection_editor_name($typed['name']);
        return (string)($row === null ? sprintf_translate("Added: %s. It isn't for hire yet.", $name) : sprintf_translate('Saved: %s.', $name));
    }

    protected function after(int $id): void { invalidatedatacache('companiondata-' . $id); }

    protected function landed(array $typed): string { return 'companions.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['companionid'];
        $broken = $row !== null && resurrection_companion_abilities_stored($row) === null;
        $parts = [
            ['id' => 'companion-part-companion', 'name' => (string)translate_inline('The Companion'), 'said' => $this->said($values), 'in' => ['name', 'description', 'category', 'companionlocation']],
            ['id' => 'companion-part-price', 'name' => (string)translate_inline('Price'), 'said' => trim(resurrection_object_price((int)$values['companioncostgems'], (int)$values['companioncostgold']) . ' ' . resurrection_object_kills((int)$values['companioncostdks'])),
                'in' => ['companioncostdks', 'companioncostgems', 'companioncostgold']],
            ['id' => 'companion-part-strength', 'name' => (string)translate_inline('Strength'), 'said' => $this->strength($values), 'in' => ['maxhitpoints', 'maxhitpointsperlevel', 'attack', 'attackperlevel', 'defense', 'defenseperlevel']],
            ['id' => 'companion-part-does', 'name' => (string)translate_inline('What It Does'), 'said' => $broken && $answer === [] ? (string)translate_inline("Can't be read") : $this->doing($values),
                'in' => [...($broken ? [[resurrection_staff_note((string)translate_inline("What is stored here can't be read, and nobody can hire it. Say what it does, and save."))]] : []), 'does', 'heal', 'magic']],
            ['id' => 'companion-part-rules', 'name' => (string)translate_inline('Rules'), 'said' => $this->rules($values), 'in' => self::RULES],
            ['id' => 'companion-part-says', 'name' => (string)translate_inline('What It Says'), 'said' => resurrection_editor_written([$values['jointext'], $values['dyingtext']]), 'in' => ['jointext', 'dyingtext']],
        ];
        $page = ['out' => [(string)translate_inline('Companions'), 'companions.php'], 'address' => $row === null ? 'companions.php?op=add' : "companions.php?op=edit&id=$id", 'save' => $row === null ? 'companions.php?op=save' : "companions.php?op=save&id=$id",
            'button' => (string)translate_inline('Save the Companion'), 'parts' => $parts, 'open' => $this->opens];
        $this->form($page + ($row === null ? ['title' => 'A New Companion'] : ['name' => resurrection_editor_name($row['name'])]), $row, $values, $answer);
    }

    /**
     * "Florenz, Healer, for hire in Degolburg".
     * @param array<string, string> $values
     */
    private function said(array $values): string {
        $nowhere = resurrection_object_location_nowhere(resurrection_object_locations('camplocs'), $values['companionlocation']) !== '';
        $hired = $nowhere ? translate_inline('for hire nowhere') : ($values['companionlocation'] === 'all' ? translate_inline('for hire everywhere') : sprintf_translate('for hire in %s', $values['companionlocation']));
        return implode(', ', array_filter([resurrection_editor_name($values['name']), trim((string)full_sanitize($values['category'])), (string)$hired], static fn (string $word): bool => $word !== ''));
    }

    /**
     * "20 hit points and 20 a level, 5 attack and 2 a level, 1 defense and 2 a level".
     * @param array<string, string> $values
     */
    private function strength(array $values): string {
        if ($values['maxhitpoints'] . $values['attack'] . $values['defense'] === '') return (string)translate_inline('Not said yet');
        $said = [];
        foreach (['maxhitpoints' => '%s hit points', 'attack' => '%s attack', 'defense' => '%s defense'] as $column => $words) {
            $words = $column === 'maxhitpoints' && (int)$values[$column] === 1 ? translate_inline('1 hit point') : sprintf_translate($words, number_format((int)$values[$column]));
            $said[] = (int)$values[$column . 'perlevel'] === 0 ? (string)$words : (string)sprintf_translate('%s and %s a level', $words, number_format((int)$values[$column . 'perlevel']));
        }
        return implode(', ', $said);
    }

    /**
     * "Heals up to 2 hit points a round", "Fights".
     * @param array<string, string> $values
     */
    private function doing(array $values): string {
        $said = [];
        $heal = (int)$values['heal'];
        $magic = (int)$values['magic'];
        if ($heal > 0) $said[] = (string)($heal === 1 ? translate_inline('Heals 1 hit point a round') : sprintf_translate('Heals up to %s hit points a round', $heal));
        if ($magic > 0) $said[] = (string)($magic === 1 ? translate_inline('Casts for 1 hit point of its own') : sprintf_translate('Casts for %s hit points of its own', $magic));
        $does = ['fights' => 'Fights', 'defends' => 'Defends', 'both' => 'Fights and defends'][$values['does']] ?? null;
        if ($does !== null) $said[] = (string)translate_inline($does);
        return $said === [] ? (string)translate_inline('Nothing') : implode('. ', $said);
    }

    /**
     * The five rules, each as it is: "Can die, can be healed, goes to the Shades, ...".
     * @param array<string, string> $values
     */
    private function rules(array $values): string {
        $words = ['cannotdie' => ['can die', "can't die"], 'cannotbehealed' => ['can be healed', "can't be healed"], 'allowinshades' => ['stays out of the Shades', 'goes to the Shades'],
            'allowinpvp' => ["doesn't fight players", 'fights players'], 'allowintrain' => ["doesn't fight masters", 'fights masters']];
        $said = [];
        foreach ($words as $column => $both) $said[] = (string)translate_inline($both[$values[$column] === '1' ? 1 : 0]);
        return resurrection_staff_begins(implode(', ', $said));
    }
}
