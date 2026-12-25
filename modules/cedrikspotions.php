<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

//Converted to a module by Zach Lawson, with the addition of settings

/*
Version History:
Version 1.0 - Original public release
Version 2.0 - Added a feature that allows the cost of the potions to vary by day
Version 2.1 - Fixed some broken stuff
Version 2.2 - Really fixed it this time
Version 2.3 - fixed random cost.
*/

function cedrikspotions_getmoduleinfo(){
	$info = array(
		"name"=>"Cedrik's Potion Shop",
		"version"=>"2.6",
		"author"=>"Eric Stevens<br>Modifications by: Chris Vorndran",
		"category"=>"Inn",
		"download"=>"core_module",
		"settings"=>array(
			"Cedrik's Potion Shop - Potion Availability,title",
			"ischarm"=>"Is Charm potion available,bool|1",
			"ismax"=>"Is Vitality potion available,bool|1",
			"istemp"=>"Is Health potion available,bool|1",
			"isforget"=>"Is Forgetfulness potion available,bool|1",
			"istrans"=>"Is Transmutation potion available,bool|1",
			"Cedrik's Potion Shop - Costs,title",
			"charmcost"=>"Cost for Charm Potion,range,1,10,1|2",
			"maxcost"=>"Cost for Vitality Potion,range,1,10,1|2",
			"tempcost"=>"Cost for Health Potion,range,1,10,1|2",
			"forgcost"=>"Cost for Forgetfulness Potion,range,1,10,1|2",
			"transcost"=>"Cost for Transmutation Potion,range,1,10,1|2",
			"random"=>"Is the cost per point of potion random,bool|0",
			"minrand"=>"Minimum cost per point of effect,range,1,9,1|2",
			"maxrand"=>"Maximum cost per point of effect,range,2,10,1|5",
			"randcost"=>"Current random cost,range,1,10,1|2",
			"Note: Each <x> amount of gems spent will give the effect the potion.  The actual effects can vary based on configuration.,note",
			"Cedrik's Potion Shop - Effects,title",
			"transmuteturns"=>"How many turns will the transmutation sickness last?,range,1,20,1|10",
			"defmod"=>"How much is the multiplier for Transmutation Sickness (defense)?,floatrange,.1,2,.05|.75",
			"atkmod"=>"How much is the multiplier for Transmutation Sickness (attack)?,floatrange,.1,2,.05|.75",
			"survive"=>"Will transmutation sickness carry over new days?,bool|1",
			"charmgain"=>"How much charm do you get per potion,int|1",
			"vitalgain"=>"How many maxhp do you get per potion,int|1",
			"tempgain"=>"How many current hp do you get per potion,int|20",
			"carrydk"=>"Do MaxHitpoint (vitality) potions carry across DKs?,bool|1",
		),
		"prefs"=>array(
			"Cedrik's Potion Shop User Preferences,title",
			"extrahps"=>"How many extra hitpoints has the user bought?,int",
		),
	);
	return $info;
}

function cedrikspotions_install(){
	module_addhook("header-inn");
	module_addhook("newday-runonce");
	module_addhook("hprecalc");
	return true;
}

function cedrikspotions_uninstall(){
	return true;
}

function cedrikspotions_dohook($hookname,$args){
	switch($hookname){
	case "header-inn":
		$op = httpget("op");
		$act = httpget("act");
		if($op=="bartender" && $act == "") {
			addnav_notl(sanitize(getsetting("barkeep","`tCedrik")));
			// What it is and what one costs, in place of 1.1.2's "Gems" (maintenance task 60); no price where they differ.
			$price = cedrikspotions_one_price();
			if ($price === null) addnav("G?Magic Elixirs","runmodule.php?module=cedrikspotions&op=gems");
			elseif ($price === 1) addnav("G?Magic Elixirs, 1 Gem Each","runmodule.php?module=cedrikspotions&op=gems");
			else addnav(array("G?Magic Elixirs, %s Gems Each", number_format($price)),"runmodule.php?module=cedrikspotions&op=gems");
		}
		break;
	case "newday-runonce":
		if (get_module_setting("random")){
            [$min,$max] = cedrikspotions_random_bounds();
			$randcost = e_rand($min,$max);
			set_module_setting("randcost",$randcost);
		}
		break;
	case "hprecalc":
		$args['total'] -= cedrikspotions_extra_hp();
		if (!get_module_setting("carrydk")) {
			$args['extra'] -= cedrikspotions_extra_hp();
			set_module_pref("extrahps", 0);
		}
	}
	return $args;
}

