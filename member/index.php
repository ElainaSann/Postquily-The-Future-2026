<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'member'; $page_title = 'Membership';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

require '../includes/header.php';
?>
<style>
.feed-center { max-width: none !important; }
.member-card { transition: transform .2s, box-shadow .2s; height: 100%; }
.member-card:hover { transform: translateY(-4px); box-shadow: 0 12px 40px rgba(0,0,0,.12) !important; }
.combo-section-wrap { max-width: 1000px; margin: 3rem auto 0; padding-top: 2.5rem; border-top: 1px solid #e9ecef; }
.combo-badge { font-size: .7rem; font-weight: 800; letter-spacing: .4px; padding: 5px 14px; border-radius: 0 0 12px 12px; display: inline-block; }
.combo-badge-plus { background: #0f172a; color: #ffffff; }
.combo-badge-heavy { background: #f97316; color: #ffffff; }
.combo-badge-superfans { background: #dc3545; color: #ffffff; }
.combo-btn-dark { background: #0f172a; border-color: #0f172a; color: #ffffff; }
.combo-btn-orange { background: #f97316; border-color: #f97316; color: #ffffff; }
.combo-btn-red { background: #dc3545; border-color: #dc3545; color: #ffffff; }
@media (min-width: 992px) {
  .member-card .card-body { padding: 1.75rem 1.35rem !important; }
}
</style>

<div class="p-4 text-center border-bottom bg-light">
    <h4 class="fw-bold mb-1 d-inline-flex align-items-center justify-content-center gap-2"><?= getQlDiamondSvg(20, 'purple') ?>Membership Postquily</h4>
    <p class="text-muted mb-0">Dukung Postquily dan dapatkan fitur eksklusif</p>
</div>

<div class="p-3 p-md-5">
    <div class="row g-4 justify-content-center" style="max-width:1200px;margin:0 auto;">
        <div class="col-12 col-sm-6 col-xl-3 d-flex">
            <div class="card border shadow-sm rounded-5 member-card w-100 bg-white">
                <div class="card-body p-4 text-center d-flex flex-column">
                    <div class="mb-3 d-flex justify-content-center">
                        <svg width="42" height="42" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                            <rect x="4" y="4" width="40" height="40" rx="14" fill="#f1f5f9"/>
                            <path d="M24 13L27.2 19.8L34.6 20.8L29.2 26L30.5 33.4L24 29.8L17.5 33.4L18.8 26L13.4 20.8L20.8 19.8L24 13Z" fill="#64748b" stroke="#475569" stroke-width="1.6" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <h5 class="fw-bold">Free</h5>
                    <p class="text-secondary fw-bold fs-4 mb-3">Rp0<span class="text-muted fs-6">/selamanya</span></p>
                    <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.86rem;max-width:255px;">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat stiker <strong>10/bulan</strong> &amp; GIF (Post)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>DM &amp; Public Chat <strong>360p</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Post hingga <strong>500 karakter</strong> &amp; Utas <strong>3 bagian</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Pin 1 post</strong> &amp; <strong>1 gambar</strong>/post</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Poll <strong>2 opsi / 1 hari</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Banner Profil (GIF OK)</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Keyword Mute maks 5 kata</strong></li>
                        <li class="mt-2 pt-2 border-top mb-1 small fw-bold text-uppercase text-muted" style="letter-spacing:.04em;">Manfaat Faksi (14 Fitur)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat <strong>1 Faksi</strong> (maks <strong>250 anggota</strong>; syarat Free: <strong>umur akun 1 bulan + QL Lv. 5</strong>) · Gabung <strong>3 Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>3 slot Officer/Role</strong> · <strong>2 Pin</strong> chat · <strong>2 Misi custom</strong>/mg</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Chat Faksi <strong>360p</strong> · Tag kode · <strong>Branding dasar</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analitik FCP <strong>3 hari</strong> · <strong>3 slot Trofi</strong> · Kosmetik standar (0 Shoutout / +0% QLE)</li>
                        <li class="mb-2"><i class="bi bi-dash-circle text-muted me-2"></i>Iklan tampil &amp; jeda cooldown standar</li>
                    </ul>
                    <div class="mt-auto">
                        <a href="../index.php" class="btn btn-outline-secondary rounded-pill w-100 fw-bold py-2">
                            Paket Default
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3 d-flex">
            <div class="card border-0 shadow-sm rounded-5 member-card w-100">
                <div class="card-body p-4 text-center d-flex flex-column">
                    <div class="mb-3"><i class="bi bi-star text-primary" style="font-size:2.5rem;"></i></div>
                    <h5 class="fw-bold">Basic</h5>
                    <p class="text-primary fw-bold fs-4 mb-3">Rp25.000<span class="text-muted fs-6">/bln</span></p>
                    <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.86rem;max-width:255px;">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Semua manfaat paket Free</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Hilangkan Iklan</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Dapat badge Basic</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat stiker <strong>30/bulan</strong> (Post &amp; DM)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Upload GIF (Post &amp; DM)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>DM gambar <strong>480p</strong> (Public Chat <strong>360p</strong>)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Post hingga <strong>1.000 karakter</strong> &amp; Utas <strong>6 bagian</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Edit post <strong>10 menit</strong> · Pin <strong>3 post</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>2 gambar</strong>/post · Poll <strong>4 opsi / 3 hari</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Warna aksen profil</strong>, Analytics Views, <strong>2 Folder Bookmark</strong>, <strong>20 Mute kata</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Bonus <strong>+10% QLE</strong> (Check-in <?= function_exists('getQlDiamondSvg') ? getQlDiamondSvg(13, 'blue') : '' ?> Berlian Biru &amp; Quest)</li>
                        <li class="mt-2 pt-2 border-top mb-1 small fw-bold text-uppercase text-muted" style="letter-spacing:.04em;">Manfaat Faksi (14 Fitur)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat <strong>3 Faksi</strong> (maks <strong>1.000 anggota</strong>) · Gabung <strong>5 Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>10 slot Officer/Role</strong> · <strong>5 Pin</strong> chat · <strong>5 Misi custom</strong>/mg</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Chat Faksi <strong>480p</strong> · <strong>Tag &amp; Custom Emblem</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analitik <strong>7 hari</strong> · <strong>1 Shoutout</strong>/mg · <strong>6 Trofi</strong> · Kosmetik Accent · <strong>+15% QLE Menang</strong></li>
                    </ul>
                    <div class="mt-auto">
                        <button type="button" class="btn btn-primary rounded-pill w-100 fw-bold py-2" onclick="openMemberOrderModal('basic')">
                            <i class="bi bi-whatsapp me-1"></i> Hubungi Owner
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3 d-flex">
            <div class="card border-0 shadow-sm rounded-5 member-card w-100 position-relative overflow-hidden">
                <div class="position-absolute top-0 start-50 translate-middle-x bg-primary text-white px-3 py-1 rounded-bottom" style="font-size:.7rem;font-weight:700;">POPULER</div>
                <div class="card-body p-4 text-center d-flex flex-column pt-5">
                    <div class="mb-3"><i class="bi bi-gem text-primary" style="font-size:2.5rem;"></i></div>
                    <h5 class="fw-bold">Medium</h5>
                    <p class="text-primary fw-bold fs-4 mb-3">Rp90.000<span class="text-muted fs-6">/bln</span></p>
                    <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.86rem;max-width:255px;">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Semua manfaat paket Free &amp; Basic</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Dapat badge Medium</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat stiker <strong>100/bulan</strong> (Post, Chat &amp; DM)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Upload GIF (Post, Chat &amp; DM)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>DM <strong>720p</strong> &amp; Public Chat <strong>480p</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Post hingga <strong>2.500 karakter</strong> &amp; Utas <strong>12 bagian</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Edit post <strong>24 jam</strong> · <strong>5 Draft</strong> · Pin <strong>5 post</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>4 gambar</strong>/post · Poll <strong>6 opsi / 7 hari</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analytics <strong>7 hari + Profile Visits</strong> · <strong>5 Folder Bookmark</strong> · <strong>50 Mute kata</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Toggle sembunyikan badge &amp; <strong>DM Khusus Mutual</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Bonus <strong>+35% QLE</strong> (<?= function_exists('getQlDiamondSvg') ? getQlDiamondSvg(13, 'purple') : '' ?> Berlian Ungu — total <strong>+45% QLE</strong>)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Akses Fitur Terbaru Postquily Lebih Awal</li>
                        <li class="mt-2 pt-2 border-top mb-1 small fw-bold text-uppercase text-muted" style="letter-spacing:.04em;">Manfaat Faksi (14 Fitur)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat <strong>5 Faksi</strong> (maks <strong>10.000 anggota</strong>) · Gabung <strong>10 Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>25 slot Officer/Role</strong> · <strong>10 Pin</strong> chat · <strong>10 Misi custom</strong>/mg</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Chat Faksi <strong>480p (GIF OK)</strong> · <strong>Tag Pill</strong> · <strong>Banner Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analitik <strong>14 hari</strong> · <strong>2 Shoutout</strong>/mg · <strong>12 Trofi</strong> · Paket Stiker · <strong>+45% QLE Menang</strong></li>
                    </ul>
                    <div class="mt-auto">
                        <button type="button" class="btn btn-primary rounded-pill w-100 fw-bold py-2" onclick="openMemberOrderModal('medium')">
                            <i class="bi bi-whatsapp me-1"></i> Hubungi Owner
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3 d-flex">
            <div class="card border-0 shadow-sm rounded-5 member-card w-100">
                <div class="card-body p-4 text-center d-flex flex-column">
                    <div class="mb-3 d-flex justify-content-center">
                        <svg width="44" height="44" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                            <polygon points="24,3 31,11 41,10 38,20 45,27 36,33 37,43 24,39 11,43 12,33 3,27 10,20 7,10 17,11" fill="#d97706"/>
                            <polygon points="24,3 31,11 41,10 38,20 24,24 10,20 7,10 17,11" fill="#f59e0b"/>
                            <polygon points="24,7 29.5,14 36.5,13.5 34,21 24,24 14,21 11.5,13.5 18.5,14" fill="#fbbf24"/>
                            <polygon points="24,11 27.5,18.5 35,20 28.5,25 30,33 24,29 18,33 19.5,25 13,20 20.5,18.5" fill="#fffbeb"/>
                            <polygon points="24,11 27.5,18.5 24,24 20.5,18.5" fill="#fef08a"/>
                            <polygon points="24,24 30,33 24,29 18,33" fill="#b45309" opacity="0.35"/>
                        </svg>
                    </div>
                    <h5 class="fw-bold">Super</h5>
                    <p class="text-warning fw-bold fs-4 mb-3">Rp349.000<span class="text-muted fs-6">/bln</span></p>
                    <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.86rem;max-width:255px;">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Semua manfaat paket Free, Basic &amp; Medium</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Dapat badge Moderator</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat stiker <strong>300/bulan</strong> (Post, Chat &amp; DM)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>DM &amp; Public Chat <strong>720p</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Post hingga <strong>5.000 karakter</strong> &amp; Utas <strong>Unlimited</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Edit post <strong>Unlimited</strong> · Draft Unlimited + <strong>Jadwal Post</strong> · Pin <strong>10 post</strong> (Featured)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>8 gambar</strong>/post · Poll <strong>10 opsi / 14 hari</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analytics <strong>30 hari + Link CTR</strong> · <strong>Avatar GIF</strong> · <strong>Status Mood</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Unlimited Folder Bookmark &amp; Mute kata</strong> · Sembunyikan Status Dibaca DM</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Hapus jeda cooldown 1 detik</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Akses role Moderator (<strong>maks 3 hapus/hari</strong>, proteksi Admin)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Bisa Aktif Selama Maintenance Berlangsung</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Bonus <strong>+60% QLE</strong> (<?= function_exists('getQlDiamondSvg') ? getQlDiamondSvg(13, 'yellow') : '' ?> Diamond Kuning — total <strong>+105% QLE</strong>)</li>
                        <li class="mt-2 pt-2 border-top mb-1 small fw-bold text-uppercase text-muted" style="letter-spacing:.04em;">Manfaat Faksi (14 Fitur)</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Buat <strong>10 Faksi</strong> (maks <strong>25.000 anggota</strong>) · Gabung <strong>20 Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>50 slot Officer/Role</strong> · <strong>25 Pin</strong> chat · <strong>20 Misi custom</strong>/mg</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Chat Faksi <strong>720p (GIF OK)</strong> · <strong>Tag Aura</strong> · <strong>Banner GIF Faksi</strong></li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Analitik <strong>30 hari</strong> · <strong>3 Shoutout</strong>/mg · <strong>Trofi Unlimited</strong> · Paket Champion · <strong>+105% QLE Menang</strong></li>
                    </ul>
                    <div class="mt-auto">
                        <button type="button" class="btn btn-warning text-white rounded-pill w-100 fw-bold py-2" onclick="openMemberOrderModal('super')">
                            <i class="bi bi-whatsapp me-1"></i> Hubungi Owner
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="combo-section-wrap">
        <div class="text-center mb-4">
            <span class="badge rounded-pill text-bg-dark px-3 py-2 mb-2" style="font-size:.75rem;">POSTQUILY × LAMANKITA</span>
            <h4 class="fw-bold mb-1">Paket Membership Ekosistem</h4>
            <p class="text-muted mb-0" style="font-size:.92rem;">Gabungkan benefit Postquily dengan plan LamanKita dalam satu paket</p>
        </div>

        <div class="row g-4 justify-content-center">
            <div class="col-12 col-sm-6 col-lg-4 d-flex">
                <div class="card border shadow-sm rounded-5 member-card w-100 position-relative overflow-hidden bg-white">
                    <div class="position-absolute top-0 start-50 translate-middle-x combo-badge combo-badge-plus">STARTER</div>
                    <div class="card-body p-4 text-center d-flex flex-column pt-5">
                        <div class="mb-3"><i class="bi bi-layers-fill text-dark" style="font-size:2.4rem;"></i></div>
                        <h5 class="fw-bold mb-3">Basic + Laman Go</h5>
                        <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.88rem;max-width:240px;">
                            <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Semua benefit <strong>Postquily Basic</strong></li>
                            <li class="mb-2"><i class="bi bi-check-circle-fill text-dark me-2"></i>Akses plan <strong>Laman Go</strong></li>
                        </ul>
                        <div class="mt-auto">
                            <button class="btn combo-btn-dark rounded-pill w-100 fw-bold py-2" disabled>Coming Soon</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 d-flex">
                <div class="card shadow-sm rounded-5 member-card w-100 position-relative overflow-hidden bg-white" style="border:2px solid #f97316;">
                    <div class="position-absolute top-0 start-50 translate-middle-x combo-badge combo-badge-heavy">POPULER</div>
                    <div class="card-body p-4 text-center d-flex flex-column pt-5">
                        <div class="mb-3"><i class="bi bi-lightning-charge-fill" style="font-size:2.4rem;color:#f97316;"></i></div>
                        <h5 class="fw-bold mb-3">Medium + Laman Heavy</h5>
                        <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.88rem;max-width:240px;">
                            <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Semua benefit <strong>Postquily Medium</strong></li>
                            <li class="mb-2"><i class="bi bi-check-circle-fill me-2" style="color:#f97316;"></i>Akses plan <strong>Laman Heavy</strong></li>
                        </ul>
                        <div class="mt-auto">
                            <button class="btn combo-btn-orange rounded-pill w-100 fw-bold py-2" disabled>Coming Soon</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 d-flex">
                <div class="card shadow-sm rounded-5 member-card w-100 position-relative overflow-hidden bg-white" style="border:2px solid #dc3545;">
                    <div class="position-absolute top-0 start-50 translate-middle-x combo-badge combo-badge-superfans">ULTIMATE</div>
                    <div class="card-body p-4 text-center d-flex flex-column pt-5">
                        <div class="mb-3"><i class="bi bi-trophy-fill text-danger" style="font-size:2.4rem;"></i></div>
                        <h5 class="fw-bold mb-3">Super + Laman Superfans</h5>
                        <ul class="list-unstyled text-start mb-4 mx-auto" style="font-size:.88rem;max-width:240px;">
                            <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Semua benefit <strong>Postquily Super</strong></li>
                            <li class="mb-2"><i class="bi bi-check-circle-fill text-danger me-2"></i>Akses plan <strong>Laman Superfans</strong></li>
                        </ul>
                        <div class="mt-auto">
                            <button class="btn combo-btn-red rounded-pill w-100 fw-bold py-2" disabled>Coming Soon</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Pilih Owner & Pesan WhatsApp Membership -->
<div class="modal fade" id="memberOrderModal" tabindex="-1" aria-labelledby="memberOrderTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div>
                    <span class="badge rounded-pill text-bg-dark mb-1" id="memberOrderBadge" style="font-size:.7rem;">MEMBERSHIP</span>
                    <h5 class="modal-title fw-bold mb-0" id="memberOrderTitle">Aktivasi Membership</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4 bg-white">
                <div class="p-3 rounded-4 mb-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold" id="memberOrderPlanLabel">Postquily Basic</span>
                        <span class="fw-bold text-primary" id="memberOrderPriceLabel">Rp25.000/bln</span>
                    </div>
                    <div class="text-muted small" id="memberOrderBenefitsLabel"></div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-12 col-sm-6">
                        <label for="memberOrderUsername" class="form-label small fw-bold mb-1">Username Akun Postquily</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light">@</span>
                            <input type="text" class="form-control" id="memberOrderUsername" value="<?= htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="username_anda" oninput="refreshMemberWaLinks()">
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="memberOrderPayment" class="form-label small fw-bold mb-1">Preferensi Pembayaran</label>
                        <select class="form-select form-select-sm" id="memberOrderPayment" onchange="refreshMemberWaLinks()">
                            <option value="QRIS">QRIS</option>
                            <option value="Transfer Bank">Transfer Bank</option>
                            <option value="E-Wallet (DANA / OVO / GoPay)">E-Wallet (DANA / OVO / GoPay)</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="memberWaPreview" class="form-label small fw-bold mb-0">Draft Pesan WhatsApp</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" onclick="copyMemberWaMessage()">
                            <i class="bi bi-clipboard me-1"></i>Salin Pesan
                        </button>
                    </div>
                    <textarea id="memberWaPreview" class="form-control form-control-sm bg-light" rows="6" readonly style="font-size:.78rem;line-height:1.45;resize:none;"></textarea>
                </div>

                <div class="small fw-bold text-dark mb-2">Pilih salah satu kontak Owner untuk mengirim pesan:</div>
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <a id="memberWaBtnA" href="#" target="_blank" rel="noopener noreferrer" class="btn w-100 rounded-4 py-2 px-3 d-flex flex-column align-items-center justify-content-center fw-bold text-white" style="background:#16a34a;border:none;">
                            <span><i class="bi bi-whatsapp me-1"></i> Owner</span>
                            <span style="font-size:.76rem;font-weight:500;">+62 856-0230-7916</span>
                        </a>
                    </div>
                    <div class="col-12 col-sm-6">
                        <a id="memberWaBtnB" href="#" target="_blank" rel="noopener noreferrer" class="btn w-100 rounded-4 py-2 px-3 d-flex flex-column align-items-center justify-content-center fw-bold text-white" style="background:#15803d;border:none;">
                            <span><i class="bi bi-whatsapp me-1"></i> Owner</span>
                            <span style="font-size:.76rem;font-weight:500;">+62 812-2459-5908</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
var MEMBER_PLANS = {
    basic: {
        name: 'Postquily Basic',
        price: 'Rp25.000',
        benefits: [
            'Semua manfaat paket Free',
            'Hilangkan Iklan & Badge Basic',
            'Buat stiker 30/bulan & Upload GIF (Post & DM)',
            'DM gambar 480p (Public Chat 360p)',
            'Post 1.000 karakter, Utas 6 bagian, 2 gambar/post',
            'Edit post 10 menit, Pin 3 post, Poll 4 opsi/3 hari',
            'Warna aksen profil, Creator Views, 2 Folder Bookmark, 20 Mute kata',
            'Bonus +10% QLE (Check-in Berlian Biru & Quest)',
            'Faksi: Buat 3 Faksi (maks 1.000 anggota), Gabung 5 Faksi, 10 Officer/Role, 5 Pin, 5 Misi custom/mg, Chat Faksi 480p, Custom Emblem, Analitik 7 hari, 1 Shoutout/mg, 6 Trofi, Kosmetik Accent, +15% QLE Menang'
        ]
    },
    medium: {
        name: 'Postquily Medium',
        price: 'Rp90.000',
        benefits: [
            'Semua manfaat paket Free & Basic',
            'Badge Medium & Akses Fitur Lebih Awal',
            'Buat stiker 100/bulan & Upload GIF (Post, Chat & DM)',
            'DM 720p & Public Chat 480p',
            'Post 2.500 karakter, Utas 12 bagian, 4 gambar/post',
            'Edit post 24 jam, 5 Draft, Pin 5 post, Poll 6 opsi/7 hari',
            'Analytics 7 hari + Profile Visits, 5 Folder Bookmark, 50 Mute kata, DM Mutual',
            'Bonus +35% QLE (Berlian Ungu — total +45% QLE)',
            'Faksi: Buat 5 Faksi (maks 10.000 anggota), Gabung 10 Faksi, 25 Officer/Role, 10 Pin, 10 Misi custom/mg, Chat Faksi 480p (GIF OK), Tag Pill, Banner Faksi, Analitik 14 hari, 2 Shoutout/mg, 12 Trofi, Paket Stiker, +45% QLE Menang'
        ]
    },
    super: {
        name: 'Postquily Super',
        price: 'Rp349.000',
        benefits: [
            'Semua manfaat paket Free, Basic & Medium',
            'Badge Moderator, DM & Public Chat 720p, Bebas cooldown 1 detik',
            'Buat stiker 300/bulan',
            'Post 5.000 karakter, Utas Unlimited, 8 gambar/post',
            'Edit post Unlimited, Draft Unlimited + Jadwal Post, Pin 10 post',
            'Poll 10 opsi/14 hari, Analytics 30 hari + Link CTR, Avatar GIF, Status Mood',
            'Folder Bookmark & Mute kata Unlimited, Sembunyikan Read Receipt DM',
            'Role Moderator (3 hapus/hari), Aktif saat Maintenance, +60% QLE (Diamond Kuning — total +105% QLE)',
            'Faksi: Buat 10 Faksi (maks 25.000 anggota), Gabung 20 Faksi, 50 Officer/Role, 25 Pin, 20 Misi custom/mg, Chat Faksi 720p (GIF OK), Tag Aura, Banner GIF, Analitik 30 hari, 3 Shoutout/mg, Trofi Unlimited, Paket Champion, +105% QLE Menang'
        ]
    }
};
var activeMemberPlanKey = 'basic';

function buildMemberWaMessage() {
    var plan = MEMBER_PLANS[activeMemberPlanKey] || MEMBER_PLANS.basic;
    var rawUser = (document.getElementById('memberOrderUsername')?.value || '').trim().replace(/^@+/, '');
    var userDisplay = rawUser ? '@' + rawUser : '(belum diisi / mohon konfirmasi)';
    var payment = document.getElementById('memberOrderPayment')?.value || 'QRIS';
    var benefitLines = plan.benefits.map(function(item) { return '- ' + item; }).join('\n');

    return [
        'Halo Owner Postquily, saya ingin mengajukan aktivasi Membership Postquily.',
        '',
        '*Detail Pemesanan*',
        '- Paket: ' + plan.name,
        '- Biaya Langganan: ' + plan.price + ' / bulan',
        '- Username Akun: ' + userDisplay,
        '- Preferensi Pembayaran: ' + payment,
        '',
        '*Benefit yang Didapat*',
        benefitLines,
        '',
        'Mohon informasi detail pembayaran serta langkah aktivasi untuk akun saya. Terima kasih.'
    ].join('\n');
}

function refreshMemberWaLinks() {
    var msg = buildMemberWaMessage();
    var preview = document.getElementById('memberWaPreview');
    if (preview) preview.value = msg;

    var encoded = encodeURIComponent(msg);
    var btnA = document.getElementById('memberWaBtnA');
    var btnB = document.getElementById('memberWaBtnB');
    if (btnA) btnA.href = 'https://wa.me/6285602307916?text=' + encoded;
    if (btnB) btnB.href = 'https://wa.me/6281224595908?text=' + encoded;
}

function openMemberOrderModal(planKey) {
    activeMemberPlanKey = MEMBER_PLANS[planKey] ? planKey : 'basic';
    var plan = MEMBER_PLANS[activeMemberPlanKey];

    var modalEl = document.getElementById('memberOrderModal');
    if (!modalEl) return;
    if (modalEl.parentNode !== document.body) {
        document.body.appendChild(modalEl);
    }

    var badgeEl = document.getElementById('memberOrderBadge');
    var titleEl = document.getElementById('memberOrderTitle');
    var planEl = document.getElementById('memberOrderPlanLabel');
    var priceEl = document.getElementById('memberOrderPriceLabel');
    var benEl = document.getElementById('memberOrderBenefitsLabel');

    if (badgeEl) badgeEl.textContent = plan.name.toUpperCase();
    if (titleEl) titleEl.textContent = 'Aktivasi ' + plan.name;
    if (planEl) planEl.textContent = plan.name;
    if (priceEl) priceEl.textContent = plan.price + '/bln';
    if (benEl) benEl.textContent = plan.benefits.join(' • ');

    refreshMemberWaLinks();
    new bootstrap.Modal(modalEl).show();
}

function copyMemberWaMessage() {
    var preview = document.getElementById('memberWaPreview');
    if (!preview) return;
    var text = preview.value;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
            if (typeof notyf !== 'undefined') notyf.success('Pesan WhatsApp berhasil disalin');
        }).catch(function() {
            preview.select();
            document.execCommand('copy');
        });
    } else {
        preview.select();
        document.execCommand('copy');
    }
}
</script>

<?php require '../includes/footer.php'; ?>
