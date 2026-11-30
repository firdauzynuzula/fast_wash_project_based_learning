-- =====================================================================
-- FAST WASH MIGRATION: revisi_log_aktifitas
-- Dibuat pada: 2026-11-27
-- Deskripsi: Menghapus foreign key dan kolom id_pesanan dari log_aktifitas
-- agar penghapusan pesanan tidak terblokir trigger immutable, serta
-- menambahkan kolom kategori dan ip_address untuk audit trail lengkap.
-- =====================================================================

-- 1. Hapus view sementara karena bergantung pada kolom id_pesanan
DROP VIEW IF EXISTS v_log_aktifitas;

-- 2. Hapus indeks lama pada id_pesanan
DROP INDEX IF EXISTS idx_log_pesanan;

-- 3. Hapus kolom id_pesanan beserta foreign key-nya
ALTER TABLE log_aktifitas DROP COLUMN IF EXISTS id_pesanan;

-- 4. Tambahkan kolom kategori dan ip_address
ALTER TABLE log_aktifitas ADD COLUMN IF NOT EXISTS kategori VARCHAR(50) NOT NULL DEFAULT 'Operasional';
ALTER TABLE log_aktifitas ADD COLUMN IF NOT EXISTS ip_address VARCHAR(45) NOT NULL DEFAULT '127.0.0.1';

-- 5. Backfill kategori untuk rekaman log lama (nonaktifkan sementara trigger immutable)
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_log_blokir_ubah') THEN
        ALTER TABLE log_aktifitas DISABLE TRIGGER trg_log_blokir_ubah;

        UPDATE log_aktifitas
           SET kategori = 'Status Pesanan'
         WHERE aksi IN ('BUAT_PESANAN', 'UPDATE_STATUS', 'UNDO_STATUS', 'HAPUS_PESANAN');

        UPDATE log_aktifitas
           SET kategori = 'Transaksi'
         WHERE aksi IN ('PEMBAYARAN', 'catat_pembayaran', 'void_pembayaran');

        UPDATE log_aktifitas
           SET kategori = 'Operasional'
         WHERE aksi IN ('ABSENSI_MASUK', 'ABSENSI_PULANG');

        UPDATE log_aktifitas
           SET kategori = 'Keamanan'
         WHERE aksi IN ('LOGIN', 'LOGOUT', 'REGISTER', 'RESET_PASSWORD', 'AUTENTIKASI');

        ALTER TABLE log_aktifitas ENABLE TRIGGER trg_log_blokir_ubah;
    END IF;
END $$;

-- 6. Buat indeks baru untuk optimasi filter kategori dan aksi
CREATE INDEX IF NOT EXISTS idx_log_kategori ON log_aktifitas (kategori);
CREATE INDEX IF NOT EXISTS idx_log_aksi     ON log_aktifitas (aksi);

-- 7. Perbarui view v_log_aktifitas tanpa id_pesanan dan dengan kategori + ip_address
CREATE OR REPLACE VIEW v_log_aktifitas AS
SELECT l.id_log,
       l.waktu,
       COALESCE(pl.nama, k.nama, o.nama, 'Sistem') AS nama_pengguna,
       u.role,
       l.kategori,
       l.aksi,
       l.deskripsi,
       l.ip_address
  FROM log_aktifitas l
  JOIN pengguna u        ON u.id_pengguna  = l.id_pengguna
  LEFT JOIN pelanggan pl ON pl.id_pelanggan = u.id_pelanggan
  LEFT JOIN karyawan k   ON k.id_karyawan   = u.id_karyawan
  LEFT JOIN pemilik o    ON o.id_pemilik    = u.id_pemilik
 ORDER BY l.waktu DESC;
