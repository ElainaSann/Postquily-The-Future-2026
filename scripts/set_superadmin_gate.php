<?php

declare(strict_types=1);

/**
 * CLI utility to configure a 6-digit PIN for a superadmin user.
 * Usage: php scripts/set_superadmin_gate.php <username> <6-digit-pin>
 */

require_once __DIR__ . '/../includes/superadmin_gate.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "CLI execution only.\n";
    exit(1);
}

$argv = $_SERVER['argv'] ?? [];
$argc = count($argv);

if ($argc < 3) {
    echo "Penggunaan: php scripts/set_superadmin_gate.php <username> <6-digit-pin>\n";
    echo "Contoh: php scripts/set_superadmin_gate.php rizal 123456\n";
    exit(1);
}

$username = trim((string)$argv[1]);
$pin = trim((string)$argv[2]);

if ($username === '') {
    echo "Error: Username tidak boleh kosong.\n";
    exit(1);
}

if (!isValidSuperAdminPin($pin)) {
    echo "Error: PIN harus berupa tepat 6 digit angka (0-9).\n";
    exit(1);
}

try {
    saveSuperAdminGatePin($username, $pin);
    echo "Sukses: PIN 6 digit untuk superadmin @{$username} berhasil disimpan.\n";
    exit(0);
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
