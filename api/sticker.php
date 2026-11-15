<?php
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';

header('Content-Type: application/json; charset=utf-8');

requireAuthUser();

$uid = (int)$_SESSION['user_id'];
$uStmt = $db->prepare('SELECT is_active, is_kids_restricted FROM users WHERE id = :id LIMIT 1');
$uStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$uRes = $uStmt->execute();
$userRow = $uRes ? $uRes->fetchArray(SQLITE3_ASSOC) : false;
if (!$userRow || (int)($userRow['is_active'] ?? 0) !== 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akun sedang tidak aktif.']);
    exit;
}
if ((int)($userRow['is_kids_restricted'] ?? 0) === 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Fitur stiker tidak tersedia untuk akun KIDS.']);
    exit;
}

$perks = getUserTierPerks($db, $uid);
$limit = (int)$perks['sticker_monthly_limit'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jsonPayload = readJsonInput();
    requireCsrfRequest($jsonPayload);
    $input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;

    $action = trim((string)($input['action'] ?? 'upload'));
    if ($action === 'delete') {
        $stickerId = (int)($input['sticker_id'] ?? 0);
        $ok = $stickerId > 0 ? deleteSticker($stiker_db, $stickerId, $uid) : false;
        echo json_encode([
            'success' => $ok,
            'used' => getMonthlyStickerUsage($stiker_db, $uid),
            'limit' => $limit,
            'error' => $ok ? '' : 'Stiker tidak ditemukan.'
        ]);
        exit;
    }

    $name = trim((string)($input['sticker_name'] ?? 'My Sticker'));
    if (empty($_FILES['sticker_file'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Pilih file gambar stiker.']);
        exit;
    }
    $res = uploadSticker($stiker_db, $_FILES['sticker_file'], $uid, $name, $limit);
    if (!$res['success']) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $res['error'],
            'used' => getMonthlyStickerUsage($stiker_db, $uid),
            'limit' => $limit
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'path' => $res['path'],
        'used' => getMonthlyStickerUsage($stiker_db, $uid),
        'limit' => $limit,
        'stickers' => getUserStickers($stiker_db, $uid)
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'tier' => $perks['tier'],
    'used' => getMonthlyStickerUsage($stiker_db, $uid),
    'limit' => $limit,
    'stickers' => getUserStickers($stiker_db, $uid)
]);
