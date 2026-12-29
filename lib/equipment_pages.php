<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Weapons and Armor (weaponeditor.php, armoreditor.php), maintenance task 80 (docs/UI-DESIGN-SPEC.md, "Weapons and Armor" and "One weapon"): the
 * list, a set at a time, one weapon's or piece of armor's page and a new one's, and what a save writes. A set is what a shop sells: the one for
 * the most dragon kills a player has reached, and no other (resurrection_equipment_tier()). The two editors differ in their words and columns
 * alone. Until then a thing's set could not be changed, and every save set its price over a host's own.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/equipment_authority.php';

/** The price of a weapon by its damage, and of a piece of armor by its defense (1.1.2). */
const RESURRECTION_EQUIPMENT_PRICES = [1 => 48, 225, 585, 990, 1575, 2250, 2790, 3420, 4230, 5040, 5850, 6840, 8010, 9000, 10350];
/** The last set up to which the choice has every one, those with nothing in them too; past it, only the ones that have something. */
const RESURRECTION_EQUIPMENT_SETS = 200;

/**
 * What differs between the two: the shop's table and columns (resurrection_equipment_shop()), the editor's address, and its words.
 * @return array{shop: array<string, string>, script: string, title: string, new: string, stat: string, line: string, way: string, page: string, delete: string, gone: string}
 */
function resurrection_equipment_editor(string $kind): array {
    return $kind === 'weapon' ? ['shop' => resurrection_equipment_shop('weapon'), 'script' => 'weaponeditor.php', 'title' => 'Weapons', 'new' => 'A New Weapon', 'stat' => 'Damage', 'line' => '%s damage, %s gold',
            'way' => 'Back to Weapons', 'page' => 'the weapon editor', 'delete' => 'Delete the weapon', 'gone' => 'It is deleted for good: the shop no longer sells it. Players who own it keep it.']
        : ['shop' => resurrection_equipment_shop('armor'), 'script' => 'armoreditor.php', 'title' => 'Armor', 'new' => 'A New Piece of Armor', 'stat' => 'Defense', 'line' => '%s defense, %s gold',
            'way' => 'Back to Armor', 'page' => 'the armor editor', 'delete' => 'Delete the piece of armor', 'gone' => 'It is deleted for good: the shop no longer sells it. Players who own it keep it.'];
}

/**
 * How many things each set has, those that have something.
 * @param array<string, string> $shop
 * @return array<int, int> dragon kills => how many
 */
function resurrection_equipment_sets(array $shop): array {
    $rows = $shop['kind'] === 'weapon' ? db_query("SELECT level,COUNT(*) AS n FROM " . db_prefix("weapons") . " GROUP BY level ORDER BY level", true) : db_query("SELECT level,COUNT(*) AS n FROM " . db_prefix("armor") . " GROUP BY level ORDER BY level", true);
    return array_map('intval', array_column($rows, 'n', 'level'));
}

/**
 * A set's things, by their number.
 * @param array<string, string> $shop
 * @return list<array<string, mixed>>
 */
function resurrection_equipment_set(array $shop, int $set): array {
    return $shop['kind'] === 'weapon' ? db_query("SELECT * FROM " . db_prefix("weapons") . " WHERE level=? ORDER BY damage,weaponid", true, [$set])
        : db_query("SELECT * FROM " . db_prefix("armor") . " WHERE level=? ORDER BY defense,armorid", true, [$set]);
}

/** Dragon kills in words: "No dragon kills", "1 dragon kill", "13 dragon kills". */
function resurrection_equipment_kills(int $kills): string {
    return (string)($kills === 0 ? translate_inline('No dragon kills') : ($kills === 1 ? translate_inline('1 dragon kill') : sprintf_translate('%s dragon kills', number_format($kills))));
}

/**
 * The players who are sold a set, to begin a sentence or to stand in one: from its own dragon kills up to the next set that has something.
 * @param array<int, int> $sets
 */
function resurrection_equipment_players(array $sets, int $set, bool $begins): string {
    $above = array_filter(array_keys($sets), static fn (int $other): bool => $other > $set);
    $last = $above === [] ? null : min($above) - 1;
    $players = (string)match (true) {
        $last === null && $set <= 0 => translate_inline('all players'),
        $last === null && $set === 1 => translate_inline('players with 1 dragon kill or more'),
        $last === null => sprintf_translate('players with %s dragon kills or more', number_format($set)),
        $last === $set && $set === 0 => translate_inline('players with no dragon kills'),
        $last === $set && $set === 1 => translate_inline('players with 1 dragon kill'),
        $last === $set => sprintf_translate('players with %s dragon kills', number_format($set)),
        default => sprintf_translate('players with %s to %s dragon kills', number_format($set), number_format($last)),
    };
    return $begins ? resurrection_staff_begins($players) : $players;
}

