<?php

declare(strict_types=1);

/**
 * Static Analysis, Security & SQLite Query Hygiene Check for Postquily.
 *
 * Usage: php tests/static_check.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the CLI.\n");
    exit(1);
}

$rootPath = dirname(__DIR__);
$passed = 0;
$warned = 0;
$failed = 0;

$recordPass = static function (string $label) use (&$passed): void {
    $passed++;
    echo "[PASS] {$label}\n";
};

$recordWarn = static function (string $label) use (&$warned): void {
    $warned++;
    echo "[WARN] {$label}\n";
};

$recordFail = static function (string $label) use (&$failed): void {
    $failed++;
    echo "[FAIL] {$label}\n";
};

// Collect all PHP files (excluding vendor/ and .git/)
$phpFiles = [];
$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootPath, FilesystemIterator::SKIP_DOTS)
);
foreach ($iter as $fileInfo) {
    /** @var SplFileInfo $fileInfo */
    if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'php') {
        continue;
    }
    $path = $fileInfo->getPathname();
    if (
        str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)
        || str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)
    ) {
        continue;
    }
    $phpFiles[] = $path;
}
sort($phpFiles);

echo "=== Postquily Static Analysis & Hygiene Check ===\n";
echo 'Scanning ' . count($phpFiles) . " PHP files...\n\n";

// 1. PHP syntax check (php -l)
$lintErrors = [];
foreach ($phpFiles as $file) {
    $cmd = [PHP_BINARY, '-l', $file];
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        $lintErrors[] = $file . ': unable to invoke php -l';
        continue;
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($proc) !== 0) {
        $lintErrors[] = str_replace($rootPath . '/', '', $file) . ': ' . trim($out);
    }
}
if (count($phpFiles) > 0 && empty($lintErrors)) {
    $recordPass('PHP syntax lint (php -l) across ' . count($phpFiles) . ' files');
} else {
    $recordFail('PHP syntax lint failures: ' . implode('; ', $lintErrors));
}

// 2. declare(strict_types=1) check (required on bridge/new test files, reported on legacy files)
$strictRequiredFiles = [
    'includes/laman_bridge.php',
    'includes/superadmin_gate.php',
    'includes/services/FactionService.php',
    'includes/services/LeaderboardService.php',
    'api/support_submit.php',
    'api/factions.php',
    'factions/index.php',
    'factions/view.php',
    'leaderboard/index.php',
    'superadmin_gate.php',
    'scripts/set_superadmin_gate.php',
    'health.php',
    'tests/run_tests.php',
    'tests/static_check.php',
];
$missingStrictRequired = [];
$missingStrictLegacyCount = 0;

foreach ($phpFiles as $file) {
    $rel = str_replace('\\', '/', substr($file, strlen($rootPath) + 1));
    $src = (string) file_get_contents($file);
    $hasStrict = preg_match('/declare\s*\(\s*strict_types\s*=\s*1\s*\)/i', $src) === 1;
    if ($hasStrict) {
        continue;
    }
    if (in_array($rel, $strictRequiredFiles, true)) {
        $missingStrictRequired[] = $rel;
    } else {
        $missingStrictLegacyCount++;
    }
}

if (empty($missingStrictRequired)) {
    $recordPass('declare(strict_types=1) present in bridge, API places, and test files');
} else {
    $recordFail('Missing declare(strict_types=1) in required files: ' . implode(', ', $missingStrictRequired));
}
if ($missingStrictLegacyCount > 0) {
    $recordWarn("{$missingStrictLegacyCount} legacy procedural PHP files omit declare(strict_types=1)");
}

// 3. Dangerous functions, unserialize, SSL verification, and hardcoded secrets
$allowedExecScripts = [
    'health.php',
    'scripts/audit_indexes.php',
    'scripts/backup_sqlite.php',
    'scripts/set_superadmin_gate.php',
    'tests/run_tests.php',
    'tests/static_check.php',
];
$dangerousFns = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'];
$dangerHits = [];
$unserializeHits = [];
$sslHits = [];
$secretHits = [];

