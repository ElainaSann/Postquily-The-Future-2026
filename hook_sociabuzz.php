<?php
require __DIR__ . '/includes/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input) || !isset($input['token']) || !is_string($input['token'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$valid_token = envValue('SOCIABUZZ_WEBHOOK_TOKEN');

if ($valid_token === '' || !hash_equals($valid_token, $input['token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid token']);
    exit;
}

$db->exec('CREATE TABLE IF NOT EXISTS supports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    message TEXT,
    nominal TEXT DEFAULT NULL,
    status TEXT DEFAULT "pending",
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

$name    = substr($input['name'] ?? 'Anonim', 0, 100);
$message = substr($input['message'] ?? '', 0, 1000);
$nominal = isset($input['nominal']) && $input['nominal'] ? (int)$input['nominal'] : null;

$stmt = $db->prepare('INSERT INTO supports (name, message, nominal, status) VALUES (:n, :m, :nom, :s)');
$stmt->bindValue(':n', $name, SQLITE3_TEXT);
$stmt->bindValue(':m', $message, SQLITE3_TEXT);
if ($nominal) {
    $stmt->bindValue(':nom', (string)$nominal, SQLITE3_TEXT);
    $stmt->bindValue(':s', 'paid', SQLITE3_TEXT);
} else {
    $stmt->bindValue(':nom', null, SQLITE3_NULL);
    $stmt->bindValue(':s', 'free', SQLITE3_TEXT);
}
$stmt->execute();

echo json_encode([
    'success' => true,
    'message' => 'Support recorded',
    'data' => [
        'name' => $name,
        'nominal' => $nominal,
        'status' => $nominal ? 'paid' : 'free'
    ]
]);
