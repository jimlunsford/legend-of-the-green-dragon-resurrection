<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../lib/shop_view.php';
require_once __DIR__ . '/../../lib/player_row.php';
require_once __DIR__ . '/security.php';
/**
 * Dag Durnick's table, the players' page (Maintenance task 59, approved by Jim on 2026-12-22 and 2026-12-23;
 * docs/UI-DESIGN-SPEC.md, "Dag"): one page with his answer about the price on your head, who is wanted, the form for a
 * bounty, then his talk, whole, from the three pages 1.1.2 had. A name given in part shows who it is first. The staff's
 * pages stay in misc_functions.php.
 */

/** Dag's fee in percent: the host's setting, or 1.1.2's 10 where it is not a percentage. */
function dag_fee(): int {
    $fee = (int)get_module_setting('bountyfee', 'dag');
    return $fee < 0 || $fee > 100 ? 10 : $fee;
}

/** What a bounty of $amount costs the one who sets it, his fee on top. */
function dag_cost(int $amount): int {
    return (int)round($amount * ((100 + dag_fee()) / 100), 0);
}

/** How many more bounties the player may set today. */
function dag_left(): int {
    return max(0, (int)get_module_setting('maxbounties', 'dag') - (int)get_module_pref('bounties', 'dag'));
}

/**
 * What a bounty's form is bound to: what its button says ($price), the player's purse and count today, and for a row's
 * button the one it is for.
 */
function dag_context(string $price, int $target = 0): string {
    global $session;
    return resurrection_shop_context($price, [(int)$session['user']['acctid'], (int)$session['user']['gold'],
        (int)get_module_pref('bounties', 'dag'), $target]);
}

/**
 * For resurrection_shop_consume(), once a form's token has been refused: when it was this session's own token for this
 * form, its button still says what is true, and only the account is different now, Dag says so and leads back to his
 * table. Anything else returns, and gets the refusal of any old form.
 */
function dag_why(string $scope, string $price, int $target): callable {
    return static function () use ($scope, $price, $target): void {
        $entry = $_SESSION['actions'][$scope] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) return;
        if (resurrection_shop_price_shown($scope) !== $price || (string)($entry['context'] ?? '') === dag_context($price, $target)) return;
        dag_refuse(409, 'Your account changed. Return to Dag Durnick and try again.');
    };
}

/** The players' page, or a bounty's press. */
function dag_table(): void {
    $finalize = httpget('op') === 'finalize';
    if ($finalize) {
        dag_press();
    } else {
        page_header("Dag Durnick's Table");
        dag_way();
        dag_show(['story' => true, 'sort' => httpget('op') === 'list' && httpget('sort') === 'level' ? 'level' : 'bounty']);
    }
    modulehook('dagnav');
    page_footer();
}

/** The way out: the inn, beside the title. */
function dag_way(): void {
    addnav("Navigation");
    addnav("I?Return to the Inn", "inn.php");
    resurrection_way_out('inn.php', 'The Inn');
}

/**
 * A bounty's press: the checks 1.1.2 and dag_place_bounty() have, in their order. A refusal of Dag's is an answer at the
 * top with what was typed still in the boxes; a name given in part, or one that could be several, shows who it is first.
 */
