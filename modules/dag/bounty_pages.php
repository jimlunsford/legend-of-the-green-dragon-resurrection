<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Bounties (runmodule.php?module=dag&manage=true), the staff's page of Dag Durnick's bounties since maintenance task 82b (docs/UI-DESIGN-SPEC.md,
 * "Bounties"): the bounties with one find for all of them, "Set One Yourself", "Close" and "Tidy Up". Until then "Dag's Bounty Lists", two tables in eight
 * orders. The form is an editor's (lib/editor_pages.php). The players' page is table.php's, and a bounty's payment security.php's.
 */

require_once __DIR__ . '/../../lib/editor_pages.php';
require_once __DIR__ . '/../../lib/account_list.php';
require_once __DIR__ . '/security.php';

/** The page. "admin=true" is in its address since 1.1.2, where it opened the page of a module that was off; it opens none now (runmodule.php). */
const DAG_BOUNTIES_ADDRESS = 'runmodule.php?module=dag&manage=true&admin=true';
const DAG_BOUNTIES_NAME = 'the bounties';
/** Bounties a page. */
const DAG_BOUNTIES_PAGE = 25;
/** No name holds more letters than accounts.name does, so one more finds as little as any number. */
const DAG_BOUNTIES_FIND_LENGTH = 61;
/** The three lists, by the type their addresses have had since 1.1.2. */
const DAG_BOUNTIES_LISTS = ['2' => 'Open', '3' => 'Closed', '1' => 'All'];

/**
 * Which list an address or the find is for: 'type', one of DAG_BOUNTIES_LISTS; 'q', whose bounties; and the page.
 * @param array<string, mixed> $from
 * @return array{type: string, q: string, page: int}
 * @throws InvalidArgumentException
 */
function dag_bounties_asked(array $from): array {
    $q = \Resurrection\Http\Input::string($from, 'q');
    if (strlen($q) > RESURRECTION_TAUNT_BYTES || preg_match('//u', $q) !== 1 || str_contains($q, "\0")) throw new InvalidArgumentException('Invalid find.');
    return ['type' => ($from['type'] ?? '') === '' ? '2' : \Resurrection\Http\Input::choice($from, 'type', array_map('strval', array_keys(DAG_BOUNTIES_LISTS)), '2'), 'q' => mb_substr(trim($q), 0, DAG_BOUNTIES_FIND_LENGTH, 'UTF-8'),
        'page' => min(RESURRECTION_CONTENT_MAX_LEVEL, \Resurrection\Http\Input::integer($from, 'page', 1, 1))];
}

/**
 * An address of the page: a list's own, or, with $op, a press that comes back to it. The open ones are what an address without a list means.
 * @param array{type: string, q: string, page: int} $list
 * @param array<string, string|int> $words
 */
function dag_bounties_address(array $list, string $op = 'viewbounties', array $words = []): string {
    if ($op === 'viewbounties' && $list['type'] === '2' && $list['q'] === '' && $list['page'] === 1) return DAG_BOUNTIES_ADDRESS;
    return 'runmodule.php?module=dag&manage=true&op=' . $op . '&' . http_build_query($words + ($op !== 'viewbounties' && $list['type'] === '2' ? [] : ['type' => $list['type']]) + ($list['q'] === '' ? [] : ['q' => $list['q']]) + ($list['page'] === 1 ? [] : ['page' => $list['page']]) + ['admin' => 'true'], '', '&', PHP_QUERY_RFC3986);
}

/**
 * The way back to a list, or to the page where its address is none a player can come back to.
 * @param array{type: string, q: string, page: int}|null $list
 * @return array{0: string, 1: string}
 */
function dag_bounties_way(?array $list): array {
    $address = $list === null ? DAG_BOUNTIES_ADDRESS : dag_bounties_address($list);
    return ['Back to Bounties', \Resurrection\Security\NavigationState::validRestorePage($address) ? $address : DAG_BOUNTIES_ADDRESS];
}

