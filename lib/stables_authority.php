<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';

/**
 * A mount row, bound by id. Inside a purchase it is read under lock ($lock), so a mount the editor deactivates or
 * deletes meanwhile is seen as it is once that change commits, not as an earlier snapshot.
 * @return array<string, mixed>|null
 */
function resurrection_stables_mount(int $id, bool $lock = false): ?array {
    if ($id < 1) return null;
    $rows = db_query('SELECT * FROM ' . db_prefix('mounts') . ' WHERE mountid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$id]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * A mount the stables offer this player: the 1.1.2 listing's rule (active, stabled here or everywhere,
 * dragon-kill cost met), which only the listing applied.
 * @param array<string, mixed> $mount
 */
function resurrection_stables_offered(array $mount): bool {
    global $session;
    return (int)$mount['mountactive'] === 1 &&
        in_array((string)$mount['mountlocation'], ['all', (string)$session['user']['location']], true) &&
        (int)$mount['mountdkcost'] <= (int)$session['user']['dragonkills'];
}

/**
 * A mount's stored buff, checked and normalized by the mount buff schema (BuffState::mount()); a malformed one stops
 * the action before anything is charged.
 * @param array<string, mixed> $mount
 * @return array<string, mixed>
 */
function resurrection_stables_buff(array $mount): array {
    global $session;
    try {
        return \Resurrection\Game\BuffState::mount(\Resurrection\Security\ScalarState::read($mount['mountbuff']), $session['user']);
    } catch (DomainException $error) {
        throw new UnexpectedValueException('Invalid stored mount buff.');
    }
}

/**
 * A stables form is bound to its action, the mount, the player's mount, purse, place, feeding and mount buff, and since
 * maintenance task 58 the price its button says (resurrection_stables_price()).
 */
function resurrection_stables_context(string $op, int $id, string $price): string {
    global $session;
    $state = [$op, $id];
    foreach (['acctid','hashorse','gold','gems','location','dragonkills','level','fedmount'] as $key) $state[] = (string)$session['user'][$key];
    $buff = $session['bufflist']['mount'] ?? null;
    $state[] = is_array($buff) ? (string)($buff['rounds'] ?? '') : null;
    return resurrection_shop_context($price, $state);
}

/**
 * What the player's own mount is worth to Merick: two thirds of its price, rounded (1.1.2); nothing without one.
 * @param array<string, mixed>|false|null $own
 * @return array{0: int, 1: int} gold, gems
 */
function resurrection_stables_repay(array|false|null $own): array {
    if (!$own) return [0, 0];
    return [(int)round($own['mountcostgold'] * 2 / 3, 0), (int)round($own['mountcostgems'] * 2 / 3, 0)];
}

/** The day's feed for the player's mount (1.1.2): their level times the mount's feed cost, rounded. */
function resurrection_stables_grub(): int {
    global $session, $playermount;
    return $playermount ? (int)round($session['user']['level'] * $playermount['mountfeedcost'], 0) : 0;
}

/**
 * The price a form's button said, as the token is bound to it: for a purchase the mount's cost and what the player's own is
 * worth, for a sale that worth, for feeding the day's feed.
 * @param array<string, mixed>|null $mount
 */
function resurrection_stables_price(string $op, ?array $mount = null): string {
    global $playermount;
    if ($op === 'feed') return (string)resurrection_stables_grub();
    $repay = resurrection_stables_repay($playermount);
    if ($op === 'confirmsell') return implode(',', $repay);
    return implode(',', [(int)($mount['mountcostgold'] ?? 0), (int)($mount['mountcostgems'] ?? 0), ...$repay]);
}

/**
 * What an animal does, in one line: the forest fights it adds or takes a day, and how long it fights beside its rider. A
 * stored buff that cannot be read says nothing of that.
 * @param array<string, mixed> $mount
 */
function resurrection_stables_about(array $mount): string {
    $fights = (int)$mount['mountforestfights'];
    if ($fights === 1) $words = [translate_inline('1 more forest fight a day.')];
    elseif ($fights > 1) $words = [resurrection_shop_format('%s more forest fights a day.', [number_format($fights)])];
    elseif ($fights === -1) $words = [translate_inline('1 fewer forest fight a day.')];
    elseif ($fights < -1) $words = [resurrection_shop_format('%s fewer forest fights a day.', [number_format(-$fights)])];
    else $words = [translate_inline('No extra forest fights.')];
    $rounds = resurrection_stables_rounds($mount);
    if ($rounds === 1) $words[] = translate_inline('Fights beside you for 1 round.');
    elseif ($rounds !== null && $rounds > 1) $words[] = resurrection_shop_format('Fights beside you for %s rounds.', [number_format($rounds)]);
    elseif ($rounds !== null && $rounds < 0) $words[] = translate_inline('Fights beside you all day.');
    return resurrection_plain_text(implode(' ', $words));
}

/**
 * The rounds an animal's buff lasts, -1 for all day, or null where its stored buff says none or cannot be read.
 * @param array<string, mixed> $mount
 */
function resurrection_stables_rounds(array $mount): ?int {
    try {
        $rounds = resurrection_stables_buff($mount)['rounds'] ?? null;
    } catch (Throwable) {
        return null;
    }
    return is_numeric($rounds) && (int)$rounds !== 0 ? (int)$rounds : null;
}

/**
 * The stables under their title (maintenance task 58): the player's animal, with what they can do with it, the animals
 * Merick offers them by category, what the prices have taken off, what he offers for theirs, then $story.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_stables_listing(array $texts, array $schemas, string $story = ''): void {
    global $session, $playermount;
    require_once __DIR__ . '/mountname.php';
    $has = $session['user']['hashorse'] > 0;
    $own = $playermount ?: null;
    [$repaygold, $repaygems] = resurrection_stables_repay($own);
    $goldshort = false;
    $html = '';
    $lcname = '';
    if ($has && $own !== null) {
        [$name, $lcname] = getmountname();
        $price = resurrection_shop_amounts($repaygold, $repaygems);
        $verb = translate_inline('Sell');
        $does = resurrection_shop_link('stables.php?op=sellmount', resurrection_shop_face($verb, resurrection_plain_text($price)),
            resurrection_shop_label($verb, (string)$name, $price), 'rz-ware-button');
        // Feeding is offered until the animal has been fed today; it can be pressed with too little gold, since Merick answers.
        if (getsetting("allowfeed", 0) && $session['user']['fedmount'] == 0) {
            $grub = resurrection_stables_grub();
            $goldshort = $grub > $session['user']['gold'];
            $price = resurrection_shop_amounts($grub);
            $verb = translate_inline('Feed');
            $bound = resurrection_stables_price('feed');
            $does .= resurrection_shop_form('stables.php?op=feed', 'stables-feed', static fn (): string => resurrection_stables_context('feed', 0, $bound),
                resurrection_shop_face($verb, resurrection_plain_text($price)), resurrection_shop_label($verb, (string)$name, $price), 'rz-ware-button');
        }
        // The row says what it is beside a name of its own, "Biscuit the Pony", as the panel does, where the row has both
        // (resurrection_mount_named(), maintenance task 87).
        $html .= resurrection_shop_card('mount', resurrection_shop_name((string)(isset($own['mountkind']) ? $own['mountname'] : $name)), resurrection_stables_about($own), '<div class="rz-yours-does">' . $does . '</div>');
    }
    $result = db_query("SELECT * FROM " . db_prefix("mounts") . " WHERE mountactive=1 AND mountlocation IN ('all',?) ORDER BY mountcategory,mountcostgems,mountcostgold",
        true, [(string)$session['user']['location']]);
    $category = '';
    $rows = [];
    while ($mount = db_fetch_assoc($result)) {
        if ($mount['mountdkcost'] > $session['user']['dragonkills']) continue;
        if ($category != $mount['mountcategory']) {
            $html .= resurrection_shop_rows($rows);
            $rows = [];
            $category = $mount['mountcategory'];
            $html .= resurrection_shop_head((string)$category);
        }
        $id = (int)$mount['mountid'];
        $goldcost = (int)$mount['mountcostgold'] - $repaygold;
        $gemcost = (int)$mount['mountcostgems'] - $repaygems;
        $price = resurrection_shop_price($goldcost, $gemcost);
        $affordable = $session['user']['gold'] + $repaygold >= $mount['mountcostgold'] && $session['user']['gems'] + $repaygems >= $mount['mountcostgems'];
        $name = (string)$mount['mountname'];
        $ask = 'stables.php?op=buymount&id=' . $id;
        if (!$affordable) {
            $goldshort = $goldshort || $goldcost > $session['user']['gold'];
            $short = resurrection_shop_missing($goldcost - (int)$session['user']['gold'], $gemcost - (int)$session['user']['gems'], $goldcost > 0 && $gemcost > 0);
            // A quiet link to the answer, Merick's sideways look: nothing is asked and nothing taken.
            $side = resurrection_shop_short(resurrection_plain_text($price), $short, $ask, trim(full_sanitize($name)) . ', ' . $price . ', ' . $short);
        } elseif ($has) {
            // "Trade Up" when it costs more than the player's own did, in the order the list is in: gems, then gold.
            $verb = translate_inline($own === null || [(int)$mount['mountcostgems'], (int)$mount['mountcostgold']] > [(int)$own['mountcostgems'], (int)$own['mountcostgold']]
                ? 'Trade Up' : 'Trade');
            $side = resurrection_shop_link($ask, resurrection_shop_face($verb, resurrection_plain_text($price)), resurrection_shop_label($verb, $name, $price), 'rz-ware-button');
        } else {
            $verb = translate_inline('Buy');
            $bound = resurrection_stables_price('confirmbuy', $mount);
            $side = resurrection_shop_form('stables.php?op=confirmbuy&id=' . $id, 'stables-confirmbuy-' . $id,
                static fn (): string => resurrection_stables_context('confirmbuy', $id, $bound),
                resurrection_shop_face($verb, resurrection_plain_text($price)), resurrection_shop_label($verb, $name, $price), 'rz-ware-button');
        }
        $rows[] = resurrection_shop_row(['name' => resurrection_shop_name($name), 'line' => resurrection_stables_about($mount),
            'more' => (string)$mount['mountdesc'] === '' ? '' : resurrection_shop_name((string)$mount['mountdesc']), 'side' => $side, 'far' => !$affordable]);
    }
    $html .= resurrection_shop_rows($rows);
    if ($has && $own !== null && ($repaygold > 0 || $repaygems > 0)) {
        $html .= resurrection_shop_note(resurrection_shop_plain(resurrection_shop_format("Prices have %s's %s taken off.",
            [full_sanitize((string)$lcname), resurrection_shop_amounts($repaygold, $repaygems)])));
    }
    $html .= resurrection_shop_bank($goldshort);
    if ($has) {
        // 1.1.2's line, under the list as it was.
        tlschema($schemas['offer']);
        $offer = resurrection_shop_words($texts['offer'], [number_format($repaygold), number_format($repaygems), $lcname]);
        $buttons = (string)tlbutton_pop();
        tlschema();
        $html .= resurrection_shop_note($buttons . resurrection_appoencode_closed(resurrection_shop_trim(resurrection_village_plain($offer))), 'rz-shop-said');
    }
    rawoutput((string)tlbutton_pop() . $html . $story);
}

/**
 * The question before a sale or a trade, on a page without a picture (maintenance task 58): what the player gets or pays,
 * how their forest fights a day change, then Merick's own question whole. $mount is the animal traded for, null for a sale.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 * @param array<string, mixed>|null $mount
 */
function resurrection_stables_ask(array $texts, array $schemas, ?array $mount): void {
    global $session, $playermount;
    require_once __DIR__ . '/mountname.php';
    resurrection_page_without_picture();
    $own = $playermount ?: null;
    [$name, $lcname] = getmountname();
    if ((string)$name === '') [$name, $lcname] = [translate_inline('your mount'), translate_inline('your mount')];
    [$repaygold, $repaygems] = resurrection_stables_repay($own);
    $lines = [];
    if ($mount === null) {
        $title = resurrection_shop_format('Sell %s?', [$name]);
        $amount = resurrection_shop_amounts($repaygold, $repaygems);
        if ($amount !== '') $lines[] = resurrection_shop_format('You get %s.', [$amount]);
    } else {
        $title = resurrection_shop_format('Trade %s for the %s?', [$name, (string)$mount['mountname']]);
        $goldcost = (int)$mount['mountcostgold'] - $repaygold;
        $gemcost = (int)$mount['mountcostgems'] - $repaygems;
        $pay = resurrection_shop_amounts(max(0, $goldcost), max(0, $gemcost));
        $back = resurrection_shop_amounts(max(0, -$goldcost), max(0, -$gemcost));
        if ($pay !== '' && $back !== '') $lines[] = resurrection_shop_format('You pay %s and get %s back.', [$pay, $back]);
        elseif ($pay !== '') $lines[] = resurrection_shop_format('You pay %s.', [$pay]);
        elseif ($back !== '') $lines[] = resurrection_shop_format('You get %s back.', [$back]);
    }
    $old = $own === null ? 0 : (int)$own['mountforestfights'];
    if ($mount === null) {
        if ($old === 1) $lines[] = resurrection_shop_format('You lose the forest fight %s adds each day.', [$lcname]);
        elseif ($old > 1) $lines[] = resurrection_shop_format('You lose the %s forest fights %s adds each day.', [number_format($old), $lcname]);
        elseif ($old === -1) $lines[] = resurrection_shop_format('You get back the forest fight %s takes each day.', [$lcname]);
        elseif ($old < -1) $lines[] = resurrection_shop_format('You get back the %s forest fights %s takes each day.', [number_format(-$old), $lcname]);
        else $lines[] = translate_inline('Your forest fights a day stay the same.');
    } else {
        $change = (int)$mount['mountforestfights'] - $old;
        if ($change === 1) $lines[] = translate_inline('1 more forest fight a day than now.');
        elseif ($change > 1) $lines[] = resurrection_shop_format('%s more forest fights a day than now.', [number_format($change)]);
        elseif ($change === -1) $lines[] = translate_inline('1 fewer forest fight a day than now.');
        elseif ($change < -1) $lines[] = resurrection_shop_format('%s fewer forest fights a day than now.', [number_format(-$change)]);
        else $lines[] = translate_inline('Your forest fights a day stay the same.');
    }
    tlschema($schemas['confirmsale']);
    $asked = resurrection_shop_words($texts['confirmsale'], [$session['user']['sex'] ? $texts['lass'] : $texts['lad']]);
    tlschema();
    if ($mount === null) {
        $verb = translate_inline('Sell It');
        $bound = resurrection_stables_price('confirmsell');
        $button = resurrection_shop_form('stables.php?op=confirmsell', 'stables-confirmsell', static fn (): string => resurrection_stables_context('confirmsell', 0, $bound),
            resurrection_shop_face($verb, ''), resurrection_shop_label($verb, (string)$name, resurrection_shop_amounts($repaygold, $repaygems)), 'rz-button-danger');
    } else {
        $id = (int)$mount['mountid'];
        $verb = translate_inline('Trade');
        $bound = resurrection_stables_price('confirmbuy', $mount);
        $button = resurrection_shop_form('stables.php?op=confirmbuy&id=' . $id, 'stables-confirmbuy-' . $id,
            static fn (): string => resurrection_stables_context('confirmbuy', $id, $bound), resurrection_shop_face($verb, ''),
            resurrection_shop_label($verb, (string)$mount['mountname'], resurrection_shop_price((int)$mount['mountcostgold'] - $repaygold, (int)$mount['mountcostgems'] - $repaygems)));
    }
    addnav('', 'stables.php');
    $keep = '<a class="button" href="stables.php">' . resurrection_plain_text(resurrection_shop_format('Keep %s', [$name])) . '</a>';
    $html = (string)tlbutton_pop() . '<section class="rz-ask rz-shop-ask" aria-labelledby="rz-shop-ask-title"><h2 id="rz-shop-ask-title">' . resurrection_plain_text($title) . '</h2>';
    foreach ($lines as $line) $html .= '<p>' . resurrection_shop_plain((string)$line) . '</p>';
    $html .= '<p>' . resurrection_appoencode_closed(resurrection_shop_trim(resurrection_village_plain($asked))) . '</p><div class="rz-askbar">' . $button . $keep . '</div></section>';
    rawoutput($html);
}

/**
 * Merick's sideways look at an animal the player cannot pay for (1.1.2's toolittle), as the line under the answer.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 * @param array<string, mixed> $mount
 */
function resurrection_stables_toolittle(array $texts, array $schemas, array $mount): string {
    tlschema($schemas['toolittle']);
    $words = resurrection_shop_words($texts['toolittle'], [(string)$mount['mountname'], number_format((int)$mount['mountcostgold']), number_format((int)$mount['mountcostgems'])]);
    tlschema();
    return $words;
}

/**
 * Merick's word for an animal the stables do not offer (1.1.2's nosuchbeast).
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_stables_nosuch(array $texts, array $schemas): string {
    tlschema($schemas['nosuchbeast']);
    $words = resurrection_shop_words($texts['nosuchbeast']);
    tlschema();
    return $words;
}

/**
 * The headline for an animal the player cannot pay for.
 * @param array<string, mixed> $mount
 */
function resurrection_stables_short_headline(array $mount): string {
    return (string)resurrection_shop_format('Not Enough for the %s', [(string)$mount['mountname']]);
}

/**
 * The reason a refused purchase or feeding gives, when one is true now (maintenance task 58); the way back is the stables.
 * Returns when none is.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_stables_reason(string $op, int $id, array $texts, array $schemas): void {
    global $session, $playermount;
    $line = null;
    if ($op === 'confirmbuy') {
        $mount = resurrection_stables_mount($id);
        if ($mount === null || !resurrection_stables_offered($mount)) $line = resurrection_stables_nosuch($texts, $schemas);
        else {
            [$repaygold, $repaygems] = resurrection_stables_repay($playermount);
            if ($session['user']['gold'] + $repaygold < $mount['mountcostgold'] || $session['user']['gems'] + $repaygems < $mount['mountcostgems']) {
                $line = resurrection_stables_toolittle($texts, $schemas, $mount);
            }
        }
    } elseif ($op === 'feed' && $session['user']['hashorse'] > 0 && $playermount) {
        if (getsetting("allowfeed", 0) && $session['user']['fedmount'] != 0) {
            // Fed already today: what Merick said as he fed it.
            tlschema($schemas['mountfull']);
            $line = resurrection_shop_words($texts['mountfull'], [$session['user']['sex'] ? $texts['lass'] : $texts['lad'],
                (($playermount['basename'] ?? '') ? $playermount['basename'] : $playermount['mountname'])]);
            tlschema();
        } elseif ($session['user']['gold'] < resurrection_stables_grub()) {
            require_once __DIR__ . '/mountname.php';
            [, $lcname] = getmountname();
            tlschema($schemas['nofeedgold']);
            $line = resurrection_shop_words($texts['nofeedgold'], [$lcname]);
            tlschema();
        }
    }
    if ($line === null) return;
    tlschema($schemas['title']);
    $title = translate_inline($texts['title']);
    tlschema();
    $way = [translate_inline('Return to the stables'), 'stables.php'];
    resurrection_shop_refuse($title, [$line], $way);
}

/** The mount id from the URL: a positive integer. */
function resurrection_stables_id(): int {
    $id = \Resurrection\Http\Input::integer($_GET, 'id', 0, 1);
    if ($id < 1) throw new InvalidArgumentException('Missing mount.');
    return $id;
}

/** A stables POST carries only the protected fields. */
function resurrection_stables_fields(): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
}

/**
 * A stables refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one way out,
 * back to the stables (a GET of stables.php only shows them); the Shades for the dead.
 */
function resurrection_stables_refuse(int $status, string $message): never {
    global $session;
    $title = is_string($GLOBALS['texts']['title'] ?? null) ? $GLOBALS['texts']['title'] : "Merick's Stables";
    resurrection_refuse_page($status, $message, $title, $message, !empty($session['user']['alive']) ? ['Return to the stables', 'stables.php'] : null);
}

function resurrection_stables_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_stables_refuse(400, 'Invalid stables request.');
    if ($error instanceof DomainException) resurrection_stables_refuse(409, 'Your stable situation changed. Return to the stables and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_stables_refuse(500, 'Nothing was changed. Return to the stables and try again.');
}
