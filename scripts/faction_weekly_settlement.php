<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CLI only.\n";
    exit(1);
}

$rootPath = dirname(__DIR__);
require_once $rootPath . '/includes/config.php';
require_once $rootPath . '/includes/functions.php';

$options = getopt('', ['period:', 'current', 'help']);
if (isset($options['help'])) {
    echo "Usage: php scripts/faction_weekly_settlement.php [--period=YYYY-Www] [--current]\n";
    exit(0);
}

$periodKey = isset($options['period']) ? trim((string)$options['period']) : null;
$allowCurrent = array_key_exists('current', $options);

ensureFactionSchema($db);
$result = settleFactionPeriod($db, $periodKey, $allowCurrent);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(!empty($result['success']) ? 0 : 1);