function dag_press(): void {
    global $session;
    resurrection_require_post();
    resurrection_fight_form_again();
    $bad = false;
    $contractname = '';
    $amount = 0;
    try {
        $contractname = \Resurrection\Http\Input::string($_POST, 'contractname');
        $amount = \Resurrection\Http\Input::integer($_POST, 'amount', 0, 1);
        if ($amount < 1 || $amount > 2147483647 || strlen($contractname) > 100 || !mb_check_encoding($contractname, 'UTF-8')) throw new InvalidArgumentException();
    } catch (InvalidArgumentException $error) { $bad = true; }
    $row = null;
    if (httpget('subfinal') === '1') {
        // A row's button: its player by their whole name, its amount and its cost.
        if ($bad) dag_refuse(400, 'Invalid bounty input. Nothing was changed.');
        $named = db_query('SELECT acctid,name,login,level,race,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . ' WHERE name=? AND locked=0', true, [$contractname]);
        if (db_num_rows($named) === 1) $row = db_fetch_assoc($named);
        $target = $row === null ? 0 : (int)$row['acctid'];
        $scope = 'dag-set-' . $target;
        $price = $amount . ',' . dag_cost($amount);
    } else {
        // The form under Wanted, which says Dag's fee.
        $target = 0;
        $scope = 'dag-place';
        $price = (string)dag_fee();
    }
    resurrection_shop_consume($scope, dag_context($price, $target), dag_why($scope, $price, $target));
    if ($bad) dag_refuse(400, 'Invalid bounty input. Nothing was changed.');
    page_header("Dag Durnick's Table");
    $typed = \Resurrection\Http\Input::string($_POST, 'amount');
    $lines = [];
    if (httpget('subfinal') !== '1') {
        // The whole name or the login, in any case, is that player at once; part of a name shows who it is first.
        $found = [];
        $result = db_query('SELECT acctid,name,login,level,race,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . " WHERE name LIKE ? ESCAPE '!' AND locked=0 LIMIT 101", true, [dag_name_pattern($contractname)]);
        while ($each = db_fetch_assoc($result)) $found[(int)$each['acctid']] = $each;
        $whole = [];
        $result = db_query('SELECT acctid,name,login,level,race,locked,age,dragonkills,pk,experience FROM ' . db_prefix('accounts') . ' WHERE (login=? OR name=?) AND locked=0 LIMIT 101', true, [$contractname, $contractname]);
        while ($each = db_fetch_assoc($result)) $whole[(int)$each['acctid']] = $each;
        $plain = mb_strtolower(trim(full_sanitize($contractname)));
        foreach ($found as $id => $each) {
            if ($plain !== '' && mb_strtolower(trim(full_sanitize((string)$each['name']))) === $plain) $whole[$id] = $each;
        }
        if (count($whole) === 1) {
            $row = reset($whole);
        } elseif (count($found) > 100) {
            $lines = [resurrection_shop_words("Dag Durnick scratches his head in puzzlement, `7\"Ye be describing near half th' town, ye fool?  Why don't ye be giving me a better name now?\"")];
        } else {
            $found += $whole;
            if (!$found) {
                $lines = [dag_nobody()];
            } elseif (count($found) === 1 && reset($found)['login'] === $session['user']['login']) {
                $row = reset($found);
            } else {
                dag_way_back();
                dag_choose(array_values($found), $amount);
                return;
            }
        }
    } elseif ($row === null) {
        $lines = [dag_nobody()];
    }
    dag_way();
    $placed = null;
    if ($row !== null) [$lines, $placed] = dag_judge($row, $amount);
    if ($placed === null) {
        resurrection_shop_answer((string)translate_inline('No Bounty Set'), $lines, [], true);
        dag_show(['who' => $contractname, 'amount' => $typed, 'quota_said' => dag_left() < 1]);
    } else {
        resurrection_shop_answer(resurrection_shop_format('A Bounty on %s', [trim(full_sanitize((string)$row['name']))]), $lines,
            [['gold', number_format($placed), (string)translate_inline('gold paid')]]);
        dag_show([]);
    }
}

function dag_nobody(): string {
    return resurrection_shop_words("Dag Durnick sneers at you, `7\"There not be anyone I be knowin' of by that name.  Maybe ye should come back when ye got a real target in mind?\"");
}

/**
 * The one the bounty would be on: 1.1.2's refusals in its order, or the bounty.
 *
 * @param array<string, mixed> $row
 * @return array{0: list<string>, 1: ?int} his lines, and what was paid, null for a refusal
 */
function dag_judge(array $row, int $amt): array {
    global $session;
    if ($row['login'] == $session['user']['login']) {
        return [[resurrection_shop_words("Dag Durnick slaps his knee laughing uproariously, `7\"Ye be wanting to take out a contract on yerself?  I ain't be helping no suicider, now!\"")], null];
    }
    if ($row['level'] < get_module_setting("bountylevel") ||
            ($row['age'] < getsetting("pvpimmunity",5) && $row['dragonkills'] == 0 && $row['pk'] == 0 && $row['experience'] < getsetting("pvpminexp",1500))) {
        return [[resurrection_shop_words("Dag Durnick stares at you angrily, `7\"I told ye that I not be an assassin.  That ain't a target worthy of a bounty.  Now get outta me sight!\"")], null];
    }
    $min = get_module_setting("bountymin") * $row['level'];
    $max = get_module_setting("bountymax") * $row['level'];
    $fee = get_module_setting("bountyfee");
    $cost = dag_cost($amt);
    $curbounty = 0;
    $result = db_query('SELECT SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND target=?', true, [(int)$row['acctid']]);
    if (db_num_rows($result) > 0) {
        $nrow = db_fetch_assoc($result);
        $curbounty = (int)$nrow['total'];
    }
    if ($amt < $min) {
        return [[resurrection_shop_words("Dag Durnick scowls, `7\"Ye think I be workin' for that pittance?  Be thinkin' again an come back when ye willing to spend some real coin.  That mark be needin' at least %s gold to be worth me time.\"", [number_format($min)])], null];
    }
    if ($session['user']['gold'] < $cost) {
        return [[resurrection_shop_words("Dag Durnick scowls, `7\"Ye don't be havin enough gold to be settin' that contract.  Wastin' my time like this, I aught to be puttin' a contract on YE instead!")], null];
    }
    if ($amt + $curbounty > $max) {
        $lines = [resurrection_shop_words("Dag looks down at the pile of coin and just leaves them there.")];
        $lines[] = $curbounty
            ? resurrection_shop_words("`7\"I'll just be passin' on that contract.  That's way more'n `^%s`7 be worth and ye know it.  I ain't no durned assassin. A bounty o' %s already be on their head, what with the bounties I ain't figgered in to th' book already.  I might be willin' t'up it to %s, after me %s%% listin' fee of course\"`n`n", [$row['name'], number_format($curbounty), number_format($max), $fee])
            : resurrection_shop_words("`7\"I'll just be passin' on that contract.  That's way more'n `^%s`7 be worth and ye know it.  I ain't no durned assassin.  I might be willin' t'let y' set one of %s, after me %s%% listin' fee of course\"`n`n", [$row['name'], number_format($max), $fee]);
        return [$lines, null];
    }
    if (dag_left() < 1) return [dag_quota_lines(), null];
    $lines = [resurrection_shop_words("You slide the coins towards Dag Durnick, who deftly palms them from the table."),
        resurrection_shop_words("`7\"I'll just be takin' me %s%% listin' fee offa the top.  The word be put out that ye be wantin' `^%s`7 taken care of. Be patient, and keep yer eyes on the news.\"`n`n", [$fee, $row['name']])];
    try { $cost = dag_place_bounty((int)$row['acctid'], $amt); }
    catch (DomainException $error) { dag_refuse(400, 'The bounty was not placed. Nothing was changed.'); }
    debuglog("spent $cost to place a $amt bounty on {$row['name']}");
    return [$lines, $cost];
}

/** @return list<string> his line once the day's bounties are set */
function dag_quota_lines(): array {
    return [resurrection_shop_words("Dag gives you a piercing look."),
        resurrection_shop_words("`7\"Ye be thinkin' I be an assassin or somewhat?  Ye already be placin' more than 'nuff bounties for t'day.  Now, be ye gone before I stick a bounty on yer head fer annoyin' me.\"`n`n")];
}

/**
 * The page under its title: the price on your head, who is wanted, the form, and after no press his talk.
 *
 * @param array{sort?: string, who?: string, amount?: string, story?: bool, quota_said?: bool} $show
 */
function dag_show(array $show): void {
    global $session;
    $result = db_query('SELECT SUM(amount) AS total FROM ' . db_prefix('bounty') . ' WHERE status=0 AND setdate<=? AND target=?', true, [date('Y-m-d H:i:s'), (int)$session['user']['acctid']]);
    $row = db_num_rows($result) != 0 ? db_fetch_assoc($result) : null;
    $onhead = (int)($row['total'] ?? 0);
    $answer = $onhead === 0
        ? resurrection_shop_words("\"`3Ye don't have no bounty on ya.  I suggest ye be keepin' it that way.\"")
        : resurrection_shop_words("\"`3Well, it be lookin like ye have `^%s gold`3 on yer head currently. Ye might wanna be watchin yourself.\"", [number_format($onhead)]);
    rawoutput(resurrection_shop_story([$answer], null, 'rz-lead'));
    dag_wanted($show['sort'] ?? 'bounty');
    rawoutput(resurrection_shop_head((string)translate_inline('Set a Bounty')));
    $left = dag_left();
    if ($left > 0) {
        dag_form($show['who'] ?? '', $show['amount'] ?? '', $left);
    } elseif (empty($show['quota_said'])) {
        rawoutput(resurrection_shop_story(dag_quota_lines(), null, 'rz-shop-lines'));
    }
    if (empty($show['story'])) return;
    // His talk, whole, in the order of the three pages it came from.
    $lines = [
        resurrection_shop_words("You stroll over to Dag Durnick, who doesn't even bother to look up at you."),
        resurrection_shop_words("He takes a long pull on his pipe.`n"),
        resurrection_shop_words("`7\"Ye probably be wantin' to know if there's a price on yer head, ain't ye.\"`n`n"),
        resurrection_shop_words("Dag fishes a small leather bound book out from under his cloak, flips through it to a certain page and holds it up for you to see."),
        resurrection_shop_words("\"`7Deese ain't the most recent figgers, I ain't just had time to get th' other numbers put in.`0\"`n`n"),
    ];
    if ($left > 0) {
        $lines[] = resurrection_shop_words("Dag Durnick glances up at you and adjusts the pipe in his mouth with his teeth.`n");
        $lines[] = resurrection_shop_words("`7\"So, who ye be wantin' to place a hit on? Just so ye be knowing, they got to be legal to be killin', they got to be at least level %s, and they can't be having too much outstandin' bounty nor be getting hit too frequent like, so if they ain't be listed, they can't be contracted on!  We don't run no slaughterhouse here, we run a.....business.  Also, there be a %s%% listin' fee fer any hit ye be placin'.\"`n`n",
            [get_module_setting("bountylevel"), get_module_setting("bountyfee")]);
    }
    rawoutput(resurrection_shop_story($lines));
}

/**
 * Who is wanted: each player with an open bounty whose time has come, added up by player, the largest first or by level.
 * With more than one, the two orders stand beside the heading.
 */
function dag_wanted(string $sort): void {
    $now = date('Y-m-d H:i:s');
    $result = $sort === 'level'
        ? db_query('SELECT a.acctid,a.name,a.race,a.level,a.location,a.alive,a.laston,a.loggedin,SUM(b.amount) AS total FROM ' . db_prefix('bounty') . ' b INNER JOIN ' . db_prefix('accounts')
            . ' a ON a.acctid=b.target WHERE b.status=0 AND b.setdate<=? GROUP BY a.acctid,a.name,a.race,a.level,a.location,a.alive,a.laston,a.loggedin ORDER BY a.level DESC, total DESC, a.acctid', true, [$now])
        : db_query('SELECT a.acctid,a.name,a.race,a.level,a.location,a.alive,a.laston,a.loggedin,SUM(b.amount) AS total FROM ' . db_prefix('bounty') . ' b INNER JOIN ' . db_prefix('accounts')
            . ' a ON a.acctid=b.target WHERE b.status=0 AND b.setdate<=? GROUP BY a.acctid,a.name,a.race,a.level,a.location,a.alive,a.laston,a.loggedin ORDER BY total DESC, a.level DESC, a.acctid', true, [$now]);
    $found = [];
    while ($row = db_fetch_assoc($result)) $found[] = $row;
    $orders = '';
    if (count($found) > 1) {
        foreach (['bounty' => 'By Bounty', 'level' => 'By Level'] as $order => $words) {
            $url = 'runmodule.php?module=dag&op=list&sort=' . $order;
            if (is_blocked($url)) continue;
            addnav('', $url);
            $orders .= '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . ($order === $sort ? ' aria-current="true"' : '') . '>' . resurrection_plain_text(translate_inline($words)) . '</a>';
        }
    }
    $html = '<div class="rz-wares-bar">' . resurrection_shop_head((string)translate_inline('Wanted')) . ($orders === '' ? '' : '<div class="rz-views">' . $orders . '</div>') . '</div>';
    if (!$found) {
        rawoutput($html . '<p class="rz-people-note">' . resurrection_plain_text(translate_inline('Nobody is wanted.')) . '</p>');
        return;
    }
    $rows = [];
    foreach ($found as $row) {
        $online = $row['loggedin'] && date('U') - strtotime((string)$row['laston']) < getsetting('LOGINTIMEOUT', 900);
        $line = [resurrection_player_level($row['level'])];
        if (!$row['alive']) $line[] = (string)translate_inline('in the Shades');
        elseif ($online) $line[] = (string)translate_inline('online now');
        else $line[] = full_sanitize((string)translate_inline((string)$row['location']));
        if (!$online) $line[] = resurrection_shop_format('last on: %s', [full_sanitize((string)relativedate($row['laston']))]);
        $rows[] = resurrection_player_row(['acctid' => $row['acctid'], 'name' => $row['name'], 'race' => $row['race'], 'line' => $line,
            'dead' => !$row['alive'], 'link' => 'bio.php?char=' . (int)$row['acctid'] . '&ret=' . rawurlencode('runmodule.php?module=dag'),
            'chip' => resurrection_shop_format('%s gold', [number_format((int)$row['total'])])]);
    }
    rawoutput($html . resurrection_player_rows($rows));
}

/** The form: who, how much gold, and the line with the host's numbers. */
function dag_form(string $who, string $amount, int $left): void {
    $url = 'runmodule.php?module=dag&op=finalize';
    $label = static fn (string $for, string $words): string => '<label for="' . $for . '">' . resurrection_plain_text(translate_inline($words)) . '</label>';
    rawoutput(resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $who, $amount, $label): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('dag-place', resurrection_shop_as_saved(static fn (): string => dag_context((string)dag_fee())));
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="rz-bounty">' . $fields
            . '<div class="rz-field">' . $label('dag-contractname', 'Who') . '<input id="dag-contractname" name="contractname" autocomplete="off" value="' . htmlspecialchars($who, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>'
            . '<div class="rz-field">' . $label('dag-amount', 'How much gold') . '<input id="dag-amount" name="amount" inputmode="numeric" autocomplete="off" value="' . htmlspecialchars($amount, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>'
            . '<button type="submit" class="' . resurrection_button_class() . '"' . resurrection_button_once() . '>' . resurrection_plain_text(translate_inline('Set the Bounty')) . '</button></form>';
    }));
    $words = [resurrection_shop_format('%s to %s gold for each of their levels, level %s or higher.', [number_format((int)get_module_setting('bountymin')),
        number_format((int)get_module_setting('bountymax')), (int)get_module_setting('bountylevel')])];
    if (dag_fee() > 0) $words[] = resurrection_shop_format('Dag takes %s%% on top.', [dag_fee()]);
    $words[] = resurrection_shop_format('You can set %s more today.', [number_format($left)]);
    rawoutput('<p class="rz-hint">' . resurrection_plain_text(implode(' ', $words)) . '</p>');
}

/** The way back to his table from the rows of who it is. */
function dag_way_back(): void {
    resurrection_way_out('runmodule.php?module=dag', 'Dag');
}

/**
 * Which one: his line, and a row for each, with what setting it really costs.
 *
 * @param list<array<string, mixed>> $found
 */
function dag_choose(array $found, int $amount): void {
    $url = 'runmodule.php?module=dag&op=finalize&subfinal=1';
    rawoutput(resurrection_shop_story([resurrection_shop_words("Dag Durnick searches through his list for a moment, `7\"There be a couple of 'em that ye could be talkin' about.  Which one ye be meaning?\"`n")], null, 'rz-lead'));
    $rows = [];
    foreach ($found as $row) {
        $face = resurrection_shop_face(resurrection_shop_format('Set %s', [number_format($amount)]), resurrection_plain_text(resurrection_shop_format('%s gold', [number_format(dag_cost($amount))])));
        $label = resurrection_shop_format('Set %s gold on %s, %s gold in all', [number_format($amount), trim(full_sanitize((string)$row['name'])), number_format(dag_cost($amount))]);
        $rows[] = resurrection_player_row(['acctid' => $row['acctid'], 'name' => $row['name'], 'race' => $row['race'],
            'line' => [resurrection_player_level($row['level'], $row['race'])], 'do' => dag_button($url, (int)$row['acctid'], (string)$row['name'], $amount, $face, $label)]);
    }
    rawoutput(resurrection_player_rows($rows));
}

/** A row's button: its player, amount and cost, with a one-use token of its own. */
function dag_button(string $url, int $target, string $name, int $amount, string $face, string $label): string {
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $target, $name, $amount, $face, $label): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('dag-set-' . $target, resurrection_shop_as_saved(static fn (): string => dag_context($amount . ',' . dag_cost($amount), $target)));
        return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $fields
            . '<input type="hidden" name="contractname" value="' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"><input type="hidden" name="amount" value="' . $amount . '">'
            . '<button type="submit" class="' . resurrection_button_class() . '"' . resurrection_button_once() . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $face . '</button></form>';
    });
}
