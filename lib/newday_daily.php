<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/mountname.php';
require_once __DIR__ . '/../src/Game/NewDayState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/TransmutationState.php';
require_once __DIR__ . '/../src/Game/Expression.php';
use Resurrection\Game\NewDayState;

/** The bundled specialties and their modules. */
const RESURRECTION_SPECIALTY_MODULES = ['DA' => 'specialtydarkarts', 'MP' => 'specialtymysticpower', 'TS' => 'specialtythiefskills'];

/**
 * The way out of a refusal on newday.php (Phase 6 task 27, no dead ends): back to the new day (its GET shows the
 * question or form the player is at: Dragon Points, race, specialty, the new day; with resurrection=true, Ramius's), or
 * null (the village; the Shades for the dead) when the new day's own stored-state checks refuse, so that its page would
 * refuse again.
 * @return array{0: string, 1: string}|null
 */
function resurrection_newday_way(): ?array {
    global $session;
    if (empty($session['loggedin'])) return null;
    try {
        $unspent = function_exists('resurrection_dragon_point_state') ? resurrection_dragon_point_state() : 0;
        // With points still to spend, the new day's page is theirs, whatever else is chosen (maintenance task 63).
        if ($unspent === 0 && $session['user']['race'] && $session['user']['race'] !== RACE_UNKNOWN && $session['user']['specialty'] !== '' &&
            function_exists('resurrection_dragon_point_state')) resurrection_newday_validate();
    } catch (Throwable) { return null; }
    return ['Return to the new day', 'newday.php' . (httpget('resurrection') === 'true' ? '?resurrection=true' : '')];
}

/** A refusal on newday.php in the game's frame (Phase 6 task 27): the same status and message, with the way out. */
function resurrection_newday_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'Not Now', $message, resurrection_newday_way());
}

/**
 * Spend the New Day form's one-use token: resurrection_consume_action(), with the way back to the new day in the refusal,
 * so that a second press of Begin Your Day leads to the day the first one began (Maintenance task 51).
 */
function resurrection_newday_consume(string $context): void {
    resurrection_require_post();
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, 'normal-newday', $context, $_POST['action_token'] ?? null);
    } catch (DomainException) {
        resurrection_refuse_action(409, 'Expired or repeated action.', resurrection_newday_way());
    }
}

/** Read authoritative sources afresh; never invoke gameplay hooks while issuing a form.
 * @return array<string,mixed>
 */
