<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The game that is down (maintenance task 79; docs/UI-DESIGN-SPEC.md, "The game that is down"): the one page for every state
 * in which the game can't answer. "Back Soon" while the database is behind the code, "Not Installed Yet" with no settings
 * file or with nothing in the database it names (Maintenance task 89), "The Game Is Down" for the rest. It says what whoever
 * comes to play needs, and, in a line that opens, "I Run This Game", what failed, what to do and where the host guide has it.
 *
 * common.php calls it before it reads or writes anything of a player's, so nothing is changed: the session is what it was,
 * the database is closed, and the player is back where they were once the game is. The answer is 503 with Retry-After and
 * no-store, so that no search engine takes it for the game, and no cache keeps it. It is in English: the translations are
 * in the database.
 *
 * What failed never names a file of the server's but `dbconnect.php`, nor a value from it: a path goes to the PHP error log
 * (lib/config_failure.php).
 */
require_once __DIR__ . '/operator_page.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';

/** The seconds after which a browser or a search engine may ask again. */
const RESURRECTION_DOWN_RETRY = 300;

/** The seconds after which "Back Soon" looks whether the game is back. */
const RESURRECTION_DOWN_REFRESH = 30;

/** A settings file's three, whatever is wrong with it. */
const RESURRECTION_DOWN_FILE = [
    'The file belongs to the user PHP runs as, or to that user\'s group.',
    'That user can read it, and enter every folder above it. The installer writes it as 0600; 0640 with the web server\'s group works too.',
    'It is the file the installer wrote, unchanged. If it\'s damaged, put it back from your backup.',
    '`LOGD_DBCONNECT`, when it\'s set, holds the file\'s absolute path.',
];

/** First of all wherever the database may hold a game: no page tells a host to empty one without it. */
const RESURRECTION_DOWN_PLAYED = 'If people have played here, don\'t empty the database: their characters are in it. Keep a copy of it as it is, then restore your last backup.';

/**
 * Each state: what failed, what to check or do, a last line, and the host guide's place for it. Between backticks: something
 * to type, or a file's name.
 */
