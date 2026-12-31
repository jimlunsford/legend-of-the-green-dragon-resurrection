<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The user editor's repair path (`user.php?op=repair`, SU_EDIT_USERS) for an account locked out by stored state that
 * fails its schema.
 *
 * Six stored values can stop a player: the preferences, the buff list (with its potion entry), the companions and
 * the Dragon Point history are checked on every page, the return page with the navigation, and a stored fight by the
 * route that continues it. Each is judged by the schema the game already applies; this file adds no rule of its own.
 * Only a value that fails is shown, and each has one fixed repair, written in one locked transaction with a debug log
 * line naming the field and the administrator. Nothing else on the account changes.
 */
require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/debuglog.php';
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';
require_once __DIR__ . '/../src/Security/PvpState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/DragonPointState.php';
require_once __DIR__ . '/../src/Game/TransmutationState.php';
require_once __DIR__ . '/../src/Game/ForestCombatState.php';
require_once __DIR__ . '/../src/Game/DragonCombatState.php';

use Resurrection\Game\BuffState;
use Resurrection\Game\CompanionState;
use Resurrection\Game\DragonPointState;
use Resurrection\Security\NavigationState;
use Resurrection\Security\PreferenceState;
use Resurrection\Security\ScalarState;

/** The stored values the repair path judges, in display order, with their labels and fixed repairs. */
const RESURRECTION_REPAIR_FIELDS = [
    'prefs' => ['Preferences', 'Reset the preferences to the defaults, as a new account has them.'],
    'bufflist' => ['Buff list', 'Empty the buff list.'],
    'companions' => ['Companions', 'Empty the companion list.'],
    'restorepage' => ['Return page', 'Set the return page to the village.'],
    'badguy' => ['Stored fight', 'Clear the stored fight.'],
    'dragonpoints' => ['Dragon Point history', 'Rebuild the history so that every point already spent stays spent: each entry that can still be read is kept, and every other spend is recorded as hit points, which grant nothing the account does not already hold.'],
];

/**
 * What the page calls each of them and says its fix does (maintenance task 75). The words above stay as they are: they are the
 * debug log's.
 */
const RESURRECTION_REPAIR_WORDS = [
    'prefs' => ['What They Prefer', 'The fix sets it back to what a new account has.'],
    'bufflist' => ['What Helps Them in Fights', 'The fix empties it. They lose the help they had today.'],
    'companions' => ['Their Companions', 'The fix empties it. They lose the companions they had.'],
    'restorepage' => ['The Page They Come Back To', 'The fix makes it the village.'],
    'badguy' => ['The Fight They Were In', 'The fix clears it.'],
    'dragonpoints' => ['Their Dragon Points', 'The fix keeps every point spent. What can still be read stays, and the rest counts as hit points, which gives them nothing new.'],
];

/**
 * Whether a stored value fails its schema, by the check the game applies. Null when it passes, else the reason.
 * @param array<string,mixed> $row The account row as stored.
 */
function resurrection_repair_failure(string $field, array $row): ?string {
    try {
        match ($field) {
            'prefs' => PreferenceState::read($row['prefs']),
            'bufflist' => resurrection_repair_buffs($row),
            'companions' => CompanionState::read($row['companions']),
            'restorepage' => NavigationState::restorePage($row['restorepage']),
            'badguy' => resurrection_repair_fight($row),
            'dragonpoints' => DragonPointState::history($row['dragonpoints']),
        };
    } catch (DomainException | TypeError | ValueError $error) {
        // A type error is the route failing on the same value: the player is locked out just the same.
        return $error instanceof DomainException ? $error->getMessage() : 'The stored value cannot be read.';
    }
    return null;
}

/**
 * The failing values of an account, field => reason.
 * @param array<string,mixed> $row
 * @return array<string,string>
 */
function resurrection_repair_failures(array $row): array {
    $failures = [];
    foreach (array_keys(RESURRECTION_REPAIR_FIELDS) as $field) {
        $reason = resurrection_repair_failure($field, $row);
        if ($reason !== null) $failures[$field] = $reason;
    }
    return $failures;
}

/**
 * The session-load check of the buff list (lib/forcednavigation.php): the potion entry, then the list.
 * @param array<string,mixed> $row
 */
function resurrection_repair_buffs(array $row): void {
    $stored = in_array($row['bufflist'], [null, ''], true) ? [] : ScalarState::read($row['bufflist']);
    if (is_array($stored) && array_key_exists('transmute', $stored)) \Resurrection\Game\TransmutationState::read($stored['transmute']);
    BuffState::read($row['bufflist'], $row);
}

/**
 * A stored fight, judged by the route that continues it: the one its options name, a pre-envelope creature by the
 * Dragon (the only route that reads that shape), a pending Dragon victory by the Dragon's victory record. A fight no
 * route reads fails. Training and Graveyard fights also need the player state those routes check them against.
 * @param array<string,mixed> $row
 */