/** The staff's page and its presses. */
function dag_manage(): never {
    check_su_access(SU_EDIT_USERS);
    require_once __DIR__ . '/../../lib/superusernav.php';
    superusernav();
    $list = null;
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    try {
        $op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'bounties', 'viewbounties', 'addbounty', 'cleanup', 'closebounty'], '');
        // The find's own address, which it has had since 1.1.2; the orders some addresses still carry say nothing any more.
        $find = $op === 'viewbounties' && ($_GET['type'] ?? null) === 'search';
        $list = dag_bounties_asked($find ? [] : $_GET);
        if ($find && $post) {
            resurrection_content_fields(['q', 'show']);
            $list = dag_bounties_asked(['q' => $_POST['q'] ?? '', 'type' => $_POST['show'] ?? '2']);
        }
    } catch (InvalidArgumentException $error) { resurrection_content_failure($error, DAG_BOUNTIES_NAME, dag_bounties_way($list)); }
    if ($find && $post) resurrection_done_go(dag_bounties_address($list));
    if ($op === 'cleanup') dag_bounties_clear($list);
    if ($op === 'closebounty') dag_bounty_close($list);
    $editor = new DagBountyEditor($list);
    if ($op === 'addbounty') $editor->save();
    $editor->add();
}

// ---------------------------------------------------------------------------------------------------------------------
// The list.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The numbers of the bounties a list has, the newest first. What is looked for are the letters of a name in their order, in who a bounty is on, who set it and
 * who won it alike, as the three boxes of before did; a name nobody has finds nothing, and never the Green Dragon's, who has no account.
 * @param array{type: string, q: string, page: int} $list
 * @return list<int>
 */
