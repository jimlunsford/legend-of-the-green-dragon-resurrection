<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Drinks (runmodule.php?module=drinks&act=editor), maintenance task 81 (docs/UI-DESIGN-SPEC.md, "Drinks" and "One drink"): the list, one drink's
 * page and a new one's, and what a save writes. Whoever may open them is modules/drinks/misc_functions.php's to say: staff with the accounts' flag, or
 * a player with the module's own preference, whose pages are in the player's frame. What a drink does is drinks_purchase()'s (modules/drinks/security.php).
 */

require_once __DIR__ . '/mount_pages.php';
require_once __DIR__ . '/../src/Http/DrinkInput.php';

/** The list's address, and what every other of the editor's begins with. */
const RESURRECTION_DRINK_LIST = 'runmodule.php?module=drinks&act=editor&admin=true';
/** The way back to the list. */
const RESURRECTION_DRINK_WAY = ['Back to Drinks', RESURRECTION_DRINK_LIST];
/** What the buff's modifiers do (resurrection_editor_does()). */
const RESURRECTION_DRINK_DOES = ['buffatkmod' => ['hits %s times as hard', 1.0], 'buffdefmod' => ['defends %s times as well', 1.0], 'buffdmgmod' => ['does %s times the damage', 1.0], 'buffdmgshield' => ['turns back %s of the damage taken', 0.0]];

/** An address of the editor, as the module's pages have had them. */
function resurrection_drink_address(string $op, int $id = 0): string {
    return "runmodule.php?module=drinks&act=editor&op=$op" . ($id === 0 ? '' : "&drinkid=$id") . '&admin=true';
}

