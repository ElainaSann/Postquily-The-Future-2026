<?php
require_once __DIR__ . '/../includes/config.php';

$token = $_GET['token'] ?? '';

if (empty($token)) {
    header('Location: ../index.php?verify_error=' . urlencode('Invalid verification link'));
    exit;
}

$stmt = $db->prepare("SELECT id FROM users WHERE verification_token = :t AND email_verified = 0");
$stmt->bindValue(':t', $token);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$user) {
    header('Location: ../index.php?verify_error=' . urlencode('Invalid or expired verification link'));
    exit;
}

$stmt = $db->prepare("UPDATE users SET email_verified = 1, verification_token = '' WHERE id = :id");
$stmt->bindValue(':id', $user['id'], SQLITE3_INTEGER);
$stmt->execute();

header('Location: ../index.php?verified=1');
exit;
