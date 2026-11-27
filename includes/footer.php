    </div><!-- /feed-center -->

    <!-- Sidebar Right -->
    <?php if (empty($hide_right_sidebar)): ?>
    <div class="sidebar-right d-none d-lg-block">
        <?php if (isset($error_msg)) echo "<div class='alert alert-danger border-0 rounded-4 mt-3 small'>" . htmlspecialchars($error_msg) . "</div>"; ?>
        <?php if (isset($warning_msg)) echo "<div class='alert alert-warning border-0 rounded-4 mt-3 small'>" . htmlspecialchars($warning_msg) . "</div>"; ?>
        <?php if (isset($success_msg)) echo "<div class='alert alert-success border-0 rounded-4 mt-3 small'>" . htmlspecialchars($success_msg) . "</div>"; ?>

        <!-- Who to follow -->
        <?php if (isset($_SESSION['user_id'])):
            $uid = (int)$_SESSION['user_id'];
            $sugStmt = $db->prepare("
                SELECT u.id, u.username, u.avatar_url, u.role, u.is_premium, COALESCE(u.ql_level, 1) as ql_level,
                       (SELECT COUNT(*) FROM follows WHERE following_id=u.id) as fc
                FROM users u
                WHERE u.id != :uid
                AND u.is_active = 1
                AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = :uid)
                ORDER BY fc DESC LIMIT 4
            ");
            $sugStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
            $sug = $sugStmt->execute();
        ?>
        <div class="bg-light rounded-4 p-3 mt-3 border">
            <h6 class="fw-bold mb-2">Who to follow</h6>
            <?php while ($s = $sug->fetchArray(SQLITE3_ASSOC)): ?>
            <div class="suggested-user">
                <a href="<?= $root_path ?>profile/<?= urlencode($s['username']) ?>">
                    <?= getAvatarHtml($s['username'], $s['avatar_url'] ?? '', 38) ?>
                </a>
                <div class="flex-grow-1 min-width-0">
                    <a href="<?= $root_path ?>profile/<?= urlencode($s['username']) ?>" class="fw-bold text-dark text-decoration-none d-inline-flex align-items-center gap-1 flex-wrap" style="font-size:.88rem;">
                        <span>@<?= htmlspecialchars($s['username']) ?></span><?= getAdminCheckmarkHtml($s['role'] ?? 'user', 14, (int)($s['ql_level'] ?? 1)) ?>
                    </a>
                    <span class="text-muted" style="font-size:.75rem;"><?= formatCompactCount((int)$s['fc']) ?> followers</span>
                </div>
                <button onclick="toggleFollow(<?= $s['id'] ?>)" id="follow-btn-<?= $s['id'] ?>" class="btn-follow unfollow" style="font-size:.78rem;padding:5px 12px;">
                    Follow</button>
            </div>
            <?php endwhile; ?>
        </div>
        <?php endif; ?>

        <!-- Trending Hashtags -->
        <?php
        $trendPosts = $db->query("SELECT content FROM posts WHERE created_at >= datetime('now','-7 days') AND content LIKE '%#%'");
        $tagCounts  = [];
        while ($tp = $trendPosts->fetchArray(SQLITE3_ASSOC)) {
            preg_match_all('/#(\w+)/u', $tp['content'], $matches);
            foreach ($matches[1] as $tag) {
                $t = strtolower($tag);
                $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
            }
        }
        arsort($tagCounts);
        $topTags = array_slice($tagCounts, 0, 6, true);
        if (!empty($topTags)): ?>
        <div class="bg-light rounded-4 p-3 mt-3 border">
            <h6 class="fw-bold mb-2">Trending this week</h6>
            <?php foreach ($topTags as $tag => $cnt): ?>
            <a href="<?= $root_path ?>search/?q=<?= urlencode('#' . $tag) ?>&type=posts" class="explore-hashtag" style="border-radius:8px;text-decoration:none;">
                <span class="fw-bold" style="font-size:.88rem;">#<?= htmlspecialchars($tag) ?></span>
                <span class="text-muted small"><?= formatCompactCount((int)$cnt) ?> posts</span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="text-muted small px-1 mt-4">&copy; 2026 Postquily · <a href="<?= $root_path ?>explore/" class="text-muted">Explore</a></div>
    </div>
    <?php endif; ?>
</div><!-- /main-container -->

