<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'checkin'; $page_title = 'Check-in & QL';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';
require '../includes/auth_handler.php';

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$overview = getCheckinOverview($db, $uid);
$ql = $overview['status'];
$tzInfo = $overview['tz_info'];
$tzCode = (string)($tzInfo['current_code'] ?? 'WIB');
$userTier = $ql['bonus']['tier'] ?? 'free';
$beginnerQuests = $uid > 0 ? getBeginnerQuests($db, $stiker_db ?? null, $uid, '../') : [];

require '../includes/header.php';
?>

<style>
.ql-light-shell{background:#ffffff;color:#0f172a;min-height:calc(100vh - 55px);padding:16px}
.ql-tab-switch{display:inline-flex;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:999px;padding:4px;gap:4px}
.ql-tab-btn{padding:7px 16px;border-radius:999px;font-size:.82rem;font-weight:700;text-decoration:none;color:#64748b;display:inline-flex;align-items:center;gap:6px;transition:all .15s}
.ql-tab-btn.active{background:#ffffff;color:#0f172a;box-shadow:0 1px 4px rgba(15,23,42,.08)}
.ql-tab-btn:hover:not(.active){color:#0f172a}
.ql-hero-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:20px;padding:20px;margin-bottom:14px;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.ql-hero-num{font-size:2.35rem;font-weight:800;line-height:1;letter-spacing:-1px;color:#0f172a}
.ql-emblem-hero{display:flex;align-items:center;justify-content:center;flex-shrink:0;background:transparent;border:none;padding:0}
.ql-checkin-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:20px;padding:18px;margin-bottom:18px;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.ql-legend-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;font-size:.73rem;color:#475569;font-weight:600}
.ql-legend-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0}
.ql-streak-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:7px;margin:14px 0 16px}
.ql-day-tile{background:#ffffff;border:1px solid #e2e8f0;border-radius:13px;overflow:hidden;display:flex;flex-direction:column;text-align:center;transition:transform .15s,border-color .15s,box-shadow .15s}
.ql-day-tile.is-claimed{background:#fffbeb;border-color:#fcd34d}
.ql-day-tile.is-missed{opacity:.68;background:#f8fafc}
.ql-day-tile.is-today{border-color:#f59e0b;box-shadow:0 0 0 2px rgba(245,158,11,.24);transform:translateY(-2px)}
.ql-day-top{padding:8px 3px 7px;display:flex;flex-direction:column;align-items:center;gap:4px;font-size:.76rem;font-weight:800;color:#b45309;background:#ffffff}
.ql-day-tile.is-claimed .ql-day-top{background:#fef3c7}
.ql-day-bas{padding:5px 3px;background:#eff6ff;border-top:1px solid #dbeafe;font-size:.69rem;font-weight:700;color:#1d4ed8;display:flex;flex-direction:column;align-items:center;gap:2px}
.ql-day-bas.is-user-tier{background:#dbeafe;box-shadow:inset 0 0 0 1px #60a5fa}
.ql-day-med{padding:5px 3px;background:#f5f3ff;border-top:1px solid #ede9fe;font-size:.69rem;font-weight:700;color:#6d28d9;display:flex;flex-direction:column;align-items:center;gap:2px}
.ql-day-med.is-user-tier{background:#ede9fe;box-shadow:inset 0 0 0 1px #a78bfa}
.ql-day-sup{padding:5px 3px;background:#fefce8;border-top:1px solid #fef08a;font-size:.69rem;font-weight:700;color:#a16207;display:flex;flex-direction:column;align-items:center;gap:2px}
.ql-day-sup.is-user-tier{background:#fef08a;box-shadow:inset 0 0 0 1px #eab308}
.ql-day-label{text-align:center;font-size:.68rem;color:#64748b;margin-top:4px;font-weight:600}
.ql-day-label.is-today{color:#d97706;font-weight:800}
.ql-checkin-btn{position:relative;overflow:hidden;width:100%;border:none;border-radius:999px;padding:12px 18px;font-weight:800;font-size:.92rem;background:#0d6efd;color:#ffffff;cursor:pointer;transition:background-color .15s ease;transform:none;box-shadow:none;outline:none}
.ql-checkin-btn:hover:not(:disabled){background:#0b5ed7;color:#ffffff;transform:none;box-shadow:none}
.ql-checkin-btn:active:not(:disabled){background:#0a58ca;color:#ffffff;transform:none;box-shadow:none}
.ql-checkin-btn:disabled{background:#f1f5f9;color:#94a3b8;border:1px solid #e2e8f0;cursor:not-allowed;transform:none;box-shadow:none}
.ql-quest-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:18px;padding:14px;margin-bottom:10px;display:flex;align-items:center;gap:12px;box-shadow:0 1px 6px rgba(15,23,42,.03)}
.ql-quest-icon-wrap{display:flex;align-items:center;gap:8px;flex-shrink:0}
.ql-quest-icon{font-size:1.55rem;color:#0d6efd;line-height:1;display:inline-flex;align-items:center;justify-content:center}
.ql-quest-point-badge{display:inline-flex;align-items:center;justify-content:center;background:#0d6efd;color:#ffffff;font-size:.76rem;font-weight:800;padding:3px 9px;border-radius:999px;line-height:1.2;white-space:nowrap}
.ql-quest-cta{border-radius:999px;font-size:.76rem;font-weight:700;padding:7px 14px;white-space:nowrap;text-decoration:none;cursor:pointer;transition:all .15s}
.ql-quest-cta-go{border:1px solid #0d6efd;color:#ffffff;background:#0d6efd}
.ql-quest-cta-go:hover{background:#0b5ed7;border-color:#0b5ed7;color:#ffffff}
.ql-quest-cta-claim{border:none;background:#0d6efd;color:#ffffff}
.ql-quest-cta-claim:hover{background:#0b5ed7;color:#ffffff}
.ql-quest-cta-done{border:1px solid #e2e8f0;background:#f8fafc;color:#94a3b8;cursor:default}
@media(max-width:480px){.ql-streak-grid{gap:4px}.ql-day-top{font-size:.66rem;padding:6px 2px}.ql-day-bas,.ql-day-med,.ql-day-sup{font-size:.61rem;padding:4px 2px}.ql-quest-card{flex-wrap:wrap}}
</style>

<div class="ql-light-shell">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div class="ql-tab-switch" role="tablist">
            <a href="../checkin/" class="ql-tab-btn active"><i class="bi bi-calendar2-check-fill text-warning"></i>Check-in</a>
            <a href="../quest/" class="ql-tab-btn"><?= getQlOriginalIconSvg(16, 'coin') ?>Daily Quest</a>
        </div>
        <span class="small text-muted">1 QL = 1.000 QLE (+4,5%/lvl, &gt;100 +8%/lvl)</span>
    </div>

    <div class="ql-hero-card">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="ql-hero-num" id="qlTotalQleNum"><?= number_format((int)$ql['total_qle']) ?></span>
                    <?= getQlBadgeHtml((int)$ql['level']) ?>
                </div>
                <div class="small" style="color:#475569;">
                    QLE Saya · Bonus Tier <strong><?= htmlspecialchars($ql['bonus']['label']) ?></strong> (+<?= (int)$ql['bonus']['extra_pct'] ?>%)
                </div>
            </div>
            <div class="ql-emblem-hero"><?= getQlOriginalIconSvg(56, 'coin') ?></div>
        </div>
        <div class="mt-3">
            <div class="d-flex justify-content-between small mb-1" style="color:#475569;font-size:.76rem;">
                <span>Progres ke <strong>QL <?= (int)$ql['level'] + 1 ?></strong></span>
                <span id="qlNextProgressTxt"><?= number_format((int)$ql['current_qle']) ?> / <?= number_format((int)$ql['next_level_qle']) ?> QLE (<?= (float)$ql['progress_pct'] ?>%)</span>
            </div>
            <div class="progress" style="height:8px;border-radius:999px;background:#fef3c7;">
                <div class="progress-bar" id="qlNextProgressBar" style="width:<?= (float)$ql['progress_pct'] ?>%;background:#f59e0b;border-radius:999px;"></div>
            </div>
        </div>
    </div>

    <div class="ql-checkin-card">
        <?= renderQlTimezoneBoxHtml($tzInfo, $uid > 0) ?>

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-1" style="color:#0f172a;" id="qlStreakHeading">
                    Hari ini: <strong><?= htmlspecialchars($overview['today_weekday_name']) ?> (Hari ke-<?= (int)$overview['today_weekday'] ?>)</strong> · Streak <span style="color:#d97706;"><?= (int)$overview['streak_days'] ?></span> hari
                </h6>
                <div class="small" style="color:#64748b;font-size:.78rem;">
                    <?php if ($userTier === 'free'): ?>
                        Member mendapatkan bonus QLE tiap check-in (<a href="../member/" style="color:#1d9bf0;text-decoration:none;font-weight:700;">Lihat Paket</a>)
                    <?php elseif ($userTier === 'medium'): ?>
                        Bonus Member <strong>Medium</strong> aktif: <strong>+45% QLE</strong> (+10% Basic + 35% Medium) tiap check-in
                    <?php elseif ($userTier === 'super'): ?>
                        Bonus Member <strong>Super</strong> aktif: <strong>+105% QLE</strong> (+10% Basic + 35% Medium + 60% Super) tiap check-in
                    <?php else: ?>
                        Bonus Member <strong><?= htmlspecialchars($ql['bonus']['label']) ?></strong> aktif (+<?= (int)$ql['bonus']['extra_pct'] ?>% QLE tiap check-in)
                    <?php endif; ?>
                </div>
            </div>
            <span class="badge rounded-pill" style="background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;font-size:.72rem;">Reset 00:00 <?= htmlspecialchars($tzCode) ?></span>
        </div>

        <div class="ql-legend-row">
            <span class="ql-legend-pill"><?= getQlOriginalIconSvg(14, 'coin') ?> Dasar</span>
            <span class="ql-legend-pill" style="color:#1d4ed8;"><?= getQlDiamondSvg(13, 'blue') ?> Basic (+10%)</span>
            <span class="ql-legend-pill" style="color:#6d28d9;"><?= getQlDiamondSvg(13, 'purple') ?> Medium (+35%, total +45%)</span>
            <span class="ql-legend-pill" style="color:#a16207;"><?= getQlDiamondSvg(13, 'yellow') ?> Super (+60%, total +105%)</span>
        </div>

        <div class="ql-streak-grid">
            <?php foreach ($overview['days'] as $d):
                $cls = $d['state'] === 'claimed' ? 'is-claimed' : ($d['state'] === 'today' ? 'is-today' : ($d['state'] === 'missed' ? 'is-missed' : ''));
                $hasBasic = in_array($userTier, ['basic', 'medium', 'super'], true);
                $hasMedium = in_array($userTier, ['medium', 'super'], true);
                $hasSuper = ($userTier === 'super');
            ?>
            <div>
                <div class="ql-day-tile <?= $cls ?>">
                    <div class="ql-day-top" title="QLE Dasar">
                        <span>+<?= (int)$d['base_qle'] ?></span>
                        <?php if ($d['state'] === 'claimed'): ?>
                            <i class="bi bi-check-circle-fill" style="font-size:1rem;color:#16a34a;"></i>
                        <?php else: ?>
                            <?= getQlOriginalIconSvg(16, 'coin') ?>
                        <?php endif; ?>
                    </div>
                    <div class="ql-day-bas <?= $hasBasic ? 'is-user-tier' : '' ?>" title="Bonus QLE Member Basic (+10% — didapat Basic, Medium &amp; Super)">
                        <span>+<?= (int)$d['basic_bonus_qle'] ?></span>
                        <?= getQlDiamondSvg(13, 'blue') ?>
                    </div>
                    <div class="ql-day-med <?= $hasMedium ? 'is-user-tier' : '' ?>" title="Bonus QLE Member Medium (+35% — didapat Medium &amp; Super)">
                        <span>+<?= (int)$d['medium_bonus_qle'] ?></span>
                        <?= getQlDiamondSvg(13, 'purple') ?>
                    </div>
                    <div class="ql-day-sup <?= $hasSuper ? 'is-user-tier' : '' ?>" title="Bonus QLE Member Super (+60% — didapat Super)">
                        <span>+<?= (int)$d['super_bonus_qle'] ?></span>
                        <?= getQlDiamondSvg(13, 'yellow') ?>
                    </div>
                </div>
                <div class="ql-day-label <?= $d['state'] === 'today' ? 'is-today' : '' ?>">
                    <?= htmlspecialchars($d['weekday_name']) ?><?= $d['state'] === 'today' ? ' (Hari ini)' : ($d['state'] === 'missed' ? ' · Lewat' : '') ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if ($uid > 0):
            $todayDayRow = $overview['days'][$overview['cycle_day'] - 1];
            $todayBase = (int)$todayDayRow['base_qle'];
            $todayBonus = $userTier !== 'free' ? (int)$todayDayRow['member_bonus_qle'] : 0;
            $todayTotal = $todayBase + $todayBonus;
            $rewardLabel = $todayBonus > 0 ? ('+' . $todayTotal . ' QLE (' . $todayBase . '+' . $todayBonus . ')') : ('+' . $todayBase . ' QLE');
        ?>
            <button type="button" id="qlCheckinBtn" class="ql-checkin-btn ripple-host" <?= $overview['checked_in_today'] ? 'disabled' : '' ?> onclick="submitDailyCheckin()">
                <?= $overview['checked_in_today'] ? 'Sudah Check-in ' . htmlspecialchars($overview['today_weekday_name']) : 'Check-in ' . htmlspecialchars($overview['today_weekday_name']) . ' · Hari ke-' . (int)$overview['today_weekday'] . ' (' . $rewardLabel . ')' ?>
            </button>
        <?php else: ?>
            <button type="button" class="ql-checkin-btn ripple-host" onclick="showAuthModal()">Login untuk Check-in</button>
        <?php endif; ?>
    </div>

    <div class="d-flex align-items-center justify-content-between mb-2 mt-4">
        <h6 class="fw-bold mb-0" style="color:#0f172a;">Tugas Pemula</h6>
        <a href="../quest/" class="small fw-semibold text-decoration-none" style="color:#0d6efd;">Buka Daily Quest <i class="bi bi-arrow-right"></i></a>
    </div>

    <?php if ($uid === 0): ?>
        <div class="ql-quest-card">
            <div class="ql-quest-icon-wrap">
                <i class="bi bi-stars ql-quest-icon"></i>
                <span class="ql-quest-point-badge">+380</span>
            </div>
            <div class="flex-grow-1" style="min-width:0;">
                <div class="fw-bold" style="font-size:.9rem;color:#0f172a;">Login untuk membuka Tugas Pemula</div>
                <div class="small" style="color:#64748b;font-size:.78rem;">Selesaikan misi pemula sekali klaim untuk langsung naik QL awalmu.</div>
            </div>
            <button type="button" class="ql-quest-cta ql-quest-cta-claim" onclick="showAuthModal()">Login</button>
        </div>
    <?php else: foreach ($beginnerQuests as $q): ?>
        <div class="ql-quest-card" data-quest-key="<?= htmlspecialchars($q['key']) ?>">
            <div class="ql-quest-icon-wrap">
                <i class="bi <?= htmlspecialchars($q['icon']) ?> ql-quest-icon"></i>
                <span class="ql-quest-point-badge">+<?= (int)$q['reward_qle'] ?></span>
            </div>
            <div class="flex-grow-1" style="min-width:0;">
                <div class="fw-bold" style="font-size:.9rem;color:#0f172a;"><?= htmlspecialchars($q['title']) ?></div>
                <div class="small" style="color:#64748b;font-size:.77rem;line-height:1.35;">
                    <?= htmlspecialchars($q['desc']) ?>
                    <span class="ms-1 fw-semibold" style="color:#334155;">(<?= (int)$q['progress'] ?>/<?= (int)$q['target'] ?>)</span>
                </div>
            </div>
            <div>
                <?php if ($q['claimed']): ?>
                    <button type="button" class="ql-quest-cta ql-quest-cta-done" disabled>Selesai</button>
                <?php elseif ($q['can_claim']): ?>
                    <button type="button" class="ql-quest-cta ql-quest-cta-claim" onclick="claimQlQuest('<?= htmlspecialchars($q['key'], ENT_QUOTES, 'UTF-8') ?>', this)">Klaim Sekarang</button>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($q['go_url']) ?>" class="ql-quest-cta ql-quest-cta-go">Pergi untuk menyelesaikan</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
const QL_CSRF_TOKEN = <?= json_encode(generateCsrfToken()) ?>;

function notifyQl(msg, isErr) {
    if (window.notyf) {
        if (isErr) window.notyf.error(msg);
        else window.notyf.success(msg);
    } else {
        alert(msg);
    }
}

let checkinSubmitting = false;
function submitDailyCheckin() {
    const btn = document.getElementById('qlCheckinBtn');
    if (!btn || btn.disabled || checkinSubmitting) return;
    checkinSubmitting = true;
    setTimeout(() => { if (btn) btn.disabled = true; }, 120);
    const fd = new FormData();
    fd.append('action', 'checkin');
    fd.append('csrf_token', QL_CSRF_TOKEN);
    fetch('../api/ql.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                checkinSubmitting = false;
                if (btn) btn.disabled = false;
                notifyQl(data.error || 'Gagal check-in.', true);
                return;
            }
            const lvlMsg = data.leveled_up ? (' Naik ke QL ' + data.new_level + '!') : '';
            notifyQl('Check-in berhasil! +' + data.awarded_qle + ' QLE.' + lvlMsg, false);
            setTimeout(() => window.location.reload(), 650);
        })
        .catch(() => {
            checkinSubmitting = false;
            if (btn) btn.disabled = false;
            notifyQl('Koneksi gagal saat check-in.', true);
        });
}

function claimQlQuest(questKey, btn) {
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    const fd = new FormData();
    fd.append('action', 'claim_quest');
    fd.append('quest_key', questKey);
    fd.append('csrf_token', QL_CSRF_TOKEN);
    fetch('../api/ql.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                btn.disabled = false;
                notifyQl(data.error || 'Gagal klaim quest.', true);
                return;
            }
            const lvlMsg = data.leveled_up ? (' Naik ke QL ' + data.new_level + '!') : '';
            notifyQl('Berhasil klaim +' + data.awarded_qle + ' QLE!' + lvlMsg, false);
            setTimeout(() => window.location.reload(), 600);
        })
        .catch(() => {
            btn.disabled = false;
            notifyQl('Koneksi gagal saat klaim.', true);
        });
}
</script>

<?php require '../includes/footer.php'; ?>
