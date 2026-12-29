<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Mounts (mounts.php), maintenance task 81 (docs/UI-DESIGN-SPEC.md, "Mounts" and "One mount"): the list by kind, one mount's page and a new one's,
 * and what a save writes. What a press does to a row is lib/mount_companion_editor.php's. Until then the list was a table with five actions in a
 * cell, and every save wrote every column over what was stored, and lost what the form has no box for of the mount's buff.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/mount_companion_editor.php';
require_once __DIR__ . '/typed_editor.php';

/** The way back to the list. */
const RESURRECTION_MOUNT_WAY = ['Back to Mounts', 'mounts.php'];
/** What the buff's numbers do, in the form's order (resurrection_editor_does()). */
const RESURRECTION_MOUNT_DOES = ['atkmod' => ['hits %s times as hard', 1.0], 'defmod' => ['defends %s times as well', 1.0], 'regen' => ['gets back %s hit points a round', 0.0, 'gets back 1 hit point a round', 'loses %s hit points a round'],
    'minioncount' => ['%s extra blows a round', 0.0, '1 extra blow a round'], 'lifetap' => ['gets back %s of the damage done', 0.0], 'damageshield' => ['turns back %s of the damage taken', 0.0],
    'badguydmgmod' => ['the foe does %s times the damage', 1.0], 'badguyatkmod' => ['the foe hits %s times as hard', 1.0], 'badguydefmod' => ['the foe defends %s times as well', 1.0]];

