-- =====================================================================
-- FAST WASH MIGRATION: update_view_pendapatan_minggu_berjalan
-- Tanggal: 2026-12-07
-- Deskripsi: Memperbarui view v_pendapatan_7_hari agar menampilkan
-- pendapatan minggu berjalan (Senin s.d. Minggu pada minggu ini).
-- =====================================================================

CREATE OR REPLACE VIEW v_pendapatan_7_hari AS
SELECT d::DATE AS tanggal,
       COALESCE(SUM(t.jumlah_bayar), 0) AS pendapatan
  FROM GENERATE_SERIES(
           DATE_TRUNC('week', CURRENT_DATE)::DATE,
           (DATE_TRUNC('week', CURRENT_DATE)::DATE + INTERVAL '6 days')::DATE,
           INTERVAL '1 day'
       ) d
  LEFT JOIN riwayat_transaksi t
         ON t.status_transaksi = 'lunas' AND t.tanggal_bayar::DATE = d::DATE
 GROUP BY d
 ORDER BY d;
