<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'admin'; $page_title = 'Admin Panel';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

if (!isAdmin()) { header('Location: ../index.php'); exit; }

$msg = '';
$msg_is_error = false;

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = verifyCsrfToken($_POST['csrf_token'] ?? '');
    if (!$csrfValid) {
        http_response_code(403);
        logSecurityAudit('admin_csrf_failure', [
            'action_keys' => array_values(array_diff(array_keys($_POST), ['csrf_token'])),
        ]);
        $msg = 'Invalid CSRF token. Please refresh the page.';
        $msg_is_error = true;
    } else {
        if (isset($_POST['toggle_user'])) {
            $target_id = (int)$_POST['target_id'];
            if ($target_id !== (int)$_SESSION['user_id']) {
                $stmt = $db->prepare('SELECT is_active FROM users WHERE id = :id');
                $stmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
                $row = $stmt->execute()->fetchArray(SQLITE3_NUM);
                $cur = $row ? (int)$row[0] : 0;
                $upd = $db->prepare('UPDATE users SET is_active = :val WHERE id = :id');
                $upd->bindValue(':val', $cur ? 0 : 1, SQLITE3_INTEGER);
                $upd->bindValue(':id', $target_id, SQLITE3_INTEGER);
                $upd->execute();
                $msg = $cur ? 'User suspended.' : 'User activated.';
            }
        }
        if (isset($_POST['create_prototype_user'])) {
            $protoUsername = trim((string)($_POST['proto_username'] ?? ''));
            $protoPassword = (string)($_POST['proto_password'] ?? '');
            $protoEmail    = trim((string)($_POST['proto_email'] ?? ''));
            $allowedProtoRoles = (isSuperAdmin() || isDeveloper())
                ? ['user', 'basic', 'medium', 'super', 'moderator', 'admin', 'developer']
                : ['user'];
            $protoRole = in_array($_POST['proto_role'] ?? 'user', $allowedProtoRoles, true)
                ? (string)$_POST['proto_role']
                : 'user';

            if ($protoUsername === '' || preg_match('/^[a-zA-Z0-9_]{1,24}$/', $protoUsername) !== 1) {
                $msg = 'Nama/username prototype wajib diisi (1-24 karakter: huruf, angka, atau underscore).';
                $msg_is_error = true;
            } elseif ($protoPassword === '') {
                $msg = 'Password user prototype tidak boleh kosong.';
                $msg_is_error = true;
            } else {
                if ($protoEmail === '') {
                    $protoEmail = strtolower($protoUsername) . '@postquily.id';
                }
                $uStmt = $db->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1');
                $uStmt->bindValue(':u', $protoUsername, SQLITE3_TEXT);
                $uExists = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);

                $eStmt = $db->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(:e) LIMIT 1');
                $eStmt->bindValue(':e', $protoEmail, SQLITE3_TEXT);
                $eExists = $eStmt->execute()->fetchArray(SQLITE3_ASSOC);

                if ($uExists) {
                    $msg = 'Username @' . $protoUsername . ' sudah terdaftar.';
                    $msg_is_error = true;
                } elseif ($eExists) {
                    $msg = 'Email ' . $protoEmail . ' sudah dipakai akun lain.';
                    $msg_is_error = true;
                } else {
                    $protoTier = in_array($protoRole, ['basic', 'medium', 'super'], true) ? $protoRole : '';
                    $protoPrem = $protoTier !== '' ? 1 : 0;
                    $protoHash = password_hash($protoPassword, PASSWORD_DEFAULT);

                    $protoQlLevel = 1;
                    $protoQle = 0;
                    if (isSuperAdmin()) {
                        $reqLevel = max(1, min(999, (int)($_POST['proto_ql_level'] ?? 1)));
                        $reqQle = max(0, min(1000000000, (int)($_POST['proto_qle'] ?? 0)));
                        $protoQle = max($reqQle, getTotalQleForLevel($reqLevel));
                        $protoProgress = calculateQlProgress($protoQle);
                        $protoQlLevel = (int)$protoProgress['level'];
                    }

                    $insStmt = $db->prepare(
                        'INSERT INTO users (username, email, password, role, membership_tier, is_premium, ql_level, qle, is_verified, email_verified, verification_token, is_active, onboarded, is_prototype)
                         VALUES (:u, :e, :p, :r, :t, :prem, :qll, :qle, 1, 1, "", 1, 1, 1)'
                    );
                    $insStmt->bindValue(':u', $protoUsername, SQLITE3_TEXT);
                    $insStmt->bindValue(':e', $protoEmail, SQLITE3_TEXT);
                    $insStmt->bindValue(':p', $protoHash, SQLITE3_TEXT);
                    $insStmt->bindValue(':r', $protoRole, SQLITE3_TEXT);
                    $insStmt->bindValue(':t', $protoTier, SQLITE3_TEXT);
                    $insStmt->bindValue(':prem', $protoPrem, SQLITE3_INTEGER);
                    $insStmt->bindValue(':qll', $protoQlLevel, SQLITE3_INTEGER);
                    $insStmt->bindValue(':qle', $protoQle, SQLITE3_INTEGER);
                    if ($insStmt->execute()) {
                        logSecurityAudit('admin_create_prototype_user', [
                            'username' => $protoUsername,
                            'role' => $protoRole,
                            'ql_level' => $protoQlLevel,
                            'qle' => $protoQle,
                        ]);
                        $msg = 'User prototype @' . $protoUsername . ' (' . $protoEmail . ') berhasil dibuat — QL ' . $protoQlLevel . ' (' . number_format($protoQle) . ' QLE) & bebas auten email.';
                    } else {
                        $msg = 'Gagal membuat user prototype.';
                        $msg_is_error = true;
                    }
                }
            }
        }
        if (isset($_POST['change_role']) && (isSuperAdmin() || isDeveloper())) {
            $target_id = (int)$_POST['target_id'];
            $allowedRoles = ['user', 'basic', 'medium', 'super', 'moderator', 'admin', 'developer'];
            $new_role = in_array($_POST['new_role'] ?? '', $allowedRoles, true) ? $_POST['new_role'] : 'user';
            $tStmt = $db->prepare('SELECT username FROM users WHERE id = :id');
            $tStmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $tRow = $tStmt->execute()->fetchArray(SQLITE3_NUM);
            $target = $tRow ? $tRow[0] : false;
            if (!in_array($target, ['silo','rizal'])) {
                $tier = in_array($new_role, ['basic', 'medium', 'super'], true) ? $new_role : '';
                if ($tier !== '') {
                    $stmt = $db->prepare("UPDATE users SET role=:r, membership_tier=:t, is_premium=1 WHERE id=:id");
                    $stmt->bindValue(':t', $tier, SQLITE3_TEXT);
                } elseif ($new_role === 'user') {
                    $stmt = $db->prepare("UPDATE users SET role=:r, membership_tier='', is_premium=0 WHERE id=:id");
                } else {
                    $stmt = $db->prepare("UPDATE users SET role=:r, membership_tier='' WHERE id=:id");
                }
                $stmt->bindValue(':r', $new_role, SQLITE3_TEXT);
                $stmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
                $stmt->execute();
                logSecurityAudit('admin_change_role', [
                    'target_user_id' => $target_id,
                    'target_username' => (string)$target,
                    'new_role' => $new_role,
                ]);
                $msg = 'Role updated.';
            } else {
                $msg = 'Cannot change super admin role.';
            }
        }
        if (isset($_POST['backup_sqlite']) && isDeveloper()) {
            $scope = (string)$_POST['backup_sqlite'];
            if ($scope === 'all') {
                $zipFile = tempnam(sys_get_temp_dir(), 'pq_all_db_') . '.zip';
                $zip = new ZipArchive();
                if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    $tmpData = tempnam(sys_get_temp_dir(), 'data_') . '.sqlite3';
                    if (file_exists($tmpData)) @unlink($tmpData);
                    $db->exec("VACUUM INTO '" . str_replace("'", "''", $tmpData) . "'");
                    if (file_exists($tmpData)) {
                        $zip->addFile($tmpData, 'data.db');
                    }
                    if (isset($analytics_db) && file_exists(ROOT . '/analytic_data.db')) {
                        $tmpAna = tempnam(sys_get_temp_dir(), 'ana_') . '.sqlite3';
                        if (file_exists($tmpAna)) @unlink($tmpAna);
                        $analytics_db->exec("VACUUM INTO '" . str_replace("'", "''", $tmpAna) . "'");
                        if (file_exists($tmpAna)) {
                            $zip->addFile($tmpAna, 'analytic_data.db');
                        }
                    }
                    if (file_exists(ROOT . '/stiker.db')) {
                        $zip->addFile(ROOT . '/stiker.db', 'stiker.db');
                    }
                    $zip->close();
                    if (isset($tmpData) && file_exists($tmpData)) @unlink($tmpData);
                    if (isset($tmpAna) && file_exists($tmpAna)) @unlink($tmpAna);

                    $downloadName = 'postquily_all_databases_' . date('Y-m-d_His') . '.zip';
                    header('Content-Description: File Transfer');
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
                    header('Expires: 0');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
                    header('Pragma: public');
                    header('Content-Length: ' . filesize($zipFile));
                    readfile($zipFile);
                    @unlink($zipFile);
                    exit;
                }
            } else {
                $tmpData = tempnam(sys_get_temp_dir(), 'data_') . '.sqlite3';
                if (file_exists($tmpData)) @unlink($tmpData);
                $db->exec("VACUUM INTO '" . str_replace("'", "''", $tmpData) . "'");
                if (file_exists($tmpData)) {
                    $downloadName = 'postquily_backup_data_' . date('Y-m-d_His') . '.sqlite3';
                    header('Content-Description: File Transfer');
                    header('Content-Type: application/vnd.sqlite3');
                    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
                    header('Expires: 0');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
                    header('Pragma: public');
                    header('Content-Length: ' . filesize($tmpData));
                    readfile($tmpData);
                    @unlink($tmpData);
                    exit;
                } else {
                    $msg = 'Gagal membuat backup SQLite3.';
                    $msg_is_error = true;
                }
            }
        }
        if (isset($_POST['delete_post_admin'])) {
            $post_id = (int)$_POST['post_id'];
            foreach ([
                'DELETE FROM posts WHERE id = :id',
                'DELETE FROM comments WHERE post_id = :id',
                'DELETE FROM likes WHERE post_id = :id',
                'DELETE FROM bookmarks WHERE post_id = :id',
                'DELETE FROM reposts WHERE post_id = :id',
            ] as $delSql) {
                $delStmt = $db->prepare($delSql);
                $delStmt->bindValue(':id', $post_id, SQLITE3_INTEGER);
                $delStmt->execute();
            }
            logSecurityAudit('admin_delete_post', ['post_id' => $post_id]);
            $msg = 'Post dihapus.';
        }
        if (isset($_POST['delete_user'])) {
            $target_id = (int)$_POST['target_id'];
            $tStmt = $db->prepare('SELECT username FROM users WHERE id = :id');
            $tStmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $tRow = $tStmt->execute()->fetchArray(SQLITE3_NUM);
            $target = $tRow ? $tRow[0] : false;
            if (!in_array($target, ['silo','rizal']) && $target_id !== (int)$_SESSION['user_id']) {
                foreach ([
                    'DELETE FROM users WHERE id = :id',
                    'DELETE FROM posts WHERE user_id = :id',
                    'DELETE FROM comments WHERE user_id = :id',
                    'DELETE FROM likes WHERE user_id = :id',
                    'DELETE FROM follows WHERE follower_id = :id OR following_id = :id',
                    'DELETE FROM messages WHERE sender_id = :id OR receiver_id = :id',
                ] as $delSql) {
                    $delStmt = $db->prepare($delSql);
                    $delStmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
                    $delStmt->execute();
                }
                logSecurityAudit('admin_delete_user', [
                    'target_user_id' => $target_id,
                    'target_username' => (string)$target,
                ]);
                $msg = 'User dihapus.';
            }
        }
        if (isset($_POST['toggle_premium']) && isSuperAdmin()) {
            $target_id = (int)$_POST['target_id'];
            $pStmt = $db->prepare('SELECT is_premium FROM users WHERE id = :id');
            $pStmt->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $pRow = $pStmt->execute()->fetchArray(SQLITE3_NUM);
            $cur = $pRow ? (int)$pRow[0] : 0;
            $upd = $db->prepare('UPDATE users SET is_premium = :val WHERE id = :id');
            $upd->bindValue(':val', $cur ? 0 : 1, SQLITE3_INTEGER);
            $upd->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $upd->execute();
            $msg = $cur ? 'Premium removed.' : 'Premium added.';
        }
        if (isset($_POST['toggle_maintenance']) && isSuperAdmin()) {
            $current = isMaintenanceMode($db);
            setMaintenanceMode($db, !$current);
            logSecurityAudit('admin_toggle_maintenance', ['enabled' => !$current]);
            $msg = $current ? 'Maintenance mode disabled.' : 'Maintenance mode enabled.';
        }
        if (isset($_POST['update_sa_pin']) && isSuperAdmin()) {
            require_once __DIR__ . '/../includes/superadmin_gate.php';
            $curPin = trim((string)($_POST['cur_pin'] ?? ''));
            $newPin = trim((string)($_POST['new_pin'] ?? ''));
            $confPin = trim((string)($_POST['conf_pin'] ?? ''));
            $saUser = (string)($_SESSION['username'] ?? '');

            if (hasSuperAdminGateConfigured($saUser) && (!isValidSuperAdminPin($curPin) || !verifySuperAdminGatePin($saUser, $curPin))) {
                $msg = 'PIN saat ini salah.';
            } elseif (!isValidSuperAdminPin($newPin)) {
                $msg = 'PIN baru harus terdiri dari tepat 6 digit angka (0-9).';
            } elseif ($newPin !== $confPin) {
                $msg = 'Konfirmasi PIN baru tidak cocok.';
            } else {
                saveSuperAdminGatePin($saUser, $newPin);
                logSecurityAudit('superadmin_pin_change_success', [
                    'user_id' => (int)($_SESSION['user_id'] ?? 0),
                    'username' => $saUser,
                ]);
                $msg = 'PIN SuperAdmin berhasil diperbarui.';
            }
        }
        if (isset($_POST['process_appeal'])) {
            $appeal_id = (int)$_POST['appeal_id'];
            $action = $_POST['action'] ?? 'approve';
            $admin_note = $_POST['admin_note'] ?? '';
            processAppeal($db, $appeal_id, $action, $admin_note);
            logSecurityAudit('admin_process_appeal', [
                'appeal_id' => $appeal_id,
                'action' => (string)$action,
            ]);
            $msg = $action === 'approve' ? 'Appeal approved - User restored.' : 'Appeal rejected - User permanently banned.';
        }
        if (isset($_POST['permanent_ban'])) {
            $target_id = (int)$_POST['target_id'];
            $upd = $db->prepare("UPDATE users SET is_active = 0, is_permanent_ban = 1, ban_reason = 'Permanently banned by admin' WHERE id = :id");
            $upd->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $upd->execute();
            if (function_exists('rollbackUserFactionFcp')) {
                rollbackUserFactionFcp($db, $target_id);
            }
            logSecurityAudit('admin_permanent_ban', ['target_user_id' => $target_id]);
            $msg = 'User permanently banned.';
        }
        if (isset($_POST['lift_ban'])) {
            $target_id = (int)$_POST['target_id'];
            $upd = $db->prepare('UPDATE users SET is_active = 1, is_permanent_ban = 0, violation_count = 0 WHERE id = :id');
            $upd->bindValue(':id', $target_id, SQLITE3_INTEGER);
            $upd->execute();
            logSecurityAudit('admin_lift_ban', ['target_user_id' => $target_id]);
            $msg = 'Ban lifted - User restored.';
        }
        if (isset($_POST['send_alert'])) {
            $title = trim($_POST['alert_title'] ?? '');
            $message = trim($_POST['alert_message'] ?? '');
            $type = in_array($_POST['alert_type'] ?? 'info', ['info','warning','danger','success']) ? $_POST['alert_type'] : 'info';
            if ($message !== '') {
                $stmt = $db->prepare("INSERT INTO alerts (title, message, type, created_by) VALUES (:t, :m, :ty, :u)");
                $stmt->bindValue(':t', $title);
                $stmt->bindValue(':m', $message);
                $stmt->bindValue(':ty', $type);
                $stmt->bindValue(':u', (int)$_SESSION['user_id'], SQLITE3_INTEGER);
                $stmt->execute();
                $msg = 'Alert dikirim.';
            } else {
                $msg = 'Pesan alert tidak boleh kosong.';
            }
        }
        if (isset($_POST['toggle_alert'])) {
            $alert_id = (int)$_POST['alert_id'];
            $aStmt = $db->prepare('SELECT is_active FROM alerts WHERE id = :id');
            $aStmt->bindValue(':id', $alert_id, SQLITE3_INTEGER);
            $aRow = $aStmt->execute()->fetchArray(SQLITE3_NUM);
            $cur = $aRow ? (int)$aRow[0] : 0;
            $upd = $db->prepare('UPDATE alerts SET is_active = :val WHERE id = :id');
            $upd->bindValue(':val', $cur ? 0 : 1, SQLITE3_INTEGER);
            $upd->bindValue(':id', $alert_id, SQLITE3_INTEGER);
            $upd->execute();
            $msg = $cur ? 'Alert dinonaktifkan.' : 'Alert diaktifkan.';
        }
        if (isset($_POST['delete_alert'])) {
            $alert_id = (int)$_POST['alert_id'];
            $del = $db->prepare('DELETE FROM alerts WHERE id = :id');
            $del->bindValue(':id', $alert_id, SQLITE3_INTEGER);
            $del->execute();
            $msg = 'Alert dihapus.';
        }
    }
}

