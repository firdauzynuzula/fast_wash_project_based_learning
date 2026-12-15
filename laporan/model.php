<?php
/**
 * Fast Wash - Model Modul Laporan
 * Mengelola seluruh query PostgreSQL untuk analitik keuangan, deret pendapatan harian, dan kontribusi layanan.
 */

/**
 * Mengambil 4 kartu KPI pendapatan pada rentang tanggal tertentu.
 *
 * @param PDO $pdo
 * @param string $mulai Format YYYY-MM-DD
 * @param string $akhir Format YYYY-MM-DD
 * @return array{total_pendapatan: float, belum_dibayar: float, jumlah_belum_lunas: int, total_pesanan: int, pesanan_lunas: int, rata_rata_transaksi: float}
 */
function laporan_ambil_kpi_pendapatan(PDO $pdo, string $mulai, string $akhir): array
{
    // 1. Total Pendapatan dari v_laporan_pendapatan_harian
    $stmtPendapatan = $pdo->prepare("
        SELECT COALESCE(SUM(total_pendapatan), 0)
          FROM v_laporan_pendapatan_harian
         WHERE tanggal BETWEEN :mulai AND :akhir
    ");
    $stmtPendapatan->execute([':mulai' => $mulai, ':akhir' => $akhir]);
    $totalPendapatan = (float) $stmtPendapatan->fetchColumn();

    // 2. Belum Dibayar & Jumlah Pesanan Belum Lunas
    $stmtTunggakan = $pdo->prepare("
        SELECT COUNT(*) AS jumlah_belum_lunas,
               COALESCE(SUM(GREATEST(0, p.total_harga - COALESCE(t.terbayar, 0))), 0) AS total_belum_dibayar
          FROM pesanan p
          LEFT JOIN (
              SELECT id_pesanan, SUM(jumlah_bayar) AS terbayar
                FROM riwayat_transaksi
               WHERE status_transaksi = 'lunas'
               GROUP BY id_pesanan
          ) t ON t.id_pesanan = p.id_pesanan
         WHERE p.tanggal_pesan::DATE BETWEEN :mulai AND :akhir
           AND p.status_bayar IN ('belum_lunas', 'sebagian')
    ");
    $stmtTunggakan->execute([':mulai' => $mulai, ':akhir' => $akhir]);
    $tunggakan = $stmtTunggakan->fetch() ?: ['jumlah_belum_lunas' => 0, 'total_belum_dibayar' => 0];

    // 3. Pesanan Lunas & Total Pesanan Periode
    $stmtPesanan = $pdo->prepare("
        SELECT COUNT(*) AS total_pesanan,
               COUNT(*) FILTER (WHERE status_bayar = 'lunas') AS pesanan_lunas
          FROM pesanan
         WHERE tanggal_pesan::DATE BETWEEN :mulai AND :akhir
    ");
    $stmtPesanan->execute([':mulai' => $mulai, ':akhir' => $akhir]);
    $pesanan = $stmtPesanan->fetch() ?: ['total_pesanan' => 0, 'pesanan_lunas' => 0];

    $pesananLunas = (int) $pesanan['pesanan_lunas'];
    $rataRata = $pesananLunas > 0 ? ($totalPendapatan / $pesananLunas) : 0.0;

    return [
        'total_pendapatan'    => $totalPendapatan,
        'belum_dibayar'       => (float) $tunggakan['total_belum_dibayar'],
        'jumlah_belum_lunas'  => (int) $tunggakan['jumlah_belum_lunas'],
        'total_pesanan'       => (int) $pesanan['total_pesanan'],
        'pesanan_lunas'       => $pesananLunas,
        'rata_rata_transaksi' => $rataRata,
    ];
}

/**
 * Mengambil deret tanggal harian lengkap dalam rentang tanggal menggunakan GENERATE_SERIES
 * yang di-LEFT JOIN dengan v_laporan_pendapatan_harian (hari tanpa transaksi bernilai 0).
 *
 * @param PDO $pdo
 * @param string $mulai Format YYYY-MM-DD
 * @param string $akhir Format YYYY-MM-DD
 * @return array
 */
function laporan_ambil_deret_harian(PDO $pdo, string $mulai, string $akhir): array
{
    $sql = "
        SELECT d::DATE AS tanggal,
               COALESCE(v.total_pendapatan, 0) AS total_pendapatan,
               COALESCE(v.jumlah_transaksi, 0)  AS jumlah_transaksi
          FROM GENERATE_SERIES(:mulai::DATE, :akhir::DATE, INTERVAL '1 day') d
          LEFT JOIN v_laporan_pendapatan_harian v ON v.tanggal = d::DATE
         ORDER BY d::DATE ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);

    $rows = $stmt->fetchAll();
    return array_map(function ($r) {
        return [
            'tanggal'          => $r['tanggal'],
            'total_pendapatan' => (float) $r['total_pendapatan'],
            'jumlah_transaksi' => (int) $r['jumlah_transaksi'],
        ];
    }, $rows);
}

/**
 * Mengambil kontribusi pendapatan dan volume per jenis layanan untuk pesanan berstatus 'lunas'.
 *
 * @param PDO $pdo
 * @param string $mulai Format YYYY-MM-DD
 * @param string $akhir Format YYYY-MM-DD
 * @return array
 */
function laporan_ambil_pendapatan_per_layanan(PDO $pdo, string $mulai, string $akhir): array
{
    $sql = "
        SELECT COALESCE(
                   MIN(l.id_layanan) FILTER (WHERE l.delete_at IS NULL),
                   MAX(l.id_layanan)
               ) AS id_layanan,
               COALESCE(
                   MAX(l.nama_layanan) FILTER (WHERE l.delete_at IS NULL),
                   MAX(l.nama_layanan)
               ) AS nama_layanan,
               COALESCE(
                   MAX(l.satuan) FILTER (WHERE l.delete_at IS NULL),
                   MAX(l.satuan)
               ) AS satuan,
               BOOL_OR(l.delete_at IS NULL) AS masih_aktif,
               COALESCE(SUM(CASE WHEN p.id_pesanan IS NOT NULL THEN dp.subtotal ELSE 0 END), 0) AS total_pendapatan,
               COALESCE(SUM(CASE WHEN p.id_pesanan IS NOT NULL THEN dp.qty ELSE 0 END), 0)      AS total_volume
          FROM layanan l
          LEFT JOIN detail_pesanan dp ON dp.id_layanan = l.id_layanan
          LEFT JOIN pesanan p ON p.id_pesanan = dp.id_pesanan
                             AND p.status_bayar = 'lunas'
                             AND p.tanggal_pesan::DATE BETWEEN :mulai AND :akhir
         GROUP BY LOWER(TRIM(l.nama_layanan))
        HAVING BOOL_OR(l.delete_at IS NULL)
            OR COALESCE(SUM(CASE WHEN p.id_pesanan IS NOT NULL THEN dp.subtotal ELSE 0 END), 0) > 0
         ORDER BY total_pendapatan DESC, nama_layanan ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
    $items = $stmt->fetchAll();

    $grandTotal = 0.0;
    foreach ($items as $item) {
        $grandTotal += (float) $item['total_pendapatan'];
    }

    $result = [];
    foreach ($items as $item) {
        $nominal = (float) $item['total_pendapatan'];
        $persen  = $grandTotal > 0 ? round(($nominal / $grandTotal) * 100, 1) : 0.0;

        $result[] = [
            'id_layanan'       => (int) $item['id_layanan'],
            'nama_layanan'     => $item['nama_layanan'],
            'satuan'           => $item['satuan'] ?? 'kg',
            'masih_aktif'      => !empty($item['masih_aktif']) && $item['masih_aktif'] !== 'f',
            'total_pendapatan' => $nominal,
            'total_volume'     => (float) $item['total_volume'],
            'persentase'       => $persen,
        ];
    }

    return $result;
}

/**
 * Mengambil ringkasan penerimaan kas per metode pembayaran (tunai, qris, transfer)
 * untuk transaksi berstatus 'lunas' dalam rentang tanggal tertentu.
 *
 * @param PDO $pdo
 * @param string $mulai Format YYYY-MM-DD
 * @param string $akhir Format YYYY-MM-DD
 * @return array<int, array{metode: string, jumlah_transaksi: int, total_nominal: float, persentase: float}>
 */
function laporan_ambil_ringkasan_metode(PDO $pdo, string $mulai, string $akhir): array
{
    $stmt = $pdo->prepare("
        SELECT rt.jenis_pembayaran AS metode,
               COUNT(*)            AS jumlah_transaksi,
               COALESCE(SUM(rt.jumlah_bayar), 0) AS total_nominal
          FROM riwayat_transaksi rt
         WHERE rt.status_transaksi = 'lunas'
           AND rt.tanggal_bayar::DATE BETWEEN :mulai AND :akhir
         GROUP BY rt.jenis_pembayaran
    ");
    $stmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);
    $rows = $stmt->fetchAll();

    $map = [
        'tunai'    => ['jumlah_transaksi' => 0, 'total_nominal' => 0.0],
        'qris'     => ['jumlah_transaksi' => 0, 'total_nominal' => 0.0],
        'transfer' => ['jumlah_transaksi' => 0, 'total_nominal' => 0.0],
    ];

    $grandTotal = 0.0;
    foreach ($rows as $row) {
        $m = strtolower((string) ($row['metode'] ?? ''));
        $nominal = (float) ($row['total_nominal'] ?? 0);
        if (isset($map[$m])) {
            $map[$m] = [
                'jumlah_transaksi' => (int) ($row['jumlah_transaksi'] ?? 0),
                'total_nominal'    => $nominal,
            ];
            $grandTotal += $nominal;
        }
    }

    $result = [];
    foreach ($map as $metode => $data) {
        $persen = $grandTotal > 0 ? round(($data['total_nominal'] / $grandTotal) * 100, 1) : 0.0;
        $result[] = [
            'metode'           => $metode,
            'jumlah_transaksi' => $data['jumlah_transaksi'],
            'total_nominal'    => $data['total_nominal'],
            'persentase'       => $persen,
        ];
    }

    return $result;
}

/**
 * Mengambil rincian daftar transaksi pembayaran berstatus 'lunas' dalam periode terpilih.
 *
 * @param PDO $pdo
 * @param string $mulai Format YYYY-MM-DD
 * @param string $akhir Format YYYY-MM-DD
 * @return array<int, array{id_transaksi: int, kode_pesanan: string, nama_pelanggan: string, tanggal_bayar: string, jenis_pembayaran: string, jumlah_bayar: float}>
 */
function laporan_ambil_rincian_transaksi_lunas(PDO $pdo, string $mulai, string $akhir): array
{
    $stmt = $pdo->prepare("
        SELECT rt.id_transaksi,
               p.kode_pesanan,
               pl.nama AS nama_pelanggan,
               rt.tanggal_bayar,
               rt.jenis_pembayaran,
               rt.jumlah_bayar
          FROM riwayat_transaksi rt
          JOIN pesanan p    ON p.id_pesanan   = rt.id_pesanan
          JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
         WHERE rt.status_transaksi = 'lunas'
           AND rt.tanggal_bayar::DATE BETWEEN :mulai AND :akhir
         ORDER BY rt.tanggal_bayar ASC, rt.id_transaksi ASC
    ");
    $stmt->execute([':mulai' => $mulai, ':akhir' => $akhir]);

    return array_map(static function ($r) {
        return [
            'id_transaksi'     => (int) $r['id_transaksi'],
            'kode_pesanan'     => (string) $r['kode_pesanan'],
            'nama_pelanggan'   => (string) $r['nama_pelanggan'],
            'tanggal_bayar'    => (string) $r['tanggal_bayar'],
            'jenis_pembayaran' => (string) $r['jenis_pembayaran'],
            'jumlah_bayar'     => (float) $r['jumlah_bayar'],
        ];
    }, $stmt->fetchAll());
}

/**
 * Mengambil nama pemilik aktif dari sesi pengguna untuk tanda tangan laporan keuangan PDF.
 *
 * @param PDO $pdo
 * @param int $idPengguna
 * @return string
 */
function laporan_ambil_nama_pemilik(PDO $pdo, int $idPengguna): string
{
    if ($idPengguna > 0) {
        $stmt = $pdo->prepare("
            SELECT nama
              FROM pengguna
             WHERE id_pengguna = :id
             LIMIT 1
        ");
        $stmt->execute([':id' => $idPengguna]);
        $nama = $stmt->fetchColumn();
        if (is_string($nama) && trim($nama) !== '') {
            return trim($nama);
        }
    }

    $stmtFallback = $pdo->query("SELECT nama FROM pengguna WHERE role = 'pemilik' ORDER BY id_pengguna ASC LIMIT 1");
    $fallback = $stmtFallback ? $stmtFallback->fetchColumn() : false;
    return (is_string($fallback) && trim($fallback) !== '') ? trim($fallback) : 'Pemilik Fast Wash';
}
