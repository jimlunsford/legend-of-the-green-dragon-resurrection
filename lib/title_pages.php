<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Titles (titleedit.php), maintenance task 82 (docs/UI-DESIGN-SPEC.md, "Titles" and "One title"): the list, by dragon kills, with what a new player is
 * called while there is no title for no dragon kills; one title's page and a new one's; what a save writes; and giving every player a title that fits
 * their kills. Until then the list was a table, a title without words and one for -5 kills were saved, and a save that changed nothing said that it
 * could not be done. Which title a player gets is lib/titles.php's.
 */

require_once __DIR__ . '/equipment_pages.php';

/** The way back to the list. */
const RESURRECTION_TITLES_WAY = ['Back to Titles', 'titleedit.php'];

/** A title by its words, without color codes: "Farmboy, Farmgirl", or one where both are the same. */
function resurrection_title_name(mixed $male, mixed $female): string {
    $names = array_unique([resurrection_editor_name($male), resurrection_editor_name($female)]);
    return implode(', ', $names);
}

/**
 * What there is to say while no title is for no dragon kills: a sign-up gives the game's own word (resurrection_create_account(), lib/accounts.php), and
 * "Give" what get_dk_title() has for a number with none at it or below ($nothing).
 */
function resurrection_title_without(bool $nothing): string {
    return translate_inline('Until there is one, a new player is called Farmboy, a woman too.') . ($nothing ? ' ' . translate_inline('"Give" calls everybody with no dragon kills God or Goddess.') : '');
}

/** Titles: a row for each, and "Put Them Right". */
function resurrection_title_list(): void {
    $rows = db_query("SELECT * FROM " . db_prefix("titles") . " ORDER BY dk, titleid", true);
    page_header('Titles');
    resurrection_staff_title_act('titleedit.php?op=add', (string)translate_inline('Add One'));
    $numbers = array_map(static fn (array $row): int => (int)$row['dk'], $rows);
    if (!in_array(0, $numbers, true)) rawoutput(resurrection_staff_warning((string)translate_inline('There is no title for no dragon kills.'), resurrection_title_without(min([...$numbers, 1]) > 0)));
    $shown = array_map(static function (array $row): string {
        $id = (int)$row['titleid'];
        $name = resurrection_title_name($row['male'], $row['female']);
        $edit = 'titleedit.php?op=edit&id=' . $id;
        return resurrection_staff_row(['name' => $name, 'href' => $edit, 'in' => true, 'line' => resurrection_equipment_kills((int)$row['dk']), 'act' => [(string)translate_inline('Edit'), $edit],
            'more' => [resurrection_staff_press((string)translate_inline('Delete'), 'titleedit.php?op=delete&id=' . $id, resurrection_action_fields('title-del-' . $id, resurrection_content_context('del', $row)), $name, '', true)]]);
    }, $rows);
    rawoutput(resurrection_staff_rows($shown) . resurrection_staff_note(translate_inline('Where several titles are for the same number of dragon kills, a player gets one of them, picked at random.') . ' '
        . translate_inline('A number without a title takes the nearest one below it.')));
    rawoutput(resurrection_staff_heading((string)translate_inline('Put Them Right')) . resurrection_staff_rows([resurrection_staff_row(['name' => (string)translate_inline('Give every player their title again'),
        'line' => (string)translate_inline("Anyone whose title doesn't fit their kills gets one that does. Custom titles stay."), 'act' => [(string)translate_inline('Give'), 'titleedit.php?op=reset']])]));
}

/**
 * What players with as many dragon kills get once the only title for them is gone, or nothing where it isn't the only one.
 * @param array<string, mixed> $row
 * @return list<string>
 */
