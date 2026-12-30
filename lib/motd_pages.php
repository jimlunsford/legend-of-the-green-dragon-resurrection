<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The staff's own pages of the Message of the Day (motd.php), maintenance task 82b (docs/UI-DESIGN-SPEC.md, "A message" and "A poll"): writing a message,
 * changing one, writing a poll, and the question before either is deleted. They are the editors' (lib/editor_pages.php) on a paper, since the Message of the Day
 * opens from any page, a fight too, and keeps the links of the page that was left. The list, a vote and the talk are lib/motd.php's.
 */

require_once __DIR__ . '/editor_pages.php';
require_once __DIR__ . '/motd.php';

/** The way back to the list from a press that is refused, and what the list is called there. */
const RESURRECTION_MOTD_WAY = ['Back to the Message of the Day', 'motd.php'];
const RESURRECTION_MOTD_NAME = 'the Message of the Day';
/** motd.motdtitle is a varchar(200), and motd.motdbody a TEXT column. */
const RESURRECTION_MOTD_TITLE_LENGTH = 200;
const RESURRECTION_MOTD_BYTES = 65535;
/** The boxes for a poll's answers: as many to begin with, and as many more for each "More Answers". */
const RESURRECTION_POLL_BOXES = 5;

/** One of the staff's pages, by its op ('add', 'addpoll' or 'del'), for staff with the flag for messages (motd.php asks). */
function resurrection_motd_staff(string $op): never {
    resurrection_content_paper(true);
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    if ($op === 'del') resurrection_motd_delete();
    if ($op === 'addpoll') {
        $poll = new ResurrectionMotdPoll();
        if ($post) $poll->save();
        $poll->add();
    }
    try {
        $id = resurrection_content_id($_GET, 'id', true);
        $row = $id === 0 ? null : resurrection_content_row('motd', 'motditem', $id);
    } catch (Throwable $error) { resurrection_content_failure($error, RESURRECTION_MOTD_NAME, RESURRECTION_MOTD_WAY); }
    if ($row !== null && (int)$row['motdtype'] !== 0) resurrection_content_refuse(400, 'Polls cannot be edited.', "A poll can't be changed once it's up. Nothing was changed.", RESURRECTION_MOTD_WAY);
    $message = new ResurrectionMotdMessage();
    if ($post) $message->save();
    if ($id === 0) $message->add();
    $message->open($id);
}

/** "Message" and "Poll", at the top of either's page. */
function resurrection_motd_picks(bool $poll): string {
    return resurrection_staff_picks((string)translate_inline('What to write'), [[(string)translate_inline('Message'), 'motd.php?op=add', !$poll], [(string)translate_inline('Poll'), 'motd.php?op=addpoll', $poll]]);
}

/** The kept copies of the list go once something on it changed, a month's too. */
function resurrection_motd_changed(): void {
    foreach (['motd', 'lastmotd', 'motddate'] as $name) invalidatedatacache($name);
    massinvalidate('motd-');
}

/** What is said of a box for words that has none. */
function resurrection_motd_wordless(): string { return (string)translate_inline('Give it words. Spaces and color codes alone are none.'); }

/** Delete, of a message or a poll: the question, then the list. A poll's votes go with it. */
function resurrection_motd_delete(): never {
    $name = '';
    $id = 0;
    resurrection_content_delete('motd', 'motditem', 'id', 'motd', RESURRECTION_MOTD_NAME, static function (array $row, array $intent) use (&$name, &$id): void {
        $id = (int)$row['motditem'];
        $name = resurrection_editor_name($row['motdtitle']);
        $poll = (int)$row['motdtype'] === 1;
        // The one answer the question has goes on to the delete; the question, and the refusal of any other answer, are papers.
        if (($_POST['confirmed'] ?? null) !== '1') {
            paper_header('Message of the Day');
            resurrection_editor_frame();
            resurrection_editor_way_out('motd.php', 'Messages');
        }
        resurrection_staff_question("motd.php?op=del&id=$id", 'Message of the Day', (string)($poll ? translate_inline('Delete This Poll?') : translate_inline('Delete This Message?')), $name,
            [(string)($poll ? translate_inline('It is deleted for good, with its answers and its votes: players no longer see it or its results in the Message of the Day.')
                : translate_inline('It is deleted for good: players no longer see it in the Message of the Day.'))],
            (string)($poll ? translate_inline('Delete the poll') : translate_inline('Delete the message')), 'motd.php', $intent, [], true);
    }, RESURRECTION_MOTD_WAY, static function (array $row): void {
        if ((int)$row['motdtype'] === 1) db_query('DELETE FROM ' . db_prefix('pollresults') . ' WHERE motditem=?', true, [$row['motditem']]);
    });
    resurrection_motd_changed();
    invalidatedatacache("poll-$id");
    resurrection_editor_done((string)sprintf_translate('Deleted: %s', $name), 'motd.php');
}

