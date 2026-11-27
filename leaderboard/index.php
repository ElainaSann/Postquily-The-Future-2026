<?php
declare(strict_types=1);

$root_path = '../';
$api_path = '../api/';
$home_url = '../index.php';
$current_page = 'leaderboard';
$page_title = 'Leaderboard';
$wide_layout = true;
$hide_right_sidebar = true;

require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

ensureLeaderboardSchema($db);

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$allowedTabs = ['ql', 'qle', 'streak', 'fcp_weekly', 'fcp_yearly'];
$activeTab = (string)($_GET['tab'] ?? 'ql');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'ql';
}

$periodKey = getFactionPeriodKey();
$availableYears = getLeaderboardAvailableFcpYears($db);
$selectedYear = max(2026, (int)($_GET['year'] ?? ($availableYears[0] ?? 2026)));
if (!in_array($selectedYear, $availableYears, true)) {
    $availableYears[] = $selectedYear;
    rsort($availableYears);
}

$boardThemes = [
    'ql' => [
        'title' => 'Top QL',
        'subtitle' => 'Peringkat Quily Level tertinggi berdasarkan akumulasi pengalaman & konsistensi.',
        'pill' => 'Level Global',
        'accent_grad' => 'linear-gradient(90deg, #f59e0b 0%, #d97706 100%)',
        'accent_solid' => '#d97706',
        'metric_label' => 'QL',
    ],
    'qle' => [
        'title' => 'Top QLE',
        'subtitle' => 'Total pengalaman (QLE) terbanyak sepanjang waktu dari check-in, quest, dan kontribusi.',
        'pill' => 'All-Time XP',
        'accent_grad' => 'linear-gradient(90deg, #6366f1 0%, #7c3aed 100%)',
        'accent_solid' => '#6d28d9',
        'metric_label' => 'QLE',
    ],
    'streak' => [
        'title' => 'Streak Check-in',
        'subtitle' => 'Anggota paling disiplin menjaga api check-in harian tanpa putus di zona waktunya.',
        'pill' => 'Streak Aktif',
        'accent_grad' => 'linear-gradient(90deg, #10b981 0%, #0d9488 100%)',
        'accent_solid' => '#059669',
        'metric_label' => 'Hari',
    ],
    'fcp_weekly' => [
        'title' => 'FCP Mingguan',
        'subtitle' => 'Klasemen langsung Faksi minggu berjalan (' . $periodKey . '). Reset otomatis tiap Senin tanpa log arsip.',
        'pill' => 'Live Minggu Ini',
        'accent_grad' => 'linear-gradient(90deg, #0ea5e9 0%, #2563eb 100%)',
        'accent_solid' => '#2563eb',
        'metric_label' => 'Skor',
    ],
    'fcp_yearly' => [
        'title' => 'FCP Tahunan',
        'subtitle' => 'Akumulasi FCP Faksi sepanjang tahun ' . $selectedYear . ' (riwayat tahunan sejak 2026).',
        'pill' => 'Musim ' . $selectedYear,
        'accent_grad' => 'linear-gradient(90deg, #f43f5e 0%, #e11d48 100%)',
        'accent_solid' => '#e11d48',
        'metric_label' => 'FCP',
    ],
];
$theme = $boardThemes[$activeTab];

$rows = [];
$myStanding = null;
$yearlySummary = null;
$isFactionBoard = in_array($activeTab, ['fcp_weekly', 'fcp_yearly'], true);

if (!$isFactionBoard) {
    $rows = getGlobalUserLeaderboard($db, $activeTab, 50);
    if ($uid > 0) {
        $myStanding = getUserRankOnGlobalBoard($db, $uid, $activeTab);
    }
} elseif ($activeTab === 'fcp_weekly') {
    $rows = getFactionLeaderboard($db, $periodKey, 50);
    if ($uid > 0) {
        $primary = getUserPrimaryFaction($db, $uid);
        if ($primary) {
            foreach ($rows as $i => $f) {
                if ((int)$f['id'] === (int)$primary['id']) {
                    $myStanding = ['rank' => $i + 1, 'faction' => $f];
                    break;
                }
            }
        }
    }
} else {
    $rows = getYearlyFcpLeaderboard($db, $selectedYear, 50);
    $yearlySummary = getYearlyFcpSummaryMeta($db, $selectedYear);
    if ($uid > 0) {
        $primary = getUserPrimaryFaction($db, $uid);
        if ($primary) {
            foreach ($rows as $i => $f) {
                if ((int)$f['id'] === (int)$primary['id']) {
                    $myStanding = ['rank' => $i + 1, 'faction' => $f];
                    break;
                }
            }
        }
    }
}