<!-- Bottom Nav (mobile) -->
<div class="bottom-nav-backdrop" id="bottomNavBackdrop" onclick="closeBottomNavExpand()"></div>
<div class="bottom-nav" id="mobileBottomNav" role="navigation" aria-label="Mobile navigation">
    <div class="bottom-nav-primary">
        <a href="<?= $root_path ?>index.php" class="bottom-nav-item <?= ($current_page === 'home') ? 'active' : '' ?>" aria-label="Home"><i class="bi bi-house-door-fill"></i></a>
        <a href="<?= $root_path ?>explore/" class="bottom-nav-item <?= ($current_page === 'explore') ? 'active' : '' ?>" aria-label="Explore"><i class="bi bi-compass"></i></a>
        <a href="#" class="bottom-nav-item nav-center-btn" aria-label="New Post" onclick="event.preventDefault(); closeBottomNavExpand(); <?= isset($_SESSION['user_id']) ? "new bootstrap.Modal(document.getElementById('postModal')).show()" : "showAuthModal()" ?>"><i class="bi bi-plus-lg"></i></a>
        <?php if (isset($_SESSION['user_id'])): ?>
        <a href="<?= $root_path ?>notifications/" class="bottom-nav-item <?= ($current_page === 'notifications') ? 'active' : '' ?>" style="position:relative;" aria-label="Notifications">
            <i class="bi bi-bell-fill"></i>
            <?php if ($notif_count > 0): ?><span class="nav-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span><?php endif; ?>
        </a>
        <div class="nav-slot-morph">
            <button type="button" class="bottom-nav-item bottom-nav-more-btn <?= ($current_page === 'dm') ? 'active' : '' ?>" id="bottomNavOpenBtn" onclick="openBottomNavExpand()" aria-label="Buka semua menu" aria-expanded="false" aria-controls="bottomNavDrawer">
                <span class="tri-bars" aria-hidden="true">
                    <span class="bar bar-1"></span>
                    <span class="bar bar-2"></span>
                    <span class="bar bar-3"></span>
                </span>
                <?php if ($dm_count > 0): ?><span class="nav-badge"><?= $dm_count > 9 ? '9+' : $dm_count ?></span><?php endif; ?>
            </button>
            <a href="<?= $root_path ?>dm/" class="bottom-nav-item bottom-nav-slot-alt <?= ($current_page === 'dm') ? 'active' : '' ?>" aria-label="Messages">
                <i class="bi bi-envelope-fill"></i>
                <?php if ($dm_count > 0): ?><span class="nav-badge"><?= $dm_count > 9 ? '9+' : $dm_count ?></span><?php endif; ?>
            </a>
        </div>
        <?php else: ?>
        <a href="#" class="bottom-nav-item" aria-label="Search" onclick="event.preventDefault(); closeBottomNavExpand(); new bootstrap.Modal(document.getElementById('searchModal')).show();"><i class="bi bi-search"></i></a>
        <div class="nav-slot-morph">
            <button type="button" class="bottom-nav-item bottom-nav-more-btn" id="bottomNavOpenBtn" onclick="openBottomNavExpand()" aria-label="Buka semua menu" aria-expanded="false" aria-controls="bottomNavDrawer">
                <span class="tri-bars" aria-hidden="true">
                    <span class="bar bar-1"></span>
                    <span class="bar bar-2"></span>
                    <span class="bar bar-3"></span>
                </span>
            </button>
            <a href="#" class="bottom-nav-item bottom-nav-slot-alt" aria-label="Login" onclick="event.preventDefault(); closeBottomNavExpand(); showAuthModal();"><i class="bi bi-person-fill"></i></a>
        </div>
        <?php endif; ?>
    </div>

    <div class="bottom-nav-drawer" id="bottomNavDrawer" aria-hidden="true">
        <div class="bottom-nav-drawer-inner">
        <div class="bottom-nav-divider"></div>
        <div class="bottom-nav-scroll">
            <?php $tileIdx = 0; ?>
            <a href="<?= $root_path ?>index.php" class="bottom-nav-tile <?= ($current_page === 'home') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-house-door-fill"></i>
                <span>Home</span>
            </a>
            <a href="<?= $root_path ?>chat/" class="bottom-nav-tile <?= ($current_page === 'chat') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-chat-quote-fill"></i>
                <span>Public Chat</span>
            </a>
            <a href="<?= $root_path ?>factions/" class="bottom-nav-tile <?= ($current_page === 'factions') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-shield-shaded"></i>
                <span>Factions</span>
            </a>
            <a href="<?= $root_path ?>leaderboard/" class="bottom-nav-tile <?= ($current_page === 'leaderboard') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-trophy-fill"></i>
                <span>Leaderboard</span>
            </a>
            <a href="<?= $root_path ?>checkin/" class="bottom-nav-tile <?= ($current_page === 'checkin') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-calendar2-check-fill"></i>
                <span>Check-in</span>
                <?php if (!empty($header_checkin_pending)): ?><span class="nav-badge" style="background:#f59e0b;color:#111;">!</span><?php endif; ?>
            </a>
            <a href="<?= $root_path ?>quest/" class="bottom-nav-tile <?= ($current_page === 'quest') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <?= function_exists('getQlOriginalIconSvg') ? getQlOriginalIconSvg(20, ($current_page === 'quest') ? 'nav-active' : 'nav') : '<i class="bi bi-award-fill"></i>' ?>
                <span>Daily Quest</span>
            </a>
            <button type="button" class="bottom-nav-tile <?= ($current_page === 'search') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;" onclick="closeBottomNavExpand(); new bootstrap.Modal(document.getElementById('searchModal')).show();">
                <i class="bi bi-search"></i>
                <span>Search</span>
            </button>
            <?php if (isset($_SESSION['user_id'])): ?>
            <a href="<?= $root_path ?>bookmarks/" class="bottom-nav-tile <?= ($current_page === 'bookmarks') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-bookmark-fill"></i>
                <span>Bookmarks</span>
            </a>
            <a href="<?= $root_path ?>profile/<?= urlencode($_SESSION['username']) ?>" class="bottom-nav-tile <?= ($current_page === 'profile') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-person-circle"></i>
                <span>Profile</span>
            </a>
            <?php endif; ?>
            <button type="button" class="bottom-nav-tile tile-ai js-ai-notif-trigger" style="--tile-idx:<?= $tileIdx++ ?>;" onclick="closeBottomNavExpand(); openAiMigrationNotif();">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/></svg>
                <span>Postquily AI</span>
            </button>
            <a href="<?= $root_path ?>member/" class="bottom-nav-tile <?= ($current_page === 'member') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-award-fill"></i>
                <span>Member</span>
            </a>
            <a href="<?= $root_path ?>support/" class="bottom-nav-tile <?= ($current_page === 'support') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-life-preserver"></i>
                <span>Support</span>
            </a>
            <?php if (isset($_SESSION['user_id'])): ?>
            <a href="<?= $root_path ?>dm/" class="bottom-nav-tile <?= ($current_page === 'dm') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-envelope-fill"></i>
                <span>Messages</span>
                <?php if ($dm_count > 0): ?><span class="nav-badge"><?= $dm_count > 9 ? '9+' : $dm_count ?></span><?php endif; ?>
            </a>
            <a href="<?= $root_path ?>notifications/" class="bottom-nav-tile <?= ($current_page === 'notifications') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-bell-fill"></i>
                <span>Notifications</span>
                <?php if ($notif_count > 0): ?><span class="nav-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span><?php endif; ?>
            </a>
            <a href="<?= $root_path ?>explore/" class="bottom-nav-tile <?= ($current_page === 'explore') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-compass"></i>
                <span>Explore</span>
            </a>
            <?php if (isSuperAdmin()): ?>
            <a href="<?= $root_path ?>admin/" class="bottom-nav-tile tile-admin <?= ($current_page === 'admin') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-shield-fill-exclamation"></i>
                <span>Admin</span>
            </a>
            <?php endif; ?>
            <form method="POST" class="bottom-nav-close-form">
                <?= csrfField() ?>
                <button type="submit" name="logout" class="bottom-nav-tile tile-logout" style="--tile-idx:<?= $tileIdx++ ?>;">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Logout</span>
                </button>
            </form>
            <?php else: ?>
            <a href="<?= $root_path ?>explore/" class="bottom-nav-tile <?= ($current_page === 'explore') ? 'active' : '' ?>" style="--tile-idx:<?= $tileIdx++ ?>;">
                <i class="bi bi-compass"></i>
                <span>Explore</span>
            </a>
            <button type="button" class="bottom-nav-tile" style="--tile-idx:<?= $tileIdx++ ?>;" onclick="closeBottomNavExpand(); showAuthModal();">
                <i class="bi bi-box-arrow-in-right"></i>
                <span>Login / Join</span>
            </button>
            <?php endif; ?>
        </div>
        <div class="bottom-nav-close-wrap">
            <button type="button" class="bottom-nav-close-btn" id="bottomNavCloseBtn" onclick="closeBottomNavExpand()" aria-label="Tutup menu navigasi">
                <span class="tri-bars" aria-hidden="true">
                    <span class="bar bar-1"></span>
                    <span class="bar bar-2"></span>
                    <span class="bar bar-3"></span>
                </span>
                <span>Tutup</span>
            </button>
        </div>
        </div>
    </div>
</div>

<!-- ───── MODALS ───── -->
<div class="modal fade" id="warnModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 shadow-lg text-center p-4">
            <div class="mb-3"><i class="bi bi-exclamation-triangle-fill text-dark display-1"></i></div>
            <h4 class="fw-bold">Moderation Warning!</h4>
            <p class="text-muted">Your message contains inappropriate words and has been automatically censored.</p>
            <button type="button" class="btn btn-primary rounded-pill w-100 py-2 fw-bold" data-bs-dismiss="modal">I Understand</button>
        </div>
    </div>
</div>

