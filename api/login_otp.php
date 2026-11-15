<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/superadmin_gate.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: ../index.php?otp_error=' . urlencode('Invalid request'));
    exit;
}

if (!isset($_SESSION['pending_otp_user_id']) || !isset($_SESSION['otp_user_data'])) {
    header('Location: ../index.php?otp_error=' . urlencode('No pending login. Please login again.'));
    exit;
}

$otpCode = trim($_POST['otp_code'] ?? '');
$userId = (int)$_SESSION['pending_otp_user_id'];
$userData = $_SESSION['otp_user_data'];

$ip = getClientIp();
$userBucket = 'login_otp:u:' . $userId;
$ipBucket = 'login_otp:ip:' . ($ip !== '' ? $ip : 'unknown');

$expirePendingOtps = static function (SQLite3 $db, int $uid): void {
    $expStmt = $db->prepare("UPDATE email_otp SET used = 1 WHERE user_id = :uid AND purpose = 'login' AND used = 0");
    if ($expStmt) {
        $expStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $expStmt->execute();
    }
    unset($_SESSION['pending_otp_user_id'], $_SESSION['pending_otp_username'], $_SESSION['otp_user_data']);
};

if (!rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
    logSecurityAudit('login_otp_lockout', ['target_user_id' => $userId, 'reason' => 'rate_limit_exceeded']);
    $expirePendingOtps($db, $userId);
    header('Location: ../index.php?otp_error=' . urlencode('Too many failed OTP attempts. Please login again.'));
    exit;
}

if (strlen($otpCode) !== 6 || !ctype_digit($otpCode)) {
    logSecurityAudit('login_otp_failure', ['target_user_id' => $userId, 'reason' => 'invalid_format']);
    rateLimitRecord($db, $userBucket, 900);
    rateLimitRecord($db, $ipBucket, 900);
    if (!rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
        logSecurityAudit('login_otp_lockout', ['target_user_id' => $userId, 'reason' => 'max_attempts_exceeded']);
        $expirePendingOtps($db, $userId);
        header('Location: ../index.php?otp_error=' . urlencode('Too many failed OTP attempts. Please login again.'));
        exit;
    }
    header('Location: ../index.php?otp_pending=1&otp_error=' . urlencode('Invalid code format. Enter 6 digits.'));
    exit;
}

$stmt = $db->prepare("SELECT id FROM email_otp WHERE user_id = :uid AND otp_code = :otp AND purpose = 'login' AND used = 0 AND expires_at > datetime('now')");
$stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
$stmt->bindValue(':otp', $otpCode);
$otpRow = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$otpRow) {
    logSecurityAudit('login_otp_failure', ['target_user_id' => $userId, 'reason' => 'invalid_or_expired_code']);
    rateLimitRecord($db, $userBucket, 900);
    rateLimitRecord($db, $ipBucket, 900);
    if (!rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
        logSecurityAudit('login_otp_lockout', ['target_user_id' => $userId, 'reason' => 'max_attempts_exceeded']);
        $expirePendingOtps($db, $userId);
        header('Location: ../index.php?otp_error=' . urlencode('Too many failed OTP attempts. Please login again.'));
        exit;
    }
    header('Location: ../index.php?otp_pending=1&otp_error=' . urlencode('Invalid or expired code. Please try again.'));
    exit;
}

// Mark OTP as used
$updateOtp = $db->prepare("UPDATE email_otp SET used = 1 WHERE id = :id");
$updateOtp->bindValue(':id', $otpRow['id'], SQLITE3_INTEGER);
$updateOtp->execute();

// OTP valid — save the device IP to the whitelist and complete the login
trustIp($db, (int)$userData['id'], getClientIp());

// Cleanup pending OTP session keys before completing or staging gate
unset($_SESSION['pending_otp_user_id'], $_SESSION['pending_otp_username'], $_SESSION['otp_user_data']);

if (isSuperAdminRole($userData)) {
    beginSuperAdminGateChallenge($userData, 'index.php');
    header('Location: ../superadmin_gate.php');
    exit;
}

completeLogin($db, $analytics_db, $userData);

header('Location: ../index.php');
exit;
