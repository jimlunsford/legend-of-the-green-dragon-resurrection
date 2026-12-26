<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

//Seth's songs as a module
//Converted by Zach Lawson with some minor modification

/*
Version History:

Version 1.0 - First public release
Version 1.1 - Fixed a small bug that caused 2 "Return to the Inn" navs to
              show up

*/

require_once("lib/villagenav.php");
require_once("lib/http.php");

function sethsong_getmoduleinfo(){
	$info = array(
		"name"=>"Seth the Bard's Songs",
		"version"=>"1.1",
		"author"=>"Eric Stevens",
		"category"=>"Inn",
		"download"=>"core_module",
		"settings"=>array(
			"Seth the Bard's Songs,title",
			"bhploss"=>"Percent of hitpoints that can be lost when Seth burps,range,2,100,2|10",
			"shploss"=>"Percent of hitpoints that can be lost when a string breaks,range,2,100,2|20",
			"hpgain"=>"Percent of max hitpoints that can be gained,range,2,100,2|20",
			//I realize adding 100% of max hitpoints or killing them when they go to Seth is a little outrageous, but might as well give admins the option
			"maxgems"=>"Most gems that can be found,int|1",
			"mingems"=>"Fewest gems that can be found,int|1",
			"Set these equal to each other for a fixed amount,note",
			"mingold"=>"Minimum amount gold you can find,int|10",
			"maxgold"=>"Maximum amount gold you can find,int|50",
			"goldloss"=>"Amount of gold that can be lost,int|5",
			"Warning: If a player's gold is less than this amount they loose nothin!,note",
			"visits"=>"How many times per day can a player listen to Seth,int|1",
		),
		"prefs"=>array(
			"Seth the Bard's Songs,title",
			"been"=>"How many times have they listened Seth today,int|0",
		),
	);
	return $info;
}

function sethsong_install(){
	// Convert the seenbard field.
	$sql = "DESCRIBE " . db_prefix("accounts");
	$result = db_query($sql);
	while ($row = db_fetch_assoc($result)){
		if ($row['Field']=="seenbard"){
			$sql = "SELECT seenbard,acctid FROM " . db_prefix("accounts") . " WHERE seenbard>0";
			$result1 = db_query($sql);
			debug("Migrating seenbard.`n");
			while ($row1 = db_fetch_assoc($result1)){
				$sql = "INSERT INTO " . db_prefix("module_userprefs") . " (modulename,setting,userid,value) VALUES ('seth','been',{$row1['acctid']},{$row1['seenbard']})";
				db_query($sql);
			}//end while
			debug("Dropping seenbard column from the user table.`n");
			$sql = "ALTER TABLE " . db_prefix("accounts") . " DROP seenbard";
			db_query($sql);
			//drop it from the user's session too.
			unset($session['user']['seenbard']);
		}//end if
	}//end while

	module_addhook("inn");
	module_addhook("newday");
	return true;
}

function sethsong_uninstall(){
	return true;
}

function sethsong_dohook($hookname,$args){
	switch($hookname){
	case "inn":
		$op = httpget("op");
		if ($op == "" || $op == "strolldown" || $op == "fleedragon") {
			addnav("Things to do");
			addnav(array("L?Listen to %s`0 the Bard", getsetting("bard", "`^Seth")),"runmodule.php?module=sethsong");
			// One press (maintenance task 64; until then a link to a page that asked).
			resurrection_nav_press("runmodule.php?module=sethsong", "sethsong", sethsong_context());
		}
		break;
	case "newday":
		set_module_pref("been",0);
		break;
	}
	return $args;
}

/**
 * A refused song in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * the bard (runmodule.php?module=sethsong), whose GET only asks whether to listen, or the inn when the bard's own page
 * would refuse the same stored state again ($toBard false). The Shades for the dead.
 */
function sethsong_refuse(int $status, string $message, bool $toBard = true): never {
    require_once 'lib/inn_economy.php';
    resurrection_inn_refuse($status, $message, $toBard ? ['Return to the bard', 'runmodule.php?module=sethsong'] : null);
}

/** What a song's form is bound to: the account and its day. The inn's live talk changes neither. */
function sethsong_context(): string {
    global $session;
    return (string)$session['user']['acctid'].':'.(string)$session['user']['lasthit'];
}

