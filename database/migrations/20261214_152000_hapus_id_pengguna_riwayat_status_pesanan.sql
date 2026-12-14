-- =====================================================================
-- FAST WASH MIGRATION: hapus_id_pengguna_riwayat_status_pesanan
-- Dibuat pada: 2026-12-14 15:20:00
-- Deskripsi: Menghapus kolom & relasi FK id_pengguna dari tabel
-- riwayat_status_pesanan agar tabel fokus mencatat timeline status
-- per pesanan saja (audit pelaku sudah tercatat di log_aktifitas).
-- =====================================================================

ALTER TABLE riwayat_status_pesanan
    DROP CONSTRAINT IF EXISTS fk_riwayat_status_pengguna;

ALTER TABLE riwayat_status_pesanan
    DROP COLUMN IF EXISTS id_pengguna;
