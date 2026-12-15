-- =====================================================================
-- FAST WASH - 03_PESANAN_DAN_TRANSAKSI.SQL
-- Entitas Operasional Laundry: Pesanan, Detail Pesanan,
-- Riwayat Status Pesanan, Riwayat Transaksi (Append-Only)
-- =====================================================================

-- 1. TABEL PESANAN INDUK
CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan          SERIAL PRIMARY KEY,
    id_pelanggan        INTEGER       NOT NULL REFERENCES pelanggan (id_pelanggan),
    id_pengguna         INTEGER       NOT NULL REFERENCES pengguna (id_pengguna),
    kode_pesanan        VARCHAR(30)   NOT NULL UNIQUE,
    tanggal_pesan       TIMESTAMP     NOT NULL DEFAULT NOW(),
    estimasi_selesai    TIMESTAMP,
    waktu_selesai       TIMESTAMP,
    status              VARCHAR(30)   NOT NULL DEFAULT 'diterima',
    total_harga         NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_harga >= 0),
    status_bayar        VARCHAR(20)   NOT NULL DEFAULT 'belum_lunas',
    catatan             VARCHAR(255),
    token_nota          VARCHAR(32),
    CONSTRAINT chk_pesanan_status
        CHECK (status IN ('pending', 'diterima', 'diproses', 'dicuci', 'dikeringkan', 'disetrika', 'selesai', 'diambil')),
    CONSTRAINT chk_pesanan_status_bayar
        CHECK (status_bayar IN ('belum_lunas', 'sebagian', 'lunas'))
);

-- 2. TABEL DETAIL PESANAN
CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail_pesanan   SERIAL PRIMARY KEY,
    id_pesanan          INTEGER       NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_layanan          INTEGER       NOT NULL REFERENCES layanan (id_layanan),
    qty                 NUMERIC(6,2)  NOT NULL CHECK (qty > 0),
    harga_satuan        NUMERIC(12,2) NOT NULL CHECK (harga_satuan >= 0),
    subtotal            NUMERIC(12,2) GENERATED ALWAYS AS (ROUND(qty * harga_satuan, 2)) STORED
);

-- 3. TABEL RIWAYAT STATUS PESANAN
CREATE TABLE IF NOT EXISTS riwayat_status_pesanan (
    id_riwayat_status_pesanan SERIAL PRIMARY KEY,
    id_pesanan          INTEGER     NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    status              VARCHAR(30) NOT NULL,
    waktu               TIMESTAMP   NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_riwayat_status
        CHECK (status IN ('pending', 'diterima', 'diproses', 'dicuci', 'dikeringkan', 'disetrika', 'selesai', 'diambil'))
);

-- 4. TABEL RIWAYAT TRANSAKSI (APPEND-ONLY)
CREATE TABLE IF NOT EXISTS riwayat_transaksi (
    id_transaksi        SERIAL PRIMARY KEY,
    id_pengguna         INTEGER       REFERENCES pengguna (id_pengguna),
    id_pesanan          INTEGER       NOT NULL REFERENCES pesanan (id_pesanan),
    tanggal_bayar       TIMESTAMP     NOT NULL DEFAULT NOW(),
    jumlah_bayar        NUMERIC(12,2) NOT NULL CHECK (jumlah_bayar > 0),
    jenis_pembayaran    VARCHAR(20)   NOT NULL,
    status_transaksi    VARCHAR(20)   NOT NULL DEFAULT 'lunas',
    CONSTRAINT chk_transaksi_jenis
        CHECK (jenis_pembayaran IN ('tunai', 'qris', 'transfer')),
    CONSTRAINT chk_transaksi_status
        CHECK (status_transaksi IN ('lunas', 'belum_lunas'))
);

ROLLBACK;

BEGIN;

ALTER TABLE pesanan DROP CONSTRAINT chk_pesanan_status;
ALTER TABLE riwayat_status_pesanan DROP CONSTRAINT chk_riwayat_status;

UPDATE pesanan SET status = 'diterima' WHERE status = 'pending';
UPDATE pesanan SET status = 'diproses' WHERE status IN ('dicuci', 'dikeringkan', 'disetrika');
UPDATE riwayat_status_pesanan SET status = 'diterima' WHERE status = 'pending';
UPDATE riwayat_status_pesanan SET status = 'diproses' WHERE status IN ('dicuci', 'dikeringkan', 'disetrika');

ALTER TABLE pesanan ADD CONSTRAINT chk_pesanan_status
    CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil'));
ALTER TABLE riwayat_status_pesanan ADD CONSTRAINT chk_riwayat_status
    CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil'));

ALTER TABLE pesanan ADD COLUMN IF NOT EXISTS token_nota VARCHAR(32);

COMMIT;