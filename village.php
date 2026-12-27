<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/http.php");
require_once("lib/events.php");
require_once("lib/experience.php");
require_once("lib/village_map.php");

tlschema('village');
//mass_module_prepare(array("village","validlocation","villagetext","village-desc"));
// See if the user is in a valid location and if not, put them back to
// a place which is valid
$valid_loc = array();
$vname = getsetting("villagename", LOCATION_FIELDS);
$iname = getsetting("innname", LOCATION_INN);
$valid_loc[$vname]="village";
$valid_loc = modulehook("validlocation", $valid_loc);
if (!isset($valid_loc[$session['user']['location']])) {
	$session['user']['location']=$vname;
}

$newestname = "";
$newestplayer = getsetting("newestplayer", "");
if ($newestplayer == $session['user']['acctid']) {
	$newtext = "`nYou're the newest member of the village.  As such, you wander around, gaping at the sights, and generally looking lost.";
	$newestname = $session['user']['name'];
} else {
	$newtext = "`n`2Wandering near the inn is `&%s`2, looking completely lost.";
	if ((int)$newestplayer != 0) {
		$sql = "SELECT name FROM " . db_prefix("accounts") . " WHERE acctid='$newestplayer'";
		$result = db_query_cached($sql, "newest");
		if (db_num_rows($result) == 1) {
			$row = db_fetch_assoc($result);
			$newestname = $row['name'];
		} else {
			$newestplayer = "";
		}
	} else {
		if ($newestplayer > "") {
			$newestname = $newestplayer;
		} else {
			$newestname = "";
		}
	}
}

$basetext = array(
	"`@The village of %s hustles and bustles.  No one really notices that you're standing there.  ".
	"You see various shops and businesses along main street.  There is a curious looking rock to one side.  ".
	"On every side the village is surrounded by deep dark forest.`n`n",$vname
	);
$origtexts = array(
	"text"=>$basetext,
	"clock"=>"The clock on the inn reads `^%s`@.`n",
	"title"=>array("%s Square", $vname),
	"talk"=>"`n`%`@Nearby some villagers talk:`n",
	"sayline"=>"says",
	"newest"=>$newtext,
	"newestplayer"=>$newestname,
	"newestid"=>$newestplayer,
	"gatenav"=>"City Gates",
	"fightnav"=>"Blades Boulevard",
	"marketnav"=>"Market Street",
	"tavernnav"=>"Tavern Street",
	"infonav"=>"Info",
	"othernav"=>"Other",
	"section"=>"village",
	"innname"=>$iname,
	"stablename"=>"Merick's Stables",
	"mercenarycamp"=>"Mercenary Camp",
	"armorshop"=>"Pegasus Armor",
	"weaponshop"=>"MightyE's Weaponry"
	);
$schemas = array(
	"text"=>"village",
	"clock"=>"village",
	"title"=>"village",
	"talk"=>"village",
	"sayline"=>"village",
	"newest"=>"village",
	"newestplayer"=>"village",
	"newestid"=>"village",
	"gatenav"=>"village",
	"fightnav"=>"village",
	"marketnav"=>"village",
	"tavernnav"=>"village",
	"infonav"=>"village",
	"othernav"=>"village",
	"section"=>"village",
	"innname"=>"village",
	"stablename"=>"village",
	"mercenarycamp"=>"village",
	"armorshop"=>"village",
	"weaponshop"=>"village"
	);
// Now store the schemas
$origtexts['schemas'] = $schemas;

// don't hook on to this text for your standard modules please, use "village"
// instead.
// This hook is specifically to allow modules that do other villages to create
// ambience.
$texts = modulehook("villagetext",$origtexts);
//and now a special hook for the village
$texts = modulehook("villagetext-{$session['user']['location']}",$texts);
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();

addcommentary();
// What a place said as the player left it (maintenance task 67: the gallery's Odile). It is taken before anything can lead
// elsewhere (an event, a new day, which also winds the request counter back, or death), so that it is never shown later.
$parting = resurrection_village_parting();
$skipvillagedesc = handle_event("village");
checkday();

if ($session['user']['slaydragon'] == 1) {
	$session['user']['slaydragon'] = 0;
}


if ($session['user']['alive']){ }else{
	redirect("shades.php");
}

