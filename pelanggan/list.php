<?php
$title = 'Daftar Pelanggan';
$breadcrumb = [
    ['label' => 'Pelanggan', 'url' => 'pelanggan/list'],
    ['label' => 'Daftar Pelanggan'],
];

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/koneksi.php';

function cf_format_wa(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') return '-';
    $rest = preg_replace('/^(62|0)/', '', $digits);
    if (strlen($rest) < 9 || strlen($rest) > 13) return $raw;
    return '+62 ' . substr($rest, 0, 3) . '-' . substr($rest, 3, 4) . '-' . substr($rest, 7);
}

$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$pelanggan = [];
$totalPesanan = $pelangganAktif = $pelangganBaru = 0;
$dbError = '';

try {
    $rows = $pdo->query(
        "SELECT pl.id_pelanggan, pl.nama, pl.no_telepon,
                COUNT(p.id_pesanan) AS total_pesanan,
                COALESCE(SUM(p.total_harga), 0) AS total_pengeluaran,
                COALESCE(string_agg(p.kode_pesanan, ' '), '') AS kode_pesanan
           FROM pelanggan pl
           LEFT JOIN pesanan p ON p.id_pelanggan = pl.id_pelanggan
          GROUP BY pl.id_pelanggan, pl.nama, pl.no_telepon
          ORDER BY COUNT(p.id_pesanan) DESC, pl.id_pelanggan DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $i => $r) {
        $totalPesanan += (int) $r['total_pesanan'];
        $pelanggan[] = [
            'id'          => (int) $r['id_pelanggan'],
            'nama'        => (string) $r['nama'],
            'telp'        => (string) $r['no_telepon'],
            'wa'          => cf_format_wa((string) $r['no_telepon']),
            'raw'         => preg_replace('/\D+/', '', (string) $r['no_telepon']),
            'kode'        => (string) $r['kode_pesanan'],
            'pesanan'     => (int) $r['total_pesanan'],
            'pengeluaran' => (int) round((float) $r['total_pengeluaran']),
            'warna'       => $i % 6,
        ];
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $dbError = 'Data pelanggan belum dapat dimuat (kode ' . $e->getCode() . ').';
}

try {
    // Cek kolom tanggal yang benar-benar ada di database
    $cek = $pdo->query(
        "SELECT table_name, column_name FROM information_schema.columns
          WHERE table_schema = ANY(current_schemas(false))
            AND table_name IN ('pelanggan', 'pesanan', 'v_nota_header')
            AND column_name IN ('id_pesanan', 'tanggal_masuk', 'tgl_masuk', 'tanggal_pesanan', 'tanggal_daftar', 'created_at')"
    )->fetchAll(PDO::FETCH_ASSOC);

    $ada = [];
    foreach ($cek as $k) $ada[$k['table_name']][$k['column_name']] = true;

    $joinNota = 'pesanan p JOIN v_nota_header v ON v.id_pesanan = p.id_pesanan';
    $dari = $joinNota;
    $tgl  = 'v.tanggal_masuk';

    foreach (['tanggal_masuk', 'tgl_masuk', 'tanggal_pesanan', 'created_at'] as $kol) {
        if (isset($ada['pesanan'][$kol])) {
            $dari = 'pesanan p';
            $tgl  = "p.$kol";
            break;
        }
        if (isset($ada['v_nota_header'][$kol], $ada['v_nota_header']['id_pesanan'])) {
            $tgl = "v.$kol";
            break;
        }
    }

    $pelangganAktif = (int) $pdo->query(
        "SELECT COUNT(DISTINCT p.id_pelanggan) FROM $dari
          WHERE $tgl >= NOW() - INTERVAL '30 days'"
    )->fetchColumn();

    $kolomDaftar = isset($ada['pelanggan']['tanggal_daftar']) ? 'tanggal_daftar'
        : (isset($ada['pelanggan']['created_at']) ? 'created_at' : null);

    // Tanpa kolom tanggal daftar: dihitung dari pesanan pertama
    $sqlBaru = $kolomDaftar
        ? "SELECT COUNT(*) FROM pelanggan WHERE $kolomDaftar >= date_trunc('month', CURRENT_DATE)"
        : "SELECT COUNT(*) FROM (
               SELECT p.id_pelanggan FROM $dari
                WHERE p.id_pelanggan IS NOT NULL
                GROUP BY p.id_pelanggan
               HAVING MIN($tgl) >= date_trunc('month', CURRENT_DATE)
           ) x";
    $pelangganBaru = (int) $pdo->query($sqlBaru)->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $dbError = 'Statistik pelanggan belum dapat dimuat (kode ' . $e->getCode() . ').';
}

