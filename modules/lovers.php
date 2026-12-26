<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
//addnews ready
// translator ready
// mail ready
require_once("lib/buffs.php");
require_once("lib/partner.php");
require_once("lib/player_mutation.php");
/** What lovers_state() says where today's visit is used, told apart from every other reason. */
const LOVERS_SEEN = 'Daily visit unavailable.';
//should we move charm here?
//should we move marriedto here?

function lovers_getmoduleinfo(){
	$info = array(
		"name"=>"Violet and Seth Lovers",
		"author"=>"Eric Stevens",
		"version"=>"1.0",
		"category"=>"Inn",
		"download"=>"core_module",
		"prefs"=>array(
			"Lover Module User Preferences,title",
			"seenlover"=>"Visited Lover Today?,bool|0"
		)
	);
	return $info;
}

function lovers_install(){
	module_addhook("newday");
	module_addhook("inn");

	$sql = "DESCRIBE " . db_prefix("accounts");
	$result = db_query($sql);
	while ($row = db_fetch_assoc($result)){
		if ($row['Field']=="seenlover"){
			$sql = "SELECT seenlover,acctid FROM " . db_prefix("accounts") . " WHERE seenlover>0";
			$result1 = db_query($sql);
			debug("Migrating seenlover.`n");
			while ($row1 = db_fetch_assoc($result1)){
				$sql = "INSERT INTO " . db_prefix("module_userprefs") . " (modulename,setting,userid,value) VALUES ('lovers','seenlover',{$row1['acctid']},{$row1['seenlover']})";
				db_query($sql);
			}//end while
			debug("Dropping seenlover column from the user table.`n");
			$sql = "ALTER TABLE " . db_prefix("accounts") . " DROP seenlover";
			db_query($sql);
			//drop it from the user's session too.
			unset($session['user']['seenlover']);
		}//end if
	}//end while
	return true;
}

function lovers_uninstall(){
	return true;
}

function lovers_dohook($hookname, $args){
	global $session;
	$partner = get_partner();
	switch($hookname){
	case "newday":
		set_module_pref("seenlover",0);
		if ($session['user']['marriedto'] == 4294967295){
			$dk = $session['user']['dragonkills'];


			// 0.7 seemed to be a perfect balance of no loss of charm.
			// 1.0 was too much.
			$dk = max(1, round(.85 * sqrt($dk), 0));
			$charmloss= e_rand(1,$dk);
			$session['user']['charm'] -= $charmloss;
			output("`n`%You're  married,  so there's no reason to keep up that perfect image, and you let yourself go a little today ( You lose `\$%s charmpoint(s)`%).`n",$charmloss);
			if ($session['user']['charm']<=0){
				output("`bWhen  you  wake  up, you find a note next to you, reading`n`5Dear %s`5,`n",$session['user']['name']);
				output("Despite  many  great  kisses, I find that I'm simply no longer attracted to you the way I used to be.`n`n");
				output("Call  me fickle, call me flakey, but I need to move on.");
				output("There are other warriors in the land, and I think some of them are really hot.");
				output("So it's not you, it's me, etcetera etcetera.`n`n");
				output("No hard feelings, Love,`n%s`b`n",$partner);
				addnews("`\$%s`\$ has left %s`\$ to pursue \"other interests.\"`0",$partner, $session['user']['name']);
				$session['user']['marriedto']=0;
				$session['user']['charm']=0;
			}
		}
		break;
	case "inn":
		addnav("Things to do");
		if ($session['user']['sex']==SEX_MALE){
			addnav(array("F?Flirt with %s", $partner),
					"runmodule.php?module=lovers&op=flirt");
			addnav(array("Chat with %s",translate_inline(getsetting("bard", "`^Seth"))),
					"runmodule.php?module=lovers&op=chat");
		}else{
			addnav(array("F?Flirt with %s", $partner),
					"runmodule.php?module=lovers&op=flirt");
			addnav(array("Gossip with %s",translate_inline(getsetting("barmaid", "`%Violet"))),
					"runmodule.php?module=lovers&op=chat");
		}
		break;
	}
	return $args;
}

