<?php
require '../includes/config.php';
require '../includes/functions.php';

$referer = $_SERVER['HTTP_REFERER'] ?? '../index.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . $referer);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    
    $reason = trim($_POST['appeal_reason'] ?? '');
    
    if (empty($reason)) {
        header('Location: ' . $referer . '?error=empty_appeal');
        exit;
    }
    
    $user_id = (int)$_SESSION['user_id'];
    
    $uStmt = $db->prepare('SELECT is_active FROM users WHERE id = :id LIMIT 1');
    $uStmt->bindValue(':id', $user_id, SQLITE3_INTEGER);
    $uRow = $uStmt->execute()->fetchArray(SQLITE3_NUM);
    $user = $uRow ? $uRow[0] : false;
    if ($user !== false) {
        $exStmt = $db->prepare("SELECT id FROM appeals WHERE user_id = :id AND status = 'pending' LIMIT 1");
        $exStmt->bindValue(':id', $user_id, SQLITE3_INTEGER);
        $existing = $exStmt->execute()->fetchArray(SQLITE3_NUM);
        if ($existing) {
            header('Location: ' . $referer . '?error=appeal_exists');
            exit;
        }
        
        submitAppeal($db, $user_id, $reason);
        
        header('Location: ' . $referer . '?success=appeal_submitted');
        exit;
    }
    
    header('Location: ' . $referer);
    exit;
}

header('Location: ' . $referer);
