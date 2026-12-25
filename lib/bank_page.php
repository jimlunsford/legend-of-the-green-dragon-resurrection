<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/bank_authority.php';
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/player_row.php';
/**
 * The bank's pages (Maintenance task 59, approved by Jim on 2026-12-22 and 2026-12-23; docs/UI-DESIGN-SPEC.md, "The bank"):
 * the bank itself, Send Gold, who gets it, and the loan. bank.php decides what happens and calls these to show it. The
 * markup is this file's, not the template's, so that a host's own copy of an older template has it too. Every form is made
 * last, of the player as the page saves them.
 */

// ---------------------------------------------------------------------------------------------------------------------
// A press that is refused because the account changed.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * For resurrection_shop_consume(), once a form's token has been refused: when it was this session's own token for this
 * form and amount, and only the account under it is different now, the bank says so and leads back to itself. Anything
 * else returns, and gets the refusal of any old form.
 */
function resurrection_bank_why(string $scope, int $amount = 0): callable {
    return static function () use ($scope, $amount): void {
        $entry = $_SESSION['actions'][$scope] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) return;
        if (resurrection_shop_price_shown($scope) !== (string)$amount) return;
        if ((string)($entry['context'] ?? '') === resurrection_bank_context($scope, $amount)) return;
        tlschema('bank');
        resurrection_bank_refuse(409, 'Your account changed. Return to the bank and try again.');
    };
}

// ---------------------------------------------------------------------------------------------------------------------
// The bank.
// ---------------------------------------------------------------------------------------------------------------------

/** The two tiles: what is in the bank, or what is owed, and what is on the player. $hand puts the purse first. */
function resurrection_bank_tiles(bool $hand = false): string {
    global $session;
    $bank = (int)$session['user']['goldinbank'];
    $tiles = [
        [$bank < 0 ? 'You owe' : 'In the bank', abs($bank)],
        ['On you', (int)$session['user']['gold']],
    ];
    if ($hand) $tiles = array_reverse($tiles);
    $html = '';
    foreach ($tiles as [$words, $gold]) {
        $html .= '<div><dt>' . resurrection_plain_text(translate_inline($words)) . '</dt><dd>'
            . resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($gold)])) . '</dd></div>';
    }
    return '<dl class="rz-facts rz-facts-two">' . $html . '</dl>';
}

/**
 * The gold button: all of the purse into the bank, or what pays the debt off. Nothing with nothing on the player. Its key
 * is D, as 1.1.2's Deposit.
 */
