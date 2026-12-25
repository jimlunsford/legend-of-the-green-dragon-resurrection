<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/service_authority.php");
require_once("lib/shop_view.php");
require_once("lib/buffs.php");

tlschema("mercenarycamp");

// The op, the companion id and the companion key are checked before anything runs. 1.1.2 decoded the key twice and
// stripped slashes, so a name with % or \ could not be healed; the link now carries it encoded once.
try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'heal', 'buy'], '');
	$id = $op == 'buy' ? \Resurrection\Http\Input::integer($_GET, 'id', 0, 1) : 0;
	if ($op == 'buy' && $id < 1) throw new InvalidArgumentException('Missing companion.');
	$name = \Resurrection\Http\Input::string($_GET, 'name');
} catch (InvalidArgumentException $error) { resurrection_service_failure($error, 'the camp'); }

checkday();
if (isset($companions[$name])) {
	$displayname = $companions[$name]['name'];
} else {
	$displayname = translate_inline("your companion");
}

$basetext=array(
	"title"			=>	"Mercenary Camp",
	"desc"			=>	array(
		"`n`QYou step out of the gates of the village and stand for a moment to take a look around.",
		"A slight breeze in the air stirs the pennants mounted above your head before it touches your skin.",
		"Sounds of dogs barking draws your attention to the makeshift camp which is set slightly apart from the village.",
		"You walk towards the encampment trying to avoid muddy puddles left from the rainfall the prior night.",
		"The odor of cooking fires permeates the air.`n`n",

		"As you approach you notice two men seated on rough hewn logs in front of a tent.",
		"Propped against one of the logs are a pair of long handled battle axes and a bastard sword.",
		"One of the men turns his weatherbeaten face towards you.",
		"You try to suppress a shudder as you recoil from the sight of his face.",
		"A ragged scar marks his face from forehead to jaw, crossing an empty hole where his eye should be.",
		"He spits into the campfire before him.`n`n",

		"\"`4Are you looking for someone?`Q\", he asks in a gravelly voice that comes from deep within.`n`n",

		"At that moment a slender elfin woman with her golden hair pulled back in a warrior's braid brushes past you.",
		"Strapped across her back is a long bow and a leather quiver full of arrows fletched with turkey feathers.",
		"She gives you a smirk as she passes.".

		"You turn as the elfin archer continues on her way.",
		"That is when you notice a large mangy dog in a tug-of-war with a troll.",
		"Clenched in the dog's teeth is a very large bone with bits of flesh still clinging to it.",
		"You can't tell if the troll is growling louder than the dog as it tries to wrest the bone from its jaw.",
		"Hanging from the troll's wide belt a gnarled club hangs against filthy breeches of animal skins.",

		"The sound of the man's voice brings your attention back to the matter at hand.`n`n",
		"\"`PYes. As a matter of fact I am looking for someone.`Q\"  you reply.",
		"\"`PI have gold in my purse to pay for the best fighter willing to join me in ridding this realm of vermin.`Q\"`n`n",
	),
	// Headings on the page since maintenance task 58, so in title case (1.1.2: the menu's "Hire a mercenary").
	"buynav"		=> "Hire a Mercenary",
	"healnav"		=> "Heal a Companion",
	// The button on each row (maintenance task 58).
	"hire"			=> "Hire",
	"healtext"        => array(
		"`QA surgeon takes a careful look at the many wounds of your companion.",
		"After murmuring to himself as he makes the evaluation, he turns to you to name the price to care for the wounds.",
	),
	"healnotenough" => array(
		"`QThe surgeon shakes his head then shrugs before turning away.",
		"You are left standing with your empty purse.",
		"No healing for someone who cannot pay.",
	),
	"healpaid" => array(
		array("`QA surgeon is caring for the wounds of %s`Q and bandages them with learned skill.", $displayname),
		"You gladly hand him the money owed for healing your companion and start heading back to the village.",
    ),
    "toomanycompanions"=> array(
    	"It seems no one is willing to follow you.",
    	"You simply lead too many companions at the moment."
    ),
    "manycompanions" => "Several mercenaries offer to join you:`n`n",
    "onecompanion" => "One mercenary offers to join you:`n`n",
    "nocompanions" => "No mercenaries off to join you.",
);

$schemas = array(
	"title"=>"mercenarycamp",
	"desc"=>"mercenarycamp",
	"buynav"=>"mercenarycamp",
	"healnav"=>"mercenarycamp",
	"hire"=>"mercenarycamp",
	"healtext"=>"mercenarycamp",
	"healnotenough"=>"mercenarycamp",
	"healpaid"=>"mercenarycamp",
	"toomanycompanions"=>"mercenarycamp",
	"manycompanions"=>"mercenarycamp",
	"onecompanion"=>"mercenarycamp",
	"nocompanions"=>"mercenarycamp",
);

