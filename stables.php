<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/Security/ScalarState.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/http.php");
require_once("lib/buffs.php");
require_once("lib/sanitize.php");
require_once("lib/villagenav.php");

tlschema('stables');

$basetext=array(
	"title"=>"Merick's Stables",
	"desc"=>array(
		"`7Behind the inn, and a little to the left of Ye Olde Bank, is as fine a stable as one might expect to find in any village. ",
		"In it, Merick, a burly looking dwarf tends to various beasts.`n`n",
		array("You approach, and he whirls around, pointing a pitchfork in your general direction, \"`&Ach, sorry m'%s, I dinnae hear ya' comin' up on me, an' I thoht fer sure ye were %s`&; he what been tryin' to improve on his dwarf tossin' skills. ",translate_inline($session['user']['sex']?'lass':'lad'),getsetting('barkeep','`tCedrik')),
		"Naahw, wha' can oye do fer ya?`7\" he asks.",
	),
	"nosuchbeast"=>"`7\"`&Ach, thar dinnae be any such beestie here!`7\" shouts the dwarf!",
	"finebeast"=>array(
		"`7\"`&Aye, tha' be a foyne beastie indeed!`7\" comments the dwarf.`n`n",
		"`7\"`&Ye cert'nly have an oye fer quality!`7\" exclaims the dwarf.`n`n",
		"`7\"`&Och, this beastie will serve ye well indeed,`7\" says the dwarf.`n`n",
		"`7\"`&That beastie be one o' me finest!`7\" says the dwarf with pride.`n`n",
		"`7\"`&Ye couldnae hae made a foyner choice o' beasts!`7\" says the dwarf with pride.`n`n"
	),
	"toolittle"=>"`7Merick looks at you sorta sideways.  \"`&'Ere, whadday ya think yeer doin'?  Cannae ye see that %s`& costs `^%s`& gold an' `%%s`& gems?`7\"",
	"replacemount"=>"`7You hand over the reins to %s`7 and the purchase price of your new critter, and Merick leads out a fine new `&%s`7 for you!`n`n",
	"newmount"=>"`7You hand over the purchase price of your new critter, and Merick leads out a fine `&%s`7 for you!`n`n",
	"nofeed"=>"`7\"`&Ach, m'%s, what dae ye think this is, a hostelry?  I cannae feed yer critter here!`7\"`nMerick thumps you on the back good naturedly, and sends you on your way.",
	"nothungry"=>"%s`7 isn't hungry.  Merick hands your gold back.",
	"halfhungry"=>"%s`7 pinches a bit of the given food and leaves the rest alone. %s`7 is fully restored. Because there is still more than half of the food left, Merick gives you 50%% discount.`nYou only pay %s gold.",
	"hungry"=>"%s`7 eats all the food greedily.`n%s`7 is fully restored and you give your %s gold to Merick.",
	"mountfull"=>"`n`7\"`&Aye, there ye go %s, yer %s`& be full o' foyne grub. I willnae be able t' feed 'em again 'til the morrow though.  Well, enjoy ye day!`7\"`nMerick whistles a jaunty tune and heads back to work.",
	"nofeedgold"=>"`7You don't have enough gold with you to pay for the food. Merick refuses to feed your creature and advises you to look for somewhere else to let %s`7 graze for free, such as in the `@Forest`7.",
	"confirmsale"=>"`n`n`7Merick whistles.  \"`&Yer mount shure is a foyne one, %s. Are ye sure ye wish t' part wae it?`7\"`n`nHe waits for your answer.`0",
	"mountsold"=>"`7As sad as it is to do so, you give up your precious %s`7, and a lone tear escapes your eye.`n`nHowever, the moment you spot the %s, you find that you're feeling quite a bit better.",
	"offer"=>"`n`n`&Merick offers you `^%s`& gold and `%%s`& gems for %s`7.",
	"lass"=>"lass",
	"lad"=>"lad",
);
$schemas = array(
	'title'=>'stables',
	'desc'=>'stables',
	'nosuchbeast'=>'stables',
	'finebeast'=>'stables',
	'toolittle'=>'stables',
	'replacemount'=>'stables',
	'newmount'=>'stables',
	'nofeed'=>'stables',
	'nothungry'=>'stables',
	'halfhungry'=>'stables',
	'hungry'=>'stables',
	'mountfull'=>'stables',
	'nofeedgold'=>'stables',
	'confirmsale'=>'stables',
	'mountsold'=>'stables',
	'offer'=>'stables',
);
$basetext['schemas']=$schemas;
$texts = modulehook("stabletext", $basetext);
$schemas = $texts['schemas'];