function dag_bounties_found(array $list): array {
    $status = ['1' => 'any', '2' => '0', '3' => '1'][$list['type']];
    $name = dag_name_pattern($list['q']);
    return array_map('intval', array_column(db_query('SELECT bountyid FROM ' . db_prefix('bounty') . " WHERE (?='any' OR status=?) AND (?=''
        OR target IN (SELECT acctid FROM " . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!')
        OR setter IN (SELECT acctid FROM " . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!')
        OR winner IN (SELECT acctid FROM " . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!')) ORDER BY bountyid DESC", true, [$status, $status === 'any' ? 0 : (int)$status, $list['q'], $name, $name, $name]), 'bountyid'));
}

/** Whether, and when, a day stands in a row: "today", "yesterday", "3 days ago". */
function dag_bounty_day(mixed $stored, int $now): string {
    return $stored === null || strtotime((string)$stored) === false ? '' : resurrection_account_last_on((string)$stored, $now);
}

/** From when on a bounty that a player set counts, while its hour is still to come: "It counts from 4:12 pm today."; '' for any other. */
function dag_bounty_counts(mixed $stored, int $now): string {
    $when = strtotime((string)$stored);
    if ($when === false || $when <= $now) return '';
    return (string)sprintf_translate(date('Y-m-d', $when) === date('Y-m-d', $now) ? 'It counts from %s today.' : 'It counts from %s tomorrow.', date('g:i a', $when));
}

/**
 * The page's rows. A closed one has no button.
 * @param array{type: string, q: string, page: int} $list
 * @param list<array<string, mixed>> $bounties
 */
function dag_bounty_rows(array $list, array $bounties): string {
    if ($bounties === []) return '';
    $ids = [];
    foreach ($bounties as $row) foreach (['target', 'setter', 'winner'] as $who) if ((int)$row[$who] > 0) $ids[(int)$row[$who]] = (int)$row[$who];
    $players = $sums = [];
    foreach (db_query('SELECT acctid,name,race FROM ' . db_prefix('accounts') . ' WHERE FIND_IN_SET(acctid,?)>0', true, [implode(',', $ids)]) as $row) $players[(int)$row['acctid']] = $row;
    foreach (db_query('SELECT target,COUNT(*) AS n,SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND FIND_IN_SET(target,?)>0 GROUP BY target', true, [implode(',', array_unique(array_column($bounties, 'target')))]) as $row) $sums[(int)$row['target']] = $row;
    $targets = array_intersect_key($players, array_flip(array_map('intval', array_column($bounties, 'target'))));
    $portraits = resurrection_account_portraits(array_values($targets));
    $now = time();
    $rows = [];
    foreach ($bounties as $row) {
        $id = (int)$row['bountyid'];
        $target = (int)$row['target'];
        $open = (int)$row['status'] === 0;
        $name = resurrection_staff_begins(dag_bounty_who($target, $players));
        $counts = $open ? dag_bounty_counts($row['setdate'], $now) : '';
        $set = dag_bounty_day($row['setdate'], $now);
        $setter = dag_bounty_who((int)$row['setter'], $players);
        $line = [sprintf_translate('%s gold.', number_format((int)$row['amount'])), $counts !== '' || $set === '' ? sprintf_translate('Set by %s.', $setter) : sprintf_translate('Set by %s, %s.', $setter, $set)];
        if ($counts !== '') $line[] = $counts;
        if (!$open) {
            $closed = dag_bounty_day($row['windate'], $now);
            $winner = (int)$row['winner'];
            if ($winner !== 0) $line[] = $closed === '' ? sprintf_translate('Won by %s.', dag_bounty_who($winner, $players)) : sprintf_translate('Won by %s, %s.', dag_bounty_who($winner, $players), $closed);
            else $line[] = $closed === '' ? translate_inline('Nobody won it.') : sprintf_translate('Nobody won it. It was closed %s.', $closed);
        }
        $lines = [implode(' ', $line)];
        if ($open && (int)($sums[$target]['n'] ?? 0) > 1) $lines[] = (string)sprintf_translate('%s gold on them in all', number_format((int)$sums[$target]['total']));
        $rows[] = resurrection_staff_row(['picture' => $portraits[$target] ?? resurrection_mail_no_picture(), 'name' => $name, 'line' => $lines]
            + ($open ? ['act' => resurrection_staff_press((string)translate_inline('Close'), dag_bounties_address($list, 'closebounty', ['id' => $id]), resurrection_action_fields('dag-bounty-close-' . $id, resurrection_content_context('close', $row)), $name)] : []));
    }
    return resurrection_staff_rows($rows);
}

/**
 * Who set, has or won a bounty, by name; the Green Dragon has no account, and a player who is gone no name.
 * @param array<int, array<string, mixed>> $players
 */
function dag_bounty_who(int $account, array $players): string {
    if ($account === 0) return (string)translate_inline('the Green Dragon');
    return isset($players[$account]) ? resurrection_editor_name($players[$account]['name']) : (string)translate_inline('a deleted player');
}

/**
 * The find, what it found and the rows with their pages.
 * @param array{type: string, q: string, page: int} $list
 */
function dag_bounties_list(array $list): string {
    $found = dag_bounties_found($list);
    $total = count($found);
    $pages = max(1, (int)ceil($total / DAG_BOUNTIES_PAGE));
    // A page past the last, where the last row of one was closed, is the last.
    $list['page'] = min($list['page'], $pages);
    $bounties = db_query('SELECT * FROM ' . db_prefix('bounty') . ' WHERE FIND_IN_SET(bountyid,?)>0 ORDER BY bountyid DESC', true, [implode(',', array_slice($found, ($list['page'] - 1) * DAG_BOUNTIES_PAGE, DAG_BOUNTIES_PAGE))]);
    $options = [];
    foreach (DAG_BOUNTIES_LISTS as $type => $words) $options[] = [(string)$type, (string)translate_inline($words)];
    $q = $list['q'];
    $out = resurrection_staff_find('runmodule.php?module=dag&manage=true&op=viewbounties&type=search&admin=true', ['post' => true,
        'box' => ['name' => 'q', 'label' => (string)translate_inline('Target, who set it or who won it'), 'value' => $q, 'most' => DAG_BOUNTIES_FIND_LENGTH - 1],
        'choice' => ['name' => 'show', 'label' => (string)translate_inline('Show'), 'options' => $options, 'chosen' => $list['type']],
        'button' => (string)translate_inline('Find'), 'clear' => $q === '' ? null : [(string)translate_inline('Clear'), dag_bounties_address(['type' => $list['type'], 'q' => '', 'page' => 1])]]);
    if ($q !== '') {
        $said = match ($list['type']) { '2' => ['No open bounty', '1 open bounty', '%s open bounties'], '3' => ['No closed bounty', '1 closed bounty', '%s closed bounties'], default => ['No bounty', '1 bounty', '%s bounties'] };
        $count = $total === 0 ? translate_inline($said[0]) : ($total === 1 ? translate_inline($said[1]) : sprintf_translate($said[2], number_format($total)));
        $out .= resurrection_staff_note((string)sprintf_translate($total === 1 || $total === 0 ? '%s fits "%s".' : '%s fit "%s".', $count, $q));
    } elseif ($total === 0) $out .= resurrection_staff_note((string)match ($list['type']) { '2' => translate_inline('No bounty is open.'), '3' => translate_inline('No bounty is closed.'), default => translate_inline('There are no bounties.') });
    return $out . dag_bounty_rows($list, $bounties) . resurrection_admin_pager($list['page'], $pages, static fn (int $n): string => dag_bounties_address(['page' => $n] + $list), (string)translate_inline('Pages of bounties'));
}

// ---------------------------------------------------------------------------------------------------------------------
// Closing one, and tidying up.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * "Close": the question, then the list as it was.
 * @param array{type: string, q: string, page: int} $list
 */
function dag_bounty_close(array $list): never {
    $way = dag_bounties_way($list);
    resurrection_content_require_form(DAG_BOUNTIES_NAME, $way);
    try {
        resurrection_content_fields(['confirmed']);
        $id = resurrection_content_id($_GET, 'id');
        $row = resurrection_content_row('bounty', 'bountyid', $id);
        if ($row === null) throw new OutOfBoundsException('Row not found.');
    } catch (Throwable $error) { resurrection_content_failure($error, DAG_BOUNTIES_NAME, $way); }
    $intent = ['dag-bounty-close-' . $id, resurrection_content_context('close', $row)];
    resurrection_content_spend($intent[0], $intent[1], $way);
    // One that is closed has no button; its form was made while it was open.
    if ((int)$row['status'] !== 0) resurrection_content_expired($way);
    $players = [];
    foreach (db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$row['target']]) as $player) $players[(int)$player['acctid']] = $player;
    $name = dag_bounty_who((int)$row['target'], $players);
    $amount = number_format((int)$row['amount']);
    if (!array_key_exists('confirmed', $_POST)) {
        page_header('Bounties');
        resurrection_staff_way_out(dag_bounties_address($list), (string)translate_inline('Bounties'));
    }
    resurrection_staff_question(dag_bounties_address($list, 'closebounty', ['id' => $id]), 'Bounties', (string)sprintf_translate('Close the Bounty on %s?', $name), (string)sprintf_translate('Bounty %s: %s gold on %s', $id, $amount, $name),
        [(string)translate_inline('Nobody collects its gold, and a closed bounty cannot be opened again.')], (string)translate_inline('Close the bounty'), dag_bounties_address($list), $intent);
    try {
        resurrection_player_mutation(static function () use ($id, $row): void {
            $locked = resurrection_content_row('bounty', 'bountyid', $id, true);
            if ($locked === null || resurrection_content_context('close', $locked) !== resurrection_content_context('close', $row)) throw new DomainException('Bounty changed.');
            db_query('UPDATE ' . db_prefix('bounty') . ' SET status=1,winner=0,windate=? WHERE bountyid=?', true, [date('Y-m-d H:i:s'), $id]);
        });
    } catch (Throwable $error) { resurrection_content_failure($error, DAG_BOUNTIES_NAME, $way); }
    resurrection_editor_done((string)sprintf_translate('Closed: %s gold on %s.', $amount, $name), dag_bounties_address($list));
}

/**
 * From when on a closed bounty is old enough to go, a tenth of the content expiry ago: the date, and that tenth in days as it is said. A tenth that is no
 * whole number of days is counted in minutes: strtotime() reads "-4.5 days" as four days back and five on, which let every closed bounty go.
 * @return array{0: string, 1: string}
 */
function dag_bounties_cutoff(): array {
    $expire = max(0, (int)getsetting('expirecontent', 180));
    return [date('Y-m-d H:i:s', (int)strtotime($expire % 10 === 0 ? '-' . intdiv($expire, 10) . ' days' : '-' . $expire * 144 . ' minutes')), (string)($expire / 10)];
}

/** "18 days ago", "a day ago", for a tenth of the content expiry; '' for one of 0 days. */
function dag_bounties_age(string $days): string {
    return $days === '0' ? '' : (string)($days === '1' ? translate_inline('a day ago') : sprintf_translate('%s days ago', $days));
}

/** How many closed bounties are old enough to go. */
function dag_bounties_old(string $cutoff): int {
    return (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('bounty') . ' WHERE status=1 AND windate<?', true, [$cutoff])[0]['n'];
}

/**
 * "Tidy Up", with a button only while there is something to clear.
 * @param array{type: string, q: string, page: int} $list
 */
function dag_bounties_tidy(array $list): string {
    global $session;
    [$cutoff, $days] = dag_bounties_cutoff();
    $old = dag_bounties_old($cutoff);
    $age = dag_bounties_age($days);
    $line = match (true) {
        $age === '' => $old === 0 ? translate_inline('None is there.') : ($old === 1 ? translate_inline('1 can go.') : sprintf_translate('%s can go.', number_format($old))),
        $old === 0 => sprintf_translate('None was closed more than %s. Until then each stays in the list.', $age),
        $old === 1 => sprintf_translate('1 was closed more than %s and can go. The others stay in the list.', $age),
        default => sprintf_translate('%s were closed more than %s and can go. The others stay in the list.', number_format($old), $age),
    };
    return resurrection_staff_heading((string)translate_inline('Tidy Up')) . resurrection_staff_rows([resurrection_staff_row(['name' => (string)translate_inline('Clear the closed ones'), 'line' => (string)$line]
        + ($old === 0 ? [] : ['act' => resurrection_staff_press((string)translate_inline('Clear'), dag_bounties_address($list, 'cleanup'), resurrection_action_fields('dag-admin-cleanup', (string)$session['user']['acctid']), (string)translate_inline('Clear the closed ones'))]))]);
}

/**
 * "Clear": the question with how many go, then the list as it was.
 * @param array{type: string, q: string, page: int} $list
 */
function dag_bounties_clear(array $list): never {
    global $session;
    $way = dag_bounties_way($list);
    resurrection_content_require_form(DAG_BOUNTIES_NAME, $way);
    try { resurrection_content_fields(['confirmed']); }
    catch (InvalidArgumentException $error) { resurrection_content_failure($error, DAG_BOUNTIES_NAME, $way); }
    $intent = ['dag-admin-cleanup', (string)$session['user']['acctid']];
    resurrection_content_spend($intent[0], $intent[1], $way);
    [$cutoff, $days] = dag_bounties_cutoff();
    $old = dag_bounties_old($cutoff);
    if ($old === 0) resurrection_editor_done((string)translate_inline('Nothing was changed.'), dag_bounties_address($list));
    if (!array_key_exists('confirmed', $_POST)) {
        page_header('Bounties');
        resurrection_staff_way_out(dag_bounties_address($list), (string)translate_inline('Bounties'));
    }
    $age = dag_bounties_age($days);
    $count = (string)($old === 1 ? translate_inline('1 closed bounty') : sprintf_translate('%s closed bounties', number_format($old)));
    resurrection_staff_question(dag_bounties_address($list, 'cleanup'), 'Bounties', (string)translate_inline('Clear the Closed Bounties?'), $age === '' ? $count : (string)sprintf_translate('%s, closed more than %s', $count, $age),
        [(string)translate_inline('Every bounty closed more than a tenth of the content expiry ago is deleted for good, with its amount, setter, target and winner. Open bounties are kept.')],
        (string)translate_inline('Delete the closed bounties'), dag_bounties_address($list), $intent);
    try {
        $gone = resurrection_player_mutation(static function () use ($cutoff): int {
            db_query('DELETE FROM ' . db_prefix('bounty') . ' WHERE status=1 AND windate<?', true, [$cutoff]);
            return (int)db_affected_rows();
        });
    } catch (Throwable $error) { resurrection_content_failure($error, DAG_BOUNTIES_NAME, $way); }
    resurrection_editor_done((string)($gone === 1 ? translate_inline('Cleared: 1 closed bounty.') : sprintf_translate('Cleared: %s closed bounties.', number_format($gone))), dag_bounties_address($list));
}

// ---------------------------------------------------------------------------------------------------------------------
// Setting one.
// ---------------------------------------------------------------------------------------------------------------------

/** "Set One Yourself", in the page of the bounties, and who it is where a name fits several players. */
final class DagBountyEditor extends ResurrectionEditor {
    /** @var list<array<string, mixed>> the players that what was typed fits, those a bounty can be on */
    private array $found = [];
    /** The one whose button was pressed on the page of several players, by their account, or 0. */
    private int $target = 0;

    /** @param array{type: string, q: string, page: int} $list the list the form stands under */
    public function __construct(private readonly array $list) { parent::__construct('bounty', 'bountyid', 'dag-bounty', DAG_BOUNTIES_NAME, dag_bounties_way($list), ''); }

    /** The page with an empty form. */
    public function add(): never { $this->draw(null, ['contractname' => '', 'amount' => '']); }

    /** A bounty is always a new one. A row's button of the page of several players names one of them. */
    protected function asked(): int {
        $this->target = \Resurrection\Http\Input::integer($_POST, 'target', 0, 1);
        return 0;
    }

    protected function boxes(?array $row): array {
        return ['contractname' => ['id' => 'dag-contractname', 'label' => (string)translate_inline('On whom'), 'kind' => 'text', 'problem' => $this->whom(...)],
            'amount' => ['id' => 'dag-amount', 'label' => (string)translate_inline('How much gold'), 'kind' => 'text', 'problem' => resurrection_editor_whole(1, DAG_STAFF_BOUNTY_MOST)]];
    }

    protected function presses(): array { return ['target']; }

    /**
     * Finds who was meant, as Dag's own page does: the whole name or the login, in any case, is that player at once; else everybody whose name has the letters in
     * it in their order. A row's button names one of those by their account.
     */
    private function whom(string $typed): string {
        if (trim($typed) === '') return (string)translate_inline('Type a name first.');
        if (strlen($typed) > 100) return (string)translate_inline('Nobody has that name.');
        $fit = db_query('SELECT acctid,name,login,level,race,locked FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!' OR login=? ORDER BY locked,name,acctid LIMIT 1001", true, [dag_name_pattern(trim($typed)), trim($typed)]);
        $open = array_values(array_filter($fit, static fn (array $row): bool => !$row['locked']));
        $plain = mb_strtolower(trim((string)full_sanitize($typed)), 'UTF-8');
        $whole = array_values(array_filter($open, static fn (array $row): bool => $plain !== '' && in_array($plain, [mb_strtolower(trim((string)full_sanitize((string)$row['name'])), 'UTF-8'), mb_strtolower((string)$row['login'], 'UTF-8')], true)));
        $this->found = count($whole) === 1 ? $whole : $open;
        if ($this->target !== 0) $this->found = array_values(array_filter($open, fn (array $row): bool => (int)$row['acctid'] === $this->target));
        if (count($this->found) > 100) return (string)translate_inline('More than 100 players fit that. Type more of the name.');
        if ($this->found !== []) return '';
        return (string)($fit === [] || $this->target !== 0 ? translate_inline('Nobody has that name.') : translate_inline("That account is locked, so it can't have a bounty."));
    }

    protected function between(array $typed, ?array $row, array $wrong): array {
        // With several players it is asked once one of them is chosen.
        if ($wrong !== [] || count($this->found) !== 1) return [];
        $open = dag_open_total((int)$this->found[0]['acctid']);
        if ($open + (int)$typed['amount'] <= DAG_STAFF_BOUNTY_MOST) return [];
        return ['amount' => (string)sprintf_translate("Too much. With the %s gold that's open on them already it would pass %s, the most there can be on one player.", number_format($open), number_format(DAG_STAFF_BOUNTY_MOST))];
    }

    /** Several players: a page of its own, a row for each. */
    protected function pressed(array $typed, array $wrong): bool {
        global $session, $REQUEST_URI;
        if ($wrong !== [] || count($this->found) < 2) return false;
        $amount = (int)$typed['amount'];
        $portraits = resurrection_account_portraits($this->found);
        $address = dag_bounties_address($this->list, 'addbounty');
        $fields = resurrection_action_fields('dag-bounty-edit-0', resurrection_content_context('add', [])) . '<input type="hidden" name="contractname" value="' . resurrection_admin_text($typed['contractname']) . '"><input type="hidden" name="amount" value="' . $amount . '">';
        // As with a refused form: a later sign-in goes to the page, not to where the form was sent.
        $session['user']['restorepage'] = $REQUEST_URI = $this->way[1];
        page_header('Bounties');
        resurrection_staff_way_out(dag_bounties_address($this->list), (string)translate_inline('Bounties'));
        rawoutput(resurrection_staff_heading((string)translate_inline('Whom Do You Mean?')) . resurrection_staff_note((string)sprintf_translate('%s players fit "%s". The bounty is %s gold.', count($this->found), $typed['contractname'], number_format($amount)))
            . resurrection_staff_rows(array_map(static function (array $row) use ($address, $fields, $portraits): string {
                $id = (int)$row['acctid'];
                $name = resurrection_editor_name($row['name']);
                return resurrection_staff_row(['picture' => $portraits[$id] ?? '', 'name' => $name, 'line' => (string)sprintf_translate('Level %s, %s.', $row['level'], (string)$row['login']),
                    'act' => resurrection_staff_press((string)translate_inline('Set It'), $address, $fields . '<input type="hidden" name="target" value="' . $id . '">', $name)]);
            }, $this->found)));
        page_footer();
        exit;
    }

    /** dag_place_bounty() has a transaction of its own, under the locks of both accounts. */
    protected function store(int $id, string $shown, callable $write, ?callable $first): ?string { return $write(null); }

    protected function write(?array $row, array $typed, array $changed): string {
        dag_place_bounty((int)$this->found[0]['acctid'], (int)$typed['amount'], true);
        return (string)sprintf_translate('Set: %s gold on %s.', number_format((int)$typed['amount']), resurrection_editor_name($this->found[0]['name']));
    }

    protected function stored(array $row): array { throw new LogicException('A bounty is never opened to be changed.'); }

    /** The open ones, the newest first: the new one stands on top, whatever was looked for. */
    protected function landed(array $typed): string { return DAG_BOUNTIES_ADDRESS; }

    protected function draw(?array $row, array $values, array $answer = []): never {
        $this->form(['title' => 'Bounties', 'address' => dag_bounties_address($this->list), 'save' => dag_bounties_address($this->list, 'addbounty'), 'who' => dag_bounties_list($this->list) . resurrection_staff_heading((string)translate_inline('Set One Yourself')),
            'foot' => dag_bounties_tidy($this->list), 'button' => (string)translate_inline('Set It')], null, $values, $answer);
    }
}