function resurrection_repair_fight(array $row): void {
    $stored = $row['badguy'];
    if ($stored === null || $stored === '') return;
    $state = ScalarState::read($stored);
    if (!is_array($state)) throw new DomainException('The stored fight cannot be read.');
    if (array_key_exists('dragonVictory', $state)) {
        \Resurrection\Game\DragonCombatState::victory($stored, DragonPointState::integer($row['dragonkills']));
        return;
    }
    $type = is_array($state['options'] ?? null) ? ($state['options']['type'] ?? null) : null;
    if ($type === null && isset($state['creaturename'])) $type = 'dragon';
    switch ($type) {
        case 'forest': \Resurrection\Game\ForestCombatState::read($stored); return;
        // The Cities road's fight (maintenance task 28): the forest's schema with the road's type, continued only while
        // Cities is on.
        case 'travel':
            if (!is_module_active('cities')) break;
            \Resurrection\Game\ForestCombatState::read($stored, 'travel');
            return;
        case 'dragon':
            \Resurrection\Game\DragonCombatState::read($stored);
            // The 15 is dragon.php's: resurrection_dragon_authority() (lib/dragon_combat.php) fights no Dragon below level 15.
            if ((int)$row['level'] < 15) throw new DomainException('The Green Dragon needs level 15.');
            return;
        case 'pvp': \Resurrection\Security\PvpState::read($stored, (int)$row['acctid']); return;
        case 'graveyard':
            require_once __DIR__ . '/graveyard_combat.php';
            resurrection_graveyard_torment($row);
            return;
        case 'train':
            require_once __DIR__ . '/training_combat.php';
            $player = $row;
            // Training sizes the master from the spent Dragon Points. While the history itself fails, the fight is
            // judged against the history its repair writes, which is what Training will see once it is repaired.
            try { $player['dragonpoints'] = DragonPointState::history($row['dragonpoints']); }
            catch (DomainException $error) { $player['dragonpoints'] = resurrection_repair_dragon_points($row); }
            resurrection_training_fight($player, resurrection_training_masters($player));
            return;
    }
    throw new DomainException('No route continues this stored fight.');
}

/**
 * The repaired Dragon Point history. Every point the account has spent must stay spent: the New Day makes a player
 * spend each unspent point before anything else, and an empty history (1.1.2's reset) would let the player buy every
 * point again on top of the stats it already bought. What each lost spend bought is unknown, so it is recorded as
 * hit points: the Dragon kill carries maximum hit points over whole (10 plus the account's hit points above its level's
 * base), so an "hp" entry adds nothing at a kill, adds no forest fight, and adds nothing to a master's or the Dragon's
 * strength. A value that still reads as a list keeps its length and every valid entry; anything else becomes one spend
 * per Dragon kill.
 * @param array<string,mixed> $row
 * @return list<string>
 */
function resurrection_repair_dragon_points(array $row): array {
    $stored = ScalarState::read($row['dragonpoints']);
    if (is_array($stored)) {
        $points = [];
        foreach ($stored as $point) {
            $points[] = is_string($point) && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $point) ? $point : 'hp';
        }
        return $points;
    }
    return array_fill(0, DragonPointState::integer($row['dragonkills']), 'hp');
}

/**
 * The fixed repair of a field, as stored.
 * @param array<string,mixed> $row
 */
function resurrection_repair_value(string $field, array $row): string {
    return match ($field) {
        'prefs' => PreferenceState::encode([]),
        'bufflist' => BuffState::encode([], $row),
        'companions' => CompanionState::encode([]),
        'restorepage' => 'village.php',
        'badguy' => '',
        'dragonpoints' => DragonPointState::encode(resurrection_repair_dragon_points($row)),
    };
}

