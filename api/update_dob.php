<?php
require_once '../includes/config.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$dob = (string)($_POST['dob'] ?? ($jsonPayload['dob'] ?? ''));
if (empty($dob)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Date of birth required']);
    exit;
}

$stmt = $db->prepare('UPDATE users SET date_of_birth = :d WHERE id = :u');
$stmt->bindValue(':d', $dob);
$stmt->bindValue(':u', $_SESSION['user_id'], SQLITE3_INTEGER);

if ($stmt->execute()) {
    if ((int)$dob > 2010) {
        $rStmt = $db->prepare('SELECT is_kids_restricted FROM users WHERE id = :id LIMIT 1');
        $rStmt->bindValue(':id', (int)$_SESSION['user_id'], SQLITE3_INTEGER);
        $rRow = $rStmt->execute()->fetchArray(SQLITE3_NUM);
        $is_restricted = $rRow ? (int)$rRow[0] : 0;
        if (!$is_restricted) {
            $_SESSION['kids_pending'] = true;
        }
    }
    echo json_encode(['status' => 'ok']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to update']);
}