/** "10 gold a level, 33 of 100 drunk". */
function resurrection_drink_said(int $gold, int $drunk): string {
    return (string)sprintf_translate('%s, %s of 100 drunk', $gold === 0 ? translate_inline('Free') : sprintf_translate('%s gold a level', number_format($gold)), $drunk);
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/** Drinks: a row for each, in the order they were made. */
function resurrection_drink_list(): never {
    page_header('Drinks');
    resurrection_editor_frame();
    resurrection_staff_title_act(resurrection_drink_address('add'), (string)translate_inline('Add One'));
    $rows = [];
    foreach (db_query('SELECT * FROM ' . db_prefix('drinks') . ' ORDER BY drinkid', true) as $row) {
        $id = (int)$row['drinkid'];
        $on = (int)$row['active'] !== 0;
        $name = resurrection_editor_name($row['name']);
        $press = static fn (string $label, string $op, bool $danger = false): string => resurrection_staff_press($label, resurrection_drink_address($op, $id), resurrection_action_fields("drink-$op-$id", resurrection_object_action_context($op, $row)), $name, '', $danger);
        $edit = resurrection_drink_address('edit', $id);
        $rows[] = resurrection_staff_row(['name' => $name, 'href' => $edit, 'in' => true, 'line' => resurrection_drink_said((int)$row['costperlevel'], (int)$row['drunkeness']) . '.' . ((int)$row['harddrink'] === 0 ? '' : ' ' . translate_inline('Hard drink.')),
            'state' => [(string)($on ? translate_inline('On tap') : translate_inline('Off')), $on], 'act' => [(string)translate_inline('Edit'), $edit],
            'more' => [$on ? $press((string)translate_inline('Stop Serving It'), 'deactivate') : $press((string)translate_inline('Serve It'), 'activate'), $press((string)translate_inline('Delete'), 'del', true)]]);
    }
    rawoutput($rows === [] ? resurrection_staff_note((string)translate_inline('There are no drinks.')) : resurrection_staff_rows($rows));
    page_footer();
    exit;
}

/** "Serve It" and "Stop Serving It". */
function resurrection_drink_turn(int $id, bool $on): never {
    $row = resurrection_object_set_active('drinks', 'drinkid', 'drink', 'active', $id, $on ? 1 : 0, RESURRECTION_DRINK_WAY);
    resurrection_editor_done((string)sprintf_translate($on ? '%s is on tap now.' : "%s isn't on tap any more.", resurrection_editor_name($row['name'])), RESURRECTION_DRINK_LIST);
}

/** Delete, of a drink that is on or off: the question, then the list. */
function resurrection_drink_removed(int $id): never {
    $row = resurrection_object_delete('drinks', 'drinkid', 'drink', $id, RESURRECTION_DRINK_WAY, static function (array $row, array $intent) use ($id): void {
        resurrection_object_asks(resurrection_drink_address('del', $id), 'Drinks', $row['name'], '', [(string)translate_inline("It is deleted for good, with its settings for modules: the inn no longer serves it.")],
            (string)translate_inline("Delete the drink"), RESURRECTION_DRINK_LIST, $intent);
    });
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', resurrection_editor_name($row['name'])), RESURRECTION_DRINK_LIST);
}

// ---------------------------------------------------------------------------------------------------------------------
// One drink.
// ---------------------------------------------------------------------------------------------------------------------

/** One drink's page, a new one's, and what a save writes. */
final class ResurrectionDrinkEditor extends ResurrectionEditor {
    /** @param string $opens the module whose line is asked for */
    public function __construct(private readonly string $opens = '') {
        parent::__construct('drinks', 'drinkid', 'drink', 'the drink editor', RESURRECTION_DRINK_WAY, 'drinkid', 'drinks');
    }

    /** A new drink's page: what the module's form began with, and how drunk it makes them the least it had. */
    public function add(): never {
        $values = array_map('strval', \Resurrection\Http\DrinkInput::parse([]));
        $this->draw(null, array_replace($values, ['drunkeness' => '1'], array_fill_keys(\Resurrection\Http\DrinkInput::MODIFIERS, '')));
    }

    protected function boxes(?array $row): array {
        global $session;
        $choose = (string)translate_inline('Choose from what stands here.');
        $box = static fn (string $name, string $label, string $help, string $kind = 'text'): array => ['id' => 'drink-' . $name, 'label' => $label, 'kind' => $kind, 'help' => $help] + (isset(\Resurrection\Http\DrinkInput::TEXTS[$name]) ? ['most' => \Resurrection\Http\DrinkInput::TEXTS[$name]] : []);
        $whole = static fn (string $name, string $label, string $help): array => $box($name, $label, $help) + ['problem' => resurrection_editor_whole(...\Resurrection\Http\DrinkInput::RANGES[$name])];
        $rule = static fn (string $name, string $label, string $help): array => $box($name, $label, $help, 'choice') + ['outside' => $choose, 'options' => [['0', (string)translate_inline('No')], ['1', (string)translate_inline('Yes')]]];
        $chances = static function (string $name, string $label, string $help) use ($box, $choose): array {
            $options = [['0', (string)translate_inline('None')]];
            foreach (range(1, \Resurrection\Http\DrinkInput::RANGES[$name][1]) as $n) $options[] = [(string)$n, (string)$n];
            return $box($name, $label, $help, 'choice') + ['outside' => $choose, 'options' => $options];
        };
        $modifier = static fn (string $name, string $label, string $help): array => $box($name, $label, $help) + ['problem' => static function (string $value) use ($row, $name, $session): string {
            $wrong = resurrection_editor_number($row === null ? '' : (string)$row[$name], $session['user'])($value);
            if ($wrong !== '' || str_contains($value, '<')) return $wrong;
            // The game takes any number; the column of a drink, six places on each side of the point.
            try { \Resurrection\Http\DrinkInput::value($name, $value); return ''; }
            catch (InvalidArgumentException) { return (string)translate_inline('Use a number under 1000000, with 6 places after the point at most.'); }
        }];
        $drunk = [];
        for ($n = \Resurrection\Http\DrinkInput::RANGES['drunkeness'][0]; $n <= \Resurrection\Http\DrinkInput::RANGES['drunkeness'][1]; $n++) $drunk[] = [(string)$n, (string)sprintf_translate('%s of 100', $n)];
        $hard = (int)get_module_setting('hardlimit', 'drinks');
        $same = (string)translate_inline('A number it is multiplied by: 1.2 is a fifth more, 0.5 is half. Empty or 0 changes nothing.');
        return [
            'name' => ['nameless' => (string)translate_inline('Give it a name.')] + $box('name', (string)translate_inline('Name'), (string)translate_inline('Up to 25 letters, color codes among them. It needs one.')),
            'costperlevel' => $whole('costperlevel', (string)translate_inline('Gold for each level'), (string)translate_inline('It costs this for each level the player has. 0 is free.')),
            'drunkeness' => ['outside' => $choose, 'options' => $drunk] + $box('drunkeness', (string)translate_inline('How drunk it makes you'), (string)sprintf_translate("It's added to how drunk the player is. Over %s they are served no more.", number_format((int)get_module_setting('maxdrunk', 'drinks'))), 'choice'),
            'harddrink' => $rule('harddrink', (string)translate_inline('Hard drink'), (string)($hard === 1 ? translate_inline('A player gets 1 hard drink a day.') : sprintf_translate('A player gets %s hard drinks a day.', number_format($hard)))),
            'remarks' => $box('remarks', (string)translate_inline('What the barman does'), (string)translate_inline('The player reads it with the drink. {lover} stands for their partner, {barkeep} for the barman. Empty says nothing.'), 'lines'),
            'hpchance' => $chances('hpchance', (string)translate_inline('Chances for hit points'), (string)translate_inline('A drink with chances does one of two things: this many times it changes hit points, and as many times as "Forest Fights" says, those.')),
            'alwayshp' => $rule('alwayshp', (string)translate_inline('Hit points every time'), (string)translate_inline('Yes: every one of these changes them, whatever the chances say.')),
            'hppercent' => $whole('hppercent', (string)translate_inline('Hit points in percent'), (string)translate_inline('Of the most the player can have, from -25 to 25. Below 0 takes them away. 0 goes by the two numbers below.')),
            'hpmin' => $whole('hpmin', (string)translate_inline('Fewest hit points'), (string)translate_inline('While the percent is 0: they get from this many, -20 to 20. Below 0 takes them away, but never the last.')),
            'hpmax' => $whole('hpmax', (string)translate_inline('Most hit points'), (string)translate_inline('To this many, -20 to 20.')),
            'turnchance' => $chances('turnchance', (string)translate_inline('Chances for forest fights'), (string)translate_inline('This many times it changes forest fights, and as many times as "Hit Points" says, those.')),
            'alwaysturn' => $rule('alwaysturn', (string)translate_inline('Forest fights every time'), (string)translate_inline('Yes: every one of these changes them, whatever the chances say.')),
            'turnmin' => $whole('turnmin', (string)translate_inline('Fewest forest fights'), (string)translate_inline('They get from this many, -5 to 5. Below 0 takes them away.')),
            'turnmax' => $whole('turnmax', (string)translate_inline('Most forest fights'), (string)translate_inline('To this many, -5 to 5.')),
            'buffname' => $box('buffname', (string)translate_inline("The buff's name"), (string)translate_inline('The player sees it, with the rounds that are left, while it lasts. Empty shows nothing.')),
            'buffrounds' => ['problem' => static fn (string $value): string => $value !== '0' && resurrection_editor_whole(...\Resurrection\Http\DrinkInput::RANGES['buffrounds'])($value) === '' && $value !== '-0' ? ''
                : (string)sprintf_translate('Use a whole number from 1 to %s, with no commas, or -1 for all day.', (string)\Resurrection\Http\DrinkInput::RANGES['buffrounds'][1])]
                + $box('buffrounds', (string)translate_inline('Rounds'), (string)sprintf_translate('How many rounds of fighting it lasts, from 1 to %s, or -1 for all day. The game needs a number here.', (string)\Resurrection\Http\DrinkInput::RANGES['buffrounds'][1])),
            'buffatkmod' => $modifier('buffatkmod', (string)translate_inline("The player's attack"), $same),
            'buffdefmod' => $modifier('buffdefmod', (string)translate_inline("The player's defense"), $same),
            'buffdmgmod' => $modifier('buffdmgmod', (string)translate_inline("The player's damage"), (string)translate_inline('A number the damage they do is multiplied by, which counts for more than the attack. Empty or 0 changes nothing.')),
            'buffdmgshield' => $modifier('buffdmgshield', (string)translate_inline('Damage turned back'), (string)translate_inline('The part of the damage they take that the foe takes too: 1 is as much, 2 twice as much. Empty or 0 is none.')),
            'buffroundmsg' => $box('buffroundmsg', (string)translate_inline('Each round'), (string)translate_inline('Said in each round in which one of its numbers counts. Empty says nothing.')),
            'buffwearoff' => $box('buffwearoff', (string)translate_inline('When it wears off'), (string)translate_inline('Empty says nothing.')),
            'buffeffectmsg' => $box('buffeffectmsg', (string)translate_inline('When damage is turned back'), (string)translate_inline("{damage} is how much. Empty says nothing, but a player can't train or attack other players then while a drink that turns damage back lasts.")),
            'buffeffectfailmsg' => $box('buffeffectfailmsg', (string)translate_inline('When none is turned back'), (string)translate_inline('Said at every blow that does not hurt the player, their own too. Empty says nothing.')),
            'buffeffectnodmgmsg' => $box('buffeffectnodmgmsg', (string)translate_inline('When there is nothing to do'), (string)translate_inline("Nothing a drink does ever says it. One that turns damage back needs something here all the same: without it the player can't train or attack other players while it lasts.")),
        ];
    }

    protected function stored(array $row): array {
        $stored = [];
        foreach ([...array_keys(\Resurrection\Http\DrinkInput::TEXTS), ...array_keys(\Resurrection\Http\DrinkInput::RANGES), ...\Resurrection\Http\DrinkInput::MODIFIERS] as $column) $stored[$column] = (string)$row[$column];
        return $stored;
    }

    /** The fewest is no more than the most, for each of the two. */
    protected function between(array $typed, ?array $row, array $wrong): array {
        $more = [];
        foreach ([['hpmin', 'hpmax', 'Fewest hit points', 'Most hit points'], ['turnmin', 'turnmax', 'Fewest forest fights', 'Most forest fights']] as [$low, $high, $fewest, $most]) {
            if (isset($wrong[$low]) || isset($wrong[$high]) || (int)$typed[$low] <= (int)$typed[$high]) continue;
            $more[$low] = (string)sprintf_translate('This can\'t be above "%s", which is %s.', translate_inline($most), (string)(int)$typed[$high]);
            $more[$high] = (string)sprintf_translate('This can\'t be below "%s", which is %s.', translate_inline($fewest), (string)(int)$typed[$low]);
        }
        return $more;
    }

    protected function write(?array $row, array $typed, array $changed): string {
        $values = [];
        foreach ($changed as $name) $values[$name] = \Resurrection\Http\DrinkInput::value($name, $typed[$name]);
        $this->added = drinks_editor_write($row, $row === null ? $values + ['active' => 0] : $values);
        $name = resurrection_editor_name($typed['name']);
        return (string)($row === null ? sprintf_translate("Added: %s. It isn't on tap yet.", $name) : sprintf_translate('Saved: %s.', $name));
    }

    protected function landed(array $typed): string { return RESURRECTION_DRINK_LIST; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['drinkid'];
        $says = ['buffroundmsg', 'buffwearoff', 'buffeffectmsg', 'buffeffectfailmsg', 'buffeffectnodmgmsg'];
        // A 0 is what a modifier that does nothing is stored as.
        $numbers = array_map(static fn (string $value): string => is_numeric($value) && (float)$value === 0.0 ? '' : $value, array_intersect_key($values, RESURRECTION_DRINK_DOES));
        $parts = [
            ['id' => 'drink-part-drink', 'name' => (string)translate_inline('The Drink'), 'said' => resurrection_drink_said((int)$values['costperlevel'], (int)$values['drunkeness']) . ((int)$values['harddrink'] === 0 ? '' : '. ' . translate_inline('Hard drink')),
                'in' => ['name', 'costperlevel', 'drunkeness', 'harddrink', 'remarks']],
            ['id' => 'drink-part-hitpoints', 'name' => (string)translate_inline('Hit Points'), 'said' => $this->points($values), 'in' => ['hpchance', 'alwayshp', 'hppercent', 'hpmin', 'hpmax']],
            ['id' => 'drink-part-fights', 'name' => (string)translate_inline('Forest Fights'), 'said' => $this->turns($values), 'in' => ['turnchance', 'alwaysturn', 'turnmin', 'turnmax']],
            ['id' => 'drink-part-fight', 'name' => (string)translate_inline('In a Fight'), 'said' => resurrection_editor_fight($values['buffname'], $values['buffrounds'], resurrection_editor_does($numbers, RESURRECTION_DRINK_DOES)),
                'in' => ['buffname', 'buffrounds', 'buffatkmod', 'buffdefmod', 'buffdmgmod', 'buffdmgshield']],
            ['id' => 'drink-part-says', 'name' => (string)translate_inline('What It Says'), 'said' => resurrection_editor_written(array_map(static fn (string $name): string => $values[$name], $says)),
                'in' => [[resurrection_staff_note((string)translate_inline('Words that stand for others: {badguy} is the foe and {creatureweapon} its weapon, {goodguy} is the player, {weapon} and {armor} are theirs.'))], ...$says]],
        ];
        $page = ['out' => [(string)translate_inline('Drinks'), RESURRECTION_DRINK_LIST], 'address' => $row === null ? resurrection_drink_address('add') : resurrection_drink_address('edit', $id), 'save' => resurrection_drink_address('save'),
            'button' => (string)translate_inline('Save the Drink'), 'parts' => $parts, 'open' => $this->opens];
        $this->form($page + ($row === null ? ['title' => 'A New Drink'] : ['name' => resurrection_editor_name($row['name'])]), $row, $values, $answer);
    }

    /**
     * How often a drink changes one of the two, as drinks_purchase() rolls it: "2 times in 3", "Every time", or '' for never.
     * @param array<string, string> $values
     */
    private function often(array $values, string $always, string $chance, string $other): string {
        $its = (int)$values[$chance];
        $all = $its + (int)$values[$other];
        if ($values[$always] === '1' || ($its > 0 && $its === $all)) return (string)translate_inline('Every time');
        return $its === 0 ? '' : (string)($its === 1 ? sprintf_translate('1 time in %s', $all) : sprintf_translate('%s times in %s', $its, $all));
    }

    /**
     * "2 times in 3, heals 10%".
     * @param array<string, string> $values
     */
    private function points(array $values): string {
        $often = $this->often($values, 'alwayshp', 'hpchance', 'turnchance');
        [$percent, $low, $high] = [(int)$values['hppercent'], (int)$values['hpmin'], (int)$values['hpmax']];
        if ($often === '' || ($percent === 0 && $low === 0 && $high === 0)) return (string)translate_inline('Never changes them');
        return $often . ', ' . match (true) {
            $percent !== 0 => sprintf_translate($percent > 0 ? 'heals %s%%' : 'hurts %s%%', abs($percent)),
            $low === $high => sprintf_translate($low > 0 ? 'heals %s' : 'hurts %s', abs($low)),
            $low >= 0 => sprintf_translate('heals %s to %s', $low, $high),
            $high <= 0 => sprintf_translate('hurts %s to %s', -$high, -$low),
            default => sprintf_translate('hurts up to %s or heals up to %s', -$low, $high),
        };
    }

    /**
     * "1 time in 3, 1 more".
     * @param array<string, string> $values
     */
    private function turns(array $values): string {
        $often = $this->often($values, 'alwaysturn', 'turnchance', 'hpchance');
        [$low, $high] = [(int)$values['turnmin'], (int)$values['turnmax']];
        if ($often === '' || ($low === 0 && $high === 0)) return (string)translate_inline('Never changes them');
        return $often . ', ' . match (true) {
            $low === $high => sprintf_translate($low > 0 ? '%s more' : '%s fewer', abs($low)),
            $low >= 0 => sprintf_translate('%s to %s more', $low, $high),
            $high <= 0 => sprintf_translate('%s to %s fewer', -$high, -$low),
            default => sprintf_translate('up to %s fewer or %s more', -$low, $high),
        };
    }
}
