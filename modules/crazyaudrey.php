<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

//ver 1.1 - added a little newday-runonce routine to return the creatures to
//			    some default value after a specified number of days

function crazyaudrey_getmoduleinfo(){
	$info = array(
		"name"=>"Crazy Audrey's Petting Zoo",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
		"settings"=>array(
			"Crazy Audrey Settings,title",
			"cost"=>"Cost to pet,int|5",
			"animal"=>"Name of animal (should be singular)|Kitten",
			"animals"=>"Plural name of animal|Kittens",
			"lanimal"=>"Lowercase name of animal (should be singular)|kitten",
			"lanimals"=>"Lowercase plural name of animal|kittens",
			"The last ones only need to be different for languages which do not capitalize nouns,note",
			"sound"=>"Sound that animal makes|mew",
			"buffname"=>"Name of buff from animal|Warm Fuzzies",
			"gamedaysremaining"=>"How many game days should the animal remain? (set to -1 for indefinite),int|-1",
			"defaultanimal"=>"Name of default animal (should be singular)|Kitten",
			"defaultanimals"=>"Plural name of default animal|Kittens",
			"defaultsound"=>"Sound that default animal makes|mew",
			"defaultbuffname"=>"Name of buff from default animal|Warm Fuzzies",
			"profit"=>"How much profit has Audrey made?,int|5",
			"villagepercent"=>"How often will you see Crazy Audrey sitting in the village square?,range,0,100,1|20",

		),
		"prefs"=>array(
			"Crazy Audrey User Preferences,title",
			"played"=>"Played Baskets Today?,bool|0",
            "paidvisit"=>"Paid Village visit awaiting baskets,viewonly|0",
		)
	);
	return $info;
}

function crazyaudrey_install(){
	module_addhook("village");
	module_addhook("village-desc");
	module_addhook("newday");
	module_addhook("newday-runonce");
	module_addeventhook("forest", "return 100;");
	return true;
}

function crazyaudrey_uninstall(){
	return true;
}

function crazyaudrey_dohook($hookname,$args){
	global $session;
	$animals = get_module_setting("animals");
	$lcanimals = get_module_setting("lanimals");
	switch($hookname){
	case "village-desc":
		if (e_rand(1, 100) <= get_module_setting("villagepercent")) {
			output("`n`%Crazy Audrey is here with her `#%s`%!`n",$lcanimals);
			$args['doaudrey'] = 1;
		}

	case "village":
		if (!array_key_exists("doaudrey",$args)) $args['doaudrey'] = false;
		if ($args['doaudrey']) {
			$cost = get_module_setting("cost");
			// And since the capital can change the texts
			tlschema($args['schemas']['marketnav']);
			addnav($args["marketnav"]);
			tlschema();
			addnav(array(" ?Pet Crazy Audrey's %s`0 (`^%s gold`0)",$animals,$cost),"runmodule.php?module=crazyaudrey&op=pet");
			// One press (maintenance task 64; until then a link to a page that asked to confirm the visit).
			resurrection_nav_press("runmodule.php?module=crazyaudrey&op=pet","crazyaudrey-village",crazyaudrey_context("pet"));
		}
		break;
	case "newday":
		set_module_pref("played",0);
        set_module_pref("paidvisit",0);
		break;
	case "newday-runonce":
		$daysremaining=get_module_setting("gamedaysremaining");
		if ($daysremaining>0){
			$daysremaining -= 1;
			set_module_setting("gamedaysremaining",$daysremaining);
		}
		if($daysremaining==0){
		//This is intentionally not an elseif
			set_module_setting("animal",get_module_setting("defaultanimal"));
			set_module_setting("animals",get_module_setting("defaultanimals"));
			set_module_setting("sound",get_module_setting("defaultsound"));
			set_module_setting("buffname",get_module_setting("defaultbuffname"));
			set_module_setting("gamedaysremaining",-1);
		}
		break;

	}
	return $args;
}

function crazyaudrey_runevent($type)
{
	// We act the same for all event types
	crazyaudrey_baskets($type);
}

