<?php
$title = 'Rincian Pesanan';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/qrcode.php';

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

// Ringkasan gabungan untuk kolom kanan & nominal terbayar per sub-pesanan
$batchIds = array_map(fn($r) => (int) $r['id_pesanan'], $daftarPesanan);
$placeholdersBatch = implode(',', array_fill(0, count($batchIds), '?'));

$stmtBayarPerItem = $pdo->prepare(
    "SELECT id_pesanan, COALESCE(SUM(jumlah_bayar), 0) AS terbayar
       FROM riwayat_transaksi
      WHERE id_pesanan IN ($placeholdersBatch) AND status_transaksi = 'lunas'
      GROUP BY id_pesanan"
);
$stmtBayarPerItem->execute($batchIds);
$terbayarMap = [];
foreach ($stmtBayarPerItem->fetchAll() as $tbRow) {
    $terbayarMap[(int) $tbRow['id_pesanan']] = (float) $tbRow['terbayar'];
}

$semuaLunas    = true;
$jumlahLunas   = 0;
$totalBerat    = 0.0;
$totalHarga    = 0.0;
$totalTerbayar = 0.0;
$namaLayanan   = [];
foreach ($daftarPesanan as $k => $ps) {
    $idPsItem = (int) $ps['id_pesanan'];
    $sbItem   = strtolower((string) $ps['status_bayar']);
    $hargaPs  = (float) $ps['total_harga'];
    $bayarPs  = $terbayarMap[$idPsItem] ?? 0.0;
    if ($sbItem === 'lunas') {
        $jumlahLunas++;
        if ($bayarPs <= 0) {
            $bayarPs = $hargaPs;
        }
    } else {
        $semuaLunas = false;
    }
    $daftarPesanan[$k]['terbayar']     = $bayarPs;
    $daftarPesanan[$k]['sisa_tagihan'] = max(0.0, round($hargaPs - $bayarPs, 2));

    $totalBerat    += (float) $ps['total_qty'];
    $totalHarga    += $hargaPs;
    $totalTerbayar += min($hargaPs, $bayarPs);
    foreach (explode(', ', (string) $ps['nama_layanan']) as $nm) {
        if ($nm !== '' && !in_array($nm, $namaLayanan, true)) {
            $namaLayanan[] = $nm;
        }
    }
}
$sisaTagihanTotal = max(0.0, round($totalHarga - $totalTerbayar, 2));
$sebagianLunas    = !$semuaLunas && ($jumlahLunas > 0 || $totalTerbayar > 0);
$statusBayarLabel = $semuaLunas ? 'Lunas' : ($sebagianLunas ? 'Bayar Sebagian' : 'Belum Lunas');

// Metode pembayaran (dari transaksi valid di seluruh batch pesanan)
$stmtTrx = $pdo->prepare(
    "SELECT DISTINCT jenis_pembayaran
       FROM riwayat_transaksi
      WHERE id_pesanan IN ($placeholdersBatch) AND status_transaksi = 'lunas'"
);
$stmtTrx->execute($batchIds);
$metodeRows = $stmtTrx->fetchAll(PDO::FETCH_COLUMN);

// Transaksi pembayaran valid terakhir (untuk referensi & timestamp nota thermal)
$stmtTrxLast = $pdo->prepare(
    "SELECT *
       FROM riwayat_transaksi
      WHERE id_pesanan IN ($placeholdersBatch) AND status_transaksi = 'lunas'
      ORDER BY tanggal_bayar DESC, id_transaksi DESC
      LIMIT 1"
);
$stmtTrxLast->execute($batchIds);
$trxLast = $stmtTrxLast->fetch();

$labelMetode = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
$metodeLabels = [];
foreach ($metodeRows as $mKey) {
    $mk = strtolower((string) $mKey);
    $metodeLabels[] = $labelMetode[$mk] ?? strtoupper($mk);
}
$metodeText = implode(', ', array_unique($metodeLabels));
$teksBayar  = $semuaLunas ? (($metodeText !== '' ? $metodeText . ' – ' : '') . 'Lunas') : $statusBayarLabel;

// Alur status
$urutan  = ['diterima' => 1, 'diproses' => 2, 'selesai' => 3, 'diambil' => 4];
$nextMap = ['diterima' => 'diproses', 'diproses' => 'selesai', 'selesai' => 'diambil', 'diambil' => null];
$prevMap = ['diterima' => null, 'diproses' => 'diterima', 'selesai' => 'diproses', 'diambil' => 'selesai'];

