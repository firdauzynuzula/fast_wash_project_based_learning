<?php
/**
 * Fast Wash - Template Dokumen PDF Laporan Keuangan Resmi
 * Dirender di sisi server oleh Dompdf (A4 Portrait).
 *
 * Variabel yang diterima dari laporan_controller_export_pdf():
 * - array  $kpi
 * - array  $pendapatanLayanan
 * - array  $ringkasanMetode
 * - array  $rincianTransaksi
 * - string $labelPeriode
 * - string $mulai
 * - string $akhir
 * - string $namaPemilik
 * - string $nomorDokumen
 * - string $waktuCetak
 */

$kpi               = $kpi ?? [];
$pendapatanLayanan = $pendapatanLayanan ?? [];
$ringkasanMetode   = $ringkasanMetode ?? [];
$rincianTransaksi  = $rincianTransaksi ?? [];
$labelPeriode      = $labelPeriode ?? ($mulai . ' – ' . $akhir);
$namaPemilik       = $namaPemilik ?? 'Pemilik Fast Wash';
$nomorDokumen      = $nomorDokumen ?? ('LK-FW-' . date('Ymd'));
$waktuCetak        = $waktuCetak ?? date('d F Y, H:i') . ' WIB';

$pdfRupiah = static function (float|int|null $nominal): string {
    return 'Rp ' . number_format((float) ($nominal ?? 0), 0, ',', '.');
};

$totalLayananPendapatan = 0.0;
$totalLayananVolume     = 0.0;
foreach ($pendapatanLayanan as $item) {
    $totalLayananPendapatan += (float) ($item['total_pendapatan'] ?? 0);
    $totalLayananVolume     += (float) ($item['total_volume'] ?? 0);
}

$totalMetodeJumlah  = 0;
$totalMetodeNominal = 0.0;
foreach ($ringkasanMetode as $m) {
    $totalMetodeJumlah  += (int) ($m['jumlah_transaksi'] ?? 0);
    $totalMetodeNominal += (float) ($m['total_nominal'] ?? 0);
}

$grandTotalTransaksi = 0.0;
foreach ($rincianTransaksi as $trx) {
    $grandTotalTransaksi += (float) ($trx['jumlah_bayar'] ?? 0);
}

$labelMetodeMap = [
    'tunai'    => 'Tunai',
    'qris'     => 'QRIS',
    'transfer' => 'Transfer Bank',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan Fast Wash - <?= e($labelPeriode) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 16mm 20mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 9.5pt;
            line-height: 1.45;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #0f2747;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .header-table td {
            vertical-align: top;
            padding: 0 0 10px 0;
        }
        .brand-name {
            font-size: 16pt;
            font-weight: bold;
            color: #0085ff;
            letter-spacing: 0.5px;
            margin: 0 0 2px 0;
        }
        .brand-sub {
            font-size: 8.5pt;
            color: #475569;
            margin: 0;
        }
        .doc-title-box {
            text-align: right;
        }
        .doc-title {
            font-size: 13pt;
            font-weight: bold;
            color: #0f2747;
            margin: 0 0 3px 0;
            text-transform: uppercase;
        }
        .doc-meta {
            font-size: 8.5pt;
            color: #475569;
            margin: 0;
        }
        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            margin-bottom: 14px;
        }
        .meta-bar td {
            padding: 7px 10px;
            font-size: 8.5pt;
            border-right: 1px solid #e2e8f0;
        }
        .meta-bar td:last-child {
            border-right: none;
        }
        .meta-label {
            color: #64748b;
            font-size: 7.5pt;
            text-transform: uppercase;
            display: block;
            margin-bottom: 2px;
        }
        .meta-value {
            font-weight: bold;
            color: #0f172a;
        }
        .section-title {
            font-size: 10pt;
            font-weight: bold;
            color: #0f2747;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-left: 3.5px solid #0085ff;
            padding-left: 8px;
            margin: 14px 0 8px 0;
        }
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .kpi-table td {
            width: 25%;
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            background-color: #ffffff;
            vertical-align: top;
        }
        .kpi-label {
            font-size: 8pt;
            color: #64748b;
            margin: 0 0 4px 0;
        }
        .kpi-val {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 3px 0;
        }
        .kpi-val-blue {
            color: #0085ff;
        }
        .kpi-val-amber {
            color: #b45309;
        }
        .kpi-sub {
            font-size: 7.5pt;
            color: #64748b;
            margin: 0;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.data-table thead th {
            background-color: #0f2747;
            color: #ffffff;
            font-size: 8.5pt;
            font-weight: bold;
            text-align: left;
            padding: 7px 8px;
            border: 1px solid #0f2747;
        }
        table.data-table tbody td {
            font-size: 8.5pt;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
            color: #1e293b;
        }
        table.data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        table.data-table tfoot td {
            font-size: 8.5pt;
            font-weight: bold;
            padding: 7px 8px;
            border: 1px solid #94a3b8;
            background-color: #eef6ff;
            color: #0f172a;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .empty-row {
            text-align: center;
            color: #64748b;
            font-style: italic;
            padding: 14px 8px !important;
        }
        .signature-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-top: 22px;
            page-break-inside: avoid;
        }
        .signature-wrap td {
            vertical-align: top;
            font-size: 8.5pt;
        }
        .notes-box {
            width: 60%;
            color: #64748b;
            font-size: 8pt;
            padding-right: 16px;
        }
        .sign-box {
            width: 40%;
            text-align: center;
        }
        .sign-space {
            height: 52px;
        }
        .sign-name {
            font-weight: bold;
            color: #0f172a;
            border-top: 1px solid #334155;
            display: inline-block;
            padding-top: 4px;
            min-width: 170px;
        }
        .footer-fixed {
            position: fixed;
            bottom: -12mm;
            left: 0;
            right: 0;
            font-size: 7.5pt;
            color: #94a3b8;
            border-top: 1px solid #e2e8f0;
            padding-top: 4px;
        }
    </style>