function resurrection_title_only(array $row): array {
    $kills = (int)$row['dk'];
    $others = db_query("SELECT dk,male,female FROM " . db_prefix("titles") . " WHERE titleid<>? AND dk<=? ORDER BY dk DESC,titleid", true, [(int)$row['titleid'], $kills]);
    $nearest = $others === [] ? null : (int)$others[0]['dk'];
    if ($nearest === $kills) return [];
    $for = lcfirst(resurrection_equipment_kills($kills));
    if ($kills === 0) return [(string)sprintf_translate('It is the only title for %s.', $for) . ' ' . resurrection_title_without($nearest === null)];
    if ($nearest === null) return [(string)sprintf_translate('It is the only title for %s. From then on players with that many are called God or Goddess.', $for)];
    $below = array_values(array_filter($others, static fn (array $other): bool => (int)$other['dk'] === $nearest));
    $its = lcfirst(resurrection_equipment_kills($nearest));
    return [(string)(count($below) === 1 ? sprintf_translate('It is the only title for %s. From then on players with that many get the nearest one below, for %s: %s.', $for, $its, resurrection_title_name($below[0]['male'], $below[0]['female']))
        : sprintf_translate('It is the only title for %s. From then on players with that many get one of the %s nearest below, for %s.', $for, number_format(count($below)), $its))];
}

/** Delete: the question, then the list. */
function resurrection_title_delete(): never {
    $name = '';
    resurrection_content_delete('titles', 'titleid', 'id', 'title', 'the title editor', static function (array $row, array $intent) use (&$name): void {
        $name = resurrection_title_name($row['male'], $row['female']);
        resurrection_object_asks('titleedit.php?op=delete&id=' . (int)$row['titleid'], 'Titles', $name, resurrection_equipment_kills((int)$row['dk']),
            [(string)translate_inline("It is deleted for good. Players who hold it keep it until their title next changes; from then on the game picks among the titles left."), ...resurrection_title_only($row)],
            (string)translate_inline("Delete the title"), 'titleedit.php', $intent);
    }, RESURRECTION_TITLES_WAY);
    resurrection_editor_done((string)sprintf_translate('Deleted: %s.', $name), 'titleedit.php');
}

/** "Give": the question, then who has a new title, and who couldn't get one. */
function resurrection_title_give(): never {
    $context = resurrection_title_rebuild_context();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try { resurrection_content_fields(['confirmed']); }
        catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the title editor', RESURRECTION_TITLES_WAY); }
        resurrection_content_spend('title-rebuild', $context, RESURRECTION_TITLES_WAY);
    }
    if (!array_key_exists('confirmed', $_POST)) { page_header('Titles'); resurrection_staff_way_out('titleedit.php', (string)translate_inline('Titles')); }
    // 1.1.2 rebuilt every title on this link, in one unguarded pass. The link asks; only the answer goes on.
    resurrection_staff_question('titleedit.php?op=reset', 'Titles', (string)translate_inline("Give every player the title of their dragon kills?"), '', [], (string)translate_inline("Give players the titles of their dragon kills"), 'titleedit.php',
        ['title-rebuild', $context], [], false, ['said' => '<p>' . resurrection_admin_text((string)translate_inline("Every account whose title is not one of the titles for its number of dragon kills gets one of those titles, chosen at random, and its name is rebuilt around it. A custom title stays in the name. Accounts whose title already fits are not changed.")) . '</p>']);
    $given = resurrection_title_rebuild();
    page_header('Titles');
    resurrection_staff_way_out('titleedit.php', (string)translate_inline('Titles'));
    $changed = $given['changed'];
    if ($given['failed']) {
        rawoutput(resurrection_staff_warning((string)translate_inline('It stopped before the end.'), (string)sprintf_translate('%s of %s players were looked at. The rest are as they were, and the PHP error log says why.', number_format($given['checked']), number_format($given['total']))
            . ' ' . translate_inline('Give the titles again to finish: whoever has theirs keeps it.'))
            . resurrection_staff_acts([resurrection_staff_press((string)translate_inline('Give Them Again'), 'titleedit.php?op=reset', resurrection_action_fields('title-rebuild', $context) . "<input type='hidden' name='confirmed' value='1'>")]));
    }
    rawoutput(resurrection_staff_heading((string)match ($changed) { 0 => translate_inline('No Title Changed'), 1 => translate_inline('1 Title Changed'), default => sprintf_translate('%s Titles Changed', number_format($changed)) }));
    if ($changed === 0) rawoutput(resurrection_staff_note((string)($given['failed'] || $given['skipped'] !== [] ? translate_inline('Nobody has a new title.') : translate_inline("Everybody's title fits their dragon kills."))));
    rawoutput(resurrection_staff_rows(array_map(static function (array $one): string {
        $kills = lcfirst(resurrection_equipment_kills($one['kills']));
        $now = (string)($one['female'] ? sprintf_translate('Now %s, for a woman with %s.', resurrection_editor_name($one['title']), $kills) : sprintf_translate('Now %s, for a man with %s.', resurrection_editor_name($one['title']), $kills));
        [$was, $name] = [resurrection_editor_name($one['was']), resurrection_editor_name($one['name'])];
        return resurrection_staff_row(['name' => $name, 'line' => ($was === $name ? translate_inline('The name is as it was.') : sprintf_translate('Was %s.', $was)) . ' ' . $now]);
    }, $given['titles'])));
    if ($given['skipped'] !== []) {
        rawoutput(resurrection_staff_heading((string)translate_inline('Left as They Were')) . resurrection_staff_note((string)translate_inline('With the new title the name would be too long.'))
            . resurrection_staff_rows(array_map(static fn (string $name): string => resurrection_staff_row(['name' => resurrection_editor_name($name)]), $given['skipped'])));
    }
    page_footer();
    exit;
}

