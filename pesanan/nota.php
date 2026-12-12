<?php
$title = 'Nota Pesanan';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/qrcode.php';

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
    header('Location: ' . $base);
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

// Data pesanan + pelanggan + kasir
$stmt = $pdo->prepare(
    "SELECT p.*,
            pl.nama AS nama_pelanggan,
            pl.no_telepon AS no_pelanggan,
            u.nama AS nama_karyawan
       FROM pesanan p
       JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
       LEFT JOIN pengguna u ON u.id_pengguna = p.id_pengguna
      WHERE p.id_pesanan = :id"
);
$stmt->execute(['id' => $id]);
$pesanan = $stmt->fetch();

if (!$pesanan) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

// Rincian batch pesanan (mendukung transaksi gabungan multi-layanan via token_nota)
$batchPesanan = [$pesanan];
if (!empty($pesanan['token_nota'])) {
    $stmtBatch = $pdo->prepare(
        "SELECT p.*,
                pl.nama AS nama_pelanggan,
                pl.no_telepon AS no_pelanggan,
                u.nama AS nama_karyawan
           FROM pesanan p
           JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
           LEFT JOIN pengguna u ON u.id_pengguna = p.id_pengguna
          WHERE p.token_nota = :token
          ORDER BY p.id_pesanan ASC"
    );
    $stmtBatch->execute(['token' => $pesanan['token_nota']]);
    $resBatch = $stmtBatch->fetchAll();
    if (!empty($resBatch)) {
        $batchPesanan = $resBatch;
    }
}

$isMulti = count($batchPesanan) > 1;
$batchIds = array_column($batchPesanan, 'id_pesanan');
$placeholders = implode(',', array_fill(0, count($batchIds), '?'));

// Rincian layanan seluruh sub-pesanan dalam batch
$stmtDetail = $pdo->prepare(
    "SELECT d.id_pesanan, d.qty, d.harga_satuan, d.catatan, l.nama_layanan, l.satuan, p.kode_pesanan, p.status_bayar
       FROM detail_pesanan d
       JOIN layanan l ON l.id_layanan = d.id_layanan
       JOIN pesanan p ON p.id_pesanan = d.id_pesanan
      WHERE d.id_pesanan IN ($placeholders)
      ORDER BY d.id_pesanan ASC, d.id_detail_pesanan ASC"
);
$stmtDetail->execute($batchIds);
$daftarDetail = $stmtDetail->fetchAll();

// Transaksi pembayaran valid terakhir
$stmtTrx = $pdo->prepare(
    "SELECT * FROM riwayat_transaksi
      WHERE id_pesanan IN ($placeholders) AND status_transaksi = 'lunas'
      ORDER BY tanggal_bayar DESC LIMIT 1"
);
$stmtTrx->execute($batchIds);
$trx = $stmtTrx->fetch();

// Status lunas jika semua sub-pesanan lunas; sebagian jika hanya sebagian lunas
$isLunas         = true;
$jumlahLunas     = 0;
$totalHarga      = 0.0;
$catatanList     = [];

foreach ($batchPesanan as $sp) {
    if (strtolower((string) $sp['status_bayar']) === 'lunas') {
        $jumlahLunas++;
    } else {
        $isLunas = false;
    }
    $totalHarga      += (float) $sp['total_harga'];
    if (!empty($sp['catatan'])) {
        $catatanList[] = trim((string) $sp['catatan']);
    }
}
$catatanGabungan = !empty($catatanList) ? implode(' | ', array_unique($catatanList)) : '-';

// ---------- Helper format ----------
$bulanPanjang = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bulanPendek  = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

