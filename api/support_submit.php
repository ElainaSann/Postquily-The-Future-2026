<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireCsrfRequest($jsonPayload);

$ip = getClientIp();
$bucket = 'support_submit:ip:' . ($ip !== '' ? $ip : 'unknown');
if (!rateLimitCheck($db, $bucket, 5, 600)) {
    jsonResponse(['success' => false, 'error' => 'Terlalu banyak permintaan. Silakan coba lagi nanti.'], 429);
}

$name = trim((string)($_POST['name'] ?? ($jsonPayload['name'] ?? '')));
$message = trim((string)($_POST['message'] ?? ($jsonPayload['message'] ?? '')));
$rawNominal = $_POST['nominal'] ?? ($jsonPayload['nominal'] ?? null);

if ($name === '' || $message === '') {
    jsonResponse(['success' => false, 'error' => 'Nama dan pesan wajib diisi.'], 400);
}

rateLimitRecord($db, $bucket, 600);

$name = function_exists('mb_substr') ? mb_substr($name, 0, 100) : substr($name, 0, 100);
$message = function_exists('mb_substr') ? mb_substr($message, 0, 1000) : substr($message, 0, 1000);
$nominal = ($rawNominal !== null && $rawNominal !== '' && (int)$rawNominal >= 1000) ? (int)$rawNominal : null;

$db->exec('CREATE TABLE IF NOT EXISTS supports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    message TEXT,
    nominal TEXT DEFAULT NULL,
    status TEXT DEFAULT "pending",
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

$stmt = $db->prepare('INSERT INTO supports (name, message, nominal, status) VALUES (:n, :m, :nom, :s)');
if (!$stmt) {
    jsonResponse(['success' => false, 'error' => 'Database error'], 500);
}
$stmt->bindValue(':n', $name, SQLITE3_TEXT);
$stmt->bindValue(':m', $message, SQLITE3_TEXT);
if ($nominal !== null) {
    $stmt->bindValue(':nom', (string)$nominal, SQLITE3_TEXT);
    $stmt->bindValue(':s', 'paid', SQLITE3_TEXT);
} else {
    $stmt->bindValue(':nom', null, SQLITE3_NULL);
    $stmt->bindValue(':s', 'free', SQLITE3_TEXT);
}
$stmt->execute();

// Forward server-side to external SociaBuzz/hook if explicitly configured without exposing token to browser
$webhookToken = envValue('SOCIABUZZ_WEBHOOK_TOKEN');
$webhookUrl = envValue('SOCIABUZZ_WEBHOOK_URL');
if ($webhookToken !== '' && $webhookUrl !== '' && function_exists('curl_init')) {
    $ch = curl_init($webhookUrl);
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'token' => $webhookToken,
                'name' => $name,
                'message' => $message,
                'nominal' => $nominal,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        @curl_exec($ch);
        curl_close($ch);
    }
}

jsonResponse([
    'success' => true,
    'message' => 'Support recorded',
    'data' => [
        'name' => $name,
        'nominal' => $nominal,
        'status' => $nominal !== null ? 'paid' : 'free',
    ],
]);