$secretRegex = '/(' . 'GOCSPX-' . '[A-Za-z0-9_-]*|' . 're_' . '[A-Za-z0-9_]{10,}|' . 'sbwhook-' . '[A-Za-z0-9_-]*)/';

foreach ($phpFiles as $file) {
    $rel = str_replace('\\', '/', substr($file, strlen($rootPath) + 1));
    $src = (string) file_get_contents($file);
    $tokens = token_get_all($src);
    $cnt = count($tokens);

    for ($i = 0; $i < $cnt; $i++) {
        $tok = $tokens[$i];
        if (!is_array($tok)) {
            continue;
        }

        if ($tok[0] === T_EVAL) {
            $dangerHits[] = "{$rel}:{$tok[2]} eval()";
            continue;
        }

        if ($tok[0] === T_STRING) {
            $fn = strtolower($tok[1]);
            $prev = null;
            for ($j = $i - 1; $j >= 0; $j--) {
                if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $prev = $tokens[$j];
                break;
            }
            $next = null;
            for ($j = $i + 1; $j < $cnt; $j++) {
                if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $next = $tokens[$j];
                break;
            }

            $isMethodOrDecl = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
            if (!$isMethodOrDecl && $next === '(') {
                if (in_array($fn, $dangerousFns, true) && !in_array($rel, $allowedExecScripts, true)) {
                    $dangerHits[] = "{$rel}:{$tok[2]} {$fn}()";
                }
                if ($fn === 'unserialize') {
                    $depth = 0;
                    $argSlice = '';
                    for ($j = $i + 1; $j < $cnt; $j++) {
                        $tk = $tokens[$j];
                        $text = is_array($tk) ? $tk[1] : $tk;
                        if ($text === '(') {
                            $depth++;
                        } elseif ($text === ')') {
                            $depth--;
                            if ($depth === 0) {
                                break;
                            }
                        }
                        $argSlice .= $text;
                    }
                    if (!preg_match('/[\'"]allowed_classes[\'"]\s*=>\s*false/i', $argSlice)) {
                        $unserializeHits[] = "{$rel}:{$tok[2]} unserialize() without allowed_classes => false";
                    }
                }
            }
        }
    }

    if (preg_match('/CURLOPT_SSL_VERIFYPEER\s*=>\s*(false|0)\b/i', $src)) {
        $sslHits[] = "{$rel}: CURLOPT_SSL_VERIFYPEER disabled";
    }

    if (!in_array($rel, ['tests/static_check.php', 'tests/run_tests.php'], true) && preg_match($secretRegex, $src, $sm)) {
        $secretHits[] = "{$rel}: matched secret pattern ({$sm[1]})";
    }
}

if (empty($dangerHits)) {
    $recordPass('No eval() or disallowed OS command execution functions (exec/shell_exec/system/passthru/proc_open)');
} else {
    $recordFail('Disallowed dangerous function calls: ' . implode('; ', $dangerHits));
}

if (empty($unserializeHits)) {
    $recordPass('No unsafe unserialize() calls missing allowed_classes => false');
} else {
    $recordFail('Unsafe unserialize() calls: ' . implode('; ', $unserializeHits));
}

if (empty($sslHits)) {
    $recordPass('No disabled CURLOPT_SSL_VERIFYPEER settings');
} else {
    $recordFail('Disabled SSL verification: ' . implode('; ', $sslHits));
}

if (empty($secretHits)) {
    $recordPass('No hardcoded secrets (GOCSPX-*, re_*, sbwhook-*)');
} else {
    $recordFail('Hardcoded secret pattern found: ' . implode('; ', $secretHits));
}

// 4. SQLite query hygiene checks
$sqlSuperglobalHits = [];
$sqlStrictModuleHits = [];
$sqlLegacyWarnings = [];
$superglobals = ['$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SERVER', '$_FILES'];
$strictSqlFiles = ['includes/laman_bridge.php', 'api/places.php'];