</head>
<body>

    <div class="footer-fixed">
        Dokumen resmi dihasilkan oleh Sistem Manajemen Laundry Fast Wash &bull; <?= e($nomorDokumen) ?>
    </div>

    <!-- Kop Laporan Keuangan -->
    <table class="header-table">
        <tr>
            <td style="width: 52%;">
                <p class="brand-name">FAST WASH LAUNDRY</p>
                <p class="brand-sub">Sistem Manajemen Operasional &amp; Pembukuan Kas Laundry</p>
            </td>
            <td class="doc-title-box" style="width: 48%;">
                <p class="doc-title">Laporan Keuangan</p>
                <p class="doc-meta">No. Dokumen: <strong><?= e($nomorDokumen) ?></strong></p>
            </td>
        </tr>
    </table>

    <!-- Informasi Periode & Pencetak -->
    <table class="meta-bar">
        <tr>
            <td style="width: 38%;">
                <span class="meta-label">Periode Laporan</span>
                <span class="meta-value"><?= e($labelPeriode) ?></span>
            </td>
            <td style="width: 34%;">
                <span class="meta-label">Tanggal &amp; Waktu Cetak</span>
                <span class="meta-value"><?= e($waktuCetak) ?></span>
            </td>
            <td style="width: 28%;">
                <span class="meta-label">Disusun Oleh</span>
                <span class="meta-value"><?= e($namaPemilik) ?> (Pemilik)</span>
            </td>
        </tr>
    </table>

    <!-- Bagian I: Ringkasan Kinerja Keuangan -->
    <div class="section-title">I. Ringkasan Kinerja Keuangan</div>
    <table class="kpi-table">
        <tr>
            <td>
                <p class="kpi-label">Total Pendapatan Diterima</p>
                <p class="kpi-val kpi-val-blue"><?= e($pdfRupiah($kpi['total_pendapatan'] ?? 0)) ?></p>
                <p class="kpi-sub">Transaksi berstatus lunas</p>
            </td>
            <td>
                <p class="kpi-label">Piutang / Belum Dibayar</p>
                <p class="kpi-val kpi-val-amber"><?= e($pdfRupiah($kpi['belum_dibayar'] ?? 0)) ?></p>
                <p class="kpi-sub"><?= (int) ($kpi['jumlah_belum_lunas'] ?? 0) ?> pesanan menunggu pelunasan</p>
            </td>
            <td>
                <p class="kpi-label">Pesanan Lunas</p>
                <p class="kpi-val"><?= (int) ($kpi['pesanan_lunas'] ?? 0) ?> / <?= (int) ($kpi['total_pesanan'] ?? 0) ?></p>
                <p class="kpi-sub">Pesanan lunas dari total pesanan</p>
            </td>
            <td>
                <p class="kpi-label">Rata-rata per Transaksi</p>
                <p class="kpi-val"><?= e($pdfRupiah($kpi['rata_rata_transaksi'] ?? 0)) ?></p>
                <p class="kpi-sub">Rata-rata nilai pesanan lunas</p>
            </td>
        </tr>
    </table>

    <!-- Bagian II: Rincian Pendapatan per Layanan -->
    <div class="section-title">II. Rincian Pendapatan per Layanan</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">No</th>
                <th style="width: 40%;">Nama Layanan</th>
                <th style="width: 18%;" class="text-right">Volume</th>
                <th style="width: 22%;" class="text-right">Pendapatan</th>
                <th style="width: 14%;" class="text-right">Porsi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($pendapatanLayanan)): ?>
                <tr>
                    <td colspan="5" class="empty-row">Belum ada data layanan pada periode ini.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($pendapatanLayanan as $idx => $layanan): ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td>
                            <?= e($layanan['nama_layanan'] ?? '-') ?>
                            <?php if (isset($layanan['masih_aktif']) && !$layanan['masih_aktif']): ?>
                                <span style="color:#64748b; font-size:7.5pt;">(Arsip)</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right">
                            <?= e(rtrim(rtrim(number_format((float) ($layanan['total_volume'] ?? 0), 2, ',', '.'), '0'), ',')) ?>
                            <?= e($layanan['satuan'] ?? 'kg') ?>
                        </td>
                        <td class="text-right"><?= e($pdfRupiah($layanan['total_pendapatan'] ?? 0)) ?></td>
                        <td class="text-right"><?= e(number_format((float) ($layanan['persentase'] ?? 0), 1, ',', '.')) ?>%</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">Total Pendapatan Layanan (Pesanan Lunas)</td>
                <td class="text-right"><?= e($pdfRupiah($totalLayananPendapatan)) ?></td>
                <td class="text-right"><?= $totalLayananPendapatan > 0 ? '100,0%' : '0,0%' ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Bagian III: Ringkasan Penerimaan per Metode Pembayaran -->
    <div class="section-title">III. Ringkasan Penerimaan per Metode Pembayaran</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">No</th>
                <th style="width: 40%;">Metode Pembayaran</th>
                <th style="width: 18%;" class="text-right">Jumlah Transaksi</th>
                <th style="width: 22%;" class="text-right">Total Nominal</th>
                <th style="width: 14%;" class="text-right">Porsi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($ringkasanMetode as $idx => $m): ?>
                <?php $keyMetode = strtolower((string) ($m['metode'] ?? '')); ?>
                <tr>
                    <td class="text-center"><?= $idx + 1 ?></td>
                    <td><?= e($labelMetodeMap[$keyMetode] ?? ucfirst($keyMetode)) ?></td>
                    <td class="text-right"><?= (int) ($m['jumlah_transaksi'] ?? 0) ?></td>
                    <td class="text-right"><?= e($pdfRupiah($m['total_nominal'] ?? 0)) ?></td>
                    <td class="text-right"><?= e(number_format((float) ($m['persentase'] ?? 0), 1, ',', '.')) ?>%</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right">Total Penerimaan Kas Periode</td>
                <td class="text-right"><?= $totalMetodeJumlah ?></td>
                <td class="text-right"><?= e($pdfRupiah($totalMetodeNominal)) ?></td>
                <td class="text-right"><?= $totalMetodeNominal > 0 ? '100,0%' : '0,0%' ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Bagian IV: Rincian Transaksi Lunas -->
    <div class="section-title">IV. Rincian Transaksi Lunas</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">No</th>
                <th style="width: 18%;">Tanggal Bayar</th>
                <th style="width: 16%;">Kode Pesanan</th>
                <th style="width: 28%;">Pelanggan</th>
                <th style="width: 12%;">Metode</th>
                <th style="width: 20%;" class="text-right">Nominal</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rincianTransaksi)): ?>
                <tr>
                    <td colspan="6" class="empty-row">
                        Belum ada transaksi pembayaran berstatus lunas pada periode <?= e($labelPeriode) ?>.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rincianTransaksi as $idx => $trx): ?>
                    <?php $keyMetode = strtolower((string) ($trx['jenis_pembayaran'] ?? '')); ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td><?= e(date('d/m/Y H:i', strtotime($trx['tanggal_bayar']))) ?></td>
                        <td><strong><?= e($trx['kode_pesanan']) ?></strong></td>
                        <td><?= e($trx['nama_pelanggan']) ?></td>
                        <td><?= e($labelMetodeMap[$keyMetode] ?? ucfirst($keyMetode)) ?></td>
                        <td class="text-right"><?= e($pdfRupiah($trx['jumlah_bayar'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="text-right">GRAND TOTAL PENERIMAAN KAS</td>
                <td class="text-right"><?= e($pdfRupiah($grandTotalTransaksi)) ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Catatan & Blok Pengesahan Pemilik -->
    <table class="signature-wrap">
        <tr>
            <td class="notes-box">
                <strong>Catatan Pembukuan:</strong><br>
                1. Seluruh angka pendapatan dihitung dari tabel <code>riwayat_transaksi</code> dengan status <code>lunas</code>.<br>
                2. Piutang/belum dibayar dihitung dari selisih tagihan pesanan berstatus <code>belum_lunas</code>.<br>
                3. Dokumen ini dicetak secara otomatis oleh sistem dan sah sebagai arsip keuangan internal Fast Wash.
            </td>
            <td class="sign-box">
                <div>Mengetahui &amp; Mengesahkan,</div>
                <div>Pemilik Fast Wash Laundry</div>
                <div class="sign-space"></div>
                <div class="sign-name"><?= e($namaPemilik) ?></div>
            </td>
        </tr>
    </table>

</body>
</html>
