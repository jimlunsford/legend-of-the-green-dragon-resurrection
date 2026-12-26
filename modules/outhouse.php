<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//addnews ready
// mail ready
// translator ready
/**
* Version:	0.6
* Date:		July 31, 2003
* Author:	John J. Collins
* Email:	collinsj@yahoo.com
*
* Purpose:	Provide a fun module to Legend of the Green Dragon
* Program Flow:	The player can choose to use the Private or Public Toilet.
* It costs Gold to use the Private Toilet. The Public Toilet is free. After
* using one of the toilet's, the play can was their hands or return. If
* they choose to wash their hands, there is a chance that they can get
* their gold back. If they don't choose to wash their hands, there is a
* chance that they will lose some gold. If they loose gold there is an
* entry added to the daily news.
*/
/**
* Modifications:
* Date: Mar 3, 2004
* Author: Eric Stevens aka MightyE
* Email: logd -at- mightye -dot- org
*
* Mods: Reflowed to sit in moduling system.
*/

require_once("lib/http.php");

function outhouse_getmoduleinfo(){
	$info = array(
		"name"=>"Gnomish Outhouse",
		"author"=>"John Collins",
		"version"=>"2.0",
		"category"=>"Forest",
		"download"=>"core_module",
		"prefs"=>array(
			"Gnomish Outhouse User Preferences,title",
			"stage"=>"Current visit stage,viewonly|0",
			"usedouthouse"=>"Used Outhouse Today,bool|0"
		),
		"settings"=>array(
			"Gnomish Outhouse Settings,title",
			"cost"=>"Cost to use the private outhouse,range,1,20,1|5",
			"goldinhand"=>"How much gold must user have in hand before they can lose money,range,0,10,1|1",
			"giveback"=>"How much gold to give back if the player is rewarded for washing their hands,range,0,20,1|3",
			"takeback"=>"How much gold to take if the user is punished for not washing their hands,range,0,20,1|1",
			"goodmusthit"=>"Percent of time you get your money back if you wash,range,0,100,1|60",
			"badmusthit"=>"Percent of time you lose money if you don't wash,range,0,100,1|50",
			"givegempercent"=>"Percent chance of getting a gem if you wash,range,0,100,1|25",
			"giveturnchance"=>"Percent chance of a free forest fight if you wash,range,0,100,1|0"
		)
	);
	return $info;
}

function outhouse_install(){
	global $session;
	debug("Adding Hooks");
	module_addhook("forest");
	module_addhook("newday");

	$sql = "DESCRIBE " . db_prefix("accounts");
	$result = db_query($sql);
	while ($row = db_fetch_assoc($result)){
		if ($row['Field']=="usedouthouse"){
			$sql = "SELECT usedouthouse,acctid FROM " . db_prefix("accounts") . " WHERE usedouthouse>0";
			$result1 = db_query($sql);
			debug("Migrating outhouse usage.`n");
			while ($row1 = db_fetch_assoc($result1)){
				$sql = "INSERT INTO " . db_prefix("module_userprefs") . " (modulename,setting,userid,value) VALUES ('outhouse','usedouthouse',{$row1['acctid']},{$row1['usedouthouse']})";
				db_query($sql);
			}//end while
			debug("Dropping usedouthouse column from the user table.`n");
			$sql = "ALTER TABLE " . db_prefix("accounts") . " DROP usedouthouse";
			db_query($sql);
			//drop it from the user's session too.
			unset($session['user']['usedouthouse']);
		}//end if
	}//end while
	return true;
}

function outhouse_uninstall(){
	output("Uninstalling this module.`n");
	return true;
}

function outhouse_dohook($hookname, $args){
	if ($hookname=="forest"){
		addnav("O?The Outhouse","runmodule.php?module=outhouse");
	}elseif ($hookname=="newday"){
		set_module_pref("usedouthouse",0);
        set_module_pref("stage",0);
	}
	return $args;
}

