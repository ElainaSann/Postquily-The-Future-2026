<?php

declare(strict_types=1);

$root_path = '../';
$api_path = '../api/';
$home_url = '../index.php';
$current_page = 'factions';
$page_title = 'Factions';
$wide_layout = true;
$hide_right_sidebar = true;

require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';
require '../includes/auth_handler.php';

ensureFactionSchema($db);

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$weekInfo = getFactionWeekWindowInfo();
$periodKey = $weekInfo['period_key'];
$leaderboard = getFactionLeaderboard($db, $periodKey, 50);
$myPrimary = $uid > 0 ? getUserPrimaryFaction($db, $uid) : null;
$myJoined = $uid > 0 ? getUserJoinedFactions($db, $uid) : [];
$myJoinedIds = array_column($myJoined, 'id');
$dailyFcp = $uid > 0 ? getUserDailyFcpProgress($db, $uid) : null;
$userPerks = $uid > 0 ? getUserTierPerks($db, $uid) : getUserTierPerks($db, 0);
$createElig = $uid > 0 ? getUserFactionCreateEligibility($db, $uid) : null;
$emblemCatalog = getFactionEmblemCatalog();

$ownCount = 0;
if ($uid > 0) {
    $oStmt = $db->prepare('SELECT COUNT(*) FROM factions WHERE owner_id = :uid AND is_active = 1');
    $oStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
    $ownCount = (int)$oStmt->execute()->fetchArray(SQLITE3_NUM)[0];
}

$remHours = (int)floor($weekInfo['seconds_remaining'] / 3600);
$remDays = (int)floor($remHours / 24);
$remHoursOnly = $remHours % 24;
$primaryColor = $myPrimary ? sanitizeSolidHexColor((string)$myPrimary['accent_color']) : '#09090b';

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$page_title = 'Factions';
$meta_description = 'Temukan dan bergabunglah dengan faksi di Postquily. Kumpulkan FCP mingguan, raih peringkat teratas, dan menangkan hadiah.';
$canonical_url = $siteUrl . '/factions/';