/** The account row, as stored. @return array<string,mixed>|null */
function resurrection_repair_account(int $userid, bool $lock = false): ?array {
    $rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=?' . ($lock ? ' FOR UPDATE' : ''), true, [$userid]);
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * A repair form is bound to the account, the field and the failing value it was shown with.
 * @param array<string,mixed> $row
 */
function resurrection_repair_context(array $row, string $field): string {
    $value = $row[$field] === null ? null : bin2hex((string)$row[$field]);
    return hash('sha256', json_encode(['repair', (string)$row['acctid'], $field, $value], JSON_THROW_ON_ERROR));
}

/** The repair page: an asking card for each value that fails, with what is stored, why it fails and its one fix. $done is what a fix just did. */
function resurrection_repair_page(int $userid, string $returnpetition, string $done = ''): void {
    require_once __DIR__ . '/account_page.php';
    require_once __DIR__ . '/what_happened.php';
    $row = resurrection_account_row_or_refuse($userid);
    resurrection_account_under($row, "Repair %s's Record", $returnpetition);
    if ($done !== '') resurrection_done_note($done);
    $failures = resurrection_repair_failures($row);
    if ($failures === []) {
        rawoutput(resurrection_staff_note(translate_inline('Nothing in this record is broken, so there is nothing to fix.')));
        return;
    }
    rawoutput(resurrection_staff_note(translate_inline("For an account that can't load. Each broken part has one fix, and it changes nothing else.")));
    $text = static fn (string $words): string => '<p>' . resurrection_admin_text(translate_inline($words)) . '</p>';
    foreach ($failures as $field => $reason) {
        [$label, $repair] = RESURRECTION_REPAIR_WORDS[$field];
        $url = "user.php?op=repair&userid=$userid&field=$field$returnpetition";
        $stored = (string)$row[$field];
        $shown = strlen($stored) > 4096 ? mb_strcut($stored, 0, 4096, 'UTF-8') . ' ...' : $stored;
        $card = "<section class='rz-ask rz-srepair' id='repair-$field' aria-labelledby='repair-$field-name'><h2 id='repair-$field-name'>" . resurrection_admin_text(translate_inline($label)) . '</h2>'
            . $text("It can't be read. This is what is stored:") . "<pre class='rz-sstored'>" . resurrection_admin_text($shown) . '</pre>'
            . "<p class='rz-hint'>" . resurrection_admin_text($reason) . '</p>';
        try { resurrection_repair_value($field, $row); }
        catch (DomainException $error) {
            rawoutput($card . $text("There is no fix for this one here: what it would be mended to doesn't fit where it is stored.") . '</section>');
            continue;
        }
        addnav('', $url);
        rawoutput($card . $text($repair) . '<form method="POST" action="' . resurrection_admin_text($url) . '" class="rz-askbar">'
            . resurrection_action_fields('user-repair-' . $userid . '-' . $field, resurrection_repair_context($row, $field))
            . '<button type="submit" class="' . resurrection_button_class(true) . '" aria-label="' . resurrection_admin_text(translate_inline('Fix It') . ': ' . translate_inline($label)) . '">' . resurrection_admin_text(translate_inline('Fix It')) . '</button></form></section>');
    }
    rawoutput(resurrection_staff_note(translate_inline('Everything else in the record is sound.')));
}

/**
 * Repair one failing value: POST with CSRF and the one-use intent for that account and value; locked, rechecked
 * (the value must be unchanged and still failing), written alone, and logged. The line that says so comes back.
 */
function resurrection_repair_field(int $userid, string $field, string $returnpetition = ''): string {
    global $session;
    require_once __DIR__ . '/user_editor.php';
    $way = ['Back to the Repair', "user.php?op=repair&userid=$userid$returnpetition"];
    try {
        if (!array_key_exists($field, RESURRECTION_REPAIR_FIELDS)) throw new InvalidArgumentException('Unknown field.');
        resurrection_admin_fields();
        $row = resurrection_repair_account($userid);
        if ($row === null) throw new OutOfBoundsException('Account not found.');
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the repair page', $error instanceof OutOfBoundsException ? RESURRECTION_ACCOUNTS_WAY : $way); }
    resurrection_user_editor_spend('user-repair-' . $userid . '-' . $field, resurrection_repair_context($row, $field), $way);
    try {
        resurrection_admin_mutation(function () use ($userid, $field, $row): void {
            global $session, $companions;
            $locked = resurrection_repair_account($userid, true);
            if ($locked === null || resurrection_repair_context($locked, $field) !== resurrection_repair_context($row, $field)) throw new DomainException('Value changed.');
            // A value that passes its check is never "repaired".
            if (resurrection_repair_failure($field, $locked) === null) throw new DomainException('Value passes its check.');
            $value = resurrection_repair_value($field, $locked);
            db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . db_identifier($field) . '=? WHERE acctid=?', true, [$value, $userid]);
            debuglog('Administrator ' . $session['user']['login'] . ' repaired the stored ' . $field . ': ' . RESURRECTION_REPAIR_FIELDS[$field][1], $userid);
            if ($userid === (int)$session['user']['acctid']) {
                // The administrator's own account: the locked session write must carry the repaired value.
                if ($field === 'bufflist') $session['bufflist'] = [];
                elseif ($field === 'companions') $companions = [];
                elseif ($field === 'prefs') $session['user']['prefs'] = [];
                elseif ($field === 'dragonpoints') $session['user']['dragonpoints'] = DragonPointState::history($value);
                else $session['user'][$field] = $value;
            }
        }, $userid);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the repair page', $way); }
    return sprintf_translate('"%s" is fixed.', translate_inline(RESURRECTION_REPAIR_WORDS[$field][0]));
}