if (getsetting("automaster",1) && $session['user']['seenmaster']!=1){
	//masters hunt down truant students
	$level = $session['user']['level']+1;
	$dks = $session['user']['dragonkills'];
	$expreqd = exp_for_next_level($level, $dks);
	if ($session['user']['experience']>$expreqd &&
			$session['user']['level']<15){
		redirect("train.php?op=autochallenge");
	}
}

$op = httpget('op');
$com = httpget('comscroll');
$refresh = httpget("refresh");
$commenting = httpget("commenting");
$comment = httppost('insertcommentary');
// Don't give people a chance at a special event if they are just browsing
// the commentary (or talking) or dealing with any of the hooks in the village.
if (!$op && $com=="" && !$comment && !$refresh && !$commenting) {
	// The '1' should really be sysadmin customizable.
	if (module_events("village", getsetting("villagechance", 0)) != 0) {
		if (checknavs()) {
			page_footer();
		} else {
			// Reset the special for good.
			$session['user']['specialinc'] = "";
			$session['user']['specialmisc'] = "";
			$skipvillagedesc=true;
			$op = "";
			httpset("op", "");
		}
	}
}

tlschema($schemas['gatenav']);
addnav($texts['gatenav']);
tlschema();

addnav("F?Forest","forest.php");
if (getsetting("pvp",1)){
	addnav("S?Slay Other Players","pvp.php");
}
addnav("Q?`%Quit`0 to the fields","login.php?op=logout",true);
if (getsetting("enablecompanions",true)) {
	tlschema($schemas['mercenarycamp']);
	addnav($texts['mercenarycamp'], "mercenarycamp.php");
	tlschema();
}

tlschema($schemas['fightnav']);
addnav($texts['fightnav']);
tlschema();
addnav("u?Bluspring's Warrior Training","train.php");
if (@file_exists("lodge.php")) {
	addnav("J?JCP's Hunter Lodge","lodge.php");
}

tlschema($schemas['marketnav']);
addnav($texts['marketnav']);
tlschema();
tlschema($schemas['weaponshop']);
addnav("W?".$texts['weaponshop'],"weapons.php");
tlschema();
tlschema($schemas['armorshop']);
addnav("A?".$texts['armorshop'],"armor.php");
tlschema();
addnav("B?Ye Olde Bank","bank.php");
addnav("Z?Ze Gypsy Tent","gypsy.php");
if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
	addnav("E?Eye-catching Pavilion","pavilion.php");
}

tlschema($schemas['tavernnav']);
addnav($texts['tavernnav']);
tlschema();
tlschema($schemas['innname']);
addnav("I?".$texts['innname']."`0","inn.php",true);
tlschema();
tlschema($schemas['stablename']);
addnav("M?".$texts['stablename']."`0","stables.php");
tlschema();

addnav("G?The Gardens", "gardens.php");
addnav("R?Curious Looking Rock", "rock.php");
if (getsetting("allowclans",1)) addnav("C?Clan Halls","clan.php");

tlschema($schemas['infonav']);
addnav($texts['infonav']);
tlschema();
addnav("??F.A.Q. (newbies start here)", "petition.php?op=faq",false,true);
addnav("N?Daily News","news.php");
addnav("L?List Warriors","list.php");
addnav("o?Hall o' Fame","hof.php");

tlschema($schemas['othernav']);
addnav($texts['othernav']);
tlschema();
addnav("P?Preferences","prefs.php");
if (!file_exists("lodge.php")) {
	addnav("Refer a Friend", "referral.php");
}

tlschema('nav');
addnav("Superuser");
if ($session['user']['superuser'] & SU_EDIT_COMMENTS){
	addnav(",?Moderation","moderate.php");
}
if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
  addnav("X?`bStaff home`b","superuser.php");
}
if ($session['user']['superuser'] & SU_INFINITE_DAYS){
  addnav("/?New Day","newday.php");
}
tlschema();
//let users try to cheat, we protect against this and will know if they try.
addnav("","superuser.php");
addnav("","user.php");
addnav("","taunt.php");
addnav("","creatures.php");
addnav("","configuration.php");
addnav("","badword.php");
addnav("","armoreditor.php");
addnav("","bios.php");
addnav("","badword.php");
addnav("","donators.php");
addnav("","referers.php");
addnav("","retitle.php");
addnav("","stats.php");
addnav("","viewpetition.php");
addnav("","weaponeditor.php");