/**
 * What a visit does, inside its transaction: its rolls, what it takes and gives, its words, in 1.1.2's order. outhouse_run() has
 * checked the visit's stage and shows this once it is saved.
 *
 * - inside: the story inside a toilet, whose two ways are washing and leaving.
 * - gone: the words for gold that is gone; nothing has changed.
 * - headline, lines, lost: the answer after it, with what the soberup hook printed in `heard`.
 *
 * @return array{inside?: list<string>, gone?: list<string>, headline?: string, lines?: list<string>, lost?: bool, heard?: string}
 */
function outhouse_visit(string $op): array {
	global $session;
	$cost = get_module_setting("cost");
	$goldinhand = get_module_setting("goldinhand");
	$giveback = get_module_setting("giveback");
	$takeback = get_module_setting("takeback");
	$goodmusthit = get_module_setting("goodmusthit");
	$badmusthit = get_module_setting("badmusthit");
	$givegempercent = get_module_setting("givegempercent");
	$giveturnchance= get_module_setting("giveturnchance");

	if ($op == "pay"){
		if ($session['user']['gold'] < $cost) {
			return ['gone' => [
				resurrection_dead_line("`7You reach into your pocket and find that your gold has vanished!"),
				resurrection_dead_line("Dejected, you return to the forest."),
			]];
		}
		set_module_pref("stage",1);
		set_module_pref("usedouthouse",1);
		$session['user']['gold'] -= $cost;
		debuglog("spent $cost gold to use the outhouse");
		return ['inside' => outhouse_inside(1)];
	}
	if ($op == "free"){
		set_module_pref("stage",2);
		set_module_pref("usedouthouse",1);
		return ['inside' => outhouse_inside(2)];
	}
	set_module_pref("stage",0);
	if ($op == "washpay"|| $op == "washfree"){
		$headline = "Clean Hands";
		$said = [resurrection_dead_line("`2Washing your hands is always a good thing.  You tidy up, straighten your %s in your reflection in the water, and head on your way.`0`n", [$session['user']['armor']])];
		$goodhabits = e_rand(1, 100);
		if ($goodhabits <= $goodmusthit && $op=="washpay"){
			$headline = "The Wash Room Fairy Blesses You!";
			$said[] = resurrection_dead_line("`^The Wash Room Fairy blesses you!`n");
			$said[] = resurrection_dead_line("`7You receive `^%s`7 gold for being sanitary and clean!`0`n", [$giveback]);
			$session['user']['gold'] += $giveback;
			debuglog("got $giveback gold in the outhouse for washing");
			$givegemtemp = e_rand(1, 100);
			if ($givegemtemp <= $givegempercent){
				$session['user']['gems']++;
				debuglog("gained 1 gem in the outhouse");
				$said[] = resurrection_dead_line("`&Aren't you the lucky one to find a `%gem`& there by the doorway!`0`n");
			}
			$giveturntemp = e_rand(1, 100);
			if ($giveturntemp <= $giveturnchance) {
				$session['user']['turns']++;
				$said[] = resurrection_dead_line("`&You gained a turn!`0`n");
			}
		}elseif ($goodhabits <= $goodmusthit && $op == "washfree"){
			if (e_rand(1, 3)==1) {
				$headline = "A Small Bag of Gold";
				$said[] = resurrection_dead_line("`&You notice a small bag containing `^%s`7 gold that someone left by the washstand.`0", [$giveback]);
				$session['user']['gold'] += $giveback;
				debuglog("got $giveback gold in the outhouse for washing");
			}
		}
		$heard = resurrection_village_heard(static function (): void {
			$args = array(
				'soberval'=>0.9,
				'sobermsg'=>"`&Leaving the outhouse, you feel a little more sober.`n",
				'schema'=>"module-outhouse",
			);
			modulehook("soberup", $args);
		});
		return ['headline' => $headline, 'lines' => $said, 'lost' => false, 'heard' => $heard];
	}
	$headline = "Soiled and Real Stinky";
	$lost = false;
	$said = [
		resurrection_dead_line("`2Your hands are soiled and real stinky!`n"),
		resurrection_dead_line("Didn't your mother teach you any better?`n"),
	];
	$takeaway = e_rand(1, 100);
	if ($takeaway >= $badmusthit){
		if ($session['user']['gold'] >= $goldinhand){
			$headline = "Thrown to the Floor";
			$lost = true;
			$session['user']['gold'] -= min($session['user']['gold'],$takeback);
			debuglog("lost $takeback gold in the outhouse for not washing");
			$said[] = resurrection_dead_line("`nThe Toilet Paper Gnome has thrown you to the slimy, filthy floor and extracted `\$%s gold`2 %s from you due to your slovenliness!`n", [$takeback, translate_inline($takeback ==1?"piece":"pieces")]);
		}
		$said[] = resurrection_dead_line("Aren't you glad an embarrassing moment like this isn't in the news?`n");
		if ($session['user']['sex']) {
			$msg = "`2Always cool, %s`2 was seen walking around with a long string of toilet paper stuck to her foot.`n";
		} else {
			$msg = "`2Always cool, %s`2 was seen walking around with a long string of toilet paper stuck to his foot.`n";
		}
		addnews($msg, $session['user']['name']);
	}
	return ['headline' => $headline, 'lines' => $said, 'lost' => $lost, 'heard' => ''];
}

