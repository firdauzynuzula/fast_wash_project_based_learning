-- =====================================================================
-- FAST WASH MIGRATION: hapus_kolom_alamat_dan_waktu_setuju_ketentuan
-- Dibuat pada: 2026-12-13 04:51:00
-- Deskripsi: Tahap 1 revisi skema - menghapus kolom tidak terpakai
-- alamat pada tabel pelanggan dan waktu_setuju_ketentuan pada pengguna.
-- =====================================================================

ALTER TABLE pelanggan
    DROP COLUMN IF EXISTS alamat;

ALTER TABLE pengguna
    DROP COLUMN IF EXISTS waktu_setuju_ketentuan;
