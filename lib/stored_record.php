<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * What an account's row stores of a character as a collection: the buffs, the potion among them, the companions, the
 * dragon points, the preferences, and the pages it may open. Each has its own schema, and a value that breaks it stops the
 * request before anything is done: 1.1.2 read such a value as empty, and saved the loss.
 *
 * Read here in one place (maintenance task 79) for every page (lib/forcednavigation.php, common.php) and for the sign-in
 * (lib/sign_in.php). A part that can't be read gets a page of its own, resurrection_damaged_page(), where it was one bare
 * line; the staff mend it in Accounts (lib/stored_state_repair.php).
 */
require_once __DIR__ . '/../src/Security/ScalarState.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';
require_once __DIR__ . '/../src/Security/PreferenceState.php';
require_once __DIR__ . '/../src/Game/BuffState.php';
require_once __DIR__ . '/../src/Game/TransmutationState.php';
require_once __DIR__ . '/../src/Game/CompanionState.php';
require_once __DIR__ . '/../src/Game/DragonPointState.php';

/** Each part: its name on the page, and in the chat feed's line, which is no page and stays as it was. */
const RESURRECTION_STORED_PARTS = [
    'potion' => ['the potion', 'potion'],
    'buffs' => ['the buffs', 'buff'],
    'companions' => ['the companions', 'companion'],
    'dragonpoints' => ['the dragon points', 'Dragon Point'],
    'prefs' => ['the preferences', 'preference'],
    'navs' => ['the pages allowed', 'navigation'],
];

/** A stored part can't be read. Its message names the part, never what it holds. */
final class ResurrectionDamagedRecord extends RuntimeException {
    /** @param string $part a key of RESURRECTION_STORED_PARTS */
    public function __construct(public readonly string $part) { parent::__construct('A stored part of the character cannot be read: ' . $part . '.'); }
}

/**
 * The stored buffs, normalized; the potion among them is looked at first, by its own schema.
 *
 * @param array<string, mixed> $player the stats a buff's expression reads
 * @return array<string, array<string, mixed>>
 */
function resurrection_stored_buffs(mixed $stored, array $player): array {
    $buffs = in_array($stored, [null, ''], true) ? [] : \Resurrection\Security\ScalarState::read($stored);
    if (is_array($buffs) && array_key_exists('transmute', $buffs)) {
        try { \Resurrection\Game\TransmutationState::read($buffs['transmute']); }
        catch (DomainException) { throw new ResurrectionDamagedRecord('potion'); }
    }
    try { return \Resurrection\Game\BuffState::read($stored, $player); }
    catch (DomainException) { throw new ResurrectionDamagedRecord('buffs'); }
}

/**
 * The stored companions, normalized.
 *
 * @return array<int|string, array<string, mixed>>
 */
function resurrection_stored_companions(mixed $stored): array {
    try { return \Resurrection\Game\CompanionState::read($stored); }
    catch (DomainException) { throw new ResurrectionDamagedRecord('companions'); }
}

/**
 * Every part of an account's row, normalized. Nothing is written.
 *
 * @param array<string, mixed> $account the row
 * @return array{bufflist: array<string, array<string, mixed>>, dragonpoints: list<string>, prefs: array<string, mixed>, allowednavs: array<string, bool>}
 */
function resurrection_stored_record(array $account): array {
    $bufflist = resurrection_stored_buffs($account['bufflist'], $account);
    // Checked only: common.php reads the list a page uses.
    resurrection_stored_companions($account['companions']);
    try { $dragonpoints = \Resurrection\Game\DragonPointState::history($account['dragonpoints']); }
    catch (DomainException) { throw new ResurrectionDamagedRecord('dragonpoints'); }
    try { $prefs = \Resurrection\Security\PreferenceState::read($account['prefs']); }
    catch (DomainException) { throw new ResurrectionDamagedRecord('prefs'); }
    try {
        $allowednavs = \Resurrection\Security\NavigationState::read($account['allowednavs']);
        \Resurrection\Security\NavigationState::restorePage($account['restorepage']);
    } catch (DomainException) { throw new ResurrectionDamagedRecord('navs'); }
    return ['bufflist' => $bufflist, 'dragonpoints' => $dragonpoints, 'prefs' => $prefs, 'allowednavs' => $allowednavs];
}

/**
 * "Your Character Can't Be Opened" (docs/UI-DESIGN-SPEC.md), and the end of the request. Nothing of the record is changed.
 * The session ends, so that both ways out are a visitor's pages, which read no record: the staff's petition and the front
 * page. The PHP error log says whose record it is, by the account's number, and which part, never what the part holds.
 *
 * On a page the status is 400 for the potion and 409 for the rest, as it was; at the sign-in, which signs nobody in, 409.
 */
function resurrection_damaged_page(string $part, int $acctid, bool $signingIn = false): never {
    [$name, $feed] = RESURRECTION_STORED_PARTS[$part];
    $status = $part === 'potion' && !$signingIn ? 400 : 409;
    http_response_code($status);
    // The chat feed asks from a page the player has open, and stops at any answer but its own.
    if (defined('RESURRECTION_FEED_HIT')) exit('Invalid stored ' . $feed . ' state. No game action was completed.');
    error_log('Resurrection: the character of account ' . $acctid . ' cannot be opened: a stored part is damaged (' . $part . '). Nothing was changed.');
    require_once __DIR__ . '/operator_page.php';
    translator_setup();
    $say = static fn (string $text): string => (string)translate_inline($text, 'login');
    $title = $say("Your Character Can't Be Opened");
    $words = $say("Something in your character's record is damaged. Nothing was changed.");
    $which = sprintf($say('The damaged part: %s.'), $say($name));
    $html = '<p class="rz-lead">' . resurrection_operator_text($words) . '</p><p class="rz-hint rz-setup-which">' . resurrection_operator_text($which) . '</p>'
        . resurrection_operator_ways($say('Tell the Staff'), 'petition.php', [[$say('Front Page'), 'index.php']]);
    // A page that keeps what was typed when its session ends (the mail's) has its own answer to that end, which is not this one.
    $page = static function () use ($status, $title, $words, $which, $html): never {
        header('Cache-Control: no-store');
        resurrection_operator_page($status, $title, static function () use ($html): void { rawoutput($html); }, $title . "\n\n" . $words . ' ' . $which . "\n", '', false);
    };
    resurrection_session_ended($page);
    resurrection_end_session();
    $page();
}
