-- =====================================================================
-- FAST WASH MIGRATION: hapus_kolom_catatan_detail_pesanan
-- Dibuat pada: 2026-12-13 19:25:00
-- Deskripsi: Menghapus duplikasi kolom catatan pada tabel detail_pesanan
-- (catatan cukup disimpan di pesanan.catatan) dan memperbarui view v_nota_item.
-- =====================================================================

-- 1. Pengaman: salin catatan dari detail_pesanan ke pesanan jika pesanan.catatan kosong
UPDATE pesanan p
   SET catatan = LEFT(d.gabungan_catatan, 255)
  FROM (
        SELECT id_pesanan,
               STRING_AGG(DISTINCT TRIM(catatan), ' | ') AS gabungan_catatan
          FROM detail_pesanan
         WHERE NULLIF(TRIM(catatan), '') IS NOT NULL
         GROUP BY id_pesanan
       ) d
 WHERE p.id_pesanan = d.id_pesanan
   AND NULLIF(TRIM(p.catatan), '') IS NULL;

-- 2. Hapus view yang bergantung pada detail_pesanan.catatan
DROP VIEW IF EXISTS v_nota_item;

-- 3. Hapus kolom catatan dari detail_pesanan
ALTER TABLE detail_pesanan
    DROP COLUMN IF EXISTS catatan;

-- 4. Buat ulang view v_nota_item tanpa kolom catatan
CREATE OR REPLACE VIEW v_nota_item AS
SELECT d.id_detail_pesanan,
       d.id_pesanan,
       l.nama_layanan,
       d.qty,
       l.satuan,
       d.harga_satuan,
       d.subtotal
  FROM detail_pesanan d
  JOIN layanan l ON l.id_layanan = d.id_layanan
 ORDER BY d.id_detail_pesanan;