/** A message's page, a new one's, and what a save writes. */
final class ResurrectionMotdMessage extends ResurrectionEditor {
    /** Whether "See It First" was pressed. */
    private bool $seen = false;

    public function __construct() { parent::__construct('motd', 'motditem', 'motd', RESURRECTION_MOTD_NAME, RESURRECTION_MOTD_WAY, ''); }

    /** A new message's page. */
    public function add(): never { $this->draw(null, ['subject' => '', 'body' => '']); }

    protected function boxes(?array $row): array {
        $boxes = ['subject' => ['id' => 'motd-subject', 'label' => (string)translate_inline('Title'), 'kind' => 'text', 'nameless' => resurrection_motd_wordless(), 'most' => RESURRECTION_MOTD_TITLE_LENGTH],
            'body' => ['id' => 'motd-body', 'label' => (string)translate_inline('What it says'), 'kind' => 'lines', 'rows' => 6, 'nameless' => resurrection_motd_wordless(), 'problem' => resurrection_editor_bytes(RESURRECTION_MOTD_BYTES),
                'help' => (string)translate_inline('Message of the Day carries a mark for every player until they read it.')]];
        if ($row === null) return $boxes;
        return $boxes + ['changeauthor' => $this->tick('changeauthor', (string)translate_inline('Put my name on it'), ''),
            'changedate' => $this->tick('changedate', (string)translate_inline("Put today's date on it"), $this->marks((int)$row['motditem']))];
    }

    /** What a new date does: the header's mark goes by the date of the message that was written last (resurrection_motd_mark(), lib/pageparts.php), and by no other's. */
    private function marks(int $id): string {
        $last = (int)(db_query('SELECT MAX(motditem) AS last FROM ' . db_prefix('motd'))[0]['last'] ?? 0);
        return (string)($id === $last ? translate_inline('Every player gets the mark again.') : translate_inline('It goes to the top of the list. Nobody gets the mark again.'));
    }

    /**
     * A tick on what the save does too: its words and a quiet line, all of it the box's label.
     * @return array<string, mixed>
     */
    private function tick(string $name, string $words, string $line): array {
        return ['id' => "motd-$name", 'label' => $words, 'kind' => 'tick', 'apart' => true, 'sent' => static function (mixed $sent): string {
            if ($sent !== null && $sent !== '1') throw new InvalidArgumentException('Not a tick.');
            return (string)$sent;
        }, 'drawn' => static fn (string $value): string => "<div class='rz-sticks rz-stick'><label><input type='checkbox' name='$name' id='motd-$name' value='1'" . ($value === '1' ? ' checked' : '') . '><span>' . resurrection_admin_text($words)
            . ($line === '' ? '' : ' <small>' . resurrection_admin_text($line) . '</small>') . '</span></label></div>'];
    }

    protected function stored(array $row): array { return ['subject' => (string)$row['motdtitle'], 'body' => (string)$row['motdbody'], 'changeauthor' => '', 'changedate' => '']; }

    protected function presses(): array { return ['preview']; }

    protected function pressed(array $typed, array $wrong): bool { return $this->seen = isset($_POST['preview']) && $wrong === []; }