$basetext['schemas'] = $schemas;
$texts = modulehook("mercenarycamptext",$basetext);
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();

// Only the protected POST of a row's button hires or heals; a GET (a link, a restored page, New Day's "Continue") shows the
// camp, with the prices the server works out. The URL's cost is never read.
$posted = resurrection_service_posted();

if ($posted && $op == "heal") {
	// A form sent again gets the page its first press gave, before anything is read for this one.
	resurrection_fight_form_again();
	try {
		$name = resurrection_companion_key();
		$cost = resurrection_companion_heal_cost($companions[$name]);
		if ($cost === null) throw new DomainException('Nothing to heal.');
		resurrection_service_fields();
		$why = static function () use ($name, $texts, $schemas): void { resurrection_camp_reason('heal', $name, $texts, $schemas); };
		resurrection_shop_consume(resurrection_camp_heal_scope($name), resurrection_service_context('mercenary-heal', $name, [$cost]), $why);
		$before = $companions[$name]['hitpoints'];
		$paid = resurrection_player_mutation(fn () => resurrection_companion_heal($name, true));
	} catch (Throwable $error) {
		if ($error instanceof DomainException) resurrection_camp_reason('heal', (string)httpget('name'), $texts, $schemas);
		resurrection_service_failure($error, 'the camp');
	}
	if ($paid === null) {
		tlschema($schemas['healpaid']);
		$lines = resurrection_shop_lines($texts['healnotenough']);
		tlschema();
		resurrection_shop_answer((string)translate_inline('Not Enough Gold'), $lines, [], true);
	} else {
		$companion = $companions[$name];
		tlschema($schemas['healpaid']);
		$lines = resurrection_shop_lines($texts['healpaid']);
		tlschema();
		resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('%s Is Healed'), [$companion['name']]), $lines, [
			['hitpoints', '+'.resurrection_shop_number($companion['hitpoints'] - $before),
				resurrection_shop_format('hit points, %s of %s', [resurrection_shop_number($companion['hitpoints']), resurrection_shop_number($companion['maxhitpoints'])])]]);
	}
	resurrection_camp_page($texts, $schemas);
} elseif ($posted && $op == "buy") {
	try {
		resurrection_service_fields();
		resurrection_fight_form_again();
		// The form is bound to the price it showed; a companion repriced or withdrawn since is refused.
		$row = resurrection_mercenary_offered($id);
		if ($row === null) throw new DomainException('Companion not offered.');
		$row = resurrection_mercenary_scaled($row);
		$why = static function () use ($id, $texts, $schemas): void { resurrection_camp_reason('buy', $id, $texts, $schemas); };
		resurrection_shop_consume("mercenary-hire-$id", resurrection_mercenary_context($id, $row), $why);
		$price = [(int)$row['companioncostgold'], (int)$row['companioncostgems']];
		$hire = resurrection_player_mutation(fn () => resurrection_mercenary_hire($id, $price));
	} catch (Throwable $error) {
		if ($error instanceof DomainException) resurrection_camp_reason('buy', $id, $texts, $schemas);
		resurrection_service_failure($error, 'the camp');
	}
	$row = $hire['row'];
	if ($hire['outcome'] == 'hired') {
		$lines = [resurrection_shop_words("`QYou hand over `^%s gold`Q and `%%s %s`Q.`n`n", [number_format((int)$row['companioncostgold']),
			number_format((int)$row['companioncostgems']), translate_inline($row['companioncostgems'] == 1?"gem":"gems")])];
		if (isset($row['jointext']) && $row['jointext'] > "") {
			$lines[] = resurrection_shop_words($row['jointext']);
		}
		resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('%s Joins You'), [$row['name']]), $lines, [
			['attack', resurrection_shop_number($row['attack']), translate_inline('attack')],
			['defense', resurrection_shop_number($row['defense']), translate_inline('defense')],
			['hitpoints', resurrection_shop_number($row['maxhitpoints']), translate_inline('hit points')]]);
	} else {
		// applying the companion failed. Most likely they already have more than enough companions...
		tlschema($schemas['toomanycompanions']);
		$lines = resurrection_shop_lines($texts['toomanycompanions']);
		tlschema();
		resurrection_shop_answer((string)translate_inline('No One Will Follow You'), $lines, [], true);
	}
	resurrection_camp_page($texts, $schemas);
} else {
	// The camp (maintenance task 58): the page that asked before a hire or a healing is gone, and their addresses show this.
	$story = '';
	if (httpget('skip') != 1) {
		tlschema($schemas['desc']);
		$lines = resurrection_shop_lines($texts['desc']);
		tlschema();
		$story = resurrection_shop_story($lines);
	}
	resurrection_camp_page($texts, $schemas, $story);
}
addnav("Navigation");
villagenav();
page_footer();
?>