function cedrikspotions_run(){
    global $session;
    require_once 'lib/player_mutation.php';
    require_once 'lib/shop_view.php';
    $barkeep = getsetting("barkeep","`tCedrik");
    // One elixir's button (maintenance task 60): its wish, and the price it said.
    $drink = 0;
    $shown = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_POST['gemcount'])) {
        // A scope of its own for each button, bound to its price; the box for more keeps the one it had.
        $one = $_POST['drink'] ?? null;
        if (is_string($one) && preg_match('/\A[1-5]\z/', $one)) {
            $drink = (int)$one;
            $shown = resurrection_shop_price_shown('cedrik-drink-'.$drink);
            try { $shown = (string)cedrikspotions_price($drink); } catch (DomainException $error) {}
            resurrection_shop_consume('cedrik-drink-'.$drink, cedrikspotions_context($drink, $shown),
                static function () use ($drink, $barkeep): void { cedrikspotions_why($drink, $barkeep); });
        } else {
            resurrection_shop_consume('cedrik-purchase', (string)$session['user']['acctid'], static function (): void {});
        }
        try {
            $wish=\Resurrection\Http\Input::integer($_POST,'wish',0,1);
            $quantity=\Resurrection\Http\Input::integer($_POST,'gemcount',0,1);
            if ($wish>5 || $wish<1 || $quantity<1 || $quantity>2147483647 || ($drink && $wish !== $drink)) throw new InvalidArgumentException();
        } catch (InvalidArgumentException $error) { cedrikspotions_refuse(400, 'Invalid potion request. Nothing was changed.'); }
        $availability=[1=>'ischarm',2=>'ismax',3=>'istemp',4=>'isforget',5=>'istrans'];
        if (!get_module_setting($availability[$wish],'cedrikspotions')) cedrikspotions_refuse(400, 'Potion unavailable. Nothing was changed.');
    }
	$wish = httppost('wish');
	$op = httpget("op");
	$iname = getsetting("innname", LOCATION_INN);
	tlschema("inn");
	if ($op=="gems") page_header("Magic Elixirs");
	else {
		page_header($iname);
		rawoutput(resurrection_presentation("violet"));
	}
	tlschema();
	if($op!="gems"){
		rawoutput("</span>");
		page_footer();
	}
	$gemcount = httppost('gemcount');
	// What just happened: its headline, what the game printed while it was carried out, and what was gained.
	$done = null;
	if ($gemcount != ""){
            $gemcount=$quantity;
            try { $cost = cedrikspotions_price((int)$wish); }
            catch (DomainException $error) { cedrikspotions_refuse(400, 'Invalid potion cost. Nothing was changed.'); }
            $heard = '';
            try {
                $heard = resurrection_village_heard(function () use ($gemcount,$cost,$wish,$barkeep,$drink,$shown,&$done) {
                $done = resurrection_player_mutation(function () use ($gemcount,$cost,$wish,$barkeep,$drink,$shown) {
                    global $session;
                    require_once 'lib/typed_editor.php';
                    $schema=\Resurrection\Http\SettingDescriptor::declare(cedrikspotions_getmoduleinfo()['settings']);
                    $configured=resurrection_settings_values('cedrikspotions',true);
                    $effectKeys=[1=>['charmgain'],2=>['vitalgain','carrydk'],3=>['tempgain'],4=>[],5=>['transmuteturns','atkmod','defmod','survive']];
                    foreach ($effectKeys[$wish] as $key) {
                        $value=\Resurrection\Http\SettingDescriptor::value($schema[$key],$configured[$key] ?? $schema[$key]['default']);
                        if (in_array($key,['charmgain','vitalgain','tempgain'],true) && (int)$value<0) throw new DomainException('Negative potion effect.');
                    }
                    $GLOBALS['module_settings']['cedrikspotions']=$configured;
                    $available=[1=>'ischarm',2=>'ismax',3=>'istemp',4=>'isforget',5=>'istrans'];
                    if ((string)get_module_setting($available[$wish],'cedrikspotions')!=='1') throw new DomainException('Potion unavailable.');
                    $cost=cedrikspotions_price((int)$wish);
                    // The price the button said is the price paid, and one press is one elixir.
                    if ($drink && ((string)$cost !== $shown || $gemcount !== $cost)) throw new DomainException('Potion repriced.');
                    $done = ['headline' => 'none', 'gains' => []];
			if ($gemcount>$session['user']['gems']){
				$done['headline'] = 'short';
				output("%s`0 stares at you blankly.",$barkeep);
				output("\"`%You don't have that many gems, `bgo get some more gems!`b`0\" he says.");
			}else{
				output("`#You place %s %s on the counter.", $gemcount, translate_inline($gemcount==1?"gem":"gems"));
				if (($wish == 4 || $wish == 5) && $gemcount > $cost) {
					output("%s`0, feeling sorry for you, prevents you from paying for multiple doses of a potion that only needs a single dose.",$barkeep);
					$gemcount = $cost;
				}
				$strength = ($gemcount/$cost);
				if(!is_integer($strength)){
					output("%s`0, knowing about your fundamental misunderstanding of math, hands some of them back to you.",$barkeep);
					$strength = floor($strength);
					$gemcount=($strength * $cost);
				}
				if ($gemcount>0) {
					output("You drink the potion %s`0 hands you in exchange for your %s, and.....`n`n",$barkeep, translate_inline($gemcount==1?"gem":"gems"));
					$session['user']['gems']-=$gemcount;
					switch($wish){
					case 1:
						$done = ['headline' => 'A Charm Elixir', 'gains' => [['charm', $strength*get_module_setting("charmgain"), 'charm']]];
						$session['user']['charm'] += ($strength *
								get_module_setting("charmgain"));
						output("`&You feel charming!");
						output("`^(You gain %s charm %s.)",
								$strength*get_module_setting("charmgain"),
								translate_inline($strength *
									get_module_setting("charmgain")==1 ?
									"point" : "points"));
						$potiontype = "charm";
						break;
					case 2:
						$done = ['headline' => 'A Vitality Elixir', 'gains' => [['hitpoints', $strength*get_module_setting("vitalgain"), 'max hitpoints']]];
						$session['user']['maxhitpoints'] +=
							($strength*get_module_setting("vitalgain"));
						$session['user']['hitpoints'] +=
							($strength*get_module_setting("vitalgain"));
						output("`&You feel vigorous!");
						$hptype = "permanently";
						if (!get_module_setting("carrydk") ||
								(is_module_active("globalhp") &&
								 !get_module_setting("carrydk", "globalhp")))
							$hptype = "temporarily";
						$hptype = translate_inline($hptype);

						output("`^(You %s gain %s max %s.)", $hptype,
								$strength * get_module_setting("vitalgain"),
								translate_inline($strength *
									get_module_setting("vitalgain") == 1 ?
									"hitpoint" : "hitpoints"));
						$potiontype = "vitality";
						set_module_pref("extrahps",
								cedrikspotions_extra_hp() +
								($strength * get_module_setting("vitalgain")));
						break;
					case 3:
						$done = ['headline' => 'A Health Elixir', 'gains' => [['hitpoints', $strength*get_module_setting("tempgain"), 'temporary hitpoints']]];
						if ($session['user']['hitpoints'] <
								$session['user']['maxhitpoints'])
							$session['user']['hitpoints'] =
								$session['user']['maxhitpoints'];
						$session['user']['hitpoints'] +=
							($strength * get_module_setting("tempgain"));
						output("`&You feel healthy!");
						output("`^(You gain %s temporary %s.)",
								$strength * get_module_setting("tempgain"),
								translate_inline($strength *
									get_module_setting("tempgain") == 1 ?
									"hitpoint" : "hitpoints"));
						$potiontype = "health";
						break;
					case 4:
						$done = ['headline' => 'A Forgetfulness Elixir', 'gains' => []];
						$session['user']['specialty']="";
						output("`&You feel completely directionless in life.");
						output("You should rest and make some important decisions about your life!");
						output("`^(Your specialty has been reset.)");
						$potiontype = "forgetfulness";
						break;
					case 5:
						$done = ['headline' => 'A Transmutation Elixir', 'gains' => []];
						$session['user']['race']=RACE_UNKNOWN;
						output("`@You double over retching from the effects of transformation potion as your bones turn to gelatin!`n");
						output("`^(Your race has been reset and you will be able to chose a new one tomorrow.)");
						strip_buff('racialbenefit');
						$potiontype = "transmutation";
                        require_once 'src/Game/TransmutationState.php';
                        $rounds=(int)get_module_setting('transmuteturns');
                        if (isset($session['bufflist']['transmute'])) {
                            $buff=\Resurrection\Game\TransmutationState::read($session['bufflist']['transmute']);
                            $buff['rounds'] += $rounds;
                            $buff=\Resurrection\Game\TransmutationState::read($buff);
                        } else {
                            $buff=\Resurrection\Game\TransmutationState::create($rounds,(float)get_module_setting('atkmod'),(float)get_module_setting('defmod'),(int)get_module_setting('survive'));
                        }
                        apply_buff('transmute',$buff);
						break;
					}
					debuglog("used $gemcount gems on $potiontype potions");
				}else{
					output("`n`nYou feel as though your gems would be better used elsewhere, not on some smelly potion.");
				}
			}
                    foreach (['gems'=>2147483647,'hitpoints'=>2147483647,'maxhitpoints'=>4294967295] as $field=>$maximum) {
                        if ($session['user'][$field]<0 || $session['user'][$field]>$maximum) throw new DomainException('Potion state exceeds bounds.');
                    }
                    if ($session['user']['charm']<0 || $session['user']['charm']>4294967295) throw new DomainException('Charm exceeds bounds.');
                    if (isset($session['bufflist']['transmute']['rounds']) && $session['bufflist']['transmute']['rounds']>2147483647) throw new DomainException('Potion duration exceeds bounds.');
                    return $done;
                });
                });
            } catch (DomainException|InvalidArgumentException $error) {
                if ($drink) cedrikspotions_why($drink, $barkeep, true);
                cedrikspotions_refuse(400, 'Potion purchase rejected. Nothing was changed.');
            }
            catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); cedrikspotions_refuse(500, 'Potion purchase was not completed. Nothing was changed.'); }
	}
	cedrikspotions_page($barkeep, $done, $heard ?? '');
	page_footer();
}

