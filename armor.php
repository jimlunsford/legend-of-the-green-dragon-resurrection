<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/equipment_authority.php");

tlschema("armor");

checkday();
$tradeinvalue = round(($session['user']['armorvalue']*.75),0);
$basetext=array(
	"title"			=>	"Pegasus Armor",
	"desc"			=>	array(
		"`5The fair and beautiful `#Pegasus`5 greets you with a warm smile as you stroll over to her brightly colored gypsy wagon, which is placed, not out of coincidence, right next to `!MightyE`5's weapon shop.",
		"Her outfit is as brightly colored and outrageous as her wagon, and it is almost (but not quite) enough to make you look away from her huge gray eyes and flashes of skin between her not-quite-sufficient gypsy clothes.`n`n",
	),
	"tradein"		=>	array(
		"`5You look over the various pieces of apparel, and wonder if `#Pegasus`5 would be so good as to try some of them on for you, when you realize that she is busy staring dreamily at `!MightyE`5 through the window of his shop as he, bare-chested, demonstrates the use of one of his fine wares to a customer.",
		array("Noticing for a moment that you are browsing her wares, she glances at your `&%s`5 and says that she'll give you `^%s`5 for them.`0`n`n",$session['user']['armor'], $tradeinvalue),
	),
	"nosuchweapon"	=>	"`#Pegasus`5 looks at you, confused for a second, then realizes that you've apparently taken one too many bonks on the head, and nods and smiles.",
	"tryagain"		=>	"Try again?",
	"notenoughgold"	=>	"`5Waiting until `#Pegasus`5 looks away, you reach carefully for the `%%s`5, which you silently remove from the stack of clothes on which it sits. Secure in your theft, you begin to turn around only to realize that your turning action is hindered by a fist closed tightly around your throat.  Glancing down, you trace the fist to the arm on which it is attached, which in turn is attached to a very muscular `!MightyE`5. You try to explain what happened here, but your throat doesn't seem to be able to open up to let your voice through, let alone essential oxygen.`n`nAs darkness creeps in on the edge of your vision, you glance pleadingly, but futilely at `%Pegasus`5 who is staring dreamily at `!MightyE`5, her hands clutched next to her face, which is painted with a large admiring smile.`n`n`n`nYou wake up some time later, having been tossed unconscious into the street.",
	"payarmor"		=>	"`#Pegasus`5 takes your gold, and much to your surprise she also takes your `%%s`5 and promptly puts a price on it, setting it neatly on another stack of clothes.`n`nIn return, she hands you a beautiful  new `%%s`5.`n`nYou begin to protest, \"`@Won't I look silly wearing nothing but my `&%s`@?`5\" you ask. You ponder it a moment, and then realize that everyone else in the town is doing the same thing. \"`@Oh well, when in Rome...`5\"",
);

$schemas = array(
	"title"=>"armor",
	"desc"=>"armor",
	"tradein"=>"armor",
	"nosuchweapon"=>"armor",
	"tryagain"=>"armor",
	"notenoughgold"=>"armor",
	"payarmor"=>"armor",
);

$basetext['schemas'] = $schemas;
$texts = modulehook("armortext",$basetext);
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();
$op = httpget('op');
$shop = resurrection_equipment_shop("armor");
// Only the protected POST buys; a GET of the old buy link (a restored page, the New Day "Continue") shows the shop.
if ($op=="buy" && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $op = "";
if ($op==""){
	// What you have and what is for sale, then the story, whole (maintenance task 58).
	tlschema($schemas['desc']);
	$story = resurrection_shop_lines($texts['desc']);
	tlschema();

	// The offered tier: the highest level at or below the dragon kills, as 1.1.2 listed it; bound.
	$tier = resurrection_equipment_tier($shop, (int)$session['user']['dragonkills']);

	tlschema($schemas['tradein']);
	$story = array_merge($story, resurrection_shop_lines($texts['tradein']));
	tlschema();
	$story = resurrection_shop_story($story);

	resurrection_equipment_listing($shop, $tier, resurrection_equipment_rows($shop, $tier), $story);
	villagenav();
}elseif ($op=="buy"){
	// POST + CSRF + the one-use intent issued with this item's button; the purchase runs on the locked account.
	resurrection_equipment_press($shop, $texts, $schemas, 'payarmor');
	villagenav();
}

page_footer();
?>