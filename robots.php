<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/lib/crawler.php';

$base = resurrection_crawler_base();
header('Content-Type: text/plain; charset=UTF-8');
echo "User-agent: *\nAllow: /\n";
if ($base !== null) echo "Sitemap: " . $base . "sitemap.xml\n";
