<?php
/**
 * Fast Wash - Model Modul Pengaturan
 * Mengelola seluruh operasi query PostgreSQL pada tabel layanan menggunakan PDO prepared statement.
 */

/**
 * Mengambil seluruh data layanan yang belum dihapus lunak (delete_at IS NULL).
 * Menyertakan flag boolean dipakai_pesanan untuk informasi di antarmuka konfirmasi hapus.
 *
 * @param PDO $pdo
 * @return array
 */
function pengaturan_ambil_semua_layanan(PDO $pdo): array
{
    $sql = "
        SELECT l.id_layanan,
               l.nama_layanan,
               l.deskripsi,
               l.harga,
               l.satuan,
               l.durasi_jam,
               l.is_active,
               EXISTS (
                   SELECT 1
                     FROM detail_pesanan dp
                    WHERE dp.id_layanan = l.id_layanan
               ) AS dipakai_pesanan
          FROM layanan l
         WHERE l.delete_at IS NULL
         ORDER BY l.id_layanan ASC
    ";

    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll() : [];
}

/**
 * Mengambil satu data layanan berdasarkan ID selama belum di-soft-delete.
 *
 * @param PDO $pdo
 * @param int $idLayanan
 * @return array|null
 */
function pengaturan_ambil_layanan_by_id(PDO $pdo, int $idLayanan): ?array
{
    $stmt = $pdo->prepare("
        SELECT id_layanan,
               nama_layanan,
               deskripsi,
               harga,
               satuan,
               durasi_jam,
               is_active
          FROM layanan
         WHERE id_layanan = :id
           AND delete_at IS NULL
         LIMIT 1
    ");
    $stmt->bindValue(':id', $idLayanan, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch();

    return $row !== false ? $row : null;
}

/**
 * Memeriksa apakah nama layanan sudah digunakan oleh baris aktif lain (delete_at IS NULL)
 * secara case-insensitive dan mengabaikan spasi tepi.
 *
 * @param PDO $pdo
 * @param string $namaLayanan
 * @param int|null $kecualiId
 * @return bool
 */
function pengaturan_cek_nama_duplikat(PDO $pdo, string $namaLayanan, ?int $kecualiId = null): bool
{
    $sql = "
        SELECT 1
          FROM layanan
         WHERE delete_at IS NULL
           AND LOWER(TRIM(nama_layanan)) = LOWER(TRIM(:nama))
    ";

    if ($kecualiId !== null) {
        $sql .= " AND id_layanan <> :id";
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':nama', $namaLayanan, PDO::PARAM_STR);
    if ($kecualiId !== null) {
        $stmt->bindValue(':id', $kecualiId, PDO::PARAM_INT);
    }
    $stmt->execute();

    return (bool) $stmt->fetchColumn();
}

/**
 * Mengikat parameter umum form layanan ke statement PDO dengan tipe eksplisit
 * untuk menghindari konversi boolean/null yang tidak valid pada emulated prepares.
 *
 * @param PDOStatement $stmt
 * @param array $data
 * @return void
 */
function pengaturan_bind_data_layanan(PDOStatement $stmt, array $data): void
{
    $deskripsi = isset($data['deskripsi']) ? trim((string) $data['deskripsi']) : '';

    $stmt->bindValue(':nama', (string) $data['nama_layanan'], PDO::PARAM_STR);
    if ($deskripsi === '') {
        $stmt->bindValue(':deskripsi', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':deskripsi', $deskripsi, PDO::PARAM_STR);
    }
    $stmt->bindValue(':harga', number_format((float) $data['harga'], 2, '.', ''), PDO::PARAM_STR);
    $stmt->bindValue(':satuan', (string) $data['satuan'], PDO::PARAM_STR);
    $stmt->bindValue(':durasi_jam', (int) $data['durasi_jam'], PDO::PARAM_INT);
    $stmt->bindValue(':is_active', (bool) $data['is_active'], PDO::PARAM_BOOL);
}

/**
 * Menambahkan layanan baru ke tabel layanan dan mengembalikan id_layanan yang dibuat.
 *
 * @param PDO $pdo
 * @param array $data
 * @return int
 */
function pengaturan_tambah_layanan(PDO $pdo, array $data): int
{
    $stmt = $pdo->prepare("
        INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
        VALUES (:nama, :deskripsi, :harga, :satuan, :durasi_jam, :is_active)
        RETURNING id_layanan
    ");
    pengaturan_bind_data_layanan($stmt, $data);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

/**
 * Memperbarui data layanan yang belum dihapus lunak berdasarkan id_layanan.
 *
 * @param PDO $pdo
 * @param int $idLayanan
 * @param array $data
 * @return bool
 */
function pengaturan_ubah_layanan(PDO $pdo, int $idLayanan, array $data): bool
{
    $stmt = $pdo->prepare("
        UPDATE layanan
           SET nama_layanan = :nama,
               deskripsi    = :deskripsi,
               harga        = :harga,
               satuan       = :satuan,
               durasi_jam   = :durasi_jam,
               is_active    = :is_active
         WHERE id_layanan = :id
           AND delete_at IS NULL
    ");
    pengaturan_bind_data_layanan($stmt, $data);
    $stmt->bindValue(':id', $idLayanan, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}

/**
 * Memeriksa apakah layanan sudah pernah direferensikan pada tabel detail_pesanan.
 *
 * @param PDO $pdo
 * @param int $idLayanan
 * @return bool
 */
function pengaturan_layanan_dipakai_pesanan(PDO $pdo, int $idLayanan): bool
{
    $stmt = $pdo->prepare("
        SELECT EXISTS (
            SELECT 1
              FROM detail_pesanan
             WHERE id_layanan = :id
        )
    ");
    $stmt->bindValue(':id', $idLayanan, PDO::PARAM_INT);
    $stmt->execute();

    return (bool) $stmt->fetchColumn();
}

/**
 * Melakukan soft delete pada baris layanan (mengisi delete_at = NOW() dan menonaktifkan status).
 *
 * @param PDO $pdo
 * @param int $idLayanan
 * @return void
 */
function pengaturan_soft_delete_layanan(PDO $pdo, int $idLayanan): void
{
    $stmt = $pdo->prepare("
        UPDATE layanan
           SET delete_at = NOW(),
               is_active = FALSE
         WHERE id_layanan = :id
           AND delete_at IS NULL
    ");
    $stmt->bindValue(':id', $idLayanan, PDO::PARAM_INT);
    $stmt->execute();
}

/**
 * Menghapus layanan secara hibrida:
 * - Hard delete jika belum pernah dipakai pada detail_pesanan.
 * - Soft delete (delete_at = NOW(), is_active = FALSE) jika sudah dipakai
 *   atau terjadi pelanggaran FK SQLSTATE 23503 akibat race condition.
 *
 * @param PDO $pdo
 * @param int $idLayanan
 * @return array{status: string, layanan: array|null}
 */
function pengaturan_hapus_layanan(PDO $pdo, int $idLayanan): array
{
    $layanan = pengaturan_ambil_layanan_by_id($pdo, $idLayanan);
    if ($layanan === null) {
        return ['status' => 'not_found', 'layanan' => null];
    }

    if (pengaturan_layanan_dipakai_pesanan($pdo, $idLayanan)) {
        pengaturan_soft_delete_layanan($pdo, $idLayanan);
        return ['status' => 'soft_deleted', 'layanan' => $layanan];
    }

    try {
        $stmt = $pdo->prepare("
            DELETE FROM layanan
             WHERE id_layanan = :id
               AND delete_at IS NULL
        ");
        $stmt->bindValue(':id', $idLayanan, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return ['status' => 'hard_deleted', 'layanan' => $layanan];
        }

        return ['status' => 'not_found', 'layanan' => null];
    } catch (PDOException $e) {
        // Fallback jika pesanan baru saja dibuat tepat di antara pengecekan dan DELETE
        if ((string) $e->getCode() === '23503') {
            pengaturan_soft_delete_layanan($pdo, $idLayanan);
            return ['status' => 'soft_deleted', 'layanan' => $layanan];
        }
        throw $e;
    }
}
