<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireCsrfRequest($jsonPayload);

$uid = (int)($_SESSION['user_id'] ?? 0);
$ip = getClientIp();
$bucket = $uid > 0 ? ('error_report:u:' . $uid) : ('error_report:ip:' . ($ip !== '' ? $ip : 'unknown'));

if (!rateLimitCheck($db, $bucket, 5, 600)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many error reports. Please try again later.']);
    exit;
}

$detail = trim((string)($_POST['detail'] ?? ($jsonPayload['detail'] ?? '')));

if ($detail === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No error detail provided']);
    exit;
}

rateLimitRecord($db, $bucket, 600);
$detail = function_exists('mb_substr') ? mb_substr($detail, 0, 5000) : substr($detail, 0, 5000);

$subject = 'Postquily Error Report';
$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
    body{font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:0}
    .container{max-width:480px;margin:40px auto;background:#fff;border-radius:16px;padding:32px;box-shadow:0 4px 24px rgba(0,0,0,.08)}
    h1{font-size:20px;font-weight:800;margin:0 0 16px}
    pre{background:#f5f5f5;padding:16px;border-radius:8px;font-size:13px;white-space:pre-wrap;word-break:break-all}
</style></head><body>
<div class="container">
    <h1>Postquily Error Report</h1>
    <pre>' . htmlspecialchars($detail) . '</pre>
</div>
</body></html>';

$ch = curl_init('https://api.resend.com/emails');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'from' => 'onboarding@resend.dev',
    'to' => ['silokusuma17@gmail.com'],
    'subject' => $subject,
    'html' => $html,
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . RESEND_API_KEY,
    'Content-Type: application/json',
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode === 200) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to send email']);
}
