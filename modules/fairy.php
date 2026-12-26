<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// mail ready
// addnews ready
// translator ready
function fairy_getmoduleinfo(){
	$info = array(
		"name"=>"Forest Fairy",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
		"settings"=>array(
			"Fairy Forest Event Settings,title",
			"carrydk"=>"Do max hitpoints gained carry across DKs?,bool|1",
			"hptoaward"=>"How many HP are given by the fairy?,range,1,5,1|1",
			"fftoaward"=>"How many FFs are given by the fairy?,range,1,5,1|1",
		),
		"prefs"=>array(
			"Fairy Forest Event User Preferences,title",
			"extrahps"=>"How many extra hitpoints has the user gained?,int",
		),
	);
	return $info;
}

function fairy_install(){
	module_addeventhook("forest", "return 100;");
	module_addhook("hprecalc");
	return true;
}

function fairy_uninstall(){
	return true;
}

function fairy_dohook($hookname,$args){
    fairy_validate_state();
	switch($hookname){
	case "hprecalc":
		$args['total'] -= fairy_extra_hp();
		if (!get_module_setting("carrydk")) {
			$args['extra'] -= fairy_extra_hp();
			set_module_pref("extrahps", 0);
		}
		break;
	}
	return $args;
}

function fairy_runevent($type)
{
	require_once("lib/increment_specialty.php");
	require_once("lib/event_view.php");
	global $session;
	$session['user']['specialinc'] = "module:fairy";

	$op = httpget('op');
    fairy_validate_state();
	if ($op=="" || $op=="search"){
		$gems = (int)$session['user']['gems'];
		resurrection_event_asks([
			resurrection_dead_line("`%You encounter a fairy in the forest."),
			resurrection_dead_line("\"`^Give me a gem!`%\" she demands."),
			resurrection_dead_line("What do you do?"),
		], [
			['give', "Give Her a Gem", $gems > 0 ? resurrection_shop_format("You have %s", [number_format($gems)]) : (string)translate_inline("You have none"), 'G'],
			['dont', "Don't Give Her a Gem", "", 'D'],
		]);
	}elseif ($op=="give"){
		$session['user']['specialinc'] = "";
		if ($session['user']['gems']>0){
			$said = [
				resurrection_dead_line("`%You give the fairy one of your hard-earned gems."),
				resurrection_dead_line("She looks at it, squeals with delight, and promises a gift in return."),
				resurrection_dead_line("She hovers over your head, sprinkles golden fairy dust down on you before flitting away."),
				resurrection_dead_line("You discover that ...`n`n`^"),
			];
			$session['user']['gems']--;
			debuglog("gave 1 gem to a fairy");
			switch(e_rand(1,7)){
			case 1:
				$extra = get_module_setting("fftoaward");
				if ($extra == 1) $said[] = resurrection_dead_line("You receive an extra forest fight!");
				else $said[] = resurrection_dead_line("You receive %s extra forest fights!", [$extra]);
				$session['user']['turns'] += $extra;
				break;
			case 2:
			case 3:
				$said[] = resurrection_dead_line("You feel perceptive and notice `%TWO gems`^ nearby!");
				$session['user']['gems']+=2;
				debuglog("found 2 gem from a fairy");
				break;
			case 4:
			case 5:
				$hptype = "permanently";
				if (!get_module_setting("carrydk") ||
						(is_module_active("globalhp") &&
						 !get_module_setting("carrydk", "globalhp")))
					$hptype = "temporarily";
				$hptype = translate_inline($hptype);

				$extra = get_module_setting("hptoaward");
				$said[] = resurrection_dead_line("Your maximum hitpoints are `b%s`b increased by %d!",
						[$hptype, $extra]);

                if (fairy_extra_hp()>4294967295-$extra) throw new DomainException("Invalid fairy HP state.");
				$session['user']['maxhitpoints'] += $extra;
				$session['user']['hitpoints'] += $extra;
				set_module_pref("extrahps",
						fairy_extra_hp()+$extra);
				break;
			case 6:
			case 7:
				$said[] = ['html' => increment_specialty_words("`0")];
				break;
			}
			resurrection_event_ends((string)translate_inline("A Gift from the Fairy"), $said);
		}else{
			// Never under zero (maintenance task 64): with no forest fights left the account could not be saved, and the event
			// was an error.
			if ($session['user']['turns']>0) $session['user']['turns']--;
			resurrection_event_ends((string)translate_inline("Angry Red Fairy Dust"), [
				resurrection_dead_line("`%You promise to give the fairy a gem, however, when you open your purse, you discover that you have none."),
				resurrection_dead_line("The tiny fairy floats before you, tapping her foot on the air as you try to explain why it is that you lied to her.`n`n"),
				resurrection_dead_line("Having had enough of your mumblings, she sprinkles some angry red fairy dust on you."),
				resurrection_dead_line("Your vision blacks out, and when you wake again, you cannot tell where you are."),
				resurrection_dead_line("You spend enough time searching for the way back to the village that you lose time for a forest fight."),
			], true);
		}
	}else{
		if ($session['user']['gems']) {
			$said = resurrection_dead_line("`%Not wanting to part with one of your precious precious gems, you swat the tiny creature to the ground and walk away.`0");
		} else {
			$said = resurrection_dead_line("`%Not having any gems to part with, you swat the tiny creature to the ground and walk away.`0");
		}
		$session['user']['specialinc'] = "";
		resurrection_event_ends((string)translate_inline("You Walk Away"), [$said]);
	}
}

/** Validate the shipped settings and accumulated HP before any reward or recalculation. */
function fairy_validate_state(): void {
    require_once 'lib/typed_editor.php';
    $schema=\Resurrection\Http\SettingDescriptor::declare(fairy_getmoduleinfo()['settings']);
    $values=[];
    foreach ($schema as $key=>$descriptor) $values[$key]=(string)get_module_setting($key,'fairy');
    try { resurrection_settings_rules('fairy',$schema,$values); }
    catch (InvalidArgumentException $error) { throw new DomainException('Invalid fairy settings.'); }
    fairy_extra_hp();
}

function fairy_extra_hp(): int {
    $raw=get_module_pref('extrahps','fairy');
    if ($raw===null || $raw==='') return 0;
    if (!is_int($raw) && !is_string($raw)) throw new DomainException('Invalid fairy HP state.');
    $value=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>4294967295]]);
    if ($value===false) throw new DomainException('Invalid fairy HP state.');
    return $value;
}

function fairy_run(){
}
?>
