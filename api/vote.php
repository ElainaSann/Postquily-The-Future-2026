<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$poll_id = (int)($_POST['poll_id'] ?? ($jsonPayload['poll_id'] ?? 0));
$option_index = (int)($_POST['option_index'] ?? ($jsonPayload['option_index'] ?? -1));
$user_id = (int)$_SESSION['user_id'];

if ($poll_id <= 0 || $option_index < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

$pStmt = $db->prepare('SELECT * FROM polls WHERE id = :pid');
$pStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
$poll = $pStmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$poll) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Poll not found']);
    exit;
}

if (function_exists('isPollExpired') && isPollExpired((string)($poll['expires_at'] ?? ''))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'poll_expired']);
    exit;
}

$options = json_decode((string)$poll['options'], true);
if (!is_array($options) || $option_index >= count($options)) {
    echo json_encode(['success' => false, 'error' => 'Invalid poll option']);
    exit;
}

$exStmt = $db->prepare('SELECT id FROM poll_votes WHERE poll_id = :pid AND user_id = :uid LIMIT 1');
$exStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
$exStmt->bindValue(':uid', $user_id, SQLITE3_INTEGER);
$existing = $exStmt->execute()->fetchArray(SQLITE3_NUM);
if ($existing) {
    echo json_encode(['success' => false, 'error' => 'already_voted']);
    exit;
}

$stmt = $db->prepare('INSERT INTO poll_votes (poll_id, user_id, option_index) VALUES (:pid,:uid,:oi)');
$stmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
$stmt->bindValue(':uid', $user_id, SQLITE3_INTEGER);
$stmt->bindValue(':oi', $option_index, SQLITE3_INTEGER);
$stmt->execute();

$options = json_decode($poll['options'], true);
$bar_color = $poll['bar_color'] ?? '#0d6efd';

$totStmt = $db->prepare('SELECT COUNT(*) FROM poll_votes WHERE poll_id = :pid');
$totStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
$total = (int)$totStmt->execute()->fetchArray(SQLITE3_NUM)[0];
$opt_counts = [];
$cntStmt = $db->prepare('SELECT COUNT(*) FROM poll_votes WHERE poll_id = :pid AND option_index = :oi');
for ($i = 0; $i < count($options); $i++) {
    $cntStmt->reset();
    $cntStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
    $cntStmt->bindValue(':oi', $i, SQLITE3_INTEGER);
    $opt_counts[] = (int)$cntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
}

echo json_encode([
    'success' => true,
    'total' => $total,
    'counts' => $opt_counts,
    'bar_color' => $bar_color,
    'options' => $options,
    'voted_index' => $option_index
]);