/** What one elixir's button is bound to: the price it says, the player and their gems. */
function cedrikspotions_context(int $wish, string $price): string {
    global $session;
    return resurrection_shop_context($price, [$wish, (string)$session['user']['acctid'], (string)$session['user']['gems']]);
}

/** The five elixirs: the setting that offers each, and its name, in 1.1.2's order. */
function cedrikspotions_potions(): array {
    return [1=>['ischarm','Charm'], 2=>['ismax','Vitality'], 3=>['istemp','Health'], 4=>['isforget','Forgetfulness'], 5=>['istrans','Transmutation']];
}

/** The one price of every elixir offered, for his menu's line, or null where they differ, none is offered or a price cannot be read. */
function cedrikspotions_one_price(): ?int {
    $prices = [];
    foreach (cedrikspotions_potions() as $wish => [$setting]) {
        if (get_module_setting($setting, 'cedrikspotions') != 1) continue;
        try { $prices[] = cedrikspotions_price($wish); }
        catch (DomainException $error) { return null; }
    }
    $prices = array_unique($prices);
    return count($prices) === 1 ? (int)reset($prices) : null;
}

/** Whether the vitality elixir's hitpoints last until the next Green Dragon: 1.1.2's rule. */
function cedrikspotions_vitality_temporary(): bool {
    return !get_module_setting("carrydk") || (is_module_active("globalhp") && !get_module_setting("carrydk", "globalhp"));
}