function lovers_run(){
	global $session;
	require_once 'lib/inn_view.php';
	// Each page has its own name (maintenance task 61; until then the inn's): her name or his, or what the two of you are at.
	$man = $session['user']['sex'] == SEX_MALE;
	if (($_GET['op'] ?? null) === 'chat') {
		// Not as an array, which page_header() would format twice and lose a "%" in the name.
		if ($man) page_header("A Chat With %s", trim(full_sanitize(getsetting("bard", "`^Seth"))));
		else page_header("Gossip With %s", trim(full_sanitize(getsetting("barmaid", "`%Violet"))));
	} else {
		page_header("%s", trim(full_sanitize(get_partner())));
	}
    try {
        $op = \Resurrection\Http\Input::choice($_GET, 'op', ['flirt','chat'], 'flirt');
        if (array_diff(array_keys($_GET), ['module','op','act','c']) !== []) throw new InvalidArgumentException('Unexpected query.');
        if ($op === 'flirt') {
            if (isset($_GET['act'])) throw new InvalidArgumentException('Unexpected path.');
            // A try sent again gets the page its first press gave, before today's visit is found used.
            if ($_SERVER['REQUEST_METHOD'] === 'POST') resurrection_fight_form_again();
            // Today's visit used is not an error to show her or him for: the page says 1.1.2's line.
            $state = null;
            try {
                $state = lovers_state();
            } catch (DomainException $error) {
                if ($error->getMessage() !== LOVERS_SEEN) throw $error;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if ($state === null) lovers_late();
                $context = hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
                resurrection_shop_consume('lovers', $context, static function (): void {
                    if (resurrection_inn_own_token('lovers')) lovers_changed();
                });
                if (array_diff(array_keys($_POST), ['csrf_token','action_token','action','flirt']) !== []) throw new InvalidArgumentException('Unexpected form field.');
                // PHP collapses repeated scalar form keys; reject ambiguity before choosing an effect.
                $keys = [];
                foreach (explode('&', file_get_contents('php://input')) as $field) {
                    $key = urldecode(explode('=', $field, 2)[0]);
                    if (isset($keys[$key])) throw new InvalidArgumentException('Repeated form field.');
                    $keys[$key] = true;
                }
                $married = (int)$session['user']['marriedto'] === INT_MAX;
                \Resurrection\Http\Input::choice($_POST, 'action', [$married ? 'visit' : 'flirt'], '');
                $choice = null;
                if ($married) {
                    if (isset($_POST['flirt'])) throw new InvalidArgumentException('Married visit has no flirt choice.');
                } else {
                    $choice = \Resurrection\Http\Input::integer($_POST, 'flirt', 0, 1);
                    if ($choice < 1 || $choice > 7) throw new InvalidArgumentException('Invalid flirt choice.');
                }
                try {
                    $told = resurrection_player_mutation(function () use ($state, $choice) {
                        if (lovers_state(true) !== $state) throw new DomainException('Lovers state changed.');
                        return lovers_story($choice);
                    });
                } catch (DomainException $error) {
                    if ($error->getMessage() === LOVERS_SEEN) lovers_late();
                    if (in_array($error->getMessage(), ['Lovers state changed.', 'Player state changed. Reload before acting.'], true)) lovers_changed();
                    throw $error;
                }
                lovers_answer($choice, $told);
            } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
                if ($state === null) {
                    resurrection_inn_story([resurrection_shop_words("You think you had better not push your luck with %s`0 today.", [get_partner()])]);
                } else {
                    lovers_page();
                }
            } else {
                resurrection_require_post();
            }
        } else {
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') resurrection_require_post();
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') throw new InvalidArgumentException('Chat is read-only.');
            \Resurrection\Http\Input::choice($_GET, 'act', $session['user']['sex'] == SEX_MALE ? ['', 'armor', 'sports'] : ['', 'fat', 'gossip'], '');
            lovers_chat_page();
        }
    } catch (InvalidArgumentException $error) {
        lovers_refuse(400, 'Invalid Lovers action. Nothing was changed.');
    } catch (DomainException $error) {
        lovers_refuse(409, 'Lovers is unavailable. Nothing was changed.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); lovers_refuse(500, 'Lovers interaction was not completed. Nothing was changed.');
    }
	// One way out, the inn.
	addnav("Return");
	addnav("I?Return to the Inn","inn.php");
	page_footer();
}