/**
 * A mount's stored buff, or null for one that can't be read: something else than a list of texts and numbers, or one that the game refuses for
 * something the form has no box for. What it refuses for a box's own value is shown in the box.
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function resurrection_mount_buff_stored(array $row): ?array {
    try { $buff = \Resurrection\Security\ScalarState::read($row['mountbuff']); }
    catch (Throwable) { return null; }
    if (!is_array($buff) || array_filter($buff, static fn (mixed $value): bool => !is_scalar($value)) !== []) return null;
    try { \Resurrection\Game\BuffState::mount(['rounds' => 1] + array_diff_key($buff, array_flip(RESURRECTION_MOUNT_BUFF)), []); }
    catch (DomainException) { return null; }
    return $buff;
}

/** What a mount does for its owner's forest fights a day, in words; '' for nothing. $day adds "a day" at the end. */
function resurrection_mount_fights(int $fights, bool $day): string {
    if ($fights === 0) return '';
    $many = number_format(abs($fights));
    if ($day) return (string)($fights === 1 ? translate_inline('1 more forest fight a day') : ($fights === -1 ? translate_inline('1 fewer forest fight a day') : sprintf_translate($fights > 0 ? '%s more forest fights a day' : '%s fewer forest fights a day', $many)));
    return (string)($fights === 1 ? translate_inline('1 more forest fight') : ($fights === -1 ? translate_inline('1 fewer forest fight') : sprintf_translate($fights > 0 ? '%s more forest fights' : '%s fewer forest fights', $many)));
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/** Mounts: a heading for each kind, and a row for each mount. */
function resurrection_mount_list(): never {
    $owners = [];
    foreach (db_query('SELECT hashorse,COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE hashorse>0 GROUP BY hashorse', true) as $row) $owners[(int)$row['hashorse']] = (int)$row['n'];
    page_header('Mounts');
    resurrection_staff_title_act('mounts.php?op=add', (string)translate_inline('Add One'));
    $places = resurrection_object_locations('stablelocs');
    $kinds = [];
    foreach (db_query('SELECT * FROM ' . db_prefix('mounts') . ' ORDER BY mountcategory, mountcostgems, mountcostgold', true) as $row) {
        $kind = (string)$row['mountcategory'];
        // The rows of a kind stand together, in the order the database has them.
        if ($kinds === [] || $kinds[count($kinds) - 1][0] !== $kind) $kinds[] = [$kind, []];
        $kinds[count($kinds) - 1][1][] = resurrection_mount_row($row, $owners[(int)$row['mountid']] ?? 0, $places);
    }
    resurrection_object_kinds($kinds, (string)translate_inline('There are no mounts.'), (string)translate_inline('To delete one, stop selling it first. Anyone who owns it then gets the whole price back.'));
    page_footer();
    exit;
}

/**
 * The list's kinds, each with its rows, and the quiet line under them; or that there is nothing.
 * @param list<array{0: string, 1: list<string>}> $kinds [the kind as it is stored, its rows]
 */
function resurrection_object_kinds(array $kinds, string $none, string $under): void {
    $out = '';
    foreach ($kinds as [$kind, $rows]) $out .= resurrection_staff_heading(resurrection_editor_named($kind) ? resurrection_editor_name($kind) : (string)translate_inline('No Kind')) . resurrection_staff_rows($rows);
    rawoutput($out === '' ? resurrection_staff_note($none) : $out . resurrection_staff_note($under));
}

/**
 * A mount's row: the way in; under "More" what else is done with it, its owners, and what modules say of it (mountfeatures). Each press is bound to the mount
 * as it is listed, "Delete" to how many own it too.
 * @param array<string, mixed> $row
 * @param array<int|string, mixed> $places
 */
function resurrection_mount_row(array $row, int $owners, array $places): string {
    global $session;
    $id = (int)$row['mountid'];
    $on = (int)$row['mountactive'] !== 0;
    $name = resurrection_editor_name($row['mountname']);
    $fights = resurrection_mount_fights((int)$row['mountforestfights'], true);
    $owned = (string)($owners === 0 ? translate_inline('No owner') : ($owners === 1 ? translate_inline('1 owner') : sprintf_translate('%s owners', number_format($owners))));
    $line = [resurrection_object_price((int)$row['mountcostgems'], (int)$row['mountcostgold']) . ($fights === '' ? '' : ', ' . $fights) . '. ' . $owned . '.'];
    $nowhere = resurrection_object_location_nowhere($places, (string)$row['mountlocation']);
    if ($nowhere !== '') $line[] = $nowhere . '.';
    $press = static fn (string $label, string $op, array $extra = [], bool $danger = false): string => resurrection_staff_press($label, "mounts.php?op=$op&id=$id", resurrection_action_fields("mount-$op-$id", resurrection_object_action_context($op, $row, $extra)), $name, '', $danger);
    $more = [$press((string)translate_inline('Give Me One'), 'give', resurrection_mount_give_state()),
        $on ? $press((string)translate_inline('Stop Selling'), 'deactivate') : $press((string)translate_inline('Sell It'), 'activate')];
    if (!$on) $more[] = $press((string)translate_inline('Delete'), 'del', ['owners' => $owners], true);
    // The owners by name, each linked to the account for staff who may open it. The address with all of them stays allowed.
    addnav('', 'mounts.php?op=xml&id=' . $id);
    if ($owners > 0) {
        $linked = ((int)$session['user']['superuser'] & SU_EDIT_USERS) === SU_EDIT_USERS;
        $named = [];
        foreach ($shown = resurrection_mount_owner_names($id) as $owner) {
            $who = resurrection_editor_name($owner['name']);
            $named[] = $linked ? resurrection_admin_link($who, 'user.php?op=edit&userid=' . (int)$owner['acctid']) : resurrection_admin_text($who);
        }
        $rest = $owners - count($shown);
        $more[] = "<div class='rz-smore-line rz-sowners'><p>" . resurrection_admin_text((string)($owners === 1 ? translate_inline('Its owner:') : translate_inline('Its owners:'))) . '</p><ul><li>' . implode('</li><li>', $named) . '</li></ul>'
            . ($rest > 0 ? '<p>' . resurrection_admin_text((string)sprintf_translate('and %s more', number_format($rest))) . '</p>' : '') . '</div>';
    }
    $features = ['FF' => $row['mountforestfights']];
    modulehook('mountfeatures', ['id' => $row['mountid'], 'features' => &$features]);
    $said = [];
    foreach (array_diff_key($features, ['FF' => 1]) as $feature => $value) $said[] = trim((string)full_sanitize((string)translate_inline((string)$feature))) . ': ' . trim((string)full_sanitize(is_scalar($value) ? (string)$value : ''));
    if ($said !== []) $more[] = "<p class='rz-smore-line'>" . resurrection_admin_text(implode(', ', $said) . '.') . '</p>';
    $edit = "mounts.php?op=edit&id=$id";
    return resurrection_staff_row(['name' => $name, 'href' => $edit, 'in' => true, 'line' => $line, 'state' => [(string)($on ? translate_inline('For sale') : translate_inline('Not for sale')), $on],
        'act' => [(string)translate_inline('Edit'), $edit], 'more' => $more]);
}

/** "Sell It" and "Stop Selling". */
function resurrection_mount_turn(int $id, bool $on): never {
    $row = resurrection_object_set_active('mounts', 'mountid', 'mount', 'mountactive', $id, $on ? 1 : 0, RESURRECTION_MOUNT_WAY);
    resurrection_editor_done((string)sprintf_translate($on ? '%s is for sale now.' : "%s isn't for sale any more.", resurrection_editor_name($row['mountname'])), 'mounts.php');
}

/** "Give Me One": what came, and what went. */
function resurrection_mount_given(int $id): never {
    [$row, $had] = resurrection_mount_give($id, RESURRECTION_MOUNT_WAY);
    $before = $had === 0 || $had === $id ? null : resurrection_content_row('mounts', 'mountid', $had);
    $name = resurrection_editor_name($row['mountname']);
    resurrection_editor_done((string)($before === null ? sprintf_translate('You have the %s now.', $name) : sprintf_translate('You have the %s now. Your %s is gone.', $name, resurrection_editor_name($before['mountname']))), 'mounts.php');
}

/** Delete: the question, which says what each owner gets back, then the list. */
function resurrection_mount_removed(int $id): never {
    $row = resurrection_mount_delete($id, RESURRECTION_MOUNT_WAY, static function (array $row, array $intent) use ($id): void {
        $owners = resurrection_mount_owners($id);
        $lines = [(string)translate_inline("It is deleted for good, with its settings for modules.")];
        $gems = (int)$row['mountcostgems'];
        $price = (string)sprintf_translate("%s and %s gold to the bank", $gems === 1 ? translate_inline("1 gem") : sprintf_translate("%s gems", number_format($gems)),
            number_format((int)$row['mountcostgold']));
        $lines[] = (string)($owners === 0 ? translate_inline("Nobody owns it.")
            : ($owners === 1 ? sprintf_translate("Its 1 owner loses it and gets its full price back: %s.", $price)
                : sprintf_translate("Each of its %s owners loses it and gets its full price back: %s.", number_format($owners), $price)));
        if ($owners > 0) $lines[] = (string)translate_inline("An owner keeps the mount's buff until it wears off or the next new day.");
        resurrection_object_asks('mounts.php?op=del&id=' . $id, 'Mounts', $row['mountname'], $row['mountcategory'], $lines, (string)translate_inline("Delete the mount"), 'mounts.php', $intent);
    });
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', resurrection_editor_name($row['mountname'])), 'mounts.php');
}

/**
 * The question before a delete, titled by the thing's name, with its kind under it.
 * @param list<string> $lines
 * @param array{0: string, 1: string} $intent
 */
function resurrection_object_asks(string $address, string $title, mixed $name, mixed $kind, array $lines, string $button, string $list, array $intent): void {
    if (!array_key_exists('confirmed', $_POST)) {
        page_header($title);
        resurrection_editor_frame();
        resurrection_editor_way_out($list, (string)translate_inline($title));
    }
    resurrection_staff_question($address, $title, (string)sprintf_translate('Delete %s?', resurrection_editor_name($name)), resurrection_editor_named((string)$kind) ? resurrection_editor_name($kind) : '', $lines, $button, $list, $intent);
}

// ---------------------------------------------------------------------------------------------------------------------
// One mount.
// ---------------------------------------------------------------------------------------------------------------------

/** One mount's page, a new one's, and what a save writes. */
final class ResurrectionMountEditor extends ResurrectionEditor {
    /** The buff's boxes, by their names in the form => their keys in the buff. */
    private const BUFF = 'buff_';

    /** @param string $opens the module whose line is asked for */
    public function __construct(private readonly string $opens = '') {
        parent::__construct('mounts', 'mountid', 'mount', 'the mount editor', RESURRECTION_MOUNT_WAY, '', 'mounts');
    }

    /** A new mount's page. Its buff lasts as long as the Pony's, since the stables need a number there. */
    public function add(): never {
        $values = ['mountname' => '', 'mountdesc' => '', 'mountcategory' => '', 'mountlocation' => 'all', 'mountdkcost' => '0', 'mountcostgems' => '0', 'mountcostgold' => '0', 'mountfeedcost' => '0', 'mountforestfights' => '0',
            'newday' => '', 'recharge' => '', 'partrecharge' => ''];
        foreach (RESURRECTION_MOUNT_BUFF as $key) $values[self::BUFF . $key] = $key === 'rounds' ? '20' : '';
        $this->draw(null, $values);
    }

    protected function boxes(?array $row): array {
        global $session;
        $most = RESURRECTION_CONTENT_MAX_LEVEL;
        $sold = resurrection_object_location_choice(resurrection_object_locations('stablelocs'), $row === null ? null : (string)$row['mountlocation']);
        $stored = $row === null ? [] : $this->buff($row);
        $text = static fn (string $id, string $label, string $help): array => ['id' => 'mount-' . $id, 'label' => $label, 'kind' => 'lines', 'help' => $help, 'problem' => resurrection_editor_bytes(65535)];
        $whole = static fn (string $id, string $label, string $help): array => ['id' => 'mount-' . $id, 'label' => $label, 'kind' => 'text', 'help' => $help, 'problem' => resurrection_editor_whole(0, $most)];
        $boxes = [
            'mountname' => ['id' => 'mount-mountname', 'label' => (string)translate_inline('Name'), 'kind' => 'text', 'most' => 50, 'nameless' => (string)translate_inline('Give it a name.'), 'help' => (string)translate_inline('Up to 50 letters, color codes among them. It needs one.')],
            'mountdesc' => $text('mountdesc', (string)translate_inline('What the stables say'), (string)translate_inline('Players read it before they buy one. Empty says nothing.')),
            'mountcategory' => ['id' => 'mount-mountcategory', 'label' => (string)translate_inline('Kind'), 'kind' => 'text', 'most' => 50, 'help' => (string)translate_inline('The stables list the mounts of a kind together, under this word. Empty puts it under none.')],
            'mountlocation' => ['id' => 'mount-mountlocation', 'label' => (string)translate_inline('Sold in'), 'kind' => 'choice', 'options' => $sold['options'], 'outside' => (string)translate_inline('Choose from what stands here.'),
                'help' => $sold['help'] !== '' ? $sold['help'] : (string)translate_inline('Where the stables have it for sale: in one place, or everywhere.')],
            'mountdkcost' => $whole('mountdkcost', (string)translate_inline('Dragon kills'), (string)translate_inline('It is sold to players with this many or more. 0 is everybody.')),
            'mountcostgems' => $whole('mountcostgems', (string)translate_inline('Gems'), (string)translate_inline('0 is none. If you delete the mount, every owner gets its price back, these gems and the gold below, as they are then.')),
            'mountcostgold' => $whole('mountcostgold', (string)translate_inline('Gold'), (string)translate_inline('0 is none. What an owner gets back of it goes to the bank.')),
            'mountfeedcost' => $whole('mountfeedcost', (string)translate_inline('Gold a level to feed'), (string)translate_inline("A day's feed costs this for each level its owner has. 0 is free. The stables sell feed only where Settings lets them.")),
            'mountforestfights' => ['id' => 'mount-mountforestfights', 'label' => (string)translate_inline('Forest fights'), 'kind' => 'text', 'problem' => resurrection_editor_whole(-$most - 1, $most),
                'help' => (string)translate_inline('How many more its owner has each day. Below 0 is fewer, -1 one fewer. 0 changes nothing.')],
            'newday' => $text('newday', (string)translate_inline('When the day begins'), (string)translate_inline("Its owner reads it with each new day. {weapon} and {armor} stand for theirs, {goodguy} for their name. Empty says nothing.")),
            'recharge' => $text('recharge', (string)translate_inline('When it was tired and rests'), (string)translate_inline('No page of the game itself says it: it is there for modules in which a mount rests.')),
            'partrecharge' => $text('partrecharge', (string)translate_inline("When it wasn't tired and rests"), (string)translate_inline('For the same modules.')),
        ];
        $buff = fn (string $key, string $label, string $help, callable $problem, string $kind = 'text'): array => ['id' => 'mount-mountbuff-' . $key, 'label' => $label, 'kind' => $kind, 'help' => $help, 'problem' => $problem];
        $number = static fn (string $key, bool $below = false, int $highest = RESURRECTION_CONTENT_MAX_LEVEL, bool $only = false): callable => resurrection_editor_number($stored[$key] ?? '', $session['user'], $below, $highest, $only);
        $says = resurrection_editor_bytes(\Resurrection\Game\BuffState::TEXT_LENGTH);
        $no = ($stored['invulnerable'] ?? '') === '0' ? '0' : '';
        $more = [
            'name' => $buff('name', (string)translate_inline("The buff's name"), (string)translate_inline('Its owner sees it, with the rounds that are left, while it lasts. Empty shows nothing.'), $says),
            'rounds' => $buff('rounds', (string)translate_inline('Rounds'), (string)sprintf_translate('How many rounds of fighting it lasts after each new day, from 1 to %s, or -1 for all day. The stables need a number here.', (string)\Resurrection\Game\BuffState::MAX_ROUNDS), static function (string $value): string {
                $wrong = resurrection_editor_whole(-1, \Resurrection\Game\BuffState::MAX_ROUNDS)($value) !== '' || $value === '0' || $value === '-0';
                return $wrong ? (string)sprintf_translate('Use a whole number from 1 to %s, with no commas, or -1 for all day.', (string)\Resurrection\Game\BuffState::MAX_ROUNDS) : '';
            }),
            'atkmod' => $buff('atkmod', (string)translate_inline("The player's attack"), (string)translate_inline('A number their attack is multiplied by: 1.2 is a fifth more, 0.5 is half. Empty changes nothing.'), $number('atkmod')),
            'defmod' => $buff('defmod', (string)translate_inline("The player's defense"), (string)translate_inline('A number their defense is multiplied by. Empty changes nothing.'), $number('defmod')),
            'invulnerable' => ['options' => [['1', (string)translate_inline('Yes')], [$no, (string)translate_inline('No')]], 'outside' => (string)translate_inline('Choose from what stands here.')]
                + $buff('invulnerable', (string)translate_inline("The player can't be hurt"), (string)translate_inline("Yes turns every blow of a foe's back on it."), static fn (string $value): string => '', 'choice'),
            'regen' => $buff('regen', (string)translate_inline('Hit points a round'), (string)translate_inline('How many the player gets back each round, up to the most they have. Below 0 they lose them. Empty is none.'), $number('regen', true)),
            'minioncount' => $buff('minioncount', (string)translate_inline('Extra blows a round'), (string)translate_inline('From 0 to 1000, each with the damage below. Empty is none.'), $number('minioncount', false, 1000, true)),
            'minbadguydamage' => $buff('minbadguydamage', (string)translate_inline('Least damage to the foe'), (string)translate_inline('What each extra blow does, from this number. Empty is 0.'), $number('minbadguydamage', true)),
            'maxbadguydamage' => $buff('maxbadguydamage', (string)translate_inline('Most damage to the foe'), (string)translate_inline('To this one. Empty or 0, and the extra blows hit the player instead.'), $number('maxbadguydamage', true)),
            'mingoodguydamage' => $buff('mingoodguydamage', (string)translate_inline('Least damage to the player'), (string)translate_inline('What each extra blow does to them then, from this number. Below 0 heals. Empty is 0.'), $number('mingoodguydamage', true)),
            'maxgoodguydamage' => $buff('maxgoodguydamage', (string)translate_inline('Most damage to the player'), (string)translate_inline('To this one. Below 0 heals. Empty is 0.'), $number('maxgoodguydamage', true)),
            'lifetap' => $buff('lifetap', (string)translate_inline('Hit points for damage done'), (string)translate_inline('The part of the damage they do that a player gets back in hit points: 0.5 is half. Empty is none.'), $number('lifetap')),
            'damageshield' => $buff('damageshield', (string)translate_inline('Damage turned back'), (string)translate_inline('The part of the damage they take that the foe takes too: 1 is as much. Empty is none.'), $number('damageshield')),
            'badguydmgmod' => $buff('badguydmgmod', (string)translate_inline("The foe's damage"), (string)translate_inline('A number the damage a foe does is multiplied by: 0.5 is half. Empty changes nothing.'), $number('badguydmgmod')),
            'badguyatkmod' => $buff('badguyatkmod', (string)translate_inline("The foe's attack"), (string)translate_inline("A number a foe's attack is multiplied by. Empty changes nothing."), $number('badguyatkmod')),
            'badguydefmod' => $buff('badguydefmod', (string)translate_inline("The foe's defense"), (string)translate_inline("A number a foe's defense is multiplied by. Empty changes nothing."), $number('badguydefmod')),
            'roundmsg' => $buff('roundmsg', (string)translate_inline('Each round'), (string)translate_inline('Empty says nothing.'), $says, 'lines'),
            'wearoff' => $buff('wearoff', (string)translate_inline('When it wears off'), (string)translate_inline('Empty says nothing.'), $says, 'lines'),
            'effectmsg' => $buff('effectmsg', (string)translate_inline('When it does something'), (string)translate_inline('Said when an extra blow hits, when hit points come back and when damage is turned back. {damage} is how much.'), $says, 'lines'),
            'effectnodmgmsg' => $buff('effectnodmgmsg', (string)translate_inline('When there is nothing to do'), (string)translate_inline('Said when an extra blow misses, and when the player has no hit points to get back.'), $says, 'lines'),
            'effectfailmsg' => $buff('effectfailmsg', (string)translate_inline('When it comes to nothing'), (string)translate_inline('Said when an extra blow heals, and at every blow after which no hit points come back or no damage is turned back.'), $says, 'lines'),
        ];
        foreach ($more as $key => $box) $boxes[self::BUFF . $key] = $box;
        return $boxes;
    }

    /**
     * What the buff's boxes show of a stored mount; one that can't be read has nothing in them.
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function buff(array $row): array {
        $stored = resurrection_mount_buff_stored($row) ?? [];
        $shown = [];
        foreach (RESURRECTION_MOUNT_BUFF as $key) $shown[$key] = (string)($stored[$key] ?? '');
        return $shown;
    }

    protected function stored(array $row): array {
        $stored = [];
        foreach (['mountname', 'mountdesc', 'mountcategory', 'mountlocation', 'mountdkcost', 'mountcostgems', 'mountcostgold', 'mountfeedcost', 'mountforestfights', 'newday', 'recharge', 'partrecharge'] as $column) $stored[$column] = (string)$row[$column];
        foreach ($this->buff($row) as $key => $value) $stored[self::BUFF . $key] = $value;
        return $stored;
    }

    protected function write(?array $row, array $typed, array $changed): string {
        $values = $buff = [];
        foreach ($changed as $name) {
            if (str_starts_with($name, self::BUFF)) $buff[substr($name, strlen(self::BUFF))] = $typed[$name];
            else $values[$name] = in_array($name, ['mountdkcost', 'mountcostgems', 'mountcostgold', 'mountfeedcost', 'mountforestfights'], true) ? (int)$typed[$name] : $typed[$name];
        }
        // The buff is one stored text: it is written only when a box of it was changed.
        if ($row === null || $buff !== []) $values['mountbuff'] = resurrection_mount_buff($row === null ? null : resurrection_mount_buff_stored($row), $buff);
        $this->added = resurrection_object_write('mounts', 'mountid', $row, $row === null ? $values + ['mountactive' => 0] : $values);
        $name = resurrection_editor_name($typed['mountname']);
        return (string)($row === null ? sprintf_translate("Added: %s. It isn't for sale yet.", $name) : sprintf_translate('Saved: %s.', $name));
    }

    protected function after(int $id): void { invalidatedatacache('mountdata-' . $id); }

    protected function landed(array $typed): string { return 'mounts.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['mountid'];
        $names = static fn (string ...$keys): array => array_map(static fn (string $key): string => self::BUFF . $key, $keys);
        $says = $names('roundmsg', 'wearoff', 'effectmsg', 'effectnodmgmsg', 'effectfailmsg');
        $broken = $row !== null && resurrection_mount_buff_stored($row) === null;
        $parts = [
            ['id' => 'mount-part-mount', 'name' => (string)translate_inline('The Mount'), 'said' => $this->said($values), 'in' => ['mountname', 'mountdesc', 'mountcategory', 'mountlocation']],
            ['id' => 'mount-part-price', 'name' => (string)translate_inline('Price'), 'said' => $this->price($values), 'in' => ['mountdkcost', 'mountcostgems', 'mountcostgold', 'mountfeedcost']],
            ['id' => 'mount-part-day', 'name' => (string)translate_inline('Each New Day'), 'said' => ((int)$values['mountforestfights'] === 0 ? (string)translate_inline('No extra forest fights') : resurrection_mount_fights((int)$values['mountforestfights'], false))
                . '. ' . resurrection_editor_written([$values['newday'], $values['recharge'], $values['partrecharge']]), 'in' => ['mountforestfights', 'newday', 'recharge', 'partrecharge']],
            ['id' => 'mount-part-fight', 'name' => (string)translate_inline('In a Fight'), 'said' => $broken && $answer === [] ? (string)translate_inline("Can't be read") : $this->fight($values),
                'in' => [...($broken ? [[resurrection_staff_note((string)translate_inline("What is stored here can't be read, so the boxes are empty, and nobody can buy or ride it. Say how it fights, and save."))]] : []),
                    ...$names('name', 'rounds', 'atkmod', 'defmod', 'invulnerable', 'regen', 'minioncount', 'minbadguydamage', 'maxbadguydamage', 'mingoodguydamage', 'maxgoodguydamage', 'lifetap', 'damageshield', 'badguydmgmod', 'badguyatkmod', 'badguydefmod')]],
            ['id' => 'mount-part-says', 'name' => (string)translate_inline('What It Says'), 'said' => resurrection_editor_written(array_map(static fn (string $name): string => $values[$name], $says)),
                'in' => [[resurrection_staff_note((string)translate_inline('Words that stand for others: {badguy} is the foe and {creatureweapon} its weapon, {goodguy} is the player, {weapon} and {armor} are theirs, and {damage}, in the last three, is how much.'))], ...$says]],
        ];
        $page = ['out' => [(string)translate_inline('Mounts'), 'mounts.php'], 'address' => $row === null ? 'mounts.php?op=add' : "mounts.php?op=edit&id=$id", 'save' => $row === null ? 'mounts.php?op=save' : "mounts.php?op=save&id=$id",
            'button' => (string)translate_inline('Save the Mount'), 'parts' => $parts, 'open' => $this->opens];
        $this->form($page + ($row === null ? ['title' => 'A New Mount'] : ['name' => resurrection_editor_name($row['mountname'])]), $row, $values, $answer);
    }

    /**
     * "Pony, Horses, sold everywhere".
     * @param array<string, string> $values
     */
    private function said(array $values): string {
        $nowhere = resurrection_object_location_nowhere(resurrection_object_locations('stablelocs'), $values['mountlocation']) !== '';
        $sold = $nowhere ? translate_inline('sold nowhere') : ($values['mountlocation'] === 'all' ? translate_inline('sold everywhere') : sprintf_translate('sold in %s', $values['mountlocation']));
        return implode(', ', array_filter([resurrection_editor_name($values['mountname']), trim((string)full_sanitize($values['mountcategory'])), (string)$sold], static fn (string $word): bool => $word !== ''));
    }

    /**
     * "6 gems, and 20 gold a level to feed".
     * @param array<string, string> $values
     */
    private function price(array $values): string {
        $feed = (int)$values['mountfeedcost'];
        $kills = resurrection_object_kills((int)$values['mountdkcost']);
        return resurrection_object_price((int)$values['mountcostgems'], (int)$values['mountcostgold']) . ($kills === '' ? '' : ' ' . $kills) . ', '
            . ($feed === 0 ? translate_inline('and nothing to feed') : sprintf_translate('and %s gold a level to feed', number_format($feed)));
    }

    /**
     * "Pony Attack: hits 1.2 times as hard, for 20 rounds".
     * @param array<string, string> $values
     */
    private function fight(array $values): string {
        $numbers = [];
        foreach (array_keys(RESURRECTION_MOUNT_DOES) as $key) $numbers[$key] = $values[self::BUFF . $key];
$does = resurrection_editor_does($numbers, RESURRECTION_MOUNT_DOES);
        if ($values[self::BUFF . 'invulnerable'] === '1') array_unshift($does, (string)translate_inline("can't be hurt"));
        return resurrection_editor_fight($values[self::BUFF . 'name'], $values[self::BUFF . 'rounds'], $does);
    }
}