function resurrection_newday_sources(bool $lock = false): array {
    global $session, $settings, $playermount;
    $suffix = $lock ? ' FOR UPDATE' : '';
    $modules = db_query('SELECT modulename,active FROM '.db_prefix('modules').' ORDER BY modulename'.$suffix);
    $rows = db_query('SELECT setting,value FROM '.db_prefix('settings').' ORDER BY setting'.$suffix);
    $settings = array_column($rows, 'value', 'setting');
    $defaults = ['turns'=>10,'mininterest'=>1,'maxinterest'=>10,'fightsforinterest'=>4,'maxgoldforinterest'=>100000,
        'pvpday'=>3,'gravefightsperday'=>10,'specialtybonus'=>1,'gameoffsetseconds'=>0,'daysperday'=>4,
        'villagename'=>LOCATION_FIELDS,'bard'=>'`^Seth','barmaid'=>'`%Violet',
        'game_epoch'=>gmdate('Y-m-d 00:00:00 O', strtotime('-30 days'))];
    $material = array_intersect_key($settings, $defaults) + $defaults;
    foreach (['turns','fightsforinterest','maxgoldforinterest','pvpday','gravefightsperday','specialtybonus'] as $key) {
        NewDayState::integer($material[$key]);
    }
    NewDayState::integer($material['gameoffsetseconds'], -2147483648, 2147483647);
    NewDayState::integer($material['daysperday'], 1, 86400);
    if (!is_string($material['game_epoch']) || strtotime($material['game_epoch']) === false) throw new DomainException('Invalid game epoch.');
    NewDayState::rate($material['mininterest']); NewDayState::rate($material['maxinterest']);
    // Missing defaults remain request-local on GET and stable across the locked read.
    $settings += $defaults;
    $hooks = db_query('SELECT h.modulename,h.location,h.`function`,h.whenactive,h.priority FROM '.db_prefix('module_hooks').' h '.
        'INNER JOIN '.db_prefix('modules').' m ON m.modulename=h.modulename WHERE m.active=1 '.
        "AND h.location IN ('newday','pre-newday','newday-intercept') ORDER BY h.priority,h.modulename,h.location".$suffix);
    foreach (['newday','pre-newday','newday-intercept'] as $hook) $GLOBALS['modulehook_queries'][$hook] = [];
    foreach ($hooks as $hook) {
        if (!is_file(__DIR__.'/../modules/'.$hook['modulename'].'.php')) throw new DomainException('Missing active hook source.');
        $GLOBALS['modulehook_queries'][$hook['location']][] = $hook;
    }
    $GLOBALS['injected_modules'] = [[], []];
    $moduleSettings = db_query('SELECT modulename,setting,value FROM '.db_prefix('module_settings').' ORDER BY modulename,setting'.$suffix);
    $prefs = db_query('SELECT modulename,setting,value FROM '.db_prefix('module_userprefs').' WHERE userid=? ORDER BY modulename,setting'.$suffix, true, [(int)$session['user']['acctid']]);
    foreach ($prefs as $pref) {
        if ((in_array($pref['modulename'], ['specialtydarkarts','specialtymysticpower','specialtythiefskills'], true) && in_array($pref['setting'], ['skill','uses'], true)) ||
            ($pref['modulename'] === 'drinks' && $pref['setting'] === 'drunkeness')) NewDayState::integer($pref['value'], 0, 999999999);
    }
    foreach ($moduleSettings as $setting) {
        if ($setting['modulename'] === 'racehuman' && $setting['setting'] === 'bonus') NewDayState::integer($setting['value']);
    }
    $GLOBALS['module_settings'] = []; $GLOBALS['module_prefs'] = [];
    $mountId = NewDayState::integer($session['user']['hashorse']);
    $named = $playermount;
    $playermount = [];
    if ($mountId) {
        $mounts = db_query('SELECT * FROM '.db_prefix('mounts').' WHERE mountid=?'.$suffix, true, [$mountId]);
        if (count($mounts) !== 1) throw new DomainException('Missing owned mount.');
        $playermount = $mounts[0];
        NewDayState::integer($playermount['mountforestfights'], -2147483648, 2147483647);
        \Resurrection\Game\BuffState::mount(\Resurrection\Security\ScalarState::read($playermount['mountbuff']), $session['user']);
    }
    $mountContext = $playermount;
    if ($mountId) $mountContext['mountbuff'] = \Resurrection\Security\ScalarState::read($playermount['mountbuff']);
    // The name a module gave the mount as the page began, on the row just read (maintenance task 87): the token above compares
    // the row as it is stored.
    $playermount = resurrection_mount_name_kept($playermount, $named);
    return ['settings'=>$material,'modules'=>$modules,'hooks'=>$hooks,'moduleSettings'=>$moduleSettings,'prefs'=>$prefs,'mount'=>$mountContext];
}

/** Validate account and effect authority before display calculation or mutation. */
function resurrection_newday_validate(): void {
    global $session, $baseaccount, $companions;
    if (resurrection_dragon_point_state() !== 0 || !$session['user']['race'] || $session['user']['race'] === RACE_UNKNOWN ||
        $session['user']['specialty'] === '') throw new DomainException('Incomplete onboarding.');
    if (!in_array($session['user']['race'], ['Human','Elf','Dwarf','Troll'], true) ||
        !in_array($session['user']['specialty'], ['DA','MP','TS'], true)) throw new DomainException('Invalid bundled identity.');
    foreach (['acctid','age','resurrections','dragonkills','turns','playerfights','transferredtoday','amountouttoday',
        'soulpoints','gravefights','seenmaster','maxhitpoints','charm','marriedto'] as $key) NewDayState::integer($session['user'][$key]);
    NewDayState::integer($session['user']['level'], 1, 1000000);
    NewDayState::integer($session['user']['hitpoints'], -2147483648, 2147483647);
    NewDayState::integer($session['user']['goldinbank'], -2147483648, 2147483647);
    if (!in_array($session['user']['alive'], [true,false,0,1,'0','1'], true)) throw new DomainException('Invalid life state.');
    foreach (['seendragon','boughtroomtoday'] as $key) NewDayState::integer($session['user'][$key], 0, 1);
    NewDayState::integer($session['user']['fedmount'], 0, 255);
    if (!array_key_exists('lastnewday', $baseaccount) || !is_string($baseaccount['lastnewday']) ||
        ($baseaccount['lastnewday'] !== '' && !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $baseaccount['lastnewday']))) throw new DomainException('Invalid daily marker.');
    if ($baseaccount['lastnewday'] !== '') {
        [$year,$month,$day] = array_map('intval', explode('-', $baseaccount['lastnewday']));
        if (!checkdate($month,$day,$year)) throw new DomainException('Invalid daily marker date.');
    }
    \Resurrection\Game\BuffState::read($baseaccount['bufflist'], $session['user']);
    \Resurrection\Game\CompanionState::collection($companions);
}

