<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../../src/Compatibility/array_cursor.php';
function drinks_gettexts() {
	global $session;
	$iname = getsetting("innname", LOCATION_INN);
	$drinktext = array(
			"title"=>"$iname",
			"barkeep"=>getsetting("barkeep", "`tCedrik"),
			"return"=>"",
			"demand"=>"Pounding your fist on the bar, you demand another drink",
			"toodrunk"=>" but {barkeep} continues to clean the glass he was working on.  \"`%You've had enough ".($session['user']['sex']?"lass":"lad").",`0\" he declares.",
			"toomany"=>"{barkeep} eyes you critically. \"`%Ya've had enough of the hard stuff, my friend.  No more of that for you today.`0\"",
			"drinksubs"=>array(),
		);
	$schemas = array(
		'title'=>"module-drinks",
		'barkeep'=>"module-drinks",
		'return'=>"module-drinks",
		'demand'=>"module-drinks",
		'toodrunk'=>"module-drinks",
		'toomany'=>"module-drinks",
		'drinksubs'=>"module-drinks",
		);
	$drinktext['schemas'] = $schemas;
	return $drinktext;
}


// ---------------------------------------------------------------------------------------------------------------------
// The bar (maintenance task 60): the drinks as rows, at the inn and at any bar the drinks-text and drinks-check hooks
// make; how drunk you are; and the game's words for why a drink cannot be had.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One of the bar's texts (drinks-text's) translated in its own namespace, {lover} and {barkeep} in place.
 * @param array<string, mixed> $drinktext
 */
function drinks_words(array $drinktext, string $key): string {
    require_once 'lib/partner.php';
    $schema = (string)($drinktext['schemas'][$key] ?? '');
    tlschema($schema !== '' ? $schema : 'module-drinks');
    $words = (string)translate_inline((string)$drinktext[$key]);
    tlschema();
    return str_replace(['{lover}', '{barkeep}'], [get_partner() . '`0', $drinktext['barkeep'] . '`0'], $words);
}

/** How drunk the player is, the drinks module's preference. */
function drinks_drunk(): int {
    return (int)get_module_pref('drunkeness', 'drinks');
}

/** Whether the player is over the host's limit: the barkeep pours them nothing. */
function drinks_too_drunk(): bool {
    return drinks_drunk() > (int)get_module_setting('maxdrunk', 'drinks');
}

/** Whether the player has had the day's hard drinks. */
function drinks_hard_done(): bool {
    return (int)get_module_pref('harddrinks', 'drinks') >= (int)get_module_setting('hardlimit', 'drinks');
}

/** 1.1.2's two lines for a player who is too drunk: what they demand, and his answer. */
function drinks_toodrunk_words(array $drinktext): string {
    return drinks_words($drinktext, 'demand') . ',' . drinks_words($drinktext, 'toodrunk');
}

/**
 * The one line that says what a drink does, written from its own row, so a host's drink describes itself: what it does to
 * attack, damage and defense and for how long, whether foes who hit you are hurt back, and what it does to hit points and
 * forest fights, as drinks_purchase() carries it out. A chance is "may", and no chance is given as a number. A modifier
 * that is not a plain number above zero says nothing. Plain text, or ''.
 *
 * @param array<string, mixed> $row a row of the drinks table
 */
