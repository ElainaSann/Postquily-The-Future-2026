<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/superadmin_gate.php';

$pending = $_SESSION['pending_superadmin_gate'] ?? null;
if (
    !is_array($pending)
    || empty($pending['user_data'])
    || !is_array($pending['user_data'])
    || (int)($pending['user_data']['id'] ?? 0) <= 0
    || trim((string)($pending['user_data']['username'] ?? '')) === ''
    || !isSuperAdminRole($pending['user_data'])
    || (time() - (int)($pending['created_at'] ?? 0)) > 900
) {
    unset($_SESSION['pending_superadmin_gate']);
    header('Location: index.php');
    exit;
}

$userData = $pending['user_data'];
$uid = (int)$userData['id'];
$username = (string)$userData['username'];
$redirectAfter = (string)($pending['redirect_after'] ?? 'index.php');
if ($redirectAfter === '' || str_contains($redirectAfter, '://') || str_starts_with($redirectAfter, '//') || str_contains($redirectAfter, "\n") || str_contains($redirectAfter, "\r")) {
    $redirectAfter = 'index.php';
}
if (str_starts_with($redirectAfter, '../')) {
    $redirectAfter = 'index.php';
}

$ip = getClientIp();
$userBucket = 'superadmin_gate:u:' . $uid;
$ipBucket = 'superadmin_gate:ip:' . ($ip !== '' ? $ip : 'unknown');

$gateConfigured = hasSuperAdminGateConfigured($username);
$errorMsg = '';
$lockedOut = false;

