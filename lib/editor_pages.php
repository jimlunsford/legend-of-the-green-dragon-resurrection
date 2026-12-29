<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * An editor of the game's world (maintenance task 80; docs/UI-DESIGN-SPEC.md, "The editors' pages"): what Creatures, Masters, Weapons and
 * Armor have in common beside the staff's parts (lib/staff_parts.php) and the rows and tokens of lib/content_editor.php. ResurrectionEditor
 * is one kind of thing, a class of its own for each kind: which boxes its form has, what they show, what may be wrong with them together, and
 * what a save writes. Its save() is one for all of them: it writes only the boxes that hold something else than what is stored, and every
 * refusal keeps what was typed, or is the small page with the way back to the list.
 */

require_once __DIR__ . '/content_editor.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/../src/Ui/Art.php';

/** Whether a name is one: something in it is more than a space, a color code or a sign nobody sees. */
function resurrection_editor_named(string $name): bool {
    return preg_match('/[^\s\p{Z}\p{C}]/u', mb_scrub((string)full_sanitize($name), 'UTF-8')) === 1;
}

/** A thing's name as the staff's lists show it, without color codes, or "No name". */
function resurrection_editor_name(mixed $stored): string {
    return resurrection_editor_named((string)$stored) ? trim((string)full_sanitize((string)$stored)) : (string)translate_inline('No name');
}

/**
 * A creature's or a master's portrait, the one its fight shows (resurrection_battle_portrait()): its own by its number, else the one of the type a
 * module names through the creatureportrait hook, else the unknown one. Its name stands beside it, so it has no words of its own.
 * @param array<string, mixed> $row
 */
function resurrection_editor_portrait(array $row, string $fight, bool $large = false): string {
    $art = \Resurrection\Ui\Art::foe($row, $fight, resurrection_editor_name($row['creaturename'] ?? ''), static fn (array $args): mixed => modulehook('creatureportrait', $args));
    return $art === null ? '' : '<img' . ($large ? ' class="rz-sfoe"' : '') . ' src="' . resurrection_admin_text($art['src']) . '" alt="" width="' . (int)$art['width'] . '" height="' . (int)$art['height'] . '"' . ($large ? '' : ' loading="lazy"') . '>';
}

/** A done save or delete: its one line, kept for the list it leads to by a 303. The form's own address stays allowed, so that a second press is refused in the frame. */
function resurrection_editor_done(string $said, string $address): never {
    global $REQUEST_URI;
    resurrection_done_note_keep($said);
    addnav('', $REQUEST_URI);
    resurrection_done_go($address);
}

/**
 * One kind of thing its editor's form is for.
 *
 * A box is an array: 'id' and 'label'; 'kind', a box of one line ('text') or of several ('lines'), a list to choose from ('choice') or a few cards on a
 * line that opens ('kinds'); 'help'; 'most', how many letters it holds; 'nameless', what is said of a name that is none, for a box that needs one;
 * 'options', the choice's [value, words], or 'cards', resurrection_staff_kinds()'s [value, the button's id, name, line]; 'outside', what is said of a
 * value that is not among them; 'problem', a check of its own, callable(string): string, '' for none; and 'may', for a box a browser
 * may send nothing for (cards of which none is chosen): it stays as it is.
 *
 * What a page is told of a refused save is an array too: 'wrong', box => why; or 'stored', box => what is stored now, when somebody else
 * changed the thing meanwhile; and 'context', what the form was made with.
 */
abstract class ResurrectionEditor {
    /**
     * @param string $scope the thing's word in its forms' tokens
     * @param string $page the editor by its name, for a refusal that has no page
     * @param array{0: string, 1: string} $way the way back to the list, [label, address]
     * @param string $hidden the form's hidden field with the thing's ID; '' when the address has it, as id
     */
    public function __construct(protected readonly string $table, protected readonly string $column, protected readonly string $scope, protected readonly string $page, protected readonly array $way, protected readonly string $hidden) {}