    protected function write(?array $row, array $typed, array $changed): string {
        global $session;
        $now = date('Y-m-d H:i:s');
        $me = (int)$session['user']['acctid'];
        $name = resurrection_editor_name($typed['subject']);
        if ($row === null) {
            db_query('INSERT INTO ' . db_prefix('motd') . ' (motdtitle,motdbody,motddate,motdauthor) VALUES (?,?,?,?)', true, [$typed['subject'], $typed['body'], $now, $me]);
            return (string)sprintf_translate('Posted: %s', $name);
        }
        $values = array_intersect_key(['subject' => $typed['subject'], 'body' => $typed['body'], 'changeauthor' => $me, 'changedate' => $now], array_flip($changed))
            + ['subject' => $row['motdtitle'], 'body' => $row['motdbody'], 'changeauthor' => $row['motdauthor'], 'changedate' => $row['motddate']];
        db_query('UPDATE ' . db_prefix('motd') . ' SET motdtitle=?,motdbody=?,motdauthor=?,motddate=? WHERE motditem=?', true, [$values['subject'], $values['body'], $values['changeauthor'], $values['changedate'], $row['motditem']]);
        return (string)sprintf_translate('Saved: %s', $name);
    }

    protected function after(int $id): void { resurrection_motd_changed(); }

