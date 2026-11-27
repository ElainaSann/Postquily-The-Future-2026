<?php

declare(strict_types=1);

if (!defined('SUPERADMIN_GATE_CLUE')) {
    define('SUPERADMIN_GATE_CLUE', 'jika di pohon ada monyet, lalu monyet itu pergi, siapa manusia yang menggantikan monyet itu?');
}

/**
 * Return the filesystem path to the superadmin gate hash store.
 */
function superadminGateDefaultSecretsPath(): string {
    return __DIR__ . '/superadmin_gate_secrets.php';
}

/**
 * Validate that a candidate PIN is strictly 6 digits (000000 - 999999).
 */
function isValidSuperAdminPin(string $pin): bool {
    return (bool)preg_match('/^\d{6}$/', trim($pin));
}

/**
 * Normalize a superadmin username for secret map lookup.
 */
function normalizeSuperAdminGateUsername(string $username): string {
    $trimmed = trim($username);
    return function_exists('mb_strtolower')
        ? mb_strtolower($trimmed, 'UTF-8')
        : strtolower($trimmed);
}

/**
 * Normalize whitespace and case on a gate answer before hashing/verifying.
 */
function normalizeSuperAdminGateAnswer(string $answer): string {
    $trimmed = trim($answer);
    $collapsed = preg_replace('/\s+/u', ' ', $trimmed);
    if (!is_string($collapsed)) {
        $collapsed = $trimmed;
    }
    return function_exists('mb_strtolower')
        ? mb_strtolower($collapsed, 'UTF-8')
        : strtolower($collapsed);
}

/**
 * Load hashed superadmin gate answers/PINs exclusively from the PHP secrets file.
 *
 * @return array<string, string>
 */
function loadSuperAdminGateSecrets(?string $secretsPath = null): array {
    $path = $secretsPath ?? superadminGateDefaultSecretsPath();
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return [];
    }
    clearstatcache(true, $path);
    $loaded = (static function (string $file): mixed {
        return require $file;
    })($path);
    if (!is_array($loaded)) {
        return [];
    }
    $out = [];
    foreach ($loaded as $username => $hash) {
        if (!is_string($username) || !is_string($hash)) {
            continue;
        }
        $normUser = normalizeSuperAdminGateUsername($username);
        if ($normUser !== '' && $hash !== '') {
            $out[$normUser] = $hash;
        }
    }
    return $out;
}

/**
 * Return true if the given superadmin username has a configured gate PIN/hash.
 */
function hasSuperAdminGateConfigured(string $username, ?string $secretsPath = null): bool {
    $normUser = normalizeSuperAdminGateUsername($username);
    if ($normUser === '') {
        return false;
    }
    $secrets = loadSuperAdminGateSecrets($secretsPath);
    return isset($secrets[$normUser]) && is_string($secrets[$normUser]) && $secrets[$normUser] !== '';
}

/**
 * Verify a 6-digit PIN for a superadmin username (fails closed if unconfigured).
 */
function verifySuperAdminGatePin(string $username, string $pin, ?string $secretsPath = null): bool {
    $normUser = normalizeSuperAdminGateUsername($username);
    $trimmedPin = trim($pin);
    if ($normUser === '' || !isValidSuperAdminPin($trimmedPin)) {
        return false;
    }
    $secrets = loadSuperAdminGateSecrets($secretsPath);
    $hash = $secrets[$normUser] ?? '';
    if (!is_string($hash) || $hash === '') {
        return false;
    }
    return password_verify($trimmedPin, $hash);
}

/**
 * Verify a candidate gate answer or PIN for a superadmin username (fails closed if unconfigured).
 */
function verifySuperAdminGateAnswer(string $username, string $answer, ?string $secretsPath = null): bool {
    $normUser = normalizeSuperAdminGateUsername($username);
    $trimmed = trim($answer);
    if ($normUser === '' || $trimmed === '') {
        return false;
    }
    // If it's a 6-digit PIN, try PIN verification first
    if (isValidSuperAdminPin($trimmed) && verifySuperAdminGatePin($normUser, $trimmed, $secretsPath)) {
        return true;
    }
    $normAnswer = normalizeSuperAdminGateAnswer($answer);
    if ($normAnswer === '') {
        return false;
    }
    $secrets = loadSuperAdminGateSecrets($secretsPath);
    $hash = $secrets[$normUser] ?? '';
    if (!is_string($hash) || $hash === '') {
        return false;
    }
    return password_verify($normAnswer, $hash);
}

