<?php
$title = 'Daftar Karyawan';
$breadcrumb = [
    ['label' => 'Karyawan', 'url' => 'karyawan/list'],
    ['label' => 'Daftar Karyawan'],
];

require_once __DIR__ . '/../includes/bootstrap.php';
define('AUTH_ROLE_PEMILIK', true);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/koneksi.php';

function kf_format_wa(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') return '-';
    $rest = preg_replace('/^(62|0)/', '', $digits);
    if (strlen($rest) < 9 || strlen($rest) > 13) return $raw;
    return '+62 ' . substr($rest, 0, 3) . '-' . substr($rest, 3, 4) . '-' . substr($rest, 7);
}

$karyawan = [];
$dbError = '';

try {
    $rows = $pdo->query(
        "SELECT id_pengguna, nama, username, email, no_telepon, is_active
           FROM pengguna
          WHERE role = 'karyawan'
          ORDER BY is_active DESC, nama ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $i => $r) {
        $karyawan[] = [
            'id'       => (int) $r['id_pengguna'],
            'nama'     => (string) $r['nama'],
            'username' => (string) ($r['username'] ?? ''),
            'email'    => (string) ($r['email'] ?? ''),
            'telp'     => (string) $r['no_telepon'],
            'wa'       => kf_format_wa((string) $r['no_telepon']),
            'raw'      => preg_replace('/\D+/', '', (string) $r['no_telepon']),
            'aktif'    => in_array($r['is_active'], [true, 1, '1', 't', 'true'], true),
            'warna'    => $i % 6,
        ];
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $dbError = 'Data karyawan belum dapat dimuat (kode ' . $e->getCode() . ').';
}

$total    = count($karyawan);
$aktif    = count(array_filter($karyawan, fn($k) => $k['aktif']));
$nonaktif = $total - $aktif;
$flash    = (string) ($_GET['status'] ?? '');

$stats = [
    ['Total Karyawan', number_format($total, 0, ',', '.'), 'Terdaftar di sistem',
        '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6"/>'],
    ['Karyawan Aktif', number_format($aktif, 0, ',', '.'), 'Dapat login ke sistem',
        '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>'],
    ['Karyawan Nonaktif', number_format($nonaktif, 0, ',', '.'), 'Tidak dapat login',
        '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.cf-wrap { width:100%; color:#17243b; }
.cf-wrap * { box-sizing:border-box; }
.cf-wrap svg { display:block; flex:none; }
.cf-intro { display:flex; align-items:center; justify-content:space-between; gap:16px; margin-bottom:24px; }
.cf-title { margin:0 0 8px; font-size:28px; line-height:1.2; font-weight:700; color:#0085ff; }
.cf-subtitle { margin:0; color:#64748b; font-size:17px; }
.cf-wrap .cf-add { display:inline-flex; align-items:center; gap:8px; height:40px; padding:0 16px; border:0; border-radius:10px; background:#0085ff; color:#fff; font:inherit; font-size:14px; font-weight:500; cursor:pointer; white-space:nowrap; }
.cf-add svg { width:17px; height:17px; }
.cf-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:22px; margin-bottom:22px; }
.cf-stat { padding:22px; border-radius:16px; background:#fff; box-shadow:0 2px 14px rgba(23,36,59,.06); color:#64748b; font-size:14px; }
.cf-stat-top { display:flex; justify-content:space-between; align-items:flex-start; }
.cf-wrap .cf-stat-top svg { width:44px; height:44px; padding:11px; border-radius:50%; background:#eef5ff; color:#0b7fe8; }
.cf-stat b { display:block; margin:-4px 0 14px; color:#17243b; font-size:30px; line-height:1.2; }
.cf-panel { overflow:hidden; border-radius:16px; background:#fff; box-shadow:0 2px 14px rgba(23,36,59,.06); }
.cf-panel-head { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; padding:26px 40px 18px 28px; }
.cf-panel-title { display:flex; align-items:center; gap:13px; font-size:16px; line-height:1.4; font-weight:500; color:#1f2a3d; }
.cf-symbol { display:grid; place-items:center; width:40px; height:40px; flex:none; border-radius:50%; background:#eef5ff; color:#0b7fe8; }
.cf-symbol svg { width:22px; height:22px; }
.cf-count { padding:6px 12px; border-radius:20px; background:#eaf3ff; color:#0b7fe8; font-size:13px; font-weight:600; }
.cf-tools { display:grid; grid-template-columns:minmax(200px,1fr) 220px; gap:16px; padding:0 40px 30px 28px; }
.cf-wrap .cf-control { width:100%; min-width:0; height:48px; padding:0 14px; border:1px solid #dfe7f1; border-radius:12px; background-color:#fff; color:#52627a; font:inherit; font-size:15px; }
.cf-wrap .cf-search { padding-left:44px; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m21 21-5-5'/%3E%3C/svg%3E") no-repeat 16px center / 18px; }

.cf-table-wrap { overflow-x:auto; }
.cf-wrap .cf-table { width:100%; min-width:980px; table-layout:fixed; border-collapse:separate; border-spacing:0; }
.cf-wrap .cf-table th { height:60px; padding:0 16px; background:#0085ff; color:#fff; font-size:16px; font-weight:600; text-align:center; }
.cf-table th:first-child { border-top-left-radius:16px; }
.cf-table th:last-child { border-top-right-radius:16px; }
.cf-wrap .cf-table td { height:82px; padding:0 16px; border-bottom:1px solid #eef2f7; font-size:15px; text-align:center; }
.cf-table th:nth-child(1) { width:26%; }
.cf-table th:nth-child(2) { width:16%; }
.cf-table th:nth-child(3) { width:18%; }
.cf-table th:nth-child(4) { width:12%; }
.cf-table th:nth-child(5) { width:28%; }
.cf-wrap .cf-table td:first-child { padding:0 16px 0 40px; text-align:left; }
.cf-wrap .cf-table td:last-child { padding:0 24px 0 16px; }
.cf-table tbody tr:hover { background:#f8fbff; }
.cf-person { display:flex; align-items:center; gap:14px; min-width:0; }
.cf-name { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.cf-avatar { display:grid; place-items:center; width:44px; height:44px; flex:none; border-radius:50%; font-size:13px; font-weight:700; }
.cf-av-0 { background:#1579d0; color:#fff; }
.cf-av-1 { background:#e5e9f0; color:#475569; }
.cf-av-2 { background:#e1f1fc; color:#0b6fa8; }
.cf-av-3 { background:#f3e8ff; color:#7e22ce; }
.cf-av-4 { background:#d5f8ee; color:#0f766e; }
.cf-av-5 { background:#e5e9ff; color:#4338ca; }
.cf-wrap .cf-table td.cf-empty { padding:0 16px; text-align:center; color:#91a2bc; }
.cf-badge { display:inline-block; padding:5px 14px; border-radius:20px; font-size:13px; font-weight:600; }
.cf-badge.on { background:#d5f8ee; color:#0f766e; }
.cf-badge.off { background:#fee2e2; color:#b91c1c; }
.cf-row-actions { display:flex; justify-content:center; gap:10px; }
.cf-wrap .cf-edit, .cf-wrap .cf-toggle { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:36px; padding:0 14px; border-radius:10px; font:inherit; font-size:14px; font-weight:600; cursor:pointer; }
.cf-wrap .cf-edit { border:1px solid #cfe3fb; background:#eef5ff; color:#0b7fe8; }
.cf-wrap .cf-edit:hover { background:#dcebff; }
.cf-wrap .cf-toggle.nonaktif { border:1px solid #fecaca; background:#fef2f2; color:#b91c1c; }
.cf-wrap .cf-toggle.nonaktif:hover { background:#fee2e2; }
.cf-wrap .cf-toggle.aktif { border:1px solid #a7f3d0; background:#ecfdf5; color:#047857; }
.cf-wrap .cf-toggle.aktif:hover { background:#d1fae5; }
.cf-edit svg { width:16px; height:16px; }

.cf-foot { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; padding:20px 28px; background:#fafcff; color:#64748b; font-size:14px; }
.cf-foot b { color:#17243b; }
.cf-foot-right { display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
.cf-perpage { position:relative; }
.cf-wrap .cf-perpage select { height:44px; padding:0 42px 0 18px; border:1px solid #e1e8f1; border-radius:12px; background:#fff; color:#3b4a63; font:inherit; font-size:14px; cursor:pointer; outline:none; appearance:none; -webkit-appearance:none; -moz-appearance:none; }
.cf-wrap .cf-perpage svg { position:absolute; right:14px; top:50%; width:16px; height:16px; margin-top:-8px; color:#94a3b8; pointer-events:none; }
.cf-pager { display:flex; align-items:stretch; height:44px; overflow:hidden; border:1px solid #e1e8f1; border-radius:12px; background:#fff; }
#cfPageNumbers { display:flex; }
.cf-wrap .cf-pg { min-width:44px; height:100%; padding:0 16px; border:0; border-left:1px solid #e1e8f1; border-radius:0; background:#fff; color:#3b4a63; font:inherit; font-size:14px; cursor:pointer; }
.cf-pager > .cf-pg:first-child { border-left:0; }
.cf-wrap .cf-pg:hover:not(:disabled):not(.active) { background:#f3f8ff; }
.cf-wrap .cf-pg.active { border-left-color:#0085ff; background:#0085ff; color:#fff; font-weight:600; }
.cf-wrap .cf-pg:disabled { background:#f3f6fa; color:#94a3b8; cursor:not-allowed; }

.cf-alert { margin-bottom:18px; padding:12px 16px; border:1px solid #fecaca; border-radius:12px; background:#fef2f2; color:#b91c1c; }
.cf-wrap.cf-modal { position:fixed; inset:0; z-index:1000; display:none; align-items:center; justify-content:center; padding:18px; background:rgba(16,36,61,.5); }
.cf-wrap.cf-modal.open { display:flex; }
.cf-card { width:100%; max-width:420px; padding:24px; border-radius:16px; background:#fff; }
.cf-form { position:relative; max-width:560px; max-height:100%; overflow-y:auto; padding:32px; border-radius:24px; }
.cf-form h3 { margin:0 40px 8px 0; font-size:24px; line-height:1.3; color:#111a2e; }
.cf-desc { margin:0 0 26px; color:#6b7280; font-size:14px; }
.cf-wrap .cf-close { position:absolute; top:28px; right:28px; display:grid; place-items:center; width:32px; height:32px; padding:0; border:0; border-radius:8px; background:transparent; color:#6b7280; cursor:pointer; }
.cf-wrap .cf-close:hover { background:#f3f4f6; }
.cf-close svg { width:24px; height:24px; }
.cf-group { margin-bottom:20px; }
.cf-group label { display:block; margin-bottom:10px; color:#374151; font-size:14px; font-weight:600; }
.cf-group label span { color:#ef4444; }
.cf-hint { margin:8px 0 0; color:#94a3b8; font-size:12px; }
.cf-field { position:relative; }
.cf-wrap .cf-field > svg { position:absolute; left:16px; top:50%; width:18px; height:18px; transform:translateY(-50%); color:#9ca3af; pointer-events:none; }
.cf-wrap .cf-field input { display:block; width:100%; height:48px; padding:0 16px 0 46px; border:1px solid #e5e7eb; border-radius:14px; background:#fff; color:#17243b; font:inherit; font-size:14px; outline:none; box-shadow:none; }
.cf-wrap .cf-field input.has-btn { padding-right:120px; }
.cf-wrap .cf-field input::placeholder { color:#9ca3af; }
.cf-wrap .cf-field input:focus { border-color:#0085ff; box-shadow:0 0 0 3px rgba(0,133,255,.14); }
.cf-wrap .cf-gen { position:absolute; right:8px; top:50%; height:32px; padding:0 12px; transform:translateY(-50%); border:0; border-radius:8px; background:#eef5ff; color:#0b7fe8; font:inherit; font-size:12px; font-weight:600; cursor:pointer; }
.cf-actions { display:flex; justify-content:flex-end; gap:14px; margin-top:30px; }
.cf-wrap .cf-actions button { height:46px; padding:0 30px; border:1px solid #d1d5db; border-radius:14px; background:#fff; color:#374151; font:inherit; font-size:14px; font-weight:600; cursor:pointer; }
.cf-wrap .cf-actions button[type=submit] { background:#0085ff; border-color:#0085ff; color:#fff; box-shadow:0 6px 14px rgba(0,133,255,.25); }
.cf-wrap .cf-actions button.danger { background:#ef4444; border-color:#ef4444; color:#fff; box-shadow:0 6px 14px rgba(239,68,68,.25); }
.cf-confirm h3 { margin:0 0 8px; font-size:20px; color:#111a2e; }
.cf-confirm p { margin:0; color:#64748b; font-size:14px; line-height:1.6; }
.cf-wrap.cf-modal#cfNotice { background:rgba(30,41,59,.42); -webkit-backdrop-filter:blur(6px); backdrop-filter:blur(6px); }
.cf-card.cf-notice { display:flex; flex-direction:column; align-items:center; justify-content:center; max-width:480px; min-height:272px; padding:32px 24px; border-radius:16px; text-align:center; box-shadow:0 18px 45px rgba(16,36,61,.18); }
.cf-notice-icon { display:grid; place-items:center; width:58px; height:58px; margin-bottom:40px; border-radius:50%; background:#0085ff; color:#fff; }
.cf-notice-icon svg { width:34px; height:34px; }
.cf-notice.gagal .cf-notice-icon { background:#ef4444; }
.cf-card.cf-notice h3 { margin:0 0 4px; font-size:20px; line-height:1.35; color:#111a2e; }
.cf-notice p { margin:0; color:#64748b; font-size:13px; }
@media (max-width:1100px) {
    .cf-stats { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (max-width:600px) {
    .cf-intro { flex-direction:column; align-items:flex-start; }
    .cf-stats { grid-template-columns:1fr; gap:12px; }
    .cf-tools { grid-template-columns:1fr; }
    .cf-form { padding:22px; }
    .cf-wrap .cf-close { top:18px; right:18px; }
    .cf-wrap .cf-actions button { flex:1; padding:0 12px; }
}
</style>

<div class="cf-wrap">
    <section class="cf-intro">
        <div>
            <h1 class="cf-title">Daftar Karyawan</h1>
            <p class="cf-subtitle">Kelola akun karyawan Fast Wash. Hanya pemilik yang dapat mendaftarkan karyawan.</p>
        </div>
        <button class="cf-add" type="button" onclick="cfModal(true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg>Tambah Karyawan</button>
    </section>

    <?php if ($dbError !== ''): ?>
        <div class="cf-alert"><?= htmlspecialchars($dbError) ?></div>
    <?php endif; ?>

    <section class="cf-stats">
        <?php foreach ($stats as [$label, $nilai, $ket, $icon]): ?>
            <article class="cf-stat">
                <div class="cf-stat-top">
                    <span><?= $label ?></span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><?= $icon ?></svg>
                </div>
                <b><?= $nilai ?></b>
                <span><?= $ket ?></span>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="cf-panel">
        <div class="cf-panel-head">
            <div class="cf-panel-title">
                <span class="cf-symbol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                Daftar akun karyawan beserta status aksesnya
            </div>
            <span class="cf-count"><?= number_format($total, 0, ',', '.') ?> akun karyawan</span>
        </div>

        <div class="cf-tools">
            <input class="cf-control cf-search" id="cfSearch" type="search" placeholder="Cari Nama / Username / Nomor WhatsApp" autocomplete="off">
            <div class="cf-dd" id="cfDd">
                <input type="hidden" id="cfStatus" value="">
                <button type="button" class="cf-dd-btn" id="cfDdBtn" aria-haspopup="true" aria-expanded="false">
                    <span id="cfDdText">Semua Status</span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m19 9-7 7-7-7"/></svg>
                </button>
                <ul class="cf-dd-menu" id="cfDdMenu" hidden>
                    <li><button type="button" data-value="" class="active">Semua Status</button></li>
                    <li><button type="button" data-value="aktif">Aktif</button></li>
                    <li><button type="button" data-value="nonaktif">Nonaktif</button></li>
                </ul>
            </div>
            <style>
            .cf-panel { overflow:visible; }
            .cf-foot { border-radius:0 0 16px 16px; }
            .cf-dd { position:relative; }
            .cf-wrap .cf-dd-btn { display:flex; align-items:center; justify-content:space-between; width:100%; height:48px; padding:0 16px; border:1px solid #dfe7f1; border-radius:12px; background:#fff; color:#52627a; font:inherit; font-size:15px; cursor:pointer; }
            .cf-wrap .cf-dd-btn:hover { background:#f9fafb; }
            .cf-wrap .cf-dd-btn:focus-visible, .cf-dd-btn[aria-expanded=true] { outline:none; border-color:#0085ff; box-shadow:0 0 0 3px rgba(0,133,255,.14); }
            .cf-dd-btn[aria-expanded=true] svg { transform:rotate(180deg); }
            .cf-dd-menu { position:absolute; top:calc(100% + 8px); left:0; z-index:20; width:100%; margin:0; padding:8px; list-style:none; border:1px solid #e5e7eb; border-radius:12px; background:#fff; box-shadow:0 10px 15px -3px rgba(0,0,0,.1); }
            .cf-wrap .cf-dd-menu button { width:100%; padding:9px 12px; border:0; border-radius:8px; background:transparent; color:#374151; font:inherit; font-size:14px; text-align:left; cursor:pointer; }
            .cf-wrap .cf-dd-menu button:hover { background:#f3f4f6; color:#111827; }
            .cf-wrap .cf-dd-menu button.active { background:#eef5ff; color:#0b7fe8; font-weight:600; }
            </style>
            <script>
            (function () {
                const btn = document.getElementById('cfDdBtn');
                const menu = document.getElementById('cfDdMenu');
                const tampil = buka => { menu.hidden = !buka; btn.setAttribute('aria-expanded', buka); };
                btn.onclick = () => tampil(menu.hidden);
                menu.onclick = e => {
                    const item = e.target.closest('button[data-value]');
                    if (!item) return;
                    menu.querySelectorAll('button').forEach(b => b.classList.toggle('active', b === item));
                    document.getElementById('cfDdText').textContent = item.textContent;
                    const input = document.getElementById('cfStatus');
                    input.value = item.dataset.value;
                    input.dispatchEvent(new Event('change'));
                    tampil(false);
                };
                document.addEventListener('click', e => { if (!e.target.closest('#cfDd')) tampil(false); });
                document.addEventListener('keydown', e => { if (e.key === 'Escape') tampil(false); });
            })();
            </script>
        </div>

        <div class="cf-table-wrap">
            <table class="cf-table">
                <thead>
                    <tr><th>Nama Karyawan</th><th>Username</th><th>Nomor WhatsApp</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody id="cfRows"></tbody>
            </table>
        </div>

        <div class="cf-foot">
            <span id="cfInfo"></span>
            <div class="cf-foot-right">
                <label class="cf-perpage">
                    <select id="cfPerPage" aria-label="Jumlah data per halaman">
                        <option value="5" selected>5 / halaman</option>
                        <option value="10">10 / halaman</option>
                        <option value="20">20 / halaman</option>
                        <option value="50">50 / halaman</option>
                    </select>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </label>
                <div class="cf-pager">
                    <button class="cf-pg" id="cfPrev" type="button">Sebelumnya</button>
                    <div id="cfPageNumbers"></div>
                    <button class="cf-pg" id="cfNext" type="button">Berikutnya</button>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal tambah karyawan -->
<div class="cf-wrap cf-modal" id="cfModal" role="dialog" aria-modal="true" aria-labelledby="cfModalTitle">
    <form class="cf-card cf-form" action="../karyawan/proses_tambah" method="POST" autocomplete="off">
        <button class="cf-close" type="button" onclick="cfModal(false)" aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <h3 id="cfModalTitle">Tambah Karyawan</h3>
        <p class="cf-desc">Buat akun untuk karyawan baru, lalu berikan username dan kata sandinya</p>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

        <div class="cf-group">
            <label for="cfName">Nama Lengkap <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                <input id="cfName" name="nama" required maxlength="100" placeholder="Contoh: Reva Anggraini">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfUser">Username <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/></svg>
                <input id="cfUser" name="username" required minlength="4" maxlength="30" pattern="[a-z0-9._]{4,30}" placeholder="Contoh: reva.fw" autocapitalize="none">
            </div>
            <p class="cf-hint">4-30 karakter: huruf kecil, angka, titik, atau underscore.</p>
        </div>

        <div class="cf-group">
            <label for="cfPhone">Nomor WhatsApp <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                <input id="cfPhone" type="tel" name="no_telepon" required maxlength="20" placeholder="Contoh: 0812-3456-7890">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEmail">Email <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Zm0 0 9 6 9-6"/></svg>
                <input id="cfEmail" type="email" name="email" required maxlength="100" placeholder="Contoh: reva@gmail.com">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfPass">Kata Sandi <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                <input id="cfPass" class="has-btn" type="text" name="password" required minlength="8" maxlength="72" placeholder="Minimal 8 karakter">
                <button class="cf-gen" type="button" onclick="cfGenPass('cfPass')">Buat otomatis</button>
            </div>
            <p class="cf-hint">Catat kata sandi ini dan berikan ke karyawan. Setelah disimpan tidak bisa dilihat lagi.</p>
        </div>

        <div class="cf-actions">
            <button type="button" onclick="cfModal(false)">Batal</button>
            <button type="submit">Simpan Karyawan</button>
        </div>
    </form>
</div>

<!-- Modal edit karyawan -->
<div class="cf-wrap cf-modal" id="cfEditModal" role="dialog" aria-modal="true" aria-labelledby="cfEditTitle">
    <form class="cf-card cf-form" action="../karyawan/proses_edit" method="POST" autocomplete="off">
        <button class="cf-close" type="button" onclick="cfEditModal(false)" aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <h3 id="cfEditTitle">Edit Karyawan</h3>
        <p class="cf-desc">Perbarui data karyawan, lalu simpan perubahan</p>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="id_pengguna" id="cfEditId" value="">

        <div class="cf-group">
            <label for="cfEditName">Nama Lengkap <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                <input id="cfEditName" name="nama" required maxlength="100">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEditUser">Username <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/></svg>
                <input id="cfEditUser" name="username" required minlength="4" maxlength="30" pattern="[a-z0-9._]{4,30}" autocapitalize="none">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEditPhone">Nomor WhatsApp <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                <input id="cfEditPhone" type="tel" name="no_telepon" required maxlength="20">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEditEmail">Email <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Zm0 0 9 6 9-6"/></svg>
                <input id="cfEditEmail" type="email" name="email" required maxlength="100" placeholder="Contoh: reva@gmail.com">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEditPass">Kata Sandi Baru (opsional)</label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                <input id="cfEditPass" class="has-btn" type="text" name="password" minlength="8" maxlength="72" placeholder="Kosongkan jika tidak diubah">
                <button class="cf-gen" type="button" onclick="cfGenPass('cfEditPass')">Buat otomatis</button>
            </div>
            <p class="cf-hint">Jika diisi, kata sandi karyawan diganti dan sesi loginnya yang aktif diakhiri.</p>
        </div>

        <div class="cf-actions">
            <button type="button" onclick="cfEditModal(false)">Batal</button>
            <button type="submit">Simpan Perubahan</button>
        </div>
    </form>
</div>

<!-- Modal konfirmasi aktif/nonaktif -->
<div class="cf-wrap cf-modal" id="cfStatusModal" role="dialog" aria-modal="true" aria-labelledby="cfStatusTitle">
    <form class="cf-card cf-confirm" action="../karyawan/proses_status" method="POST">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="id_pengguna" id="cfStatusId" value="">
        <input type="hidden" name="aksi" id="cfStatusAksi" value="">
        <h3 id="cfStatusTitle"></h3>
        <p id="cfStatusDesc"></p>
        <div class="cf-actions">
            <button type="button" onclick="cfStatusModal(false)">Batal</button>
            <button type="submit" id="cfStatusSubmit"></button>
        </div>
    </form>
</div>

<div class="cf-wrap cf-modal" id="cfNotice" role="status">
    <div class="cf-card cf-notice" id="cfNoticeCard">
        <span class="cf-notice-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path id="cfNoticeIcon" d=""/></svg></span>
        <h3 id="cfNoticeText"></h3>
        <p id="cfNoticeDesc"></p>
    </div>
</div>

<script>
(function () {
    const employees = <?= json_encode($karyawan, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const flash = <?= json_encode($flash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let page = 1;
    let perPage = 5;

    const $ = id => document.getElementById(id);
    const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');

    const iconEdit = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';

    function filtered() {
        const q = $('cfSearch').value.toLowerCase().trim();
        const st = $('cfStatus').value;
        return employees.filter(k => {
            const cocok = [k.nama, k.username, k.wa, k.raw].join(' ').toLowerCase().includes(q);
            const status = st === '' || (st === 'aktif' ? k.aktif : !k.aktif);
            return cocok && status;
        });
    }

    function render() {
        const rows = filtered();
        const pages = Math.max(1, Math.ceil(rows.length / perPage));
        page = Math.min(Math.max(page, 1), pages);
        const visible = rows.slice((page - 1) * perPage, page * perPage);

        $('cfRows').innerHTML = visible.map(k => {
            const initials = k.nama.trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase();
            const tombolStatus = k.aktif
                ? `<button class="cf-toggle nonaktif" type="button" data-id="${k.id}" data-aksi="nonaktif">Nonaktifkan</button>`
                : `<button class="cf-toggle aktif" type="button" data-id="${k.id}" data-aksi="aktif">Aktifkan</button>`;
            return `<tr>
                <td><div class="cf-person"><span class="cf-avatar cf-av-${k.warna}">${esc(initials)}</span><span class="cf-name">${esc(k.nama)}</span></div></td>
                <td>${esc(k.username || '-')}</td>
                <td>${esc(k.wa)}</td>
                <td><span class="cf-badge ${k.aktif ? 'on' : 'off'}">${k.aktif ? 'Aktif' : 'Nonaktif'}</span></td>
                <td><div class="cf-row-actions">
                    <button class="cf-edit" type="button" data-id="${k.id}" data-aksi="edit" aria-label="Edit ${esc(k.nama)}">${iconEdit}Edit</button>
                    ${tombolStatus}
                </div></td>
            </tr>`;
        }).join('') || '<tr><td colspan="5" class="cf-empty">Data karyawan tidak ditemukan</td></tr>';

        $('cfInfo').innerHTML = `Menampilkan <b>${visible.length}</b> dari <b>${rows.length}</b> karyawan`;
        $('cfPrev').disabled = page <= 1;
        $('cfNext').disabled = page >= pages;

        // Maksimal 5 nomor halaman
        const start = Math.max(1, Math.min(page - 2, pages - 4));
        const end = Math.min(pages, start + 4);
        const box = $('cfPageNumbers');
        box.innerHTML = '';
        for (let p = start; p <= end; p++) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'cf-pg' + (p === page ? ' active' : '');
            b.textContent = p;
            b.onclick = () => { page = p; render(); };
            box.appendChild(b);
        }
    }

    const reset = () => { page = 1; render(); };
    $('cfPrev').onclick = () => { page--; render(); };
    $('cfNext').onclick = () => { page++; render(); };
    $('cfPerPage').onchange = e => { perPage = Number(e.target.value); reset(); };
    $('cfSearch').oninput = reset;
    $('cfStatus').onchange = reset;

    // Modal tambah
    window.cfModal = open => {
        $('cfModal').classList.toggle('open', open);
        if (open) $('cfName').focus();
    };
    $('cfModal').onclick = e => { if (e.target.id === 'cfModal') cfModal(false); };

    // Modal edit
    window.cfEditModal = open => {
        $('cfEditModal').classList.toggle('open', open);
        if (open) $('cfEditName').focus();
    };
    $('cfEditModal').onclick = e => { if (e.target.id === 'cfEditModal') cfEditModal(false); };

    // Modal konfirmasi status
    window.cfStatusModal = open => $('cfStatusModal').classList.toggle('open', open);
    $('cfStatusModal').onclick = e => { if (e.target.id === 'cfStatusModal') cfStatusModal(false); };

    // Kata sandi dari nama depan + angka, contoh: reva2547
    window.cfGenPass = id => {
        const namaInput = $(id === 'cfEditPass' ? 'cfEditName' : 'cfName');
        const depan = namaInput.value.trim().split(/\s+/)[0]
            .toLowerCase().replace(/[^a-z]/g, '').slice(0, 20);
        if (!depan) {
            namaInput.focus();
            namaInput.reportValidity();
            return;
        }
        const digit = Math.max(3, 8 - depan.length);
        const acak = crypto.getRandomValues(new Uint32Array(1))[0] % (10 ** digit);
        $(id).value = depan + String(acak).padStart(digit, '0');
    };

    // Klik tombol di tabel (Edit / Aktifkan / Nonaktifkan)
    $('cfRows').onclick = e => {
        const btn = e.target.closest('button[data-id]');
        if (!btn) return;
        const k = employees.find(x => x.id === Number(btn.dataset.id));
        if (!k) return;

        if (btn.dataset.aksi === 'edit') {
            $('cfEditId').value = k.id;
            $('cfEditName').value = k.nama;
            $('cfEditUser').value = k.username;
            $('cfEditPhone').value = k.telp;
            $('cfEditEmail').value = k.email;
            $('cfEditPass').value = '';
            cfEditModal(true);
            return;
        }

        const nonaktifkan = btn.dataset.aksi === 'nonaktif';
        $('cfStatusId').value = k.id;
        $('cfStatusAksi').value = btn.dataset.aksi;
        $('cfStatusTitle').textContent = nonaktifkan ? 'Nonaktifkan akun karyawan?' : 'Aktifkan akun karyawan?';
        $('cfStatusDesc').textContent = nonaktifkan
            ? `Akun ${k.nama} tidak akan bisa login dan sesi yang sedang aktif akan diakhiri. Riwayat pesanan dan transaksinya tetap tersimpan.`
            : `Akun ${k.nama} akan dapat login kembali ke sistem.`;
        const submit = $('cfStatusSubmit');
        submit.textContent = nonaktifkan ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan';
        submit.className = nonaktifkan ? 'danger' : '';
        cfStatusModal(true);
    };

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { cfModal(false); cfEditModal(false); cfStatusModal(false); }
    });

    // [judul, keterangan]
    const notices = {
        success: ['Karyawan berhasil didaftarkan', 'berikan username dan kata sandi kepada karyawan'],
        invalid: ['Data belum valid', 'periksa nama, username, nomor WhatsApp, email, dan kata sandi'],
        weak_password: ['Kata sandi terlalu pendek', 'gunakan minimal 8 karakter'],
        dup_username: ['Username sudah dipakai', 'gunakan username lain'],
        dup_email: ['Email sudah terdaftar', 'gunakan email lain'],
        dup_telepon: ['Nomor WhatsApp sudah terdaftar', 'gunakan nomor lain'],
        error: ['Data karyawan gagal disimpan', 'silakan coba lagi'],
        edit_success: ['Data karyawan berhasil diperbarui', 'perubahan tersimpan pada daftar karyawan'],
        edit_invalid: ['Data belum valid', 'periksa nama, username, nomor WhatsApp, email, dan kata sandi'],
        edit_weak_password: ['Kata sandi terlalu pendek', 'gunakan minimal 8 karakter'],
        edit_dup_username: ['Username sudah dipakai', 'gunakan username lain'],
        edit_dup_email: ['Email sudah terdaftar', 'gunakan email lain'],
        edit_dup_telepon: ['Nomor WhatsApp sudah terdaftar', 'gunakan nomor lain'],
        edit_notfound: ['Karyawan tidak ditemukan', 'muat ulang halaman'],
        edit_error: ['Perubahan gagal disimpan', 'silakan coba lagi'],
        aktif_success: ['Akun karyawan diaktifkan', 'karyawan dapat login kembali'],
        nonaktif_success: ['Akun karyawan dinonaktifkan', 'karyawan tidak dapat login lagi'],
        status_error: ['Status akun gagal diubah', 'silakan coba lagi']
    };
    const sukses = ['success', 'edit_success', 'aktif_success', 'nonaktif_success'];

    render();

    if (Object.hasOwn(notices, flash)) {
        const [judul, keterangan] = notices[flash];
        const ok = sukses.includes(flash);
        $('cfNoticeText').textContent = judul;
        $('cfNoticeDesc').textContent = keterangan;
        $('cfNoticeIcon').setAttribute('d', ok ? 'm5 12 5 5 9-10' : 'M6 6l12 12M18 6 6 18');
        $('cfNoticeCard').classList.toggle('gagal', !ok);
        $('cfNotice').classList.add('open');
        setTimeout(() => $('cfNotice').classList.remove('open'), 2600);
        history.replaceState(null, '', location.pathname);
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>