-- =====================================================================
-- FAST WASH MIGRATION: revisi_status_absensi
-- Dibuat pada: 2026-12-13 04:55:00
-- Deskripsi: Tahap 2 revisi skema - menyederhanakan status absensi
-- menjadi hadir, terlambat, dan tidak_hadir, serta mengizinkan
-- jam_masuk bernilai NULL untuk rekaman tidak_hadir.
-- =====================================================================

-- 1. Lepas constraint lama sebelum migrasi data
ALTER TABLE absensi DROP CONSTRAINT IF EXISTS chk_absensi_status;
ALTER TABLE absensi DROP CONSTRAINT IF EXISTS chk_absensi_jam;

-- 2. Konversi data status lama (izin/sakit/alpha) ke tidak_hadir
UPDATE absensi
   SET status = 'tidak_hadir'
 WHERE LOWER(status) IN ('izin', 'sakit', 'alpha');

-- 3. Izinkan jam_masuk bernilai NULL (untuk baris berstatus tidak_hadir)
ALTER TABLE absensi ALTER COLUMN jam_masuk DROP NOT NULL;

-- 4. Pasang constraint baru
ALTER TABLE absensi
    ADD CONSTRAINT chk_absensi_status
        CHECK (status IN ('hadir', 'terlambat', 'tidak_hadir'));

ALTER TABLE absensi
    ADD CONSTRAINT chk_absensi_jam
        CHECK (jam_pulang IS NULL OR (jam_masuk IS NOT NULL AND jam_pulang >= jam_masuk));
