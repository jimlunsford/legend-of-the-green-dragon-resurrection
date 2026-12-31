<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * Web Maintenance, the staff's page (configuration.php?op=webcron), as drawn for maintenance task 78b (docs/UI-DESIGN-SPEC.md, "Web
 * Maintenance" and "The address, shown once"): how daily maintenance stands, the two ways it can be started, and the address on the page
 * that makes it, once. The service itself, its secret and the request that uses it are lib/webcron.php's and webcron.php's.
 *
 * The secret is made by the press and goes into that page alone, through resurrection_secret_output(): not in the session, a log, an
 * address, the copy of the page the game keeps or a line that says what happened. Each press has a one-use token, so reading that page
 * again is refused and makes no other address.
 */

require_once __DIR__ . '/webcron.php';
require_once __DIR__ . '/game_settings.php';
require_once __DIR__ . '/server_url.php';
require_once __DIR__ . '/staff_parts.php';
require_once __DIR__ . '/staff_shell.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/gamelog.php';

/** The way back from a refusal. */
const RESURRECTION_WEBCRON_WAY = ['Back to Web Maintenance', 'configuration.php?op=webcron'];

/** The three presses. */
const RESURRECTION_WEBCRON_PRESSES = ['webcron_on', 'webcron_new', 'webcron_off'];

/**
 * What a press's one-use token is bound to: whether web maintenance is on, and when its address was made.
 * @param array{enabled: bool, made: string, last_attempt: int} $status
 */
function resurrection_webcron_context(array $status): string {
    return ($status['enabled'] ? 'on' : 'off') . ':' . $status['made'];
}

/** Web Maintenance: the page, or one of its three presses. It ends the page. */
function resurrection_webcron_page(string $op): never {
    require_once __DIR__ . '/superusernav.php';
    superusernav();
    header('Cache-Control: no-store');
    $status = resurrection_webcron_status();
    // Every page allows the three, so that a press from an older page, or one that is read again, is answered here.
    foreach (RESURRECTION_WEBCRON_PRESSES as $press) addnav('', 'configuration.php?op=' . $press);
    addnav('', RESURRECTION_WEBCRON_WAY[1]);
    if ($op !== 'webcron') resurrection_webcron_press($op, $status);
    page_header('Web Maintenance');
    rawoutput(resurrection_webcron_stands(time()) . resurrection_staff_heading((string)translate_inline('Pick One')) . resurrection_webcron_ways($status, time()));
    page_footer();
    exit;
}

/**
 * A press. "Turn On" and "Make a New One" make a new address and answer with the page that shows it; "Make a New One" and "Turn Off" ask
 * first, because the address in use stops working at once.
 * @param array{enabled: bool, made: string, last_attempt: int} $status
 */