/** One title's page, a new one's, and what a save writes. */
final class ResurrectionTitleEditor extends ResurrectionEditor {
    public function __construct() {
        parent::__construct('titles', 'titleid', 'title', 'the title editor', RESURRECTION_TITLES_WAY, '');
    }

    /** A new title's page. */
    public function add(): never {
        $this->draw(null, ['dk' => '0', 'male' => '', 'female' => '']);
    }

    protected function boxes(?array $row): array {
        $words = static fn (string $id, string $label, string $help): array => ['id' => 'title-' . $id, 'label' => $label, 'kind' => 'text', 'most' => RESURRECTION_TITLE_LENGTH, 'help' => $help,
            'nameless' => (string)translate_inline('Give it words. Spaces and color codes alone are none.')];
        return [
            'dk' => ['id' => 'title-dk', 'label' => (string)translate_inline('Dragon kills'), 'kind' => 'text', 'problem' => resurrection_editor_whole(0, RESURRECTION_CONTENT_MAX_LEVEL),
                'help' => (string)translate_inline('A player gets it with this many, and with more, up to the next number that has a title. 0 is for new players, who get the first one there is for it.')],
            'male' => $words('male', (string)translate_inline('For a man'), (string)sprintf_translate("It stands before the player's name. Up to %s letters, color codes among them.", RESURRECTION_TITLE_LENGTH)),
            'female' => $words('female', (string)translate_inline('For a woman'), (string)translate_inline('The same words again, where they fit both.')),
        ];
    }

    protected function stored(array $row): array {
        return ['dk' => (string)$row['dk'], 'male' => (string)$row['male'], 'female' => (string)$row['female']];
    }

    protected function write(?array $row, array $typed, array $changed): string {
        $values = array_intersect_key($typed, array_flip($changed));
        if (isset($values['dk'])) $values['dk'] = (int)$values['dk'];
        resurrection_title_write($row, $values);
        return (string)sprintf_translate($row === null ? 'Added: %s.' : 'Saved: %s.', resurrection_title_name($typed['male'], $typed['female']));
    }

    protected function landed(array $typed): string { return 'titleedit.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $id = $row === null ? 0 : (int)$row['titleid'];
        $page = ['out' => [(string)translate_inline('Titles'), 'titleedit.php'], 'address' => $row === null ? 'titleedit.php?op=add' : 'titleedit.php?op=edit&id=' . $id, 'save' => 'titleedit.php?op=save&id=' . $id];
        $this->form($page + ($row === null ? ['title' => 'A New Title'] : ['name' => resurrection_title_name($row['male'], $row['female'])]), $row, $values, $answer);
    }
}