if (!rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
    logSecurityAudit('superadmin_gate_lockout', [
        'target_user_id' => $uid,
        'target_username' => $username,
        'reason' => 'rate_limit_exceeded',
    ]);
    unset($_SESSION['pending_superadmin_gate']);
    $lockedOut = true;
    $errorMsg = 'Terlalu banyak percobaan gagal. Silakan tunggu 15 menit dan login ulang.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel'])) {
        unset($_SESSION['pending_superadmin_gate']);
        header('Location: index.php');
        exit;
    }

    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        logSecurityAudit('superadmin_gate_failure', [
            'target_user_id' => $uid,
            'target_username' => $username,
            'reason' => 'invalid_csrf',
        ]);
        $errorMsg = 'Invalid CSRF token. Muat ulang halaman dan coba lagi.';
    } elseif ($lockedOut || !rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
        logSecurityAudit('superadmin_gate_lockout', [
            'target_user_id' => $uid,
            'target_username' => $username,
            'reason' => 'rate_limit_exceeded',
        ]);
        unset($_SESSION['pending_superadmin_gate']);
        $lockedOut = true;
        $errorMsg = 'Terlalu banyak percobaan gagal. Silakan tunggu 15 menit dan login ulang.';
    } elseif (!$gateConfigured) {
        // Admin creates their own PIN
        $newPin = trim((string)($_POST['new_pin'] ?? ''));
        $confirmPin = trim((string)($_POST['confirm_pin'] ?? ''));

        if (!isValidSuperAdminPin($newPin)) {
            $errorMsg = 'PIN harus terdiri dari tepat 6 digit angka (0-9).';
        } elseif ($newPin !== $confirmPin) {
            $errorMsg = 'Konfirmasi PIN tidak cocok. Silakan masukkan ulang.';
        } else {
            try {
                saveSuperAdminGatePin($username, $newPin);
                $gateConfigured = true;

                // Re-verify active superadmin status from DB before establishing session
                $stmt = $db->prepare('SELECT id, username, role, avatar_url, multi_layer_security, onboarded, date_of_birth, is_kids_restricted, is_active, is_permanent_ban FROM users WHERE id = :id LIMIT 1');
                $freshUser = false;
                if ($stmt) {
                    $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
                    $freshUser = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
                }
                if (
                    !$freshUser
                    || !isSuperAdminRole($freshUser)
                    || (int)($freshUser['is_active'] ?? 0) !== 1
                    || (int)($freshUser['is_permanent_ban'] ?? 0) !== 0
                ) {
                    logSecurityAudit('superadmin_gate_failure', [
                        'target_user_id' => $uid,
                        'target_username' => $username,
                        'reason' => 'account_ineligible',
                    ]);
                    unset($_SESSION['pending_superadmin_gate']);
                    $lockedOut = true;
                    $errorMsg = 'Akun tidak memenuhi syarat akses SuperAdmin.';
                } else {
                    logSecurityAudit('superadmin_gate_setup_success', [
                        'target_user_id' => (int)$freshUser['id'],
                        'target_username' => (string)$freshUser['username'],
                    ]);
                    $_SESSION['_superadmin_gate_passed'] = true;
                    $_SESSION['_superadmin_gate_user_id'] = (int)$freshUser['id'];
                    completeLogin($db, $analytics_db, [
                        'id' => (int)$freshUser['id'],
                        'username' => (string)$freshUser['username'],
                        'role' => (string)$freshUser['role'],
                        'avatar_url' => (string)($freshUser['avatar_url'] ?? ''),
                        'multi_layer_security' => (int)($freshUser['multi_layer_security'] ?? 0),
                        'onboarded' => isset($freshUser['onboarded']) ? (int)$freshUser['onboarded'] : 0,
                        'date_of_birth' => $freshUser['date_of_birth'] ?? '',
                        'is_kids_restricted' => (int)($freshUser['is_kids_restricted'] ?? 0),
                    ]);
                    unset(
                        $_SESSION['pending_superadmin_gate'],
                        $_SESSION['_superadmin_gate_passed'],
                        $_SESSION['_superadmin_gate_user_id']
                    );
                    header('Location: ' . $redirectAfter);
                    exit;
                }
            } catch (Throwable $e) {
                $errorMsg = 'Gagal menyimpan PIN: ' . $e->getMessage();
            }
        }
    } else {
        // Admin enters their 6-digit PIN
        $pin = trim((string)($_POST['gate_pin'] ?? $_POST['gate_answer'] ?? ''));
        if (!isValidSuperAdminPin($pin) || !verifySuperAdminGatePin($username, $pin)) {
            rateLimitRecord($db, $userBucket, 900);
            rateLimitRecord($db, $ipBucket, 900);
            logSecurityAudit('superadmin_gate_failure', [
                'target_user_id' => $uid,
                'target_username' => $username,
                'reason' => 'wrong_pin',
            ]);
            if (!rateLimitCheck($db, $userBucket, 5, 900) || !rateLimitCheck($db, $ipBucket, 5, 900)) {
                logSecurityAudit('superadmin_gate_lockout', [
                    'target_user_id' => $uid,
                    'target_username' => $username,
                    'reason' => 'max_attempts_exceeded',
                ]);
                unset($_SESSION['pending_superadmin_gate']);
                $lockedOut = true;
                $errorMsg = 'Terlalu banyak percobaan gagal. Silakan tunggu 15 menit dan login ulang.';
            } else {
                $errorMsg = 'PIN salah. Pastikan Anda memasukkan 6 digit PIN yang benar.';
            }
        } else {
            // Re-verify active superadmin status from DB before establishing session
            $stmt = $db->prepare('SELECT id, username, role, avatar_url, multi_layer_security, onboarded, date_of_birth, is_kids_restricted, is_active, is_permanent_ban FROM users WHERE id = :id LIMIT 1');
            $freshUser = false;
            if ($stmt) {
                $stmt->bindValue(':id', $uid, SQLITE3_INTEGER);
                $freshUser = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
            }
            if (
                !$freshUser
                || !isSuperAdminRole($freshUser)
                || (int)($freshUser['is_active'] ?? 0) !== 1
                || (int)($freshUser['is_permanent_ban'] ?? 0) !== 0
            ) {
                logSecurityAudit('superadmin_gate_failure', [
                    'target_user_id' => $uid,
                    'target_username' => $username,
                    'reason' => 'account_ineligible',
                ]);
                unset($_SESSION['pending_superadmin_gate']);
                $lockedOut = true;
                $errorMsg = 'Akun tidak memenuhi syarat akses SuperAdmin.';
            } else {
                logSecurityAudit('superadmin_gate_success', [
                    'target_user_id' => (int)$freshUser['id'],
                    'target_username' => (string)$freshUser['username'],
                ]);
                $_SESSION['_superadmin_gate_passed'] = true;
                $_SESSION['_superadmin_gate_user_id'] = (int)$freshUser['id'];
                completeLogin($db, $analytics_db, [
                    'id' => (int)$freshUser['id'],
                    'username' => (string)$freshUser['username'],
                    'role' => (string)$freshUser['role'],
                    'avatar_url' => (string)($freshUser['avatar_url'] ?? ''),
                    'multi_layer_security' => (int)($freshUser['multi_layer_security'] ?? 0),
                    'onboarded' => isset($freshUser['onboarded']) ? (int)$freshUser['onboarded'] : 0,
                    'date_of_birth' => $freshUser['date_of_birth'] ?? '',
                    'is_kids_restricted' => (int)($freshUser['is_kids_restricted'] ?? 0),
                ]);
                unset(
                    $_SESSION['pending_superadmin_gate'],
                    $_SESSION['_superadmin_gate_passed'],
                    $_SESSION['_superadmin_gate_user_id']
                );
                header('Location: ' . $redirectAfter);
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $gateConfigured ? 'Verifikasi PIN' : 'Buat PIN' ?> SuperAdmin - Postquily</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            font-family: system-ui, -apple-system, sans-serif;
            padding: 1rem;
        }
        .gate-card {
            width: 100%;
            max-width: 440px;
            border-radius: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.08);
            background: #ffffff;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
        }
        .pin-input {
            letter-spacing: 0.5rem;
            text-align: center;
            font-size: 1.4rem;
            font-weight: 700;
        }
        .pin-setup-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            padding: 0.9rem 1rem;
            font-size: 0.88rem;
            color: #334155;
        }
    </style>
