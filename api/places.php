<?php

require '../includes/config.php';
require '../includes/laman_bridge.php';

header('Content-Type: application/json; charset=utf-8');

$query = trim((string) ($_GET['q'] ?? ''));
$limit = max(1, min(30, (int) ($_GET['limit'] ?? 20)));
$result = searchLamanPlaces($query, $limit, $db);

echo json_encode([
    'success' => true,
    'mode' => $result['mode'],
    'base_url' => $result['base_url'],
    'places' => $result['places'],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