tlschema($schemas['title']);
page_header($texts['title']);
tlschema();

require_once("lib/mountname.php");
require_once("lib/stables_authority.php");
$op = httpget('op');
// Only the protected POST of a confirming step acts. GET (a link, a restored page, New Day's "Continue") asks.
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if (!$posted && $op=='confirmbuy') $op = 'buymount';
if (!$posted && $op=='confirmsell') $op = 'sellmount';
$id = 0;

global $playermount;

// A sale and a trade ask first, on a page of their own, whose way out is the stables (maintenance task 58).
$asks = false;
if ($session['user']['hashorse'] > 0 && $op == 'sellmount') $asks = true;
elseif ($session['user']['hashorse'] > 0 && $op == 'buymount') {
	try { $asked = resurrection_stables_mount(resurrection_stables_id()); }
	catch (InvalidArgumentException) { $asked = null; }
	if ($asked !== null && resurrection_stables_offered($asked)) {
		list($repaygold, $repaygems) = resurrection_stables_repay($playermount);
		$asks = $session['user']['gold']+$repaygold >= $asked['mountcostgold'] && $session['user']['gems']+$repaygems >= $asked['mountcostgems'];
	}
}

addnav("Other");
if ($asks) resurrection_way_out('stables.php', 'The Stables');
else villagenav();
modulehook("stables-nav");

list($name, $lcname) = getmountname();

if (in_array($op, array('examine','buymount','confirmbuy'), true)) {
	try {
		$id = resurrection_stables_id();
	} catch (InvalidArgumentException $error) { resurrection_stables_failure($error); }
}

// What stands over what is for sale, and whether the story is told under it: a press is answered without it.
$said = '';
$tell = false;
$listing = true;

