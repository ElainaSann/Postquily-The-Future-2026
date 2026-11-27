<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'quest'; $page_title = 'Daily Quest & QL';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$daily = getDailyQuestsOverview($db, $uid, '../');
$ql = $daily['status'];
$tzInfo = $daily['tz_info'];
$tzCode = (string)($tzInfo['current_code'] ?? 'WIB');
$completedCount = (int)$daily['completed_count'];
$totalQuests = max(1, (int)$daily['total_quests']);
$milestonePct = min(100, round(($completedCount / $totalQuests) * 100, 1));

require '../includes/header.php';
?>

<style>
.ql-light-shell{background:#ffffff;color:#0f172a;min-height:calc(100vh - 55px);padding:16px}
.ql-tab-switch{display:inline-flex;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:999px;padding:4px;gap:4px}
.ql-tab-btn{padding:7px 16px;border-radius:999px;font-size:.82rem;font-weight:700;text-decoration:none;color:#64748b;display:inline-flex;align-items:center;gap:6px;transition:all .15s}
.ql-tab-btn.active{background:#ffffff;color:#0f172a;box-shadow:0 1px 4px rgba(15,23,42,.08)}
.ql-tab-btn:hover:not(.active){color:#0f172a}
.ql-status-strip{background:#ffffff;border:1px solid #e2e8f0;border-radius:18px;padding:14px 16px;margin-bottom:16px;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.ql-milestone-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:20px;padding:18px;margin-bottom:18px;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.ql-ms-inner{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:16px 14px;margin-top:12px}
.ql-ms-track-wrap{position:relative;margin:30px 6px 26px}
.ql-ms-track{height:8px;background:#e2e8f0;border-radius:999px;overflow:hidden}
.ql-ms-fill{height:100%;background:#f59e0b;border-radius:999px;transition:width .3s ease}
.ql-ms-node{position:absolute;top:50%;transform:translate(-50%,-50%);display:flex;flex-direction:column;align-items:center}
.ql-ms-pill{background:#ffffff;border:1px solid #fde68a;border-radius:999px;padding:2px 8px;font-size:.7rem;font-weight:800;color:#b45309;margin-bottom:4px;white-space:nowrap;display:inline-flex;align-items:center;gap:4px;box-shadow:0 1px 3px rgba(15,23,42,.06)}
.ql-ms-gift{width:34px;height:34px;border-radius:10px;background:#ffffff;border:1.5px solid #cbd5e1;display:flex;align-items:center;justify-content:center;font-size:1.05rem;color:#e11d48;box-shadow:0 2px 6px rgba(15,23,42,.06)}
.ql-ms-gift.ready{border-color:#f59e0b;background:#fef3c7;color:#d97706;animation:msPulse 1.4s infinite}
.ql-ms-gift.claimed{border-color:#22c55e;background:#dcfce7;color:#16a34a}
@keyframes msPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}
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
.ql-ms-claim-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
@media(max-width:480px){.ql-quest-card{flex-wrap:wrap}}
</style>

<div class="ql-light-shell">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div class="ql-tab-switch" role="tablist">
            <a href="../checkin/" class="ql-tab-btn"><i class="bi bi-calendar2-check-fill text-warning"></i>Check-in</a>
            <a href="../quest/" class="ql-tab-btn active"><?= getQlOriginalIconSvg(16, 'coin') ?>Daily Quest</a>
        </div>
        <span class="small text-muted">Reset tiap hari pukul 00:00 <?= htmlspecialchars($tzCode) ?></span>
    </div>

    <?= renderQlTimezoneBoxHtml($tzInfo, $uid > 0) ?>

    <div class="ql-status-strip">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <?= getQlOriginalIconSvg(24, 'coin') ?>
                <span class="fw-bold" style="font-size:1.15rem;color:#0f172a;"><?= number_format((int)$ql['total_qle']) ?> QLE</span>
                <?= getQlBadgeHtml((int)$ql['level']) ?>
            </div>
            <div class="small" style="color:#475569;">
                QLE Hari Ini: <strong style="color:#d97706;">+<?= number_format((int)$daily['daily_earned_qle']) ?></strong> · Bonus Tier: <strong>+<?= (int)$ql['bonus']['extra_pct'] ?>%</strong>
            </div>
        </div>
    </div>

    <div class="ql-milestone-card">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-1" style="color:#0f172a;">Milestone Tugas Harian</h6>
                <div class="small" style="color:#64748b;font-size:.78rem;">
                    Selesaikan tugas harian untuk membuka kotak bonus ekstra QLE!
                </div>
            </div>
            <span class="badge rounded-pill" style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;font-size:.75rem;">
                Putaran ini: <?= $completedCount ?> / <?= $totalQuests ?>
            </span>
        </div>

        <div class="ql-ms-inner">
            <div class="ql-ms-track-wrap">
                <div class="ql-ms-track">
                    <div class="ql-ms-fill" style="width:<?= $milestonePct ?>%;"></div>
                </div>
                <div style="display:flex;justify-content:space-between;font-size:.72rem;color:#64748b;margin-top:8px;">
                    <span>0</span>
                    <span style="margin-left:18%;">3</span>
                    <span>5</span>
                </div>

                <?php
                $msPositions = [3 => '60%', 5 => '95%'];
                foreach ($daily['milestones'] as $ms):
                    $pos = $msPositions[$ms['threshold']] ?? '60%';
                    $gCls = $ms['claimed'] ? 'claimed' : ($ms['can_claim'] ? 'ready' : '');
                ?>
                <div class="ql-ms-node" style="left:<?= $pos ?>;top:-8px;">
                    <div class="ql-ms-pill">+<?= (int)$ms['reward_qle'] ?> <?= getQlOriginalIconSvg(13, 'coin') ?></div>
                    <div class="ql-ms-gift <?= $gCls ?>">
                        <i class="bi <?= $ms['claimed'] ? 'bi-check-lg' : 'bi-gift-fill' ?>"></i>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if ($uid > 0): ?>
            <div class="ql-ms-claim-row">
                <?php foreach ($daily['milestones'] as $ms): ?>
                    <?php if ($ms['claimed']): ?>
                        <button type="button" class="ql-quest-cta ql-quest-cta-done flex-fill" disabled>
                            <i class="bi bi-check-circle-fill me-1 text-success"></i>Bonus <?= (int)$ms['threshold'] ?>/5 Diklaim
                        </button>
                    <?php elseif ($ms['can_claim']): ?>
                        <button type="button" class="ql-quest-cta ql-quest-cta-claim flex-fill" onclick="claimDailyQuest('<?= htmlspecialchars($ms['key'], ENT_QUOTES, 'UTF-8') ?>', this)">
                            <i class="bi bi-gift-fill me-1"></i>Klaim Bonus <?= (int)$ms['threshold'] ?>/5 (+<?= (int)$ms['reward_qle'] ?> QLE)
                        </button>
                    <?php else: ?>
                        <button type="button" class="ql-quest-cta ql-quest-cta-done flex-fill" disabled>
                            Target <?= (int)$ms['threshold'] ?>/5 (+<?= (int)$ms['reward_qle'] ?> QLE)
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <h6 class="fw-bold mb-2" style="color:#0f172a;">Tugas Harian</h6>

    <?php if ($uid === 0): ?>
        <div class="ql-quest-card">
            <div class="ql-quest-icon-wrap">
                <i class="bi bi-stars ql-quest-icon"></i>
                <span class="ql-quest-point-badge">+730</span>
            </div>
            <div class="flex-grow-1" style="min-width:0;">
                <div class="fw-bold" style="font-size:.9rem;color:#0f172a;">Login untuk membuka Daily Quest</div>
                <div class="small" style="color:#64748b;font-size:.78rem;">Kerjakan quest harian setiap hari untuk mengumpulkan QLE dan naik level lebih cepat.</div>
            </div>
            <button type="button" class="ql-quest-cta ql-quest-cta-claim" onclick="showAuthModal()">Login</button>
        </div>
    <?php else: foreach ($daily['quests'] as $q): ?>
        <div class="ql-quest-card" data-quest-key="<?= htmlspecialchars($q['key']) ?>">
            <div class="ql-quest-icon-wrap">
                <i class="bi <?= htmlspecialchars($q['icon']) ?> ql-quest-icon"></i>
                <span class="ql-quest-point-badge">+<?= (int)$q['reward_qle'] ?></span>
            </div>
            <div class="flex-grow-1" style="min-width:0;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="fw-bold" style="font-size:.9rem;color:#0f172a;"><?= htmlspecialchars($q['title']) ?></span>
                    <span class="badge rounded-pill" style="background:<?= $q['completed'] ? '#dcfce7' : '#f1f5f9' ?>;color:<?= $q['completed'] ? '#15803d' : '#475569' ?>;font-size:.68rem;">
                        <?= (int)$q['progress'] ?> / <?= (int)$q['target'] ?>
                    </span>
                </div>
                <div class="small mt-1" style="color:#64748b;font-size:.77rem;line-height:1.35;"><?= htmlspecialchars($q['desc']) ?></div>
            </div>
            <div>
                <?php if ($q['claimed']): ?>
                    <button type="button" class="ql-quest-cta ql-quest-cta-done" disabled>Selesai</button>
                <?php elseif ($q['can_claim']): ?>
                    <button type="button" class="ql-quest-cta ql-quest-cta-claim" onclick="claimDailyQuest('<?= htmlspecialchars($q['key'], ENT_QUOTES, 'UTF-8') ?>', this)">Klaim Sekarang</button>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($q['go_url']) ?>" class="ql-quest-cta ql-quest-cta-go">Pergi untuk menyelesaikan</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
const QUEST_CSRF_TOKEN = <?= json_encode(generateCsrfToken()) ?>;

function notifyQuest(msg, isErr) {
    if (window.notyf) {
        if (isErr) window.notyf.error(msg);
        else window.notyf.success(msg);
    } else {
        alert(msg);
    }
}

function claimDailyQuest(questKey, btn) {
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    const fd = new FormData();
    fd.append('action', 'claim_quest');
    fd.append('quest_key', questKey);
    fd.append('csrf_token', QUEST_CSRF_TOKEN);
    fetch('../api/ql.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                btn.disabled = false;
                notifyQuest(data.error || 'Gagal klaim quest.', true);
                return;
            }
            const lvlMsg = data.leveled_up ? (' Naik ke QL ' + data.new_level + '!') : '';
            notifyQuest('Berhasil klaim +' + data.awarded_qle + ' QLE!' + lvlMsg, false);
            setTimeout(() => window.location.reload(), 600);
        })
        .catch(() => {
            btn.disabled = false;
            notifyQuest('Koneksi gagal saat klaim.', true);
        });
}
</script>

<?php require '../includes/footer.php'; ?>