/**
 * Save a 6-digit PIN for a superadmin username.
 */
function saveSuperAdminGatePin(string $username, string $pin, ?string $secretsPath = null): void {
    $trimmedPin = trim($pin);
    if (!isValidSuperAdminPin($trimmedPin)) {
        throw new InvalidArgumentException('PIN SuperAdmin harus berupa 6 digit angka.');
    }
    $hash = password_hash($trimmedPin, PASSWORD_DEFAULT);
    saveSuperAdminGateHash($username, $hash, $secretsPath);
}

/**
 * Persist a password_hash()-encoded gate answer/PIN for a superadmin username with 0600 permissions.
 */
function saveSuperAdminGateHash(string $username, string $answerHash, ?string $secretsPath = null): void {
    $normUser = normalizeSuperAdminGateUsername($username);
    if ($normUser === '') {
        throw new InvalidArgumentException('SuperAdmin username cannot be empty.');
    }
    if ($answerHash === '') {
        throw new InvalidArgumentException('Answer hash cannot be empty.');
    }

    $path = $secretsPath ?? superadminGateDefaultSecretsPath();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Failed to create secrets directory: ' . $dir);
    }

    $secrets = loadSuperAdminGateSecrets($path);
    $secrets[$normUser] = $answerHash;
    ksort($secrets);

    $lines = [
        "<?php\n",
        "\n",
        "// Auto-generated by scripts/set_superadmin_gate.php — DO NOT COMMIT OR EDIT MANUALLY.\n",
        "return [\n",
    ];
    foreach ($secrets as $u => $h) {
        $lines[] = '    ' . var_export((string)$u, true) . ' => ' . var_export((string)$h, true) . ",\n";
    }
    $lines[] = "];\n";
    $content = implode('', $lines);

    $tmpPath = tempnam($dir, '.sgate_');
    if ($tmpPath === false) {
        throw new RuntimeException('Failed to create temporary secrets file in ' . $dir);
    }
    @chmod($tmpPath, 0600);
    if (file_put_contents($tmpPath, $content, LOCK_EX) === false) {
        @unlink($tmpPath);
        throw new RuntimeException('Failed to write temporary secrets file.');
    }
    if (!@rename($tmpPath, $path)) {
        @unlink($tmpPath);
        throw new RuntimeException('Failed to replace secrets file: ' . $path);
    }
    @chmod($path, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    clearstatcache(true, $path);
}

/**
 * Return true if the user array represents a superadmin account.
 */
function isSuperAdminRole(array $user): bool {
    return strtolower(trim((string)($user['role'] ?? ''))) === 'superadmin';
}

/**
 * Stage a pending superadmin gate challenge in the session before establishing login state.
 */
function beginSuperAdminGateChallenge(array $userData, string $redirectAfter = 'index.php'): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    unset(
        $_SESSION['user_id'],
        $_SESSION['username'],
        $_SESSION['role'],
        $_SESSION['avatar_url'],
        $_SESSION['login_time'],
        $_SESSION['mls_enabled'],
        $_SESSION['_superadmin_gate_passed'],
        $_SESSION['_superadmin_gate_user_id']
    );

    $_SESSION['pending_superadmin_gate'] = [
        'user_data' => [
            'id' => (int)($userData['id'] ?? 0),
            'username' => (string)($userData['username'] ?? ''),
            'role' => (string)($userData['role'] ?? ''),
            'avatar_url' => (string)($userData['avatar_url'] ?? ''),
            'multi_layer_security' => (int)($userData['multi_layer_security'] ?? 0),
            'onboarded' => (int)($userData['onboarded'] ?? 0),
            'date_of_birth' => $userData['date_of_birth'] ?? '',
            'is_kids_restricted' => (int)($userData['is_kids_restricted'] ?? 0),
        ],
        'created_at' => time(),
        'redirect_after' => $redirectAfter,
    ];
}