if ($op==""){
	checkday();
	$tell = true;
}elseif($op=="examine"){
	// The Examine page is gone (maintenance task 58): the stables, with Merick's word for an animal they do not offer.
	$mount = resurrection_stables_mount($id);
	if ($mount === null || !resurrection_stables_offered($mount)) $said = resurrection_stables_nosuch($texts, $schemas);
	$tell = true;
}elseif($op=='buymount'){
	$mount = resurrection_stables_mount($id);
	list($repaygold, $repaygems) = resurrection_stables_repay($playermount);
	if ($mount === null || !resurrection_stables_offered($mount)){
		$said = resurrection_stables_nosuch($texts, $schemas);
		$tell = true;
	}elseif ($session['user']['gold']+$repaygold < $mount['mountcostgold'] || $session['user']['gems']+$repaygems < $mount['mountcostgems']){
		// Merick's sideways look: nothing is asked and nothing taken.
		resurrection_shop_answer(resurrection_stables_short_headline($mount), [resurrection_stables_toolittle($texts, $schemas, $mount)], [], true);
	}elseif ($asks) {
		resurrection_stables_ask($texts, $schemas, $mount);
		$listing = false;
	} else {
		$tell = true;
	}
}elseif($op == 'confirmbuy') {
	try {
		resurrection_stables_fields();
	} catch (InvalidArgumentException $error) { resurrection_stables_failure($error); }
	// A form sent again gets the page its first press gave; then the request's own token, before anything is read for the form's.
	resurrection_require_post();
	resurrection_fight_form_again();
	$scope = 'stables-confirmbuy-' . $id;
	$mount = resurrection_stables_mount($id);
	$price = $mount === null ? resurrection_shop_price_shown($scope) : resurrection_stables_price('confirmbuy', $mount);
	$why = static function () use ($id, $texts, $schemas): void { resurrection_stables_reason('confirmbuy', $id, $texts, $schemas); };
	resurrection_shop_consume($scope, resurrection_stables_context('confirmbuy', $id, $price), $why);
	$oldlcname = $lcname;
	$oldfights = $playermount ? (int)$playermount['mountforestfights'] : 0;
	$bought = null;
	try {
		// The offer, funds (counting the 2/3 trade-in), mount, purse, buff and hooks change together, under lock.
		$heard = resurrection_village_heard(function () use ($id, $price, &$bought) {
			$bought = resurrection_player_mutation(function () use ($id, $price) {
				global $session, $playermount;
				$mount = resurrection_stables_mount($id, true);
				if ($mount === null || !resurrection_stables_offered($mount)) return array('outcome'=>'missing');
				$repaygold = $playermount ? round($playermount['mountcostgold']*2/3,0) : 0;
				$repaygems = $playermount ? round($playermount['mountcostgems']*2/3,0) : 0;
				if (($session['user']['gold']+$repaygold) < $mount['mountcostgold'] ||
					($session['user']['gems']+$repaygems) < $mount['mountcostgems']){
					return array('outcome'=>'short', 'mount'=>$mount);
				}
				// The price the button said is the price paid.
				if (resurrection_stables_price('confirmbuy', $mount) !== $price) throw new DomainException('Mount repriced.');
				$buff = resurrection_stables_buff($mount);
				$replaced = $session['user']['hashorse']>0;
				$debugmount1=isset($playermount['mountname'])?$playermount['mountname']:false;
				if ($debugmount1) $debugmount1="a ".$debugmount1;
				$session['user']['hashorse']=$mount['mountid'];
				$debugmount2=$mount['mountname'];
				$goldcost = $repaygold-$mount['mountcostgold'];
				$session['user']['gold']+=$goldcost;
				$gemcost = $repaygems-$mount['mountcostgems'];
				$session['user']['gems']+=$gemcost;
				debuglog(($goldcost <= 0?"spent ":"gained ") . abs($goldcost) . " gold and " . ($gemcost <= 0?"spent ":"gained ") . abs($gemcost) . " gems trading $debugmount1 for a new mount, a $debugmount2");
				apply_buff('mount',$buff);
				// Recalculate so the selling stuff works right
				$playermount = getmount($mount['mountid']);
				// Recalculate the special name as well.
				modulehook("stable-mount", array());
				modulehook("boughtmount");
				return array('outcome'=>'bought', 'replaced'=>$replaced, 'mount'=>$mount);
			});
		});
	} catch (DomainException $error) {
		$why();
		resurrection_stables_failure($error);
	} catch (Throwable $error) { resurrection_stables_failure($error); }
	if ($bought['outcome']=='missing'){
		resurrection_shop_answer((string)translate_inline('Nothing Bought'), [resurrection_stables_nosuch($texts, $schemas)], [], true, $heard);
	}elseif ($bought['outcome']=='short'){
		// The price was raised as the purchase ran: Merick's sideways look, and nothing changes.
		$why();
		resurrection_stables_failure(new DomainException('Mount repriced.'));
	}else{
		$mount = $bought['mount'];
		$lines = [];
		if ($bought['replaced']){
			tlschema($schemas['replacemount']);
			$lines[] = resurrection_shop_words($texts['replacemount'], [$oldlcname, $mount['mountname']]);
			tlschema();
		}else{
			tlschema($schemas['newmount']);
			$lines[] = resurrection_shop_words($texts['newmount'], [$mount['mountname']]);
			tlschema();
		}
		// Idea taken from Robert of dragonprime.cawsquad.net: one of the five remarks, which the Examine page said.
		if (is_array($texts['finebeast']) && $texts['finebeast'] !== []) {
			$t = e_rand(0,count($texts['finebeast'])-1);
			tlschema($schemas['finebeast']);
			$lines[] = resurrection_shop_words($texts['finebeast'][$t]);
			tlschema();
		}
		$fights = (int)$mount['mountforestfights'];
		$change = $fights - ($bought['replaced'] ? $oldfights : 0);
		$gains = [];
		if ($fights !== 0 || $change !== 0) {
			if (!$bought['replaced']) $words = translate_inline('forest fights a day');
			elseif ($change > 0) $words = resurrection_shop_format('forest fights a day, %s more', [number_format($change)]);
			elseif ($change < 0) $words = resurrection_shop_format('forest fights a day, %s less', [number_format(-$change)]);
			else $words = translate_inline('forest fights a day, no change');
			$gains[] = ['turns', number_format($fights), $words];
		}
		$rounds = resurrection_stables_rounds($mount);
		if ($rounds !== null && $rounds > 0) $gains[] = ['mount', number_format($rounds), translate_inline('rounds beside you')];
		resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('Your New %s'), [$mount['mountname']]), $lines, $gains, false, $heard);
	}
}elseif($op=='feed'){
	if (getsetting("allowfeed", 0) == 0) {
		tlschema($schemas['nofeed']);
		$words = resurrection_shop_words($texts['nofeed'], [($session['user']['sex']?$texts["lass"]:$texts["lad"])]);
		tlschema();
		resurrection_shop_answer((string)translate_inline('No Feed Here'), [$words], [], true);
	} elseif (!$posted) {
		// The card has the button (maintenance task 58); 1.1.2 fed on this GET.
		$tell = true;
	} else {
		try {
			resurrection_stables_fields();
		} catch (InvalidArgumentException $error) { resurrection_stables_failure($error); }
		resurrection_require_post();
		resurrection_fight_form_again();
		$price = $playermount ? resurrection_stables_price('feed') : resurrection_shop_price_shown('stables-feed');
		$why = static function () use ($texts, $schemas): void { resurrection_stables_reason('feed', 0, $texts, $schemas); };
		resurrection_shop_consume('stables-feed', resurrection_stables_context('feed', 0, $price), $why);
		try {
			$fed = resurrection_player_mutation(function () use ($price) {
				global $session, $playermount;
				if (getsetting("allowfeed", 0) == 0) return array('outcome'=>'nofeed');
				// The player must own a mount; 1.1.2 limited feeding to once a day only by hiding the link.
				if ($session['user']['hashorse']<1 || !$playermount) throw new DomainException('No mount.');
				if ($session['user']['fedmount']!=0) throw new DomainException('Already fed today.');
				$grubprice = round($session['user']['level']*$playermount['mountfeedcost'], 0);
				if ($session['user']['gold']<$grubprice) return array('outcome'=>'nofeedgold');
				if (resurrection_stables_price('feed') !== $price) throw new DomainException('Feed repriced.');
				$buff = resurrection_stables_buff($playermount);
				if (!isset($buff['schema']) || $buff['schema'] == "") $buff['schema'] = "mounts";
				if (isset($session['bufflist']['mount']) && $session['bufflist']['mount']['rounds'] == $buff['rounds']) {
					return array('outcome'=>'nothungry');
				}
				$outcome = 'hungry';
				if (isset($session['bufflist']['mount']) && $session['bufflist']['mount']['rounds'] > $buff['rounds']*.5) {
					$grubprice=round($grubprice/2,0);
					$outcome = 'halfhungry';
				}
				$session['user']['gold']-=$grubprice;
				debuglog("spent $grubprice feeding their mount");
				apply_buff('mount',$buff);
				$session['user']['fedmount'] = 1;
				return array('outcome'=>$outcome, 'price'=>$grubprice);
			});
		} catch (DomainException $error) {
			$why();
			resurrection_stables_failure($error);
		} catch (Throwable $error) { resurrection_stables_failure($error); }
		if ($fed['outcome']=='nofeed') {
			tlschema($schemas['nofeed']);
			$words = resurrection_shop_words($texts['nofeed'], [($session['user']['sex']?$texts["lass"]:$texts["lad"])]);
			tlschema();
			resurrection_shop_answer((string)translate_inline('No Feed Here'), [$words], [], true);
		} elseif ($fed['outcome']=='nofeedgold') {
			tlschema($schemas['nofeedgold']);
			$words = resurrection_shop_words($texts['nofeedgold'], [$lcname]);
			tlschema();
			resurrection_shop_answer((string)translate_inline('Not Enough Gold'), [$words], [], true);
		} elseif ($fed['outcome']=='nothungry') {
			tlschema($schemas['nothungry']);
			$words = resurrection_shop_words($texts['nothungry'], [$name]);
			tlschema();
			resurrection_shop_answer((string)translate_inline('Not Hungry'), [$words]);
		} else {
			tlschema($schemas[$fed['outcome']]);
			$lines = [resurrection_shop_words($texts[$fed['outcome']], [$name, $name, number_format((float)$fed['price'])])];
			tlschema();
			tlschema($schemas['mountfull']);
			// No bundled module sets 'basename'; PHP 8 made the missing key fatal after the feeding was logged.
			$lines[] = resurrection_shop_words($texts['mountfull'], [
				($session['user']['sex']?$texts["lass"]:$texts["lad"]),
				(($playermount['basename'] ?? '')?
				 $playermount['basename']:$playermount['mountname'])]);
			tlschema();
			$rounds = resurrection_stables_rounds($playermount);
			$gains = $rounds !== null && $rounds > 0 ? [['mount', number_format($rounds), translate_inline('rounds beside you')]] : [];
			resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('%s Is Fed'), [$name]), $lines, $gains);
		}
	}
}elseif($op=='sellmount'){
	if ($asks) {
		resurrection_stables_ask($texts, $schemas, null);
		$listing = false;
	} else {
		$tell = true;
	}
}elseif($op=='confirmsell'){
	try {
		resurrection_stables_fields();
	} catch (InvalidArgumentException $error) { resurrection_stables_failure($error); }
	resurrection_require_post();
	resurrection_fight_form_again();
	$price = $playermount ? resurrection_stables_price('confirmsell') : resurrection_shop_price_shown('stables-confirmsell');
	resurrection_shop_consume('stables-confirmsell', resurrection_stables_context('confirmsell', 0, $price), static function (): void {});
	$sold = null;
	try {
		$heard = resurrection_village_heard(function () use ($price, &$sold) {
			$sold = resurrection_player_mutation(function () use ($price) {
				global $session, $playermount;
				// 1.1.2 "sold" without a mount; the player must own one.
				if ($session['user']['hashorse']<1 || !$playermount) throw new DomainException('No mount.');
				if (resurrection_stables_price('confirmsell') !== $price) throw new DomainException('Mount repriced.');
				$repaygold = round($playermount['mountcostgold']*2/3,0);
				$repaygems = round($playermount['mountcostgems']*2/3,0);
				$session['user']['gold']+=$repaygold;
				$session['user']['gems']+=$repaygems;
				$debugmount=$playermount['mountname'];
				debuglog("gained $repaygold gold and $repaygems gems selling their mount, a $debugmount");
				strip_buff('mount');
				$session['user']['hashorse']=0;
				modulehook("soldmount");
				return array($repaygold, $repaygems);
			});
		});
	} catch (Throwable $error) { resurrection_stables_failure($error); }
	list($repaygold, $repaygems) = $sold;

	$amtstr = "";
	if ($repaygold > 0) {
		$amtstr .= "%s gold";
	}
	if ($repaygems > 0) {
		if ($repaygold) $amtstr .= " and ";
		$amtstr .= "%s gems";
	}
	if ($repaygold > 0 && $repaygems > 0) {
		$amtstr = sprintf_translate($amtstr, number_format($repaygold), number_format($repaygems));
	} elseif ($repaygold > 0) {
		$amtstr = sprintf_translate($amtstr, number_format($repaygold));
	} else {
		$amtstr = sprintf_translate($amtstr, number_format($repaygems));
	}

	tlschema($schemas['mountsold']);
	// No bundled module sets 'newname'; PHP 8 made the missing key fatal after the sale was logged.
	$words = resurrection_shop_words($texts['mountsold'], [
			(($playermount['newname'] ?? '')?
			   $playermount['newname']:$playermount['mountname']),
			$amtstr]);
	tlschema();
	// The animal is sold: the prices under the answer ask $playermount, so it goes now that the words above have its name.
	$playermount = [];
	$gains = [];
	if ($repaygold > 0) $gains[] = ['gold', '+'.number_format($repaygold), translate_inline('gold')];
	if ($repaygems > 0) $gains[] = ['gems', '+'.number_format($repaygems), translate_inline('gems')];
	resurrection_shop_answer((string)\Resurrection\Compatibility\LegacySprintf::format((string)translate_inline('You Sold %s'), [$name]), [$words], $gains, false, $heard);
}

if ($listing) {
	if ($said !== '') rawoutput(resurrection_shop_note(resurrection_appoencode_closed(resurrection_shop_trim(resurrection_village_plain($said))), 'rz-shop-said'));
	$story = '';
	if ($tell) {
		tlschema($schemas['desc']);
		$lines = resurrection_shop_lines($texts['desc']);
		tlschema();
		$story = resurrection_shop_story($lines, static fn () => modulehook("stables-desc"));
	}
	resurrection_stables_listing($texts, $schemas, $story);
}

page_footer();
?>