// Pesanan yang baru diubah statusnya (untuk tombol Undo di notifikasi)
$statusAnchor   = strtolower((string) ($pdo->query("SELECT status FROM pesanan WHERE id_pesanan = " . (int) $anchor['id_pesanan'])->fetchColumn()));
$previousStatus = $prevMap[$statusAnchor] ?? null;

// Tanggal format Indonesia
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bulanPendek = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$ts = strtotime($pesananPertama['tanggal_pesan']);
$tanggalPesan = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);

$tglPanjang   = fn(string $d) => date('j', strtotime($d)) . ' ' . $bulan[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
$tglPendek    = fn(string $d) => date('d', strtotime($d)) . ' ' . $bulanPendek[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
$tglJam       = fn(string $d) => $tglPanjang($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
$tglJamPendek = fn(string $d) => $tglPendek($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
$rp           = fn($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

// Data Nota Thermal, QR Code & Pesan WhatsApp
$isMulti    = count($daftarPesanan) > 1;
$kodeUtama  = (string) $pesananPertama['kode_pesanan'];
$kodeInduk  = $isMulti ? preg_replace('/-[0-9]+$/', '', $kodeUtama) : $kodeUtama;
$subCodes   = implode(', ', array_column($daftarPesanan, 'kode_pesanan'));
$kasir      = $pesananPertama['nama_karyawan'] ?: '-';

$waktuPesan   = $tglJam($pesananPertama['tanggal_pesan']);
$tanggalMasuk = $tglPendek($pesananPertama['tanggal_pesan']);
$estimasi     = !empty($pesananPertama['estimasi_selesai']) ? $tglPendek($pesananPertama['estimasi_selesai']) : '-';

$catatanAll = [];
$daftarDetailThermal = [];
foreach ($daftarPesanan as $psItem) {
    if (!empty($psItem['catatan'])) {
        $catatanAll[] = trim((string) $psItem['catatan']);
    }
    foreach (($psItem['rincian'] ?? []) as $rItem) {
        $daftarDetailThermal[] = [
            'kode_pesanan' => (string) $psItem['kode_pesanan'],
            'status_bayar' => (string) $psItem['status_bayar'],
            'catatan'      => (string) ($psItem['catatan'] ?? ''),
            'nama_layanan' => (string) $rItem['nama_layanan'],
            'satuan'       => (string) ($rItem['satuan'] ?? 'kg'),
            'qty'          => (float) $rItem['qty'],
            'harga_satuan' => (float) $rItem['harga_satuan'],
        ];
    }
}
$catatanGabungan = !empty($catatanAll) ? implode(' | ', array_unique($catatanAll)) : '-';

// Metode & referensi pembayaran terakhir untuk struk thermal
$metodeKey   = $trxLast ? strtolower((string) $trxLast['jenis_pembayaran']) : '';
$metodeLabel = ['tunai' => 'TUNAI', 'qris' => 'QRIS', 'transfer' => 'TRANSFER'][$metodeKey] ?? strtoupper($metodeKey);
$waktuBayarRaw    = ($trxLast && !empty($trxLast['tanggal_bayar'])) ? $trxLast['tanggal_bayar'] : $pesananPertama['tanggal_pesan'];
$waktuBayarPendek = $tglJamPendek($waktuBayarRaw);

$noRef = $trxLast['no_referensi'] ?? $trxLast['kode_referensi'] ?? $trxLast['kode_transaksi'] ?? null;
if (!$noRef) {
    $prefix = ['tunai' => 'CS', 'qris' => 'QR', 'transfer' => 'TF'][$metodeKey] ?? 'TX';
    $noRef  = $prefix . '-' . preg_replace('/\D/', '', $kodeUtama) . '-FW';
}

// Pastikan setiap nota memiliki token acak unik 32 hex
$tokenNota = trim((string) ($pesananPertama['token_nota'] ?? ''));
if ($tokenNota === '' || !preg_match('/^[a-f0-9]{32}$/i', $tokenNota)) {
    $tokenNota = bin2hex(random_bytes(16));
    $stmtSetToken = $pdo->prepare("UPDATE pesanan SET token_nota = ? WHERE id_pesanan IN ($placeholdersBatch)");
    $stmtSetToken->execute(array_merge([$tokenNota], $batchIds));
}

$notaBase = rtrim((string) (getenv('NOTA_BASE_URL') ?: getenv('APP_URL') ?: ''), '/');
if ($notaBase === '') {
    $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host      = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
    $scriptDir = PHP_SAPI === 'cli-server' ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    $notaBase  = $scheme . '://' . $host . $scriptDir;
}
$urlNota = $notaBase . '/nota/' . $tokenNota;

// Generate QR Code SVG unik (berformat komponen QR Code Flowbite) untuk tautan nota pelanggan
$qrSvgThermal = fastwash_qr_svg($urlNota, 'w-full h-full text-gray-900', 4);

// Normalisasi nomor WhatsApp pelanggan & susun pesan WhatsApp
$noPelangganRaw = (string) ($pesananPertama['no_pelanggan'] ?? '');
$noWa = preg_replace('/\D/', '', $noPelangganRaw);
if (str_starts_with($noWa, '0')) {
    $noWa = '62' . substr($noWa, 1);
} elseif (str_starts_with($noWa, '8')) {
    $noWa = '628' . substr($noWa, 1);
}

$statusBayarWa = $statusBayarLabel;
if ($metodeLabel !== '' && ($semuaLunas || $sebagianLunas)) {
    $statusBayarWa .= ' (' . $metodeLabel . ')';
}
$statusPengerjaanText = ucfirst(strtolower((string) $pesananPertama['status']));
$noPelangganText = $noPelangganRaw !== '' ? " ({$noPelangganRaw})" : '';

$estText = '-';
if (!empty($pesananPertama['estimasi_selesai'])) {
    $durasiHari = max(1, (int) round((strtotime($pesananPertama['estimasi_selesai']) - strtotime($pesananPertama['tanggal_pesan'])) / 86400));
    $tglEst = date('Y-m-d', strtotime($pesananPertama['estimasi_selesai']));
    $estText = "{$durasiHari} Hari {$tglEst}";
}

$itemsText = '';
foreach ($daftarDetailThermal as $dTh) {
    $subtotalItem = $dTh['qty'] * $dTh['harga_satuan'];
    $satuanItem   = $dTh['satuan'] !== '' ? $dTh['satuan'] : 'kg';
    $subPfx       = $isMulti ? "[{$dTh['kode_pesanan']}] " : '';
    $subPayTag    = $isMulti ? (strtolower($dTh['status_bayar']) === 'lunas' ? ' [Lunas]' : ' [Belum Lunas]') : '';
    $itemsText   .= "{$subPfx}{$dTh['nama_layanan']} (" . $rp($dTh['harga_satuan']) . " x {$dTh['qty']}{$satuanItem}){$subPayTag}\n"
                  . $rp($subtotalItem) . "\n";
}
$itemsText = rtrim($itemsText, "\n");

$subPesananWa = $isMulti ? "Sub Pesanan : {$subCodes}\n" : '';
$linkDigitalText = "\n\nCek status laundry anda dengan mengklik link :\n" . $urlNota;

$pesanWa = "Fast Wash Laundry Services\n"
         . "------------------------------\n"
         . "No Nota : {$kodeInduk}\n"
         . $subPesananWa
         . "Tanggal : " . date('Y-m-d H:i:s', $ts) . "\n"
         . "Pembayaran : {$statusBayarWa}\n"
         . "Status : {$statusPengerjaanText}\n"
         . "Nama : {$pesananPertama['nama_pelanggan']}{$noPelangganText}\n"
         . "Est : {$estText}\n"
         . "Note : {$catatanGabungan}\n"
         . "------------------------------\n"
         . "{$itemsText}\n"
         . "------------------------------\n"
         . "Total : " . $rp($totalHarga) . "\n"
         . "Bayar : " . $rp($totalTerbayar) . "\n"
         . ($sisaTagihanTotal > 0 ? ("Sisa : " . $rp($sisaTagihanTotal) . "\n") : '') . "\n"
         . "------------------------------\n"
         . "Syarat dan Ketentuan:\n"
         . "1. Pengambilan cucian harus disertai nota fisik / digital.\n"
         . "2. Komplain maksimal 1x24 jam setelah cucian diambil.\n"
         . "3. Item laundryan yang tidak diambil dalam 1 bulan di luar tanggung jawab kami.\n"
         . "------------------------------"
         . $linkDigitalText;

$linkWa = 'https://wa.me/' . $noWa . '?text=' . rawurlencode($pesanWa);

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

    /* ---------- Nota Fisik / Thermal ---------- */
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
        .dt-grid,
        #modalKonfirmasi,
        #modalBayarDetail,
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
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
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
<div id="modalThermal" class="th-overlay" onclick="if (event.target === this) tutupModalThermal()">
    <div class="th-dialog" role="dialog" aria-modal="true" aria-labelledby="modalThermalTitle">
        <div class="th-dialog-head">
            <h3 id="modalThermalTitle" class="th-dialog-title">Pratinjau Nota Fisik / Thermal</h3>
            <button type="button" class="th-dialog-close" onclick="tutupModalThermal()" aria-label="Tutup">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="th-dialog-body">
            <!-- Area cetak thermal -->
            <article id="thermal-print-area" aria-label="Struk Thermal Fast Wash">
                <div class="th-center">
                    <div class="th-logo-wrap" style="color:#000000;">
                        <svg style="width:36px;height:36px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="4" y="2.5" width="16" height="19" rx="3"/>
                            <circle cx="12" cy="13.5" r="4.5"/>
                            <path d="M10.5 14.5a2 2 0 0 0 3-1.5"/>
                            <path d="M8 6h.01M11 6h.01"/>
                        </svg>
                    </div>
                    <h2 class="th-brand">FAST WASH</h2>
                    <p class="th-sub">Jl. Melati No. 12, Kota Malang</p>
                    <p class="th-sub">WA: 0812-3456-7890</p>

                    <div class="th-status-pill">
                        <?php echo $semuaLunas ? 'LUNAS / PAID' : ($sebagianLunas ? 'BAYAR SEBAGIAN' : 'BELUM LUNAS / UNPAID'); ?>
                    </div>

                    <p class="th-kode"><?php echo e($kodeInduk); ?></p>
                    <p class="th-tgl"><?php echo e($waktuPesan); ?></p>
                </div>

                <hr class="th-dash">

                <div class="th-kv"><span class="k">Pelanggan</span><span class="v bold"><?php echo e($pesananPertama['nama_pelanggan']); ?></span></div>
                <div class="th-kv"><span class="k">Tgl Masuk</span><span class="v"><?php echo e($tanggalMasuk); ?></span></div>
                <div class="th-kv"><span class="k">Est. Selesai</span><span class="v"><?php echo e($estimasi); ?></span></div>
                <div class="th-kv"><span class="k">Kasir</span><span class="v"><?php echo e($kasir); ?></span></div>

                <hr class="th-dash">

                <div>
                    <?php foreach ($daftarDetailThermal as $d): ?>
                        <?php
                        $qtyTh       = (float) $d['qty'];
                        $hargaTh     = (float) $d['harga_satuan'];
                        $satuanTh    = $d['satuan'] !== '' ? $d['satuan'] : 'kg';
                        $subtotalTh  = $qtyTh * $hargaTh;
                        $ketTh       = trim((string) ($d['catatan'] ?? '')) ?: 'Pewangi: Ocean Fresh • Kemasan Plastik Rapi';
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
                <?php if ($sebagianLunas): ?>
                    <div class="th-kv"><span class="k">Sudah Dibayar</span><span class="v bold"><?php echo $rp($totalTerbayar); ?></span></div>
                    <div class="th-kv"><span class="k">Sisa Tagihan</span><span class="v bold"><?php echo $rp($sisaTagihanTotal); ?></span></div>
                <?php endif; ?>

                <hr class="th-dash">

                <?php if ($semuaLunas): ?>
                    <div class="th-kv">
                        <span class="k">Metode</span>
                        <span class="v bold"><?php echo e(($metodeLabel ?: 'TUNAI') . ' (Lunas - Otomatis Terverifikasi)'); ?></span>
                    </div>
                    <div class="th-kv"><span class="k">No. Ref</span><span class="v bold"><?php echo e($noRef); ?></span></div>
                    <div class="th-kv"><span class="k">Divalidasi</span><span class="v"><?php echo e($waktuBayarPendek); ?></span></div>
                <?php elseif ($sebagianLunas): ?>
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
                    <p class="th-qr-cap">Scan untuk verifikasi nota <?php echo e($kodeInduk); ?></p>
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
        document.getElementById('modalThermal').classList.add('show');
    }
    function tutupModalThermal() {
        document.getElementById('modalThermal').classList.remove('show');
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