/**
 * The set below one, which its players are sold while it has nothing; null for none.
 * @param array<int, int> $sets
 */
function resurrection_equipment_below(array $sets, int $set): ?int {
    $below = array_filter(array_keys($sets), static fn (int $other): bool => $other >= 0 && $other < $set);
    return $below === [] ? null : max($below);
}

/** An address of the editor for a set. */
function resurrection_equipment_address(string $script, int $set, string $op = '', int $id = 0): string {
    return $script . '?' . ($op === '' ? '' : 'op=' . $op . '&') . ($id === 0 ? '' : 'id=' . $id . '&') . 'level=' . $set;
}

/**
 * The way back to a set's list.
 * @return array{0: string, 1: string}
 */
function resurrection_equipment_way(string $kind, int $set): array {
    $editor = resurrection_equipment_editor($kind);
    return [$editor['way'], resurrection_equipment_address($editor['script'], $set)];
}

/**
 * The set that a form names: any number of dragon kills there can be.
 * @param array<string, mixed> $from
 * @throws InvalidArgumentException
 */
function resurrection_equipment_set_asked(array $from): int {
    $set = \Resurrection\Http\Input::integer($from, 'level', 0, 0);
    if ($set > RESURRECTION_CONTENT_MAX_LEVEL) throw new InvalidArgumentException('Set out of range.');
    return $set;
}

/**
 * The editor's page for an address of its own, checked by its caller: a set's list, the question before a delete, a thing's page and a save. It ends
 * the page.
 */
function resurrection_equipment_page(string $kind, string $op, int $set, int $id): never {
    $editor = resurrection_equipment_editor($kind);
    if ($op === 'del') resurrection_equipment_delete($editor, $set);
    $pages = new ResurrectionEquipmentEditor($editor, $set);
    if ($op === 'save') $pages->save();
    if ($op === 'edit') $pages->open($id);
    if ($op === 'add') $pages->add();
    resurrection_equipment_list($editor, $set);
}

/**
 * A set's list: the choice of one, and a row for each thing in it. A set without any says who is sold what until it has something.
 * @param array{shop: array<string, string>, script: string, title: string, new: string, stat: string, line: string, way: string, page: string, delete: string, gone: string} $editor
 */
function resurrection_equipment_list(array $editor, int $set): never {
    ['shop' => $shop, 'script' => $script] = $editor;
    $sets = resurrection_equipment_sets($shop);
    page_header($editor['title']);
    resurrection_staff_title_act(resurrection_equipment_address($script, $set, 'add'), (string)translate_inline('Add One'));
    $next = max([-1, ...array_keys($sets)]) + 1;
    $offered = $next <= RESURRECTION_EQUIPMENT_SETS ? range(0, $next) : [0, ...array_filter(array_keys($sets), static fn (int $of): bool => $of > 0), $next];
    if (!in_array($set, $offered, true)) $offered[] = $set;
    sort($offered);
    $options = array_map(static fn (int $of): array => [(string)$of, (string)sprintf_translate('%s (%s)', resurrection_equipment_kills($of), isset($sets[$of]) ? number_format($sets[$of]) : translate_inline('none'))], $offered);
    rawoutput(resurrection_staff_find($script, ['post' => true, 'choice' => ['name' => 'level', 'label' => (string)translate_inline('For players with'), 'options' => $options, 'chosen' => (string)$set], 'button' => (string)translate_inline('Show')]));
    if (!isset($sets[$set])) {
        $below = resurrection_equipment_below($sets, $set);
        $players = resurrection_equipment_players($sets, $set, true);
        rawoutput(resurrection_staff_note((string)($below === null ? sprintf_translate('There is nothing here yet. %s are sold nothing until there is.', $players)
            : sprintf_translate('There is nothing here yet. %s are sold what those with %s are, until there is.', $players, lcfirst(resurrection_equipment_kills($below))))));
    }
    rawoutput(resurrection_staff_rows(array_map(static function (array $row) use ($editor, $shop, $script, $set): string {
        $id = (int)$row[$shop['id']];
        $name = resurrection_editor_name($row[$shop['name']]);
        $edit = resurrection_equipment_address($script, $set, 'edit', $id);
        return resurrection_staff_row(['name' => $name, 'href' => $edit, 'in' => true, 'line' => (string)sprintf_translate($editor['line'], number_format((int)$row[$shop['stat']]), number_format((int)$row['value'])), 'act' => [(string)translate_inline('Edit'), $edit],
            'more' => [resurrection_staff_press((string)translate_inline('Delete'), resurrection_equipment_address($script, $set, 'del', $id), resurrection_action_fields($shop['kind'] . '-del-' . $id, resurrection_content_context('del', $row)), $name, '', true)]]);
    }, resurrection_equipment_set($shop, $set))));
    page_footer();
    exit;
}

