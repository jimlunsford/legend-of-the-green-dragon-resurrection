<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * An editor of the game's world (maintenance task 80; docs/UI-DESIGN-SPEC.md, "The editors' pages"): what Creatures, Masters, Weapons and
 * Armor have in common beside the staff's parts (lib/staff_parts.php) and the rows and tokens of lib/content_editor.php. ResurrectionEditor
 * is one kind of thing, a class of its own for each kind: which boxes its form has, what they show, what may be wrong with them together, and
 * what a save writes. Its save() is one for all of them: it writes only the boxes that hold something else than what is stored, and every
 * refusal keeps what was typed, or is the small page with the way back to the list.
 *
 * Since maintenance task 81 (Mounts, Companions and Drinks) the boxes can stand in parts that open, each saying what it holds, the save has words of
 * its own, and the modules' settings for the thing (prefs-<type>, lib/typed_editor.php) stand in its page, a part for each module: one save writes
 * the thing and them, or none of it.
 *
 * Since maintenance task 82b an editor's page can be a paper (resurrection_content_paper()), its form can have a button beside the save that shows the page
 * again, a box can read and draw itself, and what is edited need not be one row of one table: a class says how it is found and stored.
 */

require_once __DIR__ . '/content_editor.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/what_happened.php';
require_once __DIR__ . '/staff_shell.php';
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

/**
 * How many of a part's texts have something in them: "2 of 5 written", "Nothing written".
 * @param list<string> $texts
 */
function resurrection_editor_written(array $texts): string {
    $written = count(array_filter($texts, static fn (string $text): bool => trim($text) !== ''));
    return (string)($written === 0 ? translate_inline('Nothing written') : sprintf_translate('%s of %s written', $written, count($texts)));
}

/**
 * What a buff does, in one line: "Pony Attack: hits 1.2 times as hard, for 20 rounds".
 * @param list<string> $does what it does, each in words (resurrection_editor_does())
 */
function resurrection_editor_fight(string $name, string $rounds, array $does): string {
    $said = ($does === [] ? translate_inline('changes nothing') : implode(', ', $does)) . ', ' . match (true) {
        (int)$rounds < 0 => translate_inline('all day'),
        (int)$rounds === 1 => translate_inline('for 1 round'),
        default => sprintf_translate('for %s rounds', number_format((int)$rounds)),
    };
    return resurrection_editor_named($name) ? resurrection_editor_name($name) . ': ' . $said : resurrection_staff_begins($said);
}

/**
 * What a buff's numbers do, each in words, in the order of $words: its words with a %s for the number, the number that changes nothing, and where
 * they are others, the words for 1 and those for a number below 0. A formula the game ships is said to be one.
 * @param array<string, string> $numbers the numbers as they are stored or typed, '' for none
 * @param array<string, array{0: string, 1: float, 2?: string, 3?: string}> $words
 * @return list<string>
 */
function resurrection_editor_does(array $numbers, array $words): array {
    $does = [];
    foreach ($words as $key => $said) {
        $value = trim($numbers[$key] ?? '');
        if (str_contains($value, '<')) $does[] = (string)sprintf_translate($said[0], translate_inline('(by a formula)'));
        elseif (!is_numeric($value) || (float)$value === $said[1]) continue;
        elseif (isset($said[2]) && (float)$value === 1.0) $does[] = (string)translate_inline($said[2]);
        elseif (isset($said[3]) && (float)$value < 0) $does[] = (string)sprintf_translate($said[3], ltrim($value, '-'));
        else $does[] = (string)sprintf_translate($said[0], str_starts_with($value, '.') ? '0' . $value : $value);
    }
    return $does;
}

/**
 * What is wrong with a number typed for a buff, for a box's 'problem': a plain one, such as src/Game/BuffState.php takes, or nothing. What else the game
 * can work out, one of the two formulas it ships, stays while it is what is stored ($stored).
 * @param array<string, mixed> $player whose numbers the formula is worked out with
 * @return callable(string): string
 */
