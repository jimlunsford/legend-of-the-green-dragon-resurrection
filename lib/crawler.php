<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

use Resurrection\Configuration\ConfigLocation;
use Resurrection\Http\SecurityHeaders;

require_once __DIR__ . '/database_config.php';
require_once __DIR__ . '/dbwrapper.php';
require_once __DIR__ . '/server_url.php';

/**
 * No common.php, session, referrer tracking or settings cache. Read only the Game address.
 * resurrection_server_url() can save a trailing slash, so use its validator on the stored value directly.
 */
function resurrection_crawler_base(): ?string {
    SecurityHeaders::send();
    ini_set('display_errors', '0');
    $path = ConfigLocation::fromEnvironment();
    if ($path !== null && !ConfigLocation::usable($path)) return null;
    $path ??= ConfigLocation::DEFAULT_FILE;

    // Even a damaged configuration file must not put its contents in either response.
    ob_start();
    try {
        if (!is_file($path) || !is_readable($path)) return null;
        resurrection_database_open(resurrection_database_config($path));
        $rows = db_query('SELECT value FROM ' . db_prefix('settings') . ' WHERE setting=?', true, ['serverurl']);
        return resurrection_valid_server_url((string)($rows[0]['value'] ?? ''));
    } catch (Throwable) {
        return null;
    } finally {
        ob_end_clean();
    }
}
