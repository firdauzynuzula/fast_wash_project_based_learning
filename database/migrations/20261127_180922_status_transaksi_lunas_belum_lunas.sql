-- =====================================================================
-- FAST WASH MIGRATION: status_transaksi_lunas_belum_lunas
-- Tanggal: 2026-11-27
-- Deskripsi: Mengubah status_transaksi riwayat_transaksi menjadi
-- 'lunas' dan 'belum_lunas' (menggantikan 'valid' dan 'void'), serta
-- memperbarui trigger dan view database terkait.
-- =====================================================================

-- 1. Drop view yang bergantung pada kolom status_transaksi
DROP VIEW IF EXISTS v_dasbor_hari_ini CASCADE;
DROP VIEW IF EXISTS v_pendapatan_7_hari CASCADE;
DROP VIEW IF EXISTS v_rekap_pelanggan CASCADE;
DROP VIEW IF EXISTS v_nota_header CASCADE;
DROP VIEW IF EXISTS v_laporan_pendapatan_harian CASCADE;

-- 2. Lepas constraint lama pada riwayat_transaksi
ALTER TABLE riwayat_transaksi DROP CONSTRAINT IF EXISTS chk_transaksi_status;

-- 3. Perbarui tipe data dan nilai default kolom status_transaksi
ALTER TABLE riwayat_transaksi ALTER COLUMN status_transaksi TYPE VARCHAR(20);
ALTER TABLE riwayat_transaksi ALTER COLUMN status_transaksi SET DEFAULT 'lunas';

-- 4. Migrasi data eksisting di riwayat_transaksi
UPDATE riwayat_transaksi SET status_transaksi = 'lunas' WHERE status_transaksi = 'valid';
UPDATE riwayat_transaksi SET status_transaksi = 'belum_lunas' WHERE status_transaksi = 'void';

-- 5. Tambah constraint baru: hanya 'lunas' dan 'belum_lunas'
ALTER TABLE riwayat_transaksi ADD CONSTRAINT chk_transaksi_status
    CHECK (status_transaksi IN ('lunas', 'belum_lunas'));

-- 6. Sinkronkan fungsi trigger fn_status_bayar
CREATE OR REPLACE FUNCTION fn_status_bayar(p_id_pesanan INTEGER, p_total NUMERIC)
RETURNS VARCHAR AS $$
    SELECT CASE
             WHEN s.bayar <= 0 THEN 'belum_lunas'
             WHEN p_total > 0 AND s.bayar >= p_total THEN 'lunas'
             ELSE 'sebagian'
           END
      FROM (SELECT COALESCE(SUM(jumlah_bayar), 0) AS bayar
              FROM riwayat_transaksi
             WHERE id_pesanan = p_id_pesanan AND status_transaksi = 'lunas') s;
$$ LANGUAGE sql STABLE;

-- 7. Sinkronkan fungsi trigger fn_jaga_transaksi
CREATE OR REPLACE FUNCTION fn_jaga_transaksi() RETURNS TRIGGER AS $$
BEGIN
    IF (NEW.id_pesanan, NEW.id_karyawan, NEW.tanggal_bayar, NEW.jumlah_bayar, NEW.jenis_pembayaran)
       IS DISTINCT FROM
       (OLD.id_pesanan, OLD.id_karyawan, OLD.tanggal_bayar, OLD.jumlah_bayar, OLD.jenis_pembayaran) THEN
        RAISE EXCEPTION 'Data transaksi pembayaran tidak boleh diubah langsung demi integritas pembukuan kas.';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 8. Buat kembali view-view yang diperbarui
CREATE OR REPLACE VIEW v_laporan_pendapatan_harian AS
SELECT tanggal_bayar::DATE  AS tanggal,
       COUNT(*)             AS jumlah_transaksi,
       SUM(jumlah_bayar)    AS total_pendapatan
  FROM riwayat_transaksi
 WHERE status_transaksi = 'lunas'
 GROUP BY tanggal_bayar::DATE
 ORDER BY tanggal DESC;

CREATE OR REPLACE VIEW v_dasbor_hari_ini AS
SELECT
    (SELECT COUNT(*) FROM pesanan WHERE tanggal_pesan::DATE = CURRENT_DATE)        AS total_pesanan_hari_ini,
    (SELECT COUNT(*) FROM pesanan WHERE tanggal_pesan::DATE = CURRENT_DATE - 1)    AS total_pesanan_kemarin,
    (SELECT COALESCE(SUM(jumlah_bayar), 0) FROM riwayat_transaksi
      WHERE status_transaksi = 'lunas' AND tanggal_bayar::DATE = CURRENT_DATE)     AS pendapatan_hari_ini,
    (SELECT COALESCE(SUM(jumlah_bayar), 0) FROM riwayat_transaksi
      WHERE status_transaksi = 'lunas' AND tanggal_bayar::DATE = CURRENT_DATE - 1) AS pendapatan_kemarin,
    (SELECT COUNT(DISTINCT id_pelanggan) FROM pesanan
      WHERE tanggal_pesan >= NOW() - INTERVAL '30 days')                           AS pelanggan_aktif,
    (SELECT COUNT(*) FROM pelanggan
      WHERE tanggal_daftar >= DATE_TRUNC('week', NOW()))                           AS pelanggan_baru_minggu_ini,
    (SELECT COUNT(*) FROM pesanan WHERE status = 'selesai')                        AS siap_diambil;

CREATE OR REPLACE VIEW v_pendapatan_7_hari AS
SELECT d::DATE AS tanggal,
       COALESCE(SUM(t.jumlah_bayar), 0) AS pendapatan
  FROM GENERATE_SERIES(CURRENT_DATE - 6, CURRENT_DATE, INTERVAL '1 day') d
  LEFT JOIN riwayat_transaksi t
         ON t.status_transaksi = 'lunas' AND t.tanggal_bayar::DATE = d::DATE
 GROUP BY d
 ORDER BY d;

CREATE OR REPLACE VIEW v_nota_header AS
SELECT p.id_pesanan,
       p.kode_pesanan,
       p.tanggal_pesan   AS tanggal_masuk,
       p.estimasi_selesai,
       p.waktu_selesai,
       pl.nama           AS nama_pelanggan,
       pl.no_telepon     AS no_whatsapp_pelanggan,
       k.nama            AS kasir,
       p.subtotal_layanan,
       p.biaya_tambahan,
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

CREATE OR REPLACE VIEW v_rekap_pelanggan AS
SELECT pl.id_pelanggan,
       pl.nama           AS nama_pelanggan,
       pl.no_telepon,
       pl.tanggal_daftar,
       (SELECT COUNT(*) FROM pesanan p
         WHERE p.id_pelanggan = pl.id_pelanggan) AS total_pesanan,
       (SELECT COALESCE(SUM(t.jumlah_bayar), 0)
          FROM riwayat_transaksi t
          JOIN pesanan p ON p.id_pesanan = t.id_pesanan
         WHERE p.id_pelanggan = pl.id_pelanggan
           AND t.status_transaksi = 'lunas')      AS total_pengeluaran
  FROM pelanggan pl;
