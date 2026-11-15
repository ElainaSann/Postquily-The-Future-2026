<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid request. Please refresh the page.']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'request') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Masukkan alamat email yang valid.']);
        exit;
    }

    $times = $_SESSION['reset_request_times'] ?? [];
    $valid = [];
    foreach ($times as $t) {
        if ($t > time() - 600) $valid[] = $t;
    }
    if (count($valid) >= 5) {
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak permintaan. Coba lagi beberapa menit lagi.']);
        exit;
    }
    $valid[] = time();
    $_SESSION['reset_request_times'] = $valid;

    $stmt = $db->prepare('SELECT id, username, email FROM users WHERE email = :e');
    $stmt->bindValue(':e', $email);
    $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if ($user) {
        $stmt = $db->prepare("SELECT created_at FROM email_otp WHERE user_id = :uid AND purpose = 'password_reset' ORDER BY id DESC LIMIT 1");
        $stmt->bindValue(':uid', (int)$user['id'], SQLITE3_INTEGER);
        $last = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if ($last && (time() - strtotime($last['created_at'])) < 60) {
            echo json_encode(['success' => false, 'message' => 'Mohon tunggu 1 menit sebelum mengirim ulang kode.']);
            exit;
        }

        require_once __DIR__ . '/../includes/smtp_mailer.php';
        $otp = generateLoginOtp();
        $expiresAt = date('Y-m-d H:i:s', time() + 300);

        $otpStmt = $db->prepare("INSERT INTO email_otp (user_id, otp_code, purpose, expires_at) VALUES (:uid, :otp, 'password_reset', :exp)");
        $otpStmt->bindValue(':uid', (int)$user['id'], SQLITE3_INTEGER);
        $otpStmt->bindValue(':otp', $otp);
        $otpStmt->bindValue(':exp', $expiresAt);
        $otpStmt->execute();

        sendPasswordResetOtpEmail($user['email'], $user['username'], $otp);
    }

    unset($_SESSION['reset_verify_attempts_' . md5($email)]);
    echo json_encode(['success' => true, 'message' => 'Kode verifikasi sudah dikirim ke email kamu.']);
    exit;
}

if ($action === 'verify') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $otpCode = trim($_POST['code'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otpCode)) {
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid.']);
        exit;
    }

    $attemptKey = 'reset_verify_attempts_' . md5($email);
    $attempts = (int)($_SESSION[$attemptKey] ?? 0);
    if ($attempts >= 5) {
        echo json_encode(['success' => false, 'message' => 'Terlalu banyak percobaan. Silakan minta kode baru.']);
        exit;
    }

    $stmt = $db->prepare('SELECT id FROM users WHERE email = :e');
    $stmt->bindValue(':e', $email);
    $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$user) {
        $_SESSION[$attemptKey] = $attempts + 1;
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid atau sudah kedaluwarsa.']);
        exit;
    }

    $otpStmt = $db->prepare("SELECT id FROM email_otp WHERE user_id = :uid AND otp_code = :otp AND purpose = 'password_reset' AND used = 0 AND expires_at > datetime('now')");
    $otpStmt->bindValue(':uid', (int)$user['id'], SQLITE3_INTEGER);
    $otpStmt->bindValue(':otp', $otpCode);
    $otpRow = $otpStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$otpRow) {
        $_SESSION[$attemptKey] = $attempts + 1;
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid atau sudah kedaluwarsa.']);
        exit;
    }

    unset($_SESSION[$attemptKey]);
    echo json_encode(['success' => true, 'message' => 'Kode benar. Silakan buat password baru.']);
    exit;
}

if ($action === 'reset') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $otpCode = trim($_POST['code'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otpCode)) {
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid.']);
        exit;
    }
    if (strlen($password) < 6) {
        echo json_encode(['success' => false, 'message' => 'Password baru minimal 6 karakter.']);
        exit;
    }
    if ($password !== $confirm) {
        echo json_encode(['success' => false, 'message' => 'Konfirmasi password tidak cocok.']);
        exit;
    }

    $stmt = $db->prepare('SELECT id FROM users WHERE email = :e');
    $stmt->bindValue(':e', $email);
    $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid atau sudah kedaluwarsa.']);
        exit;
    }

    $otpStmt = $db->prepare("SELECT id FROM email_otp WHERE user_id = :uid AND otp_code = :otp AND purpose = 'password_reset' AND used = 0 AND expires_at > datetime('now')");
    $otpStmt->bindValue(':uid', (int)$user['id'], SQLITE3_INTEGER);
    $otpStmt->bindValue(':otp', $otpCode);
    $otpRow = $otpStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$otpRow) {
        echo json_encode(['success' => false, 'message' => 'Kode tidak valid atau sudah kedaluwarsa.']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $upd = $db->prepare('UPDATE users SET password = :p WHERE id = :id');
    $upd->bindValue(':p', $hash);
    $upd->bindValue(':id', (int)$user['id'], SQLITE3_INTEGER);
    $upd->execute();

    $useOtp = $db->prepare('UPDATE email_otp SET used = 1 WHERE id = :id');
    $useOtp->bindValue(':id', (int)$otpRow['id'], SQLITE3_INTEGER);
    $useOtp->execute();

    unset($_SESSION['reset_password_email']);
    unset($_SESSION['reset_verify_attempts_' . md5($email)]);

    echo json_encode(['success' => true, 'message' => 'Password berhasil diganti. Silakan login dengan password baru.']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request.']);
