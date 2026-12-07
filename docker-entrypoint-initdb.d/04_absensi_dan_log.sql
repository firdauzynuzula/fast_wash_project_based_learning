-- FAST WASH - AUDIT TRAIL
-- Kehadiran karyawan diturunkan dari sesi_login; tabel absensi terpisah tidak digunakan.

CREATE TABLE IF NOT EXISTS log_aktifitas (
    id_log          SERIAL PRIMARY KEY,
    id_pengguna     INTEGER NOT NULL REFERENCES pengguna (id_pengguna),
    id_pesanan      INTEGER REFERENCES pesanan (id_pesanan),
    waktu           TIMESTAMP NOT NULL DEFAULT NOW(),
    kategori        VARCHAR(50) NOT NULL DEFAULT 'Operasional',
    aksi            VARCHAR(50) NOT NULL,
    deskripsi       TEXT NOT NULL,
    ip_address      VARCHAR(45) NOT NULL DEFAULT '127.0.0.1'
);

COMMENT ON TABLE log_aktifitas IS 'Audit trail aktivitas pengguna aplikasi';