/**
 * The seven tries' numbers, the same for both of them, in one table: the charm each asks (the roll is between the player's
 * charm and it, and at it or over always wins; the last is a plain comparison), the charm at which it stops giving a point,
 * the charm below which a no costs one (0: a no costs none; a number no player reaches: any charm above 0), and the forest
 * fights it costs: a number for a yes, or 'all' where a no ends the day's.
 *
 * @return array<int, array{asks: int, cap: int, below: int, fights: int|string}>
 */
function lovers_tries(): array {
	return [
		1 => ['asks'=>2,  'cap'=>4,  'below'=>0,           'fights'=>0],
		2 => ['asks'=>4,  'cap'=>7,  'below'=>0,           'fights'=>0],
		3 => ['asks'=>7,  'cap'=>11, 'below'=>0,           'fights'=>0],
		4 => ['asks'=>11, 'cap'=>14, 'below'=>10,          'fights'=>0],
		5 => ['asks'=>14, 'cap'=>18, 'below'=>13,          'fights'=>0],
		6 => ['asks'=>18, 'cap'=>25, 'below'=>PHP_INT_MAX, 'fights'=>2],
		7 => ['asks'=>22, 'cap'=>0,  'below'=>0,           'fights'=>'all'],
	];
}

/**
 * The line under a try's button: what it can cost, from the table, the same for every player. Translated plain text.
 *
 * @param array{asks: int, cap: int, below: int, fights: int|string} $try lovers_tries()'s
 */
function lovers_try_cost(array $try): string {
	if ($try['fights'] === 'all') return (string)translate_inline("A no ends your day's fights");
	if ($try['fights'] > 0) return resurrection_shop_format('Costs %s fights, or charm', [number_format($try['fights'])]);
	if ($try['below'] > 0) return (string)translate_inline('Can cost you charm');
	return (string)translate_inline('Nothing to lose');
}

/** Each try by its number, as its button and its answer's headline say it, translated. @return array<int, string> */
function lovers_labels(): array {
	global $session;
	$said = $session['user']['sex'] == SEX_MALE
		? [1=>"Wink", 2=>"Kiss Her Hand", 3=>"Peck Her on the Lips", 4=>"Sit Her on Your Lap", 5=>"Grab Her Backside", 6=>"Carry Her Upstairs", 7=>"Marry Her"]
		: [1=>"Wink", 2=>"Flutter Eyelashes", 3=>"Drop Hanky", 4=>"Ask Him to Buy You a Drink", 5=>"Kiss Him Soundly", 6=>"Completely Seduce Him", 7=>"Marry Him"];
	return array_map(static fn (string $label): string => (string)translate_inline($label), $said);
}

/**
 * Her page or his, before today's visit: married, the question, one button and what it can cost; else the seven tries, a
 * line for what they are, and 1.1.2's story (his page had none).
 */