const RESURRECTION_DOWN_STATES = [
    'behind' => ['failed' => 'nothing did. The game\'s files are newer than its database, which waits for its upgrade.',
        'do' => ['Take a fresh backup of the database.', 'Open `setup.php`, or run `php scripts/upgrade.php --backup-confirmed` on the server. `php scripts/upgrade.php --dry-run` says what waits.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Upgrade"', '9-upgrade']],
    'missing' => ['failed' => 'there is no settings file, so the game isn\'t installed.',
        'do' => ['A new game: open `setup.php`, or run `php scripts/install.php` on the server.',
            'If the game ran here before, its settings file is gone: put `dbconnect.php` back from your backup. An install never changes a game that\'s there.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Install"', '5-install']],
    'empty' => ['failed' => 'the database the settings file names is empty, so the game isn\'t installed.',
        'do' => ['A new game: open `setup.php`, or run `php scripts/install.php` on the server. It installs into that database.',
            'If the game ran here before, its tables are gone: restore your last backup into that database.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Install"', '5-install']],
    'unreadable' => ['failed' => 'the game can\'t read its settings file. It\'s there, but PHP can\'t read it.',
        'do' => RESURRECTION_DOWN_FILE, 'last' => 'The reason is in the PHP error log too, with the file\'s place. This page never shows what the file holds.',
        'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "The configuration file"', '4-the-configuration-file']],
    'broken' => ['failed' => 'the game can\'t load its settings file. PHP stopped with an error inside it%s: it\'s damaged, or it was changed by hand.',
        'do' => RESURRECTION_DOWN_FILE, 'last' => 'The reason is in the PHP error log too, with the file\'s place. This page never shows what the file holds.',
        'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "The configuration file"', '4-the-configuration-file']],
    'relative' => ['failed' => 'the game can\'t find its settings file. `LOGD_DBCONNECT` is set, but it isn\'t an absolute path.',
        'do' => ['Give `LOGD_DBCONNECT` the file\'s whole path, from the first `/` on. While it\'s set, the game looks nowhere else.'],
        'last' => 'The reason is in the PHP error log too, with what it holds now.',
        'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "The configuration file"', '4-the-configuration-file']],
    'unreachable' => ['failed' => 'the game can\'t connect to its database server.',
        'do' => ['The database server runs. Your hosting panel says so, or your host does.', 'The server\'s name, the user and the password in the settings file are the ones your panel gives.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Troubleshooting"', '13-troubleshooting']],
    'no-database' => ['failed' => 'the database server answers, but the game can\'t open its database there.',
        'do' => ['The database\'s name in the settings file is the one your panel gives.', 'The database is still there, and the game\'s user may use it.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Troubleshooting"', '13-troubleshooting']],
    'ahead' => ['failed' => 'a newer version of Resurrection has upgraded this database, so this version won\'t run on it or change it.',
        'do' => ['Put the newer version\'s files back, or restore the backup you took before it upgraded the database.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Backups and restore"', '10-backups-and-restore']],
    'out-of-order' => ['failed' => 'the database\'s record of its upgrade steps is out of order, so this version won\'t run on it.',
        'do' => ['Run `php scripts/upgrade.php --dry-run` on the server: it names the missing step.', 'Restore the backup you took before the last upgrade.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Backups and restore"', '10-backups-and-restore']],
    'unsupported-1.1.2' => ['failed' => 'this database holds a Legend of the Green Dragon 1.1.2 game. Resurrection doesn\'t upgrade or move a 1.1.2 database.',
        'do' => ['The only way is a fresh install into an empty database.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Install"', '5-install']],
    'tables-unreadable' => ['failed' => 'the database answers, but the game can\'t read its own tables there. One is damaged or missing.',
        'do' => [RESURRECTION_DOWN_PLAYED, 'The PHP error log has a line with the database\'s own error number. Your host can say what it means, and may be able to repair the table.',
            'If an install stopped partway and nobody has played, the host guide has what to do under "If an install fails".'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "Troubleshooting"', '13-troubleshooting']],
    'not-installed' => ['failed' => 'the database isn\'t a completed installation.',
        'do' => [RESURRECTION_DOWN_PLAYED, 'If an install stopped partway, find out why: the setup page puts a line in the PHP error log. Then empty the database, and install again with `setup.php`, or with `php scripts/install.php` on the server.'],
        'last' => '', 'guide' => ['docs/HOST-GUIDE.md', 'The host guide, "If an install fails"', '53-if-an-install-fails']],
];

/**
 * The page's title, its words for whoever comes to play, and whether "I Run This Game" is open.
 *
 * @return array{0: string, 1: list<string>, 2: bool}
 */
function resurrection_down_words(string $state): array {
    return match ($state) {
        'behind' => ['Back Soon', ["We're putting in a new version. It takes a few minutes, and this page brings you back by itself.", 'Your character is safe. Nothing you did is lost.'], false],
        'missing', 'empty' => ['Not Installed Yet', ["This game isn't set up yet. Come back in a while."], true],
        default => ['The Game Is Down', ["The game can't start right now. Come back in a while."], true],
    };
}

/** "I Run This Game": what failed, what to check or do, and the host guide's place for it. $line is where PHP stopped in the settings file. */
function resurrection_down_operator(string $state, ?int $line = null): string {
    $words = RESURRECTION_DOWN_STATES[$state] ?? RESURRECTION_DOWN_STATES['not-installed'];
    $failed = $state === 'broken' ? sprintf($words['failed'], $line === null ? '' : ' (line ' . $line . ')') : $words['failed'];
    $items = array_map('resurrection_operator_line', $words['do']);
    return '<p><b>What failed:</b> ' . resurrection_operator_line($failed) . '</p>'
        . (count($items) === 1 ? '<p>' . $items[0] . '</p>' : '<ul class="rz-setup-list"><li>' . implode('</li><li>', $items) . '</li></ul>')
        . ($words['last'] === '' ? '' : '<p>' . resurrection_operator_line($words['last']) . '</p>')
        . '<p>' . resurrection_doc_link(...$words['guide']) . '</p>';
}

/**
 * Where "Back Soon" goes to look: where the player was. A signed-in player's page that was asked for by its address is that
 * address; after a form, and on a page that isn't part of the way through the game, badnav.php, which shows the page they
 * left. '' is this address again: a visitor's page. A visitor's form goes to the front page, and is not sent again.
 */
function resurrection_down_back(bool $signedIn): string {
    global $REQUEST_URI, $SCRIPT_NAME;
    $asked = in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true);
    if (!$signedIn) return $asked ? '' : 'index.php';
    $aside = (defined('OVERRIDE_FORCED_NAV') && constant('OVERRIDE_FORCED_NAV')) || in_array($SCRIPT_NAME, ['newday.php', 'badnav.php', 'motd.php', 'mail.php', 'petition.php'], true);
    if (!$asked || $aside || !is_string($REQUEST_URI) || !\Resurrection\Security\NavigationState::validRestorePage($REQUEST_URI)) return 'badnav.php';
    return $REQUEST_URI;
}