function sethsong_run(){
    global $session;
    require_once 'lib/typed_editor.php';
    require_once 'lib/event_view.php';
    // A refused press leads back to him, and one sent again gets the song it was given.
    $post=$_SERVER['REQUEST_METHOD']==='POST';
    if ($post) resurrection_dead_consume('sethsong',sethsong_context(),resurrection_event_back('Return to the bard','runmodule.php?module=sethsong'),'The Inn');
    try { sethsong_validate_state(); }
    catch (DomainException | InvalidArgumentException $error) { sethsong_refuse(409, 'Invalid song state. Nothing was changed.', false); }
	$visits=(int)get_module_setting("visits");
	$been=(int)get_module_pref("been");
	// Not as an array, which page_header() would format twice and lose a "%" in his name.
	page_header("%s the Bard", trim(full_sanitize(getsetting("bard", "`^Seth"))));
	addnav("I?Return to the Inn","inn.php");

	// Short circuit out if we've heard enough
	if ($been >= $visits) {
		sethsong_say("%s`0 clears his throat and drinks some water.", getsetting("bard", "`^Seth"));
		sethsong_say("\"I'm sorry, my throat is just too dry.\"");
		rawoutput(RESURRECTION_EVENT_OVER . sethsong_told());
	} elseif ($post) {
		resurrection_event_begin('');
        try { resurrection_player_mutation(function () {
            global $session;
            $values=resurrection_settings_values('sethsong',true);
            $GLOBALS['module_settings']['sethsong']=$values;
            unset($GLOBALS['module_prefs'][(int)$session['user']['acctid']]['sethsong']);
            sethsong_validate_state();
            if (get_module_pref('been','sethsong') >= get_module_setting('visits','sethsong')) throw new DomainException('Visit limit reached.');
            resurrection_event_counted('sethsong_sing');
        }); }
        catch (DomainException | InvalidArgumentException $error) { sethsong_refuse(409, 'Song unavailable. Nothing was changed.'); }
        catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); sethsong_refuse(500, 'The song was not completed. Nothing was changed.'); }
		rawoutput(RESURRECTION_EVENT_OVER . sethsong_told());
		$changed=resurrection_event_changed();
		if ($changed!==[]) {
			$lost=array_sum($GLOBALS['resurrection_event']['after'])<array_sum($GLOBALS['resurrection_event']['before']);
			resurrection_event_answer((string)translate_inline($lost ? "That Did You No Good" : "It Lifts Your Spirits"), [], $changed, $lost);
		}
	} else {
		sethsong_ask();
		page_footer();
	}
	// How often he sings, from the visits setting; a game where he never does says nothing of it.
	if ($visits > 0) rawoutput('<p class="rz-hint">'.resurrection_plain_text($visits === 1 ? translate_inline("He sings for you once a day.")
		: resurrection_shop_format("He sings for you %s times a day.", [number_format($visits)])).'</p>');
	page_footer();
}

/** His page by its address: whether to listen, and the button. A refused press and an old link lead here. */
function sethsong_ask(): void {
    $url='runmodule.php?module=sethsong';
    addnav('',$url);
    rawoutput(resurrection_event_story([resurrection_dead_line('Listen to %s`0 the Bard?',[getsetting('bard','`^Seth')])]));
    $words=resurrection_next_words((string)translate_inline('Listen'));
    rawoutput(resurrection_template_part('next',['ways'=>resurrection_made_last(static function (): void { resurrection_hold_key('L'); },
        static fn (): string => resurrection_next_form($url,resurrection_action_fields('sethsong',sethsong_context()),$words,'L',true))]));
}

/**
 * A line of his song or about it, kept for the page, as output() takes it: translated here, its values held out of it until its
 * colors are read (sethsong_told()).
 */
function sethsong_say(string $said, mixed ...$values): void {
    global $resurrection_song;
    $words = (string)translate($said);
    if ($values !== []) {
        $held = [];
        foreach ($values as $value) {
            $resurrection_song['values'][] = (string)$value;
            // No text has these two bytes: they mark where a value stands.
            $held[] = "\x02" . array_key_last($resurrection_song['values']) . "\x03";
        }
        $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $held);
    }
    $resurrection_song['lines'][] = holidayize($words, 'output');
}

/**
 * What he sang, whole, as HTML, in its own lines: what 1.1.2 printed in its song's yellow (`^) in italics, the rest in the text
 * color. A name keeps its own color wherever it stands: a value of a line's, and one the song itself colors and then goes on
 * from in yellow (the Green Dragon's). A value that stands before words outside the song (his name, "plays a soft but haunting
 * melody") is outside it too.
 */
