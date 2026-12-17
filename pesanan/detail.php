<?php
$title = 'Rincian Pesanan';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_nota_thermal_partial.php';

// Otorisasi peran: hanya pemilik dan karyawan (serta alias sesi lama 'admin')
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
    header('Location: ' . $base . '');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

// Pesanan yang dibuka (jangkar)
$stmtAnchor = $pdo->prepare("SELECT id_pesanan, id_pelanggan, tanggal_pesan, token_nota FROM pesanan WHERE id_pesanan = :id");
$stmtAnchor->execute(['id' => $id]);
$anchor = $stmtAnchor->fetch();

if (!$anchor) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

// Semua pesanan dalam 1 kali transaksi (berdasarkan token_nota atau pelanggan + waktu pesan)
if (!empty($anchor['token_nota'])) {
    $stmtGrup = $pdo->prepare(
        "SELECT p.*,
                pl.nama AS nama_pelanggan,
                pl.no_telepon AS no_pelanggan,
                u.nama AS nama_karyawan,
                (SELECT string_agg(l.nama_layanan, ', ')
                   FROM detail_pesanan d
                   JOIN layanan l ON l.id_layanan = d.id_layanan
                  WHERE d.id_pesanan = p.id_pesanan) AS nama_layanan,
                (SELECT COALESCE(SUM(d.qty), 0)
                   FROM detail_pesanan d
                  WHERE d.id_pesanan = p.id_pesanan) AS total_qty
           FROM pesanan p
           JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
           LEFT JOIN pengguna u ON u.id_pengguna = p.id_pengguna
          WHERE p.token_nota = :token
          ORDER BY p.id_pesanan ASC"
    );
    $stmtGrup->execute(['token' => $anchor['token_nota']]);
    $daftarPesanan = $stmtGrup->fetchAll();
} else {
    $stmtGrup = $pdo->prepare(
        "SELECT p.*,
                pl.nama AS nama_pelanggan,
                pl.no_telepon AS no_pelanggan,
                u.nama AS nama_karyawan,
                (SELECT string_agg(l.nama_layanan, ', ')
                   FROM detail_pesanan d
                   JOIN layanan l ON l.id_layanan = d.id_layanan
                  WHERE d.id_pesanan = p.id_pesanan) AS nama_layanan,
                (SELECT COALESCE(SUM(d.qty), 0)
                   FROM detail_pesanan d
                  WHERE d.id_pesanan = p.id_pesanan) AS total_qty
           FROM pesanan p
           JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
           LEFT JOIN pengguna u ON u.id_pengguna = p.id_pengguna
          WHERE p.id_pelanggan = :pel AND p.tanggal_pesan = :tgl
          ORDER BY p.id_pesanan ASC"
    );
    $stmtGrup->execute(['pel' => $anchor['id_pelanggan'], 'tgl' => $anchor['tanggal_pesan']]);
    $daftarPesanan = $stmtGrup->fetchAll();
}

if (!$daftarPesanan) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

$pesananPertama = $daftarPesanan[0];

// Rincian layanan per pesanan (untuk ringkasan di kolom kanan & nota thermal)
$stmtRincian = $pdo->prepare(
    "SELECT d.qty, d.harga_satuan, l.nama_layanan, l.satuan
       FROM detail_pesanan d
       JOIN layanan l ON l.id_layanan = d.id_layanan
      WHERE d.id_pesanan = :id
      ORDER BY d.id_detail_pesanan ASC"
);
$maxJam = 0;
foreach ($daftarPesanan as $k => $ps) {
    try {
        $stmtRincian->execute(['id' => $ps['id_pesanan']]);
        $daftarPesanan[$k]['rincian'] = $stmtRincian->fetchAll();
    } catch (Exception $e) {
        // fallback bila query rincian gagal
        $stmtAlt = $pdo->prepare(
            "SELECT d.qty, d.harga_satuan, l.nama_layanan, l.satuan
               FROM detail_pesanan d JOIN layanan l ON l.id_layanan = d.id_layanan
              WHERE d.id_pesanan = :id"
        );
        $stmtAlt->execute(['id' => $ps['id_pesanan']]);
        $daftarPesanan[$k]['rincian'] = $stmtAlt->fetchAll();
    }
    if (!empty($ps['estimasi_selesai'])) {
        $jam = (int) round((strtotime($ps['estimasi_selesai']) - strtotime($ps['tanggal_pesan'])) / 3600);
        $maxJam = max($maxJam, $jam);
    }
}
$pesananSiap = $maxJam <= 0 ? '' : ($maxJam < 24 ? "dalam {$maxJam} jam" : 'dalam ' . (int) ceil($maxJam / 24) . ' hari');
$rpEn = fn($n) => number_format((float) $n, 0, '.', ',');

