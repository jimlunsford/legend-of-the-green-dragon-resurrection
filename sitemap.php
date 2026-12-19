<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/lib/crawler.php';

$base = resurrection_crawler_base();
if ($base === null) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n",
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach (['home.php', 'about.php', 'list.php'] as $page) {
    echo '  <url><loc>', htmlspecialchars($base . $page, ENT_XML1 | ENT_QUOTES, 'UTF-8'), "</loc></url>\n";
}
echo "</urlset>\n";
