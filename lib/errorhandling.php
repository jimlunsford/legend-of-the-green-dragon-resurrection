<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// HTTP input stays raw. Bind SQL values and encode output at their destinations.
error_reporting(E_ALL);
ini_set('zend.exception_ignore_args', '1');

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    // Do not serialize requests or print argument-bearing backtraces.
    throw new ErrorException('Runtime error in ' . basename($file) . ':' . $line, 0, $severity, $file, $line);
});

// An error nobody caught (Maintenance task 79; docs/UI-DESIGN-SPEC.md, "An error nobody caught"): on a page of the game it
// is a page with a way back, drawn with no database (resurrection_error_page(), lib/game_down.php), where it was a blank
// one. The status is 500 and PHP writes to its error log what it wrote before, in both cases.

/** The page's title and its words, which stand alone as plain text when no page can be drawn. */
const RESURRECTION_ERROR_WORDS = ['Something Went Wrong', 'This page stopped. What you did last may not have been saved, so look before you do it again.'];

/**
 * common.php, before anything can fail: this request's answer is a page of the game. A command, webcron.php and
 * chatfeed.php are not, and keep the answer they have; setup.php, robots.php and sitemap.php never load common.php.
 */
function resurrection_errors_get_a_page(): void {
    if (PHP_SAPI === 'cli' || defined('RESURRECTION_WEBCRON') || defined('RESURRECTION_CRON') || defined('RESURRECTION_FEED_HIT')) return;
    set_exception_handler('resurrection_uncaught');
    // What PHP can't throw, a page that ran out of time or memory, ends the request at once: this looks for it, after every
    // other function that runs at the end.
    $folder = (string)getcwd();
    register_shutdown_function(static function () use ($folder): void { register_shutdown_function('resurrection_stopped', $folder); });
}

/** Whether the answer can still be a page: nothing was sent, and it was not to be something else (a file, a list for a script). */
function resurrection_error_gets_a_page(): bool {
    if (headers_sent()) return false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'text/html') === false) return false;
    }
    return true;
}

/** The exception handler. An answer that stays as it was gets PHP's own end of an uncaught error. */
function resurrection_uncaught(Throwable $error): never {
    set_exception_handler(null);
    $GLOBALS['resurrection_error_seen'] = true;
    if (!resurrection_error_gets_a_page()) throw $error;
    // Thrown again once the page is sent, where PHP alone sees it: its line in the error log is the one it always wrote.
    register_shutdown_function(static function () use ($error): never { ini_set('display_errors', '0'); throw $error; });
    resurrection_error_answer();
}

/** The end of a request that PHP stopped: its line is in the error log already. $folder is the game's, which a server may have left by now. */
function resurrection_stopped(string $folder): void {
    $last = error_get_last();
    if ($last === null || !in_array($last['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true) || !empty($GLOBALS['resurrection_error_seen'])
        || !resurrection_error_gets_a_page()) return;
    if ($folder !== '') chdir($folder);
    // What it ran out of, for the page.
    if (function_exists('set_time_limit')) set_time_limit(20);
    ini_set('memory_limit', (string)(memory_get_usage(true) + 32 * 1024 * 1024));
    resurrection_error_answer();
}

/** The page, or its words alone. */
function resurrection_error_answer(): never {
    try {
        $signedIn = !empty($GLOBALS['session']['loggedin']);
        require_once __DIR__ . '/game_down.php';
        resurrection_error_page($signedIn);
    } catch (Throwable $error) {
        // Not the error of the page, which PHP writes itself: the one that kept this answer from being a page.
        require_once __DIR__ . '/../src/Http/FailureLog.php';
        \Resurrection\Http\FailureLog::record($error);
        while (ob_get_level() > 0) ob_end_clean();
        if (!headers_sent()) header('Content-Type: text/plain; charset=UTF-8', true, 500);
        exit(implode("\n\n", RESURRECTION_ERROR_WORDS) . "\n");
    }
}