function drinks_line(array $row): string {
    $number = static function (mixed $value): ?float {
        $value = trim((string)$value);
        return is_numeric($value) && (float)$value > 0 ? (float)$value : null;
    };
    $rounds = (int)($row['buffrounds'] ?? 0);
    $said = [];
    if ($rounds !== 0) {
        $parts = [];
        foreach (['buffatkmod' => ['%s%% more attack', '%s%% less attack'], 'buffdmgmod' => ['%s%% more damage', '%s%% less damage'],
                  'buffdefmod' => ['%s%% more defense', '%s%% less defense']] as $field => [$more, $less]) {
            $value = $number($row[$field] ?? '');
            if ($value === null) continue;
            $percent = round(($value - 1) * 100, 2);
            if ($percent == 0) continue;
            $parts[] = resurrection_shop_format($percent > 0 ? $more : $less, [resurrection_shop_number(abs($percent))]);
        }
        $last = array_pop($parts);
        $mods = $last === null ? '' : ($parts === [] ? $last : resurrection_shop_format('%s and %s', [implode(', ', $parts), $last]));
        $shield = $number($row['buffdmgshield'] ?? '') !== null;
        if ($rounds < 0) $long = translate_inline('all day');
        elseif ($rounds === 1) $long = translate_inline('for 1 round');
        else $long = resurrection_shop_format('for %s rounds', [number_format($rounds)]);
        if ($mods !== '' && $shield) $said[] = resurrection_shop_format('%s %s, and foes who hit you are hurt back.', [$mods, $long]);
        elseif ($mods !== '') $said[] = resurrection_shop_format('%s %s.', [$mods, $long]);
        elseif ($shield) $said[] = resurrection_shop_format('Foes who hit you are hurt back %s.', [$long]);
    }

    // Hit points and forest fights, as drinks_purchase() rolls them: with both chances, one of the two; with one, that one.
    $hpchance = (int)($row['hpchance'] ?? 0);
    $turnchance = (int)($row['turnchance'] ?? 0);
    $effects = [];
    if (!empty($row['alwayshp']) || $hpchance > 0) {
        $percent = (int)($row['hppercent'] ?? 0);
        [$low, $high] = $percent !== 0 ? [$percent, $percent] : [(int)($row['hpmin'] ?? 0), (int)($row['hpmax'] ?? 0)];
        if ($low > $high) [$low, $high] = [$high, $low];
        if ($low !== 0 || $high !== 0) {
            $sure = (!empty($row['alwayshp']) || ($hpchance > 0 && $turnchance <= 0)) && ($low > 0 || $high < 0);
            if ($low < 0 && $high > 0) $effects[] = [false, translate_inline('heal or hurt you'), ''];
            elseif ($high > 0) $effects[] = [$sure, translate_inline('heal you'), translate_inline('Heals you.')];
            else $effects[] = [$sure, translate_inline('hurt you'), translate_inline('Hurts you.')];
        }
    }
    if (!empty($row['alwaysturn']) || $turnchance > 0) {
        [$low, $high] = [(int)($row['turnmin'] ?? 0), (int)($row['turnmax'] ?? 0)];
        if ($low > $high) [$low, $high] = [$high, $low];
        if ($low !== 0 || $high !== 0) {
            $sure = (!empty($row['alwaysturn']) || ($turnchance > 0 && $hpchance <= 0)) && ($low > 0 || $high < 0);
            $many = max(abs($low), abs($high)) > 1;
            if ($low < 0 && $high > 0) $effects[] = [false, translate_inline($many ? 'add or cost forest fights' : 'add or cost a forest fight'), ''];
            elseif ($high > 0) $effects[] = [$sure, translate_inline($many ? 'add forest fights' : 'add a forest fight'), translate_inline($many ? 'Adds forest fights.' : 'Adds a forest fight.')];
            else $effects[] = [$sure, translate_inline($many ? 'cost forest fights' : 'cost a forest fight'), translate_inline($many ? 'Costs forest fights.' : 'Costs a forest fight.')];
        }
    }
    if (count($effects) === 2 && !$effects[0][0] && !$effects[1][0]) {
        // With a chance for each and neither always, the drink does one of the two.
        $either = $hpchance > 0 && $turnchance > 0 && empty($row['alwayshp']) && empty($row['alwaysturn']);
        // A comma where one of the two has an "or" of its own.
        $mixed = $effects[0][2] === '' || $effects[1][2] === '';
        $said[] = resurrection_shop_format(!$either ? 'May %s, and may %s.' : ($mixed ? 'May %s, or %s.' : 'May %s or %s.'), [$effects[0][1], $effects[1][1]]);
    } else {
        foreach ($effects as [$sure, $may, $does]) $said[] = $sure ? $does : resurrection_shop_format('May %s.', [$may]);
    }
    return implode(' ', $said);
}

/** 1.1.2's two lines for a player who cannot pay for a drink: what they demand, and why they get none. */
function drinks_nomoney_words(array $drinktext, string $name): array {
    require_once 'lib/shop_view.php';
    return [drinks_words($drinktext, 'demand') . '.',
        resurrection_shop_words("You don't have enough money.  How can you buy %s if you don't have any money!?!", [$name])];
}

/**
 * Why a pressed drink was refused, in the game's words, where one is true now; then the request ends (409, nothing changed,
 * the way back to that bar). Without one this returns, and the refusal is the one any old form gets. Before the press was
 * spent ($spent false) only this session's own token for this form is answered: the account under it changed.
 *
 * @param array<string, mixed> $drinktext
 */
