<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/lib/crawler.php';
require_once __DIR__ . '/lib/public_pages.php';

$base = resurrection_crawler_base();
if ($base === null) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n",
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
// The public pages (lib/public_pages.php), the front as the game's folder itself.
foreach (resurrection_public_addresses(resurrection_crawler_signup()) as $page) {
    echo '  <url><loc>', htmlspecialchars($base . $page, ENT_XML1 | ENT_QUOTES, 'UTF-8'), "</loc></url>\n";
}
echo "</urlset>\n";