function lovers_page(): void {
	global $session;
	$url = 'runmodule.php?module=lovers&op=flirt';
	$partner = get_partner();
	$man = $session['user']['sex'] == SEX_MALE;
	$context = static fn (): string => hash('sha256', json_encode(lovers_state(), JSON_THROW_ON_ERROR));
	if ((int)$session['user']['marriedto'] === INT_MAX) {
		rawoutput('<p class="rz-lead">' . resurrection_plain_text(resurrection_shop_words('Spend some time with %s`0?', [$partner])) . '</p>');
		rawoutput('<div class="rz-inn-visit">' . resurrection_template_part('next', ['ways' => resurrection_inn_try($url, null, (string)translate_inline('Visit'),
			(string)translate_inline('Can cost you charm'), $context)]) . '</div>');
		return;
	}
	rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline($man ? 'She has a moment. You can try once a day.' : 'He has a moment. You can try once a day.')) . '</p>');
	$labels = lovers_labels();
	$buttons = '';
	foreach (lovers_tries() as $choice => $try) $buttons .= resurrection_inn_try($url, $choice, $labels[$choice], lovers_try_cost($try), $context);
	rawoutput('<div class="rz-inn-choices rz-inn-tries">' . resurrection_template_part('next', ['ways' => $buttons]) . '</div>');
	rawoutput('<p class="rz-hint rz-inn-rule">' . resurrection_plain_text(translate_inline($man ? 'Each one asks for more charm than the one before. Win her smile and you gain some.'
		: 'Each one asks for more charm than the one before. Win his smile and you gain some.')) . '</p>');
	if ($man) resurrection_inn_story([
		resurrection_shop_words("You stare dreamily across the room at %s`0, who leans across a table to serve a patron a drink.", [$partner]),
		resurrection_shop_words("In doing so, she shows perhaps a bit more skin than is necessary, but you don't feel the need to object."),
	]);
}

/**
 * What became of a try or a visit, at the top: its own name, the words whole, then each thing it brought or cost as a number
 * with 1.1.2's line under it, and under the box that today's visit is used.
 *
 * @param array{won: bool, words: list<string>, charm: string|null, tired: string|null, charmed: int, fought: int} $told
 */
function lovers_answer(?int $choice, array $told): void {
	$words = $told['words'];
	$gains = [];
	if ($told['charm'] !== null) $gains[] = ['new', ($told['charmed'] > 0 ? '+' : '') . number_format($told['charmed']), trim(full_sanitize($told['charm']))];
	if ($told['tired'] !== null) {
		// The line stands under its number; with no fight to lose it stays with the words.
		if ($told['fought'] > 0) $gains[] = ['turns', '-' . number_format($told['fought']), trim(full_sanitize($told['tired']))];
		else $words[] = $told['tired'];
	}
	resurrection_shop_answer($choice === null ? (string)translate_inline('Visit') : lovers_labels()[$choice], [implode("\n", $words)], $gains, !$told['won']);
	rawoutput('<p class="rz-hint">' . resurrection_plain_text(resurrection_shop_words("You think you had better not push your luck with %s`0 today.", [get_partner()])) . '</p>');
}

/** A chat: what was said at the top, the two things to ask under it, and on the first page 1.1.2's story. A GET; nothing changes. */
function lovers_chat_page(): void {
	global $session;
	$act = (string)httpget('act');
	if ($session['user']['sex'] == SEX_MALE) {
		require_once('modules/lovers/lovers_chat_seth.php');
		$said = lovers_chat_seth();
		$questions = ['armor' => [['Ask About Your Manliness'], 'He says what he thinks'], 'sports' => [['Discuss Sports'], '']];
	} else {
		require_once('modules/lovers/lovers_chat_violet.php');
		$said = lovers_chat_violet();
		$questions = ['gossip' => [['Gossip'], ''], 'fat' => [['Ask If Your %s Makes You Look Fat', $session['user']['armor']], 'She says what she thinks']];
	}
	if ($act !== '') {
		$asked = count($questions[$act][0]) > 1 ? (string)sprintf_translate(...$questions[$act][0]) : (string)translate_inline($questions[$act][0][0]);
		resurrection_shop_answer(trim(full_sanitize($asked)), [implode("\n", $said)]);
	}
	addnav("Chat");
	$notes = [];
	foreach ($questions as $ask => [$label, $note]) {
		$url = 'runmodule.php?module=lovers&op=chat&act=' . $ask;
		addnav(count($label) > 1 ? $label : $label[0], $url);
		if ($note !== '') $notes[$url] = (string)translate_inline($note);
	}
	rawoutput(resurrection_inn_choices('Chat', $notes));
	if ($act === '') resurrection_inn_story($said);
}