/** What Audrey says of her game, whole, her verses in their lines (resurrection_event_story()). */
function crazyaudrey_offer($type, $op): array
{
	$lcanimal = get_module_setting("lanimal");
	$lcplural = get_module_setting("lanimals");
	$sound  = get_module_setting("sound");
	$said = [];
	if ($op == "baskets") {
		$said[] = resurrection_dead_line("`5You reach for the lid of one of Crazy Audrey's baskets when you think she is distracted, when out of nowhere, Crazy Audrey appears, ranting feverishly about colored %s, and pulls the baskets to her.`n`n", [$lcplural]);
	} elseif ($type == "forest") {
		$said[] = resurrection_dead_line("`5You stumble across a clearing that is oddly quiet.");
		$said[] = resurrection_dead_line("To one side are three baskets, tightly lidded.");
		$said[] = resurrection_dead_line("Finding this curious, you cautiously approach them when you hear the faint %s`5 of a %s`5.", [$sound, $lcanimal]);
		$said[] = resurrection_dead_line("You reach for the lid of the first basket when out of nowhere, Crazy Audrey appears, ranting feverishly about colored %s`5, and pulls the baskets to her.`n`n", [$lcplural]);
	}
	return [...$said,
		resurrection_dead_line("Taken somewhat aback, you decide you had best question her about these %s.`n`n", [$lcplural]),
		resurrection_dead_line("\"`#Tell me, good woman,`5\" you begin...`n`n"),
		resurrection_dead_line("\"`%GOOD GOOD good good goodgoodgoodgoodgood...`5\" Audrey begins to repeat."),
		resurrection_dead_line("Unflustered, you persist.`n`n"),
		resurrection_dead_line("\"`#What are these %s`# you speak of?`5\"`n`n", [$lcplural]),
		resurrection_dead_line("Amazingly, Crazy Audrey suddenly grows quiet and begins to speak in a regal accent both melodious and soft.`n`n"),
		resurrection_dead_line("\"`%Of these baskets, have I three,`n"),
		resurrection_dead_line("Four %s`% inside each there do be.`n`n", [$lcplural]),
		resurrection_dead_line("Minds of their own, do they have,`n"),
		resurrection_dead_line("Should two alike emerge, you'll get this salve.`n`n"),
		resurrection_dead_line("Energy it gives, to fight your foes,`n"),
		resurrection_dead_line("Merely rub it 'tween your toes.`n`n"),
		resurrection_dead_line("Should no two alike show their head,`n"),
		resurrection_dead_line("Earlier today, you'll see your bed.`n`n"),
		resurrection_dead_line("That then is my proposition,`n"),
		resurrection_dead_line("Shall thou take it, or from me run?`5\"`n`n"),
		resurrection_dead_line("Will you play her game?"),
	];
}

/**
 * The three baskets in the order she thumped them, each with what looks out of it and its color's name in the text color. The
 * pictures are decoration. A host's own animal has the one picture for its four colors.
 *
 * @param list<int> $drawn 0 to 3, a color, or 4, the hedgehog
 * @param array<int, string> $colors the colors' names, translated
 */
