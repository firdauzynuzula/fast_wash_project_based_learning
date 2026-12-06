-- =====================================================================
-- FAST WASH MIGRATION: tambah_deskripsi_dan_soft_delete_layanan
-- Dibuat pada: 2026-12-04 01:40:01
-- Deskripsi: Menambahkan kolom deskripsi & delete_at pada tabel layanan,
-- melakukan backfill deskripsi data awal, dan mengganti constraint
-- unik penuh menjadi partial unique index untuk baris yang belum dihapus.
-- =====================================================================

ALTER TABLE layanan ADD COLUMN IF NOT EXISTS deskripsi VARCHAR(255);
ALTER TABLE layanan ADD COLUMN IF NOT EXISTS delete_at TIMESTAMP DEFAULT NULL;

COMMENT ON COLUMN layanan.deskripsi IS 'Deskripsi singkat layanan laundry pada katalog pengaturan';
COMMENT ON COLUMN layanan.delete_at IS 'Waktu penghapusan lunak (soft delete); NULL berarti aktif di katalog';

UPDATE layanan
   SET deskripsi = 'Pakaian dicuci dan disetrika rapi'
 WHERE LOWER(TRIM(nama_layanan)) = 'cuci + setrika'
   AND deskripsi IS NULL;

UPDATE layanan
   SET deskripsi = 'Pakaian dicuci dan dikeringkan'
 WHERE LOWER(TRIM(nama_layanan)) = 'cuci kering'
   AND deskripsi IS NULL;

UPDATE layanan
   SET deskripsi = 'Pakaian disetrika hingga rapi'
 WHERE LOWER(TRIM(nama_layanan)) = 'setrika'
   AND deskripsi IS NULL;

ALTER TABLE layanan DROP CONSTRAINT IF EXISTS uq_layanan_nama_layanan;
ALTER TABLE layanan DROP CONSTRAINT IF EXISTS layanan_nama_layanan_key;

DROP INDEX IF EXISTS uq_layanan_nama_layanan_aktif;
CREATE UNIQUE INDEX uq_layanan_nama_layanan_aktif
    ON layanan (LOWER(TRIM(nama_layanan)))
    WHERE delete_at IS NULL;
