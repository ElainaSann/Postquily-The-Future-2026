<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

requireAuthUser();

$uid = (int)$_SESSION['user_id'];
$jsonPayload = ($_SERVER['REQUEST_METHOD'] === 'POST') ? readJsonInput() : null;
$action = $_POST['action'] ?? ($jsonPayload['action'] ?? ($_GET['action'] ?? ''));

if ($action === 'list') {
    $stmt = $db->prepare('SELECT * FROM user_devices WHERE user_id = :uid ORDER BY last_login DESC');
    $stmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $devices = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $devices[] = $row;
    }
    echo json_encode(['success' => true, 'devices' => $devices]);
    exit;
}

if ($action === 'register') {
    requirePostMethod();
    requireCsrfRequest($jsonPayload);

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $browser = detectBrowser($ua);
    $deviceName = getDeviceName($ua);
    $ip = getClientIp();

    $chkStmt = $db->prepare('SELECT id FROM user_devices WHERE user_id = :uid AND browser = :br AND device_name = :dn LIMIT 1');
    $chkStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $chkStmt->bindValue(':br', $browser);
    $chkStmt->bindValue(':dn', $deviceName);
    $existing = $chkStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if ($existing) {
        $updStmt = $db->prepare("UPDATE user_devices SET last_login = datetime('now'), ip_address = :ip WHERE id = :id");
        $updStmt->bindValue(':ip', $ip);
        $updStmt->bindValue(':id', (int)$existing['id'], SQLITE3_INTEGER);
        $updStmt->execute();
    } else {
        $stmt = $db->prepare("INSERT INTO user_devices (user_id, device_name, browser, ip_address, last_login) VALUES (:uid, :dn, :br, :ip, datetime('now'))");
        $stmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $stmt->bindValue(':dn', $deviceName);
        $stmt->bindValue(':br', $browser);
        $stmt->bindValue(':ip', $ip);
        $stmt->execute();
    }

    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'remove') {
    requirePostMethod();
    requireCsrfRequest($jsonPayload);

    $id = (int)($_POST['id'] ?? ($jsonPayload['id'] ?? 0));
    if (!$id) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Device ID required']);
        exit;
    }

    $stmt = $db->prepare("DELETE FROM user_devices WHERE id = :id AND user_id = :uid");
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $stmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $stmt->execute();

    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
