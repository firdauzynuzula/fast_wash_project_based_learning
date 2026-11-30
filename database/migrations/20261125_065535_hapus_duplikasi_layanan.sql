-- =====================================================================
-- FAST WASH MIGRATION: hapus_duplikasi_layanan
-- Dibuat pada: 2026-11-25 06:55:35
-- Deskripsi: Menghapus redundansi data pada tabel layanan, memetakan
-- referensi id_layanan di detail_pesanan ke id kanonikal, dan menambahkan
-- constraint UNIQUE pada nama_layanan agar tidak terduplikasi lagi.
-- =====================================================================

-- 1. Perbarui referensi di detail_pesanan agar menunjuk ke id_layanan kanonikal (id terkecil untuk nama yang sama)
UPDATE detail_pesanan dp
SET id_layanan = canonical.min_id
FROM (
    SELECT id_layanan,
           FIRST_VALUE(id_layanan) OVER (PARTITION BY TRIM(nama_layanan) ORDER BY id_layanan ASC) AS min_id
    FROM layanan
) canonical
WHERE dp.id_layanan = canonical.id_layanan
  AND dp.id_layanan <> canonical.min_id;

-- 2. Hapus baris duplikat dari tabel layanan (menyisakan 1 baris per nama layanan)
DELETE FROM layanan
WHERE id_layanan NOT IN (
    SELECT MIN(id_layanan)
    FROM layanan
    GROUP BY TRIM(nama_layanan)
);

-- 3. Tambahkan constraint UNIQUE pada nama_layanan
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'uq_layanan_nama_layanan'
    ) THEN
        ALTER TABLE layanan ADD CONSTRAINT uq_layanan_nama_layanan UNIQUE (nama_layanan);
    END IF;
END $$;

-- 4. Reset sequence auto increment untuk layanan
SELECT setval(pg_get_serial_sequence('layanan', 'id_layanan'), COALESCE((SELECT MAX(id_layanan) FROM layanan), 1));
