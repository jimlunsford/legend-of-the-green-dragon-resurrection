<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/shop_view.php';

/**
 * The two near-mirror shops (weapons.php, armor.php): table, columns and the player fields each sets.
 * @return array{kind:string, table:string, id:string, name:string, stat:string, item:string, itemstat:string, itemvalue:string, total:string, hook:string, page:string}
 */
function resurrection_equipment_shop(string $kind): array {
    if ($kind === 'weapon') {
        return ['kind'=>'weapon', 'table'=>'weapons', 'id'=>'weaponid', 'name'=>'weaponname', 'stat'=>'damage', 'item'=>'weapon',
            'itemstat'=>'weapondmg', 'itemvalue'=>'weaponvalue', 'total'=>'attack', 'hook'=>'modify-weapon', 'page'=>'weapons.php'];
    }
    return ['kind'=>'armor', 'table'=>'armor', 'id'=>'armorid', 'name'=>'armorname', 'stat'=>'defense', 'item'=>'armor',
        'itemstat'=>'armordef', 'itemvalue'=>'armorvalue', 'total'=>'defense', 'hook'=>'modify-armor', 'page'=>'armor.php'];
}

/**
 * The tier the shop offers: the highest item level at or below the player's dragon kills (1.1.2).
 * @param array<string, string> $shop
 */
function resurrection_equipment_tier(array $shop, int $dragonkills): int {
    $rows = db_query('SELECT max(level) AS level FROM ' . db_prefix($shop['table']) . ' WHERE level<=?', true, [$dragonkills]);
    return (int)($rows[0]['level'] ?? 0);
}

/**
 * 75% of the stored value of the current item, rounded (1.1.2).
 * @param array<string, string> $shop
 */
function resurrection_equipment_tradein(array $shop): int {
    global $session;
    return (int)round($session['user'][$shop['itemvalue']] * .75, 0);
}

/**
 * A purchase form is bound to the item, the offered tier, the player's purse, current item and stats, and since maintenance
 * task 58 the price its button says: the item's value, from which the bound item's trade-in is taken.
 * @param array<string, string> $shop
 */
function resurrection_equipment_context(array $shop, int $id, int $tier, string $price): string {
    global $session;
    $state = [$shop['kind'], $id, $tier];
    foreach (['acctid', 'dragonkills', 'gold', $shop['item'], $shop['itemstat'], $shop['itemvalue'], $shop['total']] as $key) {
        $state[] = (string)$session['user'][$key];
    }
    return resurrection_shop_context($price, $state);
}

/**
 * The item as this shop offers it now: it exists, is in the offered tier, and the shop's item hook neither
 * skips nor withholds it (the listing hid or unlinked those).
 * @param array<string, string> $shop
 * @return array<string, mixed>|null
 */
function resurrection_equipment_offered(array $shop, int $id, int $tier): ?array {
    $rows = db_query('SELECT * FROM ' . db_prefix($shop['table']) . ' WHERE ' . $shop['id'] . '=?', true, [$id]);
    if (count($rows) !== 1 || (int)$rows[0]['level'] !== $tier) return null;
    $row = modulehook($shop['hook'], $rows[0]);
    if ((isset($row['skip']) && $row['skip'] === true) || (isset($row['unavailable']) && $row['unavailable'] == true)) return null;
    return $row;
}

/**
 * The 1.1.2 purchase, on the locked account inside resurrection_player_mutation(): funds count the trade-in;
 * gold, item, item stat, item value and the attack or defense total change together. $price is the value the form's button
 * said (maintenance task 58): an item repriced since is refused, and nothing changes. The hook boughtweapon or boughtarmor
 * runs last, in the same transaction, as the stables' boughtmount does (maintenance task 87), and what it prints is kept for
 * the shop's answer.
 * @param array<string, string> $shop
 * @return array{outcome:string, old?:string, row?:array<string, mixed>, heard?:string}
 */