<div class="modal fade" id="suspendedModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 shadow-lg text-center p-4" style="background:linear-gradient(135deg,#fff,#f8f9fa);">
            <div class="mb-3"><i class="bi bi-slash-circle-fill text-danger display-1"></i></div>
            <h4 class="fw-bold text-dark">Suspended Account</h4>
            <p class="text-muted mb-4">Your account has been suspended by the administrator.<br>Please contact support for more information.</p>
            <form method="POST">
                <?= csrfField() ?>
                <button name="logout" class="btn btn-danger rounded-pill w-100 py-2 fw-bold">Log Out</button>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="maintenanceModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 shadow-lg text-center p-5" style="background:linear-gradient(135deg,#1a1a2e,#16213e);">
            <div class="mb-4"><i class="bi bi-exclamation-triangle-fill display-1" style="color:#ffc107;"></i></div>
            <h3 class="fw-bold text-white mb-2">Oops! We're Under Maintenance</h3>
            <p class="text-white-50 mb-0">We're currently performing some maintenance.<br>We'll be back soon!</p>
            <?php if (!isset($_SESSION['user_id'])): ?>
            <div class="mt-4">
                <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3 opacity-75" onclick="openMaintenanceStaffLogin()">
                    <i class="bi bi-shield-lock me-1"></i>Login Admin / Staff
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="authModal" tabindex="-1" aria-labelledby="authModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-md-down">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg position-relative">
            <!-- Mobile Top Bar & Close Button -->
            <div class="auth-modal-top-bar d-flex align-items-center justify-content-between mb-2">
                <button type="button" class="btn btn-sm btn-light rounded-circle shadow-none auth-modal-close-mobile d-md-none" data-bs-dismiss="modal" aria-label="Tutup" style="width:38px;height:38px;display:flex;align-items:center;justify-content:center;">
                    <i class="bi bi-x-lg fs-6"></i>
                </button>
                <span class="auth-modal-mobile-title small text-muted fw-semibold d-md-none">Join Postquily</span>
                <button type="button" class="btn-close ms-auto shadow-none d-none d-md-block" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="text-center mb-4 auth-modal-brand">
                <img src="<?= $root_path ?>logo.png" alt="Postquily" style="height:60px;opacity:.75;">
                <h3 class="fw-bold mt-2" id="authModalLabel">Join Postquily</h3>
            </div>
            <?php if (isset($error_msg) && (isset($_POST['register']) || isset($_POST['login']))): ?>
            <div class="alert alert-danger border-0 rounded-4 mb-3 small py-2 px-3 text-start">
                <i class="bi bi-exclamation-circle-fill me-1"></i> <?= htmlspecialchars($error_msg) ?>
            </div>
            <?php endif; ?>
            <div id="authTabs">
            <ul class="nav nav-pills nav-fill mb-4 bg-light p-1 rounded-pill">
                <li class="nav-item"><button class="nav-link <?= (isset($_POST['register']) && isset($error_msg)) ? '' : 'active' ?> rounded-pill fw-bold" data-bs-toggle="pill" data-bs-target="#lgn">Login</button></li>
                <li class="nav-item"><button class="nav-link <?= (isset($_POST['register']) && isset($error_msg)) ? 'active' : '' ?> rounded-pill fw-bold" data-bs-toggle="pill" data-bs-target="#reg">Sign Up</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade <?= (isset($_POST['register']) && isset($error_msg)) ? '' : 'show active' ?>" id="lgn">
                    <div class="d-flex justify-content-center gap-3 mb-3">
                        <button onclick="signInWithGoogle()" class="btn btn-outline-dark rounded-circle d-flex align-items-center justify-content-center" style="width:50px;height:50px;" title="Login with Google">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
                        </button>
                        <a href="https://github.com/login/oauth/authorize?client_id=<?= GITHUB_CLIENT_ID ?>&redirect_uri=<?= urlencode(GITHUB_REDIRECT_URI) ?>&scope=read:user%20user:email" class="btn btn-outline-dark rounded-circle d-flex align-items-center justify-content-center" style="width:50px;height:50px;" title="Login with GitHub">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/></svg>
                        </a>
                        <a href="<?= $root_path ?>api/microsoft_auth.php" class="btn btn-outline-dark rounded-circle d-flex align-items-center justify-content-center" style="width:50px;height:50px;" title="Login with Microsoft">
                            <svg width="22" height="22" viewBox="0 0 23 23" fill="none"><rect x="1" y="1" width="9" height="9" fill="#F25022"/><rect x="13" y="1" width="9" height="9" fill="#7FBA00"/><rect x="1" y="13" width="9" height="9" fill="#00A4EF"/><rect x="13" y="13" width="9" height="9" fill="#FFB900"/></svg>
                        </a>
                        <button onclick="showQRLogin()" class="btn btn-outline-dark rounded-circle d-flex align-items-center justify-content-center" style="width:50px;height:50px;" title="Login with QR">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="5" height="5"/><rect x="16" y="3" width="5" height="5"/><rect x="3" y="16" width="5" height="5"/><rect x="16" y="16" width="5" height="5"/><line x1="8" y1="3" x2="8" y2="5"/><line x1="8" y1="19" x2="8" y2="21"/><line x1="19" y1="8" x2="21" y2="8"/><line x1="3" y1="8" x2="5" y2="8"/><line x1="19" y1="16" x2="21" y2="16"/><line x1="3" y1="16" x2="5" y2="16"/><line x1="8" y1="19" x2="10" y2="21"/><line x1="16" y1="3" x2="14" y2="5"/><line x1="8" y1="3" x2="6" y2="5"/><line x1="16" y1="21" x2="14" y2="19"/><line x1="3" y1="5" x2="5" y2="3"/></svg>
                        </button>
                    </div>
                    <p class="text-muted small text-center mb-3 px-2" style="font-size:0.75rem;line-height:1.3;">
                        By logging in, you agree to
                        <a href="tos.html" class="text-primary text-decoration-none fw-medium">Postquily's Terms, Conditions, and Policies</a>
                        and
                        <a href="pp.html" class="text-primary text-decoration-none fw-medium">Postquily's Privacy Policy</a>.
                    </p>
                    <div id="qrLoginView" style="display:none;">
                        <div class="text-center mb-3">
                            <button class="btn btn-sm btn-outline-secondary rounded-pill" onclick="hideQRLogin()"><i class="bi bi-arrow-left"></i> Back</button>
                        </div>
                        <div class="text-center mb-3">
                            <p class="fw-bold mb-1">Scan this QR Code</p>
                            <small class="text-muted">Open Postquily on your phone and scan from Settings > Perangkat</small>
                        </div>
                        <div class="text-center mb-3">
                            <div id="qrCodeContainer" class="d-inline-block p-3 bg-white border rounded-4"></div>
                        </div>
                        <div id="qrLoginStatus" class="text-center small text-muted">
                            <div class="spinner-border spinner-border-sm me-1" role="status"></div>
                            Waiting for scan...
                        </div>
                        <div id="qrLoginSuccess" class="text-center" style="display:none;">
                            <div class="text-success fw-bold mb-2"><i class="bi bi-check-circle-fill fs-1"></i></div>
                            <p class="text-success fw-bold">Scan successful! Logging in...</p>
                        </div>
                        <div id="qrLoginExpired" class="text-center" style="display:none;">
                            <div class="text-danger fw-bold mb-2"><i class="bi bi-x-circle-fill fs-1"></i></div>
                            <p class="text-danger fw-bold">QR code expired</p>
                            <button class="btn btn-primary btn-sm rounded-pill" onclick="showQRLogin()">Generate New QR</button>
                        </div>
                    </div>
                    <div id="qrLoginDefault">
                        <div class="text-center text-muted small mb-3">or</div>
                        <form method="POST">
                            <?= csrfField() ?>
                            <div class="mb-3"><input type="text" name="username" class="form-control py-3 border-1 bg-light" placeholder="Username" required></div>
                            <div class="mb-2"><input type="password" name="password" class="form-control py-3 border-1 bg-light" placeholder="Password" required></div>
                            <div class="text-end mb-3">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" onclick="showResetPassword()">Forgot the password?</button>
                            </div>
                            <button name="login" class="btn btn-primary w-100 py-3 rounded-pill fw-bold">Sign In</button>
                        </form>
                    </div>
                </div>
                <div class="tab-pane fade <?= (isset($_POST['register']) && isset($error_msg)) ? 'show active' : '' ?>" id="reg">
                    <!-- Registration Timeline Stepper -->
                    <div class="reg-timeline-container">
                        <div class="reg-timeline-track">
                            <div class="reg-timeline-bar" id="regTimelineBar" style="width: 0%;"></div>
                        </div>
                        <div class="reg-timeline-steps">
                            <div class="reg-timeline-step active" id="regStepNode1" onclick="regTimelineGo(1)" role="button" tabindex="0" title="Langkah 1: Akun">
                                <div class="reg-step-circle">
                                    <span class="reg-step-number">1</span>
                                    <i class="bi bi-check-lg reg-step-check"></i>
                                </div>
                                <span class="reg-step-title">Akun</span>
                            </div>
                            <div class="reg-timeline-step" id="regStepNode2" onclick="regTimelineGo(2)" role="button" tabindex="0" title="Langkah 2: Keamanan">
                                <div class="reg-step-circle">
                                    <span class="reg-step-number">2</span>
                                    <i class="bi bi-check-lg reg-step-check"></i>
                                </div>
                                <span class="reg-step-title">Keamanan</span>
                            </div>
                            <div class="reg-timeline-step" id="regStepNode3" onclick="regTimelineGo(3)" role="button" tabindex="0" title="Langkah 3: Verifikasi">
                                <div class="reg-step-circle">
                                    <span class="reg-step-number">3</span>
                                    <i class="bi bi-check-lg reg-step-check"></i>
                                </div>
                                <span class="reg-step-title">Verifikasi</span>
                            </div>
                        </div>
                    </div>

                    <form method="POST" id="regMainForm" novalidate>
                        <?= csrfField() ?>

                        <!-- STEP 1: Akun (Username & Email) -->
                        <div class="reg-step-pane active" id="regPane1">
                            <div class="text-start mb-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold">Langkah 1/3</span>
                                    <span class="text-muted small">Data Akun</span>
                                </div>
                                <h5 class="fw-bold mt-2 mb-1">Mulai Akun Baru</h5>
                                <p class="text-muted small mb-0">Tentukan nama pengguna dan alamat email aktif kamu.</p>
                            </div>

                            <div class="mb-3 text-start">
                                <label class="form-label small fw-bold text-muted mb-1" for="regUsername">Username <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-1 text-muted"><i class="bi bi-at"></i></span>
                                    <input type="text" name="username" id="regUsername" class="form-control py-3 border-1 bg-light" placeholder="username" maxlength="10" autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                                </div>
                                <div class="form-text small text-muted" style="font-size:0.75rem;">Maksimal 10 karakter (huruf, angka, atau underscore).</div>
                            </div>

                            <div class="mb-3 text-start">
                                <label class="form-label small fw-bold text-muted mb-1" for="regEmail">Email <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-1 text-muted"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" id="regEmail" class="form-control py-3 border-1 bg-light" placeholder="nama@email.com" autocomplete="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                </div>
                                <div class="form-text small text-muted" style="font-size:0.75rem;">Email aktif untuk konfirmasi &amp; keamanan akun.</div>
                            </div>

                            <div id="regError1" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-2 mb-0 d-none text-start"></div>

                            <div class="mt-4">
                                <button type="button" class="btn btn-primary w-100 py-3 rounded-pill fw-bold d-flex align-items-center justify-content-center gap-2" onclick="regNextStep(1)">
                                    <span>Lanjutkan ke Keamanan</span>
                                    <i class="bi bi-arrow-right"></i>
                                </button>
                            </div>
                        </div>

                        <!-- STEP 2: Keamanan (Password & Tahun Lahir) -->
                        <div class="reg-step-pane" id="regPane2">
                            <div class="text-start mb-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold">Langkah 2/3</span>
                                    <span class="text-muted small">Proteksi &amp; Usia</span>
                                </div>
                                <h5 class="fw-bold mt-2 mb-1">Keamanan &amp; Tanggal Lahir</h5>
                                <p class="text-muted small mb-0">Buat kata sandi yang aman dan tentukan tahun kelahiranmu.</p>
                            </div>

                            <div class="mb-3 text-start">
                                <label class="form-label small fw-bold text-muted mb-1" for="regPassword">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-1 text-muted"><i class="bi bi-lock"></i></span>
                                    <input type="password" name="password" id="regPassword" class="form-control py-3 border-1 bg-light" placeholder="Minimal 6 karakter" autocomplete="new-password">
                                    <button type="button" class="btn btn-light border-1 text-muted" onclick="toggleRegPasswordVisibility()" style="border-left:none;" title="Lihat password">
                                        <i class="bi bi-eye" id="regPwToggleIcon"></i>
                                    </button>
                                </div>
                                <div class="form-text small text-muted" style="font-size:0.75rem;">Minimal 6 karakter kata sandi.</div>
                            </div>

                            <div class="mb-3 text-start">
                                <label class="form-label small fw-bold text-muted mb-1" for="regDob">Tahun Lahir <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-1 text-muted"><i class="bi bi-calendar-event"></i></span>
                                    <select name="date_of_birth" id="regDob" class="form-select py-3 border-1 bg-light">
                                        <option value="" selected disabled>Pilih Tahun Lahir (1989-2026)</option>
                                        <?php for($y = 2026; $y >= 1989; $y--): ?>
                                        <option value="<?= $y ?>" <?= (isset($_POST['date_of_birth']) && (string)$_POST['date_of_birth'] === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="form-text small text-muted" style="font-size:0.75rem;">Digunakan untuk fitur perlindungan usia (Kids Safe).</div>
                            </div>

                            <div id="regError2" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-2 mb-0 d-none text-start"></div>

                            <div class="mt-4 d-flex gap-2">
                                <button type="button" class="btn btn-light rounded-pill py-3 px-4 fw-bold text-muted" onclick="regPrevStep(2)">
                                    <i class="bi bi-arrow-left me-1"></i> Kembali
                                </button>
                                <button type="button" class="btn btn-primary flex-fill rounded-pill py-3 fw-bold d-flex align-items-center justify-content-center gap-2" onclick="regNextStep(2)">
                                    <span>Lanjutkan ke Verifikasi</span>
                                    <i class="bi bi-arrow-right"></i>
                                </button>
                            </div>
                        </div>

                        <!-- STEP 3: Verifikasi & Selesai -->
                        <div class="reg-step-pane" id="regPane3">
                            <div class="text-start mb-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold">Langkah 3/3</span>
                                    <span class="text-muted small">Tahap Akhir</span>
                                </div>
                                <h5 class="fw-bold mt-2 mb-1">Verifikasi &amp; Konfirmasi</h5>
                                <p class="text-muted small mb-0">Pilih metode verifikasi untuk menyelesaikan pendaftaran.</p>
                            </div>

                            <!-- Ringkasan Info Akun -->
                            <div class="p-3 mb-3 bg-light rounded-4 border text-start">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="text-muted small"><i class="bi bi-person me-1"></i>Username:</span>
                                    <span class="fw-bold text-dark small" id="regSummaryUsername">@...</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="text-muted small"><i class="bi bi-envelope me-1"></i>Email:</span>
                                    <span class="fw-bold text-dark small text-truncate" style="max-width:210px;" id="regSummaryEmail">...</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between">
                                    <span class="text-muted small"><i class="bi bi-calendar3 me-1"></i>Tahun Lahir:</span>
                                    <span class="fw-bold text-dark small" id="regSummaryDob">-</span>
                                </div>
                            </div>

                            <!-- Pilihan Metode Verifikasi -->
                            <div class="mb-3 p-3 bg-light rounded-4 border text-start">
                                <label class="form-label small fw-bold text-muted d-block mb-2">Metode Verifikasi Akun:</label>
                                <div class="d-flex gap-2">
                                    <div class="form-check flex-fill p-2 bg-white rounded-3 border">
                                        <input class="form-check-input ms-0 me-2" type="radio" name="verification_method" id="verifEmailOpt" value="email" checked onchange="toggleRegVerifMethod('email')">
                                        <label class="form-check-label fw-semibold small" for="verifEmailOpt" style="cursor:pointer;">
                                            <i class="bi bi-envelope-fill text-primary me-1"></i> Email
                                        </label>
                                    </div>
                                    <div class="form-check flex-fill p-2 bg-white rounded-3 border">
                                        <input class="form-check-input ms-0 me-2" type="radio" name="verification_method" id="verifWaOpt" value="whatsapp" onchange="toggleRegVerifMethod('whatsapp')">
                                        <label class="form-check-label fw-semibold small" for="verifWaOpt" style="cursor:pointer;">
                                            <i class="bi bi-whatsapp text-success me-1"></i> WhatsApp
                                        </label>
                                    </div>
                                </div>

                                <!-- Input khusus WhatsApp -->
                                <div id="waRegFields" class="d-none mt-3">
                                    <label class="form-label small fw-bold text-muted mb-1">Nomor WhatsApp &amp; Kode OTP:</label>
                                    <div class="input-group mb-2">
                                        <input type="tel" name="phone_number" id="regPhoneInput" class="form-control bg-white" placeholder="Contoh: 085183686282">
                                        <button type="button" class="btn btn-success fw-bold px-3 btn-sm" id="btnSendWaOtp" onclick="requestRegWaOtp()">
                                            <i class="bi bi-send me-1"></i> Kirim OTP
                                        </button>
                                    </div>
                                    <div class="mb-1">
                                        <input type="text" name="whatsapp_otp" id="regWaOtpInput" class="form-control bg-white" placeholder="Masukkan 6 digit kode OTP WA" maxlength="6" pattern="[0-9]{6}" inputmode="numeric">
                                    </div>
                                    <div id="waOtpFeedback" class="small d-none"></div>
                                </div>
                            </div>

                            <!-- Captcha -->
                            <div class="mb-3 d-flex justify-content-center">
                                <div class="h-captcha" data-sitekey="<?= htmlspecialchars(defined('HCAPTCHA_SITE_KEY') ? HCAPTCHA_SITE_KEY : 'c8281cea-6f2c-42c0-886a-2950cb44789a') ?>"></div>
                            </div>

                            <div id="regError3" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-2 mb-0 d-none text-start"></div>

                            <div class="mt-4 d-flex gap-2">
                                <button type="button" class="btn btn-light rounded-pill py-3 px-4 fw-bold text-muted" onclick="regPrevStep(3)">
                                    <i class="bi bi-arrow-left me-1"></i> Kembali
                                </button>
                                <button type="submit" name="register" id="btnRegSubmit" class="btn btn-primary flex-fill py-3 rounded-pill fw-bold">
                                    <i class="bi bi-check-circle-fill me-1"></i> Buat Akun
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            </div>

            <div id="resetPasswordView" style="display:none;">
                <div class="onboard-steps d-flex justify-content-center align-items-center mb-4 gap-2">
                    <div class="step-indicator active" data-step="1">
                        <span class="step-num">1</span>
                        <span class="step-label d-none d-md-inline">Email</span>
                    </div>
                    <div class="step-line"></div>
                    <div class="step-indicator" data-step="2">
                        <span class="step-num">2</span>
                        <span class="step-label d-none d-md-inline">Kode</span>
                    </div>
                    <div class="step-line"></div>
                    <div class="step-indicator" data-step="3">
                        <span class="step-num">3</span>
                        <span class="step-label d-none d-md-inline">Password</span>
                    </div>
                </div>

                <div class="reset-step active" id="resetStep1">
                    <p class="text-muted small text-center mb-3">Masukkan email terdaftar, kami akan mengirim kode verifikasi untuk mereset password.</p>
                    <input type="email" id="resetEmail" class="form-control py-3 border-1 bg-light mb-3" placeholder="Email" autocomplete="email" required>
                    <button type="button" class="btn btn-primary w-100 py-3 rounded-pill fw-bold" id="resetSendBtn" onclick="resetRequestCode()">Kirim Kode</button>
                    <div id="resetMsg1" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-3 mb-0" style="display:none;"></div>
                </div>

                <div class="reset-step" id="resetStep2">
                    <p class="text-muted small text-center mb-3">Masukkan kode 6 digit yang dikirim ke <strong class="text-dark" id="resetEmailHint"></strong>.</p>
                    <input type="text" id="resetCode" class="form-control text-center py-3 border-1 bg-light fw-bold mb-3" placeholder="000000" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" style="font-size:1.5rem;letter-spacing:10px;" required>
                    <button type="button" class="btn btn-primary w-100 py-3 rounded-pill fw-bold" onclick="resetVerifyCode()">Verifikasi Kode</button>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="resetGoStep(1)"><i class="bi bi-arrow-left"></i> Ubah email</button>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="resetRequestCode(true)">Kirim ulang kode</button>
                    </div>
                    <div id="resetMsg2" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-3 mb-0" style="display:none;"></div>
                </div>

                <div class="reset-step" id="resetStep3">
                    <p class="text-muted small text-center mb-3">Buat password baru untuk akun kamu.</p>
                    <input type="password" id="resetPassword" class="form-control py-3 border-1 bg-light mb-2" placeholder="Password baru (min 6 karakter)" autocomplete="new-password" required>
                    <input type="password" id="resetPasswordConfirm" class="form-control py-3 border-1 bg-light mb-3" placeholder="Ulangi password baru" autocomplete="new-password" required>
                    <button type="button" class="btn btn-primary w-100 py-3 rounded-pill fw-bold" onclick="resetSavePassword()">Ganti Password</button>
                    <div id="resetMsg3" class="alert alert-danger border-0 rounded-3 py-2 px-3 small mt-3 mb-0" style="display:none;"></div>
                </div>

                <div id="resetSuccessView" class="text-center" style="display:none;">
                    <div class="reset-success-icon mb-3"><i class="bi bi-check-lg"></i></div>
                    <h5 class="fw-bold mb-2">Password Berhasil Diganti!</h5>
                    <p class="text-muted small mb-3" id="resetSuccessMsg"></p>
                </div>

                <div class="mt-3">
                    <button type="button" class="btn btn-light w-100 py-3 rounded-pill fw-bold" onclick="hideResetPassword()">
                        <i class="bi bi-arrow-left"></i> Kembali ke Login
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (isset($_SESSION['show_verify_popup']) && $_SESSION['show_verify_popup']): ?>
<?php
    $verifyEmail = $_SESSION['verify_email'] ?? '';
    unset($_SESSION['show_verify_popup']);
    unset($_SESSION['verify_email']);
?>
<div class="modal fade" id="verifyEmailModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg">
            <div class="text-center">
                <div style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,#0d6efd,#0056b3);display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
                    <i class="bi bi-envelope-check-fill text-white" style="font-size:2rem;"></i>
                </div>
                <h4 class="fw-bold mb-2">Cek Email Kamu!</h4>
                <p class="text-muted small mb-1">Kami sudah mengirim link verifikasi ke:</p>
                <p class="fw-bold mb-3" style="color:#0d6efd;font-size:0.95rem;"><?= htmlspecialchars($verifyEmail) ?></p>
                <p class="text-muted small mb-4" style="line-height:1.5;">Buka inbox email kamu dan klik link verifikasi untuk mengaktifkan akun sebelum login.</p>
                <button type="button" class="btn btn-primary w-100 py-3 rounded-pill fw-bold" data-bs-dismiss="modal">
                    <i class="bi bi-check-lg me-1"></i> Mengerti
                </button>
            </div>
        </div>
    </div>
</div>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
document.addEventListener('DOMContentLoaded', function() {
    var vm = new bootstrap.Modal(document.getElementById('verifyEmailModal'));
    vm.show();
});
</script>
<?php endif; ?>

<?php if (isset($_GET['otp_pending'])): ?>
<div class="modal fade" id="otpModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg">
            <div class="text-center mb-4">
                <div style="width:70px;height:70px;border-radius:50%;background:linear-gradient(135deg,#0d6efd,#0056b3);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-shield-lock-fill text-white" style="font-size:1.8rem;"></i>
                </div>
                <h4 class="fw-bold mb-1">Email Verification</h4>
                <p class="text-muted small mb-0">Kode OTP sudah dikirim ke email kamu.<br>Masukkan 6 digit kode di bawah ini.</p>
                <p class="text-muted small mt-1" style="font-size:0.75rem;" id="otpEmailHint">@<?= htmlspecialchars($_SESSION['pending_otp_username'] ?? '') ?> &bull; exp 5 menit</p>
            </div>
            <?php if (isset($_GET['otp_error'])): ?>
            <div class="alert alert-danger border-0 rounded-3 py-2 px-3 small mb-3">
                <i class="bi bi-exclamation-circle-fill me-1"></i><?= htmlspecialchars($_GET['otp_error']) ?>
            </div>
            <?php endif; ?>
            <form method="POST" action="<?= $root_path ?>api/login_otp.php">
                <?= csrfField() ?>
                <div class="mb-3">
                    <input type="text" name="otp_code" class="form-control text-center py-3 border-1 bg-light fw-bold" placeholder="000000" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required autofocus id="otpInput"
                        style="font-size:1.6rem;letter-spacing:12px;">
                </div>
                <button type="submit" class="btn btn-primary w-100 py-3 rounded-pill fw-bold mb-3">Verifikasi</button>
            </form>
            <div class="text-center">
                <small class="text-muted">Tidak menerima kode? <a href="<?= $root_path ?>index.php" class="text-primary fw-bold text-decoration-none">Login ulang</a></small>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (isset($_GET['otp_pending'])): ?>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
document.addEventListener('DOMContentLoaded', function() {
    var otpModal = new bootstrap.Modal(document.getElementById('otpModal'));
    otpModal.show();
    document.getElementById('otpInput')?.focus();
});
</script>
<?php endif; ?>

<div class="modal fade" id="searchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-3">
            <form method="GET" action="<?= $root_path ?>search/">
                <input type="text" name="q" class="form-control bg-light border-0 rounded-pill py-2 mb-3" placeholder="Search posts or users..." required>
                <div class="d-flex gap-3 px-2 mb-3">
                    <div class="form-check"><input class="form-check-input" type="radio" name="type" value="posts" checked> Posts</div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="type" value="users"> Users</div>
                </div>
                <button class="btn btn-primary w-100 rounded-pill py-2 fw-bold">Search Now</button>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="dobModal" data-bs-backdrop="static" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg bg-white">
            <div class="text-center mb-4">
                <i class="bi bi-calendar-event display-4 text-dark"></i>
                <h4 class="fw-bold mt-2 text-dark">Update Date of Birth</h4>
                <p class="text-muted small mb-0">Please provide your year of birth to continue</p>
            </div>
            <form id="dobForm">
                <div class="mb-3">
                    <select id="dobYear" class="form-select py-3 border-1 bg-light text-dark" required>
                        <option value="" selected disabled>Select Year (1989-2026)</option>
                        <?php for($y = 2026; $y >= 1989; $y--): ?>
                        <option value="<?= $y ?>"><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-3 rounded-pill fw-bold">Save</button>
            </form>
        </div>
    </div>
</div>

<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
document.getElementById('dobForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const dob = document.getElementById('dobYear').value;
    if (!dob) return;
    const csrf = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');
    const body = new URLSearchParams({ dob: dob, csrf_token: csrf });
    fetch((window.API_PATH || '<?= addslashes($api_path) ?>') + 'update_dob.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrf },
        body: body
    }).then(() => {
        localStorage.setItem('dob_updated', '1');
        bootstrap.Modal.getInstance(document.getElementById('dobModal')).hide();
    });
});
</script>

