<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/superadmin_gate.php';

header('Content-Type: application/json');

$jsonPayload = ($_SERVER['REQUEST_METHOD'] === 'POST') ? readJsonInput() : null;
$action = $_POST['action'] ?? ($jsonPayload['action'] ?? ($_GET['action'] ?? ''));

if ($action === 'create') {
    $ip = getClientIp();
    $bucket = 'qr_create:' . ($ip !== '' ? $ip : 'unknown');
    if (!rateLimitCheck($db, $bucket, 20, 300)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many QR requests. Please wait.']);
        exit;
    }
    rateLimitRecord($db, $bucket, 300);

    $expireCode = $_POST['expire_code'] ?? ($jsonPayload['expire_code'] ?? ($_GET['expire_code'] ?? ''));
    if ($expireCode) {
        $stmt = $db->prepare("UPDATE qr_sessions SET status = 'expired' WHERE code = :code AND status = 'pending'");
        $stmt->bindValue(':code', $expireCode);
        $stmt->execute();
    }

    $code = substr(bin2hex(random_bytes(4)), 0, 8);
    $token = bin2hex(random_bytes(32));
    $expires = gmdate('Y-m-d H:i:s', time() + 300);

    $stmt = $db->prepare("INSERT INTO qr_sessions (code, token, status, expires_at) VALUES (:code, :token, 'pending', :expires)");
    $stmt->bindValue(':code', $code);
    $stmt->bindValue(':token', $token);
    $stmt->bindValue(':expires', $expires);
    $stmt->execute();

    echo json_encode(['success' => true, 'code' => $code, 'token' => $token]);
    exit;
}

if ($action === 'check') {
    $code = $_GET['code'] ?? '';
    if (!$code) {
        echo json_encode(['success' => false, 'message' => 'Code required']);
        exit;
    }

    $db->exec("UPDATE qr_sessions SET status = 'expired' WHERE expires_at < datetime('now') AND status = 'pending'");

    $stmt = $db->prepare("SELECT * FROM qr_sessions WHERE code = :code");
    $stmt->bindValue(':code', $code);
    $session = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if (!$session) {
        echo json_encode(['success' => false, 'message' => 'Invalid session']);
        exit;
    }

    if ($session['status'] === 'expired') {
        echo json_encode(['success' => true, 'status' => 'expired']);
        exit;
    }

    if ($session['status'] === 'approved' && $session['user_id']) {
        $userStmt = $db->prepare("SELECT id, username, role, avatar_url, multi_layer_security, onboarded, date_of_birth, is_kids_restricted, is_permanent_ban FROM users WHERE id = :id AND is_active = 1");
        $userStmt->bindValue(':id', $session['user_id'], SQLITE3_INTEGER);
        $user = $userStmt->execute()->fetchArray(SQLITE3_ASSOC);

        if (!$user || !empty($user['is_permanent_ban'])) {
            echo json_encode(['success' => true, 'status' => 'expired', 'message' => 'Account inactive']);
            exit;
        }

        // Consume the approved QR session atomically so the code cannot be replayed
        $consumeStmt = $db->prepare("UPDATE qr_sessions SET status = 'used' WHERE id = :id AND status = 'approved'");
        $consumeStmt->bindValue(':id', (int)$session['id'], SQLITE3_INTEGER);
        $consumeStmt->execute();
        if ($db->changes() < 1) {
            echo json_encode(['success' => true, 'status' => 'expired', 'message' => 'QR session already used']);
            exit;
        }

        if (isSuperAdminRole($user)) {
            beginSuperAdminGateChallenge($user, 'index.php');
            echo json_encode([
                'success' => true,
                'status' => 'approved',
                'redirect' => 'superadmin_gate.php',
                'username' => $user['username']
            ]);
            exit;
        }

        completeLogin($db, $analytics_db, [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'avatar_url' => $user['avatar_url'] ?? '',
            'multi_layer_security' => (int)($user['multi_layer_security'] ?? 0),
            'onboarded' => isset($user['onboarded']) ? (int)$user['onboarded'] : 0,
            'date_of_birth' => $user['date_of_birth'] ?? '',
            'is_kids_restricted' => (int)($user['is_kids_restricted'] ?? 0),
        ]);

        echo json_encode([
            'success' => true,
            'status' => 'approved',
            'username' => $user['username']
        ]);
        exit;
    }

    echo json_encode(['success' => true, 'status' => $session['status']]);
    exit;
}

if ($action === 'approve') {
    requirePostMethod();
    requireAuthUser();
    requireCsrfRequest($jsonPayload);

    $code = (string)($_POST['code'] ?? ($jsonPayload['code'] ?? ''));
    $token = (string)($_POST['token'] ?? ($jsonPayload['token'] ?? ''));

    if (!$code || !$token) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Code and token required']);
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM qr_sessions WHERE code = :code AND token = :token");
    $stmt->bindValue(':code', $code);
    $stmt->bindValue(':token', $token);
    $session = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if (!$session) {
        echo json_encode(['success' => false, 'message' => 'Invalid QR code']);
        exit;
    }

    if ($session['status'] !== 'pending') {
        echo json_encode(['success' => false, 'message' => 'QR code already used or expired']);
        exit;
    }

    if (strtotime($session['expires_at']) < time()) {
        $stmtExp = $db->prepare("UPDATE qr_sessions SET status = 'expired' WHERE id = :id");
        $stmtExp->bindValue(':id', $session['id'], SQLITE3_INTEGER);
        $stmtExp->execute();
        echo json_encode(['success' => false, 'message' => 'QR code expired']);
        exit;
    }

    $uid = (int)$_SESSION['user_id'];
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $browser = detectBrowser($ua);
    $deviceName = getDeviceName($ua);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $stmtUpd = $db->prepare("UPDATE qr_sessions SET status = 'approved', user_id = :uid, approved_at = datetime('now'), device_info = :dinfo WHERE id = :id");
    $stmtUpd->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $stmtUpd->bindValue(':dinfo', "$browser on $deviceName");
    $stmtUpd->bindValue(':id', $session['id'], SQLITE3_INTEGER);
    $stmtUpd->execute();

    $stmtDev = $db->prepare("SELECT id FROM user_devices WHERE user_id = :uid AND browser = :browser AND device_name = :dname");
    $stmtDev->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $stmtDev->bindValue(':browser', $browser);
    $stmtDev->bindValue(':dname', $deviceName);
    $existingDevice = $stmtDev->execute()->fetchArray(SQLITE3_ASSOC);

    if ($existingDevice) {
        $stmtDevUpd = $db->prepare("UPDATE user_devices SET last_login = datetime('now'), ip_address = :ip WHERE id = :id");
        $stmtDevUpd->bindValue(':ip', $ip);
        $stmtDevUpd->bindValue(':id', $existingDevice['id'], SQLITE3_INTEGER);
        $stmtDevUpd->execute();
    } else {
        $stmtDevIns = $db->prepare("INSERT INTO user_devices (user_id, device_name, browser, ip_address, last_login) VALUES (:uid, :dname, :browser, :ip, datetime('now'))");
        $stmtDevIns->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $stmtDevIns->bindValue(':dname', $deviceName);
        $stmtDevIns->bindValue(':browser', $browser);
        $stmtDevIns->bindValue(':ip', $ip);
        $stmtDevIns->execute();
    }

    echo json_encode(['success' => true, 'status' => 'approved']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