function resurrection_bank_all(): string {
    $url = 'bank.php?op=depositall';
    return resurrection_made_last(static function () use ($url): void {
        global $session;
        if ((int)$session['user']['gold'] < 1 || is_blocked($url)) return;
        addnav('', $url);
        resurrection_hold_key('D');
    }, static function () use ($url): string {
        global $session;
        $gold = (int)$session['user']['gold'];
        $bank = (int)$session['user']['goldinbank'];
        if ($gold < 1 || is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $words = $bank >= 0 ? 'Deposit It All' : ($gold >= -$bank ? 'Pay Off the Debt' : 'Pay What You Have');
        $sum = $bank < 0 ? min($gold, -$bank) : $gold;
        $fields = resurrection_action_fields('bank-all', resurrection_shop_as_saved(static fn (): string => resurrection_bank_context('bank-all')));
        return '<div class="rz-bank-all">' . resurrection_template_part('next', ['ways' => resurrection_next_form($url, $fields,
            resurrection_next_words((string)translate_inline($words), resurrection_shop_format('%s gold', [number_format($sum)])), 'D', true)]) . '</div>';
    });
}

/**
 * The box for an amount: one form with one one-use token, which Deposit and Withdraw both spend. It cannot borrow. Enter
 * deposits. In debt it has Pay and no Withdraw. $typed is what was typed when the press could not be made.
 */
function resurrection_bank_box(string $typed = ''): string {
    $deposit = 'bank.php?op=depositfinish';
    $withdraw = 'bank.php?op=withdrawfinish';
    return resurrection_made_last(static function () use ($deposit, $withdraw): void {
        global $session;
        if (!is_blocked($deposit)) addnav('', $deposit);
        if ((int)$session['user']['goldinbank'] >= 0 && !is_blocked($withdraw)) addnav('', $withdraw);
    }, static function () use ($deposit, $withdraw, $typed): string {
        global $session;
        if (is_blocked($deposit) || empty($session['allowednavs'][$deposit])) return '';
        $debt = (int)$session['user']['goldinbank'] < 0;
        $fields = resurrection_action_fields('bank-box', resurrection_shop_as_saved(static fn (): string => resurrection_bank_context('bank-box')));
        $button = static fn (string $words, string $more = ''): string => '<button type="submit" class="' . resurrection_button_class() . '"'
            . resurrection_button_once() . $more . '>' . resurrection_plain_text(translate_inline($words)) . '</button>';
        $html = '<form method="POST" action="' . $deposit . '" class="rz-bankform">' . $fields
            . '<div class="rz-field"><label for="bank-amount">' . resurrection_plain_text(translate_inline('Or an amount')) . '</label>'
            . '<input id="bank-amount" name="amount" inputmode="numeric" autocomplete="off" value="' . resurrection_bank_attribute($typed) . '"></div>'
            . $button($debt ? 'Pay' : 'Deposit');
        if (!$debt && !is_blocked($withdraw) && !empty($session['allowednavs'][$withdraw])) $html .= $button('Withdraw', ' formaction="' . $withdraw . '"');
        // 1.1.2's two notes, one from each page the box replaces.
        $notes = [translate_inline("`n`iEnter 0 or nothing to deposit it all`i")];
        if (!$debt) $notes[] = translate_inline("`n`iEnter 0 or nothing to withdraw it all`i");
        $notes = array_map(static fn (mixed $note): string => resurrection_plain_text(resurrection_shop_trim((string)$note)), $notes);
        // On one line where there is room, so that the ways on stay on a desktop's first screen.
        return $html . '</form><p class="rz-hint rz-bankhint">' . implode(' &middot; ', $notes) . '</p>';
    });
}

/**
 * The ways on to Send Gold and the loan, each only where 1.1.2's menu had it, with its key, M and L.
 */
function resurrection_bank_links(): string {
    global $session;
    $links = [];
    if (resurrection_bank_transfers_allowed()) $links[] = ['bank.php?op=transfer', 'M', (string)translate_inline('Send Gold to a Player')];
    if (getsetting('borrowperlevel', 20)) {
        $links[] = ['bank.php?op=borrow', 'L', (string)translate_inline((int)$session['user']['goldinbank'] < 0 ? 'Borrow More' : 'Take Out a Loan')];
    }
    if ($links === []) return '';
    return resurrection_made_last(static function () use ($links): void {
        global $accesskeys, $quickkeys;
        foreach ($links as [$link, $key]) {
            if (is_blocked($link)) continue;
            addnav('', $link);
            if (!empty($accesskeys[strtolower($key)])) continue;
            $accesskeys[strtolower($key)] = 1;
            $quickkeys[$key] = ['go', $link];
        }
    }, static function () use ($links): string {
        global $quickkeys, $session;
        $html = '';
        foreach ($links as [$link, $key, $words]) {
            if (is_blocked($link) || empty($session['allowednavs'][$link])) continue;
            $mine = ($quickkeys[$key] ?? null) === ['go', $link];
            $html .= '<li><a href="' . resurrection_bank_attribute($link) . '"' . ($mine ? " accesskey=\"$key\" aria-keyshortcuts=\"$key\"" : '') . '>'
                . ($mine ? resurrection_template_part('nextkey', ['key' => $key]) : '') . resurrection_plain_text($words) . '</a></li>';
        }
        return $html === '' ? '' : '<ul class="rz-also rz-also-two">' . $html . '</ul>';
    });
}

/** When the bank pays, in plain words, and only what is true now with the host's settings and this balance. */
function resurrection_bank_interest(): string {
    global $session;
    $bank = (int)$session['user']['goldinbank'];
    $pays = (int)getsetting('maxinterest', 10) > 0;
    if ($bank < 0) return $pays ? (string)translate_inline('Your debt grows with interest each new day.') : '';
    $words = [(string)translate_inline('Gold in the bank is safe when you die.')];
    if ($pays) {
        $limit = (int)getsetting('maxgoldforinterest', 100000);
        $fights = (int)getsetting('fightsforinterest', 4);
        if ($limit > 0 && $bank >= $limit) {
            $words[] = resurrection_shop_format('The bank pays nothing on as much as you have in it: its limit is %s gold.', [number_format($limit)]);
        } elseif ($fights < 1) {
            $words[] = (string)translate_inline('It earns interest each new day, if you had no forest fights left.');
        } elseif ($fights === 1) {
            $words[] = (string)translate_inline('It earns interest each new day, if you had 1 forest fight or none left.');
        } else {
            $words[] = resurrection_shop_format('It earns interest each new day, if you had %s forest fights or fewer left.', [number_format($fights)]);
        }
    }
    return implode(' ', $words);
}

/** The bank's story: 1.1.2's words as they were, then the lines its two other pages had. */
function resurrection_bank_story(): string {
    global $session;
    $bank = (int)$session['user']['goldinbank'];
    $lines = [];
    foreach ([
        "`6As you approach the pair of impressive carved rock crystal doors, they part to allow you entrance into the bank.",
        "You find yourself standing in a room of exquisitely vaulted ceilings of carved stone.",
        "Light filters through tall windows in shafts of soft radiance.",
        "About you, clerks are bustling back and forth.",
        "The sounds of gold being counted can be heard, though the treasure is nowhere to be seen.`n`n",
        "You walk up to a counter of jet black marble.`n`n",
        "`@Elessa`6, a petite woman in an immaculately tailored business dress, greets you from behind reading spectacles with polished silver frames.`n`n",
        "`6\"`5Greetings, my good lady,`6\" you greet her, \"`5Might I inquire as to my balance this fine day?`6\"`n`n",
    ] as $line) $lines[] = resurrection_shop_words($line);
    $lines[] = resurrection_shop_words("`@Elessa`6 blinks for a moment and then smiles, \"`@Hmm, `&%s`@, let's see.....`6\" she mutters as she scans down a page in her ledger.", [$session['user']['name']]);
    $lines[] = $bank >= 0
        ? resurrection_shop_words("`6\"`@Aah, yes, here we are.  You have `^%s gold`@ in our prestigious bank.  Is there anything else I can do for you?`6\"", [$session['user']['goldinbank']])
        : resurrection_shop_words("`6\"`@Aah, yes, here we are.  You have a `&debt`@ of `^%s gold`@ in our prestigious bank.  Is there anything else I can do for you?`6\"", [abs($bank)]);
    $lines[] = '`n`n';
    $lines[] = resurrection_shop_words("`6Searching through all your pockets and pouches, you calculate that you currently have `^%s`6 gold on hand.`n`n", [$session['user']['gold']]);
    if ($bank >= 0) $lines[] = resurrection_shop_words("`6\"`@How much would you like to withdraw `&%s`@?`6\"`n`n", [$session['user']['name']]);
    return resurrection_shop_story($lines);
}

/** The bank under its title. After a press the answer stands above this, and the story is not told again. */
function resurrection_bank_page(string $typed = '', bool $story = false): void {
    $interest = resurrection_bank_interest();
    rawoutput(resurrection_bank_tiles()
        . resurrection_bank_all()
        . resurrection_bank_box($typed)
        . resurrection_bank_links()
        . ($interest === '' ? '' : '<p class="rz-bankpays">' . resurrection_plain_text($interest) . '</p>')
        . ($story ? resurrection_bank_story() : ''));
}

/** 1.1.2's balance line, as the deposit page ('says') or the withdrawal and loan pages ('scans') said it. */
function resurrection_bank_balance_line(string $page): string {
    global $session;
    $bank = (int)$session['user']['goldinbank'];
    $lines = $page === 'deposit' ? [
        "`@Elessa`6 says, \"`@You have a balance of `^%s`@ gold in the bank.`6\"`n",
        "`@Elessa`6 says, \"`@You have a `\$debt`@ of `^%s`@ gold to the bank.`6\"`n",
    ] : [
        "`@Elessa`6 scans through her ledger, \"`@You have a balance of `^%s`@ gold in the bank.`6\"`n",
        $page === 'withdraw' ? "`@Elessa`6 scans through her ledger, \"`@You have a `\$debt`@ of `^%s`@ gold in the bank.`6\"`n"
            : "`@Elessa`6 scans through her ledger, \"`@You have a `\$debt`@ of `^%s`@ gold to the bank.`6\"`n",
    ];
    return resurrection_shop_words($lines[$bank >= 0 ? 0 : 1], [number_format(abs($bank))]);
}

// ---------------------------------------------------------------------------------------------------------------------
// Send Gold.
// ---------------------------------------------------------------------------------------------------------------------

/** The line a debtor gets. */
function resurrection_bank_indebt(): string {
    return resurrection_shop_words("`@Elessa`6 tells you that she refuses to transfer money for someone who is in debt.");
}

/** The limits as they are now for this player, under the amount's box. */
function resurrection_bank_limits(): string {
    global $session;
    $least = (int)$session['user']['level'];
    $left = max(0, $least * (int)getsetting('maxtransferout', 25) - (int)$session['user']['amountouttoday']);
    $each = (int)getsetting('transferperlevel', 25);
    if ($left < $least) {
        return resurrection_shop_format('Nothing more can be sent today: the least is %s gold, and you have %s left.', [number_format($least), number_format($left)]);
    }
    return resurrection_shop_format('From %s to %s gold today, and no more than %s for each of their levels.', [number_format($least), number_format($left), number_format($each)]);
}

/** Elessa's policy lines, whole, as 1.1.2's transfer page had them. */
function resurrection_bank_policy(): string {
    global $session;
    $lines = [
        resurrection_shop_words("`@Elessa`6 tells you, \"`@Just so that you are fully aware of our policies, you may only transfer `^%s`@ gold per the recipient's level.", [number_format((int)getsetting('transferperlevel', 25))]),
        resurrection_shop_words("Similarly, you may transfer no more than `^%s`@ gold total during the day.`6\"`n", [number_format((int)$session['user']['level'] * (int)getsetting('maxtransferout', 25))]),
    ];
    if ($session['user']['amountouttoday'] > 0) {
        $lines[] = resurrection_shop_words("`6She scans her ledgers briefly, \"`@For your knowledge, you have already transferred `^%s`@ gold today.`6\"`n", [number_format((int)$session['user']['amountouttoday'])]);
    }
    return resurrection_shop_story($lines, null, 'rz-shop-lines');
}

/**
 * Send Gold: the tiles, who and how much, the limits, and Elessa's policy. A debtor who opens it gets her line and no
 * form; after a press, $to and $amount are what was typed, still in the boxes.
 */
function resurrection_bank_send(?string $to = null, string $amount = ''): void {
    global $session;
    $html = resurrection_bank_tiles(true);
    if ($to === null && (int)$session['user']['goldinbank'] < 0) {
        rawoutput($html . resurrection_shop_story([resurrection_bank_indebt()], null, 'rz-shop-lines'));
        return;
    }
    $url = 'bank.php?op=transfer2';
    addnav('', $url);
    $hint = resurrection_shop_trim(resurrection_shop_words(" (partial names are ok, you will be asked to confirm the transaction before it occurs).`n"));
    $html .= '<form method="POST" action="' . $url . '" class="rz-paperform">'
        . '<div class="rz-field"><label for="bank-to">' . resurrection_plain_text(translate_inline('To')) . '</label>'
        . '<input id="bank-to" name="to" autocomplete="off" aria-describedby="bank-to-hint" value="' . resurrection_bank_attribute((string)$to) . '">'
        . '<p class="rz-help" id="bank-to-hint">' . resurrection_plain_text($hint) . '</p></div>'
        . '<div class="rz-field"><label for="bank-much">' . resurrection_plain_text(translate_inline('How much')) . '</label>'
        . '<input id="bank-much" name="amount" inputmode="numeric" autocomplete="off" aria-describedby="bank-limits" value="' . resurrection_bank_attribute($amount) . '">'
        . '<p class="rz-help" id="bank-limits">' . resurrection_plain_text(resurrection_bank_limits()) . '</p></div>'
        . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big">' . resurrection_plain_text(translate_inline('Next')) . '</button></div></form>';
    rawoutput($html . resurrection_focus_marker('bank-to') . resurrection_bank_policy());
}

/**
 * Who gets it: a row for each player found but the one asking, with a button where they can take that much today. Where
 * only one was found and they cannot, Elessa's line stands under the row.
 *
 * @param list<array<string, mixed>> $found acctid, name, login, level, race, transferredtoday; the sender is not among them
 */
function resurrection_bank_who(array $found, int $amount, string $typed): void {
    $each = (int)getsetting('transferperlevel', 25);
    $receive = getsetting('transferreceive', 3);
    $url = 'bank.php?op=transfer3';
    $gold = '<b>' . resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($amount)])) . '</b>';
    $lead = $typed === ''
        ? (string)\Resurrection\Compatibility\LegacySprintf::format(resurrection_plain_text(translate_inline('Who gets the %s?')), [$gold])
        : (string)\Resurrection\Compatibility\LegacySprintf::format(resurrection_plain_text(translate_inline('You typed "%s". Who gets the %s?')), [resurrection_bank_attribute($typed), $gold]);
    $rows = [];
    $under = '';
    foreach ($found as $row) {
        $most = (int)$row['level'] * $each;
        $line = [resurrection_player_level($row['level'], $row['race'])];
        $form = '';
        if ($most < $amount) {
            $line[] = resurrection_shop_format('%s at most', [number_format($most)]);
            $why = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; `&%s`@ may only receive up to `^%s`@ gold per day.`6\"", [$row['name'], number_format($most)]);
        } elseif ($row['transferredtoday'] >= $receive) {
            $line[] = (string)translate_inline("can't take more today");
            $why = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; `&%s`@ has received too many transfers today, you will have to wait until tomorrow.`6\"", [$row['name']]);
        } else {
            $why = '';
            $face = resurrection_plain_text(resurrection_shop_format('Send %s', [number_format($amount)]));
            $label = resurrection_shop_format('Send %s gold to %s', [number_format($amount), trim(full_sanitize((string)$row['name']))]);
            $form = resurrection_bank_send_button($url, (string)$row['login'], $amount, $face, $label);
        }
        if (count($found) === 1 && $why !== '') $under = resurrection_shop_story([$why], null, 'rz-shop-lines');
        $rows[] = resurrection_player_row(['acctid' => $row['acctid'], 'name' => $row['name'], 'race' => $row['race'], 'line' => $line, 'do' => $form]);
    }
    rawoutput('<p class="rz-lead">' . $lead . '</p>' . resurrection_player_rows($rows) . $under
        . '<p class="rz-hint">' . resurrection_plain_text(translate_inline("It leaves your hand, then your account. You can't take it back.")) . '</p>');
}