/** @param array<string,mixed> $sources */
function resurrection_newday_context(array $sources): string {
    global $baseaccount;
    $state = $baseaccount;
    // No authversion: it changes on every sign-in, and badnav.php replays a page kept before one after it (Phase 6 task 9).
    foreach (['password','laston','gentime','gentimecount','gensize','allowednavs','restorepage','lastip','uniqueid','authversion'] as $key) unset($state[$key]);
    foreach (['bufflist','companions','dragonpoints','prefs'] as $key) $state[$key] = \Resurrection\Security\ScalarState::read($state[$key]);
    return hash('sha256', json_encode(NewDayState::canonical([$state,$sources,gmdate('Y-m-d',gametime())]), JSON_THROW_ON_ERROR));
}

function resurrection_newday_eligible(): bool {
    global $baseaccount;
    $today = gmdate('Y-m-d',gametime());
    // Durable marker is primary; lasthit bootstraps older/newly created accounts.
    if ($baseaccount['lastnewday'] !== '') return $baseaccount['lastnewday'] !== $today;
    return is_new_day();
}

/**
 * Whether a master fight is stored, as the challenge stored it, with seenmaster set (Phase 6 task 26, R12). 1.1.2's new
 * day reset seenmaster whatever was stored; training accepts a stored master fight only while seenmaster is set (the
 * challenge sets both in one transaction), so a fight kept across the rollover became a 409 with no way out. While one
 * is stored the new day leaves seenmaster as it is: the kept fight is the day's challenge, played to its end, and a
 * victory resets it as before (multimaster). Any other value is not a master fight, and the day resets it as 1.1.2's did.
 */
function resurrection_newday_master_fight_kept(): bool {
    global $session;
    if ((int)$session['user']['seenmaster'] !== 1) return false;
    $state = resurrection_newday_stored_fight();
    return $state !== null && is_array($state['options'] ?? null) && ($state['options']['type'] ?? null) === 'train';
}

/**
 * What the player has stored as a fight, or null when nothing is stored or it can't be read.
 * @return array<mixed>|null
 */
function resurrection_newday_stored_fight(): ?array {
    global $session;
    if ($session['user']['badguy'] === '') return null;
    try { $state = \Resurrection\Security\ScalarState::read($session['user']['badguy']); }
    catch (Throwable) { return null; }
    return is_array($state) ? $state : null;
}

/**
 * End a stored fight that can't go on (maintenance task 90), and say whether one was: it shut its player out of every other
 * fight until staff used Repair. The rule is Repair's, on the player as they are now. A slain Dragon whose kill waits to be
 * recorded (dragonVictory) is no fight to end, and is left whatever the rule says of it. The log gets the rule's reason,
 * never what was stored.
 */
function resurrection_newday_end_stored_fight(): bool {
    global $session;
    if ($session['user']['badguy'] === '') return false;
    $state = resurrection_newday_stored_fight();
    if ($state !== null && array_key_exists('dragonVictory', $state)) return false;
    require_once __DIR__ . '/stored_state_repair.php';
    // The session holds the Dragon Points as a list; the rule reads the row as it is stored.
    $player = ['dragonpoints' => \Resurrection\Game\DragonPointState::encode($session['user']['dragonpoints'])] + $session['user'];
    $reason = resurrection_repair_failure('badguy', $player);
    if ($reason === null) return false;
    $session['user']['badguy'] = '';
    debuglog('The new day ended a stored fight that could not go on: ' . $reason);
    return true;
}

// ---------------------------------------------------------------------------------------------------------------------
// What a choice or a day printed, kept for the page after it (Maintenance task 51): $_SESSION['newday_page'], for one
// account and one game day, replaced by the next. It is never a reason to do anything, only something to show, and a
// page without it still works.
// ---------------------------------------------------------------------------------------------------------------------

/** The page's output so far, whole: every tag a color code left open is closed, and the page's output starts again empty. */
function resurrection_day_take(): string {
    global $output, $nestedtags;
    $html = (string)$output;
    foreach (['font' => 'span', 'b' => 'b', 'i' => 'i', 'h' => 'em', 'div' => 'div', '<' => 'div', '>' => 'div'] as $key => $tag) {
        if (!empty($nestedtags[$key])) $html .= "</$tag>";
    }
    $nestedtags = [];
    $output = '';
    return $html;
}

/**
 * What $print printed, as output() encoded it. The page's own output is as it was afterwards, also when $print throws.
 *
 * @param callable(): mixed $print
 */