$metricValue = static function (array $item, string $tab): int {
    return match ($tab) {
        'ql' => (int)($item['ql_level'] ?? 1),
        'qle' => (int)($item['qle'] ?? 0),
        'streak' => (int)($item['effective_streak'] ?? 0),
        'fcp_weekly' => (int)($item['weighted_score'] ?? 0),
        'fcp_yearly' => (int)($item['yearly_fcp'] ?? 0),
        default => 0,
    };
};

$topMaxVal = 1;
if (!empty($rows)) {
    $topMaxVal = max(1, $metricValue($rows[0], $activeTab));
}

$podiumItems = array_slice($rows, 0, 3);
$restItems = array_slice($rows, 3);

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$page_title = 'Leaderboard';
$meta_description = 'Lihat peringkat teratas komunitas Postquily: Quily Level (QL), QLE, Check-in Streak, dan Faksi FCP.';
$canonical_url = $siteUrl . '/leaderboard/';

require '../includes/header.php';
?>

<style>
.pq-lb-shell {
    --lb-grad: <?= $theme['accent_grad'] ?>;
    --lb-accent: <?= $theme['accent_solid'] ?>;
    max-width: 1080px;
    margin: 0 auto;
    padding: 20px 18px 48px;
}

.pq-lb-hero {
    position: relative;
    border: 1px solid #e4e4e7;
    border-radius: 18px;
    background: #ffffff;
    padding: 22px 24px 18px;
    margin-bottom: 16px;
    overflow: hidden;
}

.pq-lb-hero::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    top: 0;
    height: 3px;
    background: var(--lb-grad);
}

.pq-lb-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 4px 11px;
    border-radius: 999px;
    background: #f4f4f5;
    border: 1px solid #e4e4e7;
    color: var(--lb-accent);
}

.pq-lb-title {
    font-size: clamp(1.35rem, 2.3vw, 1.75rem);
    font-weight: 800;
    letter-spacing: -0.025em;
    color: #09090b;
    margin: 10px 0 4px;
}

.pq-lb-sub {
    font-size: 0.87rem;
    color: #52525b;
    max-width: 680px;
    margin: 0;
}

.pq-lb-tabs {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 5px;
    background: #ffffff;
    border: 1px solid #e4e4e7;
    border-radius: 14px;
    overflow-x: auto;
    scrollbar-width: none;
    margin-bottom: 16px;
}
.pq-lb-tabs::-webkit-scrollbar { display: none; }

.pq-lb-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 14px;
    border-radius: 10px;
    font-size: 0.83rem;
    font-weight: 700;
    color: #52525b;
    text-decoration: none;
    white-space: nowrap;
    transition: background 0.14s ease, color 0.14s ease;
}

.pq-lb-tab:hover:not(.active) {
    background: #f4f4f5;
    color: #09090b;
}

.pq-lb-tab.active {
    background: #09090b;
    color: #ffffff;
}

.pq-lb-standing {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    border-radius: 12px;
    padding: 11px 16px;
    margin-bottom: 16px;
    background: #fafafa;
    border: 1px solid #e4e4e7;
}

.pq-lb-podium {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    align-items: end;
    margin-bottom: 20px;
}

.pq-pod-card {
    position: relative;
    background: #ffffff;
    border: 1px solid #e4e4e7;
    border-radius: 16px;
    padding: 17px 16px 15px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    overflow: hidden;
    transition: border-color 0.15s ease;
}

.pq-pod-card:hover {
    border-color: #a1a1aa;
}

.pq-pod-card.rank-1 {
    order: 2;
    padding-top: 22px;
    padding-bottom: 20px;
    background: #ffffff;
    border: 1px solid #d4d4d8;
}
.pq-pod-card.rank-1::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    top: 0;
    height: 3px;
    background: var(--lb-grad);
}

.pq-pod-card.rank-2 {
    order: 1;
    background: #fafafa;
}

.pq-pod-card.rank-3 {
    order: 3;
    background: #fafafa;
}