/** What one dose does, in one line, from the module's settings. Plain text. */
function cedrikspotions_line(int $wish): string {
    $one = static fn (int $count, string $single, string $many): string => $count === 1
        ? (string)translate_inline($single) : resurrection_shop_format($many, [number_format($count)]);
    switch ($wish) {
    case 1: return $one((int)get_module_setting('charmgain'), '1 more charm.', '%s more charm.');
    case 2:
        $count = (int)get_module_setting('vitalgain');
        return cedrikspotions_vitality_temporary()
            ? $one($count, '1 more max hitpoint, until you slay the Green Dragon.', '%s more max hitpoints, until you slay the Green Dragon.')
            : $one($count, '1 more max hitpoint, permanent.', '%s more max hitpoints, permanent.');
    case 3: return $one((int)get_module_setting('tempgain'), 'Heals you completely, then adds 1 hitpoint.', 'Heals you completely, then adds %s hitpoints.');
    case 4: return (string)translate_inline('You lose your specialty and choose another on your next new day.');
    case 5:
        $costs = [];
        foreach (['atkmod' => ['%s%% less attack', '%s%% more attack'], 'defmod' => ['%s%% less defense', '%s%% more defense']] as $setting => [$less, $more]) {
            $percent = round(((float)get_module_setting($setting) - 1) * 100, 2);
            if ($percent != 0) $costs[] = resurrection_shop_format($percent < 0 ? $less : $more, [resurrection_shop_number(abs($percent))]);
        }
        $count = (int)get_module_setting('transmuteturns');
        $sick = $one($count, '1 round', '%s rounds');
        $with = count($costs) === 2 ? resurrection_shop_format('%s and %s', $costs) : ($costs[0] ?? '');
        return translate_inline('You lose your race and choose another on your next new day.') . ' '
            . ($with === '' ? resurrection_shop_format("You're sick for %s.", [$sick]) : resurrection_shop_format("You're sick for %s, with %s.", [$sick, $with]));
    }
    return '';
}

