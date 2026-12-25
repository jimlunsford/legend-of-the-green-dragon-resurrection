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

// Support functions
/**
 * A refused Drink Editor request in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message,
 * and one way out, the editor's list of drinks (its GET only shows it) for whoever may edit drinks (staff, or a player
 * the canedit preference names), else the village (the Shades for the dead). Signed out, the plain text.
 */
function drinks_editor_refuse(int $status, string $message): never {
    global $session;
    $editor = !empty($session['loggedin']) && (get_module_pref('canedit', 'drinks') || ($session['user']['superuser'] & SU_EDIT_USERS));
    resurrection_refuse_page($status, $message, 'Drink Editor', $message, $editor ? ['Return to the Drink Editor', 'runmodule.php?module=drinks&act=editor&admin=true'] : null);
}

function drinks_editor(){
    global $mostrecentmodule, $session;
    require_once 'lib/player_mutation.php';
    require_once 'src/Http/DrinkInput.php';
    if (($_GET['subop'] ?? '') !== '') drinks_editor_refuse(400, 'No supported drink object preferences. Nothing was changed.');
    if (empty($session['loggedin'])) drinks_editor_refuse(403, 'Not authorized. Nothing was changed.');
    if (!get_module_pref('canedit','drinks')) check_su_access(SU_EDIT_USERS);
    try {
        $editorOp=\Resurrection\Http\Input::choice($_GET,'op',['','add','edit','save','del','activate','deactivate'],'');
        $editorId=\Resurrection\Http\Input::integer($editorOp === 'save' ? $_POST : $_GET,'drinkid',0,0);
        if ($editorId > 32767 || ($editorOp !== 'save' && in_array($editorOp,['edit','del','activate','deactivate'],true) && $editorId < 1)) throw new InvalidArgumentException();
    } catch (InvalidArgumentException $error) { drinks_editor_refuse(400, 'Invalid drink editor input. Nothing was changed.'); }
    if (in_array($editorOp,['save','del','activate','deactivate'],true)) resurrection_consume_action('drinks-editor-'.$editorOp.($editorOp==='save'?'':'-'.$editorId),(string)$editorId);

	page_header("Drink Editor");
	require_once("lib/superusernav.php");
	superusernav();
	addnav("Drink Editor");
	addnav("Add a drink","runmodule.php?module=drinks&act=editor&op=add&admin=true");
	$op = httpget('op');
	$drinkid = $editorId;
	$header = "";
	if ($op != "") {
		addnav("Drink Editor Main","runmodule.php?module=drinks&act=editor&admin=true");
		if ($op == 'add') {
			$header = translate_inline("Adding a new drink");
		} else if ($op == 'edit') {
			$header = translate_inline("Editing a drink");
		}
	}
	// Maintenance task 16: the list's caption says what it holds; 1.1.2 printed "Current drinks" over it.
	if ($header !== "") output_notl("`&<h3>$header`0</h3>", true);
	$drinksarray=array(
		"Drink,title",
		"drinkid"=>"Drink ID,hidden",
		"name"=>"Drink Name",
		"costperlevel"=>"Cost per level,int",
		"hpchance"=>"Chance of modifying HP (see below),range,0,10,1",
		"turnchance"=>"Chance of modifying turns (see below),range,0,10,1",
		"alwayshp"=>"Always modify hitpoints,bool",
		"alwaysturn"=>"Always modify turns,bool",
		"drunkeness"=>"Drunkenness,range,1,100,1",
		"harddrink"=>"Hard alcohol,bool",
		"hpmin"=>"Min HP to add (see below),range,-20,20,1",
		"hpmax"=>"Max HP to add (see below),range,-20,20,1",
		"hppercent"=>"Modify HP by some percent (see below),range,-25,25,5",
		"turnmin"=>"Min turns to add (see below),range,-5,5,1",
		"turnmax"=>"Max turns to add (see below),range,-5,5,1",
		"remarks"=>"Remarks",
		"buffname"=>"Name of the buff",
		"buffrounds"=>"Rounds buff lasts,range,1,20,1",
		"buffroundmsg"=>"Message each round of buff",
		"buffwearoff"=>"Message when buff wears off",
		"buffatkmod"=>"Attack modifier of buff",
		"buffdefmod"=>"Defense modifier of buff",
		"buffdmgmod"=>"Damage modifier of buff",
		"buffdmgshield"=>"Damage shield modifier of buff",
		"buffeffectfailmsg"=>"Effect failure message (see below)",
		"buffeffectnodmgmsg"=>"No damage message (see below)",
		"buffeffectmsg"=>"Effect message (see below)",
	);
	if($op=="del"){
		// Maintenance task 20: Delete asks on a page from the server first (its intent, spent above, is issued again for
		// the answer); a drink deleted meanwhile is gone, and nothing is asked.
		require_once 'lib/admin_table.php';
		$drink = db_query('SELECT name FROM ' . db_prefix('drinks') . ' WHERE drinkid=?',true,[$drinkid]);
		if (count($drink) !== 1) drinks_editor_refuse(404, 'That drink no longer exists. Nothing was changed.');
		resurrection_staff_question("runmodule.php?module=drinks&act=editor&op=del&drinkid=$drinkid&admin=true", 'Drink Editor', translate_inline("Delete this drink?"),
			sprintf_translate("%s (ID %s)", full_sanitize((string)$drink[0]['name']), $drinkid),
			[translate_inline("It is deleted for good, with its settings for modules: the inn no longer serves it.")],
			translate_inline("Delete the drink"), "runmodule.php?module=drinks&act=editor&admin=true", ['drinks-editor-del-'.$drinkid, (string)$drinkid]);
		resurrection_player_mutation(function () use ($drinkid) {
            db_query('DELETE FROM ' . db_prefix('module_objprefs') . ' WHERE objtype=? AND objid=?',true,['drinks',$drinkid]);
            db_query('DELETE FROM ' . db_prefix('drinks') . ' WHERE drinkid=?',true,[$drinkid]);
        });
		$op = "";
		httpset('op', "");
	}
	if($op=="save"){
		$subop = httpget("subop");
		if ($subop=="") {
            try { $values=\Resurrection\Http\DrinkInput::parse($_POST); }
            catch (InvalidArgumentException $error) { drinks_editor_refuse(400, 'Invalid drink fields. Nothing was changed.'); }
            resurrection_player_mutation(function () use (&$drinkid,$values) {
                if ($drinkid>0) {
                    $exists=db_query('SELECT drinkid FROM ' . db_prefix('drinks') . ' WHERE drinkid=? FOR UPDATE',true,[$drinkid]);
                    if (!$exists) throw new DomainException('Drink no longer exists.');
                    $sets=array_map(static fn($key)=>db_identifier($key).'=?',array_keys($values));
                    db_query('UPDATE ' . db_prefix('drinks') . ' SET '.implode(',',$sets).' WHERE drinkid=?',true,[...array_values($values),$drinkid]);
                } else {
                    db_query('INSERT INTO ' . db_prefix('drinks') . ' ('.implode(',',array_map('db_identifier',array_keys($values))).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',true,array_values($values));
                    $drinkid=db_insert_id();
                }
            });
            output('`^Drink saved!');
        } else {
            // No bundled module declares prefs-drinks. Unknown namespaces are not writable.
            drinks_editor_refuse(400, 'No supported drink object preferences. Nothing was changed.');
        }
		if ($drinkid) {
			$op = "edit";
			httpset("drinkid", $drinkid, true);
		} else {
			$op = "";
		}
		httpset('op', $op);
	}
	if ($op == "activate") {
		db_query('UPDATE ' . db_prefix('drinks') . ' SET active=? WHERE drinkid=?',true,[1,$drinkid]);
		$op = "";
		httpset('op', "");
	}
	if ($op == "deactivate") {
		db_query('UPDATE ' . db_prefix('drinks') . ' SET active=? WHERE drinkid=?',true,[0,$drinkid]);
		$op = "";
		httpset('op', "");
	}
	if ($op==""){
		// Maintenance task 16: a staff list (lib/admin_table.php), its actions named in one column. Delete was already
		// a POST with its one-use token (drinks-editor-del-ID, spent before the page is drawn); it now asks first, on a
		// page from the server since maintenance task 20.
		require_once("lib/admin_table.php");
		$id = translate_inline("ID");
		$nm = translate_inline("Name");
		$dkn = translate_inline("Drunkenness");
		$hard = translate_inline("Hard alcohol");
		$actions = translate_inline("Actions");
		$edit = translate_inline("Edit");
		$deac = translate_inline("Deactivate");
		$act = translate_inline("Activate");
		$del = translate_inline("Delete");
		rawoutput(resurrection_admin_table_open(translate_inline("Drinks at the inn, by ID"), [$id, $nm, $dkn, $hard, $actions]));
		$sql = "SELECT drinkid,active,name,drunkeness,harddrink FROM " . db_prefix("drinks") . " ORDER BY drinkid";
		$result= db_query($sql);
		if (db_num_rows($result) == 0) rawoutput(resurrection_admin_empty(translate_inline("No drink."), 5));
		for ($i=0;$i<db_num_rows($result);$i++){
			$row = db_fetch_assoc($result);
			$drink = (int)$row['drinkid'];
			rawoutput(resurrection_admin_row($i) . resurrection_admin_cell($id));
			output_notl("`^%s`0", $drink);
			rawoutput("</td>" . resurrection_admin_cell($nm, 'rz-cell-wrap'));
			output_notl("`&%s`0", htmlspecialchars($row['name'],ENT_QUOTES,'UTF-8'), true);
			rawoutput("</td>" . resurrection_admin_cell($dkn));
			output_notl("`^%s`0", $row['drunkeness']);
			rawoutput("</td>" . resurrection_admin_cell($hard));
			output_notl("%s`0", $row['harddrink'] ? translate_inline("`\$Yes") : translate_inline("`^No"));
			rawoutput("</td>" . resurrection_admin_actions($actions) . resurrection_admin_link($edit, "runmodule.php?module=drinks&act=editor&op=edit&drinkid=$drink&admin=true"));
			if ($row['active']) {
				rawoutput(drinks_editor_action('deactivate',$drink,$deac));
			} else {
				rawoutput(drinks_editor_action('activate',$drink,$act));
			}
			rawoutput(drinks_editor_action('del',$drink,$del));
			rawoutput(resurrection_admin_actions_close() . "</tr>");
		}
		rawoutput(resurrection_admin_table_close());
	}
	$subop= httpget("subop");
	if($op=="edit"){
		addnav("Drink properties", "runmodule.php?module=drinks&act=editor&op=edit&drinkid=$drinkid&admin=true");
		module_editor_navs("prefs-drinks", "runmodule.php?module=drinks&act=editor&drinkid=$drinkid&op=edit&subop=module&editmodule=");
		if ($subop=="module") {
			$module = httpget("editmodule");
			$oldmodule = $mostrecentmodule;
			rawoutput("<form action='runmodule.php?module=drinks&act=editor&op=save&subop=module&editmodule=$module&drinkid=$drinkid&admin=true' method='POST'>");
			module_objpref_edit('drinks', $module, $drinkid);
			$mostrecentmodule = $oldmodule;
			rawoutput("</form>");
			addnav("", "runmodule.php?module=drinks&act=editor&op=save&subop=module&editmodule=$module&drinkid=$drinkid&admin=true");
		} elseif ($subop=="") {
				$result = db_query('SELECT * FROM ' . db_prefix('drinks') . ' WHERE drinkid=?',true,[$drinkid]);
				$row = db_fetch_assoc($result);
                if (!$row) drinks_editor_refuse(404, 'Drink not found. Nothing was changed.');
		}
	}elseif ($op=="add"){
		/* We're adding a new drink, make an empty row */
		$row = \Resurrection\Http\DrinkInput::parse([]);
		$row['drinkid'] = 0;
	}

	if (($op == "edit" || $op == "add") && $subop=="") {
		rawoutput("<form action='runmodule.php?module=drinks&act=editor&op=save&admin=true' method='POST'>");
        rawoutput(resurrection_action_fields('drinks-editor-save',(string)$row['drinkid']));
		addnav("","runmodule.php?module=drinks&act=editor&op=save&admin=true");
		showform($drinksarray,$row);
		rawoutput("</form>");
		output("`\$NOTE:`7 Make sure that you know what you are doing when modifying or adding drinks.`n");
		output("Just because the drinks have a lot of options, doesn't mean you have to use all of them`n`n");
		output("`2Drink ID: `7This field is used internally and should be unique.`n");
		output("`2Name: `7The name of the drink the user will see.`n");
		output("`2Cost per level: `7This value times the users level is the drink cost.`n");
		output("`2Chance of modifying HP: `7If set, this is the number of chances out of the total of this and the turn chance for HP getting modified.`n");
		output("`2Chance of modifying turns: `7If set, this is the number of chances out of the total of this and the HP chance for turns getting modified.`n");
		output("`2Always modify HP: `7If set, hitpoints will be modified.  Should not be set alongside HP chance above.`n");
		output("`2Always modify turns: `7If set, turns will be modified.  Should not be set alongside turn chance above.`n");
		output("`2Drunkenness: `7How drunk will this make the player.`n");
		output("`2Hard Drink: `7Users are only allowed a certain number of hard drinks per day regardless of drunkenness.`n");
		output("`2Min HP to add: `7If we are modifying hitpoints, and if HP percent isn't set, use this and the HP max value to pick a random amount of HP to add.  Can be negative.`n");
		output("`2Max HP to add: `7If we are modifying hitpoints and if HP percent isn't set, use this and the HP min value to pick a random amount of HP to add.  Can be negative.`n");
		output("`2HP percent: `7If we are modifying hitpoints and if this is set, the users hitpoints are modified by this percentage.  Can be negative.`n");
		output("`2Min turns to add: `7If we are modifying turns, use this and the turn max value to pick a random amount of turns to add.  Can be negative.`n");
		output("`2Max turns to add: `7If we are modifying turns, use this and the turn min value to pick a random amount of turns to add.  Can be negative.`n");
		output("`2Remarks: `7Text displayed to the user when they order the drink.`n");
		output("`2Buff name: `7What is this buff called.`n");
		output("`2Buff rounds: `7How many rounds this buff lasts.`n");
		output("`2Buff round message: `7What message should show as each round occurs.`n");
		output("`2Buff wearoff: `7What message is shown when this buff wears off.`n");
		output("`2Buff attack modifier: `7Multiplier to modify attack points by? 1.0 is no modification, 2.0 doubles their attack points.`n");
		output("`2Buff defense modifier: `7Multiplier to modify defense points by? 1.0 is no modification, 2.0 doubles their defense points.`n");
		output("`2Buff damage modifier: `7Multiplier to modify damage by? 1.0 is no modification, 2.0 doubles their damage points. This is `\$VERY POTENT`7!`n");
		output("`2Buff damage shield modifier: `7When you are hit, deals damage to your opponent based on damage done to you. 1.0 deals identical damage, 2.0 deals double damage back to the opponent.`n");
		output("`2Effect failure message: Message if this buff fails. (Only used with damage shield)`n");
		output("`2Effect no damage message: Message if no damage is done. (Only used with damage shield)`n");
		output("`2Effect message: What shows when this buff has an effect. (Only used with damage shield)`n`n");
	}
	page_footer();
}

/**
 * A row's protected action (activate, deactivate, delete): its POST form, bound to the drink. Delete asks on a page from
 * the server first (maintenance task 20).
 */
function drinks_editor_action(string $op,int $id,string $label): string {
    $url='runmodule.php?module=drinks&act=editor&op='.$op.'&drinkid='.$id.'&admin=true';
    return resurrection_admin_post($label,$url,resurrection_action_fields('drinks-editor-'.$op.'-'.$id,(string)$id));
}
?>
