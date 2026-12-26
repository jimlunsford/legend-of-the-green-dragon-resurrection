<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/haunt_authority.php';

/**
 * The 1.1.2 Mausoleum price: round(10 x missing soulpoints / max), max = level x 5 + 50. A deficit
 * under a twentieth of max rounds to 0 and restores for free, as in 1.1.2.
 * @return array{max: int, cost: int}
 */
function resurrection_restore_price(int $level, int $soulpoints): array {
    $max = $level * 5 + 50;
    return ['max' => $max, 'cost' => (int)round(10 * ($max - $soulpoints) / $max)];
}

/** 1.1.2's curse, for too little favor, in the page's text color (lib/graveyard_view.php). */
function resurrection_restore_cursed(string $deathoverlord): string {
    return resurrection_dead_line("`$%s`) curses you and throws you from the Mausoleum, you must gain more favor with him before he will grant restoration.", [$deathoverlord]);
}

/** 1.1.2's sigh, for a soul that is whole, in the page's text color. */
function resurrection_restore_full(string $deathoverlord): string {
    return resurrection_dead_line("`$%s`) sighs and mumbles something about, \"`7just 'cause they're dead, does that mean they don't have to think?`)\"`n`n", [$deathoverlord])
        . resurrection_dead_line("Perhaps you'd like to actually `ineed`i restoration before you ask for it.");
}

/** A restore form is bound to the player's favor, soul, level and life. */
function resurrection_restore_context(): string {
    global $session;
    $state = ['restore'];
    foreach (['acctid','deathpower','soulpoints','level','alive'] as $key) $state[] = (string)$session['user'][$key];
    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
}

/**
 * Charge the favor and fill the soul together in the locked player transaction, rechecked there.
 * @return string 'granted', 'cursed' (too little favor) or 'full'
 */
function resurrection_restore(): string {
    return resurrection_player_mutation(function () {
        global $session;
        // Only the dead restore; graveyard.php sends the living to the village unless an event holds the page.
        if ($session['user']['alive']) throw new DomainException('The living cannot restore their soul.');
        $price = resurrection_restore_price((int)$session['user']['level'], (int)$session['user']['soulpoints']);
        if ((int)$session['user']['soulpoints'] >= $price['max']) return 'full';
        if ((int)$session['user']['deathpower'] < $price['cost']) return 'cursed';
        $session['user']['deathpower'] -= $price['cost'];
        $session['user']['soulpoints'] = $price['max'];
        return 'granted';
    });
}

function resurrection_restore_failure(Throwable $error): never {
    if ($error instanceof InvalidArgumentException) resurrection_mausoleum_refuse(400, 'Invalid restoration request.');
    if ($error instanceof DomainException) resurrection_mausoleum_refuse(409, 'Your soul changed. Return to the Mausoleum and try again.');
    \Resurrection\Http\FailureLog::record($error); resurrection_mausoleum_refuse(500, 'Nothing was changed. Return to the Mausoleum and try again.');
}
