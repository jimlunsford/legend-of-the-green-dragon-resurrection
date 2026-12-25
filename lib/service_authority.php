<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';

/*
 * Paid player services: the mercenary camp (hire, heal a companion), the healer (potions, heal a companion) and the
 * gypsy seance. 1.1.2 charged on a GET, guarded only by allowed navigation, and the camp and the healer's companion
 * heal took the price from the URL. Now a GET shows a confirming form (at the healer, since maintenance task 54, the
 * page with a form for each potion and companion); only its POST, with CSRF and a one-use intent bound to the player's
 * current state, charges, on the locked account inside resurrection_player_mutation(), with the price and eligibility
 * worked out by the server. Prices, formulas, texts and hooks are 1.1.2's.
 */

/**
 * A form's intent context: the action, its target, and the player state that priced and offered it.
 * @param list<int|string> $extra the price the form showed
 */
function resurrection_service_context(string $action, string $target, array $extra = []): string {
    global $session, $companions;
    $state = [$action, $target];
    foreach (['acctid', 'gold', 'gems', 'level', 'dragonkills', 'location', 'hitpoints', 'maxhitpoints'] as $key) {
        $state[] = (string)$session['user'][$key];
    }
    $state[] = \Resurrection\Game\CompanionState::encode(is_array($companions) ? $companions : []);
    return hash('sha256', json_encode([...$state, ...$extra], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The protected POST form for a service; its button reads like the 1.1.2 link.
 * @param string|array<int, mixed> $label translated LoGD text, or a format array as addnav() takes it (translated here).
 */
function resurrection_service_form(string $url, string $scope, string $context, string|array $label, bool $primary = false): void {
    addnav('', $url);
    rawoutput("<form method='POST' action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>" .
        resurrection_action_fields($scope, $context) . "<button type='submit' class='" . resurrection_button_class($primary) . "'>");
    if (is_array($label)) output(...$label); else output_notl('%s', $label);
    rawoutput('</button></form>');
}

/** A service POST carries only the protected fields. */
function resurrection_service_fields(): void {
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token']) !== []) throw new InvalidArgumentException('Unexpected field.');
}

/**
 * A paid service's refusal in the game's frame (Phase 6 task 27, no dead ends): the same status and message, with one
 * way out, back to the service the request came from ($place: the camp, the gypsy or the healer; a GET only asks);
 * the Shades for the dead.
 */
function resurrection_service_refuse(int $status, string $message, string $place): never {
    global $session;
    $services = [
        'the camp' => ['mercenarycamp.php', 'Return to the camp', is_string($GLOBALS['texts']['title'] ?? null) ? $GLOBALS['texts']['title'] : 'Mercenary Camp'],
        'the gypsy' => ['gypsy.php', 'Return to the gypsy', 'Ze Gypsy Tent'],
        'the healer' => ['healer.php', 'Return to the healer', "Healer's Hut"],
    ];
    [$page, $label, $title] = $services[$place] ?? ['village.php', 'Return to the village', 'Legend of the Green Dragon'];
    resurrection_refuse_page($status, $message, $title, $message, !empty($session['user']['alive']) ? [$label, $page] : null);
}

function resurrection_service_failure(Throwable $error, string $place): never {
    if ($error instanceof InvalidArgumentException) resurrection_service_refuse(400, 'Invalid request.', $place);
    if ($error instanceof DomainException) resurrection_service_refuse(409, "Your situation changed. Return to $place and try again.", $place);
    \Resurrection\Http\FailureLog::record($error); resurrection_service_refuse(500, "Nothing was changed. Return to $place and try again.", $place);
}

function resurrection_service_posted(): bool {
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/**
 * A companion's healing price, as the mercenary camp and the healer listed it in 1.1.2, or null when it cannot be
 * healed (cannotbehealed, or not hurt).
 * @param array<string, mixed> $companion
 */
function resurrection_companion_heal_cost(array $companion): ?int {
    global $session;
    if (isset($companion['cannotbehealed']) && $companion['cannotbehealed'] == true) return null;
    $points = $companion['maxhitpoints'] - $companion['hitpoints'];
    if ($points <= 0) return null;
    return (int)round(log($session['user']['level'] + 1) * ($points + 10) * 1.33);
}

/** The companion key from the URL: one the player leads now (1.1.2 created an empty companion for any other). */
function resurrection_companion_key(): string {
    global $companions;
    $name = \Resurrection\Http\Input::string($_GET, 'name');
    if ($name === '' || !is_array($companions) || !array_key_exists($name, $companions)) throw new DomainException('No such companion.');
    return $name;
}

/**
 * Heal a companion to full on the locked account: the server's price, the player's gold. Returns the price, or null
 * when the gold is short (nothing changes).
 */
function resurrection_companion_heal(string $name, bool $log): ?int {
    global $session, $companions;
    if (!isset($companions[$name])) throw new DomainException('No such companion.');
    $cost = resurrection_companion_heal_cost($companions[$name]);
    if ($cost === null) throw new DomainException('Nothing to heal.');
    if ($session['user']['gold'] < $cost) return null;
    $companions[$name]['hitpoints'] = $companions[$name]['maxhitpoints'];
    $session['user']['gold'] -= $cost;
    if ($log) debuglog("spent $cost gold on healing a companion", false, false, "healcompanion", $cost);
    return $cost;
}

/**
 * A companion the camp offers this player, by id: the 1.1.2 listing's rule (active, here or everywhere, dragon-kill
 * cost met), which only the listing applied. Inside a hire the row is read under lock.
 * @return array<string, mixed>|null
 */
function resurrection_mercenary_offered(int $id, bool $lock = false): ?array {
    global $session;
    $rows = db_query('SELECT * FROM ' . db_prefix('companions') . ' WHERE companionid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$id]);
    if (count($rows) !== 1) return null;
    $row = $rows[0];
    if ((int)$row['companionactive'] !== 1 || (int)$row['companioncostdks'] > (int)$session['user']['dragonkills'] ||
        !in_array((string)$row['companionlocation'], ['all', (string)$session['user']['location']], true)) return null;
    return $row;
}

/**
 * The camp's listing rule for a link: affordable and not already following the player.
 * @param array<string, mixed> $row the row after the alter-companion hook
 */
function resurrection_mercenary_affordable(array $row): bool {
    global $session, $companions;
    return $session['user']['gold'] >= $row['companioncostgold'] && $session['user']['gems'] >= $row['companioncostgems'] &&
        !isset($companions[$row['name']]);
}

/**
 * A companion as a hire makes it at the player's level (1.1.2): the per-level stats added, its hit points full, then the
 * alter-companion hook. The camp's row and the hire both take their figures here, so that the two cannot differ.
 * @param array<string, mixed> $row the companions row
 * @return array<string, mixed>
 */
function resurrection_mercenary_scaled(array $row): array {
    global $session;
    $row['attack'] = $row['attack'] + $row['attackperlevel'] * $session['user']['level'];
    $row['defense'] = $row['defense'] + $row['defenseperlevel'] * $session['user']['level'];
    $row['maxhitpoints'] = $row['maxhitpoints'] + $row['maxhitpointsperlevel'] * $session['user']['level'];
    $row['hitpoints'] = $row['maxhitpoints'];
    return modulehook("alter-companion", $row);
}

/**
 * A companions row's stored abilities, checked by the abilities schema (src/Game/CompanionState.php).
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function resurrection_mercenary_abilities(array $row): array {
    return \Resurrection\Game\CompanionState::abilities(\Resurrection\Security\ScalarState::read($row['abilities']));
}

/**
 * A hire form is bound to the companion, the price it showed and the player state.
 * @param array<string, mixed> $row the row after the alter-companion hook
 */
function resurrection_mercenary_context(int $id, array $row): string {
    return resurrection_service_context('mercenary-hire', (string)$id, [(int)$row['companioncostgold'], (int)$row['companioncostgems']]);
}

/**
 * The 1.1.2 hire, on the locked account: stats scaled by level, the alter-companion hook, the abilities schema, the
 * companion limit, then gold and gems at the price the form showed. Outcomes: hired, toomany (1.1.2's text, nothing
 * changes).
 * @param array{0:int, 1:int} $price gold and gems the form showed
 * @return array{outcome:string, row:array<string, mixed>}
 */
function resurrection_mercenary_hire(int $id, array $price): array {
    global $session;
    $row = resurrection_mercenary_offered($id, true);
    if ($row === null) throw new DomainException('Companion not offered.');
    $row = resurrection_mercenary_scaled($row);
    if ([(int)$row['companioncostgold'], (int)$row['companioncostgems']] !== $price) throw new DomainException('Companion repriced.');
    if (!resurrection_mercenary_affordable($row)) throw new DomainException('Companion not affordable.');
    // The stored abilities and the hired companion must pass the companion schema (src/Game/CompanionState.php)
    // before anything is charged or stored. 1.1.2 applied and saved whatever the row held.
    try {
        $row['abilities'] = resurrection_mercenary_abilities($row);
        $hired = apply_companion($row['name'], $row);
    } catch (DomainException $error) {
        throw new UnexpectedValueException('Invalid stored companion.');
    }
    if (!$hired) return ['outcome'=>'toomany', 'row'=>$row];
    $session['user']['gold'] -= $row['companioncostgold'];
    $session['user']['gems'] -= $row['companioncostgems'];
    debuglog("has spent {$row['companioncostgold']} gold and {$row['companioncostgems']} gems on hiring a mercenary ({$row['name']}).");
    return ['outcome'=>'hired', 'row'=>$row];
}

// ---------------------------------------------------------------------------------------------------------------------
// The camp's page (Maintenance task 58): the wounded, then who is for hire.
// ---------------------------------------------------------------------------------------------------------------------

/** The scope of the camp's form that heals one companion: a token each, since a page may offer several. */
function resurrection_camp_heal_scope(string $name): string {
    return 'mercenary-heal-' . hash('sha256', $name);
}

/**
 * The wounded, while someone is hurt and no module blocks the healing: the heading, the surgeon's lines, a row each, and
 * under them the surgeon's words for an empty purse where one cannot be paid for.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 * @return array{html: string, short: bool} whether gold is what is short
 */
function resurrection_camp_wounded(array $texts, array $schemas): array {
    global $session, $companions;
    require_once __DIR__ . '/shop_view.php';
    $rows = [];
    $short = false;
    foreach (is_array($companions) ? $companions : [] as $name => $companion) {
        $cost = resurrection_companion_heal_cost($companion);
        $url = 'mercenarycamp.php?op=heal&name=' . rawurlencode((string)$name);
        if ($cost === null || is_blocked($url)) continue;
        $price = resurrection_shop_amounts($cost);
        $who = (string)$companion['name'];
        if ($session['user']['gold'] >= $cost) {
            $verb = translate_inline('Heal');
            $side = resurrection_shop_form($url, resurrection_camp_heal_scope((string)$name),
                static fn (): string => resurrection_service_context('mercenary-heal', (string)$name, [$cost]),
                resurrection_shop_face($verb, resurrection_plain_text($price)), resurrection_shop_label($verb, $who, $price), 'rz-ware-button');
        } else {
            $short = true;
            $side = resurrection_shop_short(resurrection_plain_text($price), resurrection_shop_missing($cost - (int)$session['user']['gold'], 0, false));
        }
        $rows[] = resurrection_shop_row(['name' => resurrection_shop_name($who),
            'line' => resurrection_plain_text(resurrection_shop_format('%s of %s hit points', [resurrection_shop_number($companion['hitpoints']),
                resurrection_shop_number($companion['maxhitpoints'])])),
            'side' => $side, 'far' => $session['user']['gold'] < $cost]);
    }
    if ($rows === []) return ['html' => '', 'short' => false];
    tlschema($schemas['healnav']);
    $heading = is_string($texts['healnav']) && $texts['healnav'] !== '' ? (string)translate_inline($texts['healnav']) : '';
    tlschema();
    tlschema($schemas['healtext']);
    $surgeon = resurrection_shop_story(resurrection_shop_lines($texts['healtext']), null, 'rz-shop-lines');
    tlschema();
    $empty = '';
    if ($short) {
        // 1.1.2's words, under the namespace it printed them in.
        tlschema($schemas['healpaid']);
        $empty = resurrection_shop_story(resurrection_shop_lines($texts['healnotenough']), null, 'rz-shop-lines');
        tlschema();
    }
    return ['html' => ($heading === '' ? '' : resurrection_shop_head($heading)) . $surgeon . resurrection_shop_rows($rows) . $empty, 'short' => $short];
}

/**
 * Who is for hire: the heading the menu had, the camp's own line, then a row each, with their numbers as a hire makes them.
 * The companions row is read and alter-companion asked once for each.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 * @return array{html: string, short: bool}
 */
function resurrection_camp_for_hire(array $texts, array $schemas): array {
    global $session, $companions;
    require_once __DIR__ . '/shop_view.php';
    // Bound: 1.1.2 pasted the session location and dragon kills into this query.
    $result = db_query("SELECT * FROM " . db_prefix("companions") . "
				WHERE companioncostdks<=?
				AND (companionlocation = ? OR companionlocation = 'all')
				AND companionactive = 1", true, [(int)$session['user']['dragonkills'], (string)$session['user']['location']]);
    tlschema($schemas['buynav']);
    $heading = (string)translate_inline($texts['buynav']);
    tlschema();
    $line = match (db_num_rows($result)) { 0 => 'nocompanions', 1 => 'onecompanion', default => 'manycompanions' };
    tlschema($schemas[$line]);
    $said = resurrection_shop_story(resurrection_shop_lines($texts[$line]), null, 'rz-shop-lines');
    tlschema();
    tlschema($schemas['hire'] ?? 'mercenarycamp');
    $verb = (string)translate_inline($texts['hire'] ?? 'Hire');
    tlschema();
    $rows = [];
    $short = false;
    while ($row = db_fetch_assoc($result)) {
        $row = resurrection_mercenary_scaled($row);
        $gold = (int)$row['companioncostgold'];
        $gems = (int)$row['companioncostgems'];
        $price = resurrection_shop_amounts($gold, $gems);
        $who = (string)$row['name'];
        $far = false;
        if (isset($companions[$who])) {
            $side = '<p class="rz-short rz-with">' . resurrection_shop_plain(translate_inline('Already with you')) . '</p>';
        } elseif (resurrection_mercenary_affordable($row)) {
            $id = (int)$row['companionid'];
            $side = resurrection_shop_form('mercenarycamp.php?op=buy&id=' . $id, 'mercenary-hire-' . $id,
                static fn (): string => resurrection_mercenary_context($id, $row), resurrection_shop_face($verb, resurrection_plain_text($price)),
                resurrection_shop_label($verb, $who, $price), 'rz-ware-button');
        } else {
            $far = true;
            $short = $short || $session['user']['gold'] < $gold;
            $side = resurrection_shop_short(resurrection_plain_text($price), resurrection_shop_missing($gold - (int)$session['user']['gold'],
                $gems - (int)$session['user']['gems'], $gold > 0 && $gems > 0));
        }
        $numbers = resurrection_shop_format('%s attack, %s defense, %s hit points.', [resurrection_shop_number($row['attack']),
            resurrection_shop_number($row['defense']), resurrection_shop_number($row['maxhitpoints'])]);
        $category = trim(full_sanitize((string)($row['category'] ?? '')));
        $description = (string)($row['description'] ?? '');
        $rows[] = resurrection_shop_row(['name' => resurrection_shop_name($who),
            'line' => resurrection_shop_plain(($category === '' ? '' : $category . '. ') . $numbers),
            'more' => $description === '' ? '' : resurrection_shop_name($description), 'side' => $side, 'far' => $far]);
    }
    return ['html' => resurrection_shop_head($heading) . $said . resurrection_shop_rows($rows), 'short' => $short];
}

/**
 * The camp under its title: the wounded first, who is for hire, the bank where gold is short, then $story.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_camp_page(array $texts, array $schemas, string $story = ''): void {
    $wounded = resurrection_camp_wounded($texts, $schemas);
    $hire = resurrection_camp_for_hire($texts, $schemas);
    rawoutput((string)tlbutton_pop() . $wounded['html'] . $hire['html'] . resurrection_shop_bank($wounded['short'] || $hire['short']) . $story);
}

/**
 * Whether hiring this companion now would find the player leading too many, as apply_companion() decides; nothing is stored.
 * @param array<string, mixed> $row the row after the alter-companion hook
 */
function resurrection_mercenary_too_many(array $row): bool {
    global $session, $companions;
    $before = $companions;
    $stored = $session['user']['companions'];
    try {
        $row['abilities'] = resurrection_mercenary_abilities($row);
        return !apply_companion($row['name'], $row);
    } catch (DomainException) {
        return false;
    } finally {
        $companions = $before;
        $session['user']['companions'] = $stored;
    }
}

/**
 * The reason a refused hire or healing gives, when one is true now; the way back is the camp. Returns when none is.
 * @param array<string, mixed> $texts
 * @param array<string, string> $schemas
 */
function resurrection_camp_reason(string $op, int|string $target, array $texts, array $schemas): void {
    global $session, $companions;
    require_once __DIR__ . '/shop_view.php';
    $lines = [];
    if ($op === 'buy') {
        $row = resurrection_mercenary_offered((int)$target);
        if ($row === null) {
            // Nobody at all is offered: the camp's own line for that.
            $any = db_query("SELECT companionid FROM " . db_prefix("companions") . " WHERE companioncostdks<=? AND (companionlocation = ? OR companionlocation = 'all') AND companionactive = 1 LIMIT 1",
                true, [(int)$session['user']['dragonkills'], (string)$session['user']['location']]);
            if (count($any) > 0) return;
            tlschema($schemas['nocompanions']);
            $lines = resurrection_shop_lines($texts['nocompanions']);
            tlschema();
        } else {
            $row = resurrection_mercenary_scaled($row);
            if (isset($companions[$row['name']]) || !resurrection_mercenary_too_many($row)) return;
            tlschema($schemas['toomanycompanions']);
            $lines = resurrection_shop_lines($texts['toomanycompanions']);
            tlschema();
        }
    } else {
        if (!is_string($target) || !isset($companions[$target])) return;
        $cost = resurrection_companion_heal_cost($companions[$target]);
        if ($cost === null || $session['user']['gold'] >= $cost) return;
        tlschema($schemas['healpaid']);
        $lines = resurrection_shop_lines($texts['healnotenough']);
        tlschema();
    }
    tlschema($schemas['title']);
    $title = translate_inline($texts['title']);
    tlschema();
    tlschema('mercenarycamp');
    $way = [translate_inline('Return to the camp'), 'mercenarycamp.php'];
    tlschema();
    resurrection_shop_refuse($title, $lines, $way);
}

/**
 * The healer's price for a complete heal, 1.1.2's formula with the healmultiply hook. $alterpct is what the hook made of it,
 * for the other figures of the page (resurrection_healer_price()).
 */
function resurrection_healer_cost(mixed &$alterpct = null): int {
    $cost = resurrection_healer_base();
    $result = modulehook("healmultiply", array("alterpct"=>1.0));
    $alterpct = $result['alterpct'];
    return (int)round($cost * $alterpct, 0);
}

/** 1.1.2's formula, before the hook: what the player's hit points now make of the price. */
function resurrection_healer_base(): float {
    global $session;
    return log($session['user']['level']) * (($session['user']['maxhitpoints'] - $session['user']['hitpoints']) + 10);
}

/** A complete heal's price for the hit points as they stand, with what the healmultiply hook has said; the hook does not run. */
function resurrection_healer_price(mixed $alterpct): int {
    return (int)round(resurrection_healer_base() * $alterpct, 0);
}

/** The potion sizes the healer sells: 100% and 90% down to 10%. */
function resurrection_healer_percent(): int {
    return (int)\Resurrection\Http\Input::choice($_GET, 'pct', ['100', '90', '80', '70', '60', '50', '40', '30', '20', '10'], '100');
}

/**
 * The 1.1.2 potion, on the locked account. Returns [price, points healed], or [price, null] when the gold is short
 * (nothing changes). A player who is not hurt is offered no potion.
 * @return array{0:int, 1:int|null}
 */
function resurrection_healer_potion(int $pct): array {
    global $session;
    if ($session['user']['hitpoints'] >= $session['user']['maxhitpoints']) throw new DomainException('Nothing to heal.');
    [$newcost, $diff] = resurrection_healer_figures($pct, resurrection_healer_cost());
    if ($session['user']['gold'] < $newcost) return [$newcost, null];
    $session['user']['gold'] -= $newcost;
    debuglog("spent gold on healing", false, false, "healing", $newcost);
    $session['user']['hitpoints'] += $diff;
    return [$newcost, $diff];
}

/**
 * What a potion of this size costs and how many hit points it gives, by 1.1.2's rounding, of the hit points as they stand;
 * $cost is a complete heal's price. The potion and its button both take their figures here.
 *
 * @return array{0: int, 1: int}
 */
function resurrection_healer_figures(int $pct, int $cost): array {
    global $session;
    return [(int)round($pct * $cost / 100, 0), (int)round(($session['user']['maxhitpoints'] - $session['user']['hitpoints']) * $pct / 100, 0)];
}

/**
 * The potions the healer's page offers (maintenance task 54), each with its figures. Complete Healing always; another only
 * when it gives something and no other potion beats it: as many hit points for less gold, or more for the same. Of two that
 * give the same for the same only the larger stands, so a complete heal that is free stands alone. None when nothing is hurt.
 *
 * A potion is sold on the account's own hit points: resurrection_player_mutation() takes off what a buff lends the most of
 * them first. Call this with them off too (restore_buff_fields()), and a button says what its press does.
 *
 * @return array<int, array{0: int, 1: int}> by size, in percent, the largest first
 */
function resurrection_healer_offers(mixed $alterpct): array {
    global $session;
    if ($session['user']['hitpoints'] >= $session['user']['maxhitpoints']) return [];
    $cost = resurrection_healer_price($alterpct);
    $potions = [];
    for ($pct = 100; $pct > 0; $pct -= 10) $potions[$pct] = resurrection_healer_figures($pct, $cost);
    $offers = [];
    foreach ($potions as $pct => [$price, $points]) {
        $beaten = $points <= 0;
        foreach ($potions as $other => [$less, $more]) {
            if ($more >= $points && $less <= $price && ($more > $points || $less < $price || $other > $pct)) $beaten = true;
        }
        if ($pct === 100 || !$beaten) $offers[$pct] = [$price, $points];
    }
    return $offers;
}

/**
 * A potion's form is bound to the player and the complete heal's price as the page has them, as before, and since maintenance
 * task 54 to the two figures its button says.
 *
 * @param array{0: int, 1: int} $figures
 */
function resurrection_healer_potion_context(int $pct, int $cost, array $figures): string {
    return resurrection_service_context('healer-buy', (string)$pct, [$cost, ...$figures]);
}

/** The scope of a companion's form at the healer: one of its own for each, since a page may offer several (maintenance task 54). */
function resurrection_healer_companion_scope(string $name): string {
    return 'healer-companion-' . hash('sha256', $name);
}

/**
 * The companions the healer can heal: hurt, and not one that cannot be healed.
 *
 * @return array<int|string, int> the price of each, by its key
 */
function resurrection_healer_companions(): array {
    global $companions;
    return array_filter(array_map('resurrection_companion_heal_cost', is_array($companions) ? $companions : []), static fn (?int $cost): bool => $cost !== null);
}

/**
 * The healer's buttons (maintenance task 54): one for each potion, Complete Healing the gold one and the others three a row,
 * then one for each companion that can be healed. Each is the POST it always was, with its own one-use token; until then the
 * menu listed them, and each row led to a page that held the one button. They are made last (resurrection_made_last()), of
 * the player as the page saves them, so that the first press works whatever else the page changed.
 *
 * $alterpct is what the healmultiply hook said on this page, $returnline what the addresses carry of where the player came
 * from, $offers and $hurt what the page found to heal.
 *
 * @param array<int, array{0: int, 1: int}> $offers
 * @param array<int|string, int> $hurt
 */
function resurrection_healer_forms(mixed $alterpct, string $returnline, array $offers, array $hurt): void {
    require_once __DIR__ . '/forest_combat.php';
    $potion = static fn (int $pct): string => "healer.php?op=buy&pct=$pct$returnline";
    $companion = static fn (int|string $name): string => 'healer.php?op=companion&name=' . rawurlencode((string)$name) . $returnline;
    resurrection_battle_next(resurrection_made_last(static function () use ($offers, $hurt, $potion, $companion): void {
        foreach (array_keys($offers) as $pct) {
            if (is_blocked($potion($pct))) continue;
            addnav('', $potion($pct));
            resurrection_hold_key(resurrection_healer_key($pct));
        }
        foreach (array_keys($hurt) as $name) addnav('', $companion($name));
    }, static function () use ($alterpct, $potion, $companion): string {
        global $session, $companions;
        $offered = static fn (string $address): bool => !is_blocked($address) && !empty($session['allowednavs'][$address]);
        $potions = '';
        $others = '';
        tlschema('healer');
        try {
            resurrection_forest_as_saved();
            $offers = resurrection_healer_offers($alterpct);
            [$now, $most] = [(int)$session['user']['hitpoints'], (int)$session['user']['maxhitpoints']];
            // The next request reads its tokens with what the buffs lend on.
            calculate_buff_fields();
            $cost = resurrection_healer_price($alterpct);
            foreach ($offers as $pct => [$price, $points]) {
                if (!$offered($potion($pct))) continue;
                $words = $pct === 100
                    ? resurrection_next_words($price > 0 ? sprintf_translate('Complete Healing, %s Gold', number_format($price)) : translate_inline('Complete Healing, Free'),
                        sprintf_translate('%s to %s HP', number_format($now), number_format($most)))
                    : resurrection_next_words(sprintf_translate('+%s HP', number_format($points)), $price > 0 ? sprintf_translate('%s gold', number_format($price)) : translate_inline('Free'));
                $potions .= resurrection_next_form($potion($pct), resurrection_action_fields("healer-buy-$pct", resurrection_healer_potion_context($pct, $cost, [$price, $points])),
                    $words, resurrection_healer_key($pct), $pct === 100);
            }
            foreach (resurrection_healer_companions() as $name => $price) {
                if (!$offered($companion($name))) continue;
                $others .= resurrection_next_form($companion($name), resurrection_action_fields(resurrection_healer_companion_scope((string)$name),
                    resurrection_service_context('healer-companion', (string)$name, [$price])),
                    resurrection_next_words((string)$companions[$name]['name'], sprintf_translate('+%s HP for %s gold',
                        number_format((float)$companions[$name]['maxhitpoints'] - (float)$companions[$name]['hitpoints']), number_format($price))));
            }
            if ($others !== '') $others = resurrection_template_part('nexthead', ['text' => resurrection_plain_text(translate_inline('Heal Companions'))]) . resurrection_template_part('next', ['ways' => $others]);
        } catch (Throwable $error) {
            // The rest of the page stands without them.
            \Resurrection\Http\FailureLog::record($error);
            return '';
        } finally {
            tlschema();
            restore_buff_fields();
        }
        return ($potions === '' ? '' : resurrection_template_part('nextthree', ['ways' => $potions])) . $others;
    }));
}

/** A potion's key, 1.1.2's: C for Complete Healing, 9 for the 90% one and so on to 1. */
function resurrection_healer_key(int $pct): string {
    return $pct === 100 ? 'C' : (string)intdiv($pct, 10);
}

/** The healer's return target: none (the forest) or the village; 1.1.2 also offered any URL the request named. */
function resurrection_healer_return(): string {
    return \Resurrection\Http\Input::choice($_GET, 'return', ['', 'village.php'], '');
}

/** The seance price (1.1.2). */
function resurrection_gypsy_cost(): int {
    global $session;
    return (int)$session['user']['level'] * 20;
}

/** The paid seance, on the locked account: true when paid, false when the gold is short (nothing changes). */
function resurrection_gypsy_pay(): bool {
    global $session;
    $cost = resurrection_gypsy_cost();
    if ($session['user']['gold'] < $cost) return false;
    $session['user']['gold'] -= $cost;
    debuglog("spent $cost gold to speak to the dead");
    return true;
}
