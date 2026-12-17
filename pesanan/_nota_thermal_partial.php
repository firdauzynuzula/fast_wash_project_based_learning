<?php
/**
 * Fast Wash - Partial & Helper Bersama Nota Thermal (Nota Pelanggan & Gaya Thermal)
 * Digunakan oleh pesanan/sukses.php dan pesanan/detail.php.
 */

require_once __DIR__ . '/../includes/qrcode.php';

/**
 * Menyiapkan seluruh data yang dibutuhkan untuk merender Nota Pelanggan (Thermal + QR + WhatsApp).
 *
 * @param PDO $pdo
 * @param array<int, array<string, mixed>> $daftarPesanan
 * @return array<string, mixed>
 */
function pesanan_siapkan_data_nota_thermal(PDO $pdo, array $daftarPesanan): array
{
    $pesananPertama = $daftarPesanan[0];
    $batchIds = array_map(fn($r) => (int) $r['id_pesanan'], $daftarPesanan);
    $placeholdersBatch = implode(',', array_fill(0, count($batchIds), '?'));

    // Muat rincian layanan jika belum tersedia pada item pesanan
    $stmtRincian = $pdo->prepare(
        "SELECT d.qty, d.harga_satuan, l.nama_layanan, l.satuan
           FROM detail_pesanan d
           JOIN layanan l ON l.id_layanan = d.id_layanan
          WHERE d.id_pesanan = :id
          ORDER BY d.id_detail_pesanan ASC"
    );

    foreach ($daftarPesanan as $k => $ps) {
        if (!isset($ps['rincian']) || !is_array($ps['rincian'])) {
            $stmtRincian->execute(['id' => (int) $ps['id_pesanan']]);
            $daftarPesanan[$k]['rincian'] = $stmtRincian->fetchAll();
        }
    }

    // Ringkasan pembayaran per sub-pesanan dari riwayat_transaksi berstatus 'lunas'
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
    $totalHarga    = 0.0;
    $totalTerbayar = 0.0;

    foreach ($daftarPesanan as $k => $ps) {
        $idPsItem = (int) $ps['id_pesanan'];
        $sbItem   = strtolower((string) ($ps['status_bayar'] ?? 'belum_lunas'));
        $hargaPs  = (float) ($ps['total_harga'] ?? 0);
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

        $totalHarga    += $hargaPs;
        $totalTerbayar += min($hargaPs, $bayarPs);
    }

    $sisaTagihanTotal = max(0.0, round($totalHarga - $totalTerbayar, 2));
    $sebagianLunas    = !$semuaLunas && ($jumlahLunas > 0 || $totalTerbayar > 0);
    $statusBayarLabel = $semuaLunas ? 'Lunas' : ($sebagianLunas ? 'Bayar Sebagian' : 'Belum Lunas');

    // Metode pembayaran valid terakhir
    $stmtTrx = $pdo->prepare(
        "SELECT DISTINCT jenis_pembayaran
           FROM riwayat_transaksi
          WHERE id_pesanan IN ($placeholdersBatch) AND status_transaksi = 'lunas'"
    );
    $stmtTrx->execute($batchIds);
    $metodeRows = $stmtTrx->fetchAll(PDO::FETCH_COLUMN);

    $stmtTrxLast = $pdo->prepare(
        "SELECT *
           FROM riwayat_transaksi
          WHERE id_pesanan IN ($placeholdersBatch) AND status_transaksi = 'lunas'
          ORDER BY tanggal_bayar DESC, id_transaksi DESC
          LIMIT 1"
    );
    $stmtTrxLast->execute($batchIds);
    $trxLast = $stmtTrxLast->fetch();

    $labelMetode  = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
    $metodeLabels = [];
    foreach ($metodeRows as $mKey) {
        $mk = strtolower((string) $mKey);
        $metodeLabels[] = $labelMetode[$mk] ?? strtoupper($mk);
    }
    $metodeText = implode(', ', array_unique($metodeLabels));
    $teksBayar  = $semuaLunas ? (($metodeText !== '' ? $metodeText . ' – ' : '') . 'Lunas') : $statusBayarLabel;

    $bulanPanjang = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $bulanPendek  = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    $tglPanjang   = fn(string $d) => date('j', strtotime($d)) . ' ' . $bulanPanjang[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
    $tglPendek    = fn(string $d) => date('d', strtotime($d)) . ' ' . $bulanPendek[(int) date('n', strtotime($d))] . ' ' . date('Y', strtotime($d));
    $tglJam       = fn(string $d) => $tglPanjang($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
    $tglJamPendek = fn(string $d) => $tglPendek($d) . ', ' . date('H:i', strtotime($d)) . ' WIB';
    $rp           = fn($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

    $isMulti   = count($daftarPesanan) > 1;
    $kodeUtama = (string) $pesananPertama['kode_pesanan'];
    $kodeInduk = $isMulti ? preg_replace('/-[0-9]+$/', '', $kodeUtama) : $kodeUtama;
    $subCodes  = implode(', ', array_column($daftarPesanan, 'kode_pesanan'));
    $kasir     = trim((string) ($pesananPertama['nama_karyawan'] ?? '')) ?: '-';

    $ts           = strtotime((string) $pesananPertama['tanggal_pesan']);
    $waktuPesan   = $tglJam((string) $pesananPertama['tanggal_pesan']);
    $tanggalMasuk = $tglPendek((string) $pesananPertama['tanggal_pesan']);
    $estimasi     = !empty($pesananPertama['estimasi_selesai']) ? $tglPendek((string) $pesananPertama['estimasi_selesai']) : '-';

    $catatanAll          = [];
    $daftarDetailThermal = [];
    foreach ($daftarPesanan as $psItem) {
        if (!empty($psItem['catatan'])) {
            $catatanAll[] = trim((string) $psItem['catatan']);
        }
        foreach (($psItem['rincian'] ?? []) as $rItem) {
            $daftarDetailThermal[] = [
                'kode_pesanan' => (string) $psItem['kode_pesanan'],
                'status_bayar' => (string) ($psItem['status_bayar'] ?? 'belum_lunas'),
                'catatan'      => (string) ($psItem['catatan'] ?? ''),
                'nama_layanan' => (string) $rItem['nama_layanan'],
                'satuan'       => (string) ($rItem['satuan'] ?? 'kg'),
                'qty'          => (float) $rItem['qty'],
                'harga_satuan' => (float) $rItem['harga_satuan'],
            ];
        }
    }
    $catatanGabungan = !empty($catatanAll) ? implode(' | ', array_unique($catatanAll)) : '-';

    $metodeKey        = $trxLast ? strtolower((string) $trxLast['jenis_pembayaran']) : '';
    $metodeLabel      = ['tunai' => 'TUNAI', 'qris' => 'QRIS', 'transfer' => 'TRANSFER'][$metodeKey] ?? strtoupper($metodeKey);
    $waktuBayarRaw    = ($trxLast && !empty($trxLast['tanggal_bayar'])) ? (string) $trxLast['tanggal_bayar'] : (string) $pesananPertama['tanggal_pesan'];
    $waktuBayarPendek = $tglJamPendek($waktuBayarRaw);

    $noRef = $trxLast['no_referensi'] ?? $trxLast['kode_referensi'] ?? $trxLast['kode_transaksi'] ?? null;
    if (!$noRef) {
        $prefix = ['tunai' => 'CS', 'qris' => 'QR', 'transfer' => 'TF'][$metodeKey] ?? 'TX';
        $noRef  = $prefix . '-' . preg_replace('/\D/', '', $kodeUtama) . '-FW';
    }

    // Pastikan setiap nota memiliki token acak unik 32 hex
    $tokenNota = trim((string) ($pesananPertama['token_nota'] ?? ''));
    if ($tokenNota === '' || !preg_match('/^[a-f0-9]{32}$/i', $tokenNota)) {
        $tokenNota    = bin2hex(random_bytes(16));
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

    $qrSvgThermal = fastwash_qr_svg($urlNota, 'w-full h-full text-gray-900', 4);

    // Normalisasi WhatsApp & susun pesan
    $noPelangganRaw = (string) ($pesananPertama['no_pelanggan'] ?? $pesananPertama['no_telepon'] ?? '');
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
    $statusPengerjaanText = ucfirst(strtolower((string) ($pesananPertama['status'] ?? 'diterima')));
    $noPelangganText      = $noPelangganRaw !== '' ? " ({$noPelangganRaw})" : '';

    $estText = '-';
    if (!empty($pesananPertama['estimasi_selesai'])) {
        $durasiHari = max(1, (int) round((strtotime((string) $pesananPertama['estimasi_selesai']) - $ts) / 86400));
        $tglEst     = date('Y-m-d', strtotime((string) $pesananPertama['estimasi_selesai']));
        $estText    = "{$durasiHari} Hari {$tglEst}";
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

    $subPesananWa    = $isMulti ? "Sub Pesanan : {$subCodes}\n" : '';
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

    $hasWa  = ($noWa !== '');
    $linkWa = $hasWa
        ? 'https://api.whatsapp.com/send/?' . http_build_query([
            'phone'      => $noWa,
            'text'       => $pesanWa,
            'type'       => 'phone_number',
            'app_absent' => '0',
        ])
        : '';

    return [
        'daftarPesanan'       => $daftarPesanan,
        'pesananPertama'      => $pesananPertama,
        'isMulti'             => $isMulti,
        'kodeInduk'           => $kodeInduk,
        'subCodes'            => $subCodes,
        'kasir'               => $kasir,
        'waktuPesan'          => $waktuPesan,
        'tanggalMasuk'        => $tanggalMasuk,
        'estimasi'            => $estimasi,
        'catatanGabungan'     => $catatanGabungan,
        'daftarDetailThermal' => $daftarDetailThermal,
        'semuaLunas'          => $semuaLunas,
        'sebagianLunas'       => $sebagianLunas,
        'statusBayarLabel'    => $statusBayarLabel,
        'teksBayar'           => $teksBayar,
        'metodeText'          => $metodeText,
        'metodeLabel'         => $metodeLabel,
        'noRef'               => $noRef,
        'waktuBayarPendek'    => $waktuBayarPendek,
        'totalHarga'          => $totalHarga,
        'totalTerbayar'       => $totalTerbayar,
        'sisaTagihanTotal'    => $sisaTagihanTotal,
        'tokenNota'           => $tokenNota,
        'urlNota'             => $urlNota,
        'qrSvgThermal'        => $qrSvgThermal,
        'noWa'                => $noWa,
        'hasWa'               => $hasWa,
        'pesanWa'             => $pesanWa,
        'linkWa'              => $linkWa,
    ];
}

/**
 * Merender CSS modal pratinjau & @media print kertas thermal 80mm terpusat (bukan A4/Letter).
 */
function pesanan_render_style_thermal(string $extraHideSelectors = ''): void
{
    $extraHide = trim($extraHideSelectors) !== '' ? ($extraHideSelectors . ",\n        ") : '';
    ?>
<style>
    /* Modal Pratinjau Struk Thermal (Nota Cucian & Nota Pelanggan) */
    .th-overlay { display: none; position: fixed; inset: 0; z-index: 65; background: rgba(15, 23, 42, .45); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); align-items: center; justify-content: center; padding: 16px; }
    .th-overlay.show { display: flex; }
    .th-dialog { background: #f1f5f9; border-radius: 20px; width: 100%; max-width: 440px; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .28); }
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
    .th-btn-wa { background: #fff; border: 1px solid #6ee7b7; color: #059669; }
    .th-btn-wa:hover { background: #ecfdf5; }
    .th-btn-pri { background: #0085ff; border: 1px solid #0085ff; color: #fff; box-shadow: 0 4px 10px rgba(0, 133, 255, .25); }
    .th-btn-pri:hover { background: #0070d8; }

    /* Kertas Struk Thermal (Nota Pelanggan & Nota Cucian) */
    #thermal-print-area,
    #cucian-print-area {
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
    #cucian-print-area {
        display: flex;
        flex-direction: column;
        gap: 18px;
        background: transparent;
        padding: 0;
        box-shadow: none;
    }
    .cucian-label-sheet {
        width: 100%;
        background: #ffffff;
        color: #111111;
        padding: 24px 20px 28px;
        box-sizing: border-box;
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
    .th-kode { font-size: 12px; font-weight: 700; color: #000; margin: 0 0 2px; word-break: break-word; }
    .th-kode-lg { font-size: 16px; font-weight: 700; color: #000; margin: 4px 0; letter-spacing: 0.04em; word-break: break-word; }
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
            size: 80mm 240mm;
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
        <?= $extraHide ?>.th-dialog-head,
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
        .th-overlay {
            display: none !important;
            position: static !important;
            inset: auto !important;
            width: 100% !important;
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
            backdrop-filter: none !important;
        }
        body[data-print-target="cucian"] #modalLabelCucian,
        body[data-print-target="pelanggan"] #modalThermal,
        body[data-print-target="both"] #modalLabelCucian,
        body[data-print-target="both"] #modalThermal,
        body:not([data-print-target]) #modalLabelCucian,
        body:not([data-print-target]) #modalThermal {
            display: block !important;
        }
        body[data-print-target="both"] #modalThermal,
        body:not([data-print-target]) #modalLabelCucian ~ #modalThermal {
            page-break-before: always !important;
            break-before: page !important;
        }
        body[data-print-target="cucian"] #modalThermal {
            display: none !important;
        }
        body[data-print-target="pelanggan"] #modalLabelCucian {
            display: none !important;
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
        #thermal-print-area,
        #cucian-print-area {
            display: block !important;
            width: 80mm !important;
            max-width: 100% !important;
            padding: 6mm 4mm 8mm !important;
            margin: 0 auto !important;
            box-shadow: none !important;
            border: 0 !important;
            background: #ffffff !important;
        }
        #thermal-print-area {
            break-inside: avoid !important;
            page-break-inside: avoid !important;
        }
        #cucian-print-area {
            padding: 0 !important;
        }
        .cucian-label-sheet {
            width: 100% !important;
            padding: 6mm 4mm 8mm !important;
            margin: 0 auto !important;
            box-shadow: none !important;
            border: 0 !important;
            page-break-after: always;
            break-after: page;
        }
        .cucian-label-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .th-qr-box {
            width: 34mm !important;
            height: 34mm !important;
        }
    }
</style>
    <?php
}

/**
 * Merender modal pratinjau & area cetak Nota Pelanggan (#modalThermal).
 *
 * @param array<string, mixed> $notaData
 * @param bool $showWhatsAppBtn
 */
function pesanan_render_modal_nota_pelanggan(array $notaData, bool $showWhatsAppBtn = false): void
{
    $rp = fn($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pesananPertama      = $notaData['pesananPertama'];
    $isMulti             = (bool) $notaData['isMulti'];
    $kodeInduk           = (string) $notaData['kodeInduk'];
    $waktuPesan          = (string) $notaData['waktuPesan'];
    $tanggalMasuk        = (string) $notaData['tanggalMasuk'];
    $estimasi            = (string) $notaData['estimasi'];
    $kasir               = (string) $notaData['kasir'];
    $daftarDetailThermal = $notaData['daftarDetailThermal'];
    $semuaLunas          = (bool) $notaData['semuaLunas'];
    $sebagianLunas       = (bool) $notaData['sebagianLunas'];
    $totalHarga          = (float) $notaData['totalHarga'];
    $totalTerbayar       = (float) $notaData['totalTerbayar'];
    $sisaTagihanTotal    = (float) $notaData['sisaTagihanTotal'];
    $metodeLabel         = (string) $notaData['metodeLabel'];
    $noRef               = (string) $notaData['noRef'];
    $waktuBayarPendek    = (string) $notaData['waktuBayarPendek'];
    $qrSvgThermal        = (string) $notaData['qrSvgThermal'];
    $catatanGabungan     = (string) $notaData['catatanGabungan'];
    $urlNota             = (string) $notaData['urlNota'];
    $linkWa              = (string) $notaData['linkWa'];
    $hasWa               = (bool) ($notaData['hasWa'] ?? ($linkWa !== ''));
    ?>
<div id="modalThermal" class="th-overlay" onclick="if (event.target === this) tutupModalThermal()">
    <div class="th-dialog" role="dialog" aria-modal="true" aria-labelledby="modalThermalTitle">
        <div class="th-dialog-head">
            <h3 id="modalThermalTitle" class="th-dialog-title">Pratinjau Nota Pelanggan (Thermal)</h3>
            <button type="button" class="th-dialog-close" onclick="tutupModalThermal()" aria-label="Tutup">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="th-dialog-body">
            <!-- Area cetak thermal Nota Pelanggan -->
            <article id="thermal-print-area" aria-label="Struk Thermal Nota Pelanggan Fast Wash">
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

                <div class="th-kv"><span class="k">Pelanggan</span><span class="v bold"><?php echo e((string) $pesananPertama['nama_pelanggan']); ?></span></div>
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
                <?php if ($showWhatsAppBtn && $hasWa && $linkWa !== ''): ?>
                    <a href="<?php echo e($linkWa); ?>" target="_blank" rel="noopener noreferrer" class="th-btn th-btn-wa">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm0 18.281c-1.484 0-2.938-.391-4.219-1.141l-.313-.188-3.125.813.844-3.047-.203-.313a8.268 8.268 0 0 1-1.266-4.438c0-4.578 3.719-8.297 8.281-8.297 4.578 0 8.297 3.719 8.297 8.297 0 4.563-3.719 8.297-8.297 8.297zm4.547-6.219c-.25-.125-1.469-.719-1.703-.813-.219-.078-.391-.125-.547.125-.172.25-.641.813-.781.969-.141.172-.297.188-.547.063-.25-.125-1.047-.391-2-1.234-.734-.656-1.234-1.469-1.375-1.719-.141-.25-.016-.391.109-.516.109-.109.25-.297.375-.438.125-.141.172-.25.25-.406.078-.172.047-.313-.016-.438-.063-.125-.547-1.344-.766-1.844-.203-.484-.406-.422-.547-.422h-.469c-.172 0-.438.063-.656.313-.234.25-.875.859-.875 2.078 0 1.234.891 2.422 1.016 2.594.125.172 1.75 2.672 4.25 3.75.594.25 1.063.406 1.422.516.594.188 1.141.156 1.563.094.484-.078 1.469-.609 1.688-1.188.203-.578.203-1.078.141-1.188-.063-.109-.234-.172-.484-.297z"/></svg>
                        <span>Kirim WA</span>
                    </a>
                <?php endif; ?>
                <a href="<?php echo e($urlNota); ?>" target="_blank" rel="noopener" class="th-btn th-btn-sec">Buka Nota</a>
                <button type="button" class="th-btn th-btn-pri" onclick="cetakThermal()">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span>Cetak Nota Pelanggan</span>
                </button>
            </div>
        </div>
    </div>
</div>
<script>
    window.fastwashSyncThermalPageSize = function (mode) {
        var target = mode || document.body.getAttribute('data-print-target') || 'both';
        var pxToMm = 25.4 / 96;
        var maxPx = 0;

        function measureHiddenOverlay(overlayId, selector, allItems) {
            var overlay = document.getElementById(overlayId);
            if (!overlay) return 0;
            var wasOpen = overlay.classList.contains('show');
            var prevStyle = overlay.getAttribute('style') || '';
            if (!wasOpen) {
                overlay.style.cssText = 'display:block;visibility:hidden;position:fixed;left:-9999px;top:0;width:100%;pointer-events:none;';
            }
            var measured = 0;
            var nodes = allItems ? overlay.querySelectorAll(selector) : [overlay.querySelector(selector)];
            nodes.forEach(function (el) {
                if (!el) return;
                var prevW = el.style.width;
                var prevPad = el.style.padding;
                var prevBox = el.style.boxSizing;
                el.style.width = '80mm';
                el.style.padding = '6mm 4mm 8mm';
                el.style.boxSizing = 'border-box';
                measured = Math.max(measured, el.offsetHeight || el.scrollHeight || 0);
                el.style.width = prevW;
                el.style.padding = prevPad;
                el.style.boxSizing = prevBox;
            });
            if (!wasOpen) {
                if (prevStyle) {
                    overlay.setAttribute('style', prevStyle);
                } else {
                    overlay.removeAttribute('style');
                }
            }
            return measured;
        }

        var cucianPx = 0;
        var pelangganPx = 0;
        if (target === 'cucian' || target === 'both') {
            cucianPx = measureHiddenOverlay('modalLabelCucian', '.cucian-label-sheet', true);
        }
        if (target === 'pelanggan' || target === 'both' || !document.getElementById('modalLabelCucian')) {
            pelangganPx = measureHiddenOverlay('modalThermal', '#thermal-print-area', false);
        }

        var cucianMm = cucianPx > 0 ? Math.max(120, Math.ceil(cucianPx * pxToMm) + 16) : 140;
        var pelangganMm = pelangganPx > 0 ? Math.max(220, Math.ceil(pelangganPx * pxToMm) + 30) : 240;
        var defaultMm = target === 'cucian' ? cucianMm : Math.max(cucianMm, pelangganMm);

        var styleEl = document.getElementById('fastwash-dynamic-page');
        if (!styleEl) {
            styleEl = document.createElement('style');
            styleEl.id = 'fastwash-dynamic-page';
            document.body.appendChild(styleEl);
        } else if (styleEl.parentNode !== document.body) {
            document.body.appendChild(styleEl);
        }
        styleEl.textContent =
            '@media print {' +
            '  @page { size: 80mm ' + defaultMm + 'mm; margin: 0; }' +
            '  @page cucianPage { size: 80mm ' + cucianMm + 'mm; margin: 0; }' +
            '  @page pelangganPage { size: 80mm ' + pelangganMm + 'mm; margin: 0; }' +
            '  #modalLabelCucian, .cucian-label-sheet { page: cucianPage; }' +
            '  #modalThermal, #thermal-print-area { page: pelangganPage; }' +
            '}';
    };

    if (!window.__fastwashBeforePrintBound) {
        window.__fastwashBeforePrintBound = true;
        window.addEventListener('beforeprint', function () {
            window.fastwashSyncThermalPageSize();
        });
    }
</script>
    <?php
}