/**
 * Delete: the question, then the list as it was.
 * @param array{shop: array<string, string>, script: string, title: string, new: string, stat: string, line: string, way: string, page: string, delete: string, gone: string} $editor
 */
function resurrection_equipment_delete(array $editor, int $set): never {
    ['shop' => $shop, 'script' => $script] = $editor;
    $list = resurrection_equipment_address($script, $set);
    $name = '';
    resurrection_content_delete($shop['table'], $shop['id'], 'id', $shop['kind'], $editor['page'], static function (array $row, array $intent) use ($editor, $shop, $script, $set, $list, &$name): void {
        $name = resurrection_editor_name($row[$shop['name']]);
        $its = (int)$row['level'];
        $sets = resurrection_equipment_sets($shop);
        $last = [];
        if (($sets[$its] ?? 0) === 1) {
            $below = resurrection_equipment_below($sets, $its);
            $players = resurrection_equipment_players($sets, $its, false);
            $last = [(string)($below === null ? sprintf_translate('It is the only one %s are sold. Without it they are sold nothing.', $players)
                : sprintf_translate('It is the only one %s are sold. Without it they are sold what those with %s are.', $players, lcfirst(resurrection_equipment_kills($below))))];
        }
        if (!array_key_exists('confirmed', $_POST)) { page_header($editor['title']); resurrection_staff_way_out($list, (string)translate_inline($editor['title'])); }
        resurrection_staff_question(resurrection_equipment_address($script, $set, 'del', (int)$row[$shop['id']]), $editor['title'], (string)sprintf_translate('Delete %s?', $name),
            (string)sprintf_translate('%s. For players with %s.', sprintf_translate($editor['line'], number_format((int)$row[$shop['stat']]), number_format((int)$row['value'])), lcfirst(resurrection_equipment_kills($its))),
            [(string)translate_inline($editor['gone']), ...$last, (string)translate_inline('To sell it again, add it anew.')], (string)translate_inline($editor['delete']), $list, $intent);
    }, [$editor['way'], $list]);
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', $name), $list);
}

/** One weapon's or piece of armor's page, a new one's, and what a save writes. */
final class ResurrectionEquipmentEditor extends ResurrectionEditor {
    /** @var array<string, string> the shop's table and columns */
    private readonly array $shop;

    /**
     * @param array{shop: array<string, string>, script: string, title: string, new: string, stat: string, line: string, way: string, page: string, delete: string, gone: string} $editor
     * @param int $set the set the address names, whose list the page was opened from
     */
    public function __construct(private readonly array $editor, private readonly int $set) {
        $this->shop = $editor['shop'];
        parent::__construct($this->shop['table'], $this->shop['id'], $this->shop['kind'], $editor['page'], [$editor['way'], resurrection_equipment_address($editor['script'], $set)], $this->shop['id']);
    }

    /** A new thing's page, at the lowest number its set doesn't have. */
    public function add(): never {
        $has = array_map('intval', array_column(resurrection_equipment_set($this->shop, $this->set), $this->shop['stat']));
        $free = array_values(array_diff(array_keys(RESURRECTION_EQUIPMENT_PRICES), $has));
        $this->draw(null, [$this->shop['name'] => '', $this->shop['stat'] => (string)($free[0] ?? 1), 'level' => (string)$this->set]);
    }

