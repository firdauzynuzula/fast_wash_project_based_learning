<?php
/**
 * Fast Wash - Model Modul Dasbor
 * Mengelola seluruh query PostgreSQL yang menyuplai data metrik, grafik,
 * dan antrian pesanan untuk Dasbor Pemilik dan Karyawan.
 */

/**
 * Mengambil ringkasan metrik hari ini dari view v_dasbor_hari_ini.
 *
 * @param PDO $pdo
 * @return array{
 *   total_pesanan_hari_ini: int,
 *   total_pesanan_kemarin: int,
 *   pendapatan_hari_ini: float,
 *   pendapatan_kemarin: float,
 *   pelanggan_aktif: int,
 *   pelanggan_baru_minggu_ini: int,
 *   siap_diambil: int,
 *   siap_diambil_sebelum_17: int
 * }
 */
function dashboard_ambil_ringkasan(PDO $pdo): array
{
    $default = [
        'total_pesanan_hari_ini'    => 0,
        'total_pesanan_kemarin'     => 0,
        'pendapatan_hari_ini'       => 0.0,
        'pendapatan_kemarin'        => 0.0,
        'pelanggan_aktif'           => 0,
        'pelanggan_baru_minggu_ini' => 0,
        'siap_diambil'              => 0,
        'siap_diambil_sebelum_17'   => 0,
    ];

    try {
        $stmt = $pdo->query("SELECT * FROM v_dasbor_hari_ini LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return [
                'total_pesanan_hari_ini'    => max(0, (int) ($row['total_pesanan_hari_ini'] ?? 0)),
                'total_pesanan_kemarin'     => max(0, (int) ($row['total_pesanan_kemarin'] ?? 0)),
                'pendapatan_hari_ini'       => max(0.0, (float) ($row['pendapatan_hari_ini'] ?? 0)),
                'pendapatan_kemarin'        => max(0.0, (float) ($row['pendapatan_kemarin'] ?? 0)),
                'pelanggan_aktif'           => max(0, (int) ($row['pelanggan_aktif'] ?? 0)),
                'pelanggan_baru_minggu_ini' => max(0, (int) ($row['pelanggan_baru_minggu_ini'] ?? 0)),
                'siap_diambil'              => max(0, (int) ($row['siap_diambil'] ?? 0)),
                'siap_diambil_sebelum_17'   => max(0, (int) ($row['siap_diambil_sebelum_17'] ?? 0)),
            ];
        }
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_ringkasan: " . $e->getMessage());
    }

    return $default;
}

/**
 * Mengambil deret pendapatan minggu berjalan (Senin s.d. Minggu) dari view v_pendapatan_7_hari.
 * Hari yang belum terjadi pada minggu berjalan otomatis bernilai 0.
 *
 * @param PDO $pdo
 * @return array<int, array{tanggal: string, pendapatan: float}>
 */
function dashboard_ambil_pendapatan_7_hari(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("SELECT tanggal::TEXT AS tanggal, pendapatan FROM v_pendapatan_7_hari ORDER BY tanggal ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $hasil = [];
            foreach ($rows as $r) {
                $hasil[] = [
                    'tanggal'    => (string) $r['tanggal'],
                    'pendapatan' => (float) $r['pendapatan'],
                ];
            }
            return $hasil;
        }
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_pendapatan_7_hari: " . $e->getMessage());
    }

    // Fallback: minggu berjalan (Senin s.d. Minggu) dengan nominal 0
    $seninMingguIni = strtotime('monday this week');
    $fallback = [];
    for ($i = 0; $i < 7; $i++) {
        $fallback[] = [
            'tanggal'    => date('Y-m-d', strtotime("+{$i} days", $seninMingguIni)),
            'pendapatan' => 0.0,
        ];
    }
    return $fallback;
}

/**
 * Mengambil daftar pesanan terbaru dari view v_pesanan_terbaru.
 *
 * @param PDO $pdo
 * @param int $limit
 * @param array<string>|null $statusFilter
 * @return array<int, array{
 *   id_pesanan: int,
 *   kode_pesanan: string,
 *   nama_pelanggan: string,
 *   layanan: string,
 *   total_qty: float,
 *   status: string,
 *   tanggal_pesan: string
 * }>
 */