require '../includes/header.php';
?>
<style>
.pq-fhub{background:#ffffff;color:#09090b;min-height:calc(100vh - 64px);}
.pq-fhub-head{padding:18px 16px 14px;border-bottom:1px solid #e4e4e7;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}
.pq-fhub-title{font-size:1.15rem;font-weight:800;letter-spacing:-0.02em;margin:0;color:#09090b;}
.pq-fhub-sub{font-size:.82rem;color:#71717a;margin-top:2px;font-variant-numeric:tabular-nums;}
.pq-fhub-grid{display:grid;grid-template-columns:1fr;min-width:0;}
.pq-fhub-rail{border-bottom:1px solid #e4e4e7;padding:14px 16px;background:#fafafa;}
.pq-fhub-main{min-width:0;}
.pq-fhub-toolbar{padding:12px 16px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}
.pq-search-line{border:1px solid #e4e4e7;border-radius:8px;padding:7px 11px;font-size:.84rem;background:#ffffff;color:#09090b;width:100%;max-width:260px;outline:none;transition:border-color .15s ease;}
.pq-search-line:focus{border-color:#09090b;}
.pq-flist-row{display:flex;align-items:center;gap:12px;padding:14px 16px;border-bottom:1px solid #f4f4f5;transition:background-color .12s ease;}
.pq-flist-row:hover{background:#fafafa;}
.pq-rank-num{width:26px;font-size:.82rem;font-weight:700;color:#a1a1aa;font-variant-numeric:tabular-nums;flex-shrink:0;text-align:center;}
.pq-rank-num.top{color:#09090b;}
.pq-emblem-box{width:38px;height:38px;border-radius:10px;border:1px solid #e4e4e7;background:#ffffff;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.pq-flist-body{flex:1;min-width:0;}
.pq-flist-name{font-weight:700;font-size:.93rem;color:#09090b;text-decoration:none;letter-spacing:-0.01em;}
.pq-flist-name:hover{text-decoration:underline;}
.pq-code-tag{font-size:.7rem;font-weight:700;color:#52525b;letter-spacing:.04em;text-transform:uppercase;}
.pq-status-dot{display:inline-flex;align-items:center;gap:4px;font-size:.72rem;font-weight:600;color:#52525b;}
.pq-status-dot::before{content:'';width:6px;height:6px;border-radius:999px;background:currentColor;}
.pq-flist-desc{font-size:.8rem;color:#71717a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;}
.pq-flist-meta{display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:.76rem;color:#71717a;margin-top:4px;font-variant-numeric:tabular-nums;}
.pq-flist-meta strong{color:#09090b;font-weight:600;}
.pq-flist-actions{display:flex;align-items:center;gap:6px;flex-shrink:0;}
.pq-btn-minimal{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:6px 12px;border-radius:8px;font-size:.78rem;font-weight:600;border:1px solid #e4e4e7;background:#ffffff;color:#09090b;text-decoration:none;cursor:pointer;white-space:nowrap;transition:background-color .12s ease,border-color .12s ease;}
.pq-btn-minimal:hover{background:#f4f4f5;border-color:#d4d4d8;color:#09090b;}
.pq-btn-solid{background:#09090b;color:#ffffff;border-color:#09090b;}
.pq-btn-solid:hover{background:#27272a;border-color:#27272a;color:#ffffff;}
.pq-fcp-bar{height:4px;background:#e4e4e7;border-radius:999px;overflow:hidden;margin:8px 0;}
.pq-fcp-fill{height:100%;border-radius:999px;}
.pq-rail-block + .pq-rail-block{margin-top:14px;padding-top:14px;border-top:1px solid #e4e4e7;}
.pq-kv{display:flex;justify-content:space-between;align-items:center;font-size:.78rem;padding:3px 0;color:#52525b;font-variant-numeric:tabular-nums;}
.pq-kv strong{color:#09090b;font-weight:600;}
.pq-swatch-btn{width:26px;height:26px;border-radius:7px;border:2px solid transparent;cursor:pointer;padding:0;}
.pq-swatch-btn.active{border-color:#09090b;transform:scale(1.06);}
.pq-emblem-opt{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:8px;border:1px solid #e4e4e7;background:#ffffff;cursor:pointer;}
.pq-emblem-opt.active{border:2px solid #09090b;background:#f4f4f5;}
@media(min-width:900px){
    .pq-fhub-head{padding:22px 24px 16px;}
    .pq-fhub-grid{grid-template-columns:minmax(0,1fr) 290px;}
    .pq-fhub-main{order:1;border-right:1px solid #e4e4e7;}
    .pq-fhub-rail{order:2;border-bottom:none;padding:20px;background:#ffffff;}
    .pq-fhub-toolbar{padding:12px 24px;}
    .pq-flist-row{padding:14px 24px;}
}
@media(max-width:520px){
    .pq-flist-row{flex-wrap:wrap;gap:10px;padding:12px 14px;}
    .pq-flist-actions{width:100%;padding-left:38px;}
    .pq-flist-actions .pq-btn-minimal{flex:1;}
    .pq-search-line{max-width:none;}
}
</style>

<div class="pq-fhub pq-factions-root">
    <div class="pq-fhub-head">
        <div>
            <h5 class="pq-fhub-title">Factions Hub</h5>
            <div class="pq-fhub-sub">Periode <?= htmlspecialchars($periodKey) ?> · Sisa <?= $remDays ?>h <?= $remHoursOnly ?>j WIB</div>
        </div>
        <?php if ($uid > 0): ?>
        <button type="button" class="pq-btn-minimal pq-btn-solid" data-bs-toggle="modal" data-bs-target="#createFactionModal">
            <i class="bi bi-plus-lg"></i> Buat Faksi (<?= $ownCount ?>/<?= (int)$userPerks['faction_create_limit'] ?>)
        </button>
        <?php else: ?>
        <button type="button" class="pq-btn-minimal pq-btn-solid" data-bs-toggle="modal" data-bs-target="#authModal">
            Login untuk Gabung
        </button>
        <?php endif; ?>
    </div>

    <div class="pq-fhub-grid">
        <aside class="pq-fhub-rail">
            <?php if ($uid > 0 && $dailyFcp):
                $pct = min(100, (int)round(($dailyFcp['total'] / max(1, $dailyFcp['total_cap'])) * 100));
            ?>
            <div class="pq-rail-block">
                <div class="d-flex justify-content-between align-items-baseline">
                    <span class="small fw-bold">FCP Hari Ini</span>
                    <span class="small fw-bold" style="font-variant-numeric:tabular-nums;"><?= (int)$dailyFcp['total'] ?> / <?= (int)$dailyFcp['total_cap'] ?></span>
                </div>
                <div class="pq-fcp-bar">
                    <div class="pq-fcp-fill" style="width:<?= $pct ?>%;background:<?= htmlspecialchars($primaryColor) ?>;"></div>
                </div>
                <div class="pq-kv"><span>Check-in</span><strong><?= (int)$dailyFcp['buckets']['checkin']['earned'] ?> / 20</strong></div>
                <div class="pq-kv"><span>Quest</span><strong><?= (int)$dailyFcp['buckets']['quest']['earned'] ?> / 30</strong></div>
                <div class="pq-kv"><span>Sosial</span><strong><?= (int)$dailyFcp['buckets']['social']['earned'] ?> / 50</strong></div>
                <div class="mt-2 pt-2 border-top small" style="border-color:#e4e4e7!important;">
                    <?php if ($myPrimary): ?>
                    Faksi Utama:
                    <a href="<?= urlencode((string)$myPrimary['slug']) ?>" class="fw-bold text-decoration-none" style="color:<?= htmlspecialchars($primaryColor) ?>;">
                        <?= htmlspecialchars((string)$myPrimary['name']) ?> [<?= htmlspecialchars((string)$myPrimary['short_code']) ?>]
                    </a>
                    <?php else: ?>
                    <span class="text-muted">Belum memilih Faksi Utama</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="pq-rail-block">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small fw-bold">Paket <?= htmlspecialchars(strtoupper((string)$userPerks['tier'])) ?></span>
                    <a href="<?= $root_path ?>member/" class="small text-decoration-none text-muted">Detail &rarr;</a>
                </div>
                <div class="pq-kv"><span>Buat Faksi</span><strong><?= (int)$userPerks['faction_create_limit'] ?> Faksi</strong></div>
                <div class="pq-kv"><span>Kapasitas</span><strong><?= number_format((int)$userPerks['faction_max_members']) ?> / Faksi</strong></div>
                <div class="pq-kv"><span>Gabung Maks</span><strong><?= (int)$userPerks['faction_join_limit'] ?> Faksi</strong></div>
                <div class="pq-kv"><span>Bonus QLE</span><strong>+<?= (int)$userPerks['faction_qle_win_bonus_pct'] ?>%</strong></div>
            </div>
        </aside>

        <section class="pq-fhub-main">
            <div class="pq-fhub-toolbar">
                <div class="small fw-bold text-uppercase" style="letter-spacing:.05em;color:#52525b;">Klasemen Mingguan</div>
                <input type="search" id="factionSearchInput" class="pq-search-line" placeholder="Cari faksi atau kode...">
            </div>

            <div id="factionListWrap">
                <?php foreach ($leaderboard as $idx => $f):
                    $rank = $idx + 1;
                    $color = sanitizeSolidHexColor((string)$f['accent_color'], '#09090b');
                    $isJoined = in_array((int)$f['id'], $myJoinedIds, true);
                    $isPrim = $myPrimary && (int)$myPrimary['id'] === (int)$f['id'];
                ?>
                <div class="pq-flist-row js-faction-item" data-search="<?= htmlspecialchars(strtolower((string)$f['name'] . ' ' . (string)$f['short_code'] . ' ' . (string)$f['description'])) ?>">
                    <div class="pq-rank-num <?= $rank <= 3 ? 'top' : '' ?>"><?= str_pad((string)$rank, 2, '0', STR_PAD_LEFT) ?></div>
                    <div class="pq-emblem-box"><?= getFactionEmblemSvg((string)$f['emblem_key'], $color, 20) ?></div>
                    <div class="pq-flist-body">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <a href="<?= urlencode((string)$f['slug']) ?>" class="pq-flist-name"><?= htmlspecialchars((string)$f['name']) ?></a>
                            <span class="pq-code-tag"><?= htmlspecialchars((string)$f['short_code']) ?></span>
                            <?php if ($isPrim): ?>
                            <span class="pq-status-dot" style="color:#059669;">Utama</span>
                            <?php elseif ((int)$f['is_official'] === 1): ?>
                            <span class="pq-status-dot" style="color:<?= htmlspecialchars($color) ?>;">Official</span>
                            <?php endif; ?>
                        </div>
                        <div class="pq-flist-desc"><?= htmlspecialchars((string)$f['description']) ?></div>
                        <div class="pq-flist-meta">
                            <span><strong><?= number_format((int)$f['weighted_score']) ?></strong> skor</span>
                            <span><?= number_format((int)$f['total_fcp']) ?> FCP</span>
                            <span><?= number_format((int)$f['member_count']) ?>/<?= number_format((int)$f['max_members']) ?> anggota</span>
                            <span>Div. <?= htmlspecialchars((string)$f['division']) ?></span>
                        </div>
                    </div>
                    <div class="pq-flist-actions">
                        <a href="<?= urlencode((string)$f['slug']) ?>" class="pq-btn-minimal <?= $isJoined ? 'pq-btn-solid' : '' ?>">
                            <?= $isJoined ? 'Buka' : 'Lihat' ?>
                        </a>
                        <?php if ($uid > 0 && !$isJoined): ?>
                        <button type="button" class="pq-btn-minimal js-join-faction" data-faction-id="<?= (int)$f['id'] ?>">Gabung</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>

<?php if ($uid > 0): ?>
<div class="modal fade" id="createFactionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-3 border">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold">Buat Faksi Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="createFactionForm">
                <div class="modal-body">
                    <?php if ($createElig && !$createElig['eligible']): ?>
                    <div class="p-3 mb-3 border rounded-3 small" style="border-color:#e4e4e7!important;background:#fafafa;">
                        <div class="fw-bold mb-1">Syarat Buat Faksi (Akun Free)</div>
                        <div class="d-flex flex-column gap-1 text-muted">
                            <div>
                                <i class="bi <?= $createElig['age_ok'] ? 'bi-check-circle-fill text-success' : 'bi-clock text-danger' ?> me-1"></i>
                                Usia akun &ge; 1 bulan sejak join (<?= htmlspecialchars((string)$createElig['joined_label']) ?> &rarr; terbuka <strong><?= htmlspecialchars((string)$createElig['unlock_label']) ?></strong>)
                            </div>
                            <div>
                                <i class="bi <?= $createElig['ql_ok'] ? 'bi-check-circle-fill text-success' : 'bi-shield-exclamation text-danger' ?> me-1"></i>
                                Minimal <strong>QL Level 5</strong> (saat ini Lv. <?= (int)$createElig['ql_level'] ?>)
                            </div>
                        </div>
                        <div class="mt-2 pt-2 border-top" style="border-color:#e4e4e7!important;">
                            Ingin langsung membuat faksi tanpa syarat? <a href="<?= $root_path ?>member/" class="fw-bold text-dark">Upgrade Basic / Medium / Super &rarr;</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nama Faksi (3–36 karakter)</label>
                        <input type="text" name="name" class="form-control" required minlength="3" maxlength="36" placeholder="Contoh: Nusantara Guild">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-5">
                            <label class="form-label small fw-bold">Kode (2–4 huruf)</label>
                            <input type="text" name="short_code" class="form-control text-uppercase" required minlength="2" maxlength="4" placeholder="NSG">
                        </div>
                        <div class="col-7">
                            <label class="form-label small fw-bold">Warna Solid</label>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <?php foreach (['#2563eb','#059669','#d97706','#dc2626','#7c3aed','#09090b'] as $ci => $sw): ?>
                                <button type="button" class="pq-swatch-btn js-color-swatch <?= $ci === 0 ? 'active' : '' ?>" data-color="<?= $sw ?>" style="background:<?= $sw ?>;"></button>
                                <?php endforeach; ?>
                                <input type="hidden" name="accent_color" id="cfAccentColor" value="#2563eb">
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Emblem</label>
                        <div class="d-flex gap-2 flex-wrap">
                            <?php $firstEmb = true; foreach ($emblemCatalog as $ek => $elabel): ?>
                            <button type="button" class="pq-emblem-opt js-emblem-opt <?= $firstEmb ? 'active' : '' ?>" data-emblem="<?= htmlspecialchars($ek) ?>" title="<?= htmlspecialchars($elabel) ?>">
                                <?= getFactionEmblemSvg($ek, '#09090b', 18) ?>
                            </button>
                            <?php $firstEmb = false; endforeach; ?>
                        </div>
                        <input type="hidden" name="emblem_key" id="cfEmblemKey" value="shield">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Deskripsi Singkat</label>
                        <textarea name="description" class="form-control" rows="2" maxlength="300" placeholder="Visi atau fokus komunitas faksi..."></textarea>
                    </div>
                    <div class="small text-muted">
                        Kapasitas: <strong><?= number_format((int)$userPerks['faction_max_members']) ?> anggota</strong> (<?= htmlspecialchars(strtoupper((string)$userPerks['tier'])) ?>).
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="pq-btn-minimal" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="pq-btn-minimal pq-btn-solid px-3" <?= ($createElig && !$createElig['eligible']) ? 'disabled title="Penuhi syarat akun Free atau upgrade tier"' : '' ?>>Buat Faksi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('factionSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            var q = searchInput.value.trim().toLowerCase();
            document.querySelectorAll('.js-faction-item').forEach(function(el) {
                var hay = el.getAttribute('data-search') || '';
                el.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    document.querySelectorAll('.js-color-swatch').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.js-color-swatch').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var inp = document.getElementById('cfAccentColor');
            if (inp) inp.value = btn.getAttribute('data-color') || '#2563eb';
        });
    });

    document.querySelectorAll('.js-emblem-opt').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.js-emblem-opt').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var inp = document.getElementById('cfEmblemKey');
            if (inp) inp.value = btn.getAttribute('data-emblem') || 'shield';
        });
    });

    document.querySelectorAll('.js-join-faction').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var fid = parseInt(btn.getAttribute('data-faction-id') || '0', 10);
            btn.disabled = true;
            fetch('<?= $api_path ?>factions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.getCsrfToken() },
                body: JSON.stringify({ action: 'join_faction', faction_id: fid, csrf_token: window.getCsrfToken() })
            }).then(function(r) { return r.json(); }).then(function(res) {
                if (res && res.success) {
                    location.reload();
                } else {
                    btn.disabled = false;
                    alert((res && res.error) || 'Gagal bergabung.');
                }
            }).catch(function() { btn.disabled = false; });
        });
    });

    var cf = document.getElementById('createFactionForm');
    if (cf) {
        cf.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(cf);
            var payload = {
                action: 'create_faction',
                name: fd.get('name'),
                short_code: fd.get('short_code'),
                accent_color: fd.get('accent_color'),
                emblem_key: fd.get('emblem_key'),
                description: fd.get('description'),
                csrf_token: window.getCsrfToken()
            };
            fetch('<?= $api_path ?>factions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.getCsrfToken() },
                body: JSON.stringify(payload)
            }).then(function(r) { return r.json(); }).then(function(res) {
                if (res && res.success && res.slug) {
                    window.location.href = encodeURIComponent(res.slug);
                } else {
                    alert((res && res.error) || 'Gagal membuat faksi.');
                }
            });
        });
    }
});
</script>

<?php require '../includes/footer.php'; ?>