function resurrection_equipment_purchase(array $shop, int $id, string $price): array {
    global $session;
    $row = resurrection_equipment_offered($shop, $id, resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']));
    if ($row === null) return ['outcome'=>'missing'];
    $tradeinvalue = resurrection_equipment_tradein($shop);
    if ($row['value'] > ($session['user']['gold'] + $tradeinvalue)) return ['outcome'=>'short', 'row'=>$row];
    if ((string)$row['value'] !== $price) throw new DomainException('Item repriced.');
    $old = (string)$session['user'][$shop['item']];
    debuglog("spent " . ($row['value'] - $tradeinvalue) . " gold on the " . $row[$shop['name']] . " " . $shop['kind']);
    $session['user']['gold'] -= $row['value'];
    $session['user'][$shop['item']] = $row[$shop['name']];
    $session['user']['gold'] += $tradeinvalue;
    $session['user'][$shop['total']] -= $session['user'][$shop['itemstat']];
    $session['user'][$shop['itemstat']] = $row[$shop['stat']];
    $session['user'][$shop['total']] += $session['user'][$shop['itemstat']];
    $session['user'][$shop['itemvalue']] = $row['value'];
    $args = ['old'=>$old, 'item'=>$row];
    $heard = resurrection_village_heard(static function () use ($shop, $args): void {
        // Named as each shop's hook is, so that a reader, and the module guide's test, finds them.
        if ($shop['kind'] === 'weapon') modulehook('boughtweapon', $args);
        else modulehook('boughtarmor', $args);
    });
    return ['outcome'=>'bought', 'old'=>$old, 'row'=>$row, 'heard'=>$heard];
}

/**
 * A row's Buy button (maintenance task 58): this item's protected POST form, with a one-use token of its own.
 * @param array<string, string> $shop
 */
function resurrection_equipment_button(array $shop, int $id, int $tier, string $price, string $face, string $label): string {
    return resurrection_shop_form($shop['page'] . '?op=buy&id=' . $id, $shop['kind'] . '-buy-' . $id,
        static fn (): string => resurrection_equipment_context($shop, $id, $tier, $price), $face, $label);
}

/**
 * The tier's items as the shop's table listed them, in 1.1.2's order, each through the shop's item hook once; a skipped one
 * is not in the list.
 * @param array<string, string> $shop
 * @return list<array<string, mixed>>
 */
function resurrection_equipment_rows(array $shop, int $tier): array {
    $rows = [];
    $listed = $shop['kind'] === 'weapon'
        ? db_query('SELECT * FROM ' . db_prefix('weapons') . ' WHERE level=? ORDER BY damage ASC', true, [$tier])
        : db_query('SELECT * FROM ' . db_prefix('armor') . ' WHERE level=? ORDER BY value', true, [$tier]);
    foreach ($listed as $row) {
        // Named as each shop's page named it, so that a reader, and the module guide's test, finds the hook.
        $row = $shop['kind'] === 'weapon' ? modulehook('modify-weapon', $row) : modulehook('modify-armor', $row);
        if (isset($row['skip']) && $row['skip'] === true) continue;
        $rows[] = $row;
    }
    return $rows;
}

/**
 * One row of the shop: the item's name, what it does for the player, and its button, or its price in gray with how short
 * they are. The price is what is really paid, the trade-in taken off; where the trade-in is worth more, what comes back.
 * @param array<string, string> $shop
 * @param array<string, mixed> $row
 * @return array{html: string, short: bool} whether gold is what is short
 */
function resurrection_equipment_row(array $shop, array $row, int $tier): array {
    global $session;
    $tradein = resurrection_equipment_tradein($shop);
    $value = $row['value'];
    $stat = $row[$shop['stat']];
    $unavailable = isset($row['unavailable']) && $row['unavailable'] == true;
    $affordable = $value <= ($session['user']['gold'] + $tradein);
    $price = isset($row['alternatetext']) && $row['alternatetext'] > ''
        ? resurrection_appoencode_closed(holidayize((string)translate_inline($row['alternatetext']), 'output'))
        : resurrection_shop_plain(resurrection_shop_price((int)$value - $tradein));
    $difference = $stat - $session['user'][$shop['itemstat']];
    $line = resurrection_plain_text(resurrection_shop_format($shop['kind'] === 'weapon' ? 'Damage %s' : 'Defense %s', [resurrection_shop_number($stat)]));
    if ($difference > 0) $line .= ' <span class="rz-up">+' . resurrection_plain_text(resurrection_shop_number($difference)) . '</span>';
    elseif ($difference < 0) $line .= ' <span class="rz-down">&minus;' . resurrection_plain_text(resurrection_shop_number(-$difference)) . '</span>';
    $name = (string)$row[$shop['name']];
    if ($affordable && !$unavailable) {
        $verb = translate_inline('Buy');
        $side = resurrection_equipment_button($shop, (int)$row[$shop['id']], $tier, (string)$value, resurrection_shop_face($verb, $price),
            resurrection_shop_label($verb, $name, html_entity_decode(strip_tags($price), ENT_QUOTES, 'UTF-8')));
    } else {
        $short = $affordable ? '' : resurrection_shop_missing((int)$value - $tradein - (int)$session['user']['gold'], 0, false);
        $side = resurrection_shop_short($price, $short);
    }
    return ['html' => resurrection_shop_row(['name' => resurrection_shop_name($name), 'line' => $line, 'side' => $side, 'far' => !$affordable || $unavailable]),
        'short' => !$affordable];
}

/**
 * The shop's page under its title (maintenance task 58): what the player has, then what is for sale, the items better than
 * theirs first and the rest folded away, then $story, resurrection_shop_story()'s. $rows are resurrection_equipment_rows()'s.
 * @param array<string, string> $shop
 * @param list<array<string, mixed>> $rows
 */
function resurrection_equipment_listing(array $shop, int $tier, array $rows, string $story = ''): void {
    global $session;
    $tradein = resurrection_equipment_tradein($shop);
    $weapon = $shop['kind'] === 'weapon';
    $own = (string)$session['user'][$shop['item']];
    $stat = $session['user'][$shop['itemstat']];
    $line = resurrection_shop_format($weapon ? 'Damage %s.' : 'Defense %s.', [resurrection_shop_number($stat)]);
    if ($tradein > 0) $line .= ' ' . resurrection_shop_format('Worth %s gold in trade.', [number_format($tradein)]);
    $spend = '<div class="rz-spend"><b>' . resurrection_plain_text(resurrection_shop_format('%s gold', [number_format((int)$session['user']['gold'] + $tradein)])) . '</b><p>'
        . resurrection_plain_text(translate_inline($tradein > 0 ? 'to spend, trade-in included' : 'to spend')) . '</p></div>';
    $html = resurrection_shop_card($weapon ? 'weapon' : 'armor',
        resurrection_shop_name((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('Your %s'), [$own])),
        resurrection_plain_text($line), $spend);
    $better = $others = [];
    $short = false;
    foreach ($rows as $row) {
        $made = resurrection_equipment_row($shop, $row, $tier);
        $short = $short || $made['short'];
        if ($row[$shop['stat']] > $stat) $better[] = $made['html'];
        else $others[] = $made['html'];
    }
    $html .= resurrection_shop_head((string)translate_inline('Better Than Yours'));
    $html .= $better === [] ? resurrection_shop_note(resurrection_plain_text(translate_inline('Nothing here is better than yours.')), 'rz-shop-said')
        : resurrection_shop_rows($better);
    $html .= resurrection_shop_bank($short);
    if ($others !== []) {
        $summary = count($others) === 1 ? translate_inline('1 more that is no better than yours')
            : resurrection_shop_format('%s more that are no better than yours', [number_format(count($others))]);
        $html .= '<details class="rz-weaker"><summary>' . resurrection_plain_text($summary) . '</summary>' . resurrection_shop_rows($others) . '</details>';
    }
    rawoutput((string)tlbutton_pop() . $html . $story);
}

/**
 * A refused purchase with a reason that is true now (maintenance task 58): the shop's own line when the item is not offered,
 * with "Try again?" as its last line, and 1.1.2's story of the theft, which ends in the street, when it is out of reach.
 * Returns when neither is true.
 * @param array<string, string> $shop
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_equipment_reason(array $shop, int $id, array $texts, array $schemas): void {
    global $session;
    $row = resurrection_equipment_offered($shop, $id, resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']));
    tlschema($schemas['title']);
    $title = translate_inline($texts['title']);
    tlschema();
    if ($row === null) {
        $lines = resurrection_equipment_gone($texts, $schemas);
        tlschema($shop['kind']);
        $way = [translate_inline('Return to the shop'), $shop['page']];
        tlschema();
        resurrection_shop_refuse($title, $lines, $way);
    }
    if ($row['value'] <= ($session['user']['gold'] + resurrection_equipment_tradein($shop))) return;
    tlschema($schemas['notenoughgold']);
    $story = resurrection_shop_words($texts['notenoughgold'], [$row[$shop['name']]]);
    tlschema();
    resurrection_shop_refuse($title, [$story], null);
}

/**
 * What the shop says of an item that is not there: its own line, then "Try again?".
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 * @return list<string>
 */
function resurrection_equipment_gone(array $texts, array $schemas): array {
    tlschema($schemas['nosuchweapon']);
    $gone = resurrection_shop_words($texts['nosuchweapon']);
    tlschema();
    tlschema($schemas['tryagain']);
    $again = resurrection_shop_words($texts['tryagain']);
    tlschema();
    return [$gone, $again];
}

/**
 * A Buy button's press (maintenance task 58): the same checks in the same order, on the locked account, then what came of it
 * at the top of the page, with the shop as it is now under it: what the player has, what is for sale and what they have left.
 * The story is not told again. $paid is the texts' key of what the shop says of a purchase, 'payweapon' or 'payarmor'.
 * @param array<string, string> $shop
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_equipment_press(array $shop, array $texts, array $schemas, string $paid): void {
    global $session;
    try {
        $id = resurrection_equipment_request();
    } catch (InvalidArgumentException $error) { resurrection_equipment_failure($error); }
    // A form sent again gets the page its first press gave; then the request's own token, before anything is read for the form's.
    resurrection_require_post();
    resurrection_fight_form_again();
    $scope = $shop['kind'] . '-buy-' . $id;
    $tier = resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']);
    $offered = resurrection_equipment_offered($shop, $id, $tier);
    // The price the button said: the item's value now, or for an item that is not there, what the form showed, so that the
    // purchase can say what became of it.
    $price = $offered === null ? resurrection_shop_price_shown($scope) : (string)$offered['value'];
    $why = static function () use ($shop, $id, $texts, $schemas): void { resurrection_equipment_reason($shop, $id, $texts, $schemas); };
    resurrection_shop_consume($scope, resurrection_equipment_context($shop, $id, $tier, $price), $why);
    $had = (float)$session['user'][$shop['itemstat']];
    try {
        $purchase = resurrection_player_mutation(fn () => resurrection_equipment_purchase($shop, $id, $price));
    } catch (DomainException $error) {
        $why();
        resurrection_equipment_failure($error);
    } catch (Throwable $error) { resurrection_equipment_failure($error); }
    if ($purchase['outcome'] === 'short') {
        // The price was raised as the purchase ran: the story, and nothing changes.
        $why();
        resurrection_equipment_failure(new DomainException('Item repriced.'));
    }
    if ($purchase['outcome'] === 'missing') {
        resurrection_shop_answer((string)translate_inline('Nothing Bought'), resurrection_equipment_gone($texts, $schemas), [], true);
    } else {
        $name = (string)$purchase['row'][$shop['name']];
        tlschema($schemas[$paid]);
        $words = resurrection_shop_words($texts[$paid], $shop['kind'] === 'weapon' ? [$purchase['old'], $name] : [$purchase['old'], $name, $name]);
        tlschema();
        $stat = (float)$session['user'][$shop['itemstat']];
        $change = $stat - $had;
        $gained = $shop['kind'] === 'weapon' ? 'damage' : 'defense';
        if ($change > 0) $more = resurrection_shop_format($gained . ', %s more', [resurrection_shop_number($change)]);
        elseif ($change < 0) $more = resurrection_shop_format($gained . ', %s less', [resurrection_shop_number(-$change)]);
        else $more = translate_inline($gained . ', no change');
        resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('Your New %s'), [$name]), [$words],
            [[$shop['item'], resurrection_shop_number($purchase['row'][$shop['stat']]), $more]], false, '', $purchase['heard'] ?? '');
    }
    $tier = resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']);
    resurrection_equipment_listing($shop, $tier, resurrection_equipment_rows($shop, $tier));
}

/** A purchase POST carries only the protected fields; the item is the URL's id. */
function resurrection_equipment_request(): int {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
    $id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
    if ($id < 1) throw new InvalidArgumentException('Missing item.');
    return $id;
}

/**
 * A shop refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way out,
 * back to the shop the request came from (weapons.php or armor.php; a GET only shows it); the Shades for the dead.
 */
function resurrection_equipment_refuse(int $status, string $message): never {
    global $session, $SCRIPT_NAME;
    $shop = ($SCRIPT_NAME ?? '') === 'armor.php' ? 'armor.php' : 'weapons.php';
    $title = is_string($GLOBALS['texts']['title'] ?? null) ? $GLOBALS['texts']['title'] : ($shop === 'armor.php' ? 'Pegasus Armor' : "MightyE's Weaponry");
    resurrection_refuse_page($status, $message, $title, $message, !empty($session['user']['alive']) ? ['Return to the shop', $shop] : null);
}

function resurrection_equipment_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_equipment_refuse(400, 'Invalid purchase request.');
    if ($error instanceof DomainException) resurrection_equipment_refuse(409, 'Your purchase changed. Return to the shop and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_equipment_refuse(500, 'Nothing was changed. Return to the shop and try again.');
}
