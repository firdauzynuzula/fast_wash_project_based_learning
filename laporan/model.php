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