    /**
     * The form's boxes, by the names they are sent under, for a stored thing or a new one.
     * @param array<string, mixed>|null $row
     * @return array<string, array<string, mixed>>
     */
    abstract protected function boxes(?array $row): array;

    /**
     * What each box shows of a stored thing.
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    abstract protected function stored(array $row): array;

    /**
     * What is wrong with the boxes together, each alone being right: box => why.
     * @param array<string, string> $typed
     * @param array<string, mixed>|null $row
     * @return array<string, string>
     */
    protected function together(array $typed, ?array $row): array { return []; }

    /**
     * Write a new thing ($row null), or the boxes of the locked row that $changed names, and say so in one line.
     * @param array<string, mixed>|null $row
     * @param array<string, string> $typed
     * @param list<string> $changed
     */
    abstract protected function write(?array $row, array $typed, array $changed): string;

    /**
     * The list's address where the thing is now.
     * @param array<string, string> $typed
     */
    abstract protected function landed(array $typed): string;

    /**
     * The thing's page, with $values in its boxes, and with $answer when a save was refused.
     * @param array<string, mixed>|null $row
     * @param array<string, string> $values
     * @param array{wrong?: array<string, string>, stored?: array<string, string>, context?: string} $answer
     */
    abstract protected function draw(?array $row, array $values, array $answer = []): never;

    /** A row's page, or the small page when it is gone. */
    final public function open(int $id): never {
        $row = resurrection_content_row($this->table, $this->column, $id);
        if ($row === null) resurrection_content_failure(new OutOfBoundsException('Row not found.'), $this->page, $this->way);
        $this->draw($row, $this->stored($row));
    }