foreach ($phpFiles as $file) {
    $rel = str_replace('\\', '/', substr($file, strlen($rootPath) + 1));
    if (in_array($rel, ['tests/run_tests.php', 'tests/static_check.php'], true)) {
        continue;
    }
    $src = (string) file_get_contents($file);
    $tokens = token_get_all($src);
    $cnt = count($tokens);

    for ($i = 0; $i < $cnt; $i++) {
        $tok = $tokens[$i];
        if (!is_array($tok) || $tok[0] !== T_OBJECT_OPERATOR) {
            continue;
        }
        $nextTok = $tokens[$i + 1] ?? null;
        if (!is_array($nextTok) || $nextTok[0] !== T_STRING) {
            continue;
        }
        $method = $nextTok[1];
        if (!in_array($method, ['query', 'exec', 'prepare', 'querySingle'], true)) {
            continue;
        }

        $argTokens = [];
        $depth = 0;
        $started = false;
        for ($j = $i + 2; $j < $cnt; $j++) {
            $tk = $tokens[$j];
            $ch = is_array($tk) ? $tk[1] : $tk;
            if ($ch === '(') {
                $depth++;
                $started = true;
                continue;
            }
            if ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            }
            if ($started && $depth >= 1) {
                $argTokens[] = $tk;
            }
        }

        $line = $tok[2];
        $rawArg = '';
        $hasDynamicStringInterp = false;
        $unsafeVars = [];

        foreach ($argTokens as $idx => $ak) {
            $rawArg .= is_array($ak) ? $ak[1] : $ak;
            if (is_array($ak) && $ak[0] === T_VARIABLE) {
                if (in_array($ak[1], $superglobals, true)) {
                    $sqlSuperglobalHits[] = "{$rel}:{$line} ->{$method}() uses {$ak[1]}";
                }
                $prevNonWs = null;
                for ($k = $idx - 1; $k >= 0; $k--) {
                    if (is_array($argTokens[$k]) && $argTokens[$k][0] === T_WHITESPACE) {
                        continue;
                    }
                    $prevNonWs = $argTokens[$k];
                    break;
                }
                $isIntCast = is_array($prevNonWs) && $prevNonWs[0] === T_INT_CAST;
                if (!$isIntCast && $ak[1] !== '$sql') {
                    $unsafeVars[] = $ak[1];
                }
            }
            if (is_array($ak) && $ak[0] === T_CURLY_OPEN) {
                $hasDynamicStringInterp = true;
            }
        }

        if (!empty($unsafeVars) && ($hasDynamicStringInterp || str_contains($rawArg, '"') || str_contains($rawArg, '.'))) {
            $msg = "{$rel}:{$line} ->{$method}() interpolates " . implode(',', array_unique($unsafeVars));
            if (in_array($rel, $strictSqlFiles, true)) {
                $sqlStrictModuleHits[] = $msg;
            } else {
                $sqlLegacyWarnings[] = $msg;
            }
        }
    }
}

if (empty($sqlSuperglobalHits)) {
    $recordPass('No superglobal ($_GET/$_POST/$_REQUEST/$_COOKIE/$_SERVER) interpolation in SQLite calls');
} else {
    $recordFail('Superglobal in SQL call: ' . implode('; ', $sqlSuperglobalHits));
}

if (empty($sqlStrictModuleHits)) {
    $recordPass('Bridge and API places SQLite queries are 100% parameterized');
} else {
    $recordFail('Unparameterized SQL in bridge/places module: ' . implode('; ', $sqlStrictModuleHits));
}

if (!empty($sqlLegacyWarnings)) {
    $recordWarn(count($sqlLegacyWarnings) . ' legacy SQLite variable interpolation site(s) detected (e.g. ' . implode('; ', array_slice($sqlLegacyWarnings, 0, 5)) . ')');
} else {
    $recordPass('Zero unparameterized SQLite variable interpolations across entire codebase');
}

echo "\nSummary: {$passed} passed, {$warned} warning(s), {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
