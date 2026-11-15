<?php
require __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
if ($limit < 1) $limit = 1;
if ($limit > 100) $limit = 100;

$type = trim($_GET['type'] ?? '');
$all = isset($_GET['all']) && (int)$_GET['all'] === 1;

$sql = "SELECT id, title, message, type, is_active, created_by, created_at FROM alerts";
$where = [];
$params = [];
if (!$all) $where[] = "is_active = 1";
if ($type !== '') {
    $where[] = "type = :type";
    $params[':type'] = $type;
}
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY created_at DESC LIMIT :limit";

$stmt = $db->prepare($sql);
$stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$res = $stmt->execute();

$alerts = [];
while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
    $alerts[] = [
        'id'         => (int)$row['id'],
        'title'      => $row['title'],
        'message'    => $row['message'],
        'type'       => $row['type'],
        'is_active'  => (int)$row['is_active'] === 1,
        'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
        'created_at' => $row['created_at'],
    ];
}

echo json_encode([
    'status' => 'success',
    'count'  => count($alerts),
    'data'   => $alerts,
]);