/**
 * Why a pressed elixir was refused, in the game's words, where one is true now; then the request ends (409, nothing changed,
 * the way back to the elixirs). Without one this returns, and the refusal is the one any old form gets. Before the press was
 * spent ($spent false) only this session's own token for this button is answered: the account under it changed.
 */
function cedrikspotions_why(int $wish, string $barkeep, bool $spent = false): void {
    global $session;
    if (!$spent) {
        $entry = $_SESSION['actions']['cedrik-drink-'.$wish] ?? null;
        $token = $_POST['action_token'] ?? null;
        if (!is_array($entry) || !is_string($token) || !hash_equals((string)($entry['token'] ?? ''), $token)) return;
    }
    if (get_module_setting(cedrikspotions_potions()[$wish][0], 'cedrikspotions') != 1) return;
    try { $price = cedrikspotions_price($wish); }
    catch (DomainException $error) { return; }
    if ((int)$session['user']['gems'] < $price) {
        $lines = [resurrection_shop_words("%s`0 stares at you blankly.", [$barkeep]),
            resurrection_shop_words("\"`%You don't have that many gems, `bgo get some more gems!`b`0\" he says.")];
    } elseif (!$spent) {
        $lines = [(string)translate_inline('Your situation changed. Return to the inn and ask again.', 'inn')];
    } else {
        return;
    }
    require_once 'lib/inn_economy.php';
    resurrection_shop_refuse((string)translate_inline('Magic Elixirs', 'inn'), $lines,
        !empty($session['user']['alive']) ? [(string)translate_inline('Return to the potions'), 'runmodule.php?module=cedrikspotions&op=gems'] : null);
}

