<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/superadmin_gate.php';

$code = $_GET['code'] ?? '';
$error = $_GET['error'] ?? '';

if ($error) {
    header('Location: ../index.php?microsoft_error=' . urlencode($error));
    exit;
}

if (empty($code)) {
    header('Location: ../index.php?microsoft_error=No authorization code received');
    exit;
}

$codeVerifier = $_SESSION['microsoft_code_verifier'] ?? '';
unset($_SESSION['microsoft_code_verifier']);

$tokenUrl = 'https://login.microsoftonline.com/' . MICROSOFT_TENANT_ID . '/oauth2/v2.0/token';

$tokenData = [
    'client_id' => MICROSOFT_CLIENT_ID,
    'code' => $code,
    'redirect_uri' => MICROSOFT_REDIRECT_URI,
    'grant_type' => 'authorization_code',
];

if (!empty($codeVerifier)) {
    $tokenData['code_verifier'] = $codeVerifier;
} else {
    $tokenData['client_secret'] = MICROSOFT_CLIENT_SECRET;
}

$ch = curl_init($tokenUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenData));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
$tokenResponse = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($tokenResponse === false) {
    header('Location: ../index.php?microsoft_error=Connection error: ' . urlencode($curlError));
    exit;
}

$tokenInfo = json_decode($tokenResponse, true);

if (!isset($tokenInfo['access_token'])) {
    $errorDesc = $tokenInfo['error_description'] ?? ($tokenInfo['error'] ?? 'Unknown error');
    header('Location: ../index.php?microsoft_error=' . urlencode('Token error: ' . $errorDesc));
    exit;
}

$accessToken = $tokenInfo['access_token'];

$userInfoUrl = 'https://graph.microsoft.com/v1.0/me';
$ch = curl_init($userInfoUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'Accept: application/json',
]);
$userResponse = curl_exec($ch);
curl_close($ch);

$microsoftUser = json_decode($userResponse, true);

if (!isset($microsoftUser['id'])) {
    header('Location: ../index.php?microsoft_error=Failed to get user info');
    exit;
}

$microsoftId = $microsoftUser['id'];
$email = $microsoftUser['userPrincipalName'] ?? $microsoftUser['mail'] ?? '';
$name = $microsoftUser['displayName'] ?? $microsoftUser['userPrincipalName'] ?? 'user';
$picture = '';

$stmt = $db->prepare('SELECT * FROM users WHERE microsoft_id = :mid');
$stmt->bindValue(':mid', $microsoftId);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($user) {
    if ($user['is_permanent_ban']) {
        header('Location: ../index.php?microsoft_error=Account permanently banned');
        exit;
    }
    if (!$user['is_active']) {
        header('Location: ../index.php?microsoft_error=Account suspended');
        exit;
    }

    if (isSuperAdminRole($user)) {
        beginSuperAdminGateChallenge($user, 'index.php?microsoft_login=success');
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

    header('Location: ../index.php?microsoft_login=success');
    exit;
}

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

if (!empty($email)) {
    $stmt = $db->prepare('SELECT * FROM users WHERE email = :e');
    $stmt->bindValue(':e', $email);
    $emailExists = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if ($emailExists) {
        if (!empty($emailExists['is_permanent_ban'])) {
            header('Location: ../index.php?microsoft_error=Account permanently banned');
            exit;
        }
        if (isset($emailExists['is_active']) && !(int)$emailExists['is_active']) {
            header('Location: ../index.php?microsoft_error=Account suspended');
            exit;
        }
        $stmt = $db->prepare('UPDATE users SET microsoft_id = :mid WHERE id = :id');
        $stmt->bindValue(':mid', $microsoftId);
        $stmt->bindValue(':id', $emailExists['id'], SQLITE3_INTEGER);
        $stmt->execute();

        if (isSuperAdminRole($emailExists)) {
            beginSuperAdminGateChallenge($emailExists, 'index.php?microsoft_login=success');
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

        header('Location: ../index.php?microsoft_login=success');
        exit;
    }
}

$password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

$stmt = $db->prepare('INSERT INTO users (username, email, password, microsoft_id, avatar_url, is_verified) VALUES (:u, :e, :p, :m, :a, 1)');
$stmt->bindValue(':u', $username);
$stmt->bindValue(':e', $email ?: $username . '@microsoft.user');
$stmt->bindValue(':p', $password);
$stmt->bindValue(':m', $microsoftId);
$stmt->bindValue(':a', $picture);

try {
    $stmt->execute();
    $userId = $db->lastInsertRowID();

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    $_SESSION['role'] = 'user';
    $_SESSION['avatar_url'] = $picture;
    $_SESSION['login_time'] = time();
    $_SESSION['mls_enabled'] = 0;
    $_SESSION['needs_dob'] = true;

    header('Location: ../index.php?microsoft_login=success');
    exit;
} catch (Exception $e) {
    header('Location: ../index.php?microsoft_error=Registration failed');
    exit;
}