<div class="modal fade" id="kidsModal" data-bs-backdrop="static" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg bg-white text-center">
            <div class="mb-3">
                <img src="<?= $root_path ?>logo.png" alt="Postquily" style="width:100px;height:100px;object-fit:contain;opacity:.75;">
            </div>
            <h5 class="fw-bold text-dark mb-3">KIDS Group</h5>
            <p class="text-muted mb-4">You are currently in the KIDS group, do you want to continue?</p>
            <div class="d-flex gap-2 justify-content-center">
                <button id="kidsApprove" class="btn btn-primary rounded-pill px-4 fw-bold">Approve</button>
                <button id="kidsCancel" class="btn btn-danger rounded-pill px-4 fw-bold">Cancel</button>
            </div>
        </div>
    </div>
</div>

<?php
$footerPerks = isset($_SESSION['user_id']) && function_exists('getUserTierPerks')
    ? getUserTierPerks($db, (int)$_SESSION['user_id'])
    : ['tier' => 'free', 'post_char_limit' => 500, 'thread_max_parts' => 3, 'draft_limit' => 0, 'allow_schedule' => false, 'max_post_images' => 1, 'poll_max_options' => 2, 'poll_max_days' => 1];
$fCharLim = (int)($footerPerks['post_char_limit'] ?? 500);
$fMaxImgs = (int)($footerPerks['max_post_images'] ?? 1);
$fMaxPollOpts = (int)($footerPerks['poll_max_options'] ?? 2);
$fMaxPollDays = (int)($footerPerks['poll_max_days'] ?? 1);
$fThreadMax = (int)($footerPerks['thread_max_parts'] ?? 3);
?>
<div class="modal fade" id="postModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-5 p-4">
            <h5 class="fw-bold mb-3">Create Post</h5>
            <form method="POST" action="<?= $root_path ?>index.php" enctype="multipart/form-data" id="mobilePostForm">
                <?= csrfField() ?>
                <textarea name="content" class="form-control border-1 bg-light rounded-4 mb-1 js-post-char-input" data-counter-target="mobileCharCount" maxlength="<?= $fCharLim ?>" rows="4" placeholder="What's happening? Use #hashtag or @mention"></textarea>
                <div class="d-flex justify-content-between align-items-center mb-2 px-1" style="font-size:.72rem;">
                    <span class="text-muted">Maks <?= number_format($fCharLim) ?> karakter · <?= $fMaxImgs ?> gambar</span>
                    <span class="text-muted fw-semibold" id="mobileCharCount">0 / <?= number_format($fCharLim) ?></span>
                </div>
                <div id="mobileThreadParts" class="d-flex flex-column gap-2 mb-2"></div>
                <div class="mb-3">
                    <input type="file" name="post_images[]" class="form-control border-1 bg-light rounded-3 mb-2" accept="image/jpeg,image/png,image/gif,image/webp" <?= $fMaxImgs > 1 ? 'multiple' : '' ?> style="display:none;" id="mobileImageInput" onchange="previewSelectedPostImages(this, 'mobileImageName', <?= $fMaxImgs ?>)">
                    <div class="small text-muted mb-1" id="mobileImageName"></div>
                    <input type="hidden" name="image_url" id="mobileImageUrl" value="">
                    <input type="hidden" name="place_slug" id="mobilePlaceSlug" value="">
                    <input type="hidden" name="sticker_path" id="mobileStickerPath" value="">
                    <div id="mobilePlacePreview" style="display:none;"></div>
                    <div id="mobilePollPreview" style="display:none;"></div>
                    <div id="mobileStickerPreview" class="mt-2 position-relative d-none"></div>
                </div>
                <?php if (!empty($footerPerks['allow_schedule'])): ?>
                <div class="mb-2">
                    <label class="form-label small fw-semibold text-muted mb-1" for="mobileScheduledAt"><i class="bi bi-clock me-1"></i>Jadwalkan (opsional, Super)</label>
                    <input type="datetime-local" name="scheduled_at" id="mobileScheduledAt" class="form-control form-control-sm rounded-3">
                </div>
                <?php endif; ?>
                <div class="d-flex gap-2 mb-3 align-items-center flex-wrap">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle" onclick="document.getElementById('mobileImageInput').click()" title="Add Image (maks <?= $fMaxImgs ?>)" style="width:38px;height:38px;"><i class="bi bi-image"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle" onclick="attachStickerToPostForm('mobileStickerPreview','mobileStickerPath')" title="Tambah Stiker" style="width:38px;height:38px;"><i class="bi bi-gem"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle" onclick="openPollModal('mobilePostForm')" title="Add Poll" style="width:38px;height:38px;"><i class="bi bi-bar-chart-fill"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle" onclick="openPlacePickerModal('mobilePostForm')" title="Share Lokasi Makan" style="width:38px;height:38px;"><i class="bi bi-geo-alt-fill"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2 ms-auto" onclick="addThreadPartRow('mobileThreadParts', <?= $fThreadMax ?>, <?= $fCharLim ?>)" style="font-size:.75rem;"><i class="bi bi-plus-lg"></i> Utas (<?= $fThreadMax === 0 ? 'Unlim' : ('maks ' . $fThreadMax) ?>)</button>
                </div>
                <div class="d-flex gap-2">
                    <?php if ((int)($footerPerks['draft_limit'] ?? 0) !== 0): ?>
                    <button type="submit" name="save_draft" value="1" class="btn btn-outline-secondary py-3 rounded-pill fw-semibold px-3">Draft</button>
                    <?php endif; ?>
                    <button name="create_post" class="btn btn-primary flex-fill py-3 rounded-pill fw-bold">Post</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Shared Sticker Picker & Upload Modal -->