/**
 * The story inside a toilet, by the visit's stage: 1 the private one, 2 the public one.
 * @return list<string>
 */
function outhouse_inside(int $stage): array {
	global $session;
	if ($stage === 1) {
		return [
			resurrection_dead_line("`7You pay your %s gold to the Toilet Gnome for the privilege of using the paid outhouse.`n", [get_module_setting("cost")]),
			resurrection_dead_line("This is the cleanest outhouse in the land!`n"),
			resurrection_dead_line("The Toilet Paper Gnome tells you if you need anything, just ask.`n"),
			$session['user']['sex'] ? resurrection_dead_line("She politely turns her back to you and finishes cleaning the wash stand.`n")
				: resurrection_dead_line("He politely turns his back to you and finishes cleaning the wash stand.`n"),
		];
	}
	return [
		resurrection_dead_line("`2The smell is so strong your eyes tear up and your nose hair curls!`n"),
		resurrection_dead_line("After blowing his nose with it, the Toilet Paper Gnome gives you 1 sheet of single-ply TP to use.`n"),
		resurrection_dead_line("After looking at the stuff covering his hands, you think you might not want to use it.`n`n"),
		resurrection_dead_line("While %s over the big hole in the middle of the room with the TP Gnome observing you closely, you almost slip in.`n", [translate_inline($session['user']['sex']?"squatting":"standing")]),
		resurrection_dead_line("You go ahead and take care of business as fast as you can; you can only hold your breath so long.`n"),
	];
}

/** The titles inside, and what a visit's forms are bound to: the account, its day, which page they are on and, at the doors, the price the button says. */
const OUTHOUSE_TITLES = [1 => "Private Toilet", 2 => "Public Toilet!"];
function outhouse_context(bool $inside): string {
	global $session;
	return (string)$session['user']['acctid'].':'.(string)$session['user']['lasthit'].':'.($inside ? 'inside' : 'doors:'.get_module_setting("cost"));
}

/**
 * Inside: the story, then washing and leaving, each one press.
 * @param list<string> $said outhouse_inside()'s
 */
function outhouse_inside_page(array $said, int $stage): void {
	$from = "runmodule.php?module=outhouse&op=";
	rawoutput(resurrection_event_story($said));
	rawoutput(resurrection_event_bar([
		['url' => $from . ($stage === 1 ? 'washpay' : 'washfree'), 'label' => "Wash Your Hands", 'note' => '', 'key' => 'W'],
		['url' => $from . 'nowash', 'label' => "Leave", 'note' => '', 'key' => 'L'],
	], 'outhouse', static fn (): string => outhouse_context(true)));
}

/**
 * The outhouses: a row for each with its price, where the purse is short how short it is, then the game's story whole. A visit
 * that has begun is shown inside, and one that is over today says one of its three lines over the searches.
 */
