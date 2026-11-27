<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

header('Content-Type: text/plain; charset=utf-8');

$siteUrl = rtrim(function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com', '/');

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin/\n";
echo "Disallow: /api/\n";
echo "Disallow: /storage/\n";
echo "Disallow: /includes/\n";
echo "Disallow: /tests/\n";
echo "\n";
echo "Sitemap: " . $siteUrl . "/sitemap.xml\n";