<div class="modal fade" id="pqStickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div>
                    <h5 class="fw-bold mb-0"><i class="bi bi-gem text-warning me-2"></i>Stiker Saya</h5>
                    <div class="small text-muted" id="pqStickerQuotaLabel">Memuat kuota...</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div id="pqStickerGrid" class="d-grid gap-2 my-3" style="grid-template-columns:repeat(4,1fr);max-height:240px;overflow-y:auto;"></div>
            <div class="border-top pt-3 mt-1">
                <div class="small fw-bold mb-2">Upload Stiker GIF Baru</div>
                <div class="d-flex gap-2 align-items-center mb-2">
                    <input type="file" id="pqStickerUploadFile" class="form-control form-control-sm" accept="image/gif,.gif">
                </div>
                <div class="d-flex gap-2">
                    <input type="text" id="pqStickerUploadName" class="form-control form-control-sm" placeholder="Nama stiker (opsional)">
                    <button type="button" class="btn btn-dark btn-sm rounded-pill px-3 flex-shrink-0" id="pqStickerUploadBtn" onclick="uploadPqStickerFromModal()">Upload</button>
                </div>
                <div class="form-text small">Maks 1 MB · Khusus file GIF (.gif)</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="placePickerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-geo-alt-fill text-warning me-2"></i>Share Lokasi Makan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="input-group mb-3">
                <span class="input-group-text bg-light border-0 rounded-start-pill ps-3"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="placePickerSearch" class="form-control bg-light border-0 rounded-end-pill" placeholder="Cari restoran / burjo LamanKita..." autocomplete="off">
            </div>
            <div id="placePickerList" style="max-height: 340px; overflow-y: auto;">
                <div class="text-center text-muted small py-4">Memuat daftar tempat makan...</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="pollModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 border-0 shadow-lg">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-2"></i>Create Poll</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-semibold text-muted">Options (2–<?= $fMaxPollOpts ?>)</span>
                <span class="small text-muted" id="pollOptionCountLabel">2 / <?= $fMaxPollOpts ?></span>
            </div>
            <div id="pollOptionsList" class="mb-2 d-flex flex-column gap-2" style="max-height:280px;overflow-y:auto;"></div>
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill w-100 mb-3 fw-semibold" id="addPollOptionBtn" onclick="addPollOptionRow('')">
                <i class="bi bi-plus-lg me-1"></i>Tambah Opsi
            </button>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold text-muted" for="pollDurationDays">Durasi Polling</label>
                    <select id="pollDurationDays" class="form-select form-select-sm rounded-3">
                        <option value="1" selected>1 Hari</option>
                        <?php if ($fMaxPollDays >= 3): ?><option value="3">3 Hari</option><?php endif; ?>
                        <?php if ($fMaxPollDays >= 7): ?><option value="7">7 Hari</option><?php endif; ?>
                        <?php if ($fMaxPollDays >= 14): ?><option value="14">14 Hari</option><?php endif; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold text-muted" for="pollBarColor">Bar Color</label>
                    <div class="d-flex align-items-center gap-2">
                        <input type="color" class="form-control form-control-color rounded-3" id="pollBarColor" value="#0d6efd" style="width:52px;height:36px;cursor:pointer;">
                        <span class="text-muted small" id="pollColorLabel">#0d6efd</span>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-light rounded-pill flex-fill fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary rounded-pill flex-fill fw-bold" onclick="confirmPoll()">Add Poll</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="vStory" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-0 rounded-5 overflow-hidden">
            <div class="position-absolute top-0 w-100 p-3 d-flex justify-content-between align-items-center z-3">
                <span class="text-white fw-bold" id="stUser"></span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <img id="stImg" src="" class="w-100" style="max-height:80vh;object-fit:contain;">
        </div>
    </div>
