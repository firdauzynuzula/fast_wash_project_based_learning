<?php
/**
 * Fast Wash - Controller Modul Dasbor
 * Mengelola deteksi peran sesi (pemilik vs karyawan), penyiapan data KPI & grafik,
 * serta pemilihan tampilan antarmuka yang tepat.
 */

/**
 * Controller utama halaman Dasbor (GET /dashboard).
 *
 * @param PDO $pdo
 * @return void
 */
function dashboard_controller_index(PDO $pdo): void
{
    global $base;

    // 1. Normalisasi Peran & Guard Sesi
    $rawRole = $_SESSION['role'] ?? '';
    $role = ($rawRole === 'admin') ? 'pemilik' : $rawRole;

    if ($role !== 'pemilik' && $role !== 'karyawan') {
        akhiri_sesi($pdo);
        $_SESSION['flash_error'] = 'Peran akun tidak dikenali.';
        header('Location: ' . $base . '');
        exit;
    }

    $title = 'Dasbor';
    $userName = $_SESSION['nama'] ?? ($role === 'pemilik' ? 'Pemilik' : 'Karyawan');

    // 2. Dispatch Berdasarkan Peran
    if ($role === 'pemilik') {
        // --- DATA DASBOR PEMILIK ---
        $ringkasan = dashboard_ambil_ringkasan($pdo);

        // Metrik 4 Kartu KPI
        $totalPesananHariIni = (int) $ringkasan['total_pesanan_hari_ini'];
        if ($totalPesananHariIni === 0) {
            $perubahanPesanan = [
                'label' => 'Belum ada pesanan hari ini',
                'class' => 'text-slate-400',
                'naik'  => null,
            ];
        } else {
            $perubahanPesanan = dashboard_hitung_persen_perubahan(
                (float) $totalPesananHariIni,
                (float) $ringkasan['total_pesanan_kemarin']
            );
            if (($perubahanPesanan['naik'] ?? null) === false) {
                $perubahanPesanan = [
                    'label' => '+' . $totalPesananHariIni . ' pesanan hari ini',
                    'class' => 'text-emerald-500',
                    'naik'  => true,
                ];
            }
        }

        $kpiPesanan = [
            'total'     => $totalPesananHariIni,
            'perubahan' => $perubahanPesanan,
        ];

        $pendapatanHariIni = (float) $ringkasan['pendapatan_hari_ini'];
        if ($pendapatanHariIni <= 0) {
            $perubahanPendapatan = [
                'label' => 'Tidak ada pesanan hari ini',
                'class' => 'text-slate-400',
                'naik'  => null,
            ];
        } else {
            $perubahanPendapatan = dashboard_hitung_persen_perubahan(
                $pendapatanHariIni,
                (float) $ringkasan['pendapatan_kemarin']
            );
            if (($perubahanPendapatan['naik'] ?? null) === false) {
                $perubahanPendapatan = [
                    'label' => '+' . dashboard_format_rupiah_ringkas($pendapatanHariIni) . ' hari ini',
                    'class' => 'text-emerald-500',
                    'naik'  => true,
                ];
            }
        }

        $kpiPendapatan = [
            'nominal'   => dashboard_format_rupiah_ringkas($pendapatanHariIni),
            'perubahan' => $perubahanPendapatan,
        ];

        $kpiPelanggan = [
            'aktif' => $ringkasan['pelanggan_aktif'],
            'baru'  => '+' . $ringkasan['pelanggan_baru_minggu_ini'] . ' baru di minggu ini',
        ];

        $kpiSiapDiambil = [
            'total'     => $ringkasan['siap_diambil'],
            'sebelum17' => $ringkasan['siap_diambil'] . ' siap diambil',
        ];

        // Deret Grafik Pendapatan 7 Hari Terakhir (selalu dimulai dari Senin s.d. Minggu)
        $deret7Hari = dashboard_ambil_pendapatan_7_hari($pdo);
        $pendapatanPerHari = [1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0, 5 => 0.0, 6 => 0.0, 7 => 0.0];
        $totalPendapatan7Hari = 0.0;

        foreach ($deret7Hari as $d) {
            $isoHari = (int) date('N', strtotime($d['tanggal'])); // 1 = Senin ... 7 = Minggu
            $nilai = (float) $d['pendapatan'];
            $pendapatanPerHari[$isoHari] = $nilai;
            $totalPendapatan7Hari += $nilai;
        }

        $chartCategories = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $chartSeries = array_values($pendapatanPerHari);

        $labelTotal7Hari = dashboard_format_rupiah_ringkas($totalPendapatan7Hari);
        $jsonCategories = json_encode($chartCategories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        $jsonSeries = json_encode($chartSeries, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

        // 3 Pesanan Terbaru
        $pesananTerbaru = dashboard_ambil_pesanan_terbaru($pdo, 3);

        require __DIR__ . '/view_pemilik.php';
        return;
    }

    // --- DATA DASBOR KARYAWAN ---
    $hariIniIndonesia = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
    ][date('l')] . ', ' . date('d F Y');

    $ringkasan = dashboard_ambil_ringkasan($pdo);
    $statusRekap = dashboard_ambil_jumlah_per_status($pdo);
    $selesaiBelumLunas = dashboard_ambil_selesai_belum_lunas($pdo);

    // Hitung info selisih pesanan kemarin
    $selisihPesanan = $ringkasan['total_pesanan_hari_ini'] - $ringkasan['total_pesanan_kemarin'];
    $infoSelisihPesanan = ($selisihPesanan >= 0 ? '+' : '') . $selisihPesanan . ' dari kemarin';

    // Absensi karyawan login
    $idKaryawan = ambil_id_karyawan_sesi($pdo) ?? 0;
    $absensiRow = dashboard_ambil_absensi_hari_ini($pdo, $idKaryawan);

    $presensiHariIni = [
        'jam_masuk'  => '--:--',
        'jam_pulang' => '--:--',
        'status'     => 'tidak hadir',
    ];
    $jamKerjaTeks = '0j 0m';
    $jamMasukTeks = 'Belum check-in';

    if ($absensiRow && !empty($absensiRow['jam_masuk'])) {
        $tsMasuk = strtotime($absensiRow['jam_masuk']);
        $presensiHariIni['jam_masuk'] = date('H:i', $tsMasuk);
        $presensiHariIni['status'] = $absensiRow['status'];
        $jamMasukTeks = 'Check-in ' . $presensiHariIni['jam_masuk'];

        $tsAkhir = !empty($absensiRow['jam_pulang']) ? strtotime($absensiRow['jam_pulang']) : time();
        if (!empty($absensiRow['jam_pulang'])) {
            $presensiHariIni['jam_pulang'] = date('H:i', strtotime($absensiRow['jam_pulang']));
        }

        $durasiDetik = max(0, $tsAkhir - $tsMasuk);
        $jam = floor($durasiDetik / 3600);
        $menit = floor(($durasiDetik % 3600) / 60);
        $jamKerjaTeks = "{$jam}j {$menit}m";
    }

    $metrik = [
        'pesanan_hari_ini' => $ringkasan['total_pesanan_hari_ini'],
        'selisih_kemarin'  => $infoSelisihPesanan,
        'sedang_diproses'  => $statusRekap['diproses'] ?? 0,
        'info_proses'      => ($statusRekap['diterima'] ?? 0) . ' menunggu diproses',
        'siap_diambil'     => $ringkasan['siap_diambil'],
        'info_siap'        => $selesaiBelumLunas . ' menunggu bayar',
        'jam_kerja'        => $jamKerjaTeks,
        'jam_masuk'        => $jamMasukTeks,
    ];

    // Antrian pengerjaan (4 item aktif: diterima / diproses / selesai)
    $antrianRaw = dashboard_ambil_pesanan_terbaru($pdo, 4, ['diterima', 'diproses', 'selesai']);
    $antrianPengerjaan = [];
    foreach ($antrianRaw as $item) {
        $badge = dashboard_badge_status($item['status']);
        $antrianPengerjaan[] = [
            'id_pesanan'     => $item['id_pesanan'],
            'kode_pesanan'   => $item['kode_pesanan'],
            'nama_pelanggan' => $item['nama_pelanggan'],
            'layanan'        => $item['layanan'],
            'berat_kg'       => $item['total_qty'],
            'status'         => $item['status'],
            'badge_label'    => $badge['label'],
            'badge_class'    => $badge['class'],
        ];
    }

    require __DIR__ . '/view_karyawan.php';
}
