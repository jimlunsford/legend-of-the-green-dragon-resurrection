<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
require_once("common.php");
require_once("lib/commentary.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/service_authority.php");
require_once("lib/shop_view.php");

tlschema("gypsy");

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'pay', 'talk'], '');
} catch (InvalidArgumentException $error) { resurrection_service_failure($error, 'the gypsy'); }

$cost = resurrection_gypsy_cost();
// The seance is open to the player who paid for it in this session (until they snap out of it) and to comment
// moderators; 1.1.2 relied on allowed navigation alone.
$seance = (int)($session['resurrection_seance'] ?? 0) === (int)$session['user']['acctid'] ||
	($session['user']['superuser'] & SU_EDIT_COMMENTS);
if ($op=="talk" && !$seance) resurrection_service_refuse(403, 'The seance has not been paid for.', 'the gypsy');

addcommentary();

/**
 * The tent (maintenance task 66, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The gypsy"): one gold button that
 * pays in one press, then her story, whole, and what the gypsy hook prints. With too little gold the price and what is
 * missing stand in the button's place, and 1.1.2's line about it stands after the price she names.
 */
function resurrection_gypsy_tent(int $cost): void {
	global $session;
	page_header("Ze Gypsy Tent");
	$gold = (int)$session['user']['gold'];
	$short = $gold < $cost;
	$story = array(
		resurrection_shop_words("`5You duck into a gypsy tent like many you have seen throughout the realm."),
		resurrection_shop_words("All of them promise to let you talk with the deceased, and most of them surprisingly seem to work."),
		resurrection_shop_words("There are also rumors that the gypsy have the power to speak over distances other than just those of the afterlife."),
		"`n`n",
		resurrection_shop_words("In typical gypsy style, the old woman sitting behind a somewhat smudgy crystal ball informs you that the dead only speak with the paying."),
		resurrection_shop_words("\"`!For you, %s, the price is a trifling `^%s`! gold.`5\", she rasps.", array(translate_inline($session['user']['sex']?"my pretty":"my handsome"), $cost)),
	);
	$price = resurrection_shop_amounts($cost);
	if ($short) {
		$story[] = "`n`n";
		$story[] = resurrection_shop_words("`5You offer the old gypsy woman your `^%s`5 gold for your gen-u-wine say-ance, however she informs you that the dead may be dead, but they ain't cheap.", array($session['user']['gold']));
		rawoutput('<div class="rz-stead">' . resurrection_shop_short(resurrection_plain_text($price), resurrection_shop_missing($cost - $gold, 0, false)) . '</div>');
	} else {
		resurrection_gypsy_button("gypsy.php?op=pay", $price);
	}
	addnav("Seance");
	if ($session['user']['superuser'] & SU_EDIT_COMMENTS)
		addnav("Superuser Entry","gypsy.php?op=talk");
	addnav("Other");
	villagenav();
	rawoutput(resurrection_shop_story($story, static fn () => modulehook("gypsy"), 'rz-shop-story rz-story-after'));
}

/**
 * "Talk to the Dead" over its price: the POST the payment was, with its one-use token bound to the price and the player
 * as the page saves them, sent once. It is made last, so that the first press works whatever else the page changed.
 */
function resurrection_gypsy_button(string $url, string $price): void {
	$verb = translate_inline("Talk to the Dead");
	rawoutput(resurrection_made_last(static function () use ($url): void {
		if (is_blocked($url)) return;
		addnav('', $url);
		resurrection_hold_key('P');
	}, static function () use ($url, $verb, $price): string {
		global $session;
		if (is_blocked($url) || empty($session['allowednavs'][$url])) return '';
		try {
			$bound = resurrection_shop_as_saved(static fn (): string => resurrection_service_context('gypsy-pay', (string)resurrection_gypsy_cost()));
		} catch (Throwable $error) {
			// The rest of the page stands without it.
			\Resurrection\Http\FailureLog::record($error);
			return '';
		}
		return resurrection_template_part('next', array('ways'=>resurrection_next_form($url, resurrection_action_fields('gypsy-pay', $bound),
			resurrection_next_words($verb, $price), 'P', true)));
	}));
}

if ($op=="pay" && resurrection_service_posted()){
	try {
		resurrection_service_fields();
		// A press whose purse has grown short since its page was drawn gets the tent as it is now, and takes nothing.
		resurrection_shop_consume('gypsy-pay', resurrection_service_context('gypsy-pay', (string)$cost), static function () use ($cost): void {
			global $session;
			if ((int)$session['user']['gold'] >= $cost) return;
			http_response_code(409);
			header('Cache-Control: no-store');
			resurrection_gypsy_tent($cost);
			page_footer();
		});
		$paid = resurrection_player_mutation(fn () => resurrection_gypsy_pay());
	} catch (Throwable $error) { resurrection_service_failure($error, 'the gypsy'); }
	if ($paid){ // Gunnar Kreitz
		$session['resurrection_seance'] = (int)$session['user']['acctid'];
		redirect("gypsy.php?op=talk");
	}
	resurrection_gypsy_tent($cost);
}elseif ($op=="talk"){
	page_header("In a Deep Trance");
	addnav("Wake Up","gypsy.php");
	resurrection_way_out("gypsy.php", "Wake Up");
	// The talk first, then 1.1.2's line under it, a period in place of its colon (as the village's, maintenance task 56).
	if (resurrection_talk_place("The Dead", "shade", "Project", 25, "projects")) {
		$line = resurrection_shop_words("`5While in a deep trance, you are able to talk with the dead:`n");
		$line = (string)preg_replace('/:((?:`.|\s)*)\z/', '.$1', resurrection_village_plain($line));
		rawoutput(resurrection_shop_story(array($line), null, 'rz-shop-story rz-story-after'));
	}
}else{
	// The plain tent: the seance is over once you are back here. A GET of the payment's address only shows the tent.
	if ($op=="") {
		unset($session['resurrection_seance']);
		checkday();
	}
	resurrection_gypsy_tent($cost);
}
page_footer();
?>