function sethsong_told(): string {
    global $resurrection_song;
    $buttons = (string)tlbutton_clear();
    $words = resurrection_shop_trim(implode("\n", $resurrection_song['lines'] ?? []));
    $codes = '/(?<!`)`([' . preg_quote(RESURRECTION_COLOR_CODES . '0', '/') . '])/';
    $pieces = preg_split($codes, $words, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$words];
    $told = '';
    $color = '0';
    for ($place = 0; $place < count($pieces); $place += 2) {
        $piece = $pieces[$place];
        $next = $pieces[$place + 1] ?? '';
        $bare = trim((string)preg_replace('/`n|\x02\d+\x03/', '', $piece)) === '';
        $sung = $color === '^' && !($bare && $next === '0');
        // A name of the song's own, in its color.
        $named = $color !== '^' && $color !== '0' && $next === '^';
        // Each paragraph and line opens and closes what it has.
        foreach (preg_split('/(`n)/', $piece, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $line) {
            if ($line === '`n') $told .= "\x04";
            elseif (trim($line) === '') $told .= $line === '' ? '' : ' ';
            else {
                $html = $named ? resurrection_appoencode_closed('`' . $color . $line) : resurrection_appoencode_closed($line);
                $told .= $sung || $named ? '<i>' . $html . '</i>' : $html;
            }
        }
        $color = $next === '' ? $color : $next;
    }
    // Two pieces of the song side by side are one.
    $told = str_replace('</i><i>', '', $told);
    $told = (string)preg_replace_callback('/\x02(\d+)\x03/', static fn (array $held): string => resurrection_appoencode_closed($resurrection_song['values'][(int)$held[1]]), $told);
    $html = '';
    foreach (preg_split('/(?:\x04\s*){2,}/', $told) ?: [] as $paragraph) {
        $paragraph = trim((string)preg_replace('/\A(?:\s|\x04)+|(?:\s|\x04)+\z/', '', $paragraph));
        if ($paragraph !== '') $html .= '<p>' . str_replace("\x04", '<br>', $paragraph) . '</p>';
    }
    return $html === '' ? '' : '<div class="rz-tale rz-cavetale rz-song">' . $buttons . $html . '</div>';
}

function sethsong_validate_state(): void {
    require_once 'lib/typed_editor.php';
    $schema=\Resurrection\Http\SettingDescriptor::declare(sethsong_getmoduleinfo()['settings']);
    $values=[];
    foreach ($schema as $key=>$descriptor) $values[$key]=(string)get_module_setting($key,'sethsong');
    resurrection_settings_rules('sethsong',$schema,$values);
    foreach (['visits','mingold','maxgold','mingems','maxgems','goldloss'] as $key) {
        if ((int)$values[$key]<0) throw new DomainException('Negative song setting.');
    }
    $been=get_module_pref('been','sethsong');
    if ((!is_string($been) && !is_int($been)) || filter_var($been,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483646]])===false) throw new DomainException('Invalid song visits.');
}