function drinks_reason(int $id, array $drinktext, bool $spent = false): void {
    global $session;
    if (!$spent) {
        $entry = $_SESSION['actions']['drinks-buy-' . $id] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) return;
    }
    $rows = db_query('SELECT * FROM ' . db_prefix('drinks') . ' WHERE drinkid=? AND active=1', true, [$id]);
    if (count($rows) !== 1 || !is_module_active('drinks')) return;
    require_once 'lib/shop_view.php';
    require_once 'lib/inn_economy.php';
    $own = ($drinktext['return'] ?? '') > '' && is_string($drinktext['returnlink'] ?? null);
    if (drinks_too_drunk()) $lines = [drinks_toodrunk_words($drinktext)];
    elseif ($rows[0]['harddrink'] && drinks_hard_done()) $lines = [drinks_words($drinktext, 'toomany')];
    elseif ((int)$session['user']['level'] * (int)$rows[0]['costperlevel'] > (int)$session['user']['gold']) $lines = drinks_nomoney_words($drinktext, (string)$rows[0]['name']);
    elseif (!$spent && !$own) $lines = [(string)translate_inline('Your situation changed. Return to the inn and ask again.', 'inn')];
    else return;
    $way = $own ? [(string)translate_inline('Return to the bar', 'module-drinks'), $drinktext['returnlink']]
        : [(string)translate_inline(RESURRECTION_INN_BARTENDER_WAY[0], 'inn'), RESURRECTION_INN_BARTENDER_WAY[1]];
    resurrection_shop_refuse(sanitize((string)$drinktext['title']), $lines, !empty($session['user']['alive']) ? $way : null);
}

/**
 * The way back from a drink, in the page in place of rows of its menu: a link the page allows, with its key where nothing
 * else has it.
 */
function drinks_back_link(string $url, string $key, string $words): string {
    require_once 'lib/shop_view.php';
    return resurrection_made_last(static function () use ($url, $key): void {
        global $accesskeys, $quickkeys;
        if (is_blocked($url)) return;
        addnav('', $url);
        if ($key === '' || !empty($accesskeys[strtolower($key)])) return;
        $accesskeys[strtolower($key)] = 1;
        $quickkeys[$key] = ['go', $url];
    }, static function () use ($url, $key, $words): string {
        global $quickkeys, $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $mine = $key !== '' && ($quickkeys[$key] ?? null) === ['go', $url];
        return '<ul class="rz-also rz-else rz-back-to"><li><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
            . ($mine ? " accesskey=\"$key\" aria-keyshortcuts=\"$key\"><span class=\"rz-key\" aria-hidden=\"true\">$key</span>" : '>')
            . '<span>' . resurrection_plain_text($words) . '</span></a></li></ul>';
    });
}

/** What a row's form is bound to: the price its button says, the player's purse and level, and what decides the limits. */
function drinks_bar_context(int $id, string $price): string {
    global $session;
    $state = [$id];
    foreach (['acctid', 'level', 'gold', 'location'] as $key) $state[] = (string)$session['user'][$key];
    $state[] = (string)drinks_drunk();
    $state[] = (string)get_module_pref('harddrinks', 'drinks');
    return resurrection_shop_context($price, $state);
}

/**
 * The bar: "Drinks", a row for each drink this bar serves this player, or the barkeep's words where they are too drunk to be
 * served; his line about the day's hard drinks; and how drunk they are.
 *
 * @param array<string, mixed> $drinktext drinks_gettexts() through drinks-text
 */
