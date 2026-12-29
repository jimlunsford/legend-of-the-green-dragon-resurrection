<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The database configuration file is there but cannot be used (Phase 6 task 3, S4;
// docs/history/phase-6/PHASE6-TASK3-HARDENING-20261106.md). Until then an unreadable dbconnect.php was a blank 500 and a damaged one
// a PHP fatal error. Since maintenance task 79 the page is one of the game that is down (lib/game_down.php).
require_once __DIR__ . '/game_down.php';

/**
 * Says why the configuration cannot be used, and stops: unreadable, broken (damaged), or relative (LOGD_DBCONNECT is not an
 * absolute path). The page names the reason and what to check; the file and its place go to the PHP error log, once, and
 * nowhere else. Nothing the file holds is shown or logged: not its contents, not a credential, not PHP's own message (a
 * parse error can quote the file).
 *
 * @param string $path The configuration file's path, as the game looked for it
 * @param string $reason unreadable, broken or relative
 * @param int|null $line For a damaged file, the line PHP stopped at
 */
function resurrection_config_failure(string $path, string $reason, ?int $line = null): never {
	// The path is the operator's, never a secret; control characters are dropped from the log line.
	$logged = preg_replace('/[\x00-\x1f\x7f]/', '?', $path);
	error_log('Resurrection: the database configuration file cannot be used (' . $reason . ($line !== null ? ', line ' . $line : '') . '): ' . $logged);
	// Anything the file printed before it failed is dropped, never sent (common.php's buffer around the file).
	if (ob_get_level() > 0) ob_clean();
	resurrection_game_down($reason, $line);
}