// Ringkasan gabungan & data Nota Thermal bersama
$totalBerat = 0.0;
$namaLayanan = [];
foreach ($daftarPesanan as $ps) {
    $totalBerat += (float) $ps['total_qty'];
    foreach (explode(', ', (string) $ps['nama_layanan']) as $nm) {
        if ($nm !== '' && !in_array($nm, $namaLayanan, true)) {
            $namaLayanan[] = $nm;
        }
    }
}

$notaData         = pesanan_siapkan_data_nota_thermal($pdo, $daftarPesanan);
$daftarPesanan    = $notaData['daftarPesanan'];
$semuaLunas       = $notaData['semuaLunas'];
$sebagianLunas    = $notaData['sebagianLunas'];
$statusBayarLabel = $notaData['statusBayarLabel'];
$totalHarga       = $notaData['totalHarga'];
$totalTerbayar    = $notaData['totalTerbayar'];
$sisaTagihanTotal = $notaData['sisaTagihanTotal'];
$teksBayar        = $notaData['teksBayar'];
$isMulti          = $notaData['isMulti'];
$kodeInduk        = $notaData['kodeInduk'];
$subCodes         = $notaData['subCodes'];
$linkWa           = $notaData['linkWa'];

// Alur status
$urutan  = ['diterima' => 1, 'diproses' => 2, 'selesai' => 3, 'diambil' => 4];
$nextMap = ['diterima' => 'diproses', 'diproses' => 'selesai', 'selesai' => 'diambil', 'diambil' => null];
$prevMap = ['diterima' => null, 'diproses' => 'diterima', 'selesai' => 'diproses', 'diambil' => 'selesai'];

// Pesanan yang baru diubah statusnya (untuk tombol Undo di notifikasi)
$statusAnchor   = strtolower((string) ($pdo->query("SELECT status FROM pesanan WHERE id_pesanan = " . (int) $anchor['id_pesanan'])->fetchColumn()));
$previousStatus = $prevMap[$statusAnchor] ?? null;

// Tanggal format Indonesia
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$ts = strtotime($pesananPertama['tanggal_pesan']);
$tanggalPesan = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);

$flashSukses = $_SESSION['flash_sukses'] ?? null;
$flashError  = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_sukses'], $_SESSION['flash_error']);

$breadcrumb = [
    ['label' => 'Pesanan', 'url' => 'pesanan'],
    ['label' => 'Rincian Pesanan', 'url' => ''],
];