$total = count($pelanggan);
$rata  = $total > 0 ? $totalPesanan / $total : 0;
$flash = (string) ($_GET['status'] ?? '');

$stats = [
    ['Total Pelanggan', number_format($total, 0, ',', '.'), 'Terdaftar di sistem',
        '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6"/>'],
    ['Pelanggan Aktif', number_format($pelangganAktif, 0, ',', '.'), 'Pesanan dalam 30 hari',
        '<path d="M21 12a9 9 0 0 1-15 6.7M3 12A9 9 0 0 1 18 5.3M18 2v4h-4M6 22v-4h4M9 12l2 2 4-4"/>'],
    ['Pelanggan Baru', number_format($pelangganBaru, 0, ',', '.'), 'Pada Bulan ' . $bulan[(int) date('n')],
        '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/>'],
    ['Rata-Rata Order', number_format($rata, 1, '.', '') . 'x', 'Setiap Akun',
        '<path d="M5 8h14l1 13H4zM8 10V7a4 4 0 0 1 8 0v3"/>'],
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
.cf-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:22px; margin-bottom:22px; }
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
.cf-tools { display:grid; grid-template-columns:minmax(200px,1fr) 191px 208px 110px; gap:16px; padding:0 40px 30px 28px; }
.cf-wrap .cf-control { width:100%; min-width:0; height:48px; padding:0 14px; border:1px solid #dfe7f1; border-radius:12px; background-color:#fff; color:#52627a; font:inherit; font-size:15px; }
/* Dropdown Flowbite */
.cf-dd { position:relative; min-width:0; }
.cf-wrap .cf-dd-btn { display:flex; align-items:center; justify-content:space-between; gap:10px; color:#17243b; cursor:pointer; text-align:left; outline:none; }
.cf-wrap .cf-dd-btn:focus-visible, .cf-wrap .cf-dd:has(.cf-dd-menu:not(.hidden)) .cf-dd-btn { border-color:#c3d3ea; background:#f3f4f6; box-shadow:0 0 0 4px #dbeafe; }
.cf-dd-btn svg { width:18px; height:18px; color:#6b7280; }
.cf-dd-menu { position:absolute; z-index:30; width:100%; margin:0; padding:8px 0; list-style:none; border:1px solid #eef0f4; border-radius:14px; background:#fff; box-shadow:0 10px 25px rgba(23,36,59,.14); }
.cf-dd-menu.hidden { display:none; }
.cf-dd-menu li { margin:0; padding:0; }
.cf-wrap .cf-dd-item { display:flex; align-items:center; justify-content:space-between; gap:8px; width:100%; min-height:42px; padding:0 16px; border:0; border-radius:0; background:transparent; color:#374151; font:inherit; font-size:15px; font-weight:500; text-align:left; cursor:pointer; }
.cf-wrap .cf-dd-item:hover { background:#f9fafb; }
.cf-wrap .cf-dd-item[aria-checked="true"] { background:#f5f9ff; color:#0085ff; font-weight:600; }
.cf-dd-item svg { width:16px; height:16px; visibility:hidden; }
.cf-dd-item[aria-checked="true"] svg { visibility:visible; }
.cf-wrap .cf-export { display:flex; align-items:center; justify-content:center; gap:8px; background:#f3f8ff; cursor:pointer; color:#2b3a52; }
.cf-export svg { width:16px; height:16px; }
.cf-wrap .cf-search { padding-left:44px; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m21 21-5-5'/%3E%3C/svg%3E") no-repeat 16px center / 18px; }

/* Tabel: jarak kiri (avatar + nama) dan kanan (tombol edit) dibuat sama = 40px */
.cf-table-wrap { overflow-x:auto; }
.cf-wrap .cf-table { width:100%; min-width:820px; table-layout:fixed; border-collapse:separate; border-spacing:0; }
.cf-wrap .cf-table th { height:60px; padding:0 16px; background:#0085ff; color:#fff; font-size:16px; font-weight:600; text-align:center; }
.cf-table th:first-child { border-top-left-radius:16px; }
.cf-table th:last-child { border-top-right-radius:16px; }
.cf-wrap .cf-table td { height:82px; padding:0 16px; border-bottom:1px solid #eef2f7; font-size:15px; text-align:center; }
.cf-table th:nth-child(1) { width:25%; }
.cf-table th:nth-child(2) { width:21%; }
.cf-table th:nth-child(3) { width:19%; }
.cf-table th:nth-child(4) { width:21%; }
.cf-table th:nth-child(5) { width:14%; }
.cf-wrap .cf-table th:last-child { padding:0 40px 0 16px; }
.cf-th-aksi { display:block; width:96px; margin-left:auto; text-align:center; }
.cf-wrap .cf-table td:first-child { padding:0 16px 0 40px; text-align:left; }
.cf-wrap .cf-table td:last-child { padding:0 40px 0 16px; text-align:right; }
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
/* Tombol edit */
.cf-wrap .cf-edit { display:inline-flex; align-items:center; justify-content:center; gap:6px; width:96px; height:36px; padding:0; border:1px solid #cfe3fb; border-radius:10px; background:#eef5ff; color:#0b7fe8; font:inherit; font-size:14px; font-weight:600; cursor:pointer; }
.cf-wrap .cf-edit:hover { background:#dcebff; }
.cf-edit svg { width:16px; height:16px; }

/* Footer & pagination */
.cf-foot { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; padding:20px 28px; background:#fafcff; color:#64748b; font-size:14px; }
.cf-foot b { color:#17243b; }
.cf-foot-right { display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
.cf-perpage { position:relative; }
.cf-wrap .cf-perpage select { height:44px; padding:0 42px 0 18px; border:1px solid #e1e8f1; border-radius:12px; background:#fff; color:#3b4a63; font:inherit; font-size:14px; cursor:pointer; outline:none; appearance:none; -webkit-appearance:none; -moz-appearance:none; }
.cf-wrap .cf-perpage select:focus-visible { border-color:#0085ff; box-shadow:0 0 0 3px rgba(0,133,255,.14); }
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
.cf-card h3 { margin:0; font-size:18px; font-weight:700; }
.cf-form { position:relative; max-width:560px; max-height:100%; overflow-y:auto; padding:32px; border-radius:24px; }
.cf-form h3 { margin:0 40px 8px 0; font-size:24px; line-height:1.3; color:#111a2e; }
.cf-desc { margin:0 0 26px; color:#6b7280; font-size:14px; }
.cf-wrap .cf-close { position:absolute; top:28px; right:28px; display:grid; place-items:center; width:32px; height:32px; padding:0; border:0; border-radius:8px; background:transparent; color:#6b7280; cursor:pointer; }
.cf-wrap .cf-close:hover { background:#f3f4f6; }
.cf-close svg { width:24px; height:24px; }
.cf-group { margin-bottom:20px; }
.cf-group label { display:block; margin-bottom:10px; color:#374151; font-size:14px; font-weight:600; }
.cf-group label span { color:#ef4444; }
.cf-field { position:relative; }
.cf-wrap .cf-field svg { position:absolute; left:16px; top:50%; width:18px; height:18px; transform:translateY(-50%); color:#9ca3af; pointer-events:none; }
.cf-wrap .cf-field input { display:block; width:100%; height:48px; padding:0 16px 0 46px; border:1px solid #e5e7eb; border-radius:14px; background:#fff; color:#17243b; font:inherit; font-size:14px; outline:none; box-shadow:none; }
.cf-wrap .cf-field input::placeholder { color:#9ca3af; }
.cf-wrap .cf-field input:focus { border-color:#0085ff; box-shadow:0 0 0 3px rgba(0,133,255,.14); }
.cf-actions { display:flex; justify-content:flex-end; gap:14px; margin-top:30px; }
.cf-wrap .cf-actions button { height:46px; padding:0 30px; border:1px solid #d1d5db; border-radius:14px; background:#fff; color:#374151; font:inherit; font-size:14px; font-weight:600; cursor:pointer; }
.cf-wrap .cf-actions button[type=submit] { background:#0085ff; border-color:#0085ff; color:#fff; box-shadow:0 6px 14px rgba(0,133,255,.25); }
.cf-wrap.cf-modal#cfNotice { background:rgba(30,41,59,.42); -webkit-backdrop-filter:blur(6px); backdrop-filter:blur(6px); opacity:0; transition:opacity .25s ease; }
.cf-wrap.cf-modal#cfNotice.open { opacity:1; }
.cf-wrap.cf-modal#cfNotice.closing { opacity:0; pointer-events:none; }
.cf-card.cf-notice { display:flex; flex-direction:column; align-items:center; justify-content:center; max-width:480px; min-height:272px; padding:32px 24px; border-radius:16px; text-align:center; box-shadow:0 18px 45px rgba(16,36,61,.18); transform:scale(1); transition:transform .25s ease, opacity .25s ease; }
.cf-wrap.cf-modal#cfNotice.closing .cf-card.cf-notice { transform:scale(.96); opacity:0; }
.cf-notice-icon { display:grid; place-items:center; width:58px; height:58px; margin-bottom:40px; border-radius:50%; background:#0085ff; color:#fff; }
.cf-notice-icon svg { width:34px; height:34px; }
.cf-notice.gagal .cf-notice-icon { background:#ef4444; }
.cf-card.cf-notice h3 { margin:0 0 4px; font-size:20px; line-height:1.35; color:#111a2e; }
.cf-notice p { margin:0; color:#64748b; font-size:13px; }
@media (max-width:1100px) {
    .cf-stats, .cf-tools { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .cf-search { grid-column:1 / -1; }
}
@media (max-width:600px) {
    .cf-intro { flex-direction:column; align-items:flex-start; }
    .cf-stats { gap:12px; }
    .cf-tools { grid-template-columns:1fr; }
    .cf-form { padding:22px; }
    .cf-wrap .cf-close { top:18px; right:18px; }
    .cf-wrap .cf-actions button { flex:1; padding:0 12px; }
}
</style>

<div class="cf-wrap">
    <section class="cf-intro">
        <div>
            <h1 class="cf-title">Daftar Pelanggan</h1>
            <p class="cf-subtitle">Kelola data pelanggan dan riwayat pesanan pelanggan Fast Wash</p>
        </div>
        <button class="cf-add" type="button" onclick="cfModal(true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg>Tambah Pelanggan</button>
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
                <span class="cf-symbol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 2h14M5 22h14"/><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="12" cy="10.5" r="2.3"/><path d="M8 17a4 4 0 0 1 8 0"/></svg></span>
                Daftar jumlah pesanan dan rekap transaksi pelanggan
            </div>
            <span class="cf-count"><?= number_format($total, 0, ',', '.') ?> profil aktif</span>
        </div>

        <div class="cf-tools">
            <input class="cf-control cf-search" id="cfSearch" type="search" placeholder="Cari Nama Pelanggan / Kode Pesanan" autocomplete="off">
            <div class="cf-dd">
                <button class="cf-control cf-dd-btn" id="cfOrderBtn" type="button" data-dropdown-toggle="cfOrder" data-dropdown-offset-distance="8">
                    <span id="cfOrderLabel">Total Pesanan</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <ul class="cf-dd-menu hidden" id="cfOrder" role="menu">
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="true" data-value=""><span>Total Pesanan</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="false" data-value="desc"><span>Terbanyak</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="false" data-value="asc"><span>Paling sedikit</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                </ul>
            </div>
            <div class="cf-dd">
                <button class="cf-control cf-dd-btn" id="cfSpendBtn" type="button" data-dropdown-toggle="cfSpend" data-dropdown-offset-distance="8">
                    <span id="cfSpendLabel">Total Pengeluaran</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <ul class="cf-dd-menu hidden" id="cfSpend" role="menu">
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="true" data-value=""><span>Total Pengeluaran</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="false" data-value="desc"><span>Terbesar</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                    <li><button class="cf-dd-item" type="button" role="menuitemradio" aria-checked="false" data-value="asc"><span>Terkecil</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></button></li>
                </ul>
            </div>
            <button class="cf-control cf-export" type="button" onclick="cfExport()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m-5-5 5 5 5-5M4 20h16"/></svg>Export</button>
        </div>

        <div class="cf-table-wrap">
            <table class="cf-table">
                <thead>
                    <tr><th>Nama Pelanggan</th><th>Nomor WhatsApp</th><th>Total Pesanan</th><th>Total Pengeluaran</th><th><span class="cf-th-aksi">Aksi</span></th></tr>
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

<!-- Modal tambah pelanggan -->
<div class="cf-wrap cf-modal" id="cfModal" role="dialog" aria-modal="true" aria-labelledby="cfModalTitle">
    <form class="cf-card cf-form" action="../pelanggan/proses_tambah" method="POST">
        <button class="cf-close" type="button" onclick="cfModal(false)" aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <h3 id="cfModalTitle">Tambah Pelanggan</h3>
        <p class="cf-desc">Masukkan data pelanggan baru untuk mulai mencatat pesanan</p>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

        <div class="cf-group">
            <label for="cfName">Nama Lengkap <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                <input id="cfName" name="nama" required maxlength="100" placeholder="Contoh: Alyssa Naura" autocomplete="off">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfPhone">Nomor WhatsApp <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                <input id="cfPhone" type="tel" name="no_telepon" required maxlength="20" placeholder="Contoh: 0812-3456-7890" autocomplete="off">
            </div>
        </div>

        <div class="cf-actions">
            <button type="button" onclick="cfModal(false)">Batal</button>
            <button type="submit">Simpan Pelanggan</button>
        </div>
    </form>
</div>

<!-- Modal edit pelanggan -->
<div class="cf-wrap cf-modal" id="cfEditModal" role="dialog" aria-modal="true" aria-labelledby="cfEditTitle">
    <form class="cf-card cf-form" action="../pelanggan/proses_edit" method="POST">
        <button class="cf-close" type="button" onclick="cfEditModal(false)" aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <h3 id="cfEditTitle">Edit Pelanggan</h3>
        <p class="cf-desc">Perbarui data pelanggan, lalu simpan perubahan</p>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="id_pelanggan" id="cfEditId" value="">

        <div class="cf-group">
            <label for="cfEditName">Nama Lengkap <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                <input id="cfEditName" name="nama" required maxlength="100" placeholder="Contoh: Alyssa Naura" autocomplete="off">
            </div>
        </div>

        <div class="cf-group">
            <label for="cfEditPhone">Nomor WhatsApp <span>*</span></label>
            <div class="cf-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                <input id="cfEditPhone" type="tel" name="no_telepon" required maxlength="20" placeholder="Contoh: 0812-3456-7890" autocomplete="off">
            </div>
        </div>

        <div class="cf-actions">
            <button type="button" onclick="cfEditModal(false)">Batal</button>
            <button type="submit">Simpan Perubahan</button>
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
    const customers = <?= json_encode($pelanggan, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const flash = <?= json_encode($flash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let page = 1;
    let perPage = 5;
    const sortBy = { cfOrder: '', cfSpend: '' };

    const $ = id => document.getElementById(id);
    const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');

    const iconEdit = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';

    function filtered() {
        const q = $('cfSearch').value.toLowerCase().trim();
        const rows = customers.filter(c => [c.nama, c.wa, c.raw, c.kode].join(' ').toLowerCase().includes(q));
        const order = sortBy.cfOrder;
        const spend = sortBy.cfSpend;
        const key = order ? 'pesanan' : 'pengeluaran';
        const dir = order || spend;
        if (dir) rows.sort((a, b) => dir === 'desc' ? b[key] - a[key] : a[key] - b[key]);
        return rows;
    }

    function render() {
        const rows = filtered();
        const pages = Math.max(1, Math.ceil(rows.length / perPage));
        page = Math.min(Math.max(page, 1), pages);
        const visible = rows.slice((page - 1) * perPage, page * perPage);

        $('cfRows').innerHTML = visible.map(c => {
            const initials = c.nama.trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase();
            return `<tr>
                <td><div class="cf-person"><span class="cf-avatar cf-av-${c.warna}">${esc(initials)}</span><span class="cf-name">${esc(c.nama)}</span></div></td>
                <td>${esc(c.wa)}</td>
                <td>${c.pesanan} Pesanan</td>
                <td>Rp ${c.pengeluaran.toLocaleString('id-ID')}</td>
                <td><button class="cf-edit" type="button" data-id="${c.id}" aria-label="Edit ${esc(c.nama)}">${iconEdit}Edit</button></td>
            </tr>`;
        }).join('') || '<tr><td colspan="5" class="cf-empty">Data pelanggan tidak ditemukan</td></tr>';

        $('cfInfo').innerHTML = `Menampilkan <b>${visible.length}</b> dari <b>${rows.length}</b> pelanggan`;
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

    // Tandai pilihan aktif dan ubah label tombol
    function pilih(id, value) {
        sortBy[id] = value;
        $(id).querySelectorAll('.cf-dd-item').forEach(item => {
            const aktif = item.dataset.value === value;
            item.setAttribute('aria-checked', aktif);
            if (aktif) $(id + 'Label').textContent = item.textContent.trim();
        });
    }

    ['cfOrder', 'cfSpend'].forEach(id => {
        $(id).onclick = e => {
            const item = e.target.closest('.cf-dd-item');
            if (!item) return;
            pilih(id === 'cfOrder' ? 'cfSpend' : 'cfOrder', '');
            pilih(id, item.dataset.value);
            reset();
            $(id + 'Btn').click(); // tutup dropdown Flowbite
        };
    });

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

    // Klik tombol Edit di tabel: isi form dengan data pelanggan terpilih
    $('cfRows').onclick = e => {
        const btn = e.target.closest('.cf-edit');
        if (!btn) return;
        const c = customers.find(x => x.id === Number(btn.dataset.id));
        if (!c) return;
        $('cfEditId').value = c.id;
        $('cfEditName').value = c.nama;
        $('cfEditPhone').value = c.telp;
        cfEditModal(true);
    };

    let noticeTimer = null;
    function tutupNotice() {
        const el = $('cfNotice');
        if (!el || !el.classList.contains('open')) return;
        clearTimeout(noticeTimer);
        noticeTimer = null;
        el.classList.add('closing');
        setTimeout(() => {
            el.classList.remove('open', 'closing');
        }, 250);
    }

    $('cfNotice').onclick = () => tutupNotice();

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { cfModal(false); cfEditModal(false); tutupNotice(); }
    });

       // ===== Export Excel (.xlsx) memakai ExcelJS =====
    function muatExcelJS() {
        if (window.ExcelJS) return Promise.resolve();
        return new Promise((ok, gagal) => {
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js';
            s.onload = ok;
            s.onerror = () => gagal(new Error('Library Excel gagal dimuat, periksa koneksi internet'));
            document.head.appendChild(s);
        });
    }

    async function buatXlsx(rows) {
        const garisTipis = { style: 'thin', color: { argb: 'FFD5E0EE' } };
        const garis = { top: garisTipis, left: garisTipis, bottom: garisTipis, right: garisTipis };
        const tengah = { horizontal: 'center', vertical: 'middle' };

        const wb = new ExcelJS.Workbook();
        const ws = wb.addWorksheet('Data Pelanggan', {
            views: [{ state: 'frozen', ySplit: 1, showGridLines: false }]
        });
        ws.columns = [{ width: 7 }, { width: 30 }, { width: 22 }, { width: 16 }, { width: 22 }];

        const head = ws.addRow(['No', 'Nama Pelanggan', 'Nomor WhatsApp', 'Total Pesanan', 'Total Pengeluaran']);
        head.height = 28;
        head.eachCell(cell => {
            cell.font = { bold: true, color: { argb: 'FFFFFFFF' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0085FF' } };
            cell.alignment = tengah;
            cell.border = garis;
        });

        let sumPesanan = 0, sumUang = 0;
        rows.forEach((c, i) => {
            const r = ws.addRow([i + 1, c.nama, c.wa, c.pesanan, c.pengeluaran]);
            r.height = 24;
            sumPesanan += c.pesanan;
            sumUang += c.pengeluaran;
            r.eachCell(cell => { cell.border = garis; });
            r.getCell(1).alignment = tengah;
            r.getCell(2).alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
            r.getCell(3).alignment = tengah;
            r.getCell(4).alignment = tengah;
            r.getCell(4).numFmt = '0';
            r.getCell(5).alignment = { horizontal: 'right', vertical: 'middle', indent: 1 };
            r.getCell(5).numFmt = '"Rp "#,##0';
        });

        const last = rows.length + 1;
        if (rows.length) {
            const t = ws.addRow([null, 'Total', null,
                { formula: `SUM(D2:D${last})`, result: sumPesanan },
                { formula: `SUM(E2:E${last})`, result: sumUang }]);
            t.height = 26;
            t.eachCell({ includeEmpty: true }, (cell, n) => {
                if (n > 5) return;
                cell.font = { bold: true, color: { argb: 'FF17243B' } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFEAF3FF' } };
                cell.border = garis;
                cell.alignment = n === 2 ? { horizontal: 'left', vertical: 'middle', indent: 1 }
                    : n === 5 ? { horizontal: 'right', vertical: 'middle', indent: 1 } : tengah;
            });
            t.getCell(4).numFmt = '0';
            t.getCell(5).numFmt = '"Rp "#,##0';
        }

        ws.autoFilter = `A1:E${last}`;
        return wb.xlsx.writeBuffer();
    }

    window.cfExport = async () => {
        const tombol = document.querySelector('.cf-export');
        try {
            tombol.disabled = true;
            await muatExcelJS();
            const buffer = await buatXlsx(filtered());
            const blob = new Blob([buffer], {
                type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'data-pelanggan.xlsx';
            a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 1000);
        } catch (err) {
            alert('Export gagal: ' + err.message);
        } finally {
            tombol.disabled = false;
        }
    };

    // [judul, keterangan]
    const notices = {
        success: ['Pelanggan berhasil ditambahkan', 'data pelanggan tersimpan pada daftar pelanggan'],
        duplicate: ['Nomor WhatsApp sudah terdaftar', 'gunakan nomor lain atau cek daftar pelanggan'],
        invalid: ['Data belum lengkap', 'nama dan nomor WhatsApp wajib diisi'],
        error: ['Data pelanggan gagal disimpan', 'silakan coba lagi'],
        edit_success: ['Data pelanggan berhasil diperbarui', 'perubahan tersimpan pada daftar pelanggan'],
        edit_duplicate: ['Nomor WhatsApp sudah terdaftar', 'gunakan nomor lain untuk pelanggan ini'],
        edit_invalid: ['Data belum lengkap', 'nama dan nomor WhatsApp wajib diisi'],
        edit_notfound: ['Pelanggan tidak ditemukan', 'data mungkin sudah dihapus, muat ulang halaman'],
        edit_error: ['Perubahan gagal disimpan', 'silakan coba lagi']
    };

    render();

    if (Object.prototype.hasOwnProperty.call(notices, flash)) {
        const [judul, keterangan] = notices[flash];
        const sukses = flash === 'success' || flash === 'edit_success';
        const noticeEl = $('cfNotice');
        $('cfNoticeText').textContent = judul;
        $('cfNoticeDesc').textContent = keterangan;
        $('cfNoticeIcon').setAttribute('d', sukses ? 'm5 12 5 5 9-10' : 'M6 6l12 12M18 6 6 18');
        $('cfNoticeCard').classList.toggle('gagal', !sukses);
        noticeEl.classList.remove('closing');
        noticeEl.classList.add('open');
        clearTimeout(noticeTimer);
        noticeTimer = setTimeout(tutupNotice, 2500);
        if (window.history && window.history.replaceState) {
            history.replaceState(null, '', location.pathname);
        }
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>