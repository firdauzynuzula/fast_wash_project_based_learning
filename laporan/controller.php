<?php
/**
 * Fast Wash - Controller Modul Laporan
 * Mengelola otorisasi peran pemilik, normalisasi periode tanggal, pengambilan data analitik,
 * serialisasi data grafik ApexCharts, pemanggilan view laporan, serta ekspor PDF Laporan Keuangan.
 */

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Memastikan hanya pengguna ber-role 'pemilik' (atau 'admin' sesi lama) yang dapat mengakses modul laporan.
 *
 * @return void
 */
function laporan_guard_pemilik(): void
{
    global $base;

    $role = $_SESSION['role'] ?? '';
    if ($role !== 'pemilik' && $role !== 'admin') {
        $_SESSION['flash_error'] = 'Akses ditolak: Halaman laporan pendapatan hanya dapat diakses oleh Pemilik Toko.';
        header('Location: ' . $base . 'dashboard');
        exit;
    }
}

/**
 * Menormalkan parameter filter periode & rentang tanggal secara aman (YYYY-MM-DD, mulai <= akhir).
 *
 * @param array $query Parameter GET
 * @return array{periode: string, mulai: string, akhir: string, label_periode: string}
 */
function laporan_resolve_periode(array $query): array
{
    $periode = strtolower(trim((string) ($query['periode'] ?? 'bulanan')));
    $mulai   = trim((string) ($query['mulai'] ?? ''));
    $akhir   = trim((string) ($query['akhir'] ?? ''));

    $today = date('Y-m-d');

    switch ($periode) {
        case 'harian':
            $mulai = $today;
            $akhir = $today;
            break;

        case 'mingguan':
            $mulai = date('Y-m-d', strtotime('-6 days'));
            $akhir = $today;
            break;

        case 'tahunan':
            $mulai = date('Y-01-01');
            $akhir = date('Y-12-31');
            break;

        case 'kustom':
            $validMulai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai) && strtotime($mulai) !== false;
            $validAkhir = preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir) && strtotime($akhir) !== false;

            if (!$validMulai || !$validAkhir || $mulai > $akhir) {
                $periode = 'bulanan';
                $mulai   = date('Y-m-01');
                $akhir   = date('Y-m-t');
            } else {
                // Batasi rentang maksimal 366 hari untuk performa grafik & PDF
                $diffDays = (strtotime($akhir) - strtotime($mulai)) / 86400;
                if ($diffDays > 366) {
                    $mulai = date('Y-m-d', strtotime($akhir . ' -365 days'));
                }
            }
            break;

        case 'bulanan':
        default:
            $periode = 'bulanan';
            $mulai   = date('Y-m-01');
            $akhir   = date('Y-m-t');
            break;
    }

    if ($mulai === $akhir) {
        $labelPeriode = date('d F Y', strtotime($mulai));
    } else {
        $labelPeriode = date('d M Y', strtotime($mulai)) . ' – ' . date('d M Y', strtotime($akhir));
    }

    return [
        'periode'       => $periode,
        'mulai'         => $mulai,
        'akhir'         => $akhir,
        'label_periode' => $labelPeriode,
    ];
}

/**
 * Controller utama halaman Laporan Pendapatan (GET /laporan).
 *
 * @param PDO $pdo
 * @return void
 */
function laporan_controller_index(PDO $pdo): void
{
    global $base;

    laporan_guard_pemilik();

    $resolved     = laporan_resolve_periode($_GET);
    $periode      = $resolved['periode'];
    $mulai        = $resolved['mulai'];
    $akhir        = $resolved['akhir'];
    $labelPeriode = $resolved['label_periode'];

    // Query Data Analitik dari Model
    $kpi               = laporan_ambil_kpi_pendapatan($pdo, $mulai, $akhir);
    $deretHarian       = laporan_ambil_deret_harian($pdo, $mulai, $akhir);
    $pendapatanLayanan = laporan_ambil_pendapatan_per_layanan($pdo, $mulai, $akhir);

    // Siapkan Data Serialisasi JSON untuk ApexCharts Flowbite
    $chartCategories = [];
    $chartSeries     = [];
    foreach ($deretHarian as $d) {
        $chartCategories[] = date('d M', strtotime($d['tanggal']));
        $chartSeries[]     = (float) $d['total_pendapatan'];
    }

    $jsonCategories = json_encode($chartCategories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    $jsonSeries     = json_encode($chartSeries, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

    // Muat View
    $title = 'Laporan Pendapatan';
    require __DIR__ . '/view.php';
}

/**
 * Membangun biner PDF Laporan Keuangan menggunakan Dompdf.
 * Dipisahkan agar dapat diuji ulang tanpa langsung mengirim header HTTP.
 *
 * @param PDO $pdo
 * @param array $query
 * @param int $idPengguna
 * @return array{filename: string, pdf: string}
 */
function laporan_bangun_pdf_keuangan(PDO $pdo, array $query, int $idPengguna): array
{
    $autoloadPath = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        throw new RuntimeException('Pustaka PDF (Dompdf) belum terpasang. Jalankan "composer install" terlebih dahulu.');
    }
    require_once $autoloadPath;

    $resolved     = laporan_resolve_periode($query);
    $mulai        = $resolved['mulai'];
    $akhir        = $resolved['akhir'];
    $labelPeriode = $resolved['label_periode'];

    $kpi               = laporan_ambil_kpi_pendapatan($pdo, $mulai, $akhir);
    $pendapatanLayanan = laporan_ambil_pendapatan_per_layanan($pdo, $mulai, $akhir);
    $ringkasanMetode   = laporan_ambil_ringkasan_metode($pdo, $mulai, $akhir);
    $rincianTransaksi  = laporan_ambil_rincian_transaksi_lunas($pdo, $mulai, $akhir);
    $namaPemilik       = laporan_ambil_nama_pemilik($pdo, $idPengguna);
    $nomorDokumen      = 'LK-FW-' . date('Ymd', strtotime($mulai)) . '-' . date('md', strtotime($akhir));
    $waktuCetak        = date('d F Y, H:i') . ' WIB';

    ob_start();
    require __DIR__ . '/pdf_template.php';
    $html = (string) ob_get_clean();

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    // Tambahkan nomor halaman di kanan bawah setiap halaman
    $canvas = $dompdf->getCanvas();
    if ($canvas !== null) {
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(480, 815, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.58, 0.64, 0.72]);
    }

    return [
        'filename' => 'Laporan-Keuangan-FastWash-' . $mulai . '_sd_' . $akhir . '.pdf',
        'pdf'      => $dompdf->output(),
    ];
}

/**
 * Controller untuk mengunduh Laporan Keuangan resmi dalam format PDF (GET /laporan/export_pdf).
 *
 * @param PDO $pdo
 * @return void
 */
function laporan_controller_export_pdf(PDO $pdo): void
{
    global $base;

    laporan_guard_pemilik();

    $idPengguna = (int) ($_SESSION['user_id'] ?? 0);

    try {
        $hasil = laporan_bangun_pdf_keuangan($pdo, $_GET, $idPengguna);
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Gagal membuat PDF laporan keuangan: ' . $e->getMessage();
        header('Location: ' . $base . 'laporan');
        exit;
    }

    if (ob_get_length()) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $hasil['filename'] . '"');
    header('Content-Length: ' . strlen($hasil['pdf']));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    echo $hasil['pdf'];
    exit;
}