function resurrection_day_printed(callable $print): string {
    global $output, $nestedtags;
    [$before, $open] = [$output, $nestedtags];
    [$output, $nestedtags] = ['', []];
    try {
        $print();
        return resurrection_day_take();
    } finally {
        [$output, $nestedtags] = [$before, $open];
    }
}

/** A printed text without the line breaks around it; the ones inside it stay. */
function resurrection_day_trim(string $html): string {
    return (string)preg_replace('#\A(?:\s|<br>)+|(?:\s|<br>)+\z#', '', $html);
}

/**
 * Keep $page for the player's next page of newday.php, bound to this account, this game day and where the character
 * stands. It replaces what was kept.
 *
 * @param array<string, mixed> $page
 */
function resurrection_day_keep(array $page): void {
    $_SESSION['newday_page'] = $page + resurrection_day_binding();
}

/** @return array<string, string> */
function resurrection_day_binding(): array {
    global $session;
    $bound = ['day' => gmdate('Y-m-d', gametime())];
    foreach (['acctid', 'race', 'specialty', 'dragonkills', 'age'] as $key) $bound[$key] = (string)$session['user'][$key];
    return $bound;
}

/**
 * What is kept for this account on this game day, or null. Anything else is forgotten.
 *
 * @return array<string, mixed>|null
 */
function resurrection_day_kept(): ?array {
    $kept = $_SESSION['newday_page'] ?? null;
    if (!is_array($kept)) return null;
    foreach (resurrection_day_binding() as $key => $value) {
        if (($kept[$key] ?? null) === $value) continue;
        unset($_SESSION['newday_page']);
        return null;
    }
    return $kept;
}

/**
 * The choice kept for the next page: which question it answered, what was chosen and the words its hook printed.
 *
 * @return array{question: string, value: string, words: string}|null
 */
function resurrection_day_choice(): ?array {
    $kept = resurrection_day_kept();
    return isset($kept['choice']) && !isset($kept['turnstoday']) ? $kept['choice'] : null;
}

/** Keep a choice's words for the next page, whichever it is; one that printed nothing leaves nothing kept. */
function resurrection_day_keep_choice(string $question, string $value, string $words): void {
    $words = resurrection_day_trim($words);
    unset($_SESSION['newday_page']);
    if ($words !== '') resurrection_day_keep(['choice' => ['question' => $question, 'value' => $value, 'words' => $words]]);
}

/** The answer to a good choice and to a begun day: a 303 to newday.php, with resurrection=true where the request had it. */
function resurrection_day_next(): never {
    resurrection_day_stay();
    resurrection_done_go('newday.php' . (httpget('resurrection') === 'true' ? '?resurrection=true' : ''));
}

/** The page may be opened again: a reload, and its own form once more. */
function resurrection_day_stay(): void {
    $ramius = httpget('resurrection') === 'true';
    addnav('', 'newday.php' . ($ramius ? '?resurrection=true' : ''));
    addnav('', 'newday.php?continue=1' . ($ramius ? '&resurrection=true' : ''));
}

/**
 * Draw one of lib/newday_page.php's pages (resurrection_day_<page>_page()), which ends the request. Loaded only here, so
 * that a request that answers with a redirect draws nothing.
 */