function dashboard_ambil_pesanan_terbaru(PDO $pdo, int $limit = 3, ?array $statusFilter = null): array
{
    try {
        $sql = "SELECT id_pesanan, kode_pesanan, nama_pelanggan, layanan, total_qty, status, tanggal_pesan
                  FROM v_pesanan_terbaru";
        $params = [];

        if (!empty($statusFilter)) {
            $placeholders = [];
            foreach ($statusFilter as $idx => $st) {
                $ph = ":st_" . $idx;
                $placeholders[] = $ph;
                $params[$ph] = $st;
            }
            $sql .= " WHERE status IN (" . implode(', ', $placeholders) . ")";
        }

        $sql .= " ORDER BY tanggal_pesan DESC LIMIT :limit";
        $stmt = $pdo->prepare($sql);

        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasil = [];
        foreach ($rows as $r) {
            $hasil[] = [
                'id_pesanan'     => (int) $r['id_pesanan'],
                'kode_pesanan'   => (string) $r['kode_pesanan'],
                'nama_pelanggan' => (string) ($r['nama_pelanggan'] ?? 'Pelanggan'),
                'layanan'        => (string) ($r['layanan'] ?? 'Layanan'),
                'total_qty'      => (float) ($r['total_qty'] ?? 0),
                'status'         => (string) ($r['status'] ?? 'diterima'),
                'tanggal_pesan'  => (string) ($r['tanggal_pesan'] ?? ''),
            ];
        }
        return $hasil;
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_pesanan_terbaru: " . $e->getMessage());
        return [];
    }
}

/**
 * Mengambil ringkasan jumlah pesanan per status dari view v_rekap_pesanan_per_status.
 *
 * @param PDO $pdo
 * @return array<string, int>
 */
function dashboard_ambil_jumlah_per_status(PDO $pdo): array
{
    $rekap = [
        'pending'     => 0,
        'diterima'    => 0,
        'diproses'    => 0,
        'dicuci'      => 0,
        'dikeringkan' => 0,
        'disetrika'   => 0,
        'selesai'     => 0,
        'diambil'     => 0,
    ];

    try {
        $stmt = $pdo->query("SELECT status, jumlah_pesanan FROM v_rekap_pesanan_per_status");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $st = strtolower(trim((string) $r['status']));
            $rekap[$st] = (int) $r['jumlah_pesanan'];
        }
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_jumlah_per_status: " . $e->getMessage());
    }

    return $rekap;
}

/**
 * Menghitung pesanan dengan status 'selesai' yang belum lunas (status_bayar <> 'lunas').
 *
 * @param PDO $pdo
 * @return int
 */
function dashboard_ambil_selesai_belum_lunas(PDO $pdo): int
{
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM pesanan WHERE status = 'selesai' AND status_bayar <> 'lunas'");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_selesai_belum_lunas: " . $e->getMessage());
        return 0;
    }
}

/**
 * Mengambil data absensi hari ini untuk seorang karyawan.
 *
 * @param PDO $pdo
 * @param int $idKaryawan
 * @return array{jam_masuk: ?string, jam_pulang: ?string, status: string}|null
 */
function dashboard_ambil_absensi_hari_ini(PDO $pdo, int $idPengguna): ?array
{
    if ($idPengguna <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT jam_masuk, jam_pulang, status
              FROM absensi
             WHERE id_pengguna = :id_pengguna
               AND tanggal = CURRENT_DATE
             LIMIT 1
        ");
        $stmt->bindValue(':id_pengguna', $idPengguna, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return [
                'jam_masuk'  => $row['jam_masuk'] ? (string) $row['jam_masuk'] : null,
                'jam_pulang' => $row['jam_pulang'] ? (string) $row['jam_pulang'] : null,
                'status'     => (string) ($row['status'] ?? 'hadir'),
            ];
        }
    } catch (PDOException $e) {
        error_log("Galat dashboard_ambil_absensi_hari_ini: " . $e->getMessage());
    }

    return null;
}