</head>
<body>
    <div class="gate-card p-4 p-md-5">
        <div class="text-center mb-4">
            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-dark text-white mb-3" style="width:56px;height:56px;">
                <i class="bi bi-shield-lock fs-4"></i>
            </div>
            <h4 class="fw-bold mb-1"><?= $gateConfigured ? 'Verifikasi PIN SuperAdmin' : 'Buat PIN SuperAdmin' ?></h4>
            <p class="text-muted small mb-0">Akun: <strong>@<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?></strong></p>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger rounded-4 small py-2 px-3 mb-3" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i>
                <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (!$lockedOut): ?>
            <?php if (!$gateConfigured): ?>
                <!-- Form Buat PIN Pertama Kali -->
                <div class="pin-setup-box mb-3">
                    <div class="d-flex align-items-center mb-1">
                        <i class="bi bi-key text-primary me-2 fs-5"></i>
                        <span class="fw-bold text-dark">Atur PIN Keamanan (6 Digit)</span>
                    </div>
                    <div>Akun Anda belum memiliki PIN verifikasi. Silakan buat 6 digit PIN rahasia untuk akun Anda sendiri.</div>
                </div>

                <form method="POST" autocomplete="off" class="mb-2">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label for="newPinInput" class="form-label small fw-bold text-muted">PIN Baru (6 Digit Angka)</label>
                        <div class="input-group">
                            <input type="password" id="newPinInput" name="new_pin" class="form-control bg-light border-0 rounded-start-4 py-2 px-3 pin-input" placeholder="••••••" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" required autofocus autocomplete="off">
                            <button type="button" class="btn btn-light border-0 rounded-end-4 px-3 toggle-pin-btn" data-target="newPinInput" aria-label="Lihat PIN">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="confirmPinInput" class="form-label small fw-bold text-muted">Konfirmasi PIN Baru</label>
                        <div class="input-group">
                            <input type="password" id="confirmPinInput" name="confirm_pin" class="form-control bg-light border-0 rounded-start-4 py-2 px-3 pin-input" placeholder="••••••" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" required autocomplete="off">
                            <button type="button" class="btn btn-light border-0 rounded-end-4 px-3 toggle-pin-btn" data-target="confirmPinInput" aria-label="Lihat Konfirmasi PIN">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-dark w-100 rounded-pill py-2 fw-bold mb-2">
                        <i class="bi bi-check2-circle me-1"></i> Simpan PIN &amp; Masuk
                    </button>
                </form>
            <?php else: ?>
                <!-- Form Verifikasi PIN 6 Digit -->
                <div class="text-center text-muted small mb-3">
                    Masukkan 6 digit PIN keamanan SuperAdmin Anda:
                </div>

                <form method="POST" autocomplete="off" class="mb-2">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <div class="input-group">
                            <input type="password" id="gatePinInput" name="gate_pin" class="form-control bg-light border-0 rounded-start-4 py-2 px-3 pin-input" placeholder="••••••" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" autofocus required>
                            <button type="button" class="btn btn-light border-0 rounded-end-4 px-3 toggle-pin-btn" data-target="gatePinInput" aria-label="Tampilkan PIN">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-dark w-100 rounded-pill py-2 fw-bold mb-2">
                        <i class="bi bi-unlock me-1"></i> Verifikasi &amp; Masuk
                    </button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>
            <button type="submit" name="cancel" value="1" class="btn btn-outline-secondary w-100 rounded-pill py-2 small">
                Kembali ke Beranda
            </button>
        </form>
    </div>

    <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    (function() {
        // Toggle visibility buttons
        var toggleBtns = document.querySelectorAll('.toggle-pin-btn');
        toggleBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                var targetId = btn.getAttribute('data-target');
                var input = document.getElementById(targetId);
                var icon = btn.querySelector('i');
                if (input && icon) {
                    var isPwd = input.type === 'password';
                    input.type = isPwd ? 'text' : 'password';
                    icon.className = isPwd ? 'bi bi-eye-slash' : 'bi bi-eye';
                }
            });
        });

        // Enforce numeric only on PIN inputs
        var pinInputs = document.querySelectorAll('.pin-input');
        pinInputs.forEach(function(inp) {
            inp.addEventListener('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6);
            });
        });
    })();
    </script>
</body>
</html>