// Stats
$stats = [
    'users'    => (int)$db->querySingle("SELECT COUNT(*) FROM users"),
    'posts'    => (int)$db->querySingle("SELECT COUNT(*) FROM posts"),
    'comments' => (int)$db->querySingle("SELECT COUNT(*) FROM comments"),
    'likes'    => (int)$db->querySingle("SELECT COUNT(*) FROM likes"),
    'messages' => (int)$db->querySingle("SELECT COUNT(*) FROM messages"),
    'reposts'  => (int)$db->querySingle("SELECT COUNT(*) FROM reposts"),
    'suspended' => (int)$db->querySingle("SELECT COUNT(*) FROM users WHERE is_active = 0"),
    'appeals'  => (int)$db->querySingle("SELECT COUNT(*) FROM appeals WHERE status = 'pending'"),
];

$tab = $_GET['tab'] ?? 'overview';
if ($tab === 'config' && !isDeveloper()) {
    $tab = 'overview';
    $msg = 'Akses ditolak: Menu Config hanya dapat diakses oleh role Developer.';
    $msg_is_error = true;
}
require '../includes/header.php';
?>

<!-- Modern Admin Mobile Dashboard - Premium White/Blue Theme -->
<style>
:root {
    --primary: #0066ff;
    --primary-dark: #0052cc;
    --primary-light: #e6f0ff;
    --primary-glow: rgba(0, 102, 255, 0.12);
    --dark: #0a0a0a;
    --gray-700: #4a4a5a;
    --gray-500: #8e8ea0;
    --gray-300: #c4c4cf;
    --gray-100: #f0f2f5;
    --gray-50: #f8f9fb;
    --white: #ffffff;
    --success: #10b981;
    --danger: #ef4444;
    --warning: #f59e0b;
    --border: #e8eaed;
    --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.04);
    --shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    --shadow-lg: 0 8px 32px rgba(0, 0, 0, 0.1);
    --radius: 12px;
    --radius-lg: 16px;
    --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

* { box-sizing: border-box; margin: 0; padding: 0; }

.admin-body {
    background: var(--gray-50);
    min-height: 100vh;
    padding-bottom: 24px;
    width: 100%;
    max-width: 100%;
    min-width: 0;
}

.admin-wrapper {
    width: 100%;
    max-width: 1400px;
    min-width: 0;
    margin: 0 auto;
    padding: 0 16px;
}

/* ===== HEADER ===== */
.admin-header {
    background: var(--white);
    border-bottom: 1px solid var(--border);
    padding: 16px 0;
    position: sticky;
    top: 0;
    z-index: 100;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
    width: 100%;
    max-width: 100%;
    min-width: 0;
}

.header-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    min-width: 0;
}

.admin-title {
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 8px;
    letter-spacing: -0.4px;
    flex-shrink: 0;
}

.admin-title i {
    color: var(--primary);
    font-size: 1.4rem;
}

/* ===== NAV TABS - scrollable pills ===== */
.admin-nav-wrapper {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    flex: 1 1 auto;
    overflow-x: auto;
    overflow-y: hidden;
    scrollbar-width: none;
    -ms-overflow-style: none;
    -webkit-overflow-scrolling: touch;
    touch-action: pan-x;
    overscroll-behavior-x: contain;
    cursor: grab;
}

.admin-nav-wrapper::-webkit-scrollbar { display: none; }

.admin-nav {
    display: inline-flex;
    flex-wrap: nowrap;
    gap: 6px;
    width: max-content;
    min-width: 100%;
    padding: 2px 4px;
}

.admin-tab {
    padding: 10px 18px;
    border-radius: 100px;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.85rem;
    color: var(--gray-500);
    transition: var(--transition);
    display: flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    flex-shrink: 0;
    min-height: 44px;
    border: 1.5px solid transparent;
    background: transparent;
}