</div>

<div class="modal fade" id="addStory" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-5 p-4">
            <h5 class="fw-bold mb-3">Share Story</h5>
            <form method="POST" action="<?= $root_path ?>/" enctype="multipart/form-data">
                <?= csrfField() ?>
                <div class="mb-3">
                    <label class="form-label small text-muted">Story Image (max 10MB, GIF for premium only)</label>
                    <input type="file" name="story_image" class="form-control border-1 bg-light rounded-3" accept="image/jpeg,image/png,image/gif,image/webp" required>
                </div>
                <button name="create_story" class="btn btn-primary w-100 py-3 rounded-pill fw-bold">Send Story</button>
            </form>
        </div>
    </div>
</div>

<?php if (isset($_SESSION['user_id'])): ?>
<!-- Onboarding 3-Step Wizard -->
<div class="modal fade" id="onboardModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-5 p-4" style="background:#ffffff;">

            <!-- Step indicators -->
            <div class="onboard-steps d-flex justify-content-center align-items-center mb-4 gap-2">
                <div class="step-indicator active" data-step="1">
                    <span class="step-num">1</span>
                    <span class="step-label d-none d-md-inline">Bahasa</span>
                </div>
                <div class="step-line"></div>
                <div class="step-indicator" data-step="2">
                    <span class="step-num">2</span>
                    <span class="step-label d-none d-md-inline">Hobi</span>
                </div>
                <div class="step-line"></div>
                <div class="step-indicator" data-step="3">
                    <span class="step-num">3</span>
                    <span class="step-label d-none d-md-inline">Pekerjaan</span>
                </div>
            </div>

            <form method="POST" action="<?= $root_path ?>api/onboard.php" id="onboardForm">
                <?= csrfField() ?>

                <!-- STEP 1: Language -->
                <div class="onboard-step active" id="onboardStep1">
                    <div class="text-center mb-4">
                        <h5 class="fw-bold mb-1">Pilih Bahasa / Choose Language</h5>
                        <p class="text-muted small">Pilih bahasa favoritmu / Choose your preferred language</p>
                    </div>
                    <div class="row g-3 justify-content-center">
                        <div class="col-6 col-md-4">
                            <label class="onboard-lang-card d-flex flex-column align-items-center p-4 rounded-4 border-2 cursor-pointer" style="cursor:pointer;" data-lang="id">
                                <input type="radio" name="language" value="id" class="d-none" checked>
                                <span style="font-size:2.8rem;">🇮🇩</span>
                                <span class="fw-bold mt-2">Bahasa Indonesia</span>
                                <small class="text-muted">Indonesian</small>
                            </label>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="onboard-lang-card d-flex flex-column align-items-center p-4 rounded-4 border-2" style="cursor:pointer;" data-lang="en">
                                <input type="radio" name="language" value="en" class="d-none">
                                <span style="font-size:2.8rem;">🇬🇧</span>
                                <span class="fw-bold mt-2">English</span>
                                <small class="text-muted">Inggris</small>
                            </label>
                        </div>
                    </div>
                    <div class="mt-4 d-flex justify-content-end">
                        <button type="button" class="btn btn-primary rounded-pill px-4 py-2 fw-bold onboard-next" data-next="2">
                            Selanjutnya / Next →
                        </button>
                    </div>
                </div>

                <!-- STEP 2: Hobby -->
                <div class="onboard-step" id="onboardStep2">
                    <div class="text-center mb-4">
                        <h5 class="fw-bold mb-1">Apa hobimu? / What's your hobby?</h5>
                        <p class="text-muted small">Ceritakan tentang hobimu / Tell us about your hobbies</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small text-muted mb-1">Hobi / Hobby</label>
                        <input type="text" name="hobby" class="form-control border-0 bg-light rounded-4 py-3 px-3" placeholder="Contoh: membaca, desain, ngoding / e.g. reading, design, coding" id="onboardHobby">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small text-muted mb-1">Favorit / Favorite</label>
                        <input type="text" name="favorite" class="form-control border-0 bg-light rounded-4 py-3 px-3" placeholder="Contoh: teknologi, musik, bola / e.g. technology, music, football" id="onboardFav">
                    </div>
                    <div class="mt-4 d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4 py-2 fw-bold onboard-prev" data-prev="1">
                            ← Kembali / Back
                        </button>
                        <button type="button" class="btn btn-primary rounded-pill px-4 py-2 fw-bold onboard-next" data-next="3">
                            Selanjutnya / Next →
                        </button>
                    </div>
                </div>

                <!-- STEP 3: Pekerjaan / Occupation -->
                <div class="onboard-step" id="onboardStep3">
                    <div class="text-center mb-4">
                        <h5 class="fw-bold mb-1">Pekerjaanmu? / Your occupation?</h5>
                        <p class="text-muted small">Apa pekerjaan atau aktivitasmu? / What's your job or activity?</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small text-muted mb-1">Pekerjaan / Occupation</label>
                        <input type="text" name="pekerjaan" class="form-control border-0 bg-light rounded-4 py-3 px-3" placeholder="Contoh: programmer, desainer, guru / e.g. programmer, designer, teacher" id="onboardPekerjaan">
                    </div>

                    <?php
                    $sugOnb = null;
                    if (isset($db, $_SESSION['user_id'])) {
                        $uidOnb = (int)$_SESSION['user_id'];
                        $sugOnbStmt = $db->prepare("
                            SELECT u.id, u.username, u.avatar_url, u.role, COALESCE(u.ql_level, 1) as ql_level,
                                   (SELECT COUNT(*) FROM follows WHERE following_id=u.id) as fc
                            FROM users u
                            WHERE u.id != :uid
                            AND u.is_active = 1
                            AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = :uid)
                            ORDER BY fc DESC LIMIT 6
                        ");
                        $sugOnbStmt->bindValue(':uid', $uidOnb, SQLITE3_INTEGER);
                        $sugOnb = $sugOnbStmt->execute();
                    }
                    ?>
                    <?php if ($sugOnb): ?>
                    <div class="mt-2">
                        <label class="form-label small text-muted mb-2 d-block">Ikuti orang yang menarik / Follow interesting people</label>
                        <div class="row g-2">
                            <?php while ($s = $sugOnb->fetchArray(SQLITE3_ASSOC)): ?>
                            <div class="col-12 col-md-6">
                                <label class="border rounded-4 p-2 d-flex align-items-center gap-2 bg-white shadow-sm-sm" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input me-2" name="follow_ids[]" value="<?= (int)$s['id'] ?>">
                                    <?= getAvatarHtml($s['username'], $s['avatar_url'] ?? '', 32) ?>
                                    <div class="flex-grow-1 ms-1">
                                        <div class="d-flex align-items-center gap-1 flex-wrap">
                                            <span class="fw-semibold small">@<?= htmlspecialchars($s['username']) ?></span><?= getAdminCheckmarkHtml($s['role'] ?? 'user', 13, (int)($s['ql_level'] ?? 1)) ?>
                                        </div>
                                        <span class="text-muted small"><?= formatCompactCount((int)$s['fc']) ?> followers</span>
                                    </div>
                                </label>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="mt-4 d-flex justify-content-between align-items-center">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4 py-2 fw-bold onboard-prev" data-prev="2">
                            ← Kembali / Back
                        </button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 fw-bold">
                            Mulai! / Get Started 🚀
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Warning Modal -->
<div class="modal fade" id="warningModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 shadow-lg p-4" style="background:linear-gradient(135deg,#fff,#f8f9fa);">
            <div class="text-center mb-3">
                <i class="bi bi-shield-exclamation display-3 text-warning"></i>
            </div>
            <h4 class="fw-bold text-center mb-2">Peringatan</h4>
            <p class="text-muted text-center small mb-4" style="line-height:1.6;">
                Kami menggunakan jaringan iklan pihak ketiga untuk menghidupi server Postquily agar tetap hidup, kami sangat mohon maaf jika anda melihat iklan yang cukup menggangu dan tidak layak di tampilkan seperti Pinjol, Judol, Phising, dll. <strong>KAMI TIDAK BERTANGGUNG JAWAB ATAS IKLAN YANG DITAMPILKAN</strong>
            </p>
            <div class="d-grid gap-2">
                <a href="<?= $root_path ?>member/" class="btn btn-primary rounded-pill py-2 fw-bold">
                    <i class="bi bi-gem me-1"></i> Beli Membership
                </a>
                <a href="<?= $root_path ?>support/" class="btn btn-dark rounded-pill py-2 fw-bold">
                    <i class="bi bi-heart me-1"></i> Dukungan personal
                </a>
                <button type="button" class="btn btn-outline-secondary rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow" style="border-radius:20px;">
            <div class="modal-body text-center p-4">
                <div class="delete-alert-icon mb-3">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                </div>
                <p class="fw-bold mb-0" style="font-size:1.05rem;">Are you sure you want to delete this post?</p>
                <div class="d-flex gap-2 mt-4 justify-content-center">
                    <button type="button" class="delete-modal-btn btn-light" id="deleteConfirmNo" data-bs-dismiss="modal">No</button>
                    <button type="button" class="delete-modal-btn btn btn-danger" id="deleteConfirmYes">Yes</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editPostModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 p-4 shadow-lg">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-pencil-square me-2"></i>Edit Post</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <input type="hidden" id="editPostIdInput" value="0">
            <textarea id="editPostContentInput" class="form-control rounded-4 bg-light mb-2" rows="5" maxlength="<?= $fCharLim ?>"></textarea>
            <div class="text-end small text-muted mb-3">Maks <?= number_format($fCharLim) ?> karakter</div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-light rounded-pill flex-fill fw-semibold" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary rounded-pill flex-fill fw-bold" id="saveEditPostBtn" onclick="submitEditPost()">Simpan Edit</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="imageLightboxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-dark border-0 rounded-4 overflow-hidden position-relative">
            <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3 z-3" data-bs-dismiss="modal" aria-label="Close"></button>
            <img id="lightboxPreviewImg" src="" class="w-100" style="max-height:85vh;object-fit:contain;">
        </div>
    </div>
