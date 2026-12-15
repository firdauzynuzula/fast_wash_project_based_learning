<?php
/**
 * Fast Wash - Model Modul Pembayaran
 * Mengelola seluruh query dan transaksi database ke PostgreSQL dengan PDO prepared statements.
 */

/**
 * Mengambil ringkasan metrik KPI harian untuk halaman pembayaran.
 *
 * @param PDO $pdo
 * @return array{diterima_hari_ini: float, transaksi_hari_ini: int, belum_dibayar: float}
 */
function pembayaran_ambil_kpi_harian(PDO $pdo): array
{
    // 1. Diterima hari ini & Jumlah transaksi hari ini dari v_laporan_pendapatan_harian
    $stmtHarian = $pdo->prepare("
        SELECT COALESCE(total_pendapatan, 0) AS total_pendapatan,
               COALESCE(jumlah_transaksi, 0) AS jumlah_transaksi
          FROM v_laporan_pendapatan_harian
         WHERE tanggal = CURRENT_DATE
         LIMIT 1
    ");
    $stmtHarian->execute();
    $harian = $stmtHarian->fetch() ?: ['total_pendapatan' => 0, 'jumlah_transaksi' => 0];

    // 2. Total belum dibayar (sisa tagihan pesanan yang belum lunas)
    $stmtTunggakan = $pdo->query("
        SELECT COALESCE(SUM(GREATEST(0, p.total_harga - COALESCE(t.terbayar, 0))), 0) AS total_belum_dibayar
          FROM pesanan p
          LEFT JOIN (
              SELECT id_pesanan, SUM(jumlah_bayar) AS terbayar
                FROM riwayat_transaksi
               WHERE status_transaksi = 'lunas'
               GROUP BY id_pesanan
          ) t ON t.id_pesanan = p.id_pesanan
         WHERE p.status_bayar IN ('belum_lunas', 'sebagian')
    ");
    $totalBelumDibayar = (float) ($stmtTunggakan->fetchColumn() ?: 0);

    return [
        'diterima_hari_ini'  => (float) $harian['total_pendapatan'],
        'transaksi_hari_ini' => (int) $harian['jumlah_transaksi'],
        'belum_dibayar'      => $totalBelumDibayar,
    ];
}

/**
 * Mengambil daftar pesanan yang belum lunas (status_bayar 'belum_lunas' atau 'sebagian').
 *
 * @param PDO $pdo
 * @return array
 */
function pembayaran_ambil_tagihan_belum_lunas(PDO $pdo): array
{
    $sql = "
        SELECT p.id_pesanan,
               p.kode_pesanan,
               pl.nama AS nama_pelanggan,
               pl.no_telepon,
               p.tanggal_pesan,
               p.total_harga,
               p.status AS status_cucian,
               p.status_bayar,
               COALESCE(t.terbayar, 0) AS terbayar,
               GREATEST(0, p.total_harga - COALESCE(t.terbayar, 0)) AS sisa_tagihan
          FROM pesanan p
          JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
          LEFT JOIN (
              SELECT id_pesanan, SUM(jumlah_bayar) AS terbayar
                FROM riwayat_transaksi
               WHERE status_transaksi = 'lunas'
               GROUP BY id_pesanan
          ) t ON t.id_pesanan = p.id_pesanan
         WHERE p.status_bayar IN ('belum_lunas', 'sebagian')
         ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC
    ";

    return $pdo->query($sql)->fetchAll();
}

/**
 * Menyusun klausa WHERE dan parameter untuk filter riwayat transaksi.
 *
 * @param array $filter
 * @return array{0: string, 1: array}
 */
function _pembayaran_build_filter_sql(array $filter): array
{
    $clauses = [];
    $params  = [];

    if (!empty($filter['q'])) {
        $clauses[] = "(p.kode_pesanan ILIKE :q OR pl.nama ILIKE :q)";
        $params['q'] = '%' . trim($filter['q']) . '%';
    }

    if (!empty($filter['metode']) && in_array($filter['metode'], ['tunai', 'qris', 'transfer'], true)) {
        $clauses[] = "rt.jenis_pembayaran = :metode";
        $params['metode'] = $filter['metode'];
    }

    if (!empty($filter['status']) && in_array($filter['status'], ['lunas', 'belum_lunas'], true)) {
        $clauses[] = "rt.status_transaksi = :status";
        $params['status'] = $filter['status'];
    }

    if (!empty($filter['dari']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['dari'])) {
        $clauses[] = "rt.tanggal_bayar::DATE >= :dari";
        $params['dari'] = $filter['dari'];
    }

    if (!empty($filter['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['sampai'])) {
        $clauses[] = "rt.tanggal_bayar::DATE <= :sampai";
        $params['sampai'] = $filter['sampai'];
    }

    $whereSql = $clauses ? ('WHERE ' . implode(' AND ', $clauses)) : '';
    return [$whereSql, $params];
}

/**
 * Menghitung total data riwayat transaksi untuk kalkulasi paginasi server-side.
 *
 * @param PDO $pdo
 * @param array $filter
 * @return int
 */
function pembayaran_hitung_total_riwayat(PDO $pdo, array $filter): int
{
    [$whereSql, $params] = _pembayaran_build_filter_sql($filter);

    $sql = "
        SELECT COUNT(*)
          FROM riwayat_transaksi rt
          JOIN pesanan p ON p.id_pesanan = rt.id_pesanan
          JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
          LEFT JOIN pengguna u ON u.id_pengguna = rt.id_pengguna
        {$whereSql}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Mengambil data riwayat transaksi terfilter dan terpaginasi.
 *
 * @param PDO $pdo
 * @param array $filter
 * @param int $limit
 * @param int $offset
 * @return array
 */
function pembayaran_ambil_riwayat(PDO $pdo, array $filter, int $limit = 10, int $offset = 0): array
{
    [$whereSql, $params] = _pembayaran_build_filter_sql($filter);

    $sql = "
        SELECT rt.id_transaksi,
               rt.id_pesanan,
               rt.tanggal_bayar,
               rt.jumlah_bayar,
               rt.jenis_pembayaran,
               rt.status_transaksi,
               p.kode_pesanan,
               p.total_harga,
               p.status_bayar,
               pl.nama AS nama_pelanggan,
               u.nama AS nama_kasir
          FROM riwayat_transaksi rt
          JOIN pesanan p ON p.id_pesanan = rt.id_pesanan
          JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
          LEFT JOIN pengguna u ON u.id_pengguna = rt.id_pengguna
        {$whereSql}
         ORDER BY rt.tanggal_bayar DESC, rt.id_transaksi DESC
         LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue(':' . $k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Mencatat transaksi pembayaran baru ke dalam riwayat_transaksi (append-only).
 * Trigger database trg_transaksi_sinkron_bayar otomatis menyinkronkan status_bayar pesanan.
 *
 * @param PDO $pdo
 * @param int $idPesanan
 * @param float $jumlahBayar
 * @param string $jenisPembayaran
 * @param int|null $idKaryawan
 * @param int $idPengguna
 * @return array{id_transaksi: int, kode_pesanan: string}
 * @throws InvalidArgumentException|RuntimeException
 */
function pembayaran_catat_transaksi(
    PDO $pdo,
    int $idPesanan,
    float $jumlahBayar,
    string $jenisPembayaran,
    ?int $idKaryawan,
    int $idPengguna
): array {
    if ($jumlahBayar <= 0) {
        throw new InvalidArgumentException('Nominal pembayaran harus lebih besar dari Rp 0.');
    }

    if (!in_array($jenisPembayaran, ['tunai', 'qris', 'transfer'], true)) {
        throw new InvalidArgumentException('Metode pembayaran tidak valid.');
    }

    $pdo->beginTransaction();

    try {
        // Kunci baris pesanan agar aman dari race condition pembayaran ganda
        $stmtPesanan = $pdo->prepare("
            SELECT p.id_pesanan, p.kode_pesanan, p.total_harga, p.status_bayar,
                   COALESCE(t.terbayar, 0) AS terbayar
              FROM pesanan p
              LEFT JOIN (
                  SELECT id_pesanan, SUM(jumlah_bayar) AS terbayar
                    FROM riwayat_transaksi
                   WHERE status_transaksi = 'lunas'
                   GROUP BY id_pesanan
              ) t ON t.id_pesanan = p.id_pesanan
             WHERE p.id_pesanan = :id
             FOR UPDATE OF p
        ");
        $stmtPesanan->execute([':id' => $idPesanan]);
        $pesanan = $stmtPesanan->fetch();

        if (!$pesanan) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $sisaTagihan = (float) $pesanan['total_harga'] - (float) $pesanan['terbayar'];
        if ($sisaTagihan <= 0 || $pesanan['status_bayar'] === 'lunas') {
            throw new RuntimeException("Pesanan {$pesanan['kode_pesanan']} sudah berstatus Lunas.");
        }

        if ($jumlahBayar > ($sisaTagihan + 0.01)) {
            throw new InvalidArgumentException(
                'Nominal pembayaran (Rp ' . number_format($jumlahBayar, 0, ',', '.') .
                ') melebihi sisa tagihan (Rp ' . number_format($sisaTagihan, 0, ',', '.') . ').'
            );
        }

        // Insert append-only ke riwayat_transaksi
        $idPetugas = $idPengguna > 0 ? $idPengguna : $idKaryawan;
        $stmtInsert = $pdo->prepare("
            INSERT INTO riwayat_transaksi (
                id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi
            ) VALUES (
                :id_pengguna, :id_pesanan, NOW(), :jumlah_bayar, :jenis_pembayaran, 'lunas'
            ) RETURNING id_transaksi
        ");
        $stmtInsert->execute([
            ':id_pengguna'      => $idPetugas,
            ':id_pesanan'       => $idPesanan,
            ':jumlah_bayar'     => $jumlahBayar,
            ':jenis_pembayaran' => $jenisPembayaran,
        ]);
        $idTransaksi = (int) $stmtInsert->fetchColumn();

        // Catat jejak audit ke log_aktifitas
        catat_log_aktifitas(
            $pdo,
            'Transaksi',
            'catat_pembayaran',
            "Mencatat pembayaran pesanan {$pesanan['kode_pesanan']} sebesar Rp " .
            number_format($jumlahBayar, 0, ',', '.') . " (" . strtoupper($jenisPembayaran) . ")"
        );

        $pdo->commit();

        return [
            'id_transaksi' => $idTransaksi,
            'kode_pesanan' => $pesanan['kode_pesanan'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Membatalkan transaksi pembayaran yang salah dengan status 'void' (khusus pemilik).
 * Trigger database trg_transaksi_sinkron_bayar otomatis menghitung ulang status_bayar pesanan.
 *
 * @param PDO $pdo
 * @param int $idTransaksi
 * @param string $alasan
 * @param int $idPengguna
 * @return bool
 * @throws InvalidArgumentException|RuntimeException
 */
function pembayaran_void_transaksi(PDO $pdo, int $idTransaksi, string $alasan, int $idPengguna): bool
{
    $alasan = trim($alasan);
    if ($alasan === '') {
        throw new InvalidArgumentException('Alasan pembatalan (void) wajib diisi.');
    }

    $pdo->beginTransaction();

    try {
        $stmtCek = $pdo->prepare("
            SELECT rt.id_transaksi, rt.id_pesanan, rt.jumlah_bayar, rt.status_transaksi,
                   p.kode_pesanan
              FROM riwayat_transaksi rt
              JOIN pesanan p ON p.id_pesanan = rt.id_pesanan
             WHERE rt.id_transaksi = :id
             FOR UPDATE OF rt
        ");
        $stmtCek->execute([':id' => $idTransaksi]);
        $trx = $stmtCek->fetch();

        if (!$trx) {
            throw new RuntimeException('Data transaksi tidak ditemukan.');
        }

        if ($trx['status_transaksi'] === 'belum_lunas') {
            throw new RuntimeException('Transaksi ini sudah berstatus belum lunas sebelumnya.');
        }

        // Update HANYA status_transaksi (sesuai trigger trg_transaksi_jaga)
        $stmtVoid = $pdo->prepare("
            UPDATE riwayat_transaksi
               SET status_transaksi = 'belum_lunas'
             WHERE id_transaksi = :id AND status_transaksi = 'lunas'
        ");
        $stmtVoid->execute([':id' => $idTransaksi]);

        // Catat jejak audit pembatalan ke log_aktifitas
        catat_log_aktifitas(
            $pdo,
            'Transaksi',
            'void_pembayaran',
            "Membatalkan (void) transaksi #{$idTransaksi} pesanan {$trx['kode_pesanan']} sebesar Rp " .
            number_format((float) $trx['jumlah_bayar'], 0, ',', '.') . ". Alasan: {$alasan}"
        );

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