function crazyaudrey_row(array $drawn, array $colors): string
{
	$pictures = ["calico", "tiger", "ginger", "white", "hedgehog"];
	$kitten = trim(full_sanitize((string)get_module_setting("animal"))) === "Kitten";
	$html = "";
	foreach ($drawn as $color) {
		$picture = \Resurrection\Ui\Art::event($color === 4 || $kitten ? $pictures[$color] : "other");
		$html .= '<li>' . ($picture === null ? '' : '<img src="' . htmlspecialchars($picture['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="' . $picture['width'] . '" height="' . $picture['height'] . '">')
			. '<b>' . resurrection_plain_text($colors[$color]) . '</b></li>';
	}
	return '<ol class="rz-baskets">' . $html . '</ol>';
}

function crazyaudrey_baskets($type)
{
	global $session;
	require_once("lib/event_view.php");

	if ($type == "forest") {
		$session['user']['specialinc'] = "module:crazyaudrey";
	}

	$lcanimal = get_module_setting("lanimal");
	$lcplural = get_module_setting("lanimals");

	$op = httpget('op');
	if ($op == "" || $op == "search" || $op == "baskets") {
		$said = crazyaudrey_offer($type, $op);
		if ($type == "forest") {
			resurrection_event_asks($said, [
				['play', "Play Her Game", "", 'P'],
				['run', "Run Away", "", 'R'],
			], true);
		} else {
			$from = "runmodule.php?module=crazyaudrey&";
			rawoutput(resurrection_event_story($said, true));
			rawoutput(resurrection_event_bar([
				['url' => $from . 'op=play', 'label' => "Play Her Game", 'note' => '', 'key' => 'P'],
				['url' => $from . 'op=run', 'label' => "Run Away", 'note' => '', 'key' => 'R', 'go' => true],
			], 'crazyaudrey-village', static fn (): string => crazyaudrey_context("play")));
		}
	}else if($op=="run"){
		resurrection_event_ends((string)translate_inline("You Run, Very Quickly"), [resurrection_dead_line("`5You run, very quickly, away from this mad woman.")]);
	}else if($op=="play"){
		if ($type == "module-internal") {
			set_module_pref("played",1);
            set_module_pref("paidvisit",0);
		}
		$colors = array("`^C`&a`Ql`6i`7c`qo","`7T`&i`7g`&e`7r","`QGinger","`&White","`^`bHedgehog!`b");
		$colors = translate_inline($colors);
		$c1 = e_rand(0,3);
		$c2 = e_rand(0,3);
		$c3 = e_rand(0,3);
		if (e_rand(1,20)==1) {
			$c1=4; $c2=4; $c3=4;
		}
		$tale = [resurrection_dead_line("`5You agree to Crazy Audrey's preposterous game and she thumps the first basket on the lid.")];

		if ($c1 == 4) {
			$tale[] = resurrection_dead_line("A %s`5 peeks its head out.`n`n", [$colors[$c1]]);
		} else {
			$tale[] = resurrection_dead_line("A %s`5 %s`5 peeks its head out.`n`n", [$colors[$c1], $lcanimal]);
		}
		if ($c2 == 4) {
			$tale[] = resurrection_dead_line("Crazy Audrey then thumps the second basket on the lid, and a %s`5 peeks its head out.`n`n", [$colors[$c2]]);
		} else {
			$tale[] = resurrection_dead_line("Crazy Audrey then thumps the second basket on the lid, and a %s`5 %s`5 peeks its head out.`n`n", [$colors[$c2], $lcanimal]);
		}
		if ($c3 == 4) {
			$tale[] = resurrection_dead_line("She thumps the third basket on the lid, and a %s`5 hops out and bounds up to Crazy Audrey's shoulder.`n`n", [$colors[$c3]]);
		} else {
			$tale[] = resurrection_dead_line("She thumps the third basket on the lid, and a %s`5 %s`5 hops out and bounds up to Crazy Audrey's shoulder.`n`n", [$colors[$c3], $lcanimal]);
		}

		$lost = false;
		if ($c1==$c2 && $c2==$c3){
			if ($c1==4){
				$headline = "Hedgehogs!";
				$where = translate_inline($type=="forest"?"forest":"crowd");
				$said = [
					resurrection_dead_line("\"`%Hedgehogs?  HEDGEHOGS??  Hahahahaha, HEDGEHOGS!!!!`5\" shouts Crazy Audrey as she snatches them up in glee and runs cheering into the %s.", [$where]),
					resurrection_dead_line("You notice that she has dropped a full BAG of those wonderful salves.`n`n"),
					resurrection_dead_line("`^You gain FIVE forest fights!"),
				];
				$session['user']['turns']+=5;
			}else{
				$headline = "Three Alike!";
				$said = [
					resurrection_dead_line("\"`%Argh, you are ALL very bad %s`%!`5\" shouts Crazy Audrey before hugging her shoulder %s`5 and putting it back in the basket.", [$lcplural, $lcanimal]),
					resurrection_dead_line("\"`%Because my %s`% all were alike, I grant you TWO salves.`5\"`n`n", [$lcplural]),
					resurrection_dead_line("You rub the salves on your toes.`n`n"),
					resurrection_dead_line("`^You gain TWO forest fights!"),
				];
				$session['user']['turns']+=2;
			}
		}elseif ($c1==$c2 || $c2==$c3 || $c1==$c3){
			$headline = "Two Alike!";
			$said = [
				resurrection_dead_line("\"`%Garr, you crazy %s`%, what do you know?  Why I ought to paint you all different colors!`5\"", [$lcplural]),
				resurrection_dead_line("Despite her threatening words, Crazy Audrey pets the %s`5 on her shoulder and places it back in the basket, before giving you your salve, which you rub all over your toes.`n`n", [$lcanimal]),
				resurrection_dead_line("`^You gain a forest fight!"),
			];
			$session['user']['turns']++;
		}else{
			$headline = "No Two Alike";
			$lost = true;
			$said = [
				resurrection_dead_line("\"`%Well done my pretties!`5\" shouts Crazy Audrey."),
				resurrection_dead_line("Just then her shoulder-mounted %s`5 leaps at you.", [$lcanimal]),
			];
			if ($session['user']['turns'] > 0) {
				$said[] = resurrection_dead_line("In fending it off, you lose some energy.");
				$msg = "`^You lose a forest fight!";
				$session['user']['turns']--;
			} else {
				$said[] = resurrection_dead_line("In fending it off, you get a nasty scratch along one side of your face.");
				$msg = "`^You lose a charm point!";
				if ($session['user']['charm'] > 0)
					$session['user']['charm']--;
			}
			$said[] = resurrection_dead_line("Finally it hops back in its basket and all is quiet.");
			$said[] = resurrection_dead_line("Crazy Audrey cackles quietly and looks at you.`n`n");
			$said[] = resurrection_dead_line($msg);
		}
		resurrection_event_ends((string)translate_inline($headline), $said, $lost, $tale, crazyaudrey_row([$c1, $c2, $c3], $colors));
	}

	if ($op == "run" || $op=="play") {
		if ($type == "forest") {
			$session['user']['specialinc'] = "";
		}
	}
}

/** What stands beside her in the village: her sign, and what is in the basket under it. */
function crazyaudrey_sign(): array {
	return [
		resurrection_dead_line("`5You cautiously approach Crazy Audrey."),
		resurrection_dead_line("Next to her is a sign that reads, \"`#%s gold to pet %s`#,`5\" and a basket filled with `^%s`5 gold!",
			[get_module_setting("cost"), get_module_setting("lanimals"), get_module_setting("profit")]),
	];
}

/** Her words to a player who has played with her today, whole. */
function crazyaudrey_known(): array {
	$lcanimal = get_module_setting("lanimal");
	$lcplural = get_module_setting("lanimals");
	return [
		resurrection_dead_line("`5As you approach closer, Crazy Audrey looks up and screams at you. \"`%Hey!!  I recognize you!  You've already played with my %s`% today!  Get away from here, you pervy %s`% fancier!`5\"", [$lcplural, $lcanimal]),
		resurrection_dead_line("You quickly step back and admire the %s`5 from a safe distance.", [$lcplural]),
	];
}

/**
 * Petting them, inside the visit's transaction: what it costs is paid and what it gives is the module's own buff. A purse that is
 * short pays nothing, and nothing changes. crazyaudrey_petted() shows it.
 *
 * @return array{paid: bool, played: bool, said: list<string>, buff: array<string, mixed>}
 */
function crazyaudrey_pet(): array {
	global $session;
	$cost = get_module_setting("cost");
	$lcplural = get_module_setting("lanimals");
	$profit = get_module_setting("profit");
	$said = crazyaudrey_sign();
	$played = get_module_pref("played") != 0;
	if ($session['user']['gold'] < $cost) {
		$said[] = resurrection_dead_line("Not having `^%s`5 gold, you wander sadly away.", [$cost]);
		return ['paid' => false, 'played' => $played, 'said' => $said, 'buff' => []];
	}
	$said[] = resurrection_dead_line("You place your `^%s`5 gold in the basket, and spend a few minutes petting one of the %s`5.", [$cost, $lcplural]);
	$said[] = resurrection_dead_line("Soon though, Crazy Audrey chases you off, and you stand at a distance admiring the %s`5.", [$lcplural]);
	$session['user']['gold']-=$cost;
	set_module_pref("paidvisit",1);
	debuglog("spent $cost gold to pet audrey's pets");
	$profit += $cost;
	set_module_setting("profit",$profit);
	$buffname = htmlspecialchars((string)get_module_setting("buffname"), ENT_QUOTES, "UTF-8");
	$buff = array("name"=>$buffname,"rounds"=>5,"activate"=>"defense","defmod"=>1.05, "schema"=>"module-crazyaudrey");
	apply_buff('crazyaudrey',$buff);
	return ['paid' => true, 'played' => $played, 'said' => $said, 'buff' => $buff];
}

/**
 * The page after the press: what petting them cost, and what it gives, read from the buff, then her baskets for a player she has
 * not played with today, else her words about that and the village.
 *
 * @param array{paid: bool, played: bool, said: list<string>, buff: array<string, mixed>} $visit
 */
function crazyaudrey_petted(array $visit): void {
	require_once("lib/villagenav.php");
	if (!$visit['paid']) {
		rawoutput(resurrection_event_story($visit['said']));
		rawoutput(resurrection_next_way());
		villagenav();
		return;
	}
	$buff = $visit['buff'];
	$gains = resurrection_event_changed();
	$more = (int)round(($buff['defmod'] - 1) * 100);
	$gains[] = ['defense', resurrection_shop_format('+%s%%', [$more]), resurrection_shop_format('defense for %s rounds', [$buff['rounds']])];
	resurrection_event_answer(html_entity_decode((string)$buff['name'], ENT_QUOTES, 'UTF-8'), $visit['said'], $gains);
	$near = resurrection_dead_line("`5After a few minutes, you once again try to approach in order to look into her baskets.");
	rawoutput(resurrection_event_story($visit['played'] ? [$near, ...crazyaudrey_known()] : [$near]));
	if ($visit['played']) rawoutput(resurrection_next_way());
	else rawoutput(resurrection_next_links([["runmodule.php?module=crazyaudrey&op=baskets", 'L', (string)translate_inline("Look at Her Baskets"), '']]));
	villagenav();
}

/** What Audrey's forms in the village are bound to: the account, its day and what they do. The village's live talk changes neither. */
function crazyaudrey_context(string $op): string {
	global $session;
	return (string)$session["user"]["acctid"].":".(string)$session["user"]["lasthit"].":".$op;
}

/**
 * Where a refused visit leads: from the press on the map the village Crazy Audrey stands in, from her game her baskets, whose page
 * has her words for a player who may not play (the Shades for the dead).
 * @return array{0: string, 1: string}
 */
function crazyaudrey_way(string $op): array {
    return $op === "play" ? resurrection_event_back("Return to Crazy Audrey", "runmodule.php?module=crazyaudrey&op=baskets")
        : resurrection_event_back("Return to the village", "village.php");
}

/** A refused visit in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and that one way out. */
function crazyaudrey_refuse(int $status, string $message, string $op = ""): never {
    resurrection_refuse_page($status, $message, "Crazy Audrey", $message, crazyaudrey_way($op));
}

function crazyaudrey_run(){
    global $session;
    require_once "lib/typed_editor.php";
    require_once "lib/event_view.php";
    require_once "lib/villagenav.php";
    $op = httpget("op");
    if (!is_string($op) || !in_array($op,["pet","baskets","play","run"],true)) {
        crazyaudrey_refuse(400, "Invalid Audrey action. Nothing was changed.");
    }
    $post = $_SERVER["REQUEST_METHOD"] === "POST";
    // The same press sent again gets the page the first one gave.
    if ($post) resurrection_dead_consume("crazyaudrey-village",crazyaudrey_context($op),crazyaudrey_way($op),"Crazy Audrey");
    page_header($op === "pet" ? "Crazy Audrey's Zoo" : "Crazy Audrey");
    $visit = null;
    resurrection_event_begin("runmodule.php?module=crazyaudrey&");
    try {
        if ($post) {
            resurrection_player_mutation(function () use ($op, &$visit) {
                global $session;
                $active=db_query("SELECT active FROM ".db_prefix("modules")." WHERE modulename=? FOR UPDATE",true,["crazyaudrey"]);
                if (count($active)!==1 || (int)$active[0]["active"]!==1 || !$session["user"]["alive"] || $session["user"]["specialinc"]!=="") throw new DomainException("Unavailable visit.");
                $values=resurrection_settings_values("crazyaudrey",true);
                $schema=\Resurrection\Http\SettingDescriptor::declare(crazyaudrey_getmoduleinfo()["settings"]);
                resurrection_settings_rules("crazyaudrey",$schema,$values);
                $GLOBALS["module_settings"]["crazyaudrey"]=$values;
                db_query("SELECT setting,value FROM ".db_prefix("module_userprefs")." WHERE modulename=? AND userid=? FOR UPDATE",true,["crazyaudrey",(int)$session["user"]["acctid"]]);
                unset($GLOBALS["module_prefs"][(int)$session["user"]["acctid"]]["crazyaudrey"]);
                $played=(string)get_module_pref("played","crazyaudrey");
                $paid=(string)get_module_pref("paidvisit","crazyaudrey");
                if (!in_array($played,["0","1"],true) || !in_array($paid,["0","1"],true)) throw new DomainException("Invalid visit state.");
                if ($op==="pet") {
                    $cost=(int)get_module_setting("cost","crazyaudrey");
                    $profit=(int)get_module_setting("profit","crazyaudrey");
                    if ($cost<0 || $profit<0 || $profit>2147483647-$cost) throw new DomainException("Invalid visit.");
                    resurrection_event_counted(static function () use (&$visit): void { $visit = crazyaudrey_pet(); });
                    return;
                }
                if ($op==="play" && ($played!=="0" || $paid!=="1")) throw new DomainException("No paid unplayed visit.");
                resurrection_event_counted(static function (): void { crazyaudrey_baskets("module-internal"); });
            });
        }
    } catch (DomainException | InvalidArgumentException $error) {
        crazyaudrey_refuse(409, "This visit is unavailable. Nothing was changed.", $op);
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); crazyaudrey_refuse(500, "Audrey visit was not completed. Nothing was changed.", $op);
    }
    if ($visit !== null) {
        crazyaudrey_petted($visit);
    } elseif ($post || $op === "run") {
        // The game's end, or the way out of it, which changes nothing and is a link.
        if (!$post) resurrection_event_counted(static function (): void { crazyaudrey_baskets("module-internal"); });
        crazyaudrey_ended();
    } else crazyaudrey_visit();
    page_footer();
}

/** How her game ended in the village, with the village as the gold way on and the long tale of the three thumps under it. */
function crazyaudrey_ended(): void {
    resurrection_event_over();
    rawoutput(resurrection_next_way());
    villagenav();
    rawoutput((string)resurrection_event_tale());
}

/**
 * Her page by an address: her baskets for a visit that is paid and not played, her words for a player she has played with, and
 * else her sign with the press the village's map has.
 */
function crazyaudrey_visit(): void {
    if (get_module_pref("played") == 0 && get_module_pref("paidvisit") == 1) {
        $_GET["op"] = "baskets";
        crazyaudrey_baskets("module-internal");
        return;
    }
    if (get_module_pref("played") != 0) {
        rawoutput(resurrection_event_story(crazyaudrey_known()));
        rawoutput(resurrection_next_way());
        villagenav();
        return;
    }
    rawoutput(resurrection_event_story(crazyaudrey_sign()));
    $words = resurrection_next_words(sprintf_translate("Pet Crazy Audrey's %s", (string)get_module_setting("animals")), resurrection_shop_format("%s gold", [number_format((int)get_module_setting("cost"))]));
    $url = "runmodule.php?module=crazyaudrey&op=pet";
    addnav("", $url);
    rawoutput(resurrection_template_part("next", ["ways" => resurrection_made_last(static function (): void { resurrection_hold_key("P"); },
        static fn (): string => resurrection_next_form($url, resurrection_action_fields("crazyaudrey-village", crazyaudrey_context("pet")), $words, "P", true))]));
    villagenav();
}
?>