</div>

<div class="modal fade" id="errorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius:16px;">
            <div class="modal-body p-4 text-center">
                <div style="font-size:48px;margin-bottom:8px;">😕</div>
                <h5 class="fw-bold mb-1" style="color:#0d6efd;">Oops..Terjadi sesuatu yang tidak terduga</h5>
                <pre id="errorModalDetail" class="text-start mt-3 p-3 bg-light rounded-4" style="font-size:12px;color:#000;max-height:300px;overflow-y:auto;white-space:pre-wrap;word-break:break-all;border:1px solid #eee;"></pre>
                <button id="errorModalSendBtn" class="btn w-100 mt-3 rounded-pill fw-bold" style="background:#fff;color:#0d6efd;border:2px solid #0d6efd;" onclick="sendErrorReport()">
                    <i class="bi bi-envelope-fill"></i> Kirim Email
                </button>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/notyf@3/notyf.min.js"></script>
<?php if (!isset($_SESSION['user_id'])): ?>
<script src="https://js.hcaptcha.com/1/api.js" async defer></script>
<?php endif; ?>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
window.PQ_IS_LOGGED_IN = <?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>;
window.PQ_CURRENT_USER_ID = <?= isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 'null' ?>;
window.ROOT_PATH = <?= json_encode((string)$root_path, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.API_PATH = window.ROOT_PATH + 'api/';
window.PQ_IS_AD_FREE_USER = <?= (!empty($_SESSION['user_id']) && function_exists('isPremiumUser') && isPremiumUser($db, (int)$_SESSION['user_id'])) ? 'true' : 'false' ?>;
window.PQ_USER_PERKS = <?= json_encode($footerPerks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

window.toggleRegVerifMethod = function(method) {
    var waFields = document.getElementById('waRegFields');
    var phoneInp = document.getElementById('regPhoneInput');
    var otpInp = document.getElementById('regWaOtpInput');
    if (method === 'whatsapp') {
        if (waFields) waFields.classList.remove('d-none');
        if (phoneInp) phoneInp.required = true;
        if (otpInp) otpInp.required = true;
    } else {
        if (waFields) waFields.classList.add('d-none');
        if (phoneInp) { phoneInp.required = false; phoneInp.value = ''; }
        if (otpInp) { otpInp.required = false; otpInp.value = ''; }
    }
};

window.requestRegWaOtp = function() {
    var phoneInp = document.getElementById('regPhoneInput');
    var btn = document.getElementById('btnSendWaOtp');
    var fb = document.getElementById('waOtpFeedback');
    var phone = (phoneInp ? phoneInp.value : '').trim();
    var csrf = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');

    if (!phone || phone.length < 9) {
        if (fb) {
            fb.className = 'small text-danger mt-1';
            fb.textContent = 'Masukkan nomor WhatsApp yang valid terlebih dahulu.';
            fb.classList.remove('d-none');
        }
        return;
    }

    if (btn) btn.disabled = true;
    if (fb) {
        fb.className = 'small text-muted mt-1';
        fb.textContent = 'Mengirim kode OTP via WhatsApp...';
        fb.classList.remove('d-none');
    }

    var fd = new FormData();
    fd.append('phone', phone);
    fd.append('csrf_token', csrf);

    fetch((window.ROOT_PATH || '') + 'api/send_whatsapp_otp.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data && data.success) {
            if (fb) {
                fb.className = 'small text-success mt-1';
                fb.textContent = data.message || 'OTP berhasil dikirim ke nomor WhatsApp Anda!';
            }
            var countdown = 60;
            var timer = setInterval(function() {
                countdown--;
                if (btn) btn.textContent = 'Tunggu (' + countdown + 's)';
                if (countdown <= 0) {
                    clearInterval(timer);
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="bi bi-send me-1"></i> Kirim Ulang';
                    }
                }
            }, 1000);
        } else {
            if (btn) btn.disabled = false;
            if (fb) {
                fb.className = 'small text-danger mt-1';
                fb.textContent = (data && data.error) ? data.error : 'Gagal mengirim OTP.';
            }
        }
    })
    .catch(function() {
        if (btn) btn.disabled = false;
        if (fb) {
            fb.className = 'small text-danger mt-1';
            fb.textContent = 'Terjadi kesalahan jaringan atau bot WhatsApp belum aktif.';
        }
    });
};
</script>
<script src="<?= htmlspecialchars($root_path) ?>assets/js/postquily-core.js?v=<?= filemtime(ROOT . '/assets/js/postquily-core.js') ?>"></script>
<?php
$pqHasSessionBoot = isset($_GET['warned']) || isset($_GET['warn_comment'])
    || (!empty($_SESSION['needs_dob']))
    || (!empty($_SESSION['kids_pending']))
    || (isset($_SESSION['user_id']) && (!empty($_SESSION['show_onboarding']) || !empty($_SESSION['suspended'])));