function resurrection_editor_number(string $stored, array $player, bool $below = false, int $most = RESURRECTION_CONTENT_MAX_LEVEL, bool $whole = false): callable {
    return static function (string $value) use ($stored, $player, $below, $most, $whole): string {
        if ($value === '') return '';
        $number = strlen($value) <= 32 && preg_match($whole ? '/\A(?:0|[1-9][0-9]*)\z/' : '/\A-?(?:(?:0|[1-9][0-9]*)(?:\.[0-9]+)?|\.[0-9]+)\z/', $value) === 1;
        if (!$number && $value === $stored) {
            try { $worked = \Resurrection\Game\Expression::evaluate($value, $player); if ($below || $worked >= 0) return ''; }
            catch (DomainException) { return (string)translate_inline('The game can\'t work this out. Use a number, or nothing.'); }
        }
        if ($number && ($below || (float)$value >= 0) && abs((float)$value) <= $most) return '';
        if ($number && !$below && (float)$value < 0) return (string)translate_inline("This can't be below 0.");
        if ($number) return (string)sprintf_translate('The most is %s.', (string)$most);
        return (string)($whole ? sprintf_translate('Use a whole number from %s to %s, with no commas.', '0', (string)$most) : translate_inline('Use a number, such as 2 or 1.25, with no commas.'));
    };
}

/**
 * What is wrong with a whole number typed in a box that takes one from $low to $high, for a box's 'problem'; $empty, whether it may be left empty.
 * @return callable(string): string
 */
function resurrection_editor_whole(int $low, int $high, bool $empty = false): callable {
    return static function (string $value) use ($low, $high, $empty): string {
        if ($empty && $value === '') return '';
        if (preg_match('/\A-?(?:0|[1-9][0-9]{0,18})\z/', $value) === 1 && (float)$value >= $low && (float)$value <= $high) return '';
        // Past what a column holds the end says nothing to anybody, unless that is what was typed.
        if ($high === RESURRECTION_CONTENT_MAX_LEVEL && preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) return (string)($low === 0 ? translate_inline('Use a whole number, 0 or more, with no commas.') : translate_inline('Use a whole number, with no commas.'));
        return (string)sprintf_translate('Use a whole number from %s to %s, with no commas.', (string)$low, (string)$high);
    };
}

/**
 * What is wrong with a text whose column counts bytes, for a box's 'problem'.
 * @return callable(string): string
 */
function resurrection_editor_bytes(int $most): callable {
    return static fn (string $value): string => strlen($value) <= $most ? '' : (string)sprintf_translate('Too long. It holds %s bytes, and this has %s.', number_format($most), number_format(strlen($value)));
}

/** A done save or delete: its one line, kept for the list it leads to by a 303. The form's own address stays allowed, so that a second press is refused in the frame. */
function resurrection_editor_done(string $said, string $address): never {
    global $REQUEST_URI;
    resurrection_done_note_keep($said);
    // A paper leaves the links of the page behind it as they are.
    if (resurrection_content_paper()) {
        header('Location: ' . $address, true, 303);
        exit;
    }
    addnav('', $REQUEST_URI);
    resurrection_done_go($address);
}

/** An editor's page's way out, its list, in the player's frame too, whose own would be the village (maintenance task 81). Call it after page_header(). */
function resurrection_editor_way_out(string $link, string $label): void {
    if (resurrection_content_paper()) { resurrection_way_out($link, $label); return; }
    resurrection_staff_way_out($link, $label);
    if (!resurrection_staff_shell_active()) resurrection_way_out($link, $label);
}