/**
 * The elixirs (maintenance task 60): after a press the answer, else 1.1.2's line about gems and the price; how many gems you
 * have; each elixir offered as a row, one press for one, Forgetfulness and Transmutation asking first; and under them 1.1.2's
 * box, to give him more at once.
 *
 * @param array{headline: string, gains: list<array{0: string, 1: int|float, 2: string}>}|null $done
 */
function cedrikspotions_page(string $barkeep, ?array $done, string $heard): void {
    global $session;
    $random = get_module_setting("random");
    $mincost = 0;
    $maxcost = 0;
    foreach (cedrikspotions_potions() as $wish => [$setting]) {
        if (!get_module_setting($setting)) continue;
        $cm = get_module_setting(['', 'charmcost', 'maxcost', 'tempcost', 'forgcost', 'transcost'][$wish]);
        if ($mincost==0 || $cm < $mincost) $mincost = $cm;
        if ($maxcost==0 || $cm > $maxcost) $maxcost = $cm;
    }
    if ($done !== null) {
        $headline = ['short' => 'Not Enough Gems', 'none' => 'No Elixir'][$done['headline']] ?? $done['headline'];
        $gains = [];
        foreach ($done['gains'] as [$icon, $number, $words]) {
            // One is a hitpoint, not hitpoints (maintenance task 61).
            if ((int)$number === 1) $words = ['max hitpoints' => 'max hitpoint', 'temporary hitpoints' => 'temporary hitpoint'][$words] ?? $words;
            if ((int)$number > 0) $gains[] = [$icon, '+'.number_format((int)$number), (string)translate_inline($words)];
        }
        // What the game printed stands in the box as it was printed, its colors and its lines.
        resurrection_shop_answer((string)translate_inline($headline), [], $gains, $done['headline'] === 'short', $heard);
    } else {
        if ($random || $mincost == $maxcost) {
            $cost = $random ? get_module_setting("randcost") : $mincost;
            $line = resurrection_shop_words("\"`%You have gems, do ya?`0\" %s`0 asks.  \"`%Well, I'll make you a magic elixir for `^ %s %s`%!`0\"",
                [$barkeep, $cost, translate_inline($cost == 1?"gem" : "gems")]);
        } else {
            $line = resurrection_shop_words("\"`%You have gems, do ya?`0\" %s`0 asks.  \"`%Well, I'll make you a magic elixir for between `^%s and %s gems`%, depending on which one you want!`0\"",
                [$barkeep, $mincost, $maxcost]);
        }
        rawoutput(resurrection_shop_story([$line], null, 'rz-inn-story rz-inn-lead'));
    }

    $gems = (int)$session['user']['gems'];
    rawoutput('<p class="rz-inn-have">'.resurrection_plain_text($gems === 1 ? translate_inline('You have 1 gem.')
        : resurrection_shop_format('You have %s gems.', [number_format($gems)])).'</p>');

    $link = appendcount("runmodule.php?module=cedrikspotions&op=gems");
    $address = "runmodule.php?module=cedrikspotions&op=gems";
    $rows = [];
    $offered = [];
    foreach (cedrikspotions_potions() as $wish => [$setting, $name]) {
        if (get_module_setting($setting) != 1) continue;
        $offered[$wish] = $name;
        $said = (string)translate_inline($name);
        try { $price = cedrikspotions_price($wish); }
        catch (DomainException $error) { $price = null; }
        $side = '';
        $far = false;
        if ($price !== null) {
            $amounts = resurrection_shop_amounts(0, $price);
            if ($gems < $price) {
                $far = true;
                $side = resurrection_shop_short(resurrection_plain_text($amounts), resurrection_shop_missing(0, $price - $gems, false));
            } else {
                $asks = $wish === 4 || $wish === 5;
                $verb = (string)translate_inline('Drink');
                $press = $asks ? (string)translate_inline('Yes, Drink It') : $verb;
                $form = cedrikspotions_button($address, $wish, $price, resurrection_shop_face($press, resurrection_plain_text($amounts)),
                    resurrection_shop_label($asks ? $press.':' : $press, $said, $amounts));
                if (!$asks) $side = $form;
                else {
                    $loses = translate_inline($wish === 4 ? "You'll have no specialty until your next new day, when you choose one."
                        : "You'll have no race until your next new day, when you choose one.");
                    if ($wish === 5) {
                        $count = (int)get_module_setting('transmuteturns');
                        $loses .= ' '.($count === 1 ? translate_inline("You'll be sick for 1 round.") : resurrection_shop_format("You'll be sick for %s rounds.", [number_format($count)]));
                    }
                    $side = '<details class="rz-sure"><summary class="'.resurrection_button_class().'" aria-label="'
                        .htmlspecialchars(resurrection_shop_label($verb, $said, $amounts), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'">'
                        .resurrection_shop_face($verb, resurrection_plain_text($amounts)).'</summary><div class="rz-sure-ask"><p>'
                        .resurrection_plain_text($loses).'</p>'.$form.'</div></details>';
                }
            }
        }
        $rows[] = resurrection_shop_row(['name' => resurrection_shop_name($said), 'line' => resurrection_plain_text(cedrikspotions_line($wish)), 'side' => $side, 'far' => $far]);
    }
    if ($rows !== []) {
        rawoutput('<div class="rz-bar rz-elixirs">'.resurrection_shop_head((string)translate_inline('And What Do You Wish For?')).resurrection_shop_rows($rows).'</div>');
        // 1.1.2's box, folded away under the rows: more than one dose at once.
        addnav("", $link);
        $give = translate_inline("Give");
        rawoutput('<details class="rz-atonce"><summary>'.resurrection_plain_text(translate_inline('Give Him More at Once')).'</summary>');
        rawoutput("<form action='".htmlspecialchars($link, ENT_QUOTES, 'UTF-8')."' method='POST'>");
        rawoutput(resurrection_action_fields('cedrik-purchase',(string)$session['user']['acctid']));
        rawoutput('<div class="rz-field">'.resurrection_label_for('cedrik-gemcount', "Give him how many gems?", true));
        rawoutput("<input name='gemcount'".resurrection_control_id('cedrik-gemcount')." inputmode='numeric' value='0'></div>");
        rawoutput("<fieldset><legend class='rz-sr'>".resurrection_plain_text(translate_inline('And what do you wish for?')).'</legend>');
        foreach ($offered as $wish => $name) {
            rawoutput('<label><input type="radio" name="wish" value="'.$wish.'"'.($wish === 1 ? ' checked' : '').'>');
            output($name);
            if ($mincost != $maxcost) {
                $cm = get_module_setting(['', 'charmcost', 'maxcost', 'tempcost', 'forgcost', 'transcost'][$wish]);
                $unit = translate_inline($cm==1?"gem":"gems");
                if ($wish === 1) output("(%s %s for %s charm)", $cm, $unit, get_module_setting("charmgain"));
                elseif ($wish === 2) {
                    $hm = get_module_setting("vitalgain");
                    $hptype = translate_inline(cedrikspotions_vitality_temporary() ? "temporary" : "permanent");
                    output("(%s %s for %s %s max %s)", $cm, $unit, $hm, $hptype, translate_inline($hm==1?"hitpoint":"hitpoints"));
                } elseif ($wish === 3) {
                    $hm = get_module_setting("tempgain");
                    output("(%s %s for %s %s)", $cm, $unit, $hm, translate_inline($hm == 1? "hitpoint":"hitpoints"));
                } else output_notl("(%s %s)", $cm, $unit);
            }
            output_notl("`0");
            rawoutput("</label>");
        }
        rawoutput('</fieldset><button type="submit" class="'.resurrection_button_class().'" data-rz-once>'.resurrection_plain_text($give).'</button></form></details>');
    }
    addnav(array("Return to %s`0", $barkeep), "inn.php?op=bartender");
}

/** One elixir's button: a POST with a scope of its own, bound to its price, made last so that it fits the player as saved. */
function cedrikspotions_button(string $url, int $wish, int $price, string $face, string $label): string {
    return resurrection_made_last(static function () use ($url): void {
        if (!is_blocked($url)) addnav('', $url);
    }, static function () use ($url, $wish, $price, $face, $label): string {
        global $session;
        if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
        $fields = resurrection_action_fields('cedrik-drink-'.$wish, resurrection_shop_as_saved(static fn (): string => cedrikspotions_context($wish, (string)$price)));
        return '<form method="POST" action="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" class="rz-buy">'.$fields
            .'<input type="hidden" name="drink" value="'.$wish.'"><input type="hidden" name="wish" value="'.$wish.'"><input type="hidden" name="gemcount" value="'.$price.'">'
            .'<button type="submit" class="'.resurrection_button_class().' rz-ware-button"'.resurrection_button_once().' aria-label="'.htmlspecialchars($label, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'">'.$face.'</button></form>';
    });
}

/**
 * A refused potion request in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one
 * way out, Cedrik's potions (runmodule.php?module=cedrikspotions&op=gems), whose GET only shows the form; the Shades
 * for the dead.
 */
function cedrikspotions_refuse(int $status, string $message): never {
    require_once 'lib/inn_economy.php';
    resurrection_inn_refuse($status, $message, ['Return to the potions', 'runmodule.php?module=cedrikspotions&op=gems']);
}

/** Persisted vitality bookkeeping is a bounded count, never an arbitrary scalar. */
function cedrikspotions_extra_hp(): int {
    $raw=get_module_pref('extrahps','cedrikspotions');
    if ($raw===null || $raw==='') return 0;
    if (!is_int($raw) && !is_string($raw)) throw new DomainException('Invalid vitality state.');
    $value=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>4294967295]]);
    if ($value===false) throw new DomainException('Invalid vitality state.');
    return $value;
}