// The menu is a map in the page's card (maintenance task 56, lib/village_map.php; until then a column): the links above and
// every one a module adds, made when the page is. What an event that has ended said stands over it.
output_notl("`0");
// The parting line stands over the map once. An event's words are something else, and drop it.
if (!$skipvillagedesc && $parting !== "") rawoutput($parting);
rawoutput(resurrection_village_map(array($texts['infonav'], $texts['othernav'])));

// Under it the village's own words, then the talk. Its words are in the page's color; a color a line's value has stays.
if (!$skipvillagedesc) {
	// In 1.1.2's order the text came first. The village's own page keeps it for last; a village a module gave its own words
	// keeps the order, since what comes after may speak of it (the elves' clock).
	$square = $texts['text'] === $origtexts['text'];
	$heading = translate_inline($square ? "In the Square" : "Around You");
	rawoutput("<div class='rz-square'><section class='rz-sight'><h2 class='rz-sight-head'>".resurrection_plain_text($heading)."</h2>");
	$color = "";
	tlschema($schemas['text']);
	$said = resurrection_village_words($texts['text'], array(), $color, true);
	$said['words'] = resurrection_village_untitled($said['words'], (string)($GLOBALS['resurrection_page_title'] ?? ""));
	tlschema();
	$saytext = function () use ($said) {
		global $session;
		modulehook("collapse{", array("name"=>"villagedesc-".$session['user']['location']));
		resurrection_village_line($said);
		modulehook("}collapse");
	};
	if (!$square) $saytext();
	modulehook("collapse{", array("name"=>"villageclock-".$session['user']['location']));
	tlschema($schemas['clock']);
	resurrection_village_line(resurrection_village_words($texts['clock'], array(getgametime()), $color));
	tlschema();
	modulehook("}collapse");
	resurrection_village_module(resurrection_village_heard(function () use ($texts) {
		global $session;
		modulehook("village-desc",$texts);
		//support for a special village-only hook
		modulehook("village-desc-{$session['user']['location']}",$texts);
	}));
	if ($texts['newestplayer'] > "" && $texts['newest']) {
		modulehook("collapse{", array("name"=>"villagenewest-".$session['user']['location']));
		tlschema($schemas['newest']);
		$newest = resurrection_village_words($texts['newest'], array($texts['newestplayer']), $color);
		tlschema();
		$id = $texts['newestid'];
		$link = "";
		if ($session['user']['superuser'] & SU_EDIT_USERS && $id) {
			$edit = translate_inline("Edit");
			$link = " [<a href='user.php?op=edit&userid=$id'>$edit</a>]";
			addnav("","user.php?op=edit&userid=$id");
		}
		resurrection_village_line($newest, $link);
		modulehook("}collapse");
	}
	if ($square) $saytext();
}
$heard = resurrection_village_heard(function () use ($texts) {
	global $session;
	modulehook("village",$texts);
	//special hook for all villages... saves queries...
	modulehook("village-{$session['user']['location']}",$texts);
});

// The line that leads to the talk, which has a heading of its own now: a period in place of its colon.
$args = modulehook("blockcommentarea", array("section"=>$texts['section']));
$talks = !isset($args['block']) || $args['block'] != 'yes';
// After an event there is no square, as before: only the line and what the hooks said, over the talk.
$under = !$skipvillagedesc || $talks || $heard !== "";
if ($skipvillagedesc && $under) rawoutput("<div class='rz-square rz-square-one'><section class='rz-sight'>");
if ($talks) {
	$color = "";
	tlschema($schemas['talk']);
	$said = resurrection_village_words($texts['talk'], array(), $color);
	tlschema();
	$said['words'] = preg_replace('/:((?:`.|\s)*)\z/', '.$1', $said['words']);
	resurrection_village_line($said);
}
resurrection_village_module($heard);
if ($under) rawoutput("</section>");
if ($talks) resurrection_talk_place("Villagers Talking Nearby", $texts['section'], "Speak", 25, $texts['sayline'], "", $schemas['sayline']);
if ($under) rawoutput("</div>");

module_display_events("village", "village.php");
page_footer();
?>