function drinks_bar(array $drinktext): void {
    global $session;
    require_once 'lib/shop_view.php';
    $drunk = drinks_drunk();
    $done = drinks_hard_done();
    rawoutput('<div class="rz-bar">' . resurrection_shop_head((string)translate_inline('Drinks')));
    if (drinks_too_drunk()) {
        rawoutput(resurrection_shop_story([drinks_toodrunk_words($drinktext)], null, 'rz-shop-lines'));
    } else {
        $rows = [];
        $hard = $done ? 'AND harddrink=0' : '';
        $result = db_query('SELECT * FROM ' . db_prefix('drinks') . " WHERE active=1 $hard ORDER BY costperlevel");
        while ($row = db_fetch_assoc($result)) {
            $row['allowdrink'] = 1;
            $row = modulehook('drinks-check', $row);
            if (empty($row['allowdrink'])) continue;
            $id = (int)$row['drinkid'];
            $cost = (int)$row['costperlevel'] * (int)$session['user']['level'];
            $price = resurrection_shop_amounts($cost);
            $url = 'runmodule.php?module=drinks&act=buy&id=' . $id;
            $name = (string)$row['name'];
            $far = $cost > (int)$session['user']['gold'];
            if ($far) {
                $short = resurrection_shop_missing($cost - (int)$session['user']['gold'], 0, false);
                $side = resurrection_shop_short(resurrection_plain_text($price), $short, $url, trim(full_sanitize($name)) . ', ' . $price . ', ' . $short);
            } else {
                $verb = (string)translate_inline('Drink');
                $side = resurrection_shop_form($url, 'drinks-buy-' . $id, static fn (): string => drinks_bar_context($id, (string)$cost),
                    resurrection_shop_face($verb, resurrection_plain_text($price)), resurrection_shop_label($verb, $name, $price), 'rz-ware-button');
            }
            $rows[] = resurrection_shop_row(['name' => resurrection_shop_name($name), 'line' => resurrection_shop_plain(drinks_line($row)), 'side' => $side, 'far' => $far]);
        }
        if ($rows !== []) rawoutput(resurrection_shop_rows($rows));
        elseif (!$done) rawoutput(resurrection_shop_note(resurrection_plain_text(translate_inline('Nothing is on tap here today.'))));
    }
    // 1.1.2 printed the line about hard drinks twice, the second time with its {barkeep} as it was.
    if ($done) rawoutput(resurrection_shop_story([drinks_words($drinktext, 'toomany')], null, 'rz-shop-lines'));

    $words = translate_inline([-1 => 'stone cold sober', 0 => 'quite sober', 1 => 'barely buzzed', 2 => 'pleasantly buzzed', 3 => 'almost drunk',
        4 => 'barely drunk', 5 => 'solidly drunk', 6 => 'sloshed', 7 => 'hammered', 8 => 'really hammered', 9 => 'almost unconscious', 10 => 'about to pass out']);
    $level = min(10, (int)round($drunk / 10 - .5, 0));
    $line = full_sanitize(resurrection_shop_trim(resurrection_shop_words('`7You now feel %s.', [$words[$level]])));
    // The number once there is anything to count.
    if ($drunk > 0) $line .= ' ' . resurrection_shop_format('%s of 100.', [number_format($drunk)]);
    rawoutput(resurrection_shop_note(resurrection_plain_text($line)) . '</div>');
}

/**
 * Writes a new drink, or the columns of the locked row that $values has, and no other (lib/drink_pages.php): the drink's ID.
 * @param array<string, mixed>|null $row
 * @param array<string, int|float|string> $values
 */
function drinks_editor_write(?array $row, array $values): int {
	if ($row === null) {
		db_query('INSERT INTO ' . db_prefix('drinks') . ' ('.implode(',',array_map('db_identifier',array_keys($values))).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',true,array_values($values));
		return (int)db_insert_id();
	}
	$sets=array_map(static fn($key)=>db_identifier($key).'=?',array_keys($values));
	if ($sets !== []) db_query('UPDATE ' . db_prefix('drinks') . ' SET '.implode(',',$sets).' WHERE drinkid=?',true,[...array_values($values),(int)$row['drinkid']]);
	return (int)$row['drinkid'];
}

/**
 * The drinks' editor (maintenance task 81): who may open it, staff with the accounts' flag or whoever has the module's own "Has access to the drinks
 * editor", and what its address asks for. The list, the pages and the saves are lib/drink_pages.php's. A GET only displays.
 */
function drinks_editor(){
	global $session;
	require_once 'lib/drink_pages.php';
	if (empty($session['loggedin'])) resurrection_refuse_page(403, 'Not authorized. Nothing was changed.', 'Drinks', 'Not authorized. Nothing was changed.');
	if (!get_module_pref('canedit','drinks')) check_su_access(SU_EDIT_USERS);
	require_once("lib/superusernav.php");
	superusernav();
	try {
		$op = \Resurrection\Http\Input::choice($_GET,'op',['','add','edit','save','del','activate','deactivate'],'');
		$subop = \Resurrection\Http\Input::choice($_GET,'subop',['','module'],'');
		$drinkid = \Resurrection\Http\Input::integer($_GET,'drinkid',0,0);
		$module = \Resurrection\Http\Input::string($_GET,$subop === '' ? 'open' : 'editmodule');
		if ($drinkid > 32767 || ($drinkid < 1 && ($subop !== '' || in_array($op,['edit','del','activate','deactivate'],true)))) throw new InvalidArgumentException('Invalid drink.');
	} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the drink editor', RESURRECTION_DRINK_WAY); }
	// A module's settings for a drink had an address of their own, which never answered in this version: they are lines of the drink's page.
	if ($subop !== '') resurrection_object_settings_moved('drinks', $drinkid, $module, RESURRECTION_DRINK_WAY);
	$editor = new ResurrectionDrinkEditor($module);
	match ($op) {
		'activate', 'deactivate' => resurrection_drink_turn($drinkid, $op === 'activate'),
		'del' => resurrection_drink_removed($drinkid),
		'save' => $editor->save(),
		'add' => $editor->add(),
		'edit' => $editor->open($drinkid),
		default => resurrection_drink_list(),
	};
}
?>