.pq-pod-rank-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 24px;
    padding: 0 10px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.03em;
}
.rank-1 .pq-pod-rank-badge { background: #09090b; color: #ffffff; }
.rank-2 .pq-pod-rank-badge { background: #e4e4e7; color: #18181b; }
.rank-3 .pq-pod-rank-badge { background: #ffedd5; color: #9a3412; }

.pq-pod-score {
    font-size: 1.55rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
    color: #09090b;
    line-height: 1.1;
}

.pq-pod-meter {
    height: 4px;
    border-radius: 999px;
    background: #f4f4f5;
    overflow: hidden;
}
.pq-pod-meter > span {
    display: block;
    height: 100%;
    border-radius: 999px;
    background: var(--lb-grad);
}

.pq-lb-board {
    background: #ffffff;
    border: 1px solid #e4e4e7;
    border-radius: 16px;
    overflow: hidden;
}

.pq-lb-board-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding: 13px 18px;
    border-bottom: 1px solid #f4f4f5;
    background: #fafafa;
}

.pq-lb-search {
    border: 1px solid #e4e4e7;
    background: #ffffff;
    border-radius: 999px;
    padding: 6px 13px;
    font-size: 0.81rem;
    outline: none;
    min-width: 210px;
}
.pq-lb-search:focus {
    border-color: #09090b;
}

.pq-lb-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 18px;
    border-bottom: 1px solid #f4f4f5;
    transition: background 0.12s ease;
}
.pq-lb-row:last-child { border-bottom: none; }
.pq-lb-row:hover { background: #fafafa; }
.pq-lb-row.is-me {
    background: #fafafa;
    border-left: 3px solid var(--lb-accent);
}

.pq-lb-idx {
    width: 30px;
    font-size: 0.84rem;
    font-weight: 700;
    color: #71717a;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.pq-lb-bar-wrap {
    width: 110px;
    height: 4px;
    border-radius: 999px;
    background: #f4f4f5;
    overflow: hidden;
    flex-shrink: 0;
}
.pq-lb-bar-wrap > span {
    display: block;
    height: 100%;
    border-radius: 999px;
    background: var(--lb-grad);
}

.pq-lb-val {
    min-width: 88px;
    text-align: right;
    font-weight: 800;
    font-size: 0.94rem;
    color: #09090b;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}

.pq-yr-pill {
    display: inline-flex;
    align-items: center;
    padding: 5px 14px;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
    text-decoration: none;
    border: 1px solid #e4e4e7;
    color: #52525b;
    background: #ffffff;
}
.pq-yr-pill.active {
    background: #09090b;
    border-color: #09090b;
    color: #ffffff;
}

@media (max-width: 767px) {
    .pq-lb-shell { padding: 14px 12px 44px; }
    .pq-lb-hero { padding: 18px 16px; border-radius: 18px; }
    .pq-lb-podium { grid-template-columns: 1fr; }
    .pq-pod-card.rank-1, .pq-pod-card.rank-2, .pq-pod-card.rank-3 { order: initial; }
    .pq-lb-bar-wrap { display: none; }
    .pq-lb-row { padding: 11px 13px; gap: 10px; }
    .pq-lb-search { width: 100%; min-width: 0; }
}
</style>

<div class="pq-lb-shell">
    <div class="pq-lb-hero">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <span class="pq-lb-pill"><i class="bi bi-trophy-fill"></i> <?= htmlspecialchars($theme['pill']) ?></span>
                <h1 class="pq-lb-title"><?= htmlspecialchars($theme['title']) ?></h1>
                <p class="pq-lb-sub"><?= htmlspecialchars($theme['subtitle']) ?></p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($activeTab === 'fcp_weekly'): ?>
                <span class="badge rounded-pill text-bg-light border px-3 py-2" style="font-size:.75rem;font-weight:700;">
                    <i class="bi bi-broadcast me-1 text-primary"></i>Live <?= htmlspecialchars($periodKey) ?>
                </span>
                <?php elseif ($activeTab === 'fcp_yearly'): ?>
                <span class="badge rounded-pill text-bg-light border px-3 py-2" style="font-size:.75rem;font-weight:700;">
                    <i class="bi bi-calendar-range me-1 text-danger"></i>Sejak 2026
                </span>
                <?php else: ?>
                <span class="badge rounded-pill text-bg-light border px-3 py-2" style="font-size:.75rem;font-weight:700;">
                    Top <?= count($rows) ?> Global
                </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav class="pq-lb-tabs" aria-label="Kategori Leaderboard">
        <a href="?tab=ql" class="pq-lb-tab <?= $activeTab === 'ql' ? 'active' : '' ?>"><i class="bi bi-stars"></i>Top QL</a>
        <a href="?tab=qle" class="pq-lb-tab <?= $activeTab === 'qle' ? 'active' : '' ?>"><i class="bi bi-lightning-charge-fill"></i>Top QLE</a>
        <a href="?tab=streak" class="pq-lb-tab <?= $activeTab === 'streak' ? 'active' : '' ?>"><i class="bi bi-fire"></i>Streak Check-in</a>
        <a href="?tab=fcp_weekly" class="pq-lb-tab <?= $activeTab === 'fcp_weekly' ? 'active' : '' ?>"><i class="bi bi-shield-shaded"></i>FCP Mingguan</a>
        <a href="?tab=fcp_yearly&amp;year=<?= (int)$selectedYear ?>" class="pq-lb-tab <?= $activeTab === 'fcp_yearly' ? 'active' : '' ?>"><i class="bi bi-calendar-range"></i>FCP Tahunan</a>
    </nav>

    <?php if ($activeTab === 'fcp_yearly'): ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="small fw-bold text-muted text-uppercase" style="letter-spacing:.04em;">Tahun (2026+):</span>
            <?php foreach ($availableYears as $yr): ?>
            <a href="?tab=fcp_yearly&amp;year=<?= (int)$yr ?>" class="pq-yr-pill <?= $yr === $selectedYear ? 'active' : '' ?>">
                <?= (int)$yr ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php if ($yearlySummary): ?>
        <div class="d-flex gap-3 small text-muted flex-wrap" style="font-variant-numeric:tabular-nums;">
            <span>Total <?= (int)$selectedYear ?>: <strong class="text-dark"><?= number_format((int)$yearlySummary['total_fcp']) ?> FCP</strong></span>
            <span>Faksi: <strong class="text-dark"><?= (int)$yearlySummary['active_factions'] ?></strong></span>
            <span>Aktivitas: <strong class="text-dark"><?= number_format((int)$yearlySummary['total_logs']) ?></strong></span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($uid > 0): ?>
    <div class="pq-lb-standing">
        <?php if (!$isFactionBoard && $myStanding):
            $meRow = $myStanding['row'];
            $myVal = match ($activeTab) {
                'ql' => 'QL ' . number_format((int)$meRow['ql_level']) . ' (' . number_format((int)$meRow['qle']) . ' QLE)',
                'qle' => number_format((int)$meRow['qle']) . ' QLE',
                'streak' => number_format((int)$meRow['effective_streak']) . ' Hari aktif',
                default => '',
            };
        ?>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill text-bg-dark"><?= $myStanding['rank'] !== null ? ('Peringkat Kamu #' . (int)$myStanding['rank']) : 'Di luar Top 100' ?></span>
            <span class="small text-muted">Statistik saat ini: <strong class="text-dark"><?= htmlspecialchars($myVal) ?></strong></span>
        </div>
        <?php elseif ($isFactionBoard && $myStanding):
            $mf = $myStanding['faction'];
            $mfVal = $activeTab === 'fcp_weekly'
                ? number_format((int)$mf['weighted_score']) . ' skor (' . number_format((int)$mf['total_fcp']) . ' FCP)'
                : number_format((int)$mf['yearly_fcp']) . ' FCP (' . (int)$selectedYear . ')';
        ?>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill text-bg-dark">Faksi Utama #<?= (int)$myStanding['rank'] ?></span>
            <span class="small text-muted"><strong class="text-dark"><?= htmlspecialchars((string)$mf['name']) ?></strong> · <?= htmlspecialchars($mfVal) ?></span>
        </div>
        <a href="<?= $root_path ?>factions/<?= urlencode((string)$mf['slug']) ?>" class="small fw-bold text-decoration-none" style="color:var(--lb-accent);">Buka Faksi &rarr;</a>
        <?php elseif ($isFactionBoard): ?>
        <div class="small text-muted">Kamu belum menetapkan <strong>Faksi Utama</strong> untuk ikut klasemen FCP.</div>
        <a href="<?= $root_path ?>factions/" class="small fw-bold text-decoration-none" style="color:var(--lb-accent);">Jelajahi Faksi &rarr;</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($rows)): ?>
    <div class="pq-lb-board p-5 text-center text-muted">
        <i class="bi bi-trophy fs-2 d-block mb-2 opacity-50"></i>
        Belum ada data klasemen pada papan ini.
    </div>
    <?php else: ?>

    <div class="pq-lb-podium">
        <?php foreach ($podiumItems as $pIdx => $item):
            $rank = $pIdx + 1;
            $val = $metricValue($item, $activeTab);
            $pct = max(8, (int)round(($val / $topMaxVal) * 100));
        ?>
        <article class="pq-pod-card rank-<?= $rank ?> js-lb-item" data-search="<?= htmlspecialchars(strtolower((string)($isFactionBoard ? ($item['name'] . ' ' . $item['short_code']) : $item['username']))) ?>">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <span class="pq-pod-rank-badge">#<?= $rank ?><?= $rank === 1 ? ' · Juara' : '' ?></span>
                <?php if (!$isFactionBoard && !empty($item['faction_short_code'])): ?>
                <?= renderLeaderboardFactionPill($item, $root_path) ?>
                <?php elseif ($isFactionBoard): ?>
                <span class="pq-code-tag" style="font-size:.7rem;font-weight:700;padding:2px 7px;border-radius:6px;background:#f4f4f5;"><?= htmlspecialchars((string)$item['short_code']) ?></span>
                <?php endif; ?>
            </div>

            <?php if (!$isFactionBoard): ?>
            <div class="d-flex align-items-center gap-2">
                <?= getAvatarHtml((string)$item['username'], (string)($item['avatar_url'] ?? ''), $rank === 1 ? 46 : 40) ?>
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-1">
                        <a href="<?= $root_path ?>profile/<?= urlencode((string)$item['username']) ?>" class="fw-bold text-dark text-decoration-none text-truncate" style="font-size:.94rem;">@<?= htmlspecialchars((string)$item['username']) ?></a>
                        <?= getUserRoleIconHtml((string)($item['role'] ?? 'user'), 14, null) ?>
                    </div>
                    <div class="small text-muted" style="font-size:.75rem;">
                        <?php if ($activeTab === 'ql'): ?>
                        <?= number_format((int)$item['qle']) ?> QLE total
                        <?php elseif ($activeTab === 'qle'): ?>
                        Level QL <?= (int)$item['ql_level'] ?>
                        <?php else: ?>
                        Rekor terbaik: <?= (int)($item['recorded_streak'] ?? $item['checkin_streak']) ?> hari
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php else:
                $fColor = sanitizeSolidHexColor((string)($item['accent_color'] ?? '#09090b'), '#09090b');
            ?>
            <div class="d-flex align-items-center gap-2">
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 border bg-white flex-shrink-0" style="width:<?= $rank === 1 ? 46 : 40 ?>px;height:<?= $rank === 1 ? 46 : 40 ?>px;">
                    <?= getFactionEmblemSvg((string)$item['emblem_key'], $fColor, $rank === 1 ? 24 : 20) ?>
                </div>
                <div class="min-w-0">
                    <a href="<?= $root_path ?>factions/<?= urlencode((string)$item['slug']) ?>" class="fw-bold text-dark text-decoration-none d-block text-truncate" style="font-size:.94rem;"><?= htmlspecialchars((string)$item['name']) ?></a>
                    <div class="small text-muted" style="font-size:.75rem;">
                        <?php if ($activeTab === 'fcp_weekly'): ?>
                        <?= number_format((int)$item['total_fcp']) ?> FCP · <?= (int)$item['active_members'] ?> aktif
                        <?php else: ?>
                        <?= (int)$item['contributors'] ?> kontributor · <?= (int)$item['active_days'] ?> hari aktif
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-baseline mt-1">
                <div class="pq-pod-score">
                    <?= $activeTab === 'ql' ? 'QL ' . number_format($val) : number_format($val) ?>
                </div>
                <span class="small fw-semibold text-muted"><?= htmlspecialchars($theme['metric_label']) ?></span>
            </div>
            <div class="pq-pod-meter"><span style="width:<?= $pct ?>%;"></span></div>
        </article>
        <?php endforeach; ?>
    </div>

    <div class="pq-lb-board">
        <div class="pq-lb-board-head">
            <span class="small fw-bold text-uppercase" style="letter-spacing:.05em;color:#52525b;">
                Peringkat Lengkap (<?= count($rows) ?>)
            </span>
            <input type="search" id="lbSearchInput" class="pq-lb-search" placeholder="<?= $isFactionBoard ? 'Cari nama atau kode faksi...' : 'Cari username...' ?>">
        </div>

        <div id="lbRowsContainer">
            <?php foreach ($rows as $idx => $item):
                $rank = $idx + 1;
                $val = $metricValue($item, $activeTab);
                $pct = max(4, (int)round(($val / $topMaxVal) * 100));
                $isMe = !$isFactionBoard && $uid > 0 && (int)$item['id'] === $uid;
                $searchKey = $isFactionBoard
                    ? strtolower((string)$item['name'] . ' ' . (string)$item['short_code'])
                    : strtolower((string)$item['username']);
            ?>
            <div class="pq-lb-row js-lb-item <?= $isMe ? 'is-me' : '' ?>" data-search="<?= htmlspecialchars($searchKey) ?>">
                <div class="pq-lb-idx" style="<?= $rank <= 3 ? 'color:var(--lb-accent);' : '' ?>">#<?= str_pad((string)$rank, 2, '0', STR_PAD_LEFT) ?></div>

                <?php if (!$isFactionBoard): ?>
                <?= getAvatarHtml((string)$item['username'], (string)($item['avatar_url'] ?? ''), 36) ?>
                <div class="min-w-0 flex-grow-1">
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <a href="<?= $root_path ?>profile/<?= urlencode((string)$item['username']) ?>" class="fw-bold text-dark text-decoration-none text-truncate">@<?= htmlspecialchars((string)$item['username']) ?></a>
                        <?= getUserRoleIconHtml((string)($item['role'] ?? 'user'), 14, null) ?>
                        <?php if (!empty($item['faction_short_code'])): ?>
                        <?= renderLeaderboardFactionPill($item, $root_path) ?>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted" style="font-size:.76rem;">
                        <?php if ($activeTab === 'ql'): ?>
                        <?= number_format((int)$item['qle']) ?> QLE · Streak <?= (int)$item['effective_streak'] ?>h
                        <?php elseif ($activeTab === 'qle'): ?>
                        QL <?= (int)$item['ql_level'] ?> · Streak <?= (int)$item['effective_streak'] ?>h
                        <?php else: ?>
                        QL <?= (int)$item['ql_level'] ?> · Rekor tercatat <?= (int)($item['recorded_streak'] ?? $item['checkin_streak']) ?>h
                        <?php endif; ?>
                    </div>
                </div>
                <?php else:
                    $fColor = sanitizeSolidHexColor((string)($item['accent_color'] ?? '#09090b'), '#09090b');
                ?>
                <div class="d-inline-flex align-items-center justify-content-center rounded-3 border bg-white flex-shrink-0" style="width:36px;height:36px;">
                    <?= getFactionEmblemSvg((string)$item['emblem_key'], $fColor, 18) ?>
                </div>
                <div class="min-w-0 flex-grow-1">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a href="<?= $root_path ?>factions/<?= urlencode((string)$item['slug']) ?>" class="fw-bold text-dark text-decoration-none text-truncate"><?= htmlspecialchars((string)$item['name']) ?></a>
                        <span style="font-size:.7rem;font-weight:700;padding:1px 6px;border-radius:6px;background:#f4f4f5;"><?= htmlspecialchars((string)$item['short_code']) ?></span>
                    </div>
                    <div class="small text-muted" style="font-size:.76rem;">
                        <?php if ($activeTab === 'fcp_weekly'): ?>
                        <?= number_format((int)$item['total_fcp']) ?> FCP minggu ini · <?= (int)$item['active_members'] ?> aktif · <?= number_format((int)$item['member_count']) ?> anggota
                        <?php else: ?>
                        <?= (int)$item['contributors'] ?> kontributor · <?= (int)$item['log_entries'] ?> aktivitas · <?= number_format((int)$item['member_count']) ?> anggota
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="pq-lb-bar-wrap" aria-hidden="true"><span style="width:<?= $pct ?>%;"></span></div>
                <div class="pq-lb-val">
                    <?= $activeTab === 'ql' ? 'QL ' . number_format($val) : number_format($val) ?>
                    <span class="d-block fw-normal text-muted" style="font-size:.69rem;"><?= htmlspecialchars($theme['metric_label']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
document.addEventListener('DOMContentLoaded', function() {
    var inp = document.getElementById('lbSearchInput');
    if (!inp) return;
    inp.addEventListener('input', function() {
        var q = inp.value.trim().toLowerCase();
        document.querySelectorAll('#lbRowsContainer .js-lb-item').forEach(function(row) {
            var hay = row.getAttribute('data-search') || '';
            row.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
        });
    });
});
</script>

<?php require '../includes/footer.php'; ?>
