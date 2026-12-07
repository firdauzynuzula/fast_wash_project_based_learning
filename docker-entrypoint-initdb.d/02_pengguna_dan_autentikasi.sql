-- FAST WASH - SESI LOGIN DAN RESET PASSWORD

CREATE TABLE IF NOT EXISTS sesi_login (
    id_sesion           SERIAL PRIMARY KEY,
    id_pengguna         INTEGER NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_login         TIMESTAMP NOT NULL DEFAULT NOW(),
    waktu_logout        TIMESTAMP,
    waktu_kadaluarsa    TIMESTAMP NOT NULL,
    ingat_saya          BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT chk_sesi_waktu CHECK (waktu_kadaluarsa > waktu_login)
);

COMMENT ON TABLE sesi_login IS 'Sesi login sekaligus sumber pencatatan kehadiran otomatis karyawan';

CREATE TABLE IF NOT EXISTS reset_password (
    id_reset_password   SERIAL PRIMARY KEY,
    id_pengguna         INTEGER NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_dibuat        TIMESTAMP NOT NULL DEFAULT NOW(),
    waktu_kadaluarsa    TIMESTAMP NOT NULL,
    waktu_dipakai       TIMESTAMP,
    CONSTRAINT chk_reset_waktu CHECK (waktu_kadaluarsa > waktu_dibuat)
);