.admin-tab:hover {
    color: var(--primary);
    background: var(--primary-glow);
}

.admin-tab.active {
    background: var(--primary);
    color: var(--white);
    border-color: var(--primary);
}

.admin-tab .badge {
    background: var(--danger);
    color: var(--white);
    font-size: 0.65rem;
    padding: 2px 7px;
    border-radius: 10px;
    font-weight: 600;
    line-height: 1.2;
}

/* ===== CONTENT ===== */
.admin-content {
    padding: 24px 0;
}

/* ===== ALERT ===== */
.admin-alert {
    background: var(--white);
    border-radius: var(--radius);
    padding: 14px 18px;
    box-shadow: var(--shadow-sm);
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 0.85rem;
    margin-bottom: 20px;
    border-left: 4px solid var(--primary);
}
.admin-alert.success { border-left-color: var(--success); }
.admin-alert.error { border-left-color: var(--danger); }
.admin-alert i { font-size: 1.1rem; }
.admin-alert.success i { color: var(--success); }
.admin-alert.error i { color: var(--danger); }

/* ===== STAT GRID ===== */
.admin-stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 12px;
    margin-bottom: 24px;
}

.admin-stat-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    padding: 20px 14px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    text-align: center;
    transition: var(--transition);
    border: 1px solid var(--border);
    position: relative;
    overflow: hidden;
    cursor: default;
}

.admin-stat-card:active {
    transform: scale(0.97);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
}

.admin-stat-card .stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    font-size: 1.3rem;
    transition: var(--transition);
}