function outhouse_page(): void {
	global $session;
	$used = get_module_pref("usedouthouse")!=0;
	$stage = (int)get_module_pref("stage");
	if ($used && isset(OUTHOUSE_TITLES[$stage])) {
		page_header(OUTHOUSE_TITLES[$stage]);
		outhouse_inside_page(outhouse_inside($stage), $stage);
		return;
	}
	page_header("The Outhouses");
	$story = [resurrection_dead_line("`2The nearby village has two outhouses, which it keeps way out here in the forest because of the warding effect of their smell on creatures.`n`n")];
	if ($used) {
		switch(e_rand(1,3)){
		case 1:
			$story[] = resurrection_dead_line("The Outhouses are closed for repairs.`n");
			$story[] = resurrection_dead_line("You will have to hold it till tomorrow!");
			break;
		case 2:
			$story[] = resurrection_dead_line("As you draw close to the Outhouses, you realize that you simply don't think you can bear the smell of another visit to the Outhouses today.");
			break;
		case 3:
			$story[] = resurrection_dead_line("You really don't have anything left to relieve today!");
			break;
		}
		$story[] = resurrection_dead_line("`n`n`7You return to the forest.`0");
		rawoutput(resurrection_event_story($story));
		outhouse_forest();
		return;
	}
	$cost = (int)get_module_setting("cost");
	$short = $cost - (int)$session['user']['gold'];
	$from = "runmodule.php?module=outhouse&op=";
	$go = (string)translate_inline("Go In");
	$price = $cost > 0 ? resurrection_shop_format('%s gold', [number_format($cost)]) : (string)translate_inline("Free");
	$free = (string)translate_inline("Free");
	$private = (string)translate_inline("The Private Toilet");
	$public = (string)translate_inline("The Public Toilet");
	$bound = static fn (): string => outhouse_context(false);
	rawoutput('<div class="rz-doors">' . resurrection_shop_rows([
		resurrection_shop_row(['name' => resurrection_plain_text($private), 'line' => resurrection_plain_text(translate_inline("The cleanest outhouse in the land.")), 'far' => $short > 0,
			'side' => $short > 0 ? resurrection_shop_short(resurrection_plain_text($price), resurrection_shop_format('%s short', [number_format($short)]))
				: resurrection_shop_form($from . 'pay', 'outhouse', $bound, resurrection_shop_face($go, resurrection_plain_text($price)), resurrection_shop_label($go, $private, $price))]),
		resurrection_shop_row(['name' => resurrection_plain_text($public), 'line' => resurrection_plain_text(translate_inline("Hold your breath.")),
			'side' => resurrection_shop_form($from . 'free', 'outhouse', $bound, resurrection_shop_face($go, resurrection_plain_text($free)), resurrection_shop_label($go, $public, $free))]),
	]) . '</div>');
	if (outhouse_washing_pays()) rawoutput(resurrection_shop_note(resurrection_plain_text(translate_inline("Wash your hands after. It pays."))));
	$story[] = resurrection_dead_line("In typical caste style, there is a privileged outhouse, and an underprivileged outhouse.");
	$story[] = resurrection_dead_line("The choice is yours!`0`n`n");
	if ($short > 0) {
		$story[] = resurrection_dead_line("`2The Private Toilet costs `^%s`2 gold.", [$cost]);
		$story[] = resurrection_dead_line("Looks like you are going to have to hold it or use the Public Toilet!");
	}
	rawoutput(resurrection_event_story($story));
	addnav("Return to the Forest", "forest.php");
}

/** Whether washing can bring gold after either toilet: the fairy's gold after the private one, the small bag after the public one. */
function outhouse_washing_pays(): bool {
	return (int)get_module_setting("goodmusthit") > 0 && (int)get_module_setting("giveback") > 0;
}

/** The forest after a visit, as an event that ended there has it. */
function outhouse_forest(): void {
	require_once("lib/forest.php");
	forest(true, false, '');
}