    protected function landed(array $typed): string { return 'motd.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        global $session;
        $author = $row === null ? '' : (string)(db_query('SELECT name FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$row['motdauthor']])[0]['name'] ?? '');
        if ($author === '') $author = RESURRECTION_MOTD_STAFF;
        $who = $row === null ? resurrection_motd_picks(false) : resurrection_motd_meta($author, $row['motddate']);
        if ($this->seen) {
            $who .= "<div class='rz-motd-seen' role='status'>" . resurrection_motd_item_shown($values['subject'], $values['body'], $row === null || ($values['changeauthor'] ?? '') === '1' ? (string)$session['user']['name'] : $author,
                $row === null || ($values['changedate'] ?? '') === '1' ? date('Y-m-d H:i:s') : (string)$row['motddate']) . '</div>';
        }
        $address = 'motd.php?op=add' . ($row === null ? '' : '&id=' . (int)$row['motditem']);
        resurrection_motd_read();
        $this->form(['title' => $row === null ? 'Write a Message' : 'Change a Message', 'out' => ['Messages', 'motd.php'], 'address' => $address, 'save' => $address, 'who' => $who,
            'button' => (string)($row === null ? translate_inline('Post It') : translate_inline('Save')), 'beside' => [(string)translate_inline('See It First'), 'preview']], $row, $values, $answer);
    }
}

/** A new poll's page, and what a save writes. A poll that is up is never changed, so there is no other. */
final class ResurrectionMotdPoll extends ResurrectionEditor {
    /** How many boxes there are for the answers. */
    private int $room = RESURRECTION_POLL_BOXES;

    public function __construct() { parent::__construct('motd', 'motditem', 'motd-poll', RESURRECTION_MOTD_NAME, RESURRECTION_MOTD_WAY, ''); }

    /** A new poll's page. */
    public function add(): never { $this->draw(null, ['subject' => '', 'body' => '', 'opt' => '']); }

    protected function asked(): int { return 0; }

    protected function boxes(?array $row): array {
        return ['subject' => ['id' => 'motd-poll-subject', 'label' => (string)translate_inline('The question'), 'kind' => 'text', 'nameless' => resurrection_motd_wordless(), 'most' => RESURRECTION_MOTD_TITLE_LENGTH],
            'body' => ['id' => 'motd-poll-body', 'label' => (string)translate_inline('More about it'), 'kind' => 'lines', 'help' => (string)translate_inline('You can leave this empty.'), 'problem' => resurrection_editor_bytes(RESURRECTION_MOTD_BYTES)],
            // The answers are one value, a line each: a box of one line has no line break of its own.
            'opt' => ['id' => 'motd-poll-opt-1', 'label' => (string)translate_inline('The answers'), 'kind' => 'answers', 'sent' => $this->answers(...), 'drawn' => $this->fields(...), 'problem' => static fn (string $value): string =>
                count(array_filter(self::worded($value), static fn (string $answer): bool => $answer !== '')) >= 2 ? '' : (string)translate_inline('Give it two answers with words. Spaces and color codes alone are none.')]];
    }

    /**
     * The answers as they came, a line each, and with them how many boxes the page had.
     * @throws InvalidArgumentException
     */
    private function answers(mixed $sent): string {
        if (!is_array($sent) || !array_is_list($sent) || count($sent) > \Resurrection\Security\MotdPoll::MAX_OPTIONS || array_filter($sent, 'is_string') !== $sent) throw new InvalidArgumentException('Invalid answers.');
        $this->room = max(RESURRECTION_POLL_BOXES, count($sent));
        return implode("\n", array_map(static fn (string $answer): string => str_replace(["\r\n", "\r", "\n"], ' ', $answer), $sent));
    }

    /**
     * The answers one by one, each without words as nothing: the list shows none of those.
     * @return list<string>
     */
    private static function worded(string $value): array {
        return array_map(static fn (string $answer): string => resurrection_editor_named($answer) ? $answer : '', explode("\n", $value));
    }

    /** The answers' numbered boxes, and the button for more of them, which leads to the first new one. */
    private function fields(string $value, string $wrong, string $why): string {
        $answers = explode("\n", $value);
        $out = '';
        for ($n = 1; $n <= $this->room; $n++) {
            $out .= "<label for='motd-poll-opt-$n'>$n</label><input type='text' name='opt[]' id='motd-poll-opt-$n' value=\"" . resurrection_admin_text($answers[$n - 1] ?? '') . '"' . ($wrong === '' ? '' : " aria-invalid='true'") . '>';
        }
        $more = $this->room >= \Resurrection\Security\MotdPoll::MAX_OPTIONS ? '' : "<button type='submit' class='button' name='more' value='1' formaction='motd.php?op=addpoll#motd-poll-opt-" . ($this->room + 1) . "'>" . resurrection_admin_text((string)translate_inline('More Answers')) . '</button>';
        return "<div class='rz-sanswers" . ($wrong === '' ? '' : ' rz-badfield') . "'><fieldset class='rz-links' aria-describedby='motd-poll-opt-help" . ($wrong === '' ? '' : ' motd-poll-opt-wrong') . "'><legend>" . resurrection_admin_text((string)translate_inline('The answers')) . '</legend>'
            . "<p class='rz-help' id='motd-poll-opt-help'>" . resurrection_admin_text((string)translate_inline("Two or more. Empty ones don't show.")) . '</p>' . $out . '</fieldset>'
            . ($wrong === '' ? '' : "<p class='rz-set-refused' id='motd-poll-opt-wrong'>" . resurrection_admin_text($wrong) . '</p>') . $more . '</div>';
    }

    /**
     * What is stored of a poll as 1.1.2 stored it: with the slashes of magic quotes, which the list takes off again (src/Security/MotdPoll.php).
     * @param array<string, string> $typed
     */
    private function encoded(array $typed): string {
        return \Resurrection\Security\MotdPoll::encode(['body' => addslashes($typed['body']), 'opt' => array_map('addslashes', self::worded($typed['opt']))]);
    }

    protected function together(array $typed, ?array $row): array {
        try { $this->encoded($typed); }
        catch (DomainException) {
            return [strlen($typed['body']) > strlen($typed['opt']) ? 'body' : 'opt' => (string)sprintf_translate('Too long. This and the answers hold %s bytes in all, with a few for each answer.', number_format(RESURRECTION_MOTD_BYTES))];
        }
        return [];
    }

    protected function stored(array $row): array { throw new LogicException('A poll is never opened again.'); }

    protected function presses(): array { return ['more']; }

    protected function pressed(array $typed, array $wrong): bool {
        if (!isset($_POST['more'])) return false;
        $this->room = min(\Resurrection\Security\MotdPoll::MAX_OPTIONS, $this->room + RESURRECTION_POLL_BOXES);
        return true;
    }

    protected function write(?array $row, array $typed, array $changed): string {
        global $session;
        db_query('INSERT INTO ' . db_prefix('motd') . ' (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,?,1,?)', true, [$typed['subject'], $this->encoded($typed), date('Y-m-d H:i:s'), (int)$session['user']['acctid']]);
        return (string)sprintf_translate('Posted: %s', resurrection_editor_name($typed['subject']));
    }

    protected function after(int $id): void { resurrection_motd_changed(); }

    protected function landed(array $typed): string { return 'motd.php'; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        resurrection_motd_read();
        $this->form(['title' => 'Write a Poll', 'out' => ['Messages', 'motd.php'], 'address' => 'motd.php?op=addpoll', 'save' => 'motd.php?op=addpoll', 'who' => resurrection_motd_picks(true),
            'button' => (string)translate_inline('Post It'), 'said' => (string)translate_inline("A poll can't be changed once it's up")], null, $values, $answer);
    }
}
