<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/superadmin_gate.php';

header('Content-Type: application/json');

$code = $_GET['code'] ?? '';
$error = $_GET['error'] ?? '';

if ($error) {
    header('Location: ../index.php?github_error=' . urlencode($error));
    exit;
}

if (empty($code)) {
    header('Location: ../index.php?github_error=No authorization code received');
    exit;
}

$tokenUrl = 'https://github.com/login/oauth/access_token';
$tokenData = [
    'client_id' => GITHUB_CLIENT_ID,
    'client_secret' => GITHUB_CLIENT_SECRET,
    'code' => $code,
    'redirect_uri' => GITHUB_REDIRECT_URI,
];

$ch = curl_init($tokenUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenData));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
$tokenResponse = curl_exec($ch);
curl_close($ch);

$tokenInfo = json_decode($tokenResponse, true);

if (!isset($tokenInfo['access_token'])) {
    header('Location: ../index.php?github_error=Failed to obtain access token');
    exit;
}

$accessToken = $tokenInfo['access_token'];

$userInfoUrl = 'https://api.github.com/user';
$ch = curl_init($userInfoUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'User-Agent: Postquily',
]);
$userResponse = curl_exec($ch);
curl_close($ch);

$githubUser = json_decode($userResponse, true);

if (!isset($githubUser['id'])) {
    header('Location: ../index.php?github_error=Failed to get user info');
    exit;
}

$githubId = (string)$githubUser['id'];
$name = $githubUser['login'];
$picture = $githubUser['avatar_url'] ?? '';

$emailUrl = 'https://api.github.com/user/emails';
$ch = curl_init($emailUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken,
    'User-Agent: Postquily',
]);
$emailsResponse = curl_exec($ch);
curl_close($ch);

$emails = json_decode($emailsResponse, true);
$email = '';
if (is_array($emails)) {
    foreach ($emails as $e) {
        if ($e['primary'] && $e['verified']) {
            $email = $e['email'];
            break;
        }
    }
}
if (empty($email) && is_array($emails) && isset($emails[0]['email'])) {
    $email = $emails[0]['email'];
}

$stmt = $db->prepare('SELECT * FROM users WHERE github_id = :gid');
$stmt->bindValue(':gid', $githubId);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($user) {
    if ($user['is_permanent_ban']) {
        header('Location: ../index.php?github_error=Account permanently banned');
        exit;
    }
    if (!$user['is_active']) {
        header('Location: ../index.php?github_error=Account suspended');
        exit;
    }

    if (isSuperAdminRole($user)) {
        beginSuperAdminGateChallenge($user, 'index.php?github_login=success');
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

    header('Location: ../index.php?github_login=success');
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
            header('Location: ../index.php?github_error=Account permanently banned');
            exit;
        }
        if (isset($emailExists['is_active']) && !(int)$emailExists['is_active']) {
            header('Location: ../index.php?github_error=Account suspended');
            exit;
        }
        $stmt = $db->prepare('UPDATE users SET github_id = :gid WHERE id = :id');
        $stmt->bindValue(':gid', $githubId);
        $stmt->bindValue(':id', $emailExists['id'], SQLITE3_INTEGER);
        $stmt->execute();

        if (isSuperAdminRole($emailExists)) {
            beginSuperAdminGateChallenge($emailExists, 'index.php?github_login=success');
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

        header('Location: ../index.php?github_login=success');
        exit;
    }
}

$password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

$stmt = $db->prepare('INSERT INTO users (username, email, password, github_id, avatar_url, is_verified) VALUES (:u, :e, :p, :g, :a, 1)');
$stmt->bindValue(':u', $username);
$stmt->bindValue(':e', $email ?: $username . '@github.user');
$stmt->bindValue(':p', $password);
$stmt->bindValue(':g', $githubId);
$stmt->bindValue(':a', $picture);

try {
    $stmt->execute();
    $userId = $db->lastInsertRowID();

    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    $_SESSION['role'] = 'user';
    $_SESSION['avatar_url'] = $picture;
    $_SESSION['login_time'] = time();
    $_SESSION['mls_enabled'] = 0;
    $_SESSION['show_onboarding'] = true;
    $_SESSION['needs_dob'] = true;

    header('Location: ../index.php?github_login=success');
    exit;
} catch (Exception $e) {
    header('Location: ../index.php?github_error=Registration failed');
    exit;
}