/** A row's Send button: the POST of 1.1.2's completion, with the one-use token bound to the amount. */
function resurrection_bank_send_button(string $url, string $login, int $amount, string $face, string $label): string {
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $login, $amount, $face, $label): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('bank-transfer', resurrection_shop_as_saved(static fn (): string => resurrection_bank_context('bank-transfer', $amount)));
        return '<form method="POST" action="' . $url . '">' . $fields
            . '<input type="hidden" name="to" value="' . resurrection_bank_attribute($login) . '"><input type="hidden" name="amount" value="' . $amount . '">'
            . '<button type="submit" class="' . resurrection_button_class() . '"' . resurrection_button_once() . ' aria-label="' . resurrection_bank_attribute($label) . '">' . $face . '</button></form>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The loan.
// ---------------------------------------------------------------------------------------------------------------------

/** The loan: what the bank lends, what comes out of the account first, one box, and 1.1.2's lines under it. */
function resurrection_bank_loan(string $typed = ''): void {
    global $session;
    $most = (int)$session['user']['level'] * (int)getsetting('borrowperlevel', 20);
    $bank = (int)$session['user']['goldinbank'];
    $lead = (string)\Resurrection\Compatibility\LegacySprintf::format(resurrection_plain_text(translate_inline('At level %s the bank lends you up to %s.')),
        [(int)$session['user']['level'], '<b>' . resurrection_plain_text(resurrection_shop_format('%s gold', [number_format($most)])) . '</b>']);
    if ($bank < 0) $lead .= ' ' . resurrection_plain_text(resurrection_shop_format('You owe %s of it already.', [number_format(-$bank)]));
    if ((int)getsetting('maxinterest', 10) > 0) $lead .= ' ' . resurrection_plain_text(translate_inline('You owe interest on it every new day.'));
    $first = $bank > 0 ? '<p class="rz-help" id="bank-first">' . resurrection_plain_text(resurrection_shop_format('What you have in the bank goes first: %s gold. Only the rest is a loan.', [number_format($bank)])) . '</p>' : '';
    $url = 'bank.php?op=withdrawfinish';
    rawoutput('<p class="rz-lead">' . $lead . '</p>');
    rawoutput(resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $typed, $first): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('bank-borrow', resurrection_shop_as_saved(static fn (): string => resurrection_bank_context('bank-borrow')));
        return '<form method="POST" action="' . $url . '" class="rz-paperform">' . $fields . '<input type="hidden" name="borrow" value="x">'
            . '<div class="rz-field"><label for="bank-loan">' . resurrection_plain_text(translate_inline('How much')) . '</label>'
            . '<input id="bank-loan" name="amount" inputmode="numeric" autocomplete="off" required' . ($first === '' ? '' : ' aria-describedby="bank-first"')
            . ' value="' . resurrection_bank_attribute($typed) . '">' . $first . '</div>'
            . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>'
            . resurrection_plain_text(translate_inline('Borrow')) . '</button></div></form>';
    }));
    rawoutput(resurrection_focus_marker('bank-loan') . resurrection_shop_story([
        resurrection_bank_balance_line('borrow'),
        resurrection_shop_words("`6\"`@How much would you like to borrow `&%s`@?  At your level, you may borrow up to a total of `^%s`@ from the bank.`6\"`n`n", [$session['user']['name'], number_format($most)]),
        resurrection_shop_words("`n(Money will be withdrawn until you have none left, the remainder will be borrowed)"),
    ], null, 'rz-shop-lines'));
}