function resurrection_newday_show(string $page, mixed ...$with): never {
    require_once __DIR__ . '/newday_page.php';
    ('resurrection_day_' . $page . '_page')(...$with);
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The day.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Begin the due day: the one path, for Begin Your Day and for the choice that leaves nothing more to choose. The caller
 * has spent a one-use token in this request and worked out $context from resurrection_newday_sources(); everything is
 * read again and compared under the locks, in the day's own transaction. What the day printed is kept for its page.
 */
function resurrection_newday_begin(string $context): void {
    global $session;
    $choice = resurrection_day_choice();
    $day = [];
    resurrection_day_printed(function () use ($context, &$day): void {
        resurrection_player_mutation(function () use ($context, &$day): void {
            global $session, $baseaccount, $playermount;
            $sources = resurrection_newday_sources(true);
            resurrection_newday_validate();
            if (!resurrection_newday_eligible() || resurrection_newday_context($sources) !== $context) throw new DomainException('Daily state changed.');
            $today = gmdate('Y-m-d', gametime());
            $turnsperday = NewDayState::integer(getsetting('turns',10));
            $mininterest = NewDayState::rate(getsetting('mininterest',1))/100 + 1;
            $maxinterest = NewDayState::rate(getsetting('maxinterest',10))/100 + 1;
            $dailypvpfights = NewDayState::integer(getsetting('pvpday',3));
            modulehook('newday-intercept', []);
            $day['before'] = resurrection_day_take();
            require __DIR__ . '/newday_daily_outcomes.php';
            $day['story'] = resurrection_day_take();
            restore_buff_fields();
            resurrection_newday_validate();
            $session['user']['lastnewday'] = $today;
            if (gmdate('Y-m-d', gametime()) !== $today) throw new DomainException('Game day changed during reset.');
            $day += resurrection_newday_numbers();
        });
    });
    resurrection_day_keep($day + ['choice' => $choice, 'first' => (int)$session['user']['dragonkills'] === 0 && (int)$session['user']['age'] === 1]);
}

/**
 * What the day's page says of the character once the day and its modules are done, beside what
 * lib/newday_daily_outcomes.php put in $day itself. Reads only.
 *
 * @return array<string, mixed>
 */
function resurrection_newday_numbers(): array {
    global $session;
    $user = $session['user'];
    $module = RESURRECTION_SPECIALTY_MODULES[$user['specialty']];
    return ['turns' => (int)$user['turns'], 'hitpoints' => (int)$user['hitpoints'], 'maxhitpoints' => (int)$user['maxhitpoints'],
        'spirits' => (int)$user['spirits'], 'specialty' => (string)$user['specialty'],
        'uses' => is_module_active($module) ? (int)get_module_pref('uses', $module) : null];
}

/**
 * After a good choice of a race or a specialty, which has committed in its own transaction: keep the words its hook
 * printed, begin the day when nothing more is to be chosen and one is due, and go to newday.php. The choice's one-use
 * token, spent in this same request, is what authorizes the day, which runs in its own transaction with every check of
 * its own. A day that cannot begin leaves the choice as it is and writes nothing: the page is A New Day Awaits. Ramius's
 * resurrection (resurrection=true) goes on to his own form.
 */
function resurrection_newday_after_choice(string $question, string $value, string $words): never {
    global $session, $baseaccount;
    resurrection_day_keep_choice($question, $value, $words);
    if (httpget('resurrection') !== 'true' && $session['user']['specialty'] !== '' && $session['user']['race'] && $session['user']['race'] !== RACE_UNKNOWN) {
        if (!defined('RESURRECTION_NEWDAY_PRESENTATION')) define('RESURRECTION_NEWDAY_PRESENTATION', true);
        // common.php makes alive a boolean, and the choice's commit handed it on; the day compares the account with its
        // stored row, where it is 0 or 1.
        $baseaccount = array_map(static fn (mixed $stored): mixed => is_bool($stored) ? (int)$stored : $stored, $baseaccount);
        tlschema('newday');
        try {
            resurrection_newday_validate();
            if (resurrection_newday_eligible()) resurrection_newday_begin(resurrection_newday_context(resurrection_newday_sources()));
        } catch (DomainException | InvalidArgumentException) {
            // The day's own checks refuse it now; its page says so, or offers it again.
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
        }
        tlschema();
    }
    resurrection_day_next();
}

function resurrection_newday_daily(): never {
    define('RESURRECTION_NEWDAY_PRESENTATION', true);
    tlschema('newday');
    try {
        resurrection_newday_validate();
        $sources = resurrection_newday_sources();
        $context = resurrection_newday_context($sources);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            resurrection_newday_consume($context);
            if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') throw new InvalidArgumentException('Invalid encoding.');
            \Resurrection\Game\DragonPointState::transport((string)file_get_contents('php://input'), $_POST);
            if (array_diff(array_keys($_POST), ['csrf_token','action_token','newday']) !== [] || ($_POST['newday'] ?? null) !== 'normal' ||
                array_diff(array_keys($_GET), ['continue','c']) !== []) throw new InvalidArgumentException('Invalid daily form.');
            resurrection_newday_begin($context);
        } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            resurrection_newday_refuse(405, 'Use a New Day form.');
        } elseif (resurrection_newday_eligible()) {
            resurrection_newday_show('waiting', resurrection_action_fields('normal-newday', $context) . '<input type="hidden" name="newday" value="normal">');
        } else {
            resurrection_newday_show('begun');
        }
    } catch (InvalidArgumentException $error) {
        resurrection_newday_refuse(400, 'Invalid New Day form. Nothing was changed.');
    } catch (DomainException $error) {
        resurrection_newday_refuse(409, 'New Day is unavailable. Nothing was changed.');
    } catch (Throwable $error) {
        \Resurrection\Http\FailureLog::record($error); resurrection_newday_refuse(500, 'New Day was not completed. Nothing was changed.');
    }
    // Outside the try: the day has begun, and nothing after it may say that it has not.
    resurrection_day_next();
}
