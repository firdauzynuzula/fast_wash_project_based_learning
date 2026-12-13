-- =====================================================================
-- FAST WASH - SCHEMA FINAL TERKONSOLIDASI (11 TABEL)
-- Sinkron dengan seluruh migrasi (Tahap 1 s.d. Tahap 4)
-- =====================================================================

CREATE TABLE IF NOT EXISTS pengguna (
    id_pengguna    SERIAL PRIMARY KEY,
    role           VARCHAR(20)  NOT NULL
                   CHECK (role IN ('pemilik', 'karyawan')),
    nama           VARCHAR(100) NOT NULL,
    email          VARCHAR(100) NOT NULL UNIQUE,
    no_telepon     VARCHAR(20)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    is_active      BOOLEAN      NOT NULL DEFAULT TRUE,
    waktu_dibuat   TIMESTAMP    NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS pelanggan (
    id_pelanggan    SERIAL PRIMARY KEY,
    nama            VARCHAR(100) NOT NULL,
    no_telepon      VARCHAR(20)  NOT NULL UNIQUE,
    tanggal_daftar  TIMESTAMP    NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS layanan (
    id_layanan    SERIAL PRIMARY KEY,
    nama_layanan  VARCHAR(100)  NOT NULL,
    deskripsi     VARCHAR(255),
    harga         NUMERIC(12,2) NOT NULL CHECK (harga >= 0),
    satuan        VARCHAR(30)   NOT NULL DEFAULT 'kg',
    durasi_jam    INTEGER       NOT NULL CHECK (durasi_jam >= 0),
    is_active     BOOLEAN       NOT NULL DEFAULT TRUE,
    delete_at     TIMESTAMP     DEFAULT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_layanan_nama_layanan_aktif
    ON layanan (LOWER(TRIM(nama_layanan)))
    WHERE delete_at IS NULL;

CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan        SERIAL PRIMARY KEY,
    id_pelanggan      INTEGER       NOT NULL REFERENCES pelanggan (id_pelanggan),
    id_pengguna       INTEGER       NOT NULL REFERENCES pengguna (id_pengguna),
    kode_pesanan      VARCHAR(30)   NOT NULL UNIQUE,
    tanggal_pesan     TIMESTAMP     NOT NULL DEFAULT NOW(),
    estimasi_selesai  TIMESTAMP,
    waktu_selesai     TIMESTAMP,
    status            VARCHAR(30)   NOT NULL DEFAULT 'diterima'
                      CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil')),
    total_harga       NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_harga >= 0),
    status_bayar      VARCHAR(20)   NOT NULL DEFAULT 'belum_lunas'
                      CHECK (status_bayar IN ('belum_lunas', 'sebagian', 'lunas')),
    catatan           VARCHAR(255),
    token_nota        VARCHAR(32)
);

CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail_pesanan  SERIAL PRIMARY KEY,
    id_pesanan         INTEGER       NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_layanan         INTEGER       NOT NULL REFERENCES layanan (id_layanan),
    qty                NUMERIC(6,2)  NOT NULL CHECK (qty > 0),
    harga_satuan       NUMERIC(12,2) NOT NULL CHECK (harga_satuan >= 0),
    subtotal           NUMERIC(12,2) GENERATED ALWAYS AS (ROUND(qty * harga_satuan, 2)) STORED,
    catatan            VARCHAR(255)
);

CREATE TABLE IF NOT EXISTS riwayat_status_pesanan (
    id_riwayat_status_pesanan  SERIAL PRIMARY KEY,
    id_pesanan                 INTEGER     NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_pengguna                INTEGER     NOT NULL REFERENCES pengguna (id_pengguna),
    status                     VARCHAR(30) NOT NULL
                               CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil')),
    waktu                      TIMESTAMP   NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS riwayat_transaksi (
    id_transaksi      SERIAL PRIMARY KEY,
    id_pengguna       INTEGER       REFERENCES pengguna (id_pengguna),
    id_pesanan        INTEGER       NOT NULL REFERENCES pesanan (id_pesanan),
    tanggal_bayar     TIMESTAMP     NOT NULL DEFAULT NOW(),
    jumlah_bayar      NUMERIC(12,2) NOT NULL CHECK (jumlah_bayar > 0),
    jenis_pembayaran  VARCHAR(20)   NOT NULL
                      CHECK (jenis_pembayaran IN ('tunai', 'qris', 'transfer')),
    status_transaksi  VARCHAR(20)   NOT NULL DEFAULT 'lunas'
                      CHECK (status_transaksi IN ('lunas', 'belum_lunas'))
);

CREATE TABLE IF NOT EXISTS sesi_login (
    id_sesion         SERIAL PRIMARY KEY,
    id_pengguna       INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash        VARCHAR(255) NOT NULL,
    waktu_login       TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_logout      TIMESTAMP,
    waktu_kadaluarsa  TIMESTAMP    NOT NULL,
    ingat_saya        BOOLEAN      NOT NULL DEFAULT FALSE,
    CHECK (waktu_kadaluarsa > waktu_login)
);

CREATE TABLE IF NOT EXISTS reset_password (
    id_reset_password  SERIAL PRIMARY KEY,
    id_pengguna        INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash         VARCHAR(255) NOT NULL,
    waktu_dibuat       TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_kadaluarsa   TIMESTAMP    NOT NULL,
    waktu_dipakai      TIMESTAMP,
    CHECK (waktu_kadaluarsa > waktu_dibuat)
);

CREATE TABLE IF NOT EXISTS absensi (
    id_absensi   SERIAL PRIMARY KEY,
    id_pengguna  INTEGER     NOT NULL REFERENCES pengguna (id_pengguna),
    tanggal      DATE        NOT NULL DEFAULT CURRENT_DATE,
    jam_masuk    TIMESTAMP   DEFAULT NOW(),
    jam_pulang   TIMESTAMP,
    status       VARCHAR(30) NOT NULL DEFAULT 'hadir'
                 CHECK (status IN ('hadir', 'terlambat', 'tidak_hadir')),
    CONSTRAINT uq_absensi_pengguna_tanggal UNIQUE (id_pengguna, tanggal),
    CONSTRAINT chk_absensi_jam
        CHECK (jam_pulang IS NULL OR (jam_masuk IS NOT NULL AND jam_pulang >= jam_masuk))
);

CREATE TABLE IF NOT EXISTS log_aktifitas (
    id_log       SERIAL PRIMARY KEY,
    id_pengguna  INTEGER      NOT NULL REFERENCES pengguna (id_pengguna),
    waktu        TIMESTAMP    NOT NULL DEFAULT NOW(),
    kategori     VARCHAR(50)  NOT NULL DEFAULT 'Operasional',
    aksi         VARCHAR(50)  NOT NULL,
    deskripsi    TEXT         NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL DEFAULT '127.0.0.1'
);
