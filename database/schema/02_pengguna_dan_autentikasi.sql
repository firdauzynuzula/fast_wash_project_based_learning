-- =====================================================================
-- FAST WASH - 02_PENGGUNA_DAN_AUTENTIKASI.SQL
-- Entitas Akun: Pengguna (Pemilik & Karyawan), Sesi Login, Reset Password
-- =====================================================================

-- 1. TABEL PENGGUNA
-- Menyimpan akun kredensial sekaligus profil staf (Pemilik & Karyawan)
CREATE TABLE IF NOT EXISTS pengguna (
    id_pengguna             SERIAL PRIMARY KEY,
    nama                    VARCHAR(100) NOT NULL,
    no_telepon              VARCHAR(20)  NOT NULL UNIQUE,
    email                   VARCHAR(100) NOT NULL UNIQUE,
    password_hash           VARCHAR(255) NOT NULL,
    role                    VARCHAR(20)  NOT NULL,
    is_active               BOOLEAN      NOT NULL DEFAULT TRUE,
    waktu_dibuat            TIMESTAMP    NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_pengguna_role
        CHECK (role IN ('pemilik', 'karyawan'))
);

COMMENT ON TABLE pengguna IS 'Akun kredensial dan profil internal sistem untuk Pemilik dan Karyawan';

-- 2. TABEL SESI LOGIN
CREATE TABLE IF NOT EXISTS sesi_login (
    id_sesion           SERIAL PRIMARY KEY,
    id_pengguna         INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_login         TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_logout        TIMESTAMP,
    waktu_kadaluarsa    TIMESTAMP    NOT NULL,
    ingat_saya          BOOLEAN      NOT NULL DEFAULT FALSE,
    CONSTRAINT chk_sesi_waktu CHECK (waktu_kadaluarsa > waktu_login)
);

COMMENT ON TABLE sesi_login IS 'Pencatatan sesi aktif login dan opsi remember me';

-- 3. TABEL RESET PASSWORD
CREATE TABLE IF NOT EXISTS reset_password (
    id_reset_password   SERIAL PRIMARY KEY,
    id_pengguna         INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_dibuat        TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_kadaluarsa    TIMESTAMP    NOT NULL,
    waktu_dipakai       TIMESTAMP,
    CONSTRAINT chk_reset_waktu CHECK (waktu_kadaluarsa > waktu_dibuat)
);

COMMENT ON TABLE reset_password IS 'Token verifikasi saat pengguna meminta reset kata sandi';