function resurrection_webcron_press(string $op, array $status): never {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_refuse_page(405, 'Use the form.', 'Not Now', 'Use the buttons on the page. Nothing was changed.', RESURRECTION_WEBCRON_WAY);
    resurrection_require_post();
    if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', 'confirmed']) !== []) {
        resurrection_refuse_page(400, 'Invalid request.', 'Not Now', 'That form holds something this page does not take. Nothing was changed.', RESURRECTION_WEBCRON_WAY);
    }
    $scope = str_replace('_', '-', $op);
    $context = resurrection_webcron_context($status);
    // The press that only shows a question; the question has a token of its own.
    $asks = $op !== 'webcron_on' && !array_key_exists('confirmed', $_POST);
    $token = $_POST['action_token'] ?? null;
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $token);
        if (($op === 'webcron_on') === $status['enabled']) throw new DomainException('Done already.');
    } catch (DomainException) {
        // The page that made the address read again, or its button pressed twice; what is so already; and any other form that is too old.
        $made = is_string($token) && is_string($_SESSION['webcron_made_by'] ?? null) && hash_equals($_SESSION['webcron_made_by'], hash('sha256', $token));
        $said = match (true) {
            $op === 'webcron_off' && !$status['enabled'] => 'That was done already. Nothing was changed.',
            $op === 'webcron_new' && !$status['enabled'] => 'Web maintenance was turned off meanwhile. Nothing was changed.',
            $made || $op === 'webcron_on' => "That was done already. If you didn't copy the address, make a new one.",
            default => null,
        };
        if ($said === null) resurrection_refuse_action(409, 'Expired or repeated action.', RESURRECTION_WEBCRON_WAY);
        resurrection_refuse_page(409, 'Expired or repeated action.', 'Not Now', $said, RESURRECTION_WEBCRON_WAY);
    }
    if ($op !== 'webcron_on') {
        if ($asks) {
            page_header('Web Maintenance');
            resurrection_staff_way_out(RESURRECTION_WEBCRON_WAY[1], (string)translate_inline('Web Maintenance'));
        }
        $new = $op === 'webcron_new';
        resurrection_staff_question('configuration.php?op=' . $op, 'Web Maintenance', (string)translate_inline($new ? 'Make a New Address?' : 'Turn Off Web Maintenance?'),
            (string)sprintf_translate('The address made %s', resurrection_staff_ago($status['made'] . ' UTC', time())),
            ['The address in use stops working at once: a scheduler that fetches it gets nothing, and the game\'s daily maintenance does not run from it.',
                $new ? 'The new address is shown once, on the next page. Put it in your scheduler.' : 'Turning web maintenance on again makes a new address. Daily maintenance needs the command (php cron.php) or that address.'],
            (string)translate_inline($new ? 'Make a New One' : 'Turn Off'), RESURRECTION_WEBCRON_WAY[1], [$scope, $context], [], false, ['once' => true]);
    }
    if ($op === 'webcron_off') {
        resurrection_webcron_disable();
        gamelog('Turned off web maintenance', 'settings');
        resurrection_done_note_keep((string)translate_inline("Web maintenance is off. The address doesn't work any more."));
        resurrection_done_go(RESURRECTION_WEBCRON_WAY[1]);
    }
    // The press, by its token's fingerprint, so that the page it answers with is known when it is read again.
    $_SESSION['webcron_made_by'] = hash('sha256', (string)$token);
    $secret = resurrection_webcron_enable();
    gamelog($op === 'webcron_on' ? 'Turned on web maintenance' : 'Made a new web maintenance address', 'settings');
    page_header('Web Maintenance');
    $base = resurrection_server_url() ?? resurrection_request_server_url() ?? '';
    $address = $base . 'webcron.php?key=' . $secret;
    // Shown once, under the one rule for a page that shows a secret (resurrection_secret_output(), Phase 6 task 5b): sent no-store, and
    // never in the copy of the page the game keeps.
    resurrection_secret_output(resurrection_webcron_once($address, $secret, $base), $secret, $address);
    unset($secret, $address);
    rawoutput(resurrection_webcron_stands(time()));
    page_footer();
    exit;
}

/** How daily maintenance stands, by the setup checklist's own rule: a warning when it has never run, failed or is late, else a quiet line. */
function resurrection_webcron_stands(int $now): string {
    ['state' => $state, 'run' => $run, 'day' => $day] = resurrection_game_settings_maintenance($now);
    if ($run === null) return resurrection_staff_warning((string)translate_inline('Daily maintenance has never run.'), (string)translate_inline('It clears old mail, old talk and unused accounts, once a game day.'));
    $ago = resurrection_staff_ago($run['time'] . ' UTC', $now);
    $by = (string)translate_inline($run['path'] === 'cli' ? 'by the command' : 'by the web address');
    return match ($state) {
        'failed' => resurrection_staff_warning((string)translate_inline('Daily maintenance failed.'), (string)sprintf_translate('The last run was %s, %s. The PHP error log says why.', $ago, $by)),
        'late' => resurrection_staff_warning((string)translate_inline('Daily maintenance is late.'), (string)sprintf_translate('The last run was %s, %s, and a game day is %s. Check its schedule.', $ago, $by, resurrection_game_settings_duration($day))),
        default => resurrection_staff_note((string)sprintf_translate($run['result'] === 'locked' ? 'Daily maintenance was asked for %s, %s, and skipped: another run or an upgrade was under way.' : 'Daily maintenance ran %s, %s.', $ago, $by)),
    };
}

/**
 * The two ways to start it, each with whether it works: a schedule on the server, seen by the last run, and the web address.
 * @param array{enabled: bool, made: string, last_attempt: int} $status
 */
