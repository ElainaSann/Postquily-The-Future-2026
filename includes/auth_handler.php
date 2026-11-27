<?php
// Requires: $db (from config.php), $home_url
require_once __DIR__ . '/superadmin_gate.php';

if (!function_exists('isEmailAuthExemptUsername')) {
    /**
     * Returns true for built-in owner/admin accounts exempt from email verification & login OTP.
     */
    function isEmailAuthExemptUsername(string $username): bool {
        return in_array(strtolower(trim($username)), ['rizal', 'rizalxd', 'silo'], true);
    }
}

if (!function_exists('isEmailAuthExemptUser')) {
    /**
     * Returns true for accounts exempt from email verification & login OTP
     * (built-in owner/admin accounts, superadmin role, and admin-created prototype users).
     */
    function isEmailAuthExemptUser(array $user): bool {
        return isEmailAuthExemptUsername((string)($user['username'] ?? ''))
            || strtolower(trim((string)($user['role'] ?? ''))) === 'superadmin'
            || !empty($user['is_prototype']);
    }
}

// Expire stale QR sessions
$db->exec("UPDATE qr_sessions SET status = 'expired' WHERE expires_at < datetime('now') AND status = 'pending'");

// Multi-layered security check
if (isset($_SESSION['user_id']) && isset($_SESSION['login_time']) && isset($_SESSION['mls_enabled'])) {
    $mls_enabled = $_SESSION['mls_enabled'];
    if ($mls_enabled) {
        $login_time = (int)$_SESSION['login_time'];
        $current_time = time();
        $hour_in_seconds = 3600;
        if (($current_time - $login_time) >= $hour_in_seconds) {
            session_destroy();
            header('Location: ' . $home_url . '?mls_expired=1');
            exit;
        }
    }
    // Refresh login time if MLS enabled and still valid
    if ($mls_enabled) {
        $_SESSION['login_time'] = time();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_msg = "Invalid CSRF token.";
    } elseif (isset($_POST['register'])) {
        $hcaptchaResponse = $_POST['h-captcha-response'] ?? $_POST['g-recaptcha-response'] ?? '';
        if (!verifyHCaptcha((string)$hcaptchaResponse, getClientIp())) {
            $error_msg = "Harap selesaikan verifikasi captcha terlebih dahulu.";
        } else {
            $username = trim($_POST['username']);
            $email    = trim($_POST['email']);
            
            if (strlen($username) > 10) {
                $error_msg = "Username must be 10 characters or less.";
            } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
                $error_msg = "Username can only contain letters, numbers, and underscores.";
            } else {
                $dob = $_POST['date_of_birth'] ?? '';
                $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $verifMethod = strtolower(trim((string)($_POST['verification_method'] ?? 'email')));

                if ($verifMethod === 'whatsapp') {
                    $phone = trim((string)($_POST['phone_number'] ?? ''));
                    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
                    $otpCode = trim((string)($_POST['whatsapp_otp'] ?? ''));

                    if (strlen($cleanPhone) < 9) {
                        $error_msg = "Nomor WhatsApp wajib diisi (minimal 9 digit).";
                    } elseif ($otpCode === '' || strlen($otpCode) !== 6 || !ctype_digit($otpCode)) {
                        $error_msg = "Kode OTP WhatsApp harus berupa 6 digit angka.";
                    } else {
                        // Verify OTP from database
                        $stmtOtp = $db->prepare("SELECT id FROM whatsapp_otp WHERE phone = :p AND otp_code = :c AND used = 0 AND expires_at > datetime('now') ORDER BY id DESC LIMIT 1");
                        if ($stmtOtp) {
                            $stmtOtp->bindValue(':p', $cleanPhone, SQLITE3_TEXT);
                            $stmtOtp->bindValue(':c', $otpCode, SQLITE3_TEXT);
                            $otpRow = $stmtOtp->execute()->fetchArray(SQLITE3_ASSOC);
                        } else {
                            $otpRow = false;
                        }

                        if (!$otpRow) {
                            $error_msg = "Kode OTP WhatsApp salah atau sudah kedaluwarsa.";
                        } else {
                            // Mark OTP as used
                            $db->exec("UPDATE whatsapp_otp SET used = 1 WHERE id = " . (int)$otpRow['id']);

                            $stmt = $db->prepare('INSERT INTO users (username, email, password, date_of_birth, is_verified, email_verified, phone_number, phone_verified, verification_method) VALUES (:u,:e,:p,:d,1,1,:pn,1,"whatsapp")');
                            $stmt->bindValue(':u', $username);
                            $stmt->bindValue(':e', $email);
                            $stmt->bindValue(':p', $password);
                            $stmt->bindValue(':d', $dob);
                            $stmt->bindValue(':pn', $cleanPhone);

                            try {
                                if ($stmt->execute()) {
                                    $newUserId = (int)$db->lastInsertRowID();
                                    trustIp($db, $newUserId, getClientIp());
                                    completeLogin($db, $analytics_db, [
                                        'id' => $newUserId,
                                        'username' => $username,
                                        'role' => 'user',
                                        'avatar_url' => '',
                                        'multi_layer_security' => 0,
                                        'onboarded' => 0,
                                        'date_of_birth' => $dob,
                                        'is_kids_restricted' => 0,
                                    ]);
                                    header('Location: ' . $home_url);
                                    exit;
                                }
                            } catch (Exception $e) {
                                $error_msg = "Username or Email already registered.";
                            }
                        }
                    }
                } else {
                    $isExemptEmailVerify = isEmailAuthExemptUsername($username) || !isSmtpConfigured();
                    $verificationToken = $isExemptEmailVerify ? '' : bin2hex(random_bytes(32));
                    $stmt = $db->prepare('INSERT INTO users (username, email, password, date_of_birth, is_verified, email_verified, verification_token, verification_method) VALUES (:u,:e,:p,:d,1,:ev,:vt,"email")');
                    $stmt->bindValue(':u', $username);
                    $stmt->bindValue(':e', $email);
                    $stmt->bindValue(':p', $password);
                    $stmt->bindValue(':d', $dob);
                    $stmt->bindValue(':ev', $isExemptEmailVerify ? 1 : 0, SQLITE3_INTEGER);
                    $stmt->bindValue(':vt', $verificationToken);
                    try {
                        if ($stmt->execute()) {
                            $newUserId = (int) $db->lastInsertRowID();
                            trustIp($db, $newUserId, getClientIp());
                            if ($isExemptEmailVerify) {
                                completeLogin($db, $analytics_db, [
                                    'id' => $newUserId,
                                    'username' => $username,
                                    'role' => 'user',
                                    'avatar_url' => '',
                                    'multi_layer_security' => 0,
                                    'onboarded' => 0,
                                    'date_of_birth' => $dob,
                                    'is_kids_restricted' => 0,
                                ]);
                                header('Location: ' . $home_url);
                                exit;
                            }
                            $sent = sendVerificationEmail($email, $username, $verificationToken);
                            if ($sent) {
                                $_SESSION['show_verify_popup'] = true;
                                $_SESSION['verify_email'] = $email;
                            } else {
                                $db->exec('UPDATE users SET email_verified = 1, verification_token = "" WHERE id = ' . (int) $newUserId);
                                completeLogin($db, $analytics_db, [
                                    'id' => $newUserId,
                                    'username' => $username,
                                    'role' => 'user',
                                    'avatar_url' => '',
                                    'multi_layer_security' => 0,
                                    'onboarded' => 0,
                                    'date_of_birth' => $dob,
                                    'is_kids_restricted' => 0,
                                ]);
                                header('Location: ' . $home_url);
                                exit;
                            }
                        }
                    } catch (Exception $e) {
                        $error_msg = "Username or Email already registered.";
                    }
                }
            }
        }
    } elseif (isset($_POST['login'])) {
        $stmt = $db->prepare('SELECT * FROM users WHERE username = :u');
        $stmt->bindValue(':u', $_POST['username']);
        $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if ($user && password_verify($_POST['password'], $user['password'])) {
            $isExemptEmailVerify = isEmailAuthExemptUser($user) || !isSmtpConfigured();
            if ($user['is_permanent_ban']) {
                $error_msg = "Your account has been permanently banned. Please contact support.";
            } elseif (!$isExemptEmailVerify && empty($user['email_verified'])) {
                $error_msg = "Please verify your email address before logging in. Check your inbox for the verification link.";
            } elseif (!$user['is_active']) {
                $_SESSION['suspended'] = true;
                $_SESSION['suspend_username'] = $user['username'];
                $_SESSION['show_appeal'] = true;
                header('Location: ' . $home_url);
                exit;
            } else {
                if ($isExemptEmailVerify && empty($user['email_verified'])) {
                    $db->exec('UPDATE users SET email_verified = 1, verification_token = "" WHERE id = ' . (int) $user['id']);
                }
                if ($isExemptEmailVerify || !isSmtpConfigured() || isIpTrusted($db, (int)$user['id'], getClientIp())) {
                    trustIp($db, (int)$user['id'], getClientIp());
                    $userData = [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'role' => $user['role'],
                        'avatar_url' => $user['avatar_url'] ?? '',
                        'multi_layer_security' => (int)($user['multi_layer_security'] ?? 0),
                        'onboarded' => isset($user['onboarded']) ? (int)$user['onboarded'] : 0,
                        'date_of_birth' => $user['date_of_birth'] ?? '',
                        'is_kids_restricted' => (int)($user['is_kids_restricted'] ?? 0),
                    ];
                    if (isSuperAdminRole($userData)) {
                        $gateUrl = ($root_path ?? '') . 'superadmin_gate.php';
                        beginSuperAdminGateChallenge($userData, $home_url);
                        header('Location: ' . $gateUrl);
                        exit;
                    }
                    completeLogin($db, $analytics_db, $userData);
                    header('Location: ' . $home_url);
                    exit;
                }

                // Send OTP via Gmail SMTP
                require_once __DIR__ . '/smtp_mailer.php';
                $otp = generateLoginOtp();
                $expiresAt = date('Y-m-d H:i:s', time() + 300);

                $otpStmt = $db->prepare("INSERT INTO email_otp (user_id, otp_code, purpose, expires_at) VALUES (:uid, :otp, 'login', :exp)");
                $otpStmt->bindValue(':uid', $user['id'], SQLITE3_INTEGER);
                $otpStmt->bindValue(':otp', $otp);
                $otpStmt->bindValue(':exp', $expiresAt);
                $otpStmt->execute();

                // Store pending login info in session
                $_SESSION['pending_otp_user_id'] = $user['id'];
                $_SESSION['pending_otp_username'] = $user['username'];

                // Send OTP email
                $otpSent = sendLoginOtpEmail($user['email'], $user['username'], $otp);
                if (!$otpSent) {
                    trustIp($db, (int)$user['id'], getClientIp());
                    $userData = [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'role' => $user['role'],
                        'avatar_url' => $user['avatar_url'] ?? '',
                        'multi_layer_security' => (int)($user['multi_layer_security'] ?? 0),
                        'onboarded' => isset($user['onboarded']) ? (int)$user['onboarded'] : 0,
                        'date_of_birth' => $user['date_of_birth'] ?? '',
                        'is_kids_restricted' => (int)($user['is_kids_restricted'] ?? 0),
                    ];
                    if (isSuperAdminRole($userData)) {
                        $gateUrl = ($root_path ?? '') . 'superadmin_gate.php';
                        beginSuperAdminGateChallenge($userData, $home_url);
                        header('Location: ' . $gateUrl);
                        exit;
                    }
                    completeLogin($db, $analytics_db, $userData);
                    header('Location: ' . $home_url);
                    exit;
                }

                // Store user info in session temporarily for OTP verification
                $_SESSION['otp_user_data'] = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'role' => $user['role'],
                    'avatar_url' => $user['avatar_url'] ?? '',
                    'multi_layer_security' => (int)($user['multi_layer_security'] ?? 0),
                    'onboarded' => isset($user['onboarded']) ? (int)$user['onboarded'] : 0,
                    'date_of_birth' => $user['date_of_birth'] ?? '',
                    'is_kids_restricted' => (int)($user['is_kids_restricted'] ?? 0),
                ];

                header('Location: ' . $home_url . '?otp_pending=1');
                exit;
            }
        } else {
            $error_msg = "Invalid username or password!";
        }
    }

    if (isset($_POST['logout'])) {
        session_destroy();
        header('Location: ' . $home_url);
        exit;
    }
}
