<?php
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$uid = (int)$_SESSION['user_id'];
$input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;
$action = trim((string)($input['action'] ?? ''));

if ($action === 'checkin') {
    $res = performDailyCheckin($db, $uid);
    http_response_code((int)($res['http'] ?? 200));
    echo json_encode($res);
    exit;
}

if ($action === 'claim_quest') {
    $questKey = trim((string)($input['quest_key'] ?? ''));
    if ($questKey === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Quest key tidak valid.']);
        exit;
    }
    $res = claimQuestReward($db, $stiker_db ?? null, $uid, $questKey);
    http_response_code((int)($res['http'] ?? 200));
    echo json_encode($res);
    exit;
}

if ($action === 'set_ql_timezone') {
    $targetTz = trim((string)($input['target_tz'] ?? ''));
    $shiftHour = trim((string)($input['shift_hour'] ?? ''));
    $res = changeUserQlTimezone($db, $uid, $targetTz, $shiftHour);
    http_response_code((int)($res['http'] ?? 200));
    echo json_encode($res);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Aksi tidak dikenal.']);
