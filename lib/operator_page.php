<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * A page that stands without a running game (maintenance task 79; docs/UI-DESIGN-SPEC.md, "Installing and upgrading" and "The
 * game that is down"): the web setup page's screens (lib/setup/page.php), the game that is down (lib/game_down.php), a
 * character that can't be opened (lib/stored_record.php) and an error nobody caught (lib/errorhandling.php).
 *
 * It is drawn in the operator frame (resurrection_operator_frame(), lib/pageparts.php) by the code that makes every other
 * page: the template prepare_template() checks, or the safe frame, with the copyright line, the license block and the
 * attribution line. The database is closed first and nothing is read: no table, no setting and no module, so it stands
 * whatever state they are in. It has no character, mail, Message of the day, petition or list of players, and nothing is
 * saved. Its styles are assets/ui/setup.css, which no other page links.
 */
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/template.php';
require_once __DIR__ . '/source_link.php';
require_once __DIR__ . '/../src/Ui/AssetUrl.php';

/** Plain text, escaped for HTML. */
function resurrection_operator_text(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A sentence in plain text, escaped, with what stands between backticks in it as something to type or a file's name. */
function resurrection_operator_line(string $text): string {
    return (string)preg_replace('/`([^`]+)`/', '<code>$1</code>', resurrection_operator_text($text));
}

/** A line that opens, with no script: its name, then $inside, markup. */
function resurrection_operator_fold(string $name, string $inside, bool $open = false): string {
    return '<details class="rz-fold rz-setup-fold"' . ($open ? ' open' : '') . '><summary><b>' . resurrection_operator_text($name) . '</b></summary><div>' . $inside . '</div></details>';
}

/**
 * One wide gold button that is a link, and quiet links beside it.
 *
 * @param list<array{0: string, 1: string}> $beside each [words, address]
 */
function resurrection_operator_ways(string $words, string $address, array $beside = []): string {
    $quiet = '';
    foreach ($beside as [$text, $link]) $quiet .= '<a class="rz-quietlink" href="' . resurrection_operator_text($link) . '">' . resurrection_operator_text($text) . '</a>';
    return '<div class="rz-daybar"><a class="button rz-button-primary rz-button-big" href="' . resurrection_operator_text($address) . '">' . resurrection_operator_text($words) . '</a>' . $quiet . '</div>';
}

/**
 * The page's stand-in for the game's session: what page_header() and page_footer() read for a visitor who is not signed
 * in, as common.php fills it. It is never stored.
 *
 * @return array<string, mixed>
 */
function resurrection_operator_session(): array {
    $session = ['loggedin' => false, 'lasthit' => 0, 'message' => '', 'debug' => '', 'allowednavs' => [], 'bufflist' => [],
        'templatename' => '', 'templatemtime' => 0, 'user' => []];
    ob_start();
    require_once __DIR__ . '/all_tables.php';
    ob_end_clean();
    foreach (get_all_tables()['accounts'] as $name => $column) {
        if (str_contains($column['type'], 'key')) continue;
        $session['user'][$name] = $column['default'] ?? '';
    }
    $session['user']['superuser'] = 0;
    $session['user']['loggedin'] = false;
    $session['user']['prefs'] = [];
    $session['user']['acctid'] = 0;
    return $session;
}

/**
 * Leaves nothing of the page that was being made: its words, its links, the marks page_footer() reads and the modules'
 * hooks. The database is closed, and the settings are nobody's.
 */
function resurrection_operator_clear(): void {
    unset($GLOBALS['dbinfo']['connection']);
    if (!defined('DB_NODB')) define('DB_NODB', true);
    $GLOBALS['settings'] = [];
    $GLOBALS['DB_USEDATACACHE'] = 0;
    $GLOBALS['output'] = '';
    $GLOBALS['block_new_output'] = false;
    $GLOBALS['navsection'] = '';
    foreach (['nestedtags', 'navbysection', 'quickkeys', 'accesskeys', 'runheaders', 'modulehook_queries', 'module_preload', 'unblocked_modules', 'buffreplacements'] as $name) $GLOBALS[$name] = [];
    $GLOBALS['block_all_modules'] = true;
    foreach (['tab_title', 'way_out', 'small_page', 'placed_way', 'made_last', 'battle', 'paper', 'page_scene', 'answer_opens', 'fight_form',
        'fight_form_address', 'pressed_keys', 'nav_map'] as $name) $GLOBALS['resurrection_' . $name] = null;
    // An error may come before common.php has set these two.
    $GLOBALS['pagestarttime'] ??= microtime(true);
    $GLOBALS['SCRIPT_NAME'] ??= basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    // common.php's $session is a reference into the session: that one stays as it is.
    unset($GLOBALS['session']);
    $GLOBALS['session'] = resurrection_operator_session();
}

/**
 * Sends the page and ends the request. What the page has shown already may not be sent yet: it is dropped.
 *
 * $title is plain text. $body prints the page's part, with rawoutput() or resurrection_secret_output(). $head is for the
 * page's head. $plain is the page in words, sent as plain text with the same status if the frame can't be drawn; null
 * leaves that error to the caller. $clock is false for a page of a game whose settings nobody read: its footer doesn't say
 * when the next day begins.
 *
 * @param callable(): void $body
 */
function resurrection_operator_page(int $status, string $title, callable $body, ?string $plain, string $head = '', bool $clock = true): never {
    try {
        while (ob_get_level() > 0) ob_end_clean();
        resurrection_operator_clear();
        // The status goes with the header: after a fatal error PHP has a status line of its own, which
        // http_response_code() may not change (PHP 8.5 warns).
        header('Content-Type: text/html; charset=UTF-8', true, $status);
        if (!$clock && !defined('RESURRECTION_QUIET_FOOTER')) define('RESURRECTION_QUIET_FOOTER', true);
        resurrection_operator_frame();
        // An error may have come while the template was being made ready: then it is made ready again.
        $template = $GLOBALS['template'] ?? null;
        if (defined('TEMPLATE_IS_PREPARED') && (!is_array($template) || !isset($template['header'], $template['footer'])
            || !str_contains((string)($GLOBALS['copyright'] ?? ''), (string)($GLOBALS['lc'] ?? '')))) prepare_template(true);
        page_header('%s', $title);
        $GLOBALS['header'] = str_replace('{headscript}', '<link rel="stylesheet" href="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/setup.css') . "\">\n" . $head . '{headscript}', $GLOBALS['header']);
        $body();
        page_footer(false);
    } catch (Throwable $error) {
        if ($plain === null) throw $error;
        require_once __DIR__ . '/../src/Http/FailureLog.php';
        \Resurrection\Http\FailureLog::record($error);
        while (ob_get_level() > 0) ob_end_clean();
    }
    if (!headers_sent()) header('Content-Type: text/plain; charset=UTF-8', true, $status);
    exit($plain);
}
