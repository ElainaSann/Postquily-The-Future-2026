<?php
/**
 * SMTP Test Script - Restricted to authenticated superadmin via POST + CSRF.
 */
@ini_set('display_errors', '0');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/smtp_mailer.php';

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
if (!isSuperAdmin()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}
requireCsrfRequest($jsonPayload);

echo "<pre style='font-family:monospace;font-size:13px;padding:20px;background:#111;color:#0f0;'>";
echo "=== Postquily SMTP Test ===\n\n";

echo "SMTP_HOST: " . htmlspecialchars((string)SMTP_HOST, ENT_QUOTES, 'UTF-8') . "\n";
echo "SMTP_PORT: " . (int)SMTP_PORT . "\n\n";

echo "--- Step 1: DNS Resolution ---\n";
$ip = smtpResolveHost(SMTP_HOST);
echo "Resolved IP: " . htmlspecialchars((string)$ip, ENT_QUOTES, 'UTF-8') . "\n\n";

echo "--- Step 2: Connection Test ---\n";
$fp = smtpConnect();

if ($fp) {
    echo "✓ Connected & authenticated!\n\n";

    echo "--- Step 3: Sending test email ---\n";
    $testEmail = SMTP_USER;
    $testSubject = "Postquily SMTP Test - " . date('Y-m-d H:i:s');
    $testHtml = emailLayout('SMTP Test', 'Developer', '
        <h1 style="font-size:22px;font-weight:800;color:#000;margin:0 0 12px;">SMTP Berhasil! &#10003;</h1>
        <p style="color:#666;font-size:14px;line-height:1.6;">Email test ini dikirim dari Postquily SMTP.</p>
        <div style="background:#f0f8ff;border-radius:12px;padding:16px;margin:16px 0;text-align:left;">
            <p style="margin:0;font-size:13px;color:#333;"><strong>Waktu:</strong> ' . date('Y-m-d H:i:s') . '</p>
            <p style="margin:4px 0 0;font-size:13px;color:#333;"><strong>Server:</strong> ' . htmlspecialchars((string)SMTP_HOST, ENT_QUOTES, 'UTF-8') . ':' . (int)SMTP_PORT . '</p>
            <p style="margin:4px 0 0;font-size:13px;color:#333;"><strong>Resolved IP:</strong> ' . htmlspecialchars((string)$ip, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
    ');

    $result = smtpSendMail($testEmail, $testSubject, $testHtml);

    if ($result) {
        echo "✓ Test email sent successfully!\n";
    } else {
        echo "✗ Send failed - check server SMTP error log\n";
    }
} else {
    echo "✗ Connection failed!\n";
}

echo "\n--- Diagnostics ---\n";
echo "OpenSSL: " . (extension_loaded('openssl') ? 'YES' : 'NO') . "\n";
echo "fsockopen: " . (function_exists('fsockopen') ? 'YES' : 'NO') . "\n";
echo "</pre>";