// Ikon stepper
function ikonStep(string $tipe, string $warna): string
{
    switch ($tipe) {
        case 'check':
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="display:block;"><path d="M5 13l4 4L19 7" stroke="' . $warna . '" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        case 'mesin':
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="display:block;"><rect x="4" y="2" width="16" height="20" rx="3" stroke="' . $warna . '" stroke-width="2.4"/><circle cx="12" cy="14" r="4" stroke="' . $warna . '" stroke-width="2.4"/><path d="M8 6h.01M12 6h.01" stroke="' . $warna . '" stroke-width="2.6" stroke-linecap="round"/></svg>';
        case 'keranjang':
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="display:block;"><rect x="3" y="4" width="18" height="5" rx="1.5" stroke="' . $warna . '" stroke-width="2.4"/><path d="M5 9v9a2 2 0 002 2h10a2 2 0 002-2V9M10 13h4" stroke="' . $warna . '" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        default:
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" style="display:block;"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" stroke="' . $warna . '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
}

// Ilustrasi mesin cuci
function ilustrasiCuci(): string
{
    return '<svg width="110" height="64" viewBox="0 0 160 92" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:block;">
        <rect x="34" y="4" width="62" height="78" rx="8" fill="#F0F9FF" stroke="#93C5FD" stroke-width="2"/>
        <rect x="34" y="4" width="62" height="10" rx="3" fill="#E0F2FE"/>
        <circle cx="65" cy="46" r="19" fill="#FFFFFF" stroke="#93C5FD" stroke-width="2.5"/>
        <circle cx="65" cy="46" r="14" fill="#0085FF"/>
        <circle cx="65" cy="46" r="6" fill="#2563EB"/>
        <circle cx="44" cy="9" r="2" fill="#38BDF8"/>
        <path d="M104 46h38l-4 32a5 5 0 01-5 4h-20a5 5 0 01-5-4z" fill="#BAE6FD" stroke="#38BDF8" stroke-width="2"/>
        <circle cx="118" cy="42" r="8" fill="#E0F2FE"/>
        <circle cx="130" cy="40" r="7" fill="#F0F9FF"/>
        <rect x="12" y="62" width="14" height="10" rx="2" fill="#F59E0B"/>
        <path d="M18 62c-5-6-3-12 0-16 3 4 5 10 0 16z" fill="#4ADE80"/>
        <rect x="100" y="14" width="6" height="12" rx="2" fill="#38BDF8"/>
    </svg>';
}

$stepNodes = [
    ['label' => 'Diterima', 'icon' => 'check'],
    ['label' => 'Diproses', 'icon' => 'mesin'],
    ['label' => 'Selesai',  'icon' => 'keranjang'],
    ['label' => 'Diambil',  'icon' => 'kotak'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .dt-grid { display: grid; grid-template-columns: 2.08fr 1fr; gap: 24px; align-items: start; }
    .dt-left { display: flex; flex-direction: column; gap: 24px; min-width: 0; }
    .dt-card { background: #fff; border-radius: 20px; padding: 22px 24px 24px; box-shadow: 0 1px 3px rgba(0,0,0,.05); box-sizing: border-box; }
    .dt-top { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
    .dt-pill { display: inline-block; padding: 4px 14px; border-radius: 9999px; font-size: 11px; font-weight: 600; }
    .dt-pill.pending { background: #FEF3C7; color: #D97706; }
    .dt-pill.selesai { background: #D1FAE5; color: #047857; }
    .dt-pill.bayar-ok { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
    .dt-pill.bayar-no { background: #FFFBEB; color: #D97706; border: 1px solid #FDE68A; }
    .dt-nama { font-size: 20px; font-weight: 600; color: #111827; line-height: 1.3; margin: 10px 0 0; }
    .dt-meta { font-size: 12px; color: #9CA3AF; margin: 4px 0 0; }
    .dt-inner { margin-top: 18px; border: 1px solid #EEF2F7; border-radius: 18px; padding: 22px 24px 24px; box-shadow: 0 1px 3px rgba(0,0,0,.03); }
    .dt-inner-head { display: flex; align-items: center; justify-content: space-between; }
    .dt-inner-title { font-size: 16px; font-weight: 600; color: #111827; margin: 0; }
    .dt-badge { padding: 5px 14px; border-radius: 9999px; font-size: 11px; font-weight: 500; background: #E0F2FE; color: #0085FF; }
    .dt-stepper { display: flex; margin: 30px 0 32px; }
    .dt-node { flex: 1; display: flex; flex-direction: column; align-items: center; position: relative; }
    .dt-line { position: absolute; top: 13px; right: 50%; width: 100%; height: 2px; z-index: 0; }
    .dt-circle { position: relative; z-index: 1; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
    .dt-node-label { margin-top: 8px; font-size: 12px; font-weight: 400; }
    .dt-btn { display: block; width: 100%; padding: 12px 20px; border-radius: 12px; border: none; background: #0085FF; color: #fff; font-size: 14px; font-weight: 500; text-align: center; cursor: pointer; font-family: inherit; }
    .dt-btn:hover { background: #0070d8; }
    .dt-btn:disabled { background: #CBD5E1; color: #64748B; cursor: not-allowed; }
    .dt-btn-pay { display: block; width: 100%; padding: 11px 20px; border-radius: 12px; border: 1.5px solid #F59E0B; background: #FFFBEB; color: #B45309; font-size: 13px; font-weight: 600; text-align: center; cursor: pointer; font-family: inherit; }
    .dt-btn-pay:hover { background: #FEF3C7; }
    .dt-actions { display: flex; flex-direction: column; gap: 10px; }
    .dt-lock-note { font-size: 11.5px; color: #B45309; text-align: center; margin: 2px 0 0; }
    .dt-done { display: flex; align-items: center; justify-content: center; gap: 8px; color: #15803D; font-size: 13px; font-weight: 600; padding: 12px 0 0; }
    .dt-opsi-metode { position: relative; display: flex; align-items: center; justify-content: center; height: 52px; border: 2px solid #E5E7EB; border-radius: 16px; background: #FFFFFF; cursor: pointer; transition: border-color .15s; font-size: 14px; font-weight: 500; color: #334155; }
    .dt-opsi-metode:hover { border-color: #CBD5E1; }
    .dt-opsi-metode:has(input:checked) { border-color: #0085FF; color: #0085FF; background: #F0F7FF; }
    .dt-opsi-metode input { position: absolute; opacity: 0; width: 1px; height: 1px; pointer-events: none; }

    .dt-right { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    .dt-add { display: flex; align-items: center; justify-content: center; height: 46px; box-sizing: border-box; border: 1.5px solid #0085FF; border-radius: 14px; background: #fff; color: #0085FF; font-size: 13px; font-weight: 600; text-decoration: none; }
    .dt-add:hover { background: #f0f7ff; }
    .dt-sum { background: #fff; border-radius: 16px; padding: 22px 22px 20px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    .dt-sum-title { font-size: 14px; font-weight: 700; color: #111827; margin: 0; padding-bottom: 16px; border-bottom: 1px solid #EEF2F7; margin-bottom: 18px; }
    .dt-row { display: flex; justify-content: space-between; gap: 12px; font-size: 12px; margin-bottom: 14px; line-height: 1.3; min-height: 16px; }
    .dt-row .k { color: #374151; }
    .dt-row .v { color: #111827; font-weight: 500; text-align: right; max-width: 65%; word-break: break-word; overflow-wrap: anywhere; }
    .dt-sep { border: 0; border-top: 1px solid #EEF2F7; margin: 4px 0 14px; }
    .dt-total { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; padding-top: 20px; border-top: 1px solid #EEF2F7; }
    .dt-total .k { font-size: 13px; font-weight: 700; color: #111827; }
    .dt-total .v { font-size: 15px; font-weight: 700; color: #0085FF; }
    .dt-sum-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 20px; }
    .dt-wa { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 11px 16px; border-radius: 12px; border: 1px solid #6EE7B7; color: #059669; font-weight: 600; font-size: 12.5px; text-align: center; background: #ECFDF5; text-decoration: none; box-sizing: border-box; transition: background-color .15s; }
    .dt-wa:hover { background: #D1FAE5; }
    .dt-nota { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 11px 16px; border-radius: 12px; border: 1px solid #0085FF; color: #FFFFFF; font-weight: 600; font-size: 12.5px; text-align: center; background: #0085FF; text-decoration: none; cursor: pointer; font-family: inherit; box-sizing: border-box; box-shadow: 0 3px 8px rgba(0,133,255,.22); transition: background-color .15s; }
    .dt-nota:hover { background: #0070D8; }
    .dt-semua { display: block; margin-top: 14px; text-align: center; font-size: 12px; color: #6B7280; font-weight: 500; text-decoration: none; }

    @media (max-width: 900px) {
        .dt-grid { grid-template-columns: 1fr; }
        .dt-top svg { display: none; }
    }
</style>

<?php pesanan_render_style_thermal('.dt-grid, #modalKonfirmasi, #modalBayarDetail'); ?>

<!-- Alert notifikasi flash -->
<?php if ($flashSukses): ?>
    <div class="no-print" style="margin-bottom: 20px; padding: 16px; background-color: #ECFDF5; border: 1px solid #BBF7D0; color: #166534; font-size: 14px; border-radius: 12px; display: flex; align-items: center; justify-content: space-between;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <svg width="20" height="20" viewBox="0 0 20 20" style="flex-shrink: 0;">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" fill="#166534"/>
            </svg>
            <span style="font-weight: 500;"><?php echo e($flashSukses); ?></span>
        </div>
        <div style="display: flex; align-items: center; gap: 8px;">
            <?php if ($previousStatus): ?>
                <form action="<?php echo $base; ?>pesanan/proses_undo" method="post" style="display: flex; align-items: center;">
                    <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="id_pesanan" value="<?php echo (int) $anchor['id_pesanan']; ?>">
                    <button type="submit" style="color: #16A34A; font-weight: 700; font-size: 12px; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; padding: 4px; background: none; border: 0;">Undo</button>
                </form>
            <?php endif; ?>
            <button type="button" onclick="this.parentElement.parentElement.remove()" style="color: #65A30D; font-weight: 700; cursor: pointer; padding: 4px; background: none; border: 0;">&times;</button>
        </div>
    </div>
<?php endif; ?>

<?php if ($flashError): ?>
    <div class="no-print" style="margin-bottom: 20px; padding: 16px; background-color: #FEF3C7; border: 1px solid #FCD34D; color: #92400E; font-size: 14px; border-radius: 12px; display: flex; align-items: center; justify-content: space-between;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <svg width="20" height="20" viewBox="0 0 20 20" style="flex-shrink: 0;">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" fill="#92400E"/>
            </svg>
            <span style="font-weight: 500;"><?php echo e($flashError); ?></span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" style="color: #CA8A04; font-weight: 700; cursor: pointer; padding: 4px; background: none; border: 0;">&times;</button>
    </div>
<?php endif; ?>

<div class="dt-grid">

    <!-- Kolom kiri: satu kartu progres per pesanan dalam transaksi ini -->
    <div class="dt-left">
        <?php foreach ($daftarPesanan as $ps): ?>
            <?php
            $st         = strtolower($ps['status']);
            $sb         = strtolower((string) $ps['status_bayar']);
            $psIsLunas  = ($sb === 'lunas');
            $stepNow    = $urutan[$st] ?? 1;
            $nextSt     = $nextMap[$st] ?? null;
            $idPs       = (int) $ps['id_pesanan'];
            $sisaPs     = (float) ($ps['sisa_tagihan'] ?? $ps['total_harga']);
            $hargaPs    = (float) $ps['total_harga'];
            $lockedTake = ($nextSt === 'diambil' && !$psIsLunas);
            ?>
            <div class="dt-card">
                <div class="dt-top">
                    <div>
                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 6px;">
                            <?php if ($st === 'diambil'): ?>
                                <span class="dt-pill selesai">Pesanan Selesai</span>
                            <?php else: ?>
                                <span class="dt-pill pending">Pending</span>
                            <?php endif; ?>
                            <?php if ($psIsLunas): ?>
                                <span class="dt-pill bayar-ok">Lunas · Rp <?php echo $rpEn($hargaPs); ?></span>
                            <?php else: ?>
                                <span class="dt-pill bayar-no">Belum Lunas · Rp <?php echo $rpEn($sisaPs); ?></span>
                            <?php endif; ?>
                            <?php if (count($daftarPesanan) > 1 || strpos($ps['kode_pesanan'], '-') !== false): ?>
                                <span style="background: #EBF5FF; color: #0085FF; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 9999px; border: 1px solid #BFDBFE;">
                                    Sub ID: <?php echo e($ps['kode_pesanan']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <h1 class="dt-nama"><?php echo e($ps['nama_layanan'] ?: 'Cuci + Setrika'); ?></h1>
                        <p class="dt-meta">
                            <?php echo e($ps['kode_pesanan']); ?> · <?php echo e($ps['nama_pelanggan']); ?> · <?php echo (float) $ps['total_qty']; ?> kg · pesanan dibuat <?php echo $tanggalPesan; ?>
                        </p>
                    </div>
                    <div style="flex-shrink: 0;"><?php echo ilustrasiCuci(); ?></div>
                </div>

                <div class="dt-inner">
                    <div class="dt-inner-head">
                        <h2 class="dt-inner-title">Status Pengerjaan</h2>
                        <span class="dt-badge"><?php echo ucfirst($st); ?></span>
                    </div>

                    <div class="dt-stepper">
                        <?php foreach ($stepNodes as $idx => $node): ?>
                            <?php
                            $stepNum = $idx + 1;
                            $isDone  = ($stepNum <= $stepNow);
                            ?>
                            <div class="dt-node">
                                <?php if ($idx > 0): ?>
                                    <div class="dt-line" style="background-color: <?php echo $isDone ? '#0085FF' : '#E5E7EB'; ?>;"></div>
                                <?php endif; ?>
                                <div class="dt-circle" style="background-color: <?php echo $isDone ? '#0085FF' : '#E8EEF5'; ?>;">
                                    <?php echo ikonStep($node['icon'], $isDone ? '#FFFFFF' : '#9CA3AF'); ?>
                                </div>
                                <span class="dt-node-label" style="color: <?php echo $isDone ? '#111827' : '#6B7280'; ?>;"><?php echo $node['label']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="dt-actions">
                        <?php if (!$psIsLunas): ?>
                            <button type="button" class="dt-btn-pay"
                                    onclick="bukaModalBayarDetail(<?php echo $idPs; ?>, '<?php echo e($ps['kode_pesanan']); ?>', '<?php echo e($ps['nama_layanan'] ?: 'Laundry'); ?>', <?php echo $sisaPs; ?>)">
                                Bayar Sub-Pesanan (Rp <?php echo $rpEn($sisaPs); ?>)
                            </button>
                        <?php endif; ?>

                        <?php if ($nextSt): ?>
                            <?php if ($lockedTake): ?>
                                <button type="button" class="dt-btn" disabled>
                                    Ubah Ke Diambil (Lunasi Dulu)
                                </button>
                                <p class="dt-lock-note">Sub-pesanan ini harus berstatus Lunas sebelum dapat diserahkan kepada pelanggan.</p>
                            <?php else: ?>
                                <form id="formUbah<?php echo $idPs; ?>" action="<?php echo $base; ?>pesanan/proses_edit" method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
                                    <input type="hidden" name="id_pesanan" value="<?php echo $idPs; ?>">
                                    <input type="hidden" name="status_tujuan" value="<?php echo e($nextSt); ?>">
                                    <button type="button" class="dt-btn"
                                            onclick="bukaModalKonfirmasi('formUbah<?php echo $idPs; ?>', '<?php echo e(ucfirst($st)); ?>', '<?php echo e(ucfirst($nextSt)); ?>')">
                                        Ubah Ke <?php echo ucfirst($nextSt); ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Kolom kanan -->
    <div class="dt-right">
        <a href="<?php echo $base; ?>pesanan/tambah" class="dt-add">+ Tambah Pesanan</a>

        <div class="dt-sum">
            <h2 class="dt-sum-title">Ringkasan Pesanan</h2>

            <?php if (count($daftarPesanan) > 1): ?>
                <?php
                $kodeInduk = preg_replace('/-[0-9]+$/', '', $pesananPertama['kode_pesanan']);
                $subCodes = implode(', ', array_column($daftarPesanan, 'kode_pesanan'));
                ?>
                <div class="dt-row"><span class="k">Nomor Nota Induk</span><span class="v" style="font-weight: 700; color: #0085FF;"><?php echo e($kodeInduk); ?></span></div>
                <div class="dt-row"><span class="k">Sub Pesanan</span><span class="v"><?php echo e($subCodes); ?></span></div>
                <hr class="dt-sep">
            <?php endif; ?>

            <div class="dt-row"><span class="k">Pelanggan</span><span class="v"><?php echo e($pesananPertama['nama_pelanggan']); ?></span></div>
            <div class="dt-row"><span class="k">Layanan</span><span class="v"><?php echo e(implode(', ', $namaLayanan) ?: '-'); ?></span></div>
            <div class="dt-row"><span class="k">Berat Total</span><span class="v"><?php echo (float) $totalBerat; ?> kg</span></div>
            <?php
            $catatanAll = [];
            foreach ($daftarPesanan as $ps) {
                if (!empty($ps['catatan'])) $catatanAll[] = trim($ps['catatan']);
            }
            if (!empty($catatanAll)):
            ?>
                <div class="dt-row"><span class="k">Catatan</span><span class="v"><?php echo e(implode(' | ', array_unique($catatanAll))); ?></span></div>
            <?php endif; ?>
            <hr class="dt-sep">
            <div class="dt-row"><span class="k">Pembayaran</span><span class="v"><?php echo e($metodeText ?: '-'); ?></span></div>
            <div class="dt-row">
                <span class="k">Status Pembayaran</span>
                <span class="v" style="font-weight: 700; color: <?php echo $semuaLunas ? '#047857' : ($sebagianLunas ? '#0369A1' : '#D97706'); ?>;"><?php echo e($statusBayarLabel); ?></span>
            </div>
            <?php if ($sebagianLunas): ?>
                <div class="dt-row"><span class="k">Sudah Dibayar</span><span class="v" style="color: #047857; font-weight: 600;">Rp <?php echo $rpEn($totalTerbayar); ?></span></div>
                <div class="dt-row"><span class="k">Sisa Tagihan</span><span class="v" style="color: #D97706; font-weight: 600;">Rp <?php echo $rpEn($sisaTagihanTotal); ?></span></div>
            <?php endif; ?>
            <div class="dt-row"><span class="k">Pesanan Siap</span><span class="v"><?php echo e($pesananSiap); ?></span></div>

            <div class="dt-total">
                <span class="k">Total</span>
                <span class="v">Rp <?php echo $rpEn($totalHarga); ?></span>
            </div>

            <div class="dt-sum-actions">
                <a href="<?php echo e($linkWa); ?>" target="_blank" rel="noopener" class="dt-wa">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm0 18.281c-1.484 0-2.938-.391-4.219-1.141l-.313-.188-3.125.813.844-3.047-.203-.313a8.268 8.268 0 0 1-1.266-4.438c0-4.578 3.719-8.297 8.281-8.297 4.578 0 8.297 3.719 8.297 8.297 0 4.563-3.719 8.297-8.297 8.297zm4.547-6.219c-.25-.125-1.469-.719-1.703-.813-.219-.078-.391-.125-.547.125-.172.25-.641.813-.781.969-.141.172-.297.188-.547.063-.25-.125-1.047-.391-2-1.234-.734-.656-1.234-1.469-1.375-1.719-.141-.25-.016-.391.109-.516.109-.109.25-.297.375-.438.125-.141.172-.25.25-.406.078-.172.047-.313-.016-.438-.063-.125-.547-1.344-.766-1.844-.203-.484-.406-.422-.547-.422h-.469c-.172 0-.438.063-.656.313-.234.25-.875.859-.875 2.078 0 1.234.891 2.422 1.016 2.594.125.172 1.75 2.672 4.25 3.75.594.25 1.063.406 1.422.516.594.188 1.141.156 1.563.094.484-.078 1.469-.609 1.688-1.188.203-.578.203-1.078.141-1.188-.063-.109-.234-.172-.484-.297z"/></svg>
                    <span>Kirim ke WhatsApp</span>
                </a>
                <button type="button" onclick="bukaModalThermal()" class="dt-nota">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span>Cetak Nota</span>
                </button>
            </div>
            <a href="<?php echo e($base); ?>pesanan" class="dt-semua">Semua Pesanan</a>
        </div>
    </div>
</div>

<!-- Popup konfirmasi ubah status -->
<div id="modalKonfirmasi" onclick="if (event.target === this) tutupModalKonfirmasi()"
     style="display: none; position: fixed; inset: 0; z-index: 50; background-color: rgba(15,23,42,0.4); align-items: center; justify-content: center; padding: 16px;">
    <div style="background-color: #FFFFFF; border-radius: 20px; width: 100%; max-width: 380px; padding: 28px 24px 24px; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.15);">
        <div style="width: 48px; height: 48px; margin: 0 auto; border-radius: 50%; background-color: #E0F2FE; display: flex; align-items: center; justify-content: center;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke="#0085FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <h3 style="font-size: 16px; font-weight: 600; color: #111827; margin-top: 16px;">Apakah anda yakin mengubah status progres cucian?</h3>
        <p style="font-size: 12px; color: #6B7280; margin-top: 6px;">
            Status akan berubah dari <strong id="modalDari"></strong> menjadi <strong id="modalKe"></strong>.
        </p>
        <div style="display: flex; gap: 12px; margin-top: 22px;">
            <button type="button" onclick="tutupModalKonfirmasi()"
                    style="flex: 1; padding: 11px 16px; border-radius: 12px; border: 1px solid #D1D5DB; background-color: #FFFFFF; color: #4B5563; font-size: 13px; font-weight: 500; cursor: pointer;">Batal</button>
            <button type="button" onclick="kirimUbahStatus()"
                    style="flex: 1; padding: 11px 16px; border-radius: 12px; border: none; background-color: #0085FF; color: #FFFFFF; font-size: 13px; font-weight: 600; cursor: pointer;">Ubah</button>
        </div>
    </div>
</div>

<!-- Popup pembayaran per sub-pesanan -->
<div id="modalBayarDetail" onclick="if (event.target === this) tutupModalBayarDetail()"
     style="display: none; position: fixed; inset: 0; z-index: 50; background-color: rgba(15,23,42,0.4); align-items: center; justify-content: center; padding: 16px;">
    <div style="background-color: #FFFFFF; border-radius: 24px; width: 100%; max-width: 460px; padding: 26px; box-shadow: 0 20px 50px rgba(15,23,42,0.22);">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px;">
            <h3 style="font-size: 18px; font-weight: 700; color: #1E293B; margin: 0;">Konfirmasi Pembayaran</h3>
            <button type="button" onclick="tutupModalBayarDetail()" aria-label="Tutup"
                    style="color: #94A3B8; background: none; border: 0; cursor: pointer; padding: 4px; display: flex;">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form action="<?php echo $base; ?>pesanan/bayar" method="post">
            <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="id_pesanan" id="bayarDetailId" value="">
            <input type="hidden" name="redirect" value="pesanan/detail?id=<?php echo (int) $anchor['id_pesanan']; ?>">

            <div style="background: #F0F6FE; border-radius: 16px; padding: 16px 18px; margin-bottom: 20px; display: flex; flex-direction: column; gap: 10px; font-size: 13.5px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="color: #64748B;">Kode Sub-Pesanan</span>
                    <span id="bayarDetailKode" style="font-weight: 700; color: #0A7DE0;">-</span>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="color: #64748B;">Layanan</span>
                    <span id="bayarDetailLayanan" style="color: #0F172A; font-weight: 500;">-</span>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="color: #64748B;">Tagihan Sub-Pesanan</span>
                    <span id="bayarDetailTotal" style="font-weight: 700; font-size: 17px; color: #0A7DE0;">Rp 0</span>
                </div>
            </div>

            <p style="font-size: 13.5px; font-weight: 700; color: #334155; margin: 0 0 10px;">Metode Pembayaran</p>
            <div style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 22px;">
                <?php foreach (['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'] as $v => $l): ?>
                    <label class="dt-opsi-metode">
                        <input type="radio" name="metode" value="<?php echo $v; ?>" required>
                        <span><?php echo $l; ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div style="display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="tutupModalBayarDetail()"
                        style="padding: 11px 18px; font-size: 14px; color: #475569; background: none; border: 0; cursor: pointer; border-radius: 12px;">Batal</button>
                <button type="submit"
                        style="padding: 12px 24px; font-size: 14px; font-weight: 600; color: #FFFFFF; background: #0085FF; border: 0; cursor: pointer; border-radius: 12px;">Konfirmasi Lunas</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Preview & Area Cetak Nota Fisik / Thermal (dengan Komponen QR Code Flowbite) -->
<?php pesanan_render_modal_nota_pelanggan($notaData, false); ?>

<script>
    let formAktif = null;
    function bukaModalKonfirmasi(idForm, dari, ke) {
        formAktif = idForm;
        document.getElementById('modalDari').textContent = dari;
        document.getElementById('modalKe').textContent = ke;
        document.getElementById('modalKonfirmasi').style.display = 'flex';
    }
    function tutupModalKonfirmasi() {
        document.getElementById('modalKonfirmasi').style.display = 'none';
        formAktif = null;
    }
    function kirimUbahStatus() {
        if (formAktif) document.getElementById(formAktif).submit();
    }
    function bukaModalBayarDetail(id, kode, layanan, total) {
        document.getElementById('bayarDetailId').value = id;
        document.getElementById('bayarDetailKode').textContent = kode;
        document.getElementById('bayarDetailLayanan').textContent = layanan;
        document.getElementById('bayarDetailTotal').textContent = 'Rp ' + Number(total).toLocaleString('id-ID');
        document.querySelectorAll('#modalBayarDetail input[name="metode"]').forEach(r => r.checked = false);
        document.getElementById('modalBayarDetail').style.display = 'flex';
    }
    function tutupModalBayarDetail() {
        document.getElementById('modalBayarDetail').style.display = 'none';
    }
    function bukaModalThermal() {
        document.body.setAttribute('data-print-target', 'pelanggan');
        document.getElementById('modalThermal').classList.add('show');
    }
    function tutupModalThermal() {
        document.getElementById('modalThermal').classList.remove('show');
        document.body.removeAttribute('data-print-target');
    }
    function cetakThermal() {
        document.body.setAttribute('data-print-target', 'pelanggan');
        if (typeof window.fastwashSyncThermalPageSize === 'function') {
            window.fastwashSyncThermalPageSize('pelanggan');
        }
        window.print();
    }
    async function salinLinkNotaQr() {
        const input  = document.getElementById('nota-qr-link');
        const defIco = document.getElementById('qrCopyDefault');
        const okIco  = document.getElementById('qrCopySuccess');
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (err) {
            input.select();
            document.execCommand('copy');
        }
        if (defIco && okIco) {
            defIco.classList.add('hidden');
            okIco.classList.remove('hidden');
            setTimeout(() => {
                okIco.classList.add('hidden');
                defIco.classList.remove('hidden');
            }, 1800);
        }
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            tutupModalKonfirmasi();
            tutupModalBayarDetail();
            tutupModalThermal();
        }
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>