function sethsong_sing()
{
    sethsong_validate_state();
	global $session;
	$mostgold=get_module_setting("maxgold");
	$leastgold=get_module_setting("mingold");
	$lgain=get_module_setting("hpgain");
	$bloss=get_module_setting("bhploss");
	$sloss=get_module_setting("shploss");
	$gold=get_module_setting("goldloss");
	$mostgems=get_module_setting("maxgems");
	$leastgems=get_module_setting("mingems");
	$visits=get_module_setting("visits");
	$been=get_module_pref("been");

	$been++;
	set_module_pref("been",$been);
	$rnd = e_rand(0,18);
	sethsong_say("%s`0 clears his throat and begins:`n`n`^", getsetting("bard", "`^Seth"));
	switch ($rnd){
	case 0:
		sethsong_say("`@Green Dragon`^ is green,`n`@Green Dragon`^ is fierce.`n");
		sethsong_say("I fancy for a`n`@Green Dragon`^ to pierce.`n`n");
		sethsong_say("`0You gain TWO forest fights for today!");
		$session['user']['turns'] += 2;
		break;
	case 1:
		// Since masters are now editable, pick a random one.
		$sql = "SELECT creaturename FROM " . db_prefix("masters") . " ORDER BY RAND(".e_rand().") LIMIT 1";
		$res = db_query($sql);
		if (db_num_rows($res)) {
			$row = db_fetch_assoc($res);
			$name = $row['creaturename'];
		} else {
			$name = "MightyE";
		}
		sethsong_say("%s, I scoff at thee and tickleth your toes.`n", $name);
		sethsong_say("For they smell most foul and seethe a stench far greater than you know!`n`n");
		sethsong_say("`0You feel jovial, and gain an extra forest fight.");
		$session['user']['turns']++;
		break;
	case 2:
		sethsong_say("Membrane Man, Membrane Man.`n");
		sethsong_say("Membrane man hates %s`^ man.`n", $session['user']['name']);
		sethsong_say("They have a fight, Membrane wins.`n");
		sethsong_say("Membrane Man.`n`n");
		sethsong_say("`0You're not quite sure what to make of this.");
		sethsong_say("You merely back away, and think you'll visit %s`0 when he's feeling better.", getsetting("bard", "`^Seth"));
		sethsong_say("Having rested a while though, you think you could face another forest creature.");
		$session['user']['turns']++;
		break;
	case 3:
		sethsong_say("Gather 'round and I'll tell you a tale`nmost terrible and dark`nof %s`^ and his unclean beer`nand how he hates this bard!`n`n", getsetting('barkeep', '`tCedrik'));
		sethsong_say("`0You realize he's right, %s`0's beer really is nasty.", getsetting('barkeep', '`tCedrik'));
		sethsong_say("That's why most patrons prefer his ale.");
		sethsong_say("Though you don't really gain anything from the tale from %s`0, you do happen to notice a few gold on the ground!", getsetting("bard", "`^Seth"));
		$gain = e_rand($leastgold,$mostgold);
		$session['user']['gold']+=$gain;
		debuglog("found $gain gold near Seth");
		break;
	case 4:
		sethsong_say("So a pirate goes into a bar with a steering wheel in his pants.`n");
		sethsong_say("The bartender says, \"You know you have a steering wheel in your pants?\"`n");
		sethsong_say("The pirate replies, \"Yaaarr, 'tis drivin' me nuts!\"`n`n");
		sethsong_say("`0With a good hearty chuckle in your soul, you advance on the world, ready for anything!");
		$session['user']['hitpoints']=round(max($session['user']['maxhitpoints'],$session['user']['hitpoints'])*(($lgain/100)+1),0);
		break;
	case 5:
		sethsong_say("Listen close and hear me well: every second we draw even closer to death.  *wink*`n`n");
		sethsong_say("`0Depressed, you head for home... and lose a forest fight!");
		$session['user']['turns']--;
		if ($session['user']['turns']<0)
			$session['user']['turns']=0;
		break;
	case 6:
		sethsong_say("I love MightyE, MightyE weaponry, I love MightyE, MightyE weaponry, I love MightyE, MightyE weaponry, nothing kills as good as MightyE... WEAPONRY!`n`n");
		sethsong_say("`0You think %s`0 is quite correct.`n", getsetting("bard", "`^Seth"));
		sethsong_say("You want to go out and kill something.");
		sethsong_say("You leave and think about bees and fish for some reason.");
		$session['user']['turns']++;
		break;
	case 7:
		sethsong_say("%s`0 seems to sit up and prepare himself for something impressive.",getsetting("bard","`^Seth"));
		sethsong_say("He then burps loudly in your face.");
		sethsong_say("\"`^Was that entertaining enough?`0\"`n`n");
		sethsong_say("`0The smell is overwhelming.");
		sethsong_say("You feel a little ill and lose some hitpoints.");
		$session['user']['hitpoints']-=round($session['user']['maxhitpoints'] * ($bloss/100),0);
		if ($session['user']['hitpoints']<=0)
			$session['user']['hitpoints']=1;
		break;
	case 8:
		sethsong_say("`0\"`^What is the sound of one hand clapping?`0\" asks %s`0.", getsetting("bard", "`^Seth"));
		if ($session['user']['gold'] >=$gold ) {
			sethsong_say("While you ponder this conundrum, %s`0 \"liberates\" a small entertainment fee from your purse.`n`n", getsetting("bard", "`^Seth"));
			sethsong_say("You lose %s gold!",$gold);
			$session['user']['gold']-=$gold;
			debuglog("lost $gold gold to Seth");
		} else {
			sethsong_say("While you ponder this conundrum, %s`0 attempts to \"liberate\" a small entertainment fee from your purse, but doesn't find enough to bother with.", getsetting("bard", "`^Seth"));
		}
		break;
	case 9:
		$gems=e_rand($leastgems,$mostgems);
		sethsong_say("What do you call a fish with no eyes?`n`n");
		sethsong_say("A fsshh.`n`n");
		sethsong_say("`0You groan as %s`0 laughs heartily.", getsetting("bard", "`^Seth"));
		// With no gems only the first is true (maintenance task 64; until then he had you notice 0 gems too).
		if($gems==0){
			sethsong_say("Shaking your head, you turn to go back to the inn.");
		}elseif($gems==1){
			sethsong_say("Shaking your head, you notice a gem in the dust.");
			$session['user']['gems']++;
		}else{
			sethsong_say("Shaking your head, you notice %s gems in the dust.",$gems);
			$session['user']['gems']+=$gems;
		}
		debuglog("got $gems gem\\(s\\) from Seth");
		break;
	case 10:
		sethsong_say("%s`0 plays a soft but haunting melody.`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("You feel relaxed, and your wounds seem to fade away.");
		if ($session['user']['hitpoints'] < $session['user']['maxhitpoints'])
			$session['user']['hitpoints'] = $session['user']['maxhitpoints'];
		break;
	case 11:
		sethsong_say("%s`0 plays a melancholy dirge for you.`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("You feel lower in spirits, you may not be able to face as many villains today.");
		$session['user']['turns']--;
		if ($session['user']['turns']<0)
			$session['user']['turns']=0;
		break;
	case 12:
		sethsong_say("The ants go marching one by one, hoorah, hoorah.`n");
		sethsong_say("The ants go marching one by one, hoorah, hoorah!`n");
		sethsong_say("The ants go marching one by one and the littlest one stops to suck his thumb, and they all go marching down, to the ground, to get out of the rain...`n");
		sethsong_say("bum bum bum`n");
		sethsong_say("The ants go marching two by two, hoorah, hoorah!....`n`n");
		sethsong_say("%s`0 continues to sing, but not wishing to learn how high he can count, you quietly leave.`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("Having rested a while, you feel refreshed.");
		if($session['user']['hitpoints'] < $session['user']['maxhitpoints'])
			$session['user']['hitpoints'] = $session['user']['maxhitpoints'];
		break;
	case 13:
		sethsong_say("There once was a lady from Venus, her body was shaped like a ...`n`n");
		if ($session['user']['sex']==SEX_FEMALE){
			sethsong_say("%s`0 is cut short by a curt slap across his face!", getsetting("bard", "`^Seth"));
			sethsong_say("Feeling rowdy, you gain a forest fight.");
		}else{
			sethsong_say("%s`0 is cut short as you burst out in laughter, not even having to hear the end of the rhyme.", getsetting("bard", "`^Seth"));
			sethsong_say("Feeling inspired, you gain a forest fight.");
		}
		$session['user']['turns']++;
		break;
	case 14:
		sethsong_say("%s`0 plays a rousing call-to-battle that wakes the warrior spirit inside of you.`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("`0You gain a forest fight!");
		$session['user']['turns']++;
		break;
	case 15:
		sethsong_say("%s`0 seems preoccupied with your... eyes.`n`n", getsetting("bard", "`^Seth"));
		if ($session['user']['sex']==SEX_FEMALE){
			sethsong_say("`0You receive one charm point!");
			$session['user']['charm']++;
		}else{
			sethsong_say("`0Furious, you stomp out of the bar!");
			sethsong_say("You gain a forest fight in your fury.");
			$session['user']['turns']++;
		}
		break;
	case 16:
		sethsong_say("%s`0 begins to play, but a lute string snaps, striking you square in the eye.`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("`0\"`^Whoops, careful, you'll shoot your eye out kid!`0\"`n`n");
		sethsong_say("You lose some hitpoints!");
		$session['user']['hitpoints']-=round($session['user']['maxhitpoints']*($sloss/100),0);
		if ($session['user']['hitpoints']<1)
			$session['user']['hitpoints']=1;
		break;
	case 17:
		sethsong_say("%s`0 begins to play, but a rowdy patron stumbles past, spilling beer on you.", getsetting("bard", "`^Seth"));
		sethsong_say("You miss the performance as you wipe the swill from your %s.", $session['user']['armor']);
		break;
	case 18:
		sethsong_say("%s`0 stares at you thoughtfully, obviously rapidly composing an epic poem...`n`n", getsetting("bard", "`^Seth"));
		sethsong_say("`^U-G-L-Y, You ain't got no alibi -- you ugly, yeah yeah, you ugly!`n`n");
		// Never under zero (maintenance task 64): at no charm the account could not be saved, and the song was an error.
		if ($session['user']['charm']<=0){
			sethsong_say("`0If you had any charm, you'd have been offended, instead, %s`0 breaks a lute string.", getsetting("bard", "`^Seth"));
		}else{
			$session['user']['charm']--;
			sethsong_say("`n`n`0Depressed, you lose a charm point.");
		}
		break;
	}
}
?>