if ($pqHasSessionBoot):
?>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
<?php if (isset($_GET['warned']) || isset($_GET['warn_comment'])): ?>
new bootstrap.Modal(document.getElementById('warnModal')).show();
<?php endif; ?>
<?php if (isset($_SESSION['needs_dob']) && $_SESSION['needs_dob']): ?>
<?php unset($_SESSION['needs_dob']); ?>
if (!localStorage.getItem('dob_updated')) {
    new bootstrap.Modal(document.getElementById('dobModal')).show();
}
<?php endif; ?>
<?php if (isset($_SESSION['kids_pending']) && $_SESSION['kids_pending']): ?>
<?php unset($_SESSION['kids_pending']); ?>
(function() {
    var kidsModal = new bootstrap.Modal(document.getElementById('kidsModal'));
    kidsModal.show();
    document.getElementById('kidsApprove').addEventListener('click', function() {
        var form = new FormData();
        form.append('action', 'approve');
        postApiForm('kids_action.php', form)
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) { kidsModal.hide(); }
            });
    });
    document.getElementById('kidsCancel').addEventListener('click', function() {
        var form = new FormData();
        form.append('action', 'cancel');
        postApiForm('kids_action.php', form)
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) { kidsModal.hide(); }
            });
    });
})();
<?php endif; ?>
<?php if (isset($_SESSION['user_id']) && !empty($_SESSION['show_onboarding'])): ?>
document.addEventListener('DOMContentLoaded', function () {
    var m = document.getElementById('onboardModal');
    if (m) { new bootstrap.Modal(m).show(); }
});
<?php $_SESSION['show_onboarding'] = null; unset($_SESSION['show_onboarding']); ?>
<?php endif; ?>
<?php if (isset($_SESSION['user_id']) && !empty($_SESSION['suspended'])): ?>
document.addEventListener('DOMContentLoaded', function () {
    var sm = document.getElementById('suspendedModal');
    if (sm) { new bootstrap.Modal(sm).show(); }
});
<?php unset($_SESSION['suspended']); ?>
<?php endif; ?>
</script>
<?php endif; ?>

<?php if (isset($error_msg) && (isset($_POST['register']) || isset($_POST['login']))): ?>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
document.addEventListener('DOMContentLoaded', function () {
    var am = document.getElementById('authModal');
    if (am) {
        bootstrap.Modal.getOrCreateInstance(am).show();
        <?php if (isset($_POST['register'])): ?>
        var regTab = document.querySelector('button[data-bs-target="#reg"]');
        if (regTab) {
            bootstrap.Tab.getOrCreateInstance(regTab).show();
        }
        <?php endif; ?>
    }
});
</script>
<?php endif; ?>

</body></html>