    /** The form that was sent. */
    final public function save(): never {
        resurrection_content_require_form($this->page, $this->way);
        resurrection_require_post();
        try {
            $id = $this->hidden === '' ? resurrection_content_id($_GET, 'id', true) : resurrection_content_id($_POST, $this->hidden, true);
            $row = $id === 0 ? null : resurrection_content_row($this->table, $this->column, $id);
            if ($id !== 0 && $row === null) throw new OutOfBoundsException('Row not found.');
            $boxes = $this->boxes($row);
            $typed = $this->sent($boxes, $row);
        } catch (Throwable $error) { resurrection_content_failure($error, $this->page, $this->way); }
        $scope = $this->scope . '-edit-' . $id;
        $shown = $this->made($scope);
        $wrong = $this->wrong($boxes, $typed);
        if ($wrong === []) $wrong = $this->together($typed, $row);
        // The form's token stays good, and so does what it was made from: a change somebody else made meanwhile is still told.
        if ($wrong !== []) $this->draw($row, array_map(static fn (string $value): string => str_replace("\0", '', mb_scrub($value, 'UTF-8')), $typed), ['wrong' => array_intersect_key(array_replace($boxes, $wrong), $wrong), 'context' => $shown]);
        $kept = $_SESSION['actions'][$scope];
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $shown, $_POST['action_token'] ?? null);
        try {
            $said = resurrection_content_store($this->table, $this->column, $id, $shown, function (?array $row) use ($typed): ?string {
                $changed = $row === null ? array_keys($typed) : $this->changed($row, $typed);
                return $changed === [] ? null : $this->write($row, $typed, $changed);
            });
        } catch (ResurrectionContentChanged $error) {
            $this->draw($error->row, $typed, ['stored' => array_intersect_key($this->stored($error->row), array_flip($this->changed($error->row, $typed)))]);
        } catch (Throwable $error) { resurrection_content_failure($error, $this->page, $this->way); }
        // A form that changed nothing is not used up.
        if ($said === null) $_SESSION['actions'][$scope] = $kept;
        resurrection_editor_done($said ?? (string)translate_inline('Nothing was changed.'), $this->landed($typed));
    }

    /**
     * What was sent for each box. A field the form doesn't have, or a box that is missing, is refused; a line break is one letter, whatever the
     * browser sends for it.
     * @param array<string, array<string, mixed>> $boxes
     * @param array<string, mixed>|null $row
     * @return array<string, string>
     */
    private function sent(array $boxes, ?array $row): array {
        $known = ['csrf_token', 'action_token', ...($this->hidden === '' ? [] : [$this->hidden]), ...array_keys($boxes)];
        if (array_diff(array_map('strval', array_keys($_POST)), $known) !== []) throw new InvalidArgumentException('Unexpected field.');
        $typed = [];
        foreach ($boxes as $name => $box) {
            if (!isset($_POST[$name]) && !empty($box['may'])) { $typed[$name] = $row === null ? (string)$box['cards'][0][0] : $this->stored($row)[$name]; continue; }
            if (!isset($_POST[$name])) throw new InvalidArgumentException('Missing field.');
            $value = \Resurrection\Http\Input::string($_POST, $name);
            $typed[$name] = $box['kind'] === 'lines' ? str_replace(["\r\n", "\r"], "\n", $value) : $value;
        }
        return $typed;
    }

    /** What the form was made with, when its token is this session's own and unused; any other form gets the small page. */
    private function made(string $scope): string {
        $entry = $_SESSION['actions'][$scope] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($entry['context'] ?? null) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) resurrection_refuse_action(409, 'Expired or repeated action.', $this->way);
        return $entry['context'];
    }

    /**
     * What is wrong with each box: box => what to do.
     * @param array<string, array<string, mixed>> $boxes
     * @param array<string, string> $typed
     * @return array<string, string>
     */
    private function wrong(array $boxes, array $typed): array {
        $wrong = [];
        foreach ($boxes as $name => $box) {
            $value = $typed[$name];
            $letters = mb_strlen($value, 'UTF-8');
            $why = match (true) {
                preg_match('//u', $value) !== 1, str_contains($value, "\0") => (string)translate_inline("That couldn't be read. Type it again."),
                isset($box['outside']) => in_array($value, array_column($box['options'] ?? $box['cards'], 0), true) ? '' : (string)$box['outside'],
                isset($box['nameless']) && !resurrection_editor_named($value) => (string)$box['nameless'],
                isset($box['most']) && $letters > $box['most'] => (string)sprintf_translate('Too long. It holds %s letters, and this has %s.', number_format($box['most']), number_format($letters)),
                isset($box['problem']) => $box['problem']($value),
                default => '',
            };
            if ($why !== '') $wrong[$name] = $why;
        }
        return $wrong;
    }

    /**
     * The boxes that hold something else than what is stored. A box of one line gives a stored line break back as nothing.
     * @param array<string, mixed> $row
     * @param array<string, string> $typed
     * @return list<string>
     */
    private function changed(array $row, array $typed): array {
        $boxes = $this->boxes($row);
        $stored = $this->stored($row);
        $end = static fn (string $name): string => ($boxes[$name]['kind'] ?? '') === 'lines' ? "\n" : '';
        $same = static fn (string $name, string $value): string => (string)preg_replace('/\r\n?|\n/', $end($name), $value);
        return array_values(array_filter(array_keys($boxes), static fn (string $name): bool => $same($name, $typed[$name] ?? $stored[$name]) !== $same($name, $stored[$name])));
    }

    /**
     * The page around the form: 'title' is a new thing's, already translated, or 'name' a stored one's as it is stored; 'out' the way out, [label,
     * address]; 'address' the page's own, where a later sign-in goes, and 'save' the form's; 'who' and 'note' are markup over the boxes, 'under'
     * markup after them, before the save, and 'foot' markup under the form.
     * @param array{title?: string, name?: string, out: array{0: string, 1: string}, address: string, save: string, who?: string, note?: string, under?: string, foot?: string} $page
     * @param array<string, mixed>|null $row
     * @param array<string, string> $values
     * @param array{wrong?: array<string, string>, stored?: array<string, string>, context?: string} $answer
     */
    final protected function form(array $page, ?array $row, array $values, array $answer): never {
        global $session, $REQUEST_URI;
        $wrong = $answer['wrong'] ?? [];
        $meanwhile = $answer['stored'] ?? null;
        if ($answer !== []) {
            http_response_code($meanwhile === null ? 400 : 409);
            header('Cache-Control: no-store');
            // The page as it was typed is this request's alone. A later sign-in goes by the page's own address.
            $session['user']['restorepage'] = $REQUEST_URI = $page['address'];
        }
        $boxes = $this->boxes($row);
        if (isset($page['name'])) resurrection_staff_name_header('%s', $page['name']); else page_header($page['title'] ?? '');
        resurrection_staff_way_out($page['out'][1], $page['out'][0]);
        addnav('', $page['address']);
        addnav('', $page['save']);
        $links = static fn (array $names): array => array_map(static fn (string $name): array => [(string)$boxes[$name]['label'], (string)($boxes[$name]['cards'][0][1] ?? $boxes[$name]['id'])], $names);
        if ($wrong !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was saved. Look at:'), $links(array_keys($wrong))));
        if ($meanwhile !== null) {
            rawoutput(resurrection_staff_refused((string)($meanwhile === [] ? translate_inline("Somebody else changed this since you opened it. Nothing was saved. What you typed is what's stored now.")
                : translate_inline("Somebody else changed this since you opened it. Nothing was saved. What's stored now stands beside each box that differs. Save again to put yours in its place:")), $links(array_keys($meanwhile))));
        }
        $id = $row === null ? 0 : (int)$row[$this->column];
        // The browser checks nothing: the save does, and says why beside each box.
        $out = ($page['who'] ?? '') . ($page['note'] ?? '') . '<form method="POST" action="' . resurrection_admin_text($page['save']) . '" class="rz-seditor" novalidate>'
            . resurrection_action_fields($this->scope . '-edit-' . $id, $answer['context'] ?? resurrection_content_context($row === null ? 'add' : 'edit', $row ?? []))
            . ($this->hidden === '' ? '' : '<input type="hidden" name="' . resurrection_admin_text($this->hidden) . '" value="' . $id . '">');
        foreach ($boxes as $name => $box) {
            $out .= $this->line($name, $box, $values[$name], $wrong[$name] ?? '', isset($meanwhile[$name]) ? (string)sprintf_translate('Stored now: %s', $this->words($box, $meanwhile[$name])) : '');
        }
        rawoutput($out . ($page['under'] ?? '') . resurrection_staff_save((string)translate_inline('Save')) . '</form>' . ($page['foot'] ?? ''));
        page_footer();
        exit;
    }

    /**
     * What a box holds, in the words the page has for it.
     * @param array<string, mixed> $box
     */
    private function words(array $box, string $value): string {
        foreach ($box['options'] ?? [] as [$option, $words]) if ($option === $value) return $words;
        foreach ($box['cards'] ?? [] as [$option, , $words]) if ($option === $value) return $words;
        return $value === '' ? (string)translate_inline('nothing') : $value;
    }

    /**
     * One box's line.
     * @param array<string, mixed> $box
     */
    private function line(string $name, array $box, string $value, string $wrong, string $why): string {
        if ($box['kind'] === 'kinds') {
            return resurrection_staff_fold($box['label'], $this->words($box, $value), resurrection_staff_kinds($box['label'], $name, $box['cards'], $value, $wrong, $why), $wrong !== '' || $why !== '');
        }
        $line = ['id' => $box['id'], 'name' => $name, 'label' => $box['label'], 'help' => $box['help'] ?? '', 'value' => $value, 'wrong' => $wrong, 'why' => $why] + ($why === '' ? [] : ['class' => 'rz-schanged']);
        return match ($box['kind']) {
            'choice' => resurrection_staff_choice($line + ['options' => $box['options']]),
            'lines' => resurrection_staff_lines($line),
            default => resurrection_staff_box($line),
        };
    }
}