/**
 * Says that the game is down, and ends the request.
 *
 * @param string $state a key of RESURRECTION_DOWN_STATES: resurrection_database_state()'s, or common.php's own
 * @param int|null $line for a damaged settings file, the line PHP stopped at
 * @param string $said what the settings file printed, the host's own words for a database that can't be reached (1.1.2's)
 */
function resurrection_game_down(string $state, ?int $line = null, string $said = ''): never {
    // Daily maintenance has no page: cron.php and webcron.php each have their own answer for a game that ended the request.
    if (defined('RESURRECTION_CRON') || defined('RESURRECTION_WEBCRON')) exit;
    [$title, $lines, $open] = resurrection_down_words($state);
    $head = '';
    if ($state === 'behind') {
        $back = resurrection_down_back(!empty($GLOBALS['session']['loggedin']));
        $again = $back === '' ? (string)RESURRECTION_DOWN_REFRESH : sprintf('%d; url=%s', RESURRECTION_DOWN_REFRESH, $back);
        $head = '<meta http-equiv="refresh" content="' . resurrection_operator_text($again) . "\">\n";
    }
    // The session as it was when the request began, whatever common.php added to it: only its time is new, so that a long
    // upgrade doesn't outlast it.
    if (session_status() === PHP_SESSION_ACTIVE) { session_reset(); session_write_close(); }
    header('Retry-After: ' . RESURRECTION_DOWN_RETRY);
    header('Cache-Control: no-store');
    $html = (trim($said) === '' ? '' : '<div class="rz-setup-said">' . $said . '</div>') . '<p class="rz-lead">' . resurrection_operator_text($lines[0]) . '</p>'
        . (isset($lines[1]) ? '<p class="rz-hint">' . resurrection_operator_text($lines[1]) . '</p>' : '')
        . resurrection_operator_fold('I Run This Game', resurrection_down_operator($state, $line), $open);
    resurrection_operator_page(503, $title, static function () use ($html): void { rawoutput($html); }, $title . "\n\n" . implode("\n", $lines) . "\n", $head, false);
}

/** "Something Went Wrong": an error nobody caught, on a page of the game (lib/errorhandling.php). What the page did is as it was left. */
function resurrection_error_page(bool $signedIn): never {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header_remove('Location');
    header('Cache-Control: no-store');
    [$title, $words] = RESURRECTION_ERROR_WORDS;
    $html = '<p class="rz-lead">' . resurrection_operator_text($words) . '</p>' . resurrection_operator_ways('Back to the Game', $signedIn ? 'badnav.php' : 'index.php');
    resurrection_operator_page(500, $title, static function () use ($html): void { rawoutput($html); }, $title . "\n\n" . $words . "\n", '', false);
}
