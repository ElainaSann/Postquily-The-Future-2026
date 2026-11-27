<?php
/**
 * API Gateway for WhatsApp Bot administration (Developer only).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_handler.php';

if (!isAdmin() || !isDeveloper()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akses ditolak: Menu ini khusus role Developer.']);
    exit;
}

$botPort = (int)(defined('WA_BOT_PORT') ? WA_BOT_PORT : 3001);
$botBaseUrl = "http://127.0.0.1:{$botPort}";

$action = $_REQUEST['action'] ?? 'status';

function callBotEndpoint(string $url, string $method = 'GET', ?array $payload = null, int $timeout = 10): array {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL tidak tersedia pada server.'];
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($payload !== null) {
            $jsonData = json_encode($payload);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($jsonData)
            ]);
        }
    }

    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return [
            'ok' => false,
            'error' => "Gagal terhubung ke service wa-bot ({$err}). Pastikan service postquily-wa aktif."
        ];
    }

    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'raw' => $raw,
            'error' => 'Respon dari wa-bot bukan format JSON valid.'
        ];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'data' => $data];
}

// 1. Get Status
if ($action === 'status') {
    $res = callBotEndpoint("{$botBaseUrl}/status", 'GET', null, 4);
    if (!$res['ok']) {
        echo json_encode([
            'success' => false,
            'botRunning' => false,
            'error' => $res['error']
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'botRunning' => true,
        'bot' => $res['data']
    ]);
    exit;
}

// From here onwards, actions modify state so require CSRF verification
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Metode HTTP tidak diizinkan.']);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token CSRF tidak valid. Silakan refresh halaman.']);
    exit;
}

// 2. Request Pairing Code
if ($action === 'pair') {
    $phone = trim((string)($_POST['phone'] ?? ''));
    $force = !empty($_POST['force']);

    if ($phone === '') {
        echo json_encode(['success' => false, 'error' => 'Nomor WhatsApp wajib diisi.']);
        exit;
    }

    $res = callBotEndpoint("{$botBaseUrl}/pair", 'POST', [
        'phone' => $phone,
        'force' => $force
    ], 25);

    if (!$res['ok']) {
        echo json_encode([
            'success' => false,
            'error' => $res['error'] ?? 'Gagal meminta kode pairing dari bot.'
        ]);
        exit;
    }

    $botData = $res['data'];
    if (empty($botData['success'])) {
        echo json_encode([
            'success' => false,
            'error' => $botData['error'] ?? 'Gagal membuat kode pairing WhatsApp.'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'code' => $botData['code'] ?? '',
        'rawCode' => $botData['rawCode'] ?? '',
        'phone' => $botData['phone'] ?? $phone,
        'registered' => !empty($botData['registered']),
        'message' => $botData['message'] ?? 'Kode pairing berhasil dibuat.'
    ]);
    exit;
}

// 3. Disconnect / Reset Bot
if ($action === 'disconnect') {
    $res = callBotEndpoint("{$botBaseUrl}/logout", 'POST', [], 10);
    if (!$res['ok']) {
        echo json_encode([
            'success' => false,
            'error' => $res['error'] ?? 'Gagal memutuskan bot.'
        ]);
        exit;
    }

    $botData = $res['data'];
    echo json_encode([
        'success' => !empty($botData['success']),
        'message' => $botData['message'] ?? 'Bot WhatsApp berhasil diputus / di-reset.'
    ]);
    exit;
}

// 4. Test Send OTP / Message
if ($action === 'test_otp') {
    $phone = trim((string)($_POST['phone'] ?? ''));
    if ($phone === '') {
        echo json_encode(['success' => false, 'error' => 'Nomor WhatsApp tujuan wajib diisi.']);
        exit;
    }

    $testCode = (string)mt_rand(100000, 999999);
    $sendRes = sendWhatsAppOtp($phone, $testCode);

    if (!empty($sendRes['success'])) {
        echo json_encode([
            'success' => true,
            'code' => $testCode,
            'message' => "Pesan uji coba OTP ({$testCode}) berhasil dikirim ke {$phone} via WhatsApp!"
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => $sendRes['error'] ?? 'Gagal mengirim pesan uji coba ke nomor tersebut.'
        ]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Aksi tidak dikenali.']);