/** An editor's styles, for a page of one that is not in the staff's frame: a player whom a module lets open its editor (maintenance task 81). Call it after page_header(). */
function resurrection_editor_frame(): void {
    global $header;
    if (!resurrection_staff_shell_active() && is_string($header)) $header = str_replace('{headscript}', '{headscript}' . resurrection_staff_shell_style(), $header);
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

/**
 * What the form that was sent was made with, when its token is this session's own and unused, which it stays; any other form gets the small page with $way.
 * @param array{0: string, 1: string} $way
 */
function resurrection_editor_made(string $scope, array $way): string {
    $entry = $_SESSION['actions'][$scope] ?? null;
    $token = $_POST['action_token'] ?? null;
    if (!is_array($entry) || !is_string($entry['context'] ?? null) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) resurrection_content_expired($way);
    return $entry['context'];
}

/**
 * One kind of thing its editor's form is for.
 *
 * A box is an array: 'id' and 'label'; 'kind', a box of one line ('text') or of several ('lines'), a list to choose from ('choice') or a few cards on a
 * line that opens ('kinds'); 'help'; 'most', how many letters it holds; 'nameless', what is said of a name that is none, for a box that needs one;
 * 'options', the choice's [value, words], or 'cards', resurrection_staff_kinds()'s [value, the button's id, name, line]; 'outside', what is said of a
 * value that is not among them; 'problem', a check of its own, callable(string): string, '' for none; and 'may', for a box a browser
 * may send nothing for (cards of which none is chosen): it stays as it is. 'rows' gives a box of several lines the form's whole width and as many
 * lines. 'sent', callable(mixed): string, reads what came for the box, null for nothing, and 'drawn', callable(string $value, string $wrong, string $why):
 * string, is its line, markup; 'apart' is for a box that is no part of what is stored, such as a tick on what the save does too.
 *
 * What a page is told of a refused save is an array too: 'wrong', box => why; or 'stored', box => what is stored now, when somebody else
 * changed the thing meanwhile; and 'context', what the form was made with.
 *
 * With $settings, the thing's type for its modules' settings, each of those is a box too, 'set' [the module, the setting], under a name of the two. A
 * stored value that its declaration doesn't take stays until another is chosen. What such a form was made with is the row's hash and, after it, what
 * each module had: its name, its settings and a hash of what it declares and has stored.
 */
abstract class ResurrectionEditor {
    /** @var array<string, array{name: string, on: bool, closed: string, items: list<array{kind: string, key: string, text: string}>, schema: array<string, array<string, mixed>>, values: array<string, string>}>|null the modules' settings the page has */
    private ?array $modules = null;
    /** @var list<string> the modules, by name, that the form had and that are gone since, or a setting of theirs is */
    private array $gone = [];
    /** The ID of the new thing that write() has added, for its modules' settings. */
    protected int $added = 0;

    /**
     * @param string $scope the thing's word in its forms' tokens
     * @param string $page the editor by its name, for a refusal that has no page
     * @param array{0: string, 1: string} $way the way back to the list, [label, address]
     * @param string $hidden the form's hidden field with the thing's ID; '' when the address has it, as id
     * @param string $settings the type of thing whose modules' settings stand in its page (resurrection_object_types()); '' for none
     */
    public function __construct(protected readonly string $table, protected readonly string $column, protected readonly string $scope, protected readonly string $page, protected readonly array $way, protected readonly string $hidden, protected readonly string $settings = '') {}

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
     * What is wrong between boxes, said at once with what is wrong with each by itself, $wrong: box => why. together() is asked when nothing else is wrong.
     * @param array<string, string> $typed
     * @param array<string, mixed>|null $row
     * @param array<string, string> $wrong
     * @return array<string, string>
     */
    protected function between(array $typed, ?array $row, array $wrong): array { return []; }

    /**
     * Write a new thing ($row null), or the boxes of the locked row that $changed names, and say so in one line. A class with modules' settings puts a
     * new thing's ID in $added, and gets no box at all where a module's setting is all that was changed.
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

    /** What there is to do once a save is in the database, such as dropping what was kept of the row. */
    protected function after(int $id): void {}

    /** The ID of the thing the form that was sent is for, 0 for a new one. */
    protected function asked(): int { return $this->hidden === '' ? resurrection_content_id($_GET, 'id', true) : resurrection_content_id($_POST, $this->hidden, true); }

    /**
     * The thing as it is stored, or null when it is gone.
     * @return array<string, mixed>|null
     */
    protected function row(int $id): ?array { return resurrection_content_row($this->table, $this->column, $id); }

    /**
     * Run $write on the thing as it is now, in one transaction (resurrection_content_store()).
     * @param callable(array<string, mixed>|null): ?string $write
     * @param (callable(): mixed)|null $first
     * @throws ResurrectionContentChanged|OutOfBoundsException
     */
    protected function store(int $id, string $shown, callable $write, ?callable $first): ?string { return resurrection_content_store($this->table, $this->column, $id, $shown, $write, $first); }

    /**
     * The form's other hidden fields, name => value.
     * @return array<string, string>
     */
    protected function besides(): array { return []; }

    /**
     * The names of what else the form may send, such as a button beside its save.
     * @return list<string>
     */
    protected function presses(): array { return []; }

    /**
     * Whether another button than the save was pressed, one that shows the form again: nothing is saved, and the form isn't used up. A class answers such a
     * press here with a page of its own, too.
     * @param array<string, string> $typed
     * @param array<string, string> $wrong
     */
    protected function pressed(array $typed, array $wrong): bool { return false; }

    /** A row's page, or the small page when it is gone. */
    final public function open(int $id): never {
        $row = $this->row($id);
        if ($row === null) resurrection_content_failure(new OutOfBoundsException('Row not found.'), $this->page, $this->way);
        $this->draw($row, $this->stored($row));
    }

    /** The form that was sent. */
    final public function save(): never {
        resurrection_content_require_form($this->page, $this->way);
        resurrection_require_post();
        try {
            $id = $this->asked();
            $row = $id === 0 ? null : $this->row($id);
            if ($id !== 0 && $row === null) throw new OutOfBoundsException('Row not found.');
            $scope = $this->scope . '-edit-' . $id;
            [$left, $came] = $this->beside($id, $_SESSION['actions'][$scope]['context'] ?? null);
            $boxes = $this->all($row);
            $typed = $this->sent($boxes, $row, $left, $came);
        } catch (Throwable $error) { resurrection_content_failure($error, $this->page, $this->way); }
        $shown = resurrection_editor_made($scope, $this->way);
        $wrong = $this->wrong($boxes, $typed, $row);
        $wrong += $this->between($typed, $row, $wrong);
        if ($wrong === []) $wrong = $this->together($typed, $row);
        // The form's token stays good, and so does what it was made from: a change somebody else made meanwhile is still told.
        $readable = array_map(static fn (string $value): string => str_replace("\0", '', mb_scrub($value, 'UTF-8')), $typed);
        if ($this->pressed($typed, $wrong)) $this->draw($row, $readable, ['context' => $shown]);
        if ($wrong !== []) $this->draw($row, $readable, ['wrong' => array_intersect_key(array_replace($boxes, $wrong), $wrong), 'context' => $shown]);
        $kept = $_SESSION['actions'][$scope];
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $shown, $_POST['action_token'] ?? null);
        try {
            $said = $this->store($id, substr($shown, 0, 64), function (?array $row) use ($id, $shown, $boxes, $typed): ?string {
                if ($this->settings !== '' && $this->held($id, $shown)) throw new ResurrectionContentChanged($row);
                $changed = $this->changed($row, $typed);
                if ($changed === []) return null;
                $sets = array_filter(array_intersect_key($boxes, array_flip($changed)), static fn (array $box): bool => isset($box['set']));
                $said = $this->write($row, $typed, array_values(array_diff($changed, array_keys($sets))));
                $patch = [];
                foreach ($sets as $name => $box) $patch[$box['set'][0]][$box['set'][1]] = $typed[$name];
                foreach ($patch as $module => $values) resurrection_object_settings_write($this->settings, $module, $id === 0 ? $this->added : $id, $values);
                return $said;
            }, $this->settings === '' ? null : fn () => $this->hold($shown));
        } catch (ResurrectionContentChanged $error) {
            $this->beside($id, $shown);
            $gone = $this->gone;
            $this->beside($id, null);
            $this->gone = $gone;
            $this->draw($error->row, $typed, ['stored' => $error->row === null ? [] : array_intersect_key($this->shows($error->row), array_flip(array_filter($this->changed($error->row, $typed), static fn (string $name): bool => empty($boxes[$name]['apart']))))]);
        } catch (Throwable $error) { resurrection_content_failure($error, $this->page, $this->way); }
        // A form that changed nothing is not used up.
        if ($said === null) $_SESSION['actions'][$scope] = $kept;
        else $this->after($id === 0 ? $this->added : $id);
        resurrection_editor_done($said ?? (string)translate_inline('Nothing was changed.'), $this->landed($typed));
    }

    // The modules' settings ------------------------------------------------------------------------------------------------------------------

    /** A setting's name in the form: the module's, a hyphen, which no module's name has, and its own, any sign PHP would change in a field's name written out. */
    private static function set(string $module, string $key): string {
        return $module . '-' . (string)preg_replace_callback('/[^A-Za-z0-9_]/', static fn (array $sign): string => '-' . bin2hex($sign[0]), $key);
    }

    /**
     * Finds the modules' settings of this page: every module's there is, or, with what a form was made with ($made), those the form had.
     * @return array{0: list<string>, 1: list<string>} the form's boxes that are gone since, and those of its modules that weren't in it
     */
    private function beside(int $id, mixed $made): array {
        $this->modules = [];
        $this->gone = [];
        if ($this->settings === '') return [[], []];
        require_once __DIR__ . '/typed_editor.php';
        foreach (resurrection_object_modules($this->settings) as $module => $entry) $this->modules[$module] = $entry + ['values' => $id === 0 ? [] : resurrection_object_values($this->settings, $module, $id)];
        if (!is_string($made)) return [[], []];
        $left = $came = [];
        $form = $this->formed($made);
        // One that came since has nothing in this form to save.
        $this->modules = array_intersect_key($this->modules, $form);
        foreach ($form as $module => [$name, $keys]) {
            $now = array_keys($this->modules[$module]['schema'] ?? []);
            if (array_diff($keys, $now) !== []) $this->gone[] = $name;
            foreach (array_diff($keys, $now) as $key) $left[] = self::set($module, $key);
            foreach (array_diff($now, $keys) as $key) $came[] = self::set($module, (string)$key);
        }
        return [$left, $came];
    }

    /**
     * What a form was made with, of the modules' settings.
     * @return array<string, array{0: string, 1: list<string>, 2: string}> the module => [its name, its settings, the hash of them]
     */
    private function formed(string $made): array {
        $formed = json_decode(substr($made, 64), true);
        return is_array($formed) ? $formed : [];
    }

    /**
     * What a form is made with: the row's hash, and after it each module's settings.
     * @param array<string, mixed>|null $row
     */
    private function context(?array $row): string {
        $own = resurrection_content_context($row === null ? 'add' : 'edit', $row ?? []);
        if ($this->settings === '') return $own;
        $formed = [];
        foreach ($this->modules ?? [] as $module => $entry) if ($entry['schema'] !== []) $formed[$module] = [$entry['name'], array_map('strval', array_keys($entry['schema'])), resurrection_editor_context($entry['schema'], $entry['values'])];
        return $own . json_encode((object)$formed, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Locks the form's modules, in the order of their names and before the thing itself, as a creature's settings are; one that isn't there is found by held(). */
    private function hold(string $shown): void {
        $modules = array_keys($this->formed($shown));
        sort($modules, SORT_STRING);
        foreach ($modules as $module) if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, [$module]) === []) unset($this->modules[$module]);
    }

    /** Whether a module's settings are others than the form was made with, now that they are locked. */
    private function held(int $id, string $shown): bool {
        foreach ($this->formed($shown) as $module => [, , $hash]) {
            if (!isset($this->modules[$module])) return true;
            if ($id !== 0) $this->modules[$module]['values'] = resurrection_object_values($this->settings, $module, $id, true);
            if (resurrection_editor_context($this->modules[$module]['schema'], $this->modules[$module]['values']) !== $hash) return true;
        }
        return false;
    }

    /**
     * A box for each of the modules' settings, by its name in the form.
     * @return array<string, array<string, mixed>>
     */
    private function sets(): array {
        $boxes = [];
        foreach ($this->modules ?? [] as $module => $entry) {
            foreach ($entry['schema'] as $key => $descriptor) {
                $choices = resurrection_game_settings_choices($descriptor);
                $options = [];
                foreach ($choices ?? [] as $value => $words) $options[] = [(string)$value, (string)translate_inline($words)];
                $boxes[self::set($module, (string)$key)] = ['id' => self::set($module, (string)$key), 'label' => (string)$descriptor['label'], 'kind' => $choices !== null ? 'choice' : (resurrection_game_settings_textbox($descriptor) ? 'lines' : 'text'),
                    'help' => resurrection_module_settings_help($descriptor), 'options' => $options, 'set' => [$module, (string)$key], 'problem' => static function (string $value) use ($descriptor): string {
                        // The longest a text of the declared type can be is the type's own: the length a setting of the module's page has is another column's.
                        try { \Resurrection\Http\SettingDescriptor::value($descriptor, $value); return ''; }
                        catch (InvalidArgumentException) { return (string)resurrection_game_settings_why('', $descriptor, $value); }
                    }];
            }
        }
        return $boxes;
    }

    /**
     * What the modules' settings show: the stored value, or the one the module declares.
     * @return array<string, string>
     */
    private function has(): array {
        $shown = [];
        foreach ($this->modules ?? [] as $module => $entry) foreach (resurrection_game_settings_shown($entry['schema'], $entry['values']) as $key => $value) $shown[self::set($module, (string)$key)] = $value;
        return $shown;
    }

    /**
     * Every box of the form, the modules' settings after the thing's own.
     * @param array<string, mixed>|null $row
     * @return array<string, array<string, mixed>>
     */
    private function all(?array $row): array { return $this->boxes($row) + $this->sets(); }

    /**
     * What every box shows of a stored thing.
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function shows(array $row): array { return $this->stored($row) + $this->has(); }

    // What was sent --------------------------------------------------------------------------------------------------------------------------

    /**
     * What was sent for each box. A field the form doesn't have, or a box that is missing, is refused; a line break is one letter, whatever the
     * browser sends for it. $left are boxes the form had whose setting is gone since, and $came those it hadn't.
     * @param array<string, array<string, mixed>> $boxes
     * @param array<string, mixed>|null $row
     * @param list<string> $left
     * @param list<string> $came
     * @return array<string, string>
     */
    private function sent(array $boxes, ?array $row, array $left = [], array $came = []): array {
        $known = ['csrf_token', 'action_token', ...($this->hidden === '' ? [] : [$this->hidden]), ...array_keys($this->besides()), ...$this->presses(), ...array_keys($boxes), ...$left];
        if (array_diff(array_map('strval', array_keys($_POST)), $known) !== []) throw new InvalidArgumentException('Unexpected field.');
        $typed = [];
        foreach ($boxes as $name => $box) {
            if (isset($box['sent'])) { $typed[$name] = $box['sent']($_POST[$name] ?? null); continue; }
            if (!isset($_POST[$name]) && in_array($name, $came, true)) { $typed[$name] = $this->has()[$name]; continue; }
            if (!isset($_POST[$name]) && !empty($box['may'])) { $typed[$name] = $row === null ? (string)$box['cards'][0][0] : $this->stored($row)[$name]; continue; }
            if (!isset($_POST[$name])) throw new InvalidArgumentException('Missing field.');
            $value = \Resurrection\Http\Input::string($_POST, $name);
            $typed[$name] = $box['kind'] === 'lines' ? str_replace(["\r\n", "\r"], "\n", $value) : $value;
        }
        return $typed;
    }

    /**
     * What is wrong with each box: box => what to do. A module's setting is looked at only when it is another than the one it has.
     * @param array<string, array<string, mixed>> $boxes
     * @param array<string, string> $typed
     * @param array<string, mixed>|null $row
     * @return array<string, string>
     */
    private function wrong(array $boxes, array $typed, ?array $row): array {
        $wrong = [];
        $changed = $this->settings === '' ? [] : $this->changed($row, $typed);
        foreach ($boxes as $name => $box) {
            if (isset($box['set']) && !in_array($name, $changed, true)) continue;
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
     * The boxes that hold something else than what is stored: of a new thing every one, but of its modules' settings those that are not as the module
     * declares them. A box of one line gives a stored line break back as nothing.
     * @param array<string, mixed>|null $row
     * @param array<string, string> $typed
     * @return list<string>
     */
    private function changed(?array $row, array $typed): array {
        $sets = $this->sets();
        if ($row === null) return [...array_keys(array_diff_key($typed, $sets)), ...$this->others($sets, $this->has(), $typed)];
        return $this->others($this->boxes($row) + $sets, $this->shows($row), $typed);
    }

    /**
     * @param array<string, array<string, mixed>> $boxes
     * @param array<string, string> $stored
     * @param array<string, string> $typed
     * @return list<string>
     */
    private function others(array $boxes, array $stored, array $typed): array {
        $end = static fn (string $name): string => ($boxes[$name]['kind'] ?? '') === 'lines' ? "\n" : '';
        $same = static fn (string $name, string $value): string => (string)preg_replace('/\r\n?|\n/', $end($name), $value);
        return array_values(array_filter(array_keys($boxes), static fn (string $name): bool => $same($name, $typed[$name] ?? $stored[$name]) !== $same($name, $stored[$name])));
    }

    /**
     * The page around the form: 'title' is a new thing's, already translated, or 'name' a stored one's as it is stored; 'out' the way out, [label,
     * address], for a page that has one of its own; 'address' the page's own, where a later sign-in goes, and 'save' the form's; 'who' and 'note' are markup over the boxes, 'under'
     * markup after them, before the save, and 'foot' markup under the form. 'button' is what the save says, "Save" without it, 'beside' the bar's
     * other button, [label, the field it sends], and 'said' a few words beside them (resurrection_staff_save()).
     *
     * 'parts' are lines that open (maintenance task 81), each with its 'id', its 'name', 'said', what it holds now in a few words, and what is
     * 'in' it: its boxes, by their names, and markup between them, each [markup]. The first is open, and so is one with a box that needs looking at. The
     * modules' settings follow, a line for each module; 'open' is the module whose line is asked for.
     * @param array{title?: string, name?: string, out?: array{0: string, 1: string}, address: string, save: string, who?: string, note?: string, under?: string, foot?: string, button?: string, beside?: array{0: string, 1: string}, said?: string, parts?: list<array{id: string, name: string, said: string, in: list<string|array{0: string}>}>, open?: string} $page
     * @param array<string, mixed>|null $row
     * @param array<string, string> $values
     * @param array{wrong?: array<string, string>, stored?: array<string, string>, context?: string} $answer
     */
    final protected function form(array $page, ?array $row, array $values, array $answer): never {
        global $session, $REQUEST_URI;
        $wrong = $answer['wrong'] ?? [];
        $meanwhile = $answer['stored'] ?? null;
        $paper = resurrection_content_paper();
        if ($answer !== []) {
            if ($wrong !== [] || $meanwhile !== null) http_response_code($meanwhile === null ? 400 : 409);
            header('Cache-Control: no-store');
            // The page as it was typed is this request's alone. A later sign-in goes by the page's own address, where it is one a player can come back to.
            if (!$paper && \Resurrection\Security\NavigationState::validRestorePage($page['address'])) $session['user']['restorepage'] = $REQUEST_URI = $page['address'];
        }
        if ($this->modules === null) $this->beside($row === null ? 0 : (int)$row[$this->column], null);
        $boxes = $this->all($row);
        $values += $this->has();
        if (isset($page['name'])) resurrection_staff_name_header('%s', $page['name']);
        elseif ($paper) paper_header($page['title'] ?? '');
        else page_header($page['title'] ?? '');
        resurrection_editor_frame();
        if (isset($page['out'])) resurrection_editor_way_out($page['out'][1], $page['out'][0]);
        addnav('', $page['address']);
        addnav('', $page['save']);
        // What is told at the top stands in the page's order.
        $stands = array_filter(array_merge([], ...array_column($page['parts'] ?? [], 'in')), 'is_string');
        $links = static fn (array $names): array => array_map(static fn (string $name): array => [(string)$boxes[$name]['label'], (string)($boxes[$name]['cards'][0][1] ?? $boxes[$name]['id'])], [...array_intersect($stands, $names), ...array_diff($names, $stands)]);
        if ($wrong !== []) rawoutput(resurrection_staff_refused((string)translate_inline('Nothing was saved. Look at:'), $links(array_keys($wrong))));
        if ($meanwhile !== null && $this->gone !== [] && $meanwhile === []) {
            rawoutput(resurrection_staff_refused($this->went() . ' ' . translate_inline('Nothing was saved. Save again to keep the rest.')));
        } elseif ($meanwhile !== null && $row === null) {
            rawoutput(resurrection_staff_refused((string)translate_inline('What a module has to set here changed since you opened this. Nothing was saved. Look it over and save again.')));
        } elseif ($meanwhile !== null) {
            rawoutput(resurrection_staff_refused(($this->gone === [] ? '' : $this->went() . ' ') . ($meanwhile === [] ? translate_inline("Somebody else changed this since you opened it. Nothing was saved. What you typed is what's stored now.")
                : translate_inline("Somebody else changed this since you opened it. Nothing was saved. What's stored now stands beside each box that differs. Save again to put yours in its place:")), $links(array_keys($meanwhile))));
        }
        $id = $row === null ? 0 : (int)$row[$this->column];
        // The browser checks nothing: the save does, and says why beside each box.
        $out = ($page['who'] ?? '') . ($page['note'] ?? '') . '<form method="POST" action="' . resurrection_admin_text($page['save']) . '" class="rz-seditor" novalidate>'
            . resurrection_action_fields($this->scope . '-edit-' . $id, $answer['context'] ?? $this->context($row))
            . ($this->hidden === '' ? '' : '<input type="hidden" name="' . resurrection_admin_text($this->hidden) . '" value="' . $id . '">');
        foreach ($this->besides() as $name => $value) $out .= '<input type="hidden" name="' . resurrection_admin_text($name) . '" value="' . resurrection_admin_text($value) . '">';
        $line = fn (string $name): string => $this->line($name, $boxes[$name], $values[$name], $wrong[$name] ?? '', isset($meanwhile[$name]) ? (string)sprintf_translate('Stored now: %s', $this->words($boxes[$name], $meanwhile[$name])) : '');
        if (!isset($page['parts'])) foreach ($boxes as $name => $box) if (!isset($box['set'])) $out .= $line($name);
        $first = isset($page['parts'][0]) ? $page['parts'][0]['id'] : '';
        foreach ([...($page['parts'] ?? []), ...$this->folds($values)] as $part) {
            $names = array_filter($part['in'], 'is_string');
            $look = count(array_intersect_key($wrong, array_flip($names)));
            $out .= resurrection_staff_fold($part['name'], $look === 0 ? $part['said'] : (string)($look === 1 ? translate_inline('1 thing to look at') : sprintf_translate('%s things to look at', $look)),
                implode('', array_map(static fn (string|array $in): string => is_string($in) ? $line($in) : $in[0], $part['in'])),
                $part['id'] === $first || $part['id'] === 'module-' . ($page['open'] ?? '') || $look > 0 || array_intersect_key($meanwhile ?? [], array_flip($names)) !== [], $part['id']);
        }
        rawoutput($out . ($page['under'] ?? '') . resurrection_staff_save($page['button'] ?? (string)translate_inline('Save'), '', $page['beside'] ?? null, null, $page['said'] ?? '') . '</form>' . ($page['foot'] ?? ''));
        if ($paper) paper_footer();
        page_footer();
        exit;
    }

    /** What went of the modules since the form was made. */
    private function went(): string {
        return (string)(count($this->gone) === 1 ? sprintf_translate("What %s had to set isn't all here any more, and what was typed for it isn't either.", $this->gone[0])
            : sprintf_translate("What %s had to set isn't all here any more, and what was typed for them isn't either.", implode(', ', $this->gone)));
    }

    /**
     * A line for each module, with what it has to set for this thing.
     * @param array<string, string> $values
     * @return list<array{id: string, name: string, said: string, in: list<string|array{0: string}>}>
     */
    private function folds(array $values): array {
        $folds = [];
        foreach ($this->modules ?? [] as $module => $entry) {
            $in = [];
            if (!$entry['on'] && $entry['closed'] === '') $in[] = [resurrection_staff_note((string)translate_inline("This module is turned off. What you set here counts once it's on."))];
            if ($entry['closed'] !== '') $in[] = [resurrection_staff_note($entry['closed'])];
            foreach ($entry['items'] as ['kind' => $kind, 'key' => $key, 'text' => $text]) {
                $in[] = match ($kind) {
                    'heading' => [resurrection_staff_heading((string)translate_inline($text))],
                    'note' => [resurrection_staff_note((string)translate_inline($text))],
                    default => self::set($module, $key),
                };
            }
            $folds[] = ['id' => 'module-' . $module, 'name' => $entry['name'], 'said' => $this->told($module, $entry, $values), 'in' => $in];
        }
        return $folds;
    }

    /**
     * What a module has for this thing, in its own words: each of its settings that is another than the module declares, two at most and how many more, or the
     * only one it has.
     * @param array{name: string, on: bool, closed: string, items: list<array{kind: string, key: string, text: string}>, schema: array<string, array<string, mixed>>, values: array<string, string>} $entry
     * @param array<string, string> $values
     */
    private function told(string $module, array $entry, array $values): string {
        $off = $entry['on'] ? '' : (string)translate_inline('Turned off');
        if ($entry['closed'] !== '') return $entry['on'] ? (string)translate_inline("Can't be shown here") : $off;
        $said = [];
        $comes = resurrection_game_settings_shown($entry['schema'], []);
        foreach ($entry['schema'] as $key => $descriptor) {
            $value = $values[self::set($module, (string)$key)] ?? '';
            if ($value === $comes[$key] && count($entry['schema']) > 1) continue;
            $words = resurrection_staff_first_words((string)translate_inline(resurrection_game_settings_display($descriptor, $value)), 40);
            $said[] = $descriptor['label'] . (preg_match('/[?!:.]\z/', $descriptor['label']) === 1 ? ' ' : ': ') . ($value === '' ? (string)translate_inline('nothing') : $words);
        }
        $more = count($said) - 2;
        if ($more > 0) $said = [...array_slice($said, 0, 2), (string)sprintf_translate('and %s more', $more)];
        if ($said === []) $said = [(string)translate_inline('Nothing set')];
        return implode('. ', $off === '' ? $said : [$off, ...$said]);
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
        if (isset($box['drawn'])) return $box['drawn']($value, $wrong, $why);
        if ($box['kind'] === 'kinds') {
            return resurrection_staff_fold($box['label'], $this->words($box, $value), resurrection_staff_kinds($box['label'], $name, $box['cards'], $value, $wrong, $why), $wrong !== '' || $why !== '');
        }
        $line = ['id' => $box['id'], 'name' => $name, 'label' => $box['label'], 'help' => $box['help'] ?? '', 'value' => $value, 'wrong' => $wrong, 'why' => $why] + ($why === '' ? [] : ['class' => 'rz-schanged']);
        return match ($box['kind']) {
            'choice' => resurrection_staff_choice($line + ['options' => $box['options']]),
            'lines' => resurrection_staff_lines(isset($box['rows']) ? ['class' => trim('rz-sfield-wide ' . ($line['class'] ?? ''))] + $line : $line, $box['rows'] ?? 3),
            default => resurrection_staff_box($line),
        };
    }
}
