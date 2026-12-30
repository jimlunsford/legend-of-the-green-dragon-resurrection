<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Creatures (creatures.php), maintenance task 80 (docs/UI-DESIGN-SPEC.md, "Creatures" and "One creature"): the list, a level at a time or every
 * one, with its find; one creature's page, a new one's and a copy's; and what a save writes. Until then the list was a table under a row of
 * chips, and every save wrote every number of the creature's level over its own.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/creatures.php';
require_once __DIR__ . '/../src/Game/CreatureAi.php';

/** Creatures a page: every find was one page until maintenance task 80, up to all 288. */
const RESURRECTION_CREATURE_PAGE_SIZE = 50;
/** No creature can hold more letters in one place than its longest column has (creatures.creaturelose), so one more finds as little as any number. */
const RESURRECTION_CREATURE_FIND_LENGTH = 121;
/** Where a creature lives, as its two columns have it: the choice's value => [forest, graveyard]. */
const RESURRECTION_CREATURE_PLACES = ['forest' => [1, 0], 'graveyard' => [0, 1], 'both' => [1, 1], 'nowhere' => [0, 0]];
/** The way of fighting this game knows beside the usual one, as a creature stores it (src/Game/CreatureAi.php). */
const RESURRECTION_CREATURE_STEALS = 'bundled:gypsy-bandit';

/**
 * Which list an address or a find is for: 'level', 0 for every one; 'q', what is looked for; and the page. An address without any of them is
 * level 1, as before, and a find that names no level is every one.
 * @param array<string, mixed> $from
 * @return array{level: int, q: string, page: int}
 * @throws InvalidArgumentException
 */
function resurrection_creature_list_asked(array $from): array {
    $q = \Resurrection\Http\Input::string($from, 'q');
    if (strlen($q) > RESURRECTION_TAUNT_BYTES || preg_match('//u', $q) !== 1 || str_contains($q, "\0")) throw new InvalidArgumentException('Invalid find.');
    $q = mb_substr(trim($q), 0, RESURRECTION_CREATURE_FIND_LENGTH, 'UTF-8');
    $level = ($from['level'] ?? null) === 'all' ? 0 : \Resurrection\Http\Input::integer($from, 'level', $q === '' ? 1 : 0, 0);
    if ($level > RESURRECTION_CONTENT_MAX_LEVEL) throw new InvalidArgumentException('Level out of range.');
    // creatures.php?level=0 was level 1, and still is.
    if (($from['level'] ?? null) === '0') $level = 1;
    return ['level' => $level, 'q' => $q, 'page' => min(RESURRECTION_CONTENT_MAX_LEVEL, \Resurrection\Http\Input::integer($from, 'page', 1, 1))];
}

/**
 * An address of Creatures: a list's own, or, with $words, one that comes back to it.
 * @param array{level: int, q: string, page: int} $list
 * @param array<string, string|int> $words
 */
function resurrection_creature_address(array $list, array $words = []): string {
    return 'creatures.php?' . http_build_query($words + ['level' => $list['level'] === 0 ? 'all' : $list['level']] + ($list['q'] === '' ? [] : ['q' => $list['q']]) + ($list['page'] === 1 ? [] : ['page' => $list['page']]), '', '&', PHP_QUERY_RFC3986);
}

/**
 * The way back to a list.
 * @param array{level: int, q: string, page: int}|null $list
 * @return array{0: string, 1: string}
 */
function resurrection_creature_way(?array $list): array {
    return ['Back to Creatures', $list === null ? 'creatures.php' : resurrection_creature_address($list)];
}

/** Whether the signed-in account may set how a creature fights: the flag the box for its script had. */
function resurrection_creature_fights_allowed(): bool {
    global $session;
    return ((int)$session['user']['superuser'] & (SU_MEGAUSER | SU_RAW_SQL)) !== 0;
}

/** How a creature fights, by the script it stores: 'usual', 'steals', or 'own' for one this game doesn't know. */
function resurrection_creature_fights(mixed $script): string {
    $script = (string)$script;
    return $script === '' ? 'usual' : (\Resurrection\Game\CreatureAi::supported($script) ? 'steals' : 'own');
}

