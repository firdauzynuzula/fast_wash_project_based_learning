-- FAST WASH - MASTER ROLE, PENGGUNA, DAN LAYANAN

CREATE TABLE IF NOT EXISTS role (
    id_role     SMALLINT PRIMARY KEY,
    nama_role   VARCHAR(20) NOT NULL UNIQUE,
    deskripsi   VARCHAR(100)
);

INSERT INTO role (id_role, nama_role, deskripsi) VALUES
    (1, 'pemilik', 'Pemilik usaha laundry'),
    (2, 'karyawan', 'Karyawan operasional / kasir'),
    (3, 'pelanggan', 'Pelanggan laundry')
ON CONFLICT (id_role) DO NOTHING;

CREATE TABLE IF NOT EXISTS pengguna (
    id_pengguna             SERIAL PRIMARY KEY,
    id_role                 SMALLINT NOT NULL REFERENCES role (id_role),
    nama                    VARCHAR(100) NOT NULL,
    no_telepon              VARCHAR(20) NOT NULL UNIQUE,
    email                   VARCHAR(100) UNIQUE,
    alamat                  TEXT,
    password_hash           VARCHAR(255),
    is_active               BOOLEAN NOT NULL DEFAULT TRUE,
    waktu_dibuat            TIMESTAMP NOT NULL DEFAULT NOW(),
    waktu_setuju_ketentuan  TIMESTAMP,
    CONSTRAINT chk_pengguna_password CHECK (id_role = 3 OR password_hash IS NOT NULL)
);

COMMENT ON TABLE pengguna IS 'Profil dan akun seluruh pengguna, dibedakan oleh role';

CREATE TABLE IF NOT EXISTS layanan (
    id_layanan      SERIAL PRIMARY KEY,
    nama_layanan    VARCHAR(100) NOT NULL,
    deskripsi       VARCHAR(255),
    harga           NUMERIC(12,2) NOT NULL CHECK (harga >= 0),
    satuan          VARCHAR(30) NOT NULL DEFAULT 'kg',
    durasi_jam      INTEGER NOT NULL CHECK (durasi_jam >= 0),
    is_active       BOOLEAN NOT NULL DEFAULT TRUE
);

COMMENT ON TABLE layanan IS 'Katalog layanan utama dan tambahan laundry';
