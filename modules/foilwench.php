<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// mail ready
// addnews ready
// translator ready
function foilwench_getmoduleinfo(){
	$info = array(
		"name"=>"Foilwench",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Forest Specials",
		"download"=>"core_module",
	);
	return $info;
}

function foilwench_install(){
	module_addeventhook("forest", "return 100;");
	return true;
}

function foilwench_uninstall(){
	return true;
}

function foilwench_dohook($hookname,$args){
	return $args;
}

/**
 * A line of hers: the color of the player's specialty, which 1.1.2 put wherever a %s for it stands, is gone with the story's
 * other colors; her name keeps its own wherever the line has it, and so does a value.
 *
 * @param list<mixed> $values the line's values, '' for each place of the color
 */
function foilwench_line(string $said, array $values): string {
	$name = "`@Foil`&wench";
	$said = (string)translate($said);
	// Her name is held out of the line while its colors go: no text has this byte.
	tlschema("notranslate");
	$said = resurrection_dead_line(str_replace($name, "\x01", $said), $values);
	tlschema();
	return str_replace("\x01", $name . "`0", $said);
}

function foilwench_runevent($type)
{
	require_once("lib/increment_specialty.php");
	require_once("lib/event_view.php");
	global $session;
	$session['user']['specialinc'] = "module:foilwench";

	$colors = array(""=>"`7");
	$colors = modulehook("specialtycolor", $colors);
	if ($session['user']['specialty'] == "") {
		$session['user']['specialinc']="";
		resurrection_event_ends("", [resurrection_dead_line("You have no direction in the world, you should rest and make some important decisions about your life.")]);
		return;
	}
	$skills = modulehook("specialtynames");

	$op = httpget('op');
	if ($op=="give"){
		if ($session['user']['gems']>0){
			$said = [
				foilwench_line("%sYou give `@Foil`&wench%s a gem, and she hands you a slip of parchment with instructions on how to advance in your specialty.`n`n", ['', '']),
				foilwench_line("You study it intensely, shred it up, and eat it lest infidels get ahold of the information.`n`n", []),
				foilwench_line("`@Foil`&wench%s sighs... \"`&You didn't have to eat it...  Oh well, now be gone from here!%s\"`3", ['', '']),
				['html' => increment_specialty_words("`0")],
			];
			$session['user']['gems']--;
			debuglog("gave 1 gem to Foilwench");
			resurrection_event_ends((string)translate_inline("A Slip of Parchment"), $said);
		}else{
			resurrection_event_ends((string)translate_inline("She Throws You Out"), [
				foilwench_line("%sYou hand over your imaginary gem.", ['']),
				foilwench_line("`@Foil`&wench%s stares blankly back at you.", ['']),
				foilwench_line("\"`&Come back when you have a `breal`b gem you simpleton.%s\"`n`n", ['']),
				foilwench_line("\"`#Simpleton?%s\" you ask.`n`n", ['']),
				foilwench_line("With that, `@Foil`&wench%s throws you out.`0", ['']),
			]);
		}
		$session['user']['specialinc']="";
	}elseif($op=="dont"){
		resurrection_event_ends((string)translate_inline("You Stomp Away"), [
			foilwench_line("%sYou inform `@Foil`&wench%s that if she would like to get rich, she will have to do so on her efforts, and stomp away.", ['', '']),
		]);
		$session['user']['specialinc']="";
	}elseif($session['user']['specialty']!=""){
		$gems = (int)$session['user']['gems'];
		resurrection_event_asks([
			foilwench_line("%sYou are seeking prey in the forest when you stumble across a strange hut.", ['']),
			foilwench_line("Ducking inside, you are met by the grizzled face of a battle-hardened old woman.", []),
			foilwench_line("\"`&Greetings %s`&, I am `@Foil`&wench, master of all.%s\"`n`n", [$session['user']['name'], '']),
			foilwench_line("\"`#Master of all?%s\" you inquire.`n`n", ['']),
			foilwench_line("\"`&Yes, master of all.  All the skills are mine to control, and to teach.%s\"`n`n", ['']),
			foilwench_line("\"`#Yours to teach?%s\" you query.`n`n", ['']),
			foilwench_line("The old woman sighs, \"`&Yes, mine to teach.  I will teach you how to advance in %s on two conditions.%s\"`n`n", [$skills[$session['user']['specialty']] ?? '', '']),
			foilwench_line("\"`#Two conditions?%s\" you repeat inquisitively.`n`n", ['']),
			foilwench_line("\"`&Yes.  First, you must give me a gem, and second you must stop repeating what I say in the form of a question!%s\"`n`n", ['']),
			foilwench_line("\"`#A gem!%s\" you state definitively.`n`n", ['']),
			foilwench_line("\"`&Well... I guess that wasn't a question.  So how about that gem?%s\"", ['']),
		], [
			['give', "Give Her a Gem", $gems > 0 ? resurrection_shop_format("You have %s", [number_format($gems)]) : (string)translate_inline("You have none"), 'G'],
			['dont', "Don't Give Her a Gem", "", 'D'],
		]);
	}
}

function foilwench_run(){
}
?>