$tglPanjang = fn(string $d) => date('j', strtotime($d)) . ' ' . $bulanPanjang[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
$tglPendek  = fn(string $d) => date('d', strtotime($d)) . ' ' . $bulanPendek[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
$tglJam     = fn(string $d) => $tglPanjang($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
$tglJamPendek = fn(string $d) => $tglPendek($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
$rp         = fn($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

$kodeUtama     = $pesanan['kode_pesanan'];
$kodeInduk     = $isMulti ? preg_replace('/-[0-9]+$/', '', $kodeUtama) : $kodeUtama;
$kode          = $kodeInduk;
$waktuPesan    = $tglJam($pesanan['tanggal_pesan']);
$tanggalMasuk  = $tglPendek($pesanan['tanggal_pesan']);
$estimasi      = $pesanan['estimasi_selesai'] ? $tglPendek($pesanan['estimasi_selesai']) : '-';
$kasir         = $pesanan['nama_karyawan'] ?: '-';

// Metode & referensi pembayaran
$metodeKey = $trx ? strtolower($trx['jenis_pembayaran']) : '';
$metodeLabel = ['tunai' => 'TUNAI', 'qris' => 'QRIS', 'transfer' => 'TRANSFER'][$metodeKey] ?? strtoupper($metodeKey);
$waktuBayarRaw    = ($trx && !empty($trx['tanggal_bayar'])) ? $trx['tanggal_bayar'] : $pesanan['tanggal_pesan'];
$waktuBayar       = $tglJam($waktuBayarRaw);
$waktuBayarPendek = $tglJamPendek($waktuBayarRaw);

$noRef = $trx['no_referensi'] ?? $trx['kode_referensi'] ?? $trx['kode_transaksi'] ?? null;
if (!$noRef) {
    $prefix = ['tunai' => 'CS', 'qris' => 'QR', 'transfer' => 'TF'][$metodeKey] ?? 'TX';
    $noRef = $prefix . '-' . preg_replace('/\D/', '', $kodeUtama) . '-FW';
}

// Link WhatsApp ke pelanggan
$noWa = preg_replace('/\D/', '', (string) $pesanan['no_pelanggan']);
if (str_starts_with($noWa, '0')) {
    $noWa = '62' . substr($noWa, 1);
} elseif (str_starts_with($noWa, '8')) {
    $noWa = '628' . substr($noWa, 1);
}

// Pastikan setiap nota memiliki token acak unik (agar QR Code selalu unik & dapat dibuka di website)
$tokenNota = trim((string) ($pesanan['token_nota'] ?? ''));
if ($tokenNota === '' || !preg_match('/^[a-f0-9]{32}$/i', $tokenNota)) {
    $tokenNota = bin2hex(random_bytes(16));
    $stmtSetToken = $pdo->prepare("UPDATE pesanan SET token_nota = ? WHERE id_pesanan IN ($placeholders)");
    $stmtSetToken->execute(array_merge([$tokenNota], $batchIds));
}

$notaBase = rtrim((string) (getenv('NOTA_BASE_URL') ?: getenv('APP_URL') ?: ''), '/');
if ($notaBase === '') {
    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
    $scriptDir = PHP_SAPI === 'cli-server' ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    $notaBase = $scheme . '://' . $host . $scriptDir;
}
$urlNota = $notaBase . '/nota/' . $tokenNota;

// Generate QR Code SVG unik (berformat komponen QR Code Flowbite) untuk tautan nota pelanggan
$qrSvgThermal = fastwash_qr_svg($urlNota, 'w-full h-full text-gray-900', 4);

// Hitung total pembayaran yang sah dari riwayat transaksi
$stmtSumBayar = $pdo->prepare(
    "SELECT COALESCE(SUM(jumlah_bayar), 0)
       FROM riwayat_transaksi
      WHERE id_pesanan IN ($placeholders) AND status_transaksi = 'lunas'"
);
$stmtSumBayar->execute($batchIds);
$totalBayar = (float) $stmtSumBayar->fetchColumn();
if ($totalBayar <= 0 && $isLunas) {
    $totalBayar = $totalHarga;
}
$isSebagian  = !$isLunas && ($jumlahLunas > 0 || $totalBayar > 0);
$sisaTagihan = max(0.0, round($totalHarga - $totalBayar, 2));

// Format komponen pesan WhatsApp
$tglPesanIso = date('Y-m-d H:i:s', strtotime($pesanan['tanggal_pesan']));
$statusBayarText = $isLunas ? 'Lunas' : ($isSebagian ? 'Bayar Sebagian' : 'Belum Lunas');
if ($metodeLabel && ($isLunas || $isSebagian)) {
    $statusBayarText .= ' (' . $metodeLabel . ')';
}
$statusPengerjaanText = ucfirst(strtolower((string) $pesanan['status']));
$noPelangganText = !empty($pesanan['no_pelanggan']) ? " ({$pesanan['no_pelanggan']})" : '';

$estText = '-';
if (!empty($pesanan['estimasi_selesai'])) {
    $durasiHari = max(1, (int) round((strtotime($pesanan['estimasi_selesai']) - strtotime($pesanan['tanggal_pesan'])) / 86400));
    $tglEst = date('Y-m-d', strtotime($pesanan['estimasi_selesai']));
    $estText = "{$durasiHari} Hari {$tglEst}";
}
$catatanText = $catatanGabungan;

$itemsText = '';
foreach ($daftarDetail as $d) {
    $subtotalItem = (float) $d['qty'] * (float) $d['harga_satuan'];
    $satuanItem = !empty($d['satuan']) ? $d['satuan'] : 'kg';
    $qtyItem = (float) $d['qty'];
    $subPfx = $isMulti ? "[{$d['kode_pesanan']}] " : "";
    $subPayTag = $isMulti ? (strtolower((string) $d['status_bayar']) === 'lunas' ? ' [Lunas]' : ' [Belum Lunas]') : '';
    $itemsText .= "{$subPfx}{$d['nama_layanan']} (" . $rp($d['harga_satuan']) . " x {$qtyItem}{$satuanItem}){$subPayTag}\n"
                . $rp($subtotalItem) . "\n";
}
$itemsText = rtrim($itemsText, "\n");

$linkDigitalText = '';
if (!empty($urlNota)) {
    $linkDigitalText = "\n\nCek status laundry anda dengan mengklik link :\n" . $urlNota;
}

$subPesananWa = '';
if ($isMulti) {
    $subPesananWa = "Sub Pesanan : " . implode(', ', array_column($batchPesanan, 'kode_pesanan')) . "\n";
}

$pesanWa = "Fast Wash Laundry Services\n"
         . "------------------------------\n"
         . "No Nota : {$kode}\n"
         . $subPesananWa
         . "Tanggal : {$tglPesanIso}\n"
         . "Pembayaran : {$statusBayarText}\n"
         . "Status : {$statusPengerjaanText}\n"
         . "Nama : {$pesanan['nama_pelanggan']}{$noPelangganText}\n"
         . "Est : {$estText}\n"
         . "Note : {$catatanText}\n"
         . "------------------------------\n"
         . "{$itemsText}\n"
         . "------------------------------\n"
         . "Total : " . $rp($totalHarga) . "\n"
         . "Bayar : " . $rp($totalBayar) . "\n"
         . ($sisaTagihan > 0 ? ("Sisa : " . $rp($sisaTagihan) . "\n") : '') . "\n"
         . "------------------------------\n"
         . "Syarat dan Ketentuan:\n"
         . "1. Pengambilan cucian harus disertai nota fisik / digital.\n"
         . "2. Komplain maksimal 1x24 jam setelah cucian diambil.\n"
         . "3. Item laundryan yang tidak diambil dalam 1 bulan di luar tanggung jawab kami.\n"
         . "------------------------------"
         . $linkDigitalText;

$linkWa = 'https://wa.me/' . $noWa . '?text=' . rawurlencode($pesanWa);

$breadcrumb = [
    ['label' => 'Pesanan', 'url' => 'pesanan'],
    ['label' => 'Rincian Pesanan', 'url' => 'pesanan/detail?id=' . $id],
    ['label' => 'Nota Pesanan', 'url' => ''],
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .nota-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; }
    .nota-btn { display: inline-flex; align-items: center; gap: 8px; height: 38px; padding: 0 20px; border-radius: 12px; font-size: 13px; font-weight: 500; text-decoration: none; cursor: pointer; box-sizing: border-box; font-family: inherit; }
    .nota-btn-wa { background: #fff; border: 1px solid #6ee7b7; color: #10b981; }
    .nota-btn-print { background: #0085ff; border: 1px solid #0085ff; color: #fff; box-shadow: 0 4px 10px rgba(0,133,255,.25); }

    .nota-card { background: #fff; border-radius: 28px; border: 1px solid #eef2f7; padding: 36px 38px; box-shadow: 0 1px 3px rgba(15,23,42,.04); margin-bottom: 40px; box-sizing: border-box; }
    .nota-dash { border: 0; border-top: 1px dashed #d1d5db; margin: 28px 0; }

    .nota-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 24px; }
    .nota-brand { display: flex; align-items: center; gap: 12px; }
    .nota-logo { width: 40px; height: 40px; border-radius: 50%; background: #0085ff; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .nota-brand-name { font-size: 20px; font-weight: 700; color: #0070d8; }
    .nota-addr { font-size: 11px; color: #6b7280; margin: 18px 0 0; line-height: 1.4; }
    .nota-addr + .nota-addr { margin-top: 6px; }
    .nota-addr b { font-weight: 500; color: #111827; }
    .nota-right { text-align: right; }
    .nota-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; font-size: 11px; font-weight: 600; }
    .nota-badge i { width: 6px; height: 6px; border-radius: 50%; display: inline-block; }
    .nota-badge-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #059669; }
    .nota-badge-ok i { background: #10b981; }
    .nota-badge-part { background: #f0f9ff; border: 1px solid #bae6fd; color: #0369a1; }
    .nota-badge-part i { background: #0284c7; }
    .nota-badge-no { background: #fffbeb; border: 1px solid #fcd34d; color: #d97706; }
    .nota-badge-no i { background: #f59e0b; }
    .nota-kode { font-size: 28px; font-weight: 800; color: #0f172a; margin-top: 8px; letter-spacing: -0.5px; line-height: 1.2; }
    .nota-tgl { font-size: 11px; color: #9ca3af; margin-top: 4px; }

    .nota-info { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; text-align: center; }
    .nota-info .lbl { font-size: 12px; color: #6b7280; }
    .nota-info .val { font-size: 13px; font-weight: 700; color: #111827; margin-top: 8px; }
    .nota-info .val.biru { color: #0085ff; }

    .nota-scroll { overflow-x: auto; }
    .nota-tbl { min-width: 560px; }
    .nota-row { display: grid; grid-template-columns: 1fr 150px 150px 130px; align-items: center; }
    .nota-row > div:not(:first-child) { text-align: center; }
    .nota-thead { font-size: 13px; color: #4b5563; padding: 16px 0; border-bottom: 1px solid #f1f5f9; border-top: 1px dashed #d1d5db; }
    .nota-trow { padding: 20px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
    .nota-svc { display: flex; align-items: center; gap: 12px; }
    .nota-svc-ico { width: 36px; height: 36px; border-radius: 10px; background: #eef4fb; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .nota-svc-nama { font-weight: 700; color: #1f2937; font-size: 13px; }
    .nota-svc-ket { font-size: 11px; color: #9ca3af; margin-top: 2px; }
    .nota-b { font-weight: 700; color: #1f2937; }
    .nota-m { color: #4b5563; }

    .nota-pay { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 24px; align-items: start; }
    .nota-box { background: #f3f8fe; border: 1px solid #dbeafe; border-radius: 16px; padding: 18px 20px; }
    .nota-box-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .nota-box-lbl { font-size: 11px; font-weight: 700; color: #1e3a8a; letter-spacing: .5px; }
    .nota-box-ver { font-size: 10px; font-weight: 600; color: #2563eb; background: #dbe8fb; border-radius: 999px; padding: 3px 10px; white-space: nowrap; }
    .nota-box-ref { display: flex; align-items: center; gap: 10px; margin-top: 12px; }
    .nota-box-met { font-size: 10px; font-weight: 700; color: #334155; background: #fff; border: 1px solid #cbd5e1; border-radius: 4px; padding: 2px 6px; }
    .nota-box-txt { font-size: 14px; font-weight: 700; color: #1f2937; }
    .nota-box-time { font-size: 11px; color: #9ca3af; margin-top: 8px; }
    .nota-box-foot { display: flex; align-items: center; gap: 8px; border-top: 1px solid #dbeafe; margin-top: 12px; padding-top: 12px; font-size: 11px; color: #6b7280; }

    .nota-tot-row { display: flex; justify-content: space-between; align-items: center; font-size: 13px; margin-bottom: 12px; }
    .nota-tot-row span:first-child { color: #4b5563; }
    .nota-tot-row span:last-child { font-weight: 600; color: #1f2937; }
    .nota-tot-line { border: 0; border-top: 1px dashed #1f2937; margin: 4px 0 12px; }
    .nota-total { display: flex; justify-content: space-between; align-items: center; }
    .nota-total .a { font-size: 13px; font-weight: 700; color: #0085ff; }
    .nota-total .b { font-size: 24px; font-weight: 800; color: #0085ff; }

    .nota-foot { margin-top: 24px; padding-top: 20px; border-top: 1px dashed #d1d5db; }
    .nota-foot p { margin: 0; }
    .nota-catatan { font-size: 11px; color: #4b5563; }
    .nota-catatan b, .nota-sk b { color: #1f2937; font-weight: 700; }
    .nota-sk { font-size: 11px; margin-top: 8px !important; }
    .nota-sk-txt { font-size: 10.5px; color: #9ca3af; line-height: 1.6; margin-top: 4px !important; padding-left: 14px; }
    .nota-thanks { font-size: 11px; font-weight: 500; color: #0085ff; margin-top: 12px !important; }

    /* ---------- Nota Fisik / Thermal (Sesuai desain assets/img/nota-thermal.png) ---------- */
    .th-overlay { display: none; position: fixed; inset: 0; z-index: 60; background: rgba(15, 23, 42, .55); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); align-items: center; justify-content: center; padding: 20px; overflow-y: auto; }
    .th-overlay.show { display: flex; }
    .th-dialog { background: #f8fafc; border-radius: 20px; width: 100%; max-width: 460px; max-height: calc(100vh - 40px); display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .28); border: 1px solid #e2e8f0; }
    .th-dialog-head { flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; background: #fff; border-bottom: 1px solid #e2e8f0; }
    .th-dialog-title { font-size: 15px; font-weight: 700; color: #0f172a; margin: 0; }
    .th-dialog-close { background: none; border: 0; color: #64748b; cursor: pointer; padding: 4px; border-radius: 8px; display: flex; }
    .th-dialog-close:hover { background: #f1f5f9; color: #0f172a; }
    .th-dialog-body { flex: 1 1 auto; min-height: 0; padding: 24px 16px; background: #e5e7eb; overflow-y: auto; display: block; }
    .th-dialog-foot { flex-shrink: 0; padding: 14px 20px 16px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 12px; }
    .th-foot-actions { display: flex; align-items: center; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
    .th-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 38px; padding: 0 16px; border-radius: 10px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; font-family: inherit; box-sizing: border-box; }
    .th-btn-sec { background: #fff; border: 1px solid #cbd5e1; color: #334155; }
    .th-btn-sec:hover { background: #f8fafc; }
    .th-btn-pri { background: #0085ff; border: 1px solid #0085ff; color: #fff; box-shadow: 0 4px 10px rgba(0, 133, 255, .25); }
    .th-btn-pri:hover { background: #0070d8; }

    /* Kertas Struk Thermal */
    #thermal-print-area {
        width: 320px;
        max-width: 100%;
        height: auto;
        margin: 0 auto;
        background: #ffffff;
        color: #111111;
        padding: 24px 20px 28px;
        box-sizing: border-box;
        font-family: "Courier New", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 11px;
        line-height: 1.45;
        box-shadow: 0 4px 18px rgba(15, 23, 42, .12);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .th-center { text-align: center; }
    .th-logo-wrap { display: flex; justify-content: center; margin-bottom: 8px; }
    .th-brand { font-size: 18px; font-weight: 700; letter-spacing: 0.14em; color: #000; margin: 0 0 4px; }
    .th-sub { font-size: 10px; color: #222; margin: 0; line-height: 1.4; }
    .th-status-pill {
        display: inline-block;
        background: #000000;
        color: #ffffff;
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.08em;
        padding: 4px 12px;
        margin: 12px 0 8px;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .th-kode { font-size: 12px; font-weight: 700; color: #000; margin: 0 0 2px; }
    .th-tgl { font-size: 10px; color: #333; margin: 0; }
    .th-dash { border: 0; border-top: 1px dashed #222; margin: 12px 0; }
    .th-solid { border: 0; border-top: 1px solid #111; margin: 8px 0; }
    .th-kv { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; margin: 3px 0; font-size: 10.5px; }
    .th-kv .k { color: #333; flex-shrink: 0; }
    .th-kv .v { color: #000; text-align: right; word-break: break-word; }
    .th-kv .v.bold { font-weight: 700; }
    .th-item { margin-bottom: 10px; }
    .th-item:last-child { margin-bottom: 0; }
    .th-item-name { font-weight: 700; color: #000; font-size: 11px; margin: 0; }
    .th-item-desc { font-size: 9.5px; color: #444; margin: 2px 0 3px; }
    .th-total-row { display: flex; justify-content: space-between; align-items: baseline; font-size: 12px; font-weight: 700; color: #000; margin: 4px 0 2px; }
    .th-qr-block { text-align: center; padding: 6px 0 2px; }
    .th-qr-box { width: 132px; height: 132px; margin: 0 auto; background: #ffffff; display: flex; align-items: center; justify-content: center; }
    .th-qr-box svg { width: 100%; height: 100%; display: block; color: #000000; }
    .th-qr-cap { font-size: 9.5px; color: #222; margin: 6px 0 0; }
    .th-copy-wrap { position: relative; width: 100%; }
    .th-copy-inp { width: 100%; box-sizing: border-box; background: #f8fafc; border: 1px solid #e2e8f0; color: #475569; font-size: 12px; border-radius: 10px; padding: 9px 40px 9px 12px; font-family: inherit; outline: none; }
    .th-copy-btn { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); background: transparent; border: 0; color: #64748b; border-radius: 8px; padding: 6px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
    .th-copy-btn:hover { background: #e2e8f0; color: #0f172a; }
    .th-note { font-size: 9.5px; color: #222; margin: 0 0 8px; line-height: 1.45; }
    .th-note b { color: #000; }
    .th-sk-title { font-size: 9.5px; font-weight: 700; color: #000; margin: 0 0 3px; }
    .th-sk-body { font-size: 9px; color: #222; margin: 0; line-height: 1.45; }
    .th-thanks { text-align: center; font-size: 10px; font-weight: 700; color: #000; margin: 0; line-height: 1.45; }

    @media (max-width: 820px) {
        .nota-pay { grid-template-columns: 1fr; gap: 24px; }
        .nota-info { grid-template-columns: repeat(2, 1fr); }
        .nota-card { padding: 24px 20px; }
        .nota-right { text-align: left; }
    }

    @media print {
        @page {
            size: auto;
            margin: 0;
        }
        html, body {
            width: 100% !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            overflow: visible !important;
        }
        body > .h-screen > aside,
        #sidebar-backdrop,
        header,
        .nota-actions,
        #areaNota,
        .th-dialog-head,
        .th-dialog-foot,
        .no-print {
            display: none !important;
        }
        body > .h-screen,
        body > .h-screen > div.flex-1,
        main {
            display: block !important;
            width: 100% !important;
            max-width: none !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            background: #ffffff !important;
        }
        #modalThermal {
            display: block !important;
            position: static !important;
            inset: auto !important;
            width: 100% !important;
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
            backdrop-filter: none !important;
        }
        .th-dialog,
        .th-dialog-body {
            display: block !important;
            position: static !important;
            max-width: none !important;
            max-height: none !important;
            width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            background: #ffffff !important;
            overflow: visible !important;
        }
        #thermal-print-area {
            width: 80mm !important;
            max-width: 100% !important;
            padding: 6mm 4mm 8mm !important;
            margin: 0 auto !important;
            box-shadow: none !important;
            border: 0 !important;
        }
        .th-qr-box {
            width: 34mm !important;
            height: 34mm !important;
        }
    }
</style>

<!-- Tombol aksi -->
<div class="nota-actions">
    <a href="<?php echo e($linkWa); ?>" target="_blank" rel="noopener" class="nota-btn nota-btn-wa">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
        <span>Kirim WhatsApp</span>
    </a>
    <button type="button" onclick="bukaModalThermal()" class="nota-btn nota-btn-print">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        <span>Cetak Nota Fisik / Thermal</span>
    </button>
</div>

<!-- Nota -->
<div id="areaNota" class="nota-card">

    <div class="nota-head">
        <div>
            <div class="nota-brand">
                <div class="nota-logo">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"><rect x="5" y="3" width="14" height="18" rx="3"/><circle cx="12" cy="14" r="4"/><path d="M8.5 6.5h.01M11.5 6.5h.01"/></svg>
                </div>
                <span class="nota-brand-name">Fast Wash</span>
            </div>
            <p class="nota-addr">Jl. Melati No. 12, Kota Malang</p>
            <p class="nota-addr">WhatsApp Customer Care: <b>0812-3456-7890</b></p>
        </div>

        <div class="nota-right">
            <?php if ($isLunas): ?>
                <span class="nota-badge nota-badge-ok"><i></i>LUNAS / PAID</span>
            <?php elseif ($isSebagian): ?>
                <span class="nota-badge nota-badge-part"><i></i>BAYAR SEBAGIAN</span>
            <?php else: ?>
                <span class="nota-badge nota-badge-no"><i></i>BELUM LUNAS / UNPAID</span>
            <?php endif; ?>
            <div class="nota-kode"><?php echo e($kode); ?></div>
            <?php if ($isMulti): ?>
                <div style="font-size: 11px; color: #0085FF; font-weight: 600; margin-top: 2px;">
                    Sub Pesanan: <?php echo e(implode(', ', array_column($batchPesanan, 'kode_pesanan'))); ?>
                </div>
            <?php endif; ?>
            <div class="nota-tgl"><?php echo e($waktuPesan); ?></div>
        </div>
    </div>

    <hr class="nota-dash">

    <div class="nota-info">
        <div><div class="lbl">Nama Pelanggan</div><div class="val"><?php echo e($pesanan['nama_pelanggan']); ?></div></div>
        <div><div class="lbl">Tanggal Masuk</div><div class="val"><?php echo e($tanggalMasuk); ?></div></div>
        <div><div class="lbl">Estimasi Selesai</div><div class="val biru"><?php echo e($estimasi); ?></div></div>
        <div><div class="lbl">Kasir / Petugas</div><div class="val"><?php echo e($kasir); ?></div></div>
    </div>

    <hr class="nota-dash" style="margin-bottom: 0;">

    <div class="nota-scroll">
        <div class="nota-tbl">
            <div class="nota-row nota-thead" style="border-top: 0;">
                <div>Layanan &amp; Deskripsi</div>
                <div>Jumlah / Berat</div>
                <div>Tarif Satuan</div>
                <div>Subtotal</div>
            </div>

            <?php foreach ($daftarDetail as $d): ?>
                <?php
                $qty      = (float) $d['qty'];
                $harga    = (float) $d['harga_satuan'];
                $satuan   = $d['satuan'] ?: 'kg';
                $subtotal = $qty * $harga;
                $ket      = trim((string) ($d['catatan'] ?? '')) ?: 'Pewangi: Ocean Fresh • Kemasan Plastik Rapi';
                ?>
                <div class="nota-row nota-trow">
                    <div class="nota-svc">
                        <div class="nota-svc-ico">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0085ff" stroke-width="2"><rect x="3" y="8" width="18" height="8" rx="2"/></svg>
                        </div>
                        <div>
                            <div class="nota-svc-nama">
                                <?php echo e($d['nama_layanan']); ?>
                                <?php if ($isMulti): ?>
                                    <span style="font-size: 11px; font-weight: 700; color: #0085FF; background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 9999px; padding: 2px 8px; margin-left: 6px;">
                                        <?php echo e($d['kode_pesanan']); ?>
                                    </span>
                                    <?php if (strtolower((string) $d['status_bayar']) === 'lunas'): ?>
                                        <span style="font-size: 10px; font-weight: 700; color: #047857; background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 9999px; padding: 2px 7px; margin-left: 4px;">Lunas</span>
                                    <?php else: ?>
                                        <span style="font-size: 10px; font-weight: 700; color: #D97706; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 9999px; padding: 2px 7px; margin-left: 4px;">Belum Lunas</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="nota-svc-ket"><?php echo e($ket); ?></div>
                        </div>
                    </div>
                    <div class="nota-b"><?php echo number_format($qty, 1, '.', ''); ?> <?php echo e($satuan); ?></div>
                    <div class="nota-m"><?php echo $rp($harga); ?> / <?php echo e($satuan); ?></div>
                    <div class="nota-b"><?php echo $rp($subtotal); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="nota-pay">
        <div class="nota-box">
            <div class="nota-box-top">
                <span class="nota-box-lbl">METODE PEMBAYARAN</span>
                <?php if ($isLunas): ?><span class="nota-box-ver">Otomatis Terverifikasi</span><?php endif; ?>
            </div>

            <?php if ($isLunas): ?>
                <div class="nota-box-ref">
                    <?php if ($metodeLabel !== ''): ?><span class="nota-box-met"><?php echo e($metodeLabel); ?></span><?php endif; ?>
                    <span class="nota-box-txt">Lunas - No. Ref: <?php echo e($noRef); ?></span>
                </div>
                <div class="nota-box-time">Divalidasi pada <?php echo e($waktuBayar); ?></div>
                <div class="nota-box-foot">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="#2563eb" style="flex-shrink:0;"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <span>Bukti pembayaran sah secara elektronik oleh Fast Wash System</span>
                </div>
            <?php elseif ($isSebagian): ?>
                <div class="nota-box-ref">
                    <?php if ($metodeLabel !== ''): ?><span class="nota-box-met"><?php echo e($metodeLabel); ?></span><?php endif; ?>
                    <span class="nota-box-txt" style="color:#0369a1;">Bayar Sebagian · Terbayar <?php echo $rp($totalBayar); ?></span>
                </div>
                <div class="nota-box-time">Sisa tagihan <?php echo $rp($sisaTagihan); ?> dapat dilunasi saat pengambilan sub-pesanan terkait.</div>
                <div class="nota-box-foot">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="#0284c7" style="flex-shrink:0;"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <span>Sub-pesanan yang sudah lunas dapat diambil lebih dahulu.</span>
                </div>
            <?php else: ?>
                <div class="nota-box-ref"><span class="nota-box-txt" style="color:#d97706;">Belum Lunas - Menunggu Pembayaran</span></div>
                <div class="nota-box-time">Silakan lakukan pembayaran saat pengambilan cucian.</div>
            <?php endif; ?>
        </div>

        <div>
            <div class="nota-total">
                <span class="a">Total Pembayaran</span>
                <span class="b"><?php echo $rp($totalHarga); ?></span>
            </div>
            <?php if ($isSebagian): ?>
                <div class="nota-tot-row" style="margin-top: 12px; margin-bottom: 6px;">
                    <span>Sudah Dibayar</span>
                    <span style="color: #047857;"><?php echo $rp($totalBayar); ?></span>
                </div>
                <div class="nota-tot-row" style="margin-bottom: 0;">
                    <span>Sisa Tagihan</span>
                    <span style="color: #d97706;"><?php echo $rp($sisaTagihan); ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="nota-foot">
        <p class="nota-catatan"><b>Catatan Pesanan:</b> <?php echo e($catatanGabungan); ?></p>
        <p class="nota-sk"><b>Syarat &amp; Ketentuan:</b></p>
        <p class="nota-sk-txt">Pengambilan barang wajib menunjukkan nota digital ini atau struk fisik. Klaim kehilangan atau kerusakan maksimal 1×24 jam sejak pesanan diterima. barang yang tidak diambil dalam tempo 30 hari di luar tanggung jawab kami.</p>
        <p class="nota-thanks">Terima kasih telah mempercayakan laundry Anda kepada Fast Wash!</p>
    </div>
</div>

<!-- Modal Preview & Area Cetak Nota Fisik / Thermal (dengan Komponen QR Code Flowbite) -->
<div id="modalThermal" class="th-overlay" onclick="if (event.target === this) tutupModalThermal()">
    <div class="th-dialog" role="dialog" aria-modal="true" aria-labelledby="modalThermalTitle">
        <div class="th-dialog-head">
            <h3 id="modalThermalTitle" class="th-dialog-title">Pratinjau Nota Fisik / Thermal</h3>
            <button type="button" class="th-dialog-close" onclick="tutupModalThermal()" aria-label="Tutup">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="th-dialog-body">
            <!-- Area cetak thermal (sesuai desain assets/img/nota-thermal.png) -->
            <article id="thermal-print-area" aria-label="Struk Thermal Fast Wash">
                <div class="th-center">
                    <div class="th-logo-wrap">
                        <svg width="34" height="38" viewBox="0 0 28 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <rect x="2" y="2" width="24" height="28" rx="4" stroke="#000000" stroke-width="2.4"/>
                            <line x1="2" y1="8.5" x2="26" y2="8.5" stroke="#000000" stroke-width="2"/>
                            <circle cx="7.5" cy="5.2" r="1.2" fill="#000000"/>
                            <circle cx="11.5" cy="5.2" r="1.2" fill="#000000"/>
                            <circle cx="14" cy="19" r="6.2" stroke="#000000" stroke-width="2.4"/>
                            <path d="M11.2 19.8C12.2 18.2 13.8 18.2 14.8 19.6C15.6 20.6 16.5 20.4 17.2 19.4" stroke="#000000" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <h2 class="th-brand">FAST WASH</h2>
                    <p class="th-sub">Jl. Melati No. 12, Kota Malang</p>
                    <p class="th-sub">WA: 0812-3456-7890</p>

                    <div class="th-status-pill">
                        <?php
                        echo $isLunas ? 'LUNAS / PAID' : ($isSebagian ? 'BAYAR SEBAGIAN' : 'BELUM LUNAS / UNPAID');
                        ?>
                    </div>

                    <p class="th-kode"><?php echo e($kode); ?></p>
                    <p class="th-tgl"><?php echo e($waktuPesan); ?></p>
                </div>

                <hr class="th-dash">

                <div class="th-kv"><span class="k">Pelanggan</span><span class="v bold"><?php echo e($pesanan['nama_pelanggan']); ?></span></div>
                <div class="th-kv"><span class="k">Tgl Masuk</span><span class="v"><?php echo e($tanggalMasuk); ?></span></div>
                <div class="th-kv"><span class="k">Est. Selesai</span><span class="v"><?php echo e($estimasi); ?></span></div>
                <div class="th-kv"><span class="k">Kasir</span><span class="v"><?php echo e($kasir); ?></span></div>

                <hr class="th-dash">

                <div>
                    <?php foreach ($daftarDetail as $d): ?>
                        <?php
                        $qtyTh      = (float) $d['qty'];
                        $hargaTh    = (float) $d['harga_satuan'];
                        $satuanTh   = $d['satuan'] ?: 'kg';
                        $subtotalTh = $qtyTh * $hargaTh;
                        $ketTh      = trim((string) ($d['catatan'] ?? '')) ?: 'Pewangi: Ocean Fresh • Kemasan Plastik Rapi';
                        $subStatusTh = $isMulti ? (' [' . (strtolower((string) $d['status_bayar']) === 'lunas' ? 'Lunas' : 'Belum') . ']') : '';
                        ?>
                        <div class="th-item">
                            <p class="th-item-name">
                                <?php echo e($d['nama_layanan']); ?>
                                <?php if ($isMulti): ?>
                                    (<?php echo e($d['kode_pesanan']); ?>)<?php echo e($subStatusTh); ?>
                                <?php endif; ?>
                            </p>
                            <p class="th-item-desc"><?php echo e($ketTh); ?></p>
                            <div class="th-kv" style="margin:0;">
                                <span class="k"><?php echo number_format($qtyTh, 1, '.', ''); ?> <?php echo e($satuanTh); ?> x <?php echo $rp($hargaTh); ?>/<?php echo e($satuanTh); ?></span>
                                <span class="v bold"><?php echo $rp($subtotalTh); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <hr class="th-solid">

                <div class="th-total-row">
                    <span>TOTAL PEMBAYARAN</span>
                    <span><?php echo $rp($totalHarga); ?></span>
                </div>
                <?php if ($isSebagian): ?>
                    <div class="th-kv"><span class="k">Sudah Dibayar</span><span class="v bold"><?php echo $rp($totalBayar); ?></span></div>
                    <div class="th-kv"><span class="k">Sisa Tagihan</span><span class="v bold"><?php echo $rp($sisaTagihan); ?></span></div>
                <?php endif; ?>

                <hr class="th-dash">

                <?php if ($isLunas): ?>
                    <div class="th-kv">
                        <span class="k">Metode</span>
                        <span class="v bold"><?php echo e(($metodeLabel ?: 'TUNAI') . ' (Lunas - Otomatis Terverifikasi)'); ?></span>
                    </div>
                    <div class="th-kv"><span class="k">No. Ref</span><span class="v bold"><?php echo e($noRef); ?></span></div>
                    <div class="th-kv"><span class="k">Divalidasi</span><span class="v"><?php echo e($waktuBayarPendek); ?></span></div>
                <?php elseif ($isSebagian): ?>
                    <div class="th-kv">
                        <span class="k">Metode</span>
                        <span class="v bold"><?php echo e(($metodeLabel ?: 'TUNAI') . ' (Bayar Sebagian)'); ?></span>
                    </div>
                    <div class="th-kv"><span class="k">No. Ref</span><span class="v bold"><?php echo e($noRef); ?></span></div>
                    <div class="th-kv"><span class="k">Divalidasi</span><span class="v"><?php echo e($waktuBayarPendek); ?></span></div>
                <?php else: ?>
                    <div class="th-kv"><span class="k">Metode</span><span class="v bold">Belum Lunas</span></div>
                    <div class="th-kv"><span class="k">Status</span><span class="v">Menunggu Pembayaran</span></div>
                <?php endif; ?>

                <hr class="th-dash">

                <!-- Komponen QR Code Flowbite (inline crispEdges SVG berisi tautan nota pelanggan unik) -->
                <div class="th-qr-block">
                    <div id="qrcode" class="th-qr-box mx-auto w-32 h-32 bg-white flex items-center justify-center">
                        <?php echo $qrSvgThermal; ?>
                    </div>
                    <p class="th-qr-cap">Scan untuk verifikasi nota <?php echo e($kode); ?></p>
                </div>

                <hr class="th-dash">

                <p class="th-note"><b>Catatan:</b> <?php echo e($catatanGabungan); ?></p>
                <p class="th-sk-title">Syarat &amp; Ketentuan:</p>
                <p class="th-sk-body">Pengambilan barang wajib menunjukkan nota digital ini atau struk fisik. Klaim kehilangan atau kerusakan maksimal 1×24 jam sejak pesanan diterima. Barang yang tidak diambil dalam tempo 30 hari di luar tanggung jawab kami.</p>

                <hr class="th-dash">

                <p class="th-thanks">Terima kasih telah mempercayakan laundry Anda kepada Fast Wash!</p>
            </article>
        </div>

        <!-- Komponen Flowbite Copy Input untuk tautan QR Nota Pelanggan + Tombol Cetak -->
        <div class="th-dialog-foot no-print">
            <div class="w-full">
                <label for="nota-qr-link" class="block text-xs font-medium text-slate-600 mb-1.5">Tautan Nota Pelanggan (tertanam di QR Code)</label>
                <div class="th-copy-wrap relative">
                    <input id="nota-qr-link" type="text"
                           class="th-copy-inp"
                           value="<?php echo e($urlNota); ?>" readonly>
                    <button type="button"
                            onclick="salinLinkNotaQr()"
                            title="Salin tautan nota"
                            class="th-copy-btn">
                        <span id="qrCopyDefault">
                            <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 18 20">
                                <path d="M16 1h-3.278A1.992 1.992 0 0 0 11 0H7a1.992 1.992 0 0 0-1.722 1H2a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2Zm-3 14H5a1 1 0 0 1 0-2h8a1 1 0 0 1 0 2Zm0-4H5a1 1 0 0 1 0-2h8a1 1 0 0 1 0 2Zm0-5H5a1 1 0 0 1 0-2h2V2h4v1h2a1 1 0 0 1 0 2Z"/>
                            </svg>
                        </span>
                        <span id="qrCopySuccess" class="hidden text-emerald-600">
                            <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 16 12">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 5.917 5.724 10.5 15 1.5"/>
                            </svg>
                        </span>
                    </button>
                </div>
            </div>

            <div class="th-foot-actions">
                <button type="button" class="th-btn th-btn-sec" onclick="tutupModalThermal()">Tutup</button>
                <a href="<?php echo e($urlNota); ?>" target="_blank" rel="noopener" class="th-btn th-btn-sec">Buka Nota</a>
                <button type="button" class="th-btn th-btn-pri" onclick="window.print()">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span>Cetak Sekarang</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function bukaModalThermal() {
        document.getElementById('modalThermal').classList.add('show');
    }
    function tutupModalThermal() {
        document.getElementById('modalThermal').classList.remove('show');
    }
    async function salinLinkNotaQr() {
        const input = document.getElementById('nota-qr-link');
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
        if (e.key === 'Escape') tutupModalThermal();
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