/** Exact configured vocabulary; quantity still means gems offered, as historically. */
function cedrikspotions_price(int $wish): int {
    $keys=[1=>'charmcost',2=>'maxcost',3=>'tempcost',4=>'forgcost',5=>'transcost'];
    if (!isset($keys[$wish])) throw new DomainException('Unknown potion.');
    $random = get_module_setting('random','cedrikspotions');
    if (!in_array((string)$random,['0','1'],true)) throw new DomainException('Invalid price mode.');
    if ((string)$random === '1') {
        [$min,$max] = cedrikspotions_random_bounds();
        $cost = get_module_setting('randcost','cedrikspotions');
    } else {
        $min=1; $max=10; $cost=get_module_setting($keys[$wish],'cedrikspotions');
    }
    $price=filter_var($cost,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($price === false) throw new DomainException('Invalid potion price.');
    return $price;
}

/** @return array{int,int} */
function cedrikspotions_random_bounds(): array {
    $min=filter_var(get_module_setting('minrand','cedrikspotions'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9]]);
    $max=filter_var(get_module_setting('maxrand','cedrikspotions'),FILTER_VALIDATE_INT,['options'=>['min_range'=>2,'max_range'=>10]]);
    if ($min === false || $max === false || $min>$max) throw new DomainException('Invalid random potion bounds.');
    return [$min,$max];
}
?>
