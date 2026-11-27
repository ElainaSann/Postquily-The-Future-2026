<?php
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$uid = (int)$_SESSION['user_id'];
$input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;
$action = (string)($input['action'] ?? '');

if ($action === 'account') {
    $email = trim((string)($input['email'] ?? ''));
    $dob = (int)($input['date_of_birth'] ?? 0);
    $new_password = (string)($input['new_password'] ?? '');
    
    if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $stmt = $db->prepare('UPDATE users SET email = :e WHERE id = :id');
        $stmt->bindValue(':e', $email);
        $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
        $stmt->execute();
    }
    
    if ($dob >= 1950 && $dob <= 2010) {
        $stmt = $db->prepare('UPDATE users SET date_of_birth = :d WHERE id = :id');
        $stmt->bindValue(':d', $dob, SQLITE3_INTEGER);
        $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
        $stmt->execute();
    }
    
    if (!empty($new_password)) {
        $hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE users SET password = :p WHERE id = :id');
        $stmt->bindValue(':p', $hash);
        $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
        $stmt->execute();
    }
    
    echo json_encode(['success' => true, 'message' => 'Account updated']);
    exit;
}

if ($action === 'mls') {
    $value = !empty($input['value']) ? 1 : 0;
    $stmt = $db->prepare('UPDATE users SET multi_layer_security = :v WHERE id = :id');
    $stmt->bindValue(':v', $value, SQLITE3_INTEGER);
    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $stmt->execute();
    $_SESSION['mls_enabled'] = $value;
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'spam') {
    $value = !empty($input['value']) ? 1 : 0;
    $stmt = $db->prepare('UPDATE users SET spam_filter = :v WHERE id = :id');
    $stmt->bindValue(':v', $value, SQLITE3_INTEGER);
    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $stmt->execute();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'mute_words') {
    $rawText = (string)($input['words'] ?? '');
    $parts = preg_split('/[\r\n,]+/', $rawText) ?: [];
    $res = saveUserMutedWords($db, $uid, $parts);
    if (empty($res['success'])) {
        http_response_code(400);
    }
    echo json_encode($res);
    exit;
}

if ($action === 'dm_privacy') {
    $perks = getUserTierPerks($db, $uid);
    if (empty($perks['allow_dm_privacy'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Privasi DM Mutual tersedia mulai paket Medium.']);
        exit;
    }
    $val = ((string)($input['value'] ?? 'everyone') === 'mutual') ? 'mutual' : 'everyone';
    $stmt = $db->prepare('UPDATE users SET dm_privacy = :v WHERE id = :id');
    $stmt->bindValue(':v', $val, SQLITE3_TEXT);
    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $stmt->execute();
    echo json_encode(['success' => true, 'dm_privacy' => $val]);
    exit;
}

if ($action === 'read_receipt') {
    $perks = getUserTierPerks($db, $uid);
    if (empty($perks['allow_hide_read_receipt'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Sembunyikan Read Receipt DM tersedia khusus paket Super.']);
        exit;
    }
    $val = !empty($input['value']) ? 1 : 0;
    $stmt = $db->prepare('UPDATE users SET hide_read_receipt = :v WHERE id = :id');
    $stmt->bindValue(':v', $val, SQLITE3_INTEGER);
    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $stmt->execute();
    echo json_encode(['success' => true, 'hide_read_receipt' => $val]);
    exit;
}

if ($action === 'change_superadmin_pin') {
    require_once __DIR__ . '/../includes/superadmin_gate.php';
    $stmt = $db->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $userRow = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$userRow || !isSuperAdminRole($userRow)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Hanya SuperAdmin yang dapat mengubah PIN ini.']);
        exit;
    }
    $username = (string)$userRow['username'];
    $currentPin = trim((string)($input['current_pin'] ?? ''));
    $newPin = trim((string)($input['new_pin'] ?? ''));
    $confirmPin = trim((string)($input['confirm_pin'] ?? ''));

    if (hasSuperAdminGateConfigured($username)) {
        if (!isValidSuperAdminPin($currentPin) || !verifySuperAdminGatePin($username, $currentPin)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'PIN saat ini salah.']);
            exit;
        }
    }

    if (!isValidSuperAdminPin($newPin)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'PIN baru harus terdiri dari tepat 6 digit angka (0-9).']);
        exit;
    }

    if ($newPin !== $confirmPin) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Konfirmasi PIN baru tidak cocok.']);
        exit;
    }

    try {
        saveSuperAdminGatePin($username, $newPin);
        logSecurityAudit('superadmin_pin_change_success', [
            'user_id' => $uid,
            'username' => $username,
        ]);
        echo json_encode(['success' => true, 'message' => 'PIN SuperAdmin berhasil diperbarui.']);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui PIN: ' . $e->getMessage()]);
        exit;
    }
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid action']);
