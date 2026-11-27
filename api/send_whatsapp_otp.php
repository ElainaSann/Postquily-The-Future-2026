<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = is_array(readJsonInput()) ? array_merge($_POST, readJsonInput()) : $_POST;

if (!verifyCsrfToken((string)($input['csrf_token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Silakan muat ulang halaman.']);
    exit;
}

$phone = trim((string)($input['phone'] ?? ''));
$cleanPhone = preg_replace('/[^0-9]/', '', $phone);
if (strlen($cleanPhone) < 9 || strlen($cleanPhone) > 16) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Nomor WhatsApp tidak valid (minimal 9 digit).']);
    exit;
}

$ip = getClientIp();
$rateBucket = 'wa_otp:' . ($ip !== '' ? $ip : 'unknown');
if (!rateLimitCheck($db, $rateBucket, 5, 300)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan OTP. Silakan tunggu 5 menit.']);
    exit;
}
rateLimitRecord($db, $rateBucket, 300);

// Generate 6-digit OTP
$otp = (string)random_int(100000, 999999);
$expiresAt = date('Y-m-d H:i:s', time() + 300);

// Invalidate previous unused OTPs for this phone
$stmtDel = $db->prepare('UPDATE whatsapp_otp SET used = 1 WHERE phone = :p AND used = 0');
if ($stmtDel) {
    $stmtDel->bindValue(':p', $cleanPhone, SQLITE3_TEXT);
    $stmtDel->execute();
}

// Insert new OTP
$stmt = $db->prepare('INSERT INTO whatsapp_otp (phone, otp_code, expires_at) VALUES (:p, :c, :e)');
if ($stmt) {
    $stmt->bindValue(':p', $cleanPhone, SQLITE3_TEXT);
    $stmt->bindValue(':c', $otp, SQLITE3_TEXT);
    $stmt->bindValue(':e', $expiresAt, SQLITE3_TEXT);
    $stmt->execute();
}

$sendResult = sendWhatsAppOtp($cleanPhone, $otp);
if (!$sendResult['success']) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $sendResult['error'] ?? 'Gagal mengirim OTP via WhatsApp.']);
    exit;
}

logSecurityAudit('whatsapp_otp_sent', ['phone' => substr($cleanPhone, 0, 4) . '****' . substr($cleanPhone, -2)]);

echo json_encode(['success' => true, 'message' => 'Kode OTP WhatsApp berhasil dikirim ke nomor Anda!']);