/**
 * One try, or the married visit, on the locked account: her lines or his, and what it did to charm and forest fights.
 *
 * @return array{won: bool, words: list<string>, charm: string|null, tired: string|null, charmed: int, fought: int}
 */
function lovers_story(?int $choice): array {
	global $session;
	$charm = (int)$session['user']['charm'];
	$turns = (int)$session['user']['turns'];
	if ($session['user']['sex'] == SEX_MALE) {
		require_once('modules/lovers/lovers_violet.php');
		$told = lovers_violet($choice);
	} else {
		require_once('modules/lovers/lovers_seth.php');
		$told = lovers_seth($choice);
	}
	return $told + ['charmed' => (int)$session['user']['charm'] - $charm, 'fought' => $turns - (int)$session['user']['turns']];
}

/** A press that came too late: today's visit is used (1.1.2's line), 409, nothing changed, the way back to her or him. */
function lovers_late(): never {
	lovers_back(resurrection_shop_words("You think you had better not push your luck with %s`0 today.", [get_partner()]));
}

/** A press refused because the player changed since the page was drawn: 409, nothing changed, the way back to her or him. */
function lovers_changed(): never {
	lovers_back((string)translate_inline('Your situation changed. Return to the inn and ask again.', 'inn'));
}

/** $line on the small page, with 409 and the way back to where the player was; the Shades for the dead. */
function lovers_back(string $line): never {
	global $session;
	$partner = trim(full_sanitize(get_partner()));
	resurrection_shop_refuse(str_replace('%', '%%', $partner), [$line],
		!empty($session['user']['alive']) ? [resurrection_shop_format('Return to %s', [$partner]), 'runmodule.php?module=lovers&op=flirt'] : null);
}

/**
 * A refused visit in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * the inn the lovers live in (inn.php); not the flirt page, whose GET checks the same state and would refuse it again.
 * The Shades for the dead.
 */
function lovers_refuse(int $status, string $message): never {
    require_once 'lib/inn_economy.php';
    resurrection_inn_refuse($status, $message);
}

function lovers_getbuff(){
	global $session;
	$partner = get_partner();
	$buff = array(
		"name"=>"`!Lover's Protection",
		"rounds"=>60,
		"wearoff"=>
		array("`!You miss %s`!.`0",$partner),
		"defmod"=>1.2,
		"roundmsg"=>"Your lover inspires you to keep safe!",
		"schema"=>"module-lovers",
	);
	return $buff;
}
/** Read business state without creating the default preference on GET. */
function lovers_state(bool $lock = false): array {
    global $session;
    $user = $session['user'];
    if (empty($session['loggedin']) || empty($user['acctid']) || (int)$user['alive'] !== 1 ||
        (int)$user['hitpoints'] <= 0 || $user['specialinc'] !== '') throw new DomainException('Ineligible player.');
    $suffix = $lock ? ' FOR UPDATE' : '';
    $module = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=?' . $suffix, true, ['lovers']);
    if (count($module) !== 1 || (int)$module[0]['active'] !== 1) throw new DomainException('Inactive module.');
    $rows = db_query('SELECT value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND setting=? AND userid=?' . $suffix,
        true, ['lovers','seenlover',(int)$user['acctid']]);
    $seen = count($rows) === 0 ? '0' : (string)$rows[0]['value'];
    if ($seen !== '0') throw new DomainException(LOVERS_SEEN);
    $state = [];
    foreach (['acctid','lasthit','sex','marriedto','charm','turns','alive','hitpoints','specialinc','location','bufflist'] as $key) {
        $state[$key] = (string)$user[$key];
    }
    $state['seenlover'] = $seen;
    return $state;
}