.admin-stat-card .stat-icon.users { background: #e6f0ff; color: #0066ff; }
.admin-stat-card .stat-icon.posts { background: #e0f0ff; color: #0088ff; }
.admin-stat-card .stat-icon.comments { background: #e0f7e6; color: #059669; }
.admin-stat-card .stat-icon.likes { background: #ffe4e6; color: #e11d48; }
.admin-stat-card .stat-icon.messages { background: #f3e8ff; color: #7c3aed; }
.admin-stat-card .stat-icon.reposts { background: #e0e8ff; color: #4f46e5; }
.admin-stat-card .stat-icon.suspended { background: #fee2e2; color: #dc2626; }
.admin-stat-card .stat-icon.appeals { background: #fef3c7; color: #d97706; }

.admin-stat-card .stat-number {
    font-size: 2rem;
    font-weight: 800;
    color: var(--dark);
    line-height: 1.1;
    letter-spacing: -1px;
}

.admin-stat-card .stat-label {
    font-size: 0.7rem;
    color: var(--gray-500);
    margin-top: 6px;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-weight: 600;
}

/* ===== SECTION HEADER ===== */
.admin-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
    flex-wrap: wrap;
    gap: 10px;
}

.admin-section-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 8px;
}
.admin-section-title i { color: var(--primary); font-size: 1.1rem; }

/* ===== CARDS (users, posts, etc) ===== */
.admin-card,
.admin-user-card,
.admin-post-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    padding: 18px;
    margin-bottom: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    transition: var(--transition);
    border: 1px solid var(--border);
}

.admin-card:active,
.admin-user-card:active,
.admin-post-card:active {
    transform: scale(0.99);
}

.admin-user-card {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 14px;
    align-items: start;
}

.admin-user-card .user-avatar {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    overflow: hidden;
    flex-shrink: 0;
    border: 2px solid var(--gray-100);
}

.admin-user-card .user-info {
    min-width: 0;
}

.admin-user-card .user-name {
    font-weight: 600;
    color: var(--dark);
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.admin-user-card .user-meta {
    font-size: 0.75rem;
    color: var(--gray-500);
    margin-top: 3px;
    line-height: 1.4;
}

.admin-user-card .user-actions {
    grid-column: 1 / -1;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
    padding-top: 12px;
    border-top: 1px solid var(--border);
    margin-top: 4px;
}

.admin-user-card .action-row {
    display: flex;
    gap: 6px;
    align-items: center;
    flex-wrap: wrap;
}

.admin-user-card .action-row form {
    display: inline-flex;
    gap: 4px;
    align-items: center;
    margin: 0;
}

/* ===== ACTION BUTTONS ===== */
.admin-action-btn {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: var(--transition);
    font-size: 0.95rem;
    flex-shrink: 0;
    min-width: 44px;
    min-height: 44px;
}
.admin-action-btn:hover { transform: scale(1.08); }
.admin-action-btn:active { transform: scale(0.92); }

.admin-action-btn.btn-danger { background: #fef2f2; color: var(--danger); }
.admin-action-btn.btn-danger:hover { background: var(--danger); color: white; }
.admin-action-btn.btn-warning { background: #fffbeb; color: var(--warning); }
.admin-action-btn.btn-warning:hover { background: var(--warning); color: white; }
.admin-action-btn.btn-success { background: #f0fdf4; color: var(--success); }
.admin-action-btn.btn-success:hover { background: var(--success); color: white; }
.admin-action-btn.btn-primary { background: #eff6ff; color: var(--primary); }
.admin-action-btn.btn-primary:hover { background: var(--primary); color: white; }
.admin-action-btn.btn-outline { background: transparent; border: 1.5px solid var(--border); color: var(--gray-500); }
.admin-action-btn.btn-outline:hover { border-color: var(--primary); color: var(--primary); }
.admin-action-btn.btn-dark { background: var(--dark); color: white; }
.admin-action-btn.btn-dark:hover { background: #1a1a2e; }

/* ===== POST CARD ===== */
.admin-post-card {
    padding: 16px;
}

.admin-post-card .post-header {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.admin-post-card .post-avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    overflow: hidden;
    flex-shrink: 0;
    border: 2px solid var(--gray-100);
}

.admin-post-card .post-info {
    flex: 1;
    min-width: 0;
}

.admin-post-card .post-user {
    font-weight: 600;
    color: var(--dark);
    font-size: 0.85rem;
}

.admin-post-card .post-time {
    font-size: 0.7rem;
    color: var(--gray-500);
}

.admin-post-card .post-actions {
    margin-left: auto;
    display: flex;
    gap: 6px;
    flex-shrink: 0;
}

.admin-post-card .post-content {
    font-size: 0.85rem;
    color: #333;
    line-height: 1.55;
    margin-top: 12px;
    word-break: break-word;
}

.admin-post-card .post-image img {
    max-width: 100%;
    border-radius: 10px;
    margin-top: 10px;
}

.admin-post-card .post-stats {
    display: flex;
    gap: 16px;
    font-size: 0.75rem;
    color: var(--gray-500);
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px solid var(--border);
}

.admin-post-card .post-stats span {
    display: flex;
    align-items: center;
    gap: 4px;
}

/* ===== BADGES ===== */
.admin-badge {
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.6rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    display: inline-flex;
    align-items: center;
    gap: 3px;
}
.admin-badge.premium { background: linear-gradient(135deg, var(--primary) 0%, #0052cc 100%); color: #fff; }
.admin-badge.basic { background: #0d6efd; color: #fff; }
.admin-badge.medium { background: #f97316; color: #fff; }
.admin-badge.super { background: #dc3545; color: #fff; }
.admin-badge.moderator { background: #eab308; color: #000; }
.admin-badge.developer { background: #16a34a; color: #fff; }
.admin-badge.admin { background: var(--dark); color: #fff; }
.admin-badge.superadmin { background: var(--dark); color: #fff; }
.admin-badge.suspended { background: var(--danger); color: #fff; }
.admin-badge.permanent { background: #7c3aed; color: #fff; }
.admin-badge.proto { background: #eef2ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
@keyframes spin { 100% { transform: rotate(360deg); } }
.spin-anim { animation: spin 0.8s linear infinite; }
.admin-proto-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 16px;
    margin-bottom: 18px;
}
.admin-proto-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 10px;
}

/* ===== FORM ELEMENTS ===== */
.form-select-modern {
    border: 1.5px solid var(--border);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 0.8rem;
    transition: var(--transition);
    background: white;
    min-height: 38px;
}
.form-select-modern:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px var(--primary-glow);
    outline: none;
}

.admin-input {
    border: 1.5px solid var(--border);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 0.8rem;
    transition: var(--transition);
}
.admin-input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px var(--primary-glow);
    outline: none;
}

/* ===== SPECIAL CARDS ===== */
.admin-special-card {
    background: linear-gradient(135deg, var(--dark) 0%, #1a1a2e 100%);
    border-radius: var(--radius-lg);
    padding: 20px;
    color: var(--white);
    margin-top: 20px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
}
.admin-special-card.blue {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
}
.admin-special-card.danger {
    background: linear-gradient(135deg, var(--danger) 0%, #dc2626 100%);
}
.admin-special-card h6 {
    font-weight: 600;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.95rem;
}
.admin-special-card p {
    font-size: 0.8rem;
    opacity: 0.85;
    margin-bottom: 14px;
    line-height: 1.5;
}
.admin-special-card .sa-btn {
    background: rgba(255,255,255,0.15);
    border: 1px solid rgba(255,255,255,0.25);
    color: var(--white);
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.8rem;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 44px;
}
.admin-special-card .sa-btn:hover {
    background: rgba(255,255,255,0.25);
    color: var(--white);
}

.admin-toggle-btn {
    background: var(--white);
    color: var(--dark);
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 500;
    font-size: 0.8rem;
    cursor: pointer;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 44px;
}
.admin-toggle-btn:hover {
    transform: scale(1.02);
}
.admin-toggle-btn.active {
    background: var(--danger);
    color: var(--white);
}

.admin-appeal-reason {
    background: var(--gray-50);
    padding: 12px;
    border-radius: 10px;
    margin: 8px 0;
    font-size: 0.8rem;
    line-height: 1.5;
}
.admin-appeal-reason strong { color: var(--dark); }
.admin-appeal-reason small { color: var(--gray-500); display: block; margin-top: 4px; }

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .admin-wrapper {
        padding: 0 12px;
    }

    .admin-header {
        padding: 12px 0;
        top: 0;
    }

    .header-content {
        flex-wrap: wrap;
    }

    .admin-title {
        font-size: 1.1rem;
    }

    .admin-content {
        padding: 16px 0;
    }

    .admin-stat-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
    }

    .admin-stat-card {
        padding: 18px 12px;
        border-radius: 14px;
    }

    .admin-stat-card .stat-icon {
        width: 44px;
        height: 44px;
        font-size: 1.2rem;
        border-radius: 14px;
        margin-bottom: 10px;
    }

    .admin-stat-card .stat-number {
        font-size: 1.75rem;
    }

    .admin-stat-card .stat-label {
        font-size: 0.65rem;
        letter-spacing: 0.8px;
    }

    .admin-tab {
        padding: 8px 14px;
        font-size: 0.8rem;
    }

    .admin-user-card {
        gap: 12px;
        padding: 14px;
    }

    .admin-user-card .user-actions {
        gap: 6px;
    }

    .admin-post-card {
        padding: 14px;
    }

    .admin-section-title {
        font-size: 0.95rem;
    }

    .admin-special-card {
        padding: 16px;
    }
}

@media (max-width: 480px) {
    .admin-wrapper {
        padding: 0 10px;
    }

    .admin-header {
        padding: 10px 0;
    }

    .header-content {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .admin-title {
        font-size: 1rem;
        justify-content: flex-start;
    }

    .admin-nav-wrapper {
        width: 100%;
        min-width: 0;
        margin: 0;
        padding: 0 2px;
    }

    .admin-stat-grid {
        gap: 8px;
    }

    .admin-stat-card {
        padding: 14px 10px;
        border-radius: 12px;
    }

    .admin-stat-card .stat-icon {
        width: 40px;
        height: 40px;
        font-size: 1.1rem;
        border-radius: 12px;
        margin-bottom: 8px;
    }

    .admin-stat-card .stat-number {
        font-size: 1.5rem;
    }

    .admin-stat-card .stat-label {
        font-size: 0.6rem;
        letter-spacing: 0.6px;
    }

    .admin-tab {
        padding: 8px 12px;
        font-size: 0.75rem;
        min-height: 40px;
    }
}

/* Extra large screens */
@media (min-width: 1200px) {
    .admin-stat-grid {
        grid-template-columns: repeat(4, 1fr);
    }
}

@media (min-width: 1600px) {
    .admin-wrapper {
        max-width: 1500px;
    }
    .admin-stat-grid {
        grid-template-columns: repeat(8, 1fr);
    }
}
</style>

<div class="admin-body">
    <div class="admin-wrapper">
        <!-- Header -->
        <div class="admin-header">
            <div class="header-content">
                <div class="admin-nav-wrapper">
                <nav class="admin-nav">
                    <?php $tabs = [
                        'overview' => '<i class="bi bi-grid-1x2"></i> Overview',
                        'users' => '<i class="bi bi-people"></i> Users',
                        'posts' => '<i class="bi bi-file-post"></i> Posts',
                        'appeals' => '<i class="bi bi-chat-left-text"></i> Appeals' . ($stats['appeals'] > 0 ? ' <span class="badge">' . $stats['appeals'] . '</span>' : ''),
                        'banned' => '<i class="bi bi-person-x"></i> Banned',
                        'alert' => '<i class="bi bi-bell-fill"></i> Alert',
                    ];
                    if (isDeveloper()) {
                        $tabs['config'] = '<i class="bi bi-sliders2-vertical"></i> Config';
                    }
                    foreach ($tabs as $t => $label): ?>
                    <a href="?tab=<?= $t ?>" class="admin-tab <?= $tab === $t ? 'active' : '' ?>">
                        <?= $label ?>
                    </a>
                    <?php endforeach; ?>
                </nav>
                </div>
            </div>
        </div>

        <!-- Content -->
        <div class="admin-content">
            <?php if ($msg): ?>
            <div class="admin-alert <?= ($msg_is_error || strpos($msg, 'Invalid') !== false) ? 'error' : 'success' ?>">
                <i class="bi <?= ($msg_is_error || strpos($msg, 'Invalid') !== false) ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill' ?>"></i>
                <?= htmlspecialchars($msg) ?>
            </div>
            <?php endif; ?>

            <?php if ($tab === 'overview'): ?>
            <!-- Statistics -->
            <div class="admin-stat-grid">
                <?php 
                $statConfig = [
                    'users' => ['icon' => 'bi-people-fill', 'class' => 'users', 'label' => 'Users'],
                    'posts' => ['icon' => 'bi-file-post-fill', 'class' => 'posts', 'label' => 'Posts'],
                    'comments' => ['icon' => 'bi-chat-dots-fill', 'class' => 'comments', 'label' => 'Comments'],
                    'likes' => ['icon' => 'bi-heart-fill', 'class' => 'likes', 'label' => 'Likes'],
                    'messages' => ['icon' => 'bi-envelope-fill', 'class' => 'messages', 'label' => 'Messages'],
                    'reposts' => ['icon' => 'bi-repeat', 'class' => 'reposts', 'label' => 'Reposts'],
                    'suspended' => ['icon' => 'bi-person-slash', 'class' => 'suspended', 'label' => 'Suspended'],
                    'appeals' => ['icon' => 'bi-chat-left-text-fill', 'class' => 'appeals', 'label' => 'Appeals'],
                ];
                foreach ($stats as $key => $val): ?>
                <?php if (isset($statConfig[$key])): ?>
                <div class="admin-stat-card">
                    <div class="stat-icon <?= $statConfig[$key]['class'] ?>">
                        <i class="bi <?= $statConfig[$key]['icon'] ?>"></i>
                    </div>
                    <div class="stat-number"><?= number_format($val) ?></div>
                    <div class="stat-label"><?= $statConfig[$key]['label'] ?></div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <!-- Super Admins -->
            <div class="admin-special-card blue">
                <h6><i class="bi bi-shield-fill-check"></i> Super Administrators</h6>
                <div>
                    <?php
                    $saStmt = $db->prepare('SELECT username FROM users WHERE username = :u');
                    foreach (['silo', 'rizal'] as $sa):
                        $saStmt->reset();
                        $saStmt->bindValue(':u', $sa, SQLITE3_TEXT);
                        $saRow = $saStmt->execute()->fetchArray(SQLITE3_NUM);
                        $saUser = $saRow ? $saRow[0] : false;
                        if ($saUser): ?>
                        <a href="../profile/<?= $sa ?>" class="sa-btn">
                            <i class="bi bi-at"></i>@<?= $sa ?>
                        </a>
                    <?php endif; endforeach; ?>
                </div>
            </div>

            <!-- Super Admin PIN Setting -->
            <?php if (isSuperAdmin()):
                require_once __DIR__ . '/../includes/superadmin_gate.php';
                $saHasPin = hasSuperAdminGateConfigured((string)($_SESSION['username'] ?? ''));
            ?>
            <div class="admin-special-card">
                <h6><i class="bi bi-shield-lock-fill"></i> PIN SuperAdmin Anda (6 Digit)</h6>
                <p>Status PIN: <span class="badge <?= $saHasPin ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $saHasPin ? 'Aktif' : 'Belum Diatur' ?></span></p>
                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill" onclick="document.getElementById('saPinAdminBox').classList.toggle('d-none')">
                    <i class="bi bi-key me-1"></i> <?= $saHasPin ? 'Ubah PIN' : 'Buat PIN' ?>
                </button>
                <div id="saPinAdminBox" class="d-none mt-3" style="max-width: 320px;">
                    <form method="POST" autocomplete="off">
                        <?= csrfField() ?>
                        <?php if ($saHasPin): ?>
                        <div class="mb-2">
                            <label class="form-label small text-muted mb-1">PIN Saat Ini</label>
                            <input type="password" name="cur_pin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="6 digit angka" required>
                        </div>
                        <?php endif; ?>
                        <div class="mb-2">
                            <label class="form-label small text-muted mb-1">PIN Baru (6 Digit)</label>
                            <input type="password" name="new_pin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="6 digit angka baru" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small text-muted mb-1">Konfirmasi PIN Baru</label>
                            <input type="password" name="conf_pin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="Ulangi 6 digit angka" required>
                        </div>
                        <button type="submit" name="update_sa_pin" value="1" class="btn btn-sm btn-dark rounded-pill fw-bold">
                            Simpan PIN
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <!-- Maintenance Mode -->
            <?php if (isSuperAdmin()): ?>
            <div class="admin-special-card <?= isMaintenanceMode($db) ? 'danger' : '' ?>">
                <h6><i class="bi bi-tools"></i> Maintenance Mode</h6>
                <p>When enabled, regular and Basic/Medium users will see the maintenance popup bar. Admin, Super Admin, and Moderator / Super badge retain full access.</p>
                <form method="POST" style="display: inline;">
                    <?= csrfField() ?>
                    <button name="toggle_maintenance" class="admin-toggle-btn <?= isMaintenanceMode($db) ? 'active' : '' ?>">
                        <i class="bi bi-<?= isMaintenanceMode($db) ? 'x-circle-fill' : 'toggle-on' ?>"></i>
                        <?= isMaintenanceMode($db) ? 'Disable' : 'Enable' ?>
                    </button>
                </form>
                <?php if (isMaintenanceMode($db)): ?>
                <span style="margin-left: 12px; opacity: 0.85; font-size: 0.8rem;"><i class="bi bi-info-circle"></i> Active</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php elseif ($tab === 'users'): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-people-fill"></i> All Users</h5>
            </div>
            <div class="admin-proto-card">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <div class="fw-bold" style="font-size:.95rem;color:#0f172a;"><i class="bi bi-person-plus-fill text-primary me-1"></i> Buat User Prototype</div>
                        <div class="text-muted" style="font-size:.78rem;">Nama, password, &amp; email bebas (kosong = <code>{username}@postquily.id</code>). Otomatis bypass verifikasi &amp; OTP email.</div>
                    </div>
                </div>
                <form method="POST" action="?tab=users">
                    <?= csrfField() ?>
                    <div class="admin-proto-grid">
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoUsernameInput">Nama / Username</label>
                            <input type="text" name="proto_username" id="protoUsernameInput" class="form-control form-control-sm admin-input w-100" maxlength="24" pattern="[A-Za-z0-9_]+" placeholder="cth: tester_01" required autocomplete="off">
                        </div>
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoPasswordInput">Password</label>
                            <input type="text" name="proto_password" id="protoPasswordInput" class="form-control form-control-sm admin-input w-100" placeholder="Password bebas..." required autocomplete="new-password">
                        </div>
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoEmailInput">Email (opsional)</label>
                            <input type="text" name="proto_email" id="protoEmailInput" class="form-control form-control-sm admin-input w-100" placeholder="{username}@postquily.id" autocomplete="off">
                        </div>
                        <?php if (isSuperAdmin()): ?>
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoRoleSelect">Role</label>
                            <select name="proto_role" id="protoRoleSelect" class="form-select-modern w-100">
                                <option value="user">User</option>
                                <option value="basic">Basic</option>
                                <option value="medium">Medium</option>
                                <option value="super">Super</option>
                                <option value="moderator">Moderator</option>
                                <option value="admin">Admin</option>
                                <option value="developer">Developer</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoQlLevelInput">QL Level Awal</label>
                            <input type="number" name="proto_ql_level" id="protoQlLevelInput" class="form-control form-control-sm admin-input w-100" min="1" max="999" value="1">
                        </div>
                        <div>
                            <label class="form-label small fw-semibold text-muted mb-1" for="protoQleInput">QLE Awal (Total)</label>
                            <input type="number" name="proto_qle" id="protoQleInput" class="form-control form-control-sm admin-input w-100" min="0" max="1000000000" value="0">
                            <div class="text-muted mt-1" id="protoQlHint" style="font-size:.7rem;">QL 1 · 0 / 1,000 QLE</div>
                        </div>
                        <?php else: ?>
                        <input type="hidden" name="proto_role" value="user">
                        <?php endif; ?>
                    </div>
                    <div class="mt-3 d-flex justify-content-end">
                        <button type="submit" name="create_prototype_user" class="btn btn-primary btn-sm rounded-pill px-4 fw-semibold">
                            <i class="bi bi-plus-circle me-1"></i> Buat User Prototype
                        </button>
                    </div>
                </form>
            </div>
            <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
            document.addEventListener('DOMContentLoaded', function() {
                var uInp = document.getElementById('protoUsernameInput');
                var eInp = document.getElementById('protoEmailInput');
                if (uInp && eInp) {
                    uInp.addEventListener('input', function() {
                        var v = uInp.value.trim().toLowerCase();
                        eInp.placeholder = (v ? v : '{username}') + '@postquily.id';
                    });
                }

                var lvlInp = document.getElementById('protoQlLevelInput');
                var qleInp = document.getElementById('protoQleInput');
                var qlHint = document.getElementById('protoQlHint');
                if (lvlInp && qleInp && qlHint) {
                    function qleForNext(lvl) {
                        var l = Math.max(1, lvl);
                        if (l <= 100) return Math.round(1000 * Math.pow(1.045, l - 1));
                        return Math.round(1000 * Math.pow(1.045, 99) * Math.pow(1.08, l - 100));
                    }
                    function minQleForLevel(targetLvl) {
                        var t = Math.max(1, Math.min(999, targetLvl));
                        var sum = 0;
                        for (var i = 1; i < t; i++) sum += qleForNext(i);
                        return sum;
                    }
                    function calcFromQle(totalQle) {
                        var rem = Math.max(0, totalQle);
                        var lvl = 1;
                        var req = qleForNext(lvl);
                        while (rem >= req && lvl < 999) {
                            rem -= req;
                            lvl++;
                            req = qleForNext(lvl);
                        }
                        return { level: lvl, current: rem, next: req };
                    }
                    function renderHint(info) {
                        qlHint.textContent = 'QL ' + info.level + ' · ' + info.current.toLocaleString('en-US') + ' / ' + info.next.toLocaleString('en-US') + ' QLE';
                    }
                    lvlInp.addEventListener('input', function() {
                        var lvl = parseInt(lvlInp.value || '1', 10);
                        if (isNaN(lvl)) lvl = 1;
                        lvl = Math.max(1, Math.min(999, lvl));
                        var total = minQleForLevel(lvl);
                        qleInp.value = String(total);
                        renderHint(calcFromQle(total));
                    });
                    qleInp.addEventListener('input', function() {
                        var total = parseInt(qleInp.value || '0', 10);
                        if (isNaN(total) || total < 0) total = 0;
                        var info = calcFromQle(total);
                        lvlInp.value = String(info.level);
                        renderHint(info);
                    });
                }
            });
            </script>
            <?php
            $users = $db->query("SELECT *, (SELECT COUNT(*) FROM posts WHERE user_id=users.id) as pc FROM users ORDER BY created_at DESC");
            while ($u = $users->fetchArray(SQLITE3_ASSOC)):
                $is_sa = in_array($u['username'], ['silo', 'rizal']);
            ?>
            <div class="admin-user-card">
                <div class="user-avatar">
                    <?= getAvatarHtml($u['username'], $u['avatar_url'] ?? '', 48) ?>
                </div>
                <div class="user-info">
                    <div class="user-name">
                        @<?= htmlspecialchars($u['username']) ?>
                        <?php if (!empty($u['is_prototype'])): ?>
                        <span class="admin-badge proto" title="Akun ini adalah user prototype dari admin untuk testing suatu use case.">Prototype</span>
                        <?php endif; ?>
                        <?php if ($u['role'] === 'superadmin'): ?>
                        <span class="admin-badge superadmin">Superadmin</span>
                        <?php elseif ($u['role'] === 'developer'): ?>
                        <span class="admin-badge developer">Developer</span>
                        <?php elseif ($u['role'] === 'admin'): ?>
                        <span class="admin-badge admin">Admin</span>
                        <?php elseif ($u['role'] === 'moderator'): ?>
                        <span class="admin-badge moderator">Moderator</span>
                        <?php elseif ($u['role'] === 'super'): ?>
                        <span class="admin-badge super">Super</span>
                        <?php elseif ($u['role'] === 'medium'): ?>
                        <span class="admin-badge medium">Medium</span>
                        <?php elseif ($u['role'] === 'basic'): ?>
                        <span class="admin-badge basic">Basic</span>
                        <?php elseif ($u['is_premium']): ?>
                        <span class="admin-badge premium"><i class="bi bi-gem"></i></span>
                        <?php endif; ?>
                        <?php if (!$u['is_active']): ?>
                        <span class="admin-badge suspended">Off</span>
                        <?php endif; ?>
                    </div>
                    <div class="user-meta">
                        <?= htmlspecialchars($u['email'] ?? '') ?> · <?= formatCompactCount((int)$u['pc']) ?> posts · <?= htmlspecialchars($u['role']) ?> · <?= date('d M Y', strtotime($u['created_at'])) ?>
                    </div>
                </div>
                <?php if (!$is_sa && $u['id'] != $_SESSION['user_id']): ?>
                <div class="user-actions">
                    <?php if (isSuperAdmin() || isDeveloper()): ?>
                    <div class="action-row">
                        <form method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <select name="new_role" class="form-select-modern">
                                <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>User</option>
                                <option value="basic" <?= $u['role'] === 'basic' ? 'selected' : '' ?>>Basic</option>
                                <option value="medium" <?= $u['role'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                                <option value="super" <?= $u['role'] === 'super' ? 'selected' : '' ?>>Super</option>
                                <option value="moderator" <?= $u['role'] === 'moderator' ? 'selected' : '' ?>>Moderator</option>
                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                <option value="developer" <?= $u['role'] === 'developer' ? 'selected' : '' ?>>Developer</option>
                            </select>
                            <button name="change_role" class="admin-action-btn btn-primary" title="Set Role"><i class="bi bi-check-lg"></i></button>
                        </form>
                    </div>
                    <div class="action-row">
                        <form method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <button name="toggle_premium" class="admin-action-btn <?= $u['is_premium'] ? 'btn-warning' : 'btn-outline' ?>" title="<?= $u['is_premium'] ? 'Remove Premium' : 'Add Premium' ?>">
                                <i class="bi bi-gem"></i>
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                    <div class="action-row">
                        <form method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <button name="toggle_user" class="admin-action-btn <?= $u['is_active'] ? 'btn-warning' : 'btn-success' ?>" title="<?= $u['is_active'] ? 'Suspend' : 'Activate' ?>">
                                <i class="bi bi-<?= $u['is_active'] ? 'slash-circle' : 'check-circle-fill' ?>"></i>
                            </button>
                        </form>
                    </div>
                    <div class="action-row">
                        <form method="POST" onsubmit="return confirm('Delete @<?= addslashes($u['username']) ?>?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <button name="delete_user" class="admin-action-btn btn-danger" title="Delete">
                                <i class="bi bi-trash3-fill"></i>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php endwhile; ?>

            <?php elseif ($tab === 'posts'): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-file-post-fill"></i> All Posts</h5>
            </div>
            <?php
            $posts = $db->query("SELECT posts.*, users.username, users.avatar_url FROM posts JOIN users ON posts.user_id=users.id ORDER BY posts.created_at DESC LIMIT 50");
            $lcStmt = $db->prepare('SELECT COUNT(*) FROM likes WHERE post_id = :pid');
            $ccStmt = $db->prepare('SELECT COUNT(*) FROM comments WHERE post_id = :pid');
            while ($p = $posts->fetchArray(SQLITE3_ASSOC)):
                $pid = (int)$p['id'];
                $lcStmt->reset();
                $lcStmt->bindValue(':pid', $pid, SQLITE3_INTEGER);
                $lc = (int)$lcStmt->execute()->fetchArray(SQLITE3_NUM)[0];
                $ccStmt->reset();
                $ccStmt->bindValue(':pid', $pid, SQLITE3_INTEGER);
                $cc = (int)$ccStmt->execute()->fetchArray(SQLITE3_NUM)[0];
            ?>
            <div class="admin-post-card">
                <div class="post-header">
                    <div class="post-avatar">
                        <?= getAvatarHtml($p['username'], $p['avatar_url'] ?? '', 40) ?>
                    </div>
                    <div class="post-info">
                        <div class="post-user">@<?= htmlspecialchars($p['username']) ?></div>
                        <div class="post-time"><?= date('d M Y, H:i', strtotime($p['created_at'])) ?></div>
                    </div>
                    <div class="post-actions">
                        <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this post?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                            <button name="delete_post_admin" class="admin-action-btn btn-danger" title="Delete Post">
                                <i class="bi bi-trash3-fill"></i>
                            </button>
                        </form>
                    </div>
                </div>
                <div class="post-content">
                    <?= htmlspecialchars(substr($p['content'], 0, 200)) ?><?= strlen($p['content']) > 200 ? '...' : '' ?>
                </div>
                <?php if (!empty($p['image_url'])): ?>
                <div class="post-image">
                    <img src="<?= htmlspecialchars($p['image_url']) ?>" alt="Post image">
                </div>
                <?php endif; ?>
                <div class="post-stats">
                    <span><i class="bi bi-heart-fill" style="color: var(--danger);"></i> <?= $lc ?></span>
                    <span><i class="bi bi-chat-fill" style="color: var(--primary);"></i> <?= $cc ?></span>
                </div>
            </div>
            <?php endwhile; ?>

            <?php elseif ($tab === 'appeals'): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-chat-left-text-fill"></i> Appeal Requests</h5>
            </div>
            <?php
            $appeals = $db->query("SELECT appeals.*, users.username, users.violation_count, users.ban_reason FROM appeals JOIN users ON appeals.user_id = users.id WHERE appeals.status = 'pending' ORDER BY appeals.created_at DESC");
            $hasAppeals = false;
            while ($a = $appeals->fetchArray(SQLITE3_ASSOC)):
                $hasAppeals = true;
            ?>
            <div class="admin-user-card">
                <div class="user-avatar">
                    <?= getAvatarHtml($a['username'], $a['avatar_url'] ?? '', 48) ?>
                </div>
                <div class="user-info">
                    <div class="user-name">
                        @<?= htmlspecialchars($a['username']) ?>
                        <span class="admin-badge suspended"><?= $a['violation_count'] ?> Viol.</span>
                    </div>
                    <div class="admin-appeal-reason">
                        <strong>Ban Reason:</strong> <?= htmlspecialchars($a['ban_reason'] ?: 'Multiple violations') ?><br>
                        <strong>Appeal:</strong> <?= htmlspecialchars($a['reason']) ?>
                        <small>Submitted: <?= date('d M Y, H:i', strtotime($a['created_at'])) ?></small>
                    </div>
                </div>
                <div class="user-actions">
                    <div class="action-row">
                        <form method="POST" style="display: inline;">
                            <?= csrfField() ?>
                            <input type="hidden" name="appeal_id" value="<?= $a['id'] ?>">
                            <input type="hidden" name="action" value="approve">
                            <button name="process_appeal" class="admin-action-btn btn-success" title="Approve">
                                <i class="bi bi-check-circle-fill"></i>
                            </button>
                        </form>
                        <form method="POST" style="display: inline-flex; gap: 4px; align-items: center;">
                            <?= csrfField() ?>
                            <input type="hidden" name="appeal_id" value="<?= $a['id'] ?>">
                            <input type="hidden" name="action" value="permanent">
                            <input type="text" name="admin_note" placeholder="Reason" class="admin-input" style="width: 120px;">
                            <button name="process_appeal" class="admin-action-btn btn-danger" title="Reject">
                                <i class="bi bi-x-circle-fill"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            <?php if (!$hasAppeals): ?>
            <div class="admin-alert success">
                <i class="bi bi-check-circle-fill"></i> No pending appeals.
            </div>
            <?php endif; ?>

            <?php elseif ($tab === 'banned'): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-person-x-fill"></i> Banned Users</h5>
            </div>
            <?php
            $banned = $db->query("SELECT * FROM users WHERE is_active = 0 ORDER BY banned_at DESC");
            $hasBanned = false;
            while ($b = $banned->fetchArray(SQLITE3_ASSOC)):
                $is_sa = in_array($b['username'], ['silo', 'rizal']);
                if ($is_sa) continue;
                $hasBanned = true;
            ?>
            <div class="admin-user-card">
                <div class="user-avatar">
                    <?= getAvatarHtml($b['username'], $b['avatar_url'] ?? '', 48) ?>
                </div>
                <div class="user-info">
                    <div class="user-name">
                        @<?= htmlspecialchars($b['username']) ?>
                        <?php if ($b['is_permanent_ban']): ?>
                        <span class="admin-badge permanent">Permanent</span>
                        <?php else: ?>
                        <span class="admin-badge suspended">Suspended</span>
                        <?php endif; ?>
                    </div>
                    <div class="user-meta">
                        <strong>Reason:</strong> <?= htmlspecialchars($b['ban_reason'] ?: 'Policy violation') ?><br>
                        <strong>Violations:</strong> <?= (int)$b['violation_count'] ?> · <strong>Banned:</strong> <?= $b['banned_at'] ? date('d M Y, H:i', strtotime($b['banned_at'])) : 'N/A' ?>
                    </div>
                </div>
                <div class="user-actions">
                    <div class="action-row">
                        <form method="POST" style="display: inline;">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $b['id'] ?>">
                            <button name="lift_ban" class="admin-action-btn btn-success" title="Restore" onclick="return confirm('Restore this account?')">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                        </form>
                        <?php if (!$b['is_permanent_ban']): ?>
                        <form method="POST" style="display: inline;">
                            <?= csrfField() ?>
                            <input type="hidden" name="target_id" value="<?= $b['id'] ?>">
                            <button name="permanent_ban" class="admin-action-btn btn-dark" title="Permanent Ban" onclick="return confirm('Permanently ban this user?')">
                                <i class="bi bi-slash-circle-fill"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            <?php if (!$hasBanned): ?>
            <div class="admin-alert success">
                <i class="bi bi-check-circle-fill"></i> No banned users.
            </div>
            <?php endif; ?>
            <?php elseif ($tab === 'alert'): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-bell-fill"></i> Kirim Alert</h5>
            </div>

            <!-- Form Kirim Alert -->
            <div class="admin-card">
                <form method="POST">
                    <?= csrfField() ?>
                    <div style="margin-bottom:12px;">
                        <label style="font-size:0.8rem;font-weight:600;color:var(--gray-700);display:block;margin-bottom:6px;">Judul (opsional)</label>
                        <input type="text" name="alert_title" class="admin-input" style="width:100%;" placeholder="Contoh: Maintenance / Update / Info" maxlength="100">
                    </div>
                    <div style="margin-bottom:12px;">
                        <label style="font-size:0.8rem;font-weight:600;color:var(--gray-700);display:block;margin-bottom:6px;">Pesan Alert <span style="color:var(--danger);">*</span></label>
                        <textarea name="alert_message" class="admin-input" style="width:100%;min-height:110px;resize:vertical;" placeholder="Tulis teks alert di sini..." maxlength="1000" required></textarea>
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="font-size:0.8rem;font-weight:600;color:var(--gray-700);display:block;margin-bottom:6px;">Tipe Alert</label>
                        <select name="alert_type" class="form-select-modern">
                            <option value="info">Info</option>
                            <option value="warning">Warning</option>
                            <option value="danger">Danger</option>
                            <option value="success">Success</option>
                        </select>
                    </div>
                    <button name="send_alert" class="admin-toggle-btn" style="background:var(--primary);color:#fff;">
                        <i class="bi bi-send-fill"></i> Kirim Alert
                    </button>
                </form>
            </div>

            <!-- Daftar Alert -->
            <div class="admin-section-header" style="margin-top:24px;">
                <h5 class="admin-section-title"><i class="bi bi-list-ul"></i> Daftar Alert</h5>
                <span style="font-size:0.8rem;color:var(--gray-500);"><?= (int)$db->querySingle("SELECT COUNT(*) FROM alerts") ?> total</span>
            </div>
            <?php
            $alerts = $db->query("SELECT a.*, u.username FROM alerts a LEFT JOIN users u ON a.created_by = u.id ORDER BY a.created_at DESC LIMIT 100");
            $hasAlerts = false;
            while ($al = $alerts->fetchArray(SQLITE3_ASSOC)):
                $hasAlerts = true;
                $al_color = $al['type']==='danger' ? 'var(--danger)' : ($al['type']==='warning' ? 'var(--warning)' : ($al['type']==='success' ? 'var(--success)' : 'var(--primary)'));
            ?>
            <div class="admin-card" style="border-left:4px solid <?= $al_color ?>;">
                <div style="display:flex;align-items:flex-start;gap:12px;">
                    <div style="flex:1;min-width:0;">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <?php if (!empty($al['title'])): ?>
                            <strong style="font-size:0.85rem;color:var(--dark);"><?= htmlspecialchars($al['title']) ?></strong>
                            <?php endif; ?>
                            <span class="admin-badge" style="background:<?= $al_color ?>;color:#fff;"><?= htmlspecialchars($al['type']) ?></span>
                            <?php if (!$al['is_active']): ?>
                            <span class="admin-badge" style="background:var(--gray-500);color:#fff;">Nonaktif</span>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:0.85rem;color:#333;line-height:1.55;margin-top:8px;word-break:break-word;">
                            <?= nl2br(htmlspecialchars($al['message'])) ?>
                        </div>
                        <div style="font-size:0.7rem;color:var(--gray-500);margin-top:8px;">
                            <i class="bi bi-clock"></i> <?= date('d M Y, H:i', strtotime($al['created_at'])) ?> · @<?= htmlspecialchars($al['username'] ?: 'admin') ?>
                        </div>
                    </div>
                    <div style="display:flex;gap:6px;flex-shrink:0;">
                        <form method="POST" style="display:inline;">
                            <?= csrfField() ?>
                            <input type="hidden" name="alert_id" value="<?= $al['id'] ?>">
                            <button name="toggle_alert" class="admin-action-btn <?= $al['is_active'] ? 'btn-warning' : 'btn-success' ?>" title="<?= $al['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                <i class="bi bi-<?= $al['is_active'] ? 'pause-circle-fill' : 'play-circle-fill' ?>"></i>
                            </button>
                        </form>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Hapus alert ini?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="alert_id" value="<?= $al['id'] ?>">
                            <button name="delete_alert" class="admin-action-btn btn-danger" title="Hapus">
                                <i class="bi bi-trash3-fill"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            <?php if (!$hasAlerts): ?>
            <div class="admin-alert success">
                <i class="bi bi-check-circle-fill"></i> Belum ada alert. Kirim alert pertama melalui form di atas.
            </div>
            <?php endif; ?>
            <?php elseif ($tab === 'config' && isDeveloper()): ?>
            <div class="admin-section-header">
                <h5 class="admin-section-title"><i class="bi bi-sliders2-vertical"></i> System & Bot Configuration</h5>
                <span class="admin-badge developer"><i class="bi bi-code-slash me-1"></i> Khusus Role Developer</span>
            </div>

            <!-- Card 1: SQLite3 Database Backup -->
            <div class="admin-card mb-4" style="border-top:4px solid var(--primary);">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:14px;">
                    <div>
                        <h6 style="font-size:1.05rem;font-weight:700;color:var(--dark);margin-bottom:4px;display:flex;align-items:center;gap:8px;">
                            <i class="bi bi-database-fill-down" style="color:var(--primary);font-size:1.25rem;"></i>
                            Backup Data SQLite3
                        </h6>
                        <p style="font-size:0.8rem;color:var(--gray-500);margin:0;">
                            Ekspor snapshot database SQLite3 secara aman dengan SQLite <code>VACUUM INTO</code> (WAL-safe, bersih, tanpa lock/korupsi data).
                        </p>
                    </div>
                </div>

                <!-- Database Metrics -->
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:12px;margin-bottom:16px;">
                    <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:10px;padding:12px;">
                        <div style="font-size:0.75rem;color:var(--gray-500);font-weight:600;">Ukuran Database Utama</div>
                        <div style="font-size:1.15rem;font-weight:700;color:var(--dark);margin-top:2px;">
                            <?= file_exists($dbPath) ? number_format(filesize($dbPath) / 1024, 1) . ' KB' : '0 KB' ?>
                        </div>
                        <div style="font-size:0.7rem;color:var(--gray-500);margin-top:2px;font-family:monospace;">data.db</div>
                    </div>
                    <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:10px;padding:12px;">
                        <div style="font-size:0.75rem;color:var(--gray-500);font-weight:600;">Total Akun & Konten</div>
                        <div style="font-size:1.15rem;font-weight:700;color:var(--dark);margin-top:2px;">
                            <?= number_format($stats['users']) ?> Users · <?= number_format($stats['posts']) ?> Posts
                        </div>
                        <div style="font-size:0.7rem;color:var(--gray-500);margin-top:2px;"><?= number_format($stats['comments']) ?> Komentar</div>
                    </div>
                    <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:10px;padding:12px;">
                        <div style="font-size:0.75rem;color:var(--gray-500);font-weight:600;">Terakhir Diperbarui</div>
                        <div style="font-size:0.95rem;font-weight:700;color:var(--dark);margin-top:4px;">
                            <?= file_exists($dbPath) ? date('d M Y, H:i', filemtime($dbPath)) : '-' ?>
                        </div>
                        <div style="font-size:0.7rem;color:var(--success);margin-top:2px;"><i class="bi bi-shield-check"></i> WAL Mode Aktif</div>
                    </div>
                </div>

                <!-- Backup Action Buttons -->
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <form method="POST" style="margin:0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="backup_sqlite" value="data">
                        <button type="submit" class="admin-toggle-btn" style="background:var(--primary);color:#fff;display:inline-flex;align-items:center;gap:8px;padding:10px 20px;border-radius:10px;font-weight:600;font-size:0.9rem;border:none;cursor:pointer;">
                            <i class="bi bi-download"></i> Unduh Backup data.db (SQLite3)
                        </button>
                    </form>
                    <form method="POST" style="margin:0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="backup_sqlite" value="all">
                        <button type="submit" class="admin-toggle-btn" style="background:var(--gray-700);color:#fff;display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:10px;font-weight:600;font-size:0.9rem;border:none;cursor:pointer;">
                            <i class="bi bi-file-earmark-zip-fill"></i> Unduh Semua DB (.zip)
                        </button>
                    </form>
                </div>
            </div>

            <!-- Card 2: Pengaturan Pairing WhatsApp Bot (wa-bot) -->
            <div class="admin-card mb-4" style="border-top:4px solid #25D366;">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:14px;">
                    <div>
                        <h6 style="font-size:1.05rem;font-weight:700;color:var(--dark);margin-bottom:4px;display:flex;align-items:center;gap:8px;">
                            <i class="bi bi-whatsapp" style="color:#25D366;font-size:1.3rem;"></i>
                            Pengaturan Pairing WhatsApp Bot (wa-bot)
                        </h6>
                        <p style="font-size:0.8rem;color:var(--gray-500);margin:0;">
                            Kelola nomor bot WhatsApp untuk pengiriman OTP verifikasi & notifikasi platform. Anda dapat mengganti nomor kapan saja.
                        </p>
                    </div>
                    <button type="button" id="btnRefreshWa" class="admin-action-btn btn-outline" title="Cek & Refresh Status Bot" style="width:36px;height:36px;min-width:36px;min-height:36px;">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>

                <!-- Live Bot Status Banner -->
                <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:12px;padding:14px;margin-bottom:18px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <span style="font-size:0.8rem;font-weight:600;color:var(--gray-700);">Status Service Bot:</span>
                            <span id="waServiceStatusBadge" class="admin-badge" style="background:#e2e8f0;color:#334155;">
                                <span class="spinner-border spinner-border-sm" style="width:12px;height:12px;border-width:2px;"></span> Memeriksa...
                            </span>
                            <span style="font-size:0.8rem;font-weight:600;color:var(--gray-700);margin-left:8px;">Koneksi WhatsApp:</span>
                            <span id="waConnStatusBadge" class="admin-badge" style="background:#e2e8f0;color:#334155;">
                                <span class="spinner-border spinner-border-sm" style="width:12px;height:12px;border-width:2px;"></span> Memeriksa...
                            </span>
                        </div>
                        <div id="waDeviceMeta" style="font-size:0.75rem;color:var(--gray-500);font-family:monospace;"></div>
                    </div>

                    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid var(--border);font-size:0.85rem;">
                        <div>
                            <span style="color:var(--gray-500);">Nomor Bot Aktif:</span>
                            <strong id="waActivePhoneText" style="margin-left:6px;font-family:monospace;color:var(--dark);">-</strong>
                        </div>
                        <div id="waAccountWrap" style="display:none;">
                            <span style="color:var(--gray-500);">Nama Akun:</span>
                            <strong id="waAccountNameText" style="margin-left:6px;color:var(--dark);">-</strong>
                        </div>
                        <div style="margin-left:auto;">
                            <button type="button" id="btnDisconnectWa" class="btn btn-sm btn-outline-danger rounded-pill" style="display:none;font-size:0.75rem;font-weight:600;padding:4px 12px;">
                                <i class="bi bi-power me-1"></i> Putuskan / Ganti Nomor
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pairing Form: Bisa ganti-ganti nomor -->
                <div style="max-width:540px;margin-bottom:18px;">
                    <label for="waInputPhone" style="font-size:0.85rem;font-weight:600;color:var(--gray-700);display:block;margin-bottom:6px;">
                        Ganti / Masukkan Nomor WhatsApp Bot
                    </label>
                    <div style="display:flex;gap:8px;">
                        <div style="position:relative;flex:1;">
                            <input type="tel" id="waInputPhone" class="admin-input" style="width:100%;font-size:1.05rem;font-family:monospace;font-weight:600;letter-spacing:1px;padding-left:14px;" placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx">
                        </div>
                        <button type="button" id="btnPairWa" class="admin-toggle-btn" style="background:#25D366;color:#fff;display:inline-flex;align-items:center;gap:6px;padding:0 22px;border-radius:10px;font-weight:700;font-size:0.95rem;border:none;cursor:pointer;white-space:nowrap;transition:transform .15s ease;">
                            <i class="bi bi-qr-code-scan"></i> Pairing
                        </button>
                    </div>
                    <div style="font-size:0.75rem;color:var(--gray-500);margin-top:6px;">
                        <i class="bi bi-info-circle me-1"></i> Format dapat menggunakan awalan <code>08...</code> atau <code>628...</code>. Masukkan nomor baru dan klik <strong>Pairing</strong> untuk mengganti nomor bot.
                    </div>
                </div>

                <!-- Realtime Pairing Code Card -->
                <div id="waPairingCard" style="display:none;background:linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);border:2px dashed #86efac;border-radius:14px;padding:20px;margin-bottom:18px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
                        <span style="font-size:0.85rem;font-weight:700;color:#166534;display:flex;align-items:center;gap:6px;">
                            <i class="bi bi-key-fill" style="color:#22c55e;"></i> Kode Pairing WhatsApp Anda (Realtime)
                        </span>
                        <span id="waPairingTimer" class="badge" style="background:#bbf7d0;color:#166534;font-size:0.75rem;">Kode Aktif</span>
                    </div>

                    <!-- Giant Monospace Code -->
                    <div style="display:flex;align-items:center;gap:12px;margin:14px 0;flex-wrap:wrap;">
                        <div id="waPairingCodeVal" style="font-size:2.3rem;font-weight:800;letter-spacing:6px;color:#0f172a;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;background:#ffffff;padding:12px 22px;border-radius:12px;border:1.5px solid #86efac;box-shadow:0 2px 8px rgba(0,0,0,0.04);user-select:all;">
                            ---- - ----
                        </div>
                        <button type="button" id="btnCopyWaCode" class="admin-action-btn btn-primary" title="Salin Kode Pairing" style="width:44px;height:44px;border-radius:12px;">
                            <i class="bi bi-clipboard" style="font-size:1.15rem;"></i>
                        </button>
                        <span id="copyFeedback" style="font-size:0.8rem;color:#16a34a;font-weight:600;display:none;">Tersalin!</span>
                    </div>

                    <!-- Realtime Polling Spinner -->
                    <div id="waWaitingPrompt" style="display:flex;align-items:center;gap:8px;font-size:0.85rem;color:#065f46;font-weight:600;margin-bottom:12px;">
                        <div class="spinner-border spinner-border-sm" role="status" style="width:14px;height:14px;border-width:2px;color:#10b981;"></div>
                        <span>Menunggu Anda memasukkan kode di aplikasi WhatsApp HP...</span>
                    </div>

                    <!-- Step-by-step instructions -->
                    <div style="background:#ffffff;border:1px solid #dcfce7;border-radius:10px;padding:14px;font-size:0.8rem;color:#1e293b;line-height:1.6;">
                        <div style="font-weight:700;margin-bottom:6px;color:#15803d;"><i class="bi bi-phone me-1"></i> Cara Menghubungkan di HP WhatsApp:</div>
                        <ol style="margin:0;padding-left:20px;">
                            <li>Buka WhatsApp di HP dengan nomor: <strong id="waInstructionPhone" style="font-family:monospace;color:#15803d;">+62...</strong></li>
                            <li>Tekan menu <strong>Titik Tiga</strong> (Android) atau <strong>Pengaturan / Settings</strong> (iOS).</li>
                            <li>Pilih <strong>Perangkat Tertaut (Linked Devices)</strong> &gt; <strong>Tautkan Perangkat (Link a Device)</strong>.</li>
                            <li>Pilih opsi <strong>"Tautkan dengan nomor telepon saja" (Link with phone number instead)</strong> di bagian bawah layar.</li>
                            <li>Ketikkan 8 digit kode pairing di atas.</li>
                            <li>Selesai! Status di sini akan otomatis terhubung secara realtime.</li>
                        </ol>
                    </div>
                </div>

                <!-- Connected Success Notice -->
                <div id="waSuccessBanner" style="display:none;background:#f0fdf4;border:1.5px solid #86efac;border-radius:12px;padding:16px;margin-bottom:18px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <i class="bi bi-check-circle-fill" style="color:#16a34a;font-size:1.6rem;flex-shrink:0;"></i>
                        <div>
                            <strong style="color:#166534;font-size:0.95rem;display:block;">WhatsApp Bot Berhasil Terhubung!</strong>
                            <span style="color:#15803d;font-size:0.8rem;">Bot kini aktif dan siap melayani verifikasi OTP serta notifikasi pesan WhatsApp platform Postquily.</span>
                        </div>
                    </div>
                </div>

                <!-- Test Message / OTP Sender -->
                <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:12px;padding:14px;">
                    <h6 style="font-size:0.85rem;font-weight:700;color:var(--dark);margin-bottom:6px;display:flex;align-items:center;gap:6px;">
                        <i class="bi bi-send-check" style="color:var(--primary);"></i> Uji Coba Kirim OTP WhatsApp
                    </h6>
                    <p style="font-size:0.75rem;color:var(--gray-500);margin-bottom:10px;">
                        Pastikan bot dapat mengirim pesan ke nomor target. Masukkan nomor tujuan di bawah untuk mengirim kode OTP tes.
                    </p>
                    <div style="display:flex;gap:8px;max-width:440px;">
                        <input type="tel" id="waTestPhone" class="admin-input" style="flex:1;font-size:0.85rem;font-family:monospace;" placeholder="Nomor WhatsApp tujuan tes">
                        <button type="button" id="btnTestOtp" class="btn btn-sm btn-dark rounded-pill px-3 fw-bold" style="white-space:nowrap;">
                            <i class="bi bi-send me-1"></i> Tes Kirim
                        </button>
                    </div>
                    <div id="waTestFeedback" style="font-size:0.8rem;margin-top:8px;display:none;"></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
document.addEventListener('DOMContentLoaded', function() {
    var navWrap = document.querySelector('.admin-nav-wrapper');
    if (navWrap) {
        var activeTab = navWrap.querySelector('.admin-tab.active');
        if (activeTab) {
            activeTab.scrollIntoView({ behavior: 'auto', inline: 'center', block: 'nearest' });
        }

        navWrap.addEventListener('wheel', function(e) {
            if (navWrap.scrollWidth > navWrap.clientWidth && Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
                e.preventDefault();
                navWrap.scrollLeft += e.deltaY;
            }
        }, { passive: false });
    }

    // Config Tab: WhatsApp Bot pairing and live status
    var btnPairWa = document.getElementById('btnPairWa');
    if (!btnPairWa) return; // Not on config tab or not a developer

    var csrfToken = <?= json_encode(getCsrfToken()) ?>;
    var waInputPhone = document.getElementById('waInputPhone');
    var btnRefreshWa = document.getElementById('btnRefreshWa');
    var btnDisconnectWa = document.getElementById('btnDisconnectWa');
    var waServiceStatusBadge = document.getElementById('waServiceStatusBadge');
    var waConnStatusBadge = document.getElementById('waConnStatusBadge');
    var waActivePhoneText = document.getElementById('waActivePhoneText');
    var waAccountWrap = document.getElementById('waAccountWrap');
    var waAccountNameText = document.getElementById('waAccountNameText');
    var waDeviceMeta = document.getElementById('waDeviceMeta');
    var waPairingCard = document.getElementById('waPairingCard');
    var waPairingCodeVal = document.getElementById('waPairingCodeVal');
    var waInstructionPhone = document.getElementById('waInstructionPhone');
    var waSuccessBanner = document.getElementById('waSuccessBanner');
    var btnCopyWaCode = document.getElementById('btnCopyWaCode');
    var copyFeedback = document.getElementById('copyFeedback');
    var btnTestOtp = document.getElementById('btnTestOtp');
    var waTestPhone = document.getElementById('waTestPhone');
    var waTestFeedback = document.getElementById('waTestFeedback');

    var pollInterval = null;

    function renderStatus(data) {
        if (!data || !data.botRunning) {
            waServiceStatusBadge.style.background = '#fee2e2';
            waServiceStatusBadge.style.color = '#b91c1c';
            waServiceStatusBadge.innerHTML = '<i class="bi bi-x-circle-fill me-1"></i> Offline';
            waConnStatusBadge.style.background = '#f1f5f9';
            waConnStatusBadge.style.color = '#64748b';
            waConnStatusBadge.innerHTML = 'Tidak Terhubung';
            btnDisconnectWa.style.display = 'none';
            waDeviceMeta.textContent = data && data.error ? data.error : 'Service bot port 3001 offline';
            return;
        }

        waServiceStatusBadge.style.background = '#dcfce7';
        waServiceStatusBadge.style.color = '#15803d';
        waServiceStatusBadge.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Aktif (Port 3001)';

        var bot = data.bot || {};
        var cache = bot.cache || {};
        var isRegistered = Boolean(bot.registered || (bot.user && bot.user.id));

        if (isRegistered) {
            waConnStatusBadge.style.background = '#dcfce7';
            waConnStatusBadge.style.color = '#15803d';
            waConnStatusBadge.innerHTML = '<i class="bi bi-link-45deg me-1"></i> Terkoneksi (Online)';
            btnDisconnectWa.style.display = 'inline-flex';
            waPairingCard.style.display = 'none';
            waSuccessBanner.style.display = 'block';

            var activePhone = cache.phone || (bot.user && bot.user.id ? bot.user.id.split(':')[0].split('@')[0] : '-');
            waActivePhoneText.textContent = '+' + activePhone;
            if (activePhone && activePhone !== '-' && !waInputPhone.value) {
                waInputPhone.value = activePhone;
            }

            if (bot.user && (bot.user.name || bot.user.verifiedName)) {
                waAccountWrap.style.display = 'block';
                waAccountNameText.textContent = bot.user.name || bot.user.verifiedName || '-';
            } else {
                waAccountWrap.style.display = 'none';
            }

            if (bot.user && bot.user.id) {
                waDeviceMeta.textContent = 'JID: ' + bot.user.id;
            }

            if (pollInterval) {
                clearInterval(pollInterval);
                pollInterval = null;
            }
        } else {
            waConnStatusBadge.style.background = '#fef3c7';
            waConnStatusBadge.style.color = '#92400e';
            waConnStatusBadge.innerHTML = '<i class="bi bi-clock-history me-1"></i> Belum Terhubung';
            btnDisconnectWa.style.display = 'none';
            waSuccessBanner.style.display = 'none';
            waAccountWrap.style.display = 'none';
            waDeviceMeta.textContent = '';

            if (cache.phone) {
                waActivePhoneText.textContent = '+' + cache.phone + ' (Menunggu Pairing)';
                if (!waInputPhone.value) waInputPhone.value = cache.phone;
            } else {
                waActivePhoneText.textContent = 'Belum Ada';
            }

            if (cache.lastPairingCode && !isRegistered) {
                waPairingCodeVal.textContent = cache.lastPairingCode;
                waInstructionPhone.textContent = '+' + (cache.phone || '...');
                waPairingCard.style.display = 'block';

                if (!pollInterval) {
                    pollInterval = setInterval(function() {
                        fetchStatus(true);
                    }, 2500);
                }
            }
        }
    }

    function fetchStatus(quiet) {
        fetch('../api/admin_wa_bot.php?action=status')
            .then(function(res) { return res.json(); })
            .then(function(data) {
                renderStatus(data);
            })
            .catch(function(err) {
                if (!quiet) console.error('Fetch WA status error:', err);
                renderStatus({ botRunning: false, error: 'Gagal menghubungi server API.' });
            });
    }

    // Refresh status button
    btnRefreshWa.addEventListener('click', function() {
        btnRefreshWa.disabled = true;
        var icon = btnRefreshWa.querySelector('i');
        if (icon) icon.classList.add('spin-anim');
        fetchStatus(false);
        setTimeout(function() {
            btnRefreshWa.disabled = false;
            if (icon) icon.classList.remove('spin-anim');
        }, 800);
    });

    // Pair button
    btnPairWa.addEventListener('click', function() {
        var phone = waInputPhone.value.trim();
        if (!phone) {
            alert('Silakan masukkan nomor telepon WhatsApp terlebih dahulu.');
            waInputPhone.focus();
            return;
        }

        btnPairWa.disabled = true;
        var origHtml = btnPairWa.innerHTML;
        btnPairWa.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:14px;height:14px;border-width:2px;"></span> Meminta Kode...';
        waSuccessBanner.style.display = 'none';

        var formData = new FormData();
        formData.append('action', 'pair');
        formData.append('phone', phone);
        formData.append('force', '1');
        formData.append('csrf_token', csrfToken);

        fetch('../api/admin_wa_bot.php', {
            method: 'POST',
            body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(res) {
            btnPairWa.disabled = false;
            btnPairWa.innerHTML = origHtml;

            if (res.success && res.code) {
                waPairingCodeVal.textContent = res.code;
                waInstructionPhone.textContent = '+' + (res.phone || phone);
                waPairingCard.style.display = 'block';
                waPairingCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

                // Poll status every 2.5s for real-time pairing confirmation
                if (pollInterval) clearInterval(pollInterval);
                pollInterval = setInterval(function() {
                    fetchStatus(true);
                }, 2500);
            } else {
                alert('Gagal mendapatkan kode pairing: ' + (res.error || 'Terjadi kesalahan'));
            }
        })
        .catch(function(err) {
            btnPairWa.disabled = false;
            btnPairWa.innerHTML = origHtml;
            alert('Koneksi ke API gagal: ' + err.message);
        });
    });

    // Copy pairing code
    btnCopyWaCode.addEventListener('click', function() {
        var code = waPairingCodeVal.textContent.trim().replace(/\s+/g, '');
        if (!code || code === '---- - ----') return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(showCopyDone);
        } else {
            var ta = document.createElement('textarea');
            ta.value = code;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            showCopyDone();
        }
    });

    function showCopyDone() {
        copyFeedback.style.display = 'inline';
        setTimeout(function() { copyFeedback.style.display = 'none'; }, 2000);
    }

    // Disconnect button
    btnDisconnectWa.addEventListener('click', function() {
        if (!confirm('Apakah Anda yakin ingin memutuskan bot WhatsApp ini? Anda dapat menghubungkan nomor baru kapan saja.')) {
            return;
        }

        btnDisconnectWa.disabled = true;
        btnDisconnectWa.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:12px;height:12px;"></span> Memutuskan...';

        var formData = new FormData();
        formData.append('action', 'disconnect');
        formData.append('csrf_token', csrfToken);

        fetch('../api/admin_wa_bot.php', {
            method: 'POST',
            body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(res) {
            btnDisconnectWa.disabled = false;
            btnDisconnectWa.innerHTML = '<i class="bi bi-power me-1"></i> Putuskan / Ganti Nomor';
            if (res.success) {
                fetchStatus(false);
            } else {
                alert('Gagal memutuskan bot: ' + (res.error || 'Error'));
            }
        })
        .catch(function(err) {
            btnDisconnectWa.disabled = false;
            btnDisconnectWa.innerHTML = '<i class="bi bi-power me-1"></i> Putuskan / Ganti Nomor';
            alert('Gagal menghubungi API: ' + err.message);
        });
    });

    // Test OTP send
    btnTestOtp.addEventListener('click', function() {
        var targetPhone = waTestPhone.value.trim() || waInputPhone.value.trim();
        if (!targetPhone) {
            alert('Masukkan nomor WhatsApp tujuan tes terlebih dahulu.');
            waTestPhone.focus();
            return;
        }

        btnTestOtp.disabled = true;
        btnTestOtp.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:12px;height:12px;"></span> Mengirim...';
        waTestFeedback.style.display = 'none';

        var formData = new FormData();
        formData.append('action', 'test_otp');
        formData.append('phone', targetPhone);
        formData.append('csrf_token', csrfToken);

        fetch('../api/admin_wa_bot.php', {
            method: 'POST',
            body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(res) {
            btnTestOtp.disabled = false;
            btnTestOtp.innerHTML = '<i class="bi bi-send me-1"></i> Tes Kirim';
            waTestFeedback.style.display = 'block';
            if (res.success) {
                waTestFeedback.style.color = '#15803d';
                waTestFeedback.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> ' + res.message;
            } else {
                waTestFeedback.style.color = '#b91c1c';
                waTestFeedback.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + res.error;
            }
        })
        .catch(function(err) {
            btnTestOtp.disabled = false;
            btnTestOtp.innerHTML = '<i class="bi bi-send me-1"></i> Tes Kirim';
            waTestFeedback.style.display = 'block';
            waTestFeedback.style.color = '#b91c1c';
            waTestFeedback.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + err.message;
        });
    });

    // Initial status fetch on tab load
    fetchStatus(false);
});
</script>

<?php require '../includes/footer.php'; ?>