/**
 * The outhouses' way back from a refused press: their page, which shows the visit as it stands; the Shades for the dead.
 * @return array{0: string, 1: string}
 */
function outhouse_way(): array {
    return resurrection_event_back('Return to the outhouses', 'runmodule.php?module=outhouse');
}

/**
 * A refused visit in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * back to the outhouses since maintenance task 64 (until then the forest they stand in); the Shades for the dead.
 */
function outhouse_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'The Outhouses', $message, outhouse_way());
}

function outhouse_run(){
    global $session;
    require_once 'lib/typed_editor.php';
    require_once 'lib/event_view.php';
    try { $op=\Resurrection\Http\Input::choice($_GET,'op',['','pay','free','washpay','washfree','nowash'],''); }
    catch (InvalidArgumentException $error) { outhouse_refuse(400, 'Invalid outhouse action. Nothing was changed.'); }
    // Any of the addresses opened as a page shows the visit as it stands, and changes nothing.
    if ($op==='' || $_SERVER['REQUEST_METHOD']!=='POST') { outhouse_page(); page_footer(); }
    // The two choices of a page share one token, bound to the account and its day, so that a press on either spends it.
    $door=in_array($op,['pay','free'],true);
    $context=outhouse_context(!$door);
    resurrection_dead_consume('outhouse',$context,outhouse_way(),'The Outhouses');
    page_header(['pay'=>OUTHOUSE_TITLES[1],'free'=>OUTHOUSE_TITLES[2],'washpay'=>"Wash Stand",'washfree'=>"Wash Stand",'nowash'=>"Stinky Hands"][$op]);
    $visit=[];
    resurrection_event_begin('');
    try {
        resurrection_player_mutation(function () use ($op,$door,$context,&$visit) {
            global $session;
            unset($GLOBALS['module_prefs'][(int)$session['user']['acctid']]['outhouse']);
            $schema=\Resurrection\Http\SettingDescriptor::declare(outhouse_getmoduleinfo()['settings']);
            $values=resurrection_settings_values('outhouse',true);
            resurrection_settings_rules('outhouse',$schema,$values);
            $GLOBALS['module_settings']['outhouse']=$values;
            // The price the button said, against the locked setting.
            if (outhouse_context(!$door)!==$context) throw new DomainException('The price changed.');
            $used=get_module_pref('usedouthouse','outhouse');
            $stage=get_module_pref('stage','outhouse');
            if (!in_array((string)$used,['0','1'],true) || !in_array((string)$stage,['0','1','2'],true)) throw new DomainException('Invalid outhouse state.');
            $used=(int)$used; $stage=(int)$stage;
            if ($door) {
                if ($used!==0 || $stage!==0 || (int)get_module_setting('cost','outhouse')<0) throw new DomainException('Outhouse unavailable.');
            } elseif ($used!==1 || ($op==='washpay' && $stage!==1) || ($op==='washfree' && $stage!==2) || ($op==='nowash' && !in_array($stage,[1,2],true))) {
                throw new DomainException('No current outhouse visit.');
            }
            resurrection_event_counted(static function () use ($op,&$visit): void { $visit=outhouse_visit($op); });
        });
    } catch (DomainException | InvalidArgumentException $error) { outhouse_refuse(409, 'Outhouse action rejected. Nothing was changed.'); }
    catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); outhouse_refuse(500, 'Outhouse action was not completed. Nothing was changed.'); }
    if (isset($visit['inside'])) outhouse_inside_page($visit['inside'],$op==='pay' ? 1 : 2);
    else {
        if (isset($visit['gone'])) rawoutput(RESURRECTION_EVENT_OVER . resurrection_event_story($visit['gone']));
        else {
            rawoutput(RESURRECTION_EVENT_OVER);
            resurrection_event_answer((string)translate_inline($visit['headline']),$visit['lines'],resurrection_event_changed(),$visit['lost']);
            rawoutput(resurrection_event_heard($visit['heard']));
        }
        outhouse_forest();
    }
    page_footer();
}
?>