    protected function boxes(?array $row): array {
        ['name' => $name, 'stat' => $stat, 'kind' => $kind] = $this->shop;
        $prices = RESURRECTION_EQUIPMENT_PRICES;
        // The number it has stands with the price it has, a host's own too: both stay until another number is chosen.
        if ($row !== null) $prices = [(int)$row[$stat] => (int)$row['value']] + $prices;
        ksort($prices);
        $numbers = [];
        foreach ($prices as $number => $price) $numbers[] = [(string)$number, (string)sprintf_translate('%s, %s gold', number_format($number), number_format($price))];
        $sets = resurrection_equipment_sets($this->shop);
        $offered = array_unique([...array_filter(array_keys($sets), static fn (int $of): bool => $of >= 0), max([-1, ...array_keys($sets)]) + 1, $this->set, ...($row === null ? [] : [(int)$row['level']]), ...$this->sentset()]);
        sort($offered);
        return [
            $name => ['id' => $kind . '-name', 'label' => (string)translate_inline('Name'), 'kind' => 'text', 'most' => RESURRECTION_EQUIPMENT_NAME_LENGTH, 'nameless' => (string)translate_inline('Give it a name.')],
            $stat => ['id' => $kind . '-' . $stat, 'label' => (string)translate_inline($this->editor['stat']), 'kind' => 'choice', 'options' => $numbers, 'help' => (string)translate_inline('From 1 to 15. The price follows it.'),
                'outside' => (string)sprintf_translate('Choose a number from %s to %s.', 1, count(RESURRECTION_EQUIPMENT_PRICES))],
            'level' => ['id' => $kind . '-level', 'label' => (string)translate_inline('For players with'), 'kind' => 'choice',
                'options' => array_map(static fn (int $of): array => [(string)$of, isset($sets[$of]) ? resurrection_equipment_kills($of) : (string)sprintf_translate('%s (%s)', resurrection_equipment_kills($of), translate_inline('none'))], $offered),
                'help' => (string)translate_inline('The shop sells a player one set, the one for the most dragon kills they have reached. So the first of a new set is all that players with that many are sold.'),
                'outside' => (string)translate_inline('Choose from what stands here.')],
        ];
    }

    /**
     * The set a save chose, which its form offered: another staff member may have emptied it since.
     * @return list<int>
     */
    private function sentset(): array {
        try { return isset($_POST['level']) ? [resurrection_equipment_set_asked($_POST)] : []; }
        catch (InvalidArgumentException) { return []; }
    }

    protected function stored(array $row): array {
        return [$this->shop['name'] => (string)$row[$this->shop['name']], $this->shop['stat'] => (string)$row[$this->shop['stat']], 'level' => (string)$row['level']];
    }

    protected function write(?array $row, array $typed, array $changed): string {
        ['name' => $name, 'stat' => $stat] = $this->shop;
        $values = [];
        if (in_array($name, $changed, true)) $values[$name] = $typed[$name];
        // The price goes with the number: a host's own stays while the number does (until maintenance task 80 every save set it).
        if (in_array($stat, $changed, true)) $values += [$stat => (int)$typed[$stat], 'value' => RESURRECTION_EQUIPMENT_PRICES[(int)$typed[$stat]]];
        $set = (int)$typed['level'];
        $first = false;
        if (in_array('level', $changed, true)) {
            $values['level'] = $set;
            $first = !isset(resurrection_equipment_sets($this->shop)[$set]);
        }
        resurrection_equipment_write($this->shop, $row, $values);
        $said = (string)sprintf_translate($row === null ? 'Added: %s.' : 'Saved: %s.', resurrection_editor_name($typed[$name]));
        return $first ? $said . ' ' . sprintf_translate("It's the only one %s are sold.", resurrection_equipment_players(resurrection_equipment_sets($this->shop), $set, false)) : $said;
    }

    protected function landed(array $typed): string {
        return resurrection_equipment_address($this->editor['script'], (int)$typed['level']);
    }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $script = $this->editor['script'];
        $page = ['out' => [(string)translate_inline($this->editor['title']), resurrection_equipment_address($script, $this->set)], 'save' => resurrection_equipment_address($script, $this->set, 'save'),
            'address' => $row === null ? resurrection_equipment_address($script, $this->set, 'add') : resurrection_equipment_address($script, $this->set, 'edit', (int)$row[$this->shop['id']])];
        $this->form($page + ($row === null ? ['title' => $this->editor['new']] : ['name' => resurrection_editor_name($row[$this->shop['name']])]), $row, $values, $answer);
    }
}
