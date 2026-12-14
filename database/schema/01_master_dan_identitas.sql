-- Active: 1791336200846@@127.0.0.1@5432@fast_wash
-- =====================================================================
-- FAST WASH - 01_MASTER_DAN_IDENTITAS.SQL
-- Entitas Master: Pelanggan, Layanan
-- (Identitas Pemilik & Karyawan digabung pada tabel Pengguna)
-- =====================================================================

-- 1. TABEL PELANGGAN
-- Menyimpan data profil pelanggan laundry (tanpa akun login)
CREATE TABLE IF NOT EXISTS pelanggan (
    id_pelanggan    SERIAL PRIMARY KEY,
    nama            VARCHAR(100) NOT NULL,
    no_telepon      VARCHAR(20)  NOT NULL UNIQUE,
    tanggal_daftar  TIMESTAMP    NOT NULL DEFAULT NOW()
);

COMMENT ON TABLE pelanggan IS 'Menyimpan profil pelanggan laundry';
COMMENT ON COLUMN pelanggan.nama IS 'Nama lengkap pelanggan';
COMMENT ON COLUMN pelanggan.no_telepon IS 'Nomor HP / WhatsApp pelanggan';
COMMENT ON COLUMN pelanggan.tanggal_daftar IS 'Waktu registrasi pertama kali';

-- 2. TABEL LAYANAN
-- Katalog jenis layanan laundry, tarif per satuan, dan durasi estimasi
CREATE TABLE IF NOT EXISTS layanan (
    id_layanan      SERIAL PRIMARY KEY,
    nama_layanan    VARCHAR(100)  NOT NULL,
    deskripsi       VARCHAR(255),
    harga           NUMERIC(12,2) NOT NULL CHECK (harga >= 0),
    satuan          VARCHAR(30)   NOT NULL DEFAULT 'kg',
    durasi_jam      INTEGER       NOT NULL CHECK (durasi_jam >= 0),
    is_active       BOOLEAN       NOT NULL DEFAULT TRUE,
    delete_at       TIMESTAMP     DEFAULT NULL
);

COMMENT ON TABLE layanan IS 'Katalog jenis layanan laundry, tarif satuan, dan estimasi pengerjaan';
COMMENT ON COLUMN layanan.deskripsi IS 'Deskripsi singkat layanan laundry pada katalog pengaturan';
COMMENT ON COLUMN layanan.durasi_jam IS 'Estimasi standar pengerjaan dalam satuan jam';
COMMENT ON COLUMN layanan.delete_at IS 'Waktu penghapusan lunak (soft delete); NULL berarti aktif di katalog';

CREATE UNIQUE INDEX IF NOT EXISTS uq_layanan_nama_layanan_aktif
    ON layanan (LOWER(TRIM(nama_layanan)))
    WHERE delete_at IS NULL;