function resurrection_webcron_ways(array $status, int $now): string {
    ['run' => $run, 'late' => $late] = resurrection_game_settings_maintenance($now);
    $schedule = ['name' => (string)translate_inline('A schedule on your server'), 'picture' => resurrection_staff_number(1),
        'line' => [[(string)translate_inline("Best. In your hosting panel, run %s in the game's folder, every 15 minutes."), 'php cron.php']]];
    if ($run === null) $schedule['state'] = [(string)translate_inline('Never seen'), false, true];
    elseif ($run['path'] === 'cli' && $run['result'] === 'failed') $schedule['state'] = [(string)translate_inline('The Last Run Failed'), false, true];
    elseif ($run['path'] === 'cli' && !$late) $schedule['state'] = [(string)translate_inline('Working'), true, true];
    $name = (string)translate_inline('A web address');
    $press = static fn (string $op, string $label): string => resurrection_staff_press($label, 'configuration.php?op=' . $op, resurrection_action_fields(str_replace('_', '-', $op), resurrection_webcron_context($status)), $name, once: true);
    if ($status['enabled']) {
        $made = resurrection_staff_ago($status['made'] === '' ? null : $status['made'] . ' UTC', $now);
        $used = $status['last_attempt'] > 0 ? resurrection_staff_ago('@' . $status['last_attempt'], $now) : '';
        $line = trim(($made === '' ? '' : sprintf_translate('Made %s.', $made)) . ' ' . ($used === '' ? translate_inline('Not used yet.') : sprintf_translate('Last used %s.', $used)));
        $acts = $press('webcron_new', (string)translate_inline('Make a New One')) . $press('webcron_off', (string)translate_inline('Turn Off'));
    } else {
        $line = (string)translate_inline('For a panel that can only fetch an address. The game makes a secret one.');
        $acts = $press('webcron_on', (string)translate_inline('Turn On'));
    }
    return resurrection_staff_rows([resurrection_staff_row($schedule), resurrection_staff_row(['name' => $name, 'picture' => resurrection_staff_number(2), 'line' => $line,
        'state' => [(string)translate_inline($status['enabled'] ? 'On' : 'Off'), $status['enabled'], true], 'act' => $acts])], true);
}

/**
 * The address, on the page that made it: the address to copy, when to ask for it, and, in a line that opens, the header a scheduler can send
 * the key in. The caller prints it through resurrection_secret_output(). With no script the boxes can be selected, and there is no button.
 */
function resurrection_webcron_once(#[\SensitiveParameter] string $address, #[\SensitiveParameter] string $secret, string $base): string {
    $inside = '<p>' . sprintf(resurrection_admin_text((string)translate_inline('Send the key in the header %s, to %s.')), '<code>' . resurrection_admin_text(RESURRECTION_WEBCRON_HEADER) . '</code>', '<code>' . resurrection_admin_text($base . 'webcron.php') . '</code>') . '</p>'
        . resurrection_webcron_copy('rz-webcron-key', (string)translate_inline('The key'), $secret, false);
    $once = sprintf(resurrection_admin_text((string)translate_inline('You see it %s. The game keeps only a fingerprint of it. If you lose it, make a new one.')), '<b>' . resurrection_admin_text((string)translate_inline('once')) . '</b>');
    return '<section class="rz-ask rz-once" aria-labelledby="rz-once-title"><h2 id="rz-once-title">' . resurrection_admin_text((string)translate_inline('Copy This Now')) . '</h2><p>' . $once . '</p>'
        . resurrection_webcron_copy('rz-webcron-address', (string)translate_inline('The address'), $address, true) . '</section>'
        . resurrection_staff_note((string)translate_inline('Give it to your scheduler, every 5 to 15 minutes. It answers OK whatever happens. This page says how the last run went.'))
        . '<div class="rz-once-header">' . resurrection_staff_fold((string)translate_inline('Your Scheduler Can Send a Header'), (string)translate_inline('Safer: the key stays out of address logs'), $inside) . '</div>';
}

/** A box to copy from, and its button, which a script shows (data-rz-copy, assets/ui/behaviors.js). */
function resurrection_webcron_copy(string $id, string $label, #[\SensitiveParameter] string $secret, bool $first): string {
    return '<div class="rz-once-copy"><label for="' . $id . '">' . resurrection_admin_text($label) . '</label><input type="text" id="' . $id . '" value="' . resurrection_admin_text($secret) . '" readonly autocomplete="off" spellcheck="false">'
        . '<button type="button" class="' . ($first ? resurrection_button_class(true) : 'button') . '" data-rz-copy="' . $id . '" data-rz-copied="' . resurrection_admin_text((string)translate_inline('Copied')) . '" hidden>' . resurrection_admin_text((string)translate_inline('Copy It')) . '</button></div>';
}
