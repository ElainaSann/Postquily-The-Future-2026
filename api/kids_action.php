<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$action = (string)($_POST['action'] ?? ($jsonPayload['action'] ?? ''));

if ($action === 'approve') {
    $stmt = $db->prepare("UPDATE users SET is_kids_restricted = 1 WHERE id = :id");
    $stmt->bindValue(':id', $_SESSION['user_id'], SQLITE3_INTEGER);
    $stmt->execute();
    unset($_SESSION['kids_pending']);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'cancel') {
    unset($_SESSION['kids_pending']);
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
