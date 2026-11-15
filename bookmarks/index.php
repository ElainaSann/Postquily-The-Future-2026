<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'bookmarks'; $page_title = 'Bookmarks';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

if (!isset($_SESSION['user_id'])) { header('Location: ../index.php'); exit; }
$uid = (int)$_SESSION['user_id'];
$viewerPerks = function_exists('getUserTierPerks') ? getUserTierPerks($db, $uid) : [];
$folderLimit = (int)($viewerPerks['bookmark_folder_limit'] ?? 0);
$folders = function_exists('getUserBookmarkFolders') ? getUserBookmarkFolders($db, $uid) : [];
$activeFolderId = isset($_GET['folder']) ? (int)$_GET['folder'] : 0;

require '../includes/header.php';
?>

<div class="p-3 border-bottom">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <p class="text-muted small mb-0">Posts you bookmark are private and only visible to you.</p>
        <span class="badge bg-dark-subtle text-dark rounded-pill">
            Folder: <?= $folderLimit < 0 ? 'Unlimited' : ($folderLimit === 0 ? 'Basic+' : ($folderLimit . ' max')) ?>
        </span>
    </div>

    <?php if ($folderLimit !== 0): ?>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <a href="index.php" class="btn btn-sm rounded-pill <?= $activeFolderId <= 0 ? 'btn-dark' : 'btn-outline-secondary' ?>">Semua</a>
        <?php foreach ($folders as $f): ?>
        <div class="btn-group btn-group-sm" role="group">
            <a href="index.php?folder=<?= (int)$f['id'] ?>" class="btn rounded-start-pill <?= $activeFolderId === (int)$f['id'] ? 'btn-dark' : 'btn-outline-secondary' ?>">
                <i class="bi bi-folder2 me-1"></i><?= htmlspecialchars($f['name']) ?>
            </a>
            <button type="button" class="btn rounded-end-pill <?= $activeFolderId === (int)$f['id'] ? 'btn-dark' : 'btn-outline-secondary' ?>" title="Hapus folder" onclick="deleteBmFolder(<?= (int)$f['id'] ?>)">&times;</button>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="input-group input-group-sm" style="max-width:340px;">
        <input type="text" id="newBookmarkFolderName" class="form-control" maxlength="32" placeholder="Nama folder baru...">
        <button type="button" class="btn btn-primary" onclick="createBmFolder()">+ Folder</button>
    </div>
    <?php endif; ?>
</div>

<?php
if ($activeFolderId > 0) {
    $stmt = $db->prepare("
        SELECT posts.*, bookmarks.folder_id AS bm_folder_id, users.username, users.role, users.avatar_url, users.mood_text, COALESCE(users.ql_level, 1) as ql_level
        FROM bookmarks
        JOIN posts ON bookmarks.post_id = posts.id
        JOIN users ON posts.user_id = users.id
        WHERE bookmarks.user_id = :u AND bookmarks.folder_id = :fid AND COALESCE(posts.status, 'published') = 'published'
        ORDER BY bookmarks.created_at DESC
    ");
    $stmt->bindValue(':fid', $activeFolderId, SQLITE3_INTEGER);
} else {
    $stmt = $db->prepare("
        SELECT posts.*, bookmarks.folder_id AS bm_folder_id, users.username, users.role, users.avatar_url, users.mood_text, COALESCE(users.ql_level, 1) as ql_level
        FROM bookmarks
        JOIN posts ON bookmarks.post_id = posts.id
        JOIN users ON posts.user_id = users.id
        WHERE bookmarks.user_id = :u AND COALESCE(posts.status, 'published') = 'published'
        ORDER BY bookmarks.created_at DESC
    ");
}
$stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
$res = $stmt->execute();
$any = false;
while ($p = $res->fetchArray(SQLITE3_ASSOC)) {
    $any = true;
    echo renderPostHtml($p, $db);
    if (!empty($folders)): ?>
    <div class="px-3 py-1 bg-light border-bottom d-flex align-items-center justify-content-end gap-2">
        <span class="small text-muted">Folder:</span>
        <select class="form-select form-select-sm" style="width:auto;" onchange="assignBmFolder(<?= (int)$p['id'] ?>, this.value)">
            <option value="">Tanpa Folder</option>
            <?php foreach ($folders as $f): ?>
            <option value="<?= (int)$f['id'] ?>" <?= ((int)($p['bm_folder_id'] ?? 0) === (int)$f['id']) ? 'selected' : '' ?>><?= htmlspecialchars($f['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif;
}
if (!$any): ?>
<div class="p-5 text-center text-muted">
    <i class="bi bi-bookmark display-3 mb-3 d-block opacity-25"></i>
    <p>No bookmarked posts yet.</p>
    <a href="../index.php" class="btn btn-primary rounded-pill px-4">Explore Feed</a>
</div>
<?php endif; ?>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
function bmFolderApi(payload) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    return fetch('../api/bookmark_folders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
        body: JSON.stringify(payload)
    }).then(r => r.json());
}
function createBmFolder() {
    const inp = document.getElementById('newBookmarkFolderName');
    const name = inp ? inp.value.trim() : '';
    if (!name) return;
    bmFolderApi({ action: 'create', name }).then(d => {
        if (d.success) window.location.reload();
        else alert(d.error || 'Gagal membuat folder.');
    });
}
function deleteBmFolder(folderId) {
    if (!confirm('Hapus folder ini? Bookmark di dalamnya tetap tersimpan.')) return;
    bmFolderApi({ action: 'delete', folder_id: folderId }).then(d => {
        if (d.success) window.location.href = 'index.php';
        else alert(d.error || 'Gagal menghapus folder.');
    });
}
function assignBmFolder(postId, folderId) {
    bmFolderApi({ action: 'assign', post_id: postId, folder_id: folderId || null }).then(d => {
        if (!d.success) alert(d.error || 'Gagal memindahkan folder.');
    });
}
</script>

<?php require '../includes/footer.php'; ?>
