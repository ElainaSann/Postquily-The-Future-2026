<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/superadmin_gate.php';

$code = $_GET['code'] ?? '';
$error = $_GET['error'] ?? '';

if (!empty($error)) {
    header('Location: ../index.php?google_error=' . urlencode($error));
    exit;
}

if (empty($code)) {
    header('Location: ../index.php?google_error=no_code');
    exit;
}

// Verify state
$expectedState = $_SESSION['google_oauth_state'] ?? '';
$returnedState = $_GET['state'] ?? '';
unset($_SESSION['google_oauth_state']);

if (empty($expectedState) || !hash_equals($expectedState, $returnedState)) {
    header('Location: ../index.php?google_error=invalid_state');
    exit;
}

// Verify PKCE code_verifier
$code_verifier = $_SESSION['google_code_verifier'] ?? '';
unset($_SESSION['google_code_verifier']);

if (empty($code_verifier)) {
    header('Location: ../index.php?google_error=missing_verifier');
    exit;
}

// Exchange code for tokens
$tokenData = [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
    'code_verifier' => $code_verifier,
];

$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($tokenData),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
]);
$tokenResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    header('Location: ../index.php?google_error=token_exchange_failed');
    exit;
}

$tokens = json_decode($tokenResponse, true);
$idToken = $tokens['id_token'] ?? '';

if (empty($idToken)) {
    header('Location: ../index.php?google_error=no_id_token');
    exit;
}

// Verify ID token via Google
$ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$tokenInfo = curl_exec($ch);
$infoHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($infoHttpCode !== 200) {
    header('Location: ../index.php?google_error=token_verify_failed');
    exit;
}

$userInfo = json_decode($tokenInfo, true);

if (!isset($userInfo['sub']) || ($userInfo['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
    header('Location: ../index.php?google_error=invalid_token');
    exit;
}

$googleId = $userInfo['sub'];
$email    = $userInfo['email'] ?? '';
$name     = $userInfo['name'] ?? '';
$picture  = $userInfo['picture'] ?? '';

// Find existing user by google_id
$stmt = $db->prepare('SELECT * FROM users WHERE google_id = :gid');
$stmt->bindValue(':gid', $googleId);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($user) {
    if ($user['is_permanent_ban']) {
        header('Location: ../index.php?google_error=banned');
        exit;
    }
    if (!$user['is_active']) {
        header('Location: ../index.php?google_error=suspended');
        exit;
    }

    if (isSuperAdminRole($user)) {
        beginSuperAdminGateChallenge($user, 'index.php');
        header('Location: ../superadmin_gate.php');
        exit;
    }

    completeLogin($db, $analytics_db, [
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'role' => $user['role'],
        'avatar_url' => $user['avatar_url'] ?? '',
        'multi_layer_security' => (int)($user['multi_layer_security'] ?? 0),
        'onboarded' => isset($user['onboarded']) ? (int)$user['onboarded'] : 0,
        'date_of_birth' => $user['date_of_birth'] ?? '',
        'is_kids_restricted' => (int)($user['is_kids_restricted'] ?? 0),
    ]);

    header('Location: ../index.php');
    exit;
}

// Check if email already exists
if (!empty($email)) {
    $stmt = $db->prepare('SELECT * FROM users WHERE email = :e');
    $stmt->bindValue(':e', $email);
    $emailExists = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if ($emailExists) {
        if (!empty($emailExists['is_permanent_ban'])) {
            header('Location: ../index.php?google_error=banned');
            exit;
        }
        if (isset($emailExists['is_active']) && !(int)$emailExists['is_active']) {
            header('Location: ../index.php?google_error=suspended');
            exit;
        }
        $stmt = $db->prepare('UPDATE users SET google_id = :gid WHERE id = :id');
        $stmt->bindValue(':gid', $googleId);
        $stmt->bindValue(':id', $emailExists['id'], SQLITE3_INTEGER);
        $stmt->execute();

        if (isSuperAdminRole($emailExists)) {
            beginSuperAdminGateChallenge($emailExists, 'index.php');
            header('Location: ../superadmin_gate.php');
            exit;
        }

        completeLogin($db, $analytics_db, [
            'id' => (int)$emailExists['id'],
            'username' => $emailExists['username'],
            'role' => $emailExists['role'] ?? 'user',
            'avatar_url' => $emailExists['avatar_url'] ?? '',
            'multi_layer_security' => (int)($emailExists['multi_layer_security'] ?? 0),
            'onboarded' => isset($emailExists['onboarded']) ? (int)$emailExists['onboarded'] : 0,
            'date_of_birth' => $emailExists['date_of_birth'] ?? '',
            'is_kids_restricted' => (int)($emailExists['is_kids_restricted'] ?? 0),
        ]);

        header('Location: ../index.php');
        exit;
    }
}

// Create new account
$username = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $name)));
$username = substr($username, 0, 10);
$baseUsername = $username;
$counter = 1;

while (true) {
    $stmt = $db->prepare('SELECT id FROM users WHERE username = :u');
    $stmt->bindValue(':u', $username);
    $exists = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$exists) break;
    $username = $baseUsername . $counter;
    $counter++;
}

$password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

$stmt = $db->prepare('INSERT INTO users (username, email, password, google_id, avatar_url, is_verified, email_verified) VALUES (:u, :e, :p, :g, :a, 1, 1)');
$stmt->bindValue(':u', $username);
$stmt->bindValue(':e', $email ?: $username . '@google.user');
$stmt->bindValue(':p', $password);
$stmt->bindValue(':g', $googleId);
$stmt->bindValue(':a', $picture);

try {
    $stmt->execute();
    $userId = $db->lastInsertRowID();

    session_regenerate_id(true);
    $_SESSION['user_id']      = $userId;
    $_SESSION['username']     = $username;
    $_SESSION['role']         = 'user';
    $_SESSION['avatar_url']   = $picture;
    $_SESSION['login_time']   = time();
    $_SESSION['mls_enabled']  = 0;
    $_SESSION['needs_dob']    = true;
    $_SESSION['show_onboarding'] = true;

    header('Location: ../index.php');
    exit;
} catch (Exception $e) {
    header('Location: ../index.php?google_error=registration_failed');
    exit;
}