/**
 * The numbers lib/creatures.php gives a level, 1 to 17, and none for any other: the forest goes no further, and 1.1.2 set none for level 18.
 * @return array<string, int>
 */
function resurrection_creature_level_numbers(int $level): array {
    if ($level < 1 || $level >= RESURRECTION_CREATURE_MAX_LEVEL) return [];
    $numbers = creature_stats($level);
    unset($numbers['creaturelevel']);
    return array_map('intval', $numbers);
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * How many creatures each level has, those that fit what is looked for alone.
 * @return array<int, int>
 */
function resurrection_creature_levels(string $q): array {
    $like = '%' . strtr($q, ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
    $levels = [];
    foreach (db_query("SELECT creaturelevel,COUNT(*) AS n FROM " . db_prefix("creatures") . " WHERE ?='' OR creaturename LIKE ? ESCAPE '|' OR creatureweapon LIKE ? ESCAPE '|' OR creaturelose LIKE ? ESCAPE '|' OR createdby LIKE ? ESCAPE '|'"
        . " GROUP BY creaturelevel ORDER BY creaturelevel", true, [$q, $like, $like, $like, $like]) as $row) {
        $levels[(int)$row['creaturelevel']] = ($levels[(int)$row['creaturelevel']] ?? 0) + (int)$row['n'];
    }
    return $levels;
}

/**
 * A page of a list. What is looked for is text: a % or a _ in it stands for itself (until maintenance task 80 for anything, as in 1.1.2).
 * @param array{level: int, q: string, page: int} $list
 * @return list<array<string, mixed>>
 */
function resurrection_creature_page_rows(array $list): array {
    $like = '%' . strtr($list['q'], ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
    return db_query("SELECT * FROM " . db_prefix("creatures") . " WHERE (?=0 OR creaturelevel=?) AND (?='' OR creaturename LIKE ? ESCAPE '|' OR creatureweapon LIKE ? ESCAPE '|' OR creaturelose LIKE ? ESCAPE '|' OR createdby LIKE ? ESCAPE '|')"
        . " ORDER BY creaturelevel,creaturename,creatureid LIMIT ? OFFSET ?", true, [$list['level'], $list['level'], $list['q'], $like, $like, $like, $like, RESURRECTION_CREATURE_PAGE_SIZE, ($list['page'] - 1) * RESURRECTION_CREATURE_PAGE_SIZE]);
}

/**
 * Creatures: the find, what it found, and a row for each.
 * @param array{level: int, q: string, page: int} $list
 */
function resurrection_creature_list(array $list): void {
    ['level' => $level, 'q' => $q] = $list;
    $fits = resurrection_creature_levels($q);
    $all = $q === '' ? $fits : resurrection_creature_levels('');
    $total = $level === 0 ? array_sum($fits) : ($fits[$level] ?? 0);
    $pages = max(1, (int)ceil($total / RESURRECTION_CREATURE_PAGE_SIZE));
    // A page past the last, where the last row of one was deleted, is the last.
    $list['page'] = min($list['page'], $pages);
    $rows = resurrection_creature_page_rows($list);

    page_header('Creatures');
    // The level alone: what is looked for has nothing to do with a new one.
    $plain = ['q' => '', 'page' => 1] + $list;
    resurrection_staff_title_act(resurrection_creature_address($plain, ['op' => 'add']), (string)translate_inline('Add One'));
    $options = [['all', (string)sprintf_translate('Every level, with %s', number_format(array_sum($all)))]];
    $levels = array_filter($all, static fn (int $of): bool => $of > 0, ARRAY_FILTER_USE_KEY) + ($level === 0 ? [] : [$level => 0]);
    ksort($levels);
    foreach ($levels as $of => $count) $options[] = [(string)$of, $count === 0 ? (string)sprintf_translate('%s, with none', $of) : (string)sprintf_translate('%s, with %s', $of, number_format($count))];
    rawoutput(resurrection_staff_find('creatures.php?op=search', ['post' => true,
        'box' => ['name' => 'q', 'label' => (string)translate_inline('Name, weapon or author'), 'value' => $q, 'most' => RESURRECTION_CREATURE_FIND_LENGTH - 1],
        'choice' => ['name' => 'level', 'label' => (string)translate_inline('Level'), 'options' => $options, 'chosen' => $level === 0 ? 'all' : (string)$level],
        'button' => (string)translate_inline('Find'), 'clear' => $q === '' ? null : [(string)translate_inline('Clear'), resurrection_creature_address($plain)]]) . resurrection_focus_marker('rz-find-q'));
    $said = resurrection_creature_list_said($list, $total, array_sum($fits) - $total, count($rows));
    $others = $level !== 0 && $q !== '' && array_sum($fits) > $total ? ' ' . resurrection_admin_link((string)translate_inline('Show them all'), resurrection_creature_address(['level' => 0, 'page' => 1] + $list)) : '';
    if ($said !== '') rawoutput("<p class='rz-snote rz-snote-links'>" . resurrection_admin_text($said) . $others . '</p>');

    // Which modules have the hook for a portrait is looked up once, not once a creature (as for the accounts' portraits).
    mass_module_prepare(['creatureportrait']);
    $shown = array_map(static fn (array $row): string => resurrection_creature_row($row, $list), $rows);
    rawoutput(resurrection_staff_rows($shown) . resurrection_admin_pager($list['page'], $pages, static fn (int $page): string => resurrection_creature_address(['page' => $page] + $list), (string)translate_inline('Pages of creatures')));
}

/**
 * The line over the list: how many fit what is looked for, and how many more do on other levels; and which of them this page shows. A level
 * alone needs none: the choice has its number.
 * @param array{level: int, q: string, page: int} $list
 */
function resurrection_creature_list_said(array $list, int $total, int $more, int $shown): string {
    ['level' => $level, 'q' => $q] = $list;
    $n = number_format($total);
    if ($q === '') {
        if ($total === 0) return (string)($level === 0 ? translate_inline('There are no creatures.') : sprintf_translate('No creature is at level %s.', $level));
        if ($total === $shown) return '';
        $said = (string)($level === 0 ? sprintf_translate('%s creatures.', $n) : sprintf_translate('%s creatures at level %s.', $n, $level));
    } elseif ($level === 0) {
        $said = (string)($total === 0 ? sprintf_translate('No creature matches "%s".', $q) : ($total === 1 ? sprintf_translate('1 creature matches "%s".', $q) : sprintf_translate('%s creatures match "%s".', $n, $q)));
    } else {
        $said = (string)($total === 0 ? sprintf_translate('No creature at level %s matches "%s".', $level, $q) : ($total === 1 ? sprintf_translate('1 creature at level %s matches "%s".', $level, $q) : sprintf_translate('%s creatures at level %s match "%s".', $n, $level, $q)));
        if ($more > 0) {
            $said .= ' ' . ($total === 0 ? ($more === 1 ? translate_inline('1 does at another level.') : sprintf_translate('%s do at other levels.', number_format($more)))
                : ($more === 1 ? translate_inline('1 more does at another level.') : sprintf_translate('%s more do at other levels.', number_format($more))));
        }
    }
    $first = ($list['page'] - 1) * RESURRECTION_CREATURE_PAGE_SIZE + 1;
    if ($total !== $shown) $said .= ' ' . ($shown === 1 ? sprintf_translate('This is number %s.', number_format($first)) : sprintf_translate('These are %s to %s.', number_format($first), number_format($first + $shown - 1)));
    return $said;
}

/**
 * A creature's row: the way in, "Copy", and "Delete", which posts, bound to the creature as it is listed, and asks on a page first.
 * @param array<string, mixed> $row
 * @param array{level: int, q: string, page: int} $list
 */
function resurrection_creature_row(array $row, array $list): string {
    $id = (int)$row['creatureid'];
    $level = (int)$row['creaturelevel'];
    $name = resurrection_editor_name($row['creaturename']);
    $weapon = trim((string)full_sanitize((string)$row['creatureweapon']));
    $by = trim((string)full_sanitize((string)$row['createdby']));
    // From a level's own first page the creature's page needs no list: its level is the way out.
    $edit = $list['level'] === $level && $list['q'] === '' && $list['page'] === 1 ? 'creatures.php?op=edit&creatureid=' . $id : resurrection_creature_address($list, ['op' => 'edit', 'creatureid' => $id]);
    return resurrection_staff_row(['picture' => resurrection_editor_portrait($row, resurrection_creature_fight($row)), 'name' => $name, 'href' => $edit, 'in' => true,
        'line' => (string)($weapon === '' ? ($by === '' ? sprintf_translate('Level %s', $level) : sprintf_translate('Level %s. By %s', $level, $by)) : ($by === '' ? sprintf_translate('Level %s, %s', $level, $weapon) : sprintf_translate('Level %s, %s. By %s', $level, $weapon, $by))),
        'act' => [(string)translate_inline('Edit'), $edit], 'more' => [
            resurrection_staff_button((string)translate_inline('Copy'), resurrection_creature_address($list, ['op' => 'add', 'from' => $id]), $name),
            resurrection_staff_press((string)translate_inline('Delete'), resurrection_creature_address($list, ['op' => 'del', 'creatureid' => $id]), resurrection_action_fields('creature-del-' . $id, resurrection_content_context('del', $row)), $name, '', true),
        ]]);
}

/**
 * The kind of fight a creature is met in, for the hook that names its portrait's type.
 * @param array<string, mixed> $row
 */
function resurrection_creature_fight(array $row): string {
    return (int)$row['forest'] !== 1 && (int)$row['graveyard'] === 1 ? 'graveyard' : 'forest';
}

/**
 * Delete: the question, then the list as it was.
 * @param array{level: int, q: string, page: int} $list
 */
function resurrection_creature_delete(array $list): never {
    $way = resurrection_creature_way($list);
    $name = '';
    resurrection_content_delete('creatures', 'creatureid', 'creatureid', 'creature', 'the creature editor', static function (array $row, array $intent) use ($list, $way, &$name): void {
        $name = resurrection_editor_name($row['creaturename']);
        $weapon = trim((string)full_sanitize((string)$row['creatureweapon']));
        if (!array_key_exists('confirmed', $_POST)) { page_header('Creatures'); resurrection_staff_way_out($way[1], (string)translate_inline('Creatures')); }
        resurrection_staff_question(resurrection_creature_address($list, ['op' => 'del', 'creatureid' => (int)$row['creatureid']]), 'Creatures', (string)sprintf_translate('Delete %s?', $name),
            (string)($weapon === '' ? sprintf_translate('Level %s', (int)$row['creaturelevel']) : sprintf_translate('Level %s, %s', (int)$row['creaturelevel'], $weapon)),
            [(string)translate_inline('It is deleted for good, with its weapon and its messages. Players stop meeting it in the forest; a fight with it already under way ends as usual.'),
                (string)translate_inline('To have it in the game again, add it anew.')],
            (string)translate_inline('Delete the creature'), $way[1], $intent);
    }, $way);
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', $name), $way[1]);
}

// ---------------------------------------------------------------------------------------------------------------------
// One creature.
// ---------------------------------------------------------------------------------------------------------------------

/** One creature's page, a new one's, and what a save writes. */
final class ResurrectionCreatureEditor extends ResurrectionEditor {
    /**
     * @param array{level: int, q: string, page: int}|null $list the list the page was opened from; null for an address that names none
     * @param int $copy the creature a new one is a copy of, 0 for none
     */
    public function __construct(private readonly ?array $list, private readonly int $copy = 0) {
        parent::__construct('creatures', 'creatureid', 'creature', 'the creature editor', resurrection_creature_way($list), 'creatureid');
    }

    /** A new creature's page, at the list's level, or with everything filled in from another. Nothing is stored until it is saved. */
    public function add(): never {
        $values = ['creaturename' => '', 'creatureweapon' => '', 'creaturelevel' => (string)$this->start(), 'lives' => 'forest', 'creaturelose' => '', 'creaturewin' => '', 'fights' => 'usual'];
        if ($this->copy !== 0) {
            $row = resurrection_content_row('creatures', 'creatureid', $this->copy);
            if ($row === null) resurrection_content_failure(new OutOfBoundsException('Row not found.'), $this->page, $this->way);
            $values = array_replace($values, $this->stored($row));
            if ($values['fights'] === 'own') $values['fights'] = 'usual';
        }
        $this->draw(null, $values);
    }

    /** The level a new creature starts at: the list's, when a creature can have it. */
    private function start(): int {
        $level = $this->list['level'] ?? 1;
        return $level >= 1 && $level <= RESURRECTION_CREATURE_MAX_LEVEL ? $level : 1;
    }

    protected function boxes(?array $row): array {
        $levels = array_map(static fn (int $level): array => [(string)$level, (string)$level], range(1, RESURRECTION_CREATURE_MAX_LEVEL));
        // A level of a host's own stays as it is stored until another is chosen.
        $own = $row === null ? '1' : (string)$row['creaturelevel'];
        if (!in_array($own, array_column($levels, 0), true)) array_unshift($levels, [$own, $own === '' ? (string)translate_inline('None') : $own]);
        $boxes = [
            'creaturename' => ['id' => 'creature-name', 'label' => (string)translate_inline('Name'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creaturename'], 'nameless' => (string)translate_inline('Give it a name.')],
            'creatureweapon' => ['id' => 'creature-weapon', 'label' => (string)translate_inline('Weapon'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creatureweapon']],
            'creaturelevel' => ['id' => 'creature-level', 'label' => (string)translate_inline('Level'), 'kind' => 'choice', 'options' => $levels, 'outside' => (string)sprintf_translate('Choose a level from %s to %s.', 1, RESURRECTION_CREATURE_MAX_LEVEL),
                'help' => (string)translate_inline("A new level sets its numbers, but 18 sets none. The forest goes up to 17. In the graveyard the player's own level counts.")],
            'lives' => ['id' => 'creature-lives', 'label' => (string)translate_inline('Lives in'), 'kind' => 'choice', 'help' => (string)translate_inline('The forest, the graveyard, or both.'), 'outside' => (string)translate_inline('Choose from what stands here.'),
                'options' => [['forest', (string)translate_inline('The forest')], ['graveyard', (string)translate_inline('The graveyard')], ['both', (string)translate_inline('Both')], ['nowhere', (string)translate_inline('Nowhere')]]],
            'creaturelose' => ['id' => 'creature-lose', 'label' => (string)translate_inline('When it dies'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creaturelose'], 'help' => (string)translate_inline('The player reads it after a win.')],
            'creaturewin' => ['id' => 'creature-win', 'label' => (string)translate_inline('When it wins'), 'kind' => 'text', 'most' => RESURRECTION_CREATURE_TEXT['creaturewin'], 'help' => (string)translate_inline('The player reads it after a loss. Often empty.')],
        ];
        if (!resurrection_creature_fights_allowed()) return $boxes;
        $cards = [['usual', 'creature-fights-usual', (string)translate_inline('The usual way'), (string)translate_inline('With its weapon, and nothing more.')],
            ['steals', 'creature-fights-steals', (string)translate_inline('It steals gold'), (string)translate_inline("Once in a fight it may take a fifth of the player's gold, when that's more than 200. In the forest only.")]];
        if ($row !== null && resurrection_creature_fights($row['creatureaiscript']) === 'own') {
            $cards[] = ['own', 'creature-fights-own', (string)translate_inline('A script of its own'), (string)translate_inline("This game doesn't know it, and no fight with the creature can begin. It's kept until you choose another way.")];
        }
        return $boxes + ['fights' => ['id' => 'creature-fights', 'label' => (string)translate_inline('How it fights'), 'kind' => 'kinds', 'cards' => $cards, 'outside' => (string)translate_inline('Choose from what stands here.'), 'may' => true]];
    }

    protected function stored(array $row): array {
        $lives = array_search([(int)$row['forest'] === 1 ? 1 : 0, (int)$row['graveyard'] === 1 ? 1 : 0], RESURRECTION_CREATURE_PLACES, true);
        $stored = ['creaturename' => (string)$row['creaturename'], 'creatureweapon' => (string)$row['creatureweapon'], 'creaturelevel' => (string)$row['creaturelevel'], 'lives' => (string)$lives,
            'creaturelose' => (string)$row['creaturelose'], 'creaturewin' => (string)$row['creaturewin']];
        return resurrection_creature_fights_allowed() ? $stored + ['fights' => resurrection_creature_fights($row['creatureaiscript'])] : $stored;
    }

    /** The graveyard knows the usual way of fighting only (lib/graveyard_combat.php): until maintenance task 80 a dead player's search that met any other ended in a refusal. */
    protected function together(array $typed, ?array $row): array {
        $fights = $typed['fights'] ?? ($row === null ? 'usual' : resurrection_creature_fights($row['creatureaiscript']));
        if ($fights === 'usual' || RESURRECTION_CREATURE_PLACES[$typed['lives']][1] === 0) return [];
        if (!isset($typed['fights'])) return ['lives' => (string)translate_inline('A creature that fights the way this one does can\'t live in the graveyard. Choose "The forest" or "Nowhere".')];
        return ['lives' => (string)translate_inline('A creature that fights this way can\'t live in the graveyard. Choose "The forest" or "Nowhere", or the usual way under "How it fights".'),
            'fights' => (string)translate_inline('In the graveyard a creature can only fight the usual way. Choose that, or "The forest" or "Nowhere" under "Lives in".')];
    }

    protected function write(?array $row, array $typed, array $changed): string {
        global $session;
        $values = [];
        foreach (array_keys(RESURRECTION_CREATURE_TEXT) as $column) if (in_array($column, $changed, true)) $values[$column] = $typed[$column];
        // The five numbers go with the level: a creature whose level stays keeps the ones it has (until maintenance task 80 every save set them).
        if (in_array('creaturelevel', $changed, true)) $values += ['creaturelevel' => (int)$typed['creaturelevel']] + resurrection_creature_level_numbers((int)$typed['creaturelevel']);
        if (in_array('lives', $changed, true)) {
            foreach (['forest', 'graveyard'] as $place => $column) {
                $lives = RESURRECTION_CREATURE_PLACES[$typed['lives']][$place];
                if ($row === null || ((int)$row[$column] === 1) !== ($lives === 1)) $values[$column] = $lives;
            }
        }
        if (in_array('fights', $changed, true) && ($row !== null || $typed['fights'] !== 'usual')) $values['creatureaiscript'] = $typed['fights'] === 'steals' ? RESURRECTION_CREATURE_STEALS : '';
        if ($row === null) $values['createdby'] = $session['user']['login'];
        resurrection_creature_write($row, $values);
        return (string)sprintf_translate($row === null ? 'Added: %s.' : 'Saved: %s.', resurrection_editor_name($typed['creaturename']));
    }

    protected function landed(array $typed): string {
        return resurrection_creature_address(['level' => (int)$typed['creaturelevel'], 'q' => '', 'page' => 1]);
    }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['creatureid'];
        $list = $this->list ?? ['level' => $row === null ? 1 : (int)$row['creaturelevel'], 'q' => '', 'page' => 1];
        $copy = $this->copy === 0 ? [] : ['from' => $this->copy];
        $page = ['out' => [(string)translate_inline('Creatures'), resurrection_creature_address($list)],
            'address' => resurrection_creature_address($list, $row === null ? ['op' => 'add'] + $copy : ['op' => 'edit', 'creatureid' => $id]), 'save' => resurrection_creature_address($list, ['op' => 'save'] + $copy)];
        if ($row === null) {
            $this->form($page + ['title' => 'A New Creature', 'note' => $this->uncopied()], null, $values, $answer);
        }
        $fights = resurrection_creature_fights($row['creatureaiscript']);
        // Staff who can't set it are told of a creature that fights in another way, where the others have the choice.
        $under = resurrection_creature_fights_allowed() || $fights === 'usual' ? '' : resurrection_staff_note((string)($fights === 'steals'
            ? translate_inline("It steals gold: once in a fight it may take a fifth of the player's gold, when that's more than 200. In the forest only.") : translate_inline("It has a fight script of its own, which this game doesn't know. No fight with it can begin.")));
        $this->form($page + ['name' => resurrection_editor_name($row['creaturename']), 'who' => resurrection_staff_who(resurrection_editor_portrait($row, resurrection_creature_fight($row), true), (string)sprintf_translate('Level %s', (int)$row['creaturelevel']), resurrection_creature_numbers($row)),
            'under' => $under, 'foot' => resurrection_creature_modules($id)], $row, $values, $answer);
    }

    /** What a copy doesn't have of the other: a way of fighting this staff member can't set, or one nobody can. */
    private function uncopied(): string {
        $row = $this->copy === 0 ? null : resurrection_content_row('creatures', 'creatureid', $this->copy);
        $fights = $row === null ? 'usual' : resurrection_creature_fights($row['creatureaiscript']);
        if ($fights === 'usual' || ($fights === 'steals' && resurrection_creature_fights_allowed())) return '';
        return resurrection_staff_note((string)sprintf_translate($fights === 'steals' ? "%s steals gold. That isn't copied: how a creature fights is for other staff to set. The copy fights the usual way."
            : "%s fights by a script of its own, which this game doesn't know. That isn't copied: the copy fights the usual way.", resurrection_editor_name($row['creaturename'])));
    }
}

/**
 * A creature's numbers as they are stored, and whether they are its level's. The seeds have a gold piece more or less than lib/creatures.php gives
 * at levels 5 and 6, so what is not its level's is what the line names.
 * @param array<string, mixed> $row
 */
function resurrection_creature_numbers(array $row): string {
    $columns = ['creaturehealth', 'creatureattack', 'creaturedefense', 'creatureexp', 'creaturegold'];
    $has = array_map(static fn (string $column): int => (int)$row[$column], array_combine($columns, $columns));
    $level = (int)$row['creaturelevel'];
    $its = resurrection_creature_level_numbers($level);
    // A new creature of level 18 has none: neither the forest nor the graveyard reads them.
    if ($its === [] && array_filter($columns, static fn (string $column): bool => $row[$column] !== null) === []) return (string)sprintf_translate('It has no numbers. Level %s sets none.', $level);
    $said = sprintf_translate($has['creaturehealth'] === 1 ? '%s hit point, %s attack, %s defense, %s experience, %s gold.' : '%s hit points, %s attack, %s defense, %s experience, %s gold.', ...array_map('number_format', array_values($has)));
    if ($its === []) return $said . ' ' . sprintf_translate('Its own numbers. Level %s sets none.', $level);
    $other = array_filter($columns, static fn (string $column): bool => $its[$column] !== $has[$column]);
    $n = array_map('number_format', $its);
    return $said . ' ' . match (true) {
        $other === [] => translate_inline('Set by its level.'),
        array_intersect($other, array_slice($columns, 0, 3)) !== [] => sprintf_translate('Its own numbers. Level %s has %s, %s and %s.', $level, $n['creaturehealth'], $n['creatureattack'], $n['creaturedefense']),
        count($other) === 2 => sprintf_translate('Its own numbers. Level %s has %s experience and %s gold.', $level, $n['creatureexp'], $n['creaturegold']),
        in_array('creatureexp', $other, true) => sprintf_translate('Its own numbers. Level %s has %s experience.', $level, $n['creatureexp']),
        default => sprintf_translate('Its own numbers. Level %s has %s gold.', $level, $n['creaturegold']),
    };
}

/** The modules with something to set for a creature (prefs-creatures), by name, each a row that leads to its page; one that is off says so. */
function resurrection_creature_modules(int $id): string {
    $rows = [];
    foreach (db_query('SELECT formalname,modulename,active FROM ' . db_prefix('modules') . ' WHERE infokeys LIKE ? ORDER BY formalname,modulename', true, ['%|prefs-creatures|%']) as $module) {
        $name = trim((string)full_sanitize((string)$module['formalname']));
        $rows[] = resurrection_staff_row(['name' => $name === '' ? (string)$module['modulename'] : $name, 'in' => true, 'href' => 'creatures.php?op=edit&subop=module&creatureid=' . $id . '&module=' . rawurlencode((string)$module['modulename'])]
            + ((int)$module['active'] === 1 ? [] : ['line' => (string)translate_inline('Turned off')]));
    }
    return $rows === [] ? '' : resurrection_staff_heading((string)translate_inline("The Modules' Settings")) . resurrection_staff_rows($rows);
}

/** The way out of a module's page for a creature: the creature. */
function resurrection_creature_module_way(int $id): void {
    $row = resurrection_content_row('creatures', 'creatureid', $id);
    if ($row !== null) resurrection_staff_way_out('creatures.php?op=edit&creatureid=' . $id, resurrection_editor_name($row['creaturename']));
}
