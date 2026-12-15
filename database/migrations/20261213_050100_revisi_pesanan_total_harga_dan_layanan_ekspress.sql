-- =====================================================================
-- FAST WASH MIGRATION: revisi_pesanan_total_harga_dan_layanan_ekspress
-- Dibuat pada: 2026-12-13 05:01:00
-- Deskripsi: Tahap 3 revisi skema - menghapus kolom subtotal_layanan
-- dan biaya_tambahan pada tabel pesanan (menggunakan total_harga saja),
-- menambahkan Layanan Ekspress ke katalog layanan, serta menyinkronkan
-- trigger hitung total dan view v_nota_header.
-- =====================================================================

-- 1. Tambahkan Layanan Ekspress ke katalog layanan jika belum ada
INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
SELECT 'Layanan Ekspress', 'Cuci + Setrika selesai cepat dalam 6 jam', 25000.00, 'kg', 6, true
 WHERE NOT EXISTS (
     SELECT 1
       FROM layanan
      WHERE LOWER(TRIM(nama_layanan)) = 'layanan ekspress'
        AND delete_at IS NULL
 );

-- 2. Hapus view yang bergantung pada subtotal_layanan & biaya_tambahan
DROP VIEW IF EXISTS v_nota_header;

-- 3. Perbarui fungsi trigger agar langsung memperbarui pesanan.total_harga
CREATE OR REPLACE FUNCTION fn_hitung_total_pesanan() RETURNS TRIGGER AS $$
DECLARE
    v_id INTEGER;
BEGIN
    v_id := COALESCE(NEW.id_pesanan, OLD.id_pesanan);
    UPDATE pesanan p
       SET total_harga = COALESCE((SELECT SUM(d.subtotal)
                                     FROM detail_pesanan d
                                    WHERE d.id_pesanan = v_id), 0),
           estimasi_selesai = COALESCE(p.estimasi_selesai,
                (SELECT p.tanggal_pesan + MAKE_INTERVAL(hours => MAX(l.durasi_jam))
                   FROM detail_pesanan d
                   JOIN layanan l ON l.id_layanan = d.id_layanan
                  WHERE d.id_pesanan = v_id))
     WHERE p.id_pesanan = v_id;
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION fn_pesanan_hitung() RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        NEW.status_bayar := fn_status_bayar(NEW.id_pesanan, NEW.total_harga);
        IF NEW.status = 'selesai' AND OLD.status <> 'selesai' AND NEW.waktu_selesai IS NULL THEN
            NEW.waktu_selesai := NOW();
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 4. Hapus kolom subtotal_layanan dan biaya_tambahan dari tabel pesanan
ALTER TABLE pesanan DROP COLUMN IF EXISTS subtotal_layanan;
ALTER TABLE pesanan DROP COLUMN IF EXISTS biaya_tambahan;

-- 5. Buat ulang view v_nota_header tanpa subtotal_layanan & biaya_tambahan
CREATE OR REPLACE VIEW v_nota_header AS
SELECT p.id_pesanan,
       p.kode_pesanan,
       p.tanggal_pesan   AS tanggal_masuk,
       p.estimasi_selesai,
       p.waktu_selesai,
       pl.nama           AS nama_pelanggan,
       pl.no_telepon     AS no_whatsapp_pelanggan,
       k.nama            AS kasir,
       p.total_harga,
       p.status          AS status_cucian,
       p.status_bayar,
       p.catatan,
       t.jenis_pembayaran AS metode_pembayaran,
       t.tanggal_bayar,
       p.token_nota
  FROM pesanan p
  JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
  JOIN karyawan k   ON k.id_karyawan   = p.id_karyawan
  LEFT JOIN LATERAL (
        SELECT jenis_pembayaran, tanggal_bayar
          FROM riwayat_transaksi x
         WHERE x.id_pesanan = p.id_pesanan AND x.status_transaksi = 'lunas'
         ORDER BY x.tanggal_bayar DESC, x.id_transaksi DESC
         LIMIT 1) t ON TRUE;
