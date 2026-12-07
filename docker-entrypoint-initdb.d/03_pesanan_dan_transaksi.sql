-- FAST WASH - PESANAN, DETAIL, RIWAYAT STATUS, DAN PEMBAYARAN

CREATE TABLE IF NOT EXISTS grup_pesanan (
    id_grup_pesanan     SERIAL PRIMARY KEY,
    id_pelanggan        INTEGER NOT NULL REFERENCES pengguna (id_pengguna),
    tanggal_transaksi   TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan          SERIAL PRIMARY KEY,
    id_grup_pesanan     INTEGER NOT NULL REFERENCES grup_pesanan (id_grup_pesanan),
    id_pelanggan        INTEGER NOT NULL REFERENCES pengguna (id_pengguna),
    kode_pesanan        VARCHAR(30) NOT NULL UNIQUE,
    tanggal_pesan       TIMESTAMP NOT NULL DEFAULT NOW(),
    estimasi_selesai    TIMESTAMP,
    waktu_selesai       TIMESTAMP,
    status              VARCHAR(30) NOT NULL DEFAULT 'diterima',
    total_harga         NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_harga >= 0),
    status_bayar        VARCHAR(20) NOT NULL DEFAULT 'belum_lunas',
    catatan             VARCHAR(255),
    token_nota          VARCHAR(32),
    CONSTRAINT chk_pesanan_status CHECK (
        status IN ('diterima', 'diproses', 'selesai', 'diambil')
    ),
    CONSTRAINT chk_pesanan_status_bayar CHECK (
        status_bayar IN ('belum_lunas', 'sebagian', 'lunas')
    )
);

COMMENT ON TABLE pesanan IS 'Pesanan laundry; total dihitung dari detail_pesanan oleh aplikasi';

CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail_pesanan   SERIAL PRIMARY KEY,
    id_pesanan          INTEGER NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_layanan          INTEGER NOT NULL REFERENCES layanan (id_layanan),
    qty                 NUMERIC(6,2) NOT NULL CHECK (qty > 0),
    harga_satuan        NUMERIC(12,2) NOT NULL CHECK (harga_satuan >= 0),
    subtotal            NUMERIC(12,2) GENERATED ALWAYS AS (ROUND(qty * harga_satuan, 2)) STORED,
    catatan             VARCHAR(255)
);

COMMENT ON TABLE detail_pesanan IS 'Rincian layanan, termasuk layanan tambahan seperti layanan cepat';

CREATE TABLE IF NOT EXISTS riwayat_status_pesanan (
    id_riwayat_status_pesanan SERIAL PRIMARY KEY,
    id_pesanan          INTEGER NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_karyawan         INTEGER NOT NULL REFERENCES pengguna (id_pengguna),
    status              VARCHAR(30) NOT NULL,
    waktu               TIMESTAMP NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_riwayat_status CHECK (
        status IN ('diterima', 'diproses', 'selesai', 'diambil')
    )
);

CREATE TABLE IF NOT EXISTS riwayat_transaksi (
    id_transaksi        SERIAL PRIMARY KEY,
    id_karyawan         INTEGER REFERENCES pengguna (id_pengguna),
    id_pesanan          INTEGER NOT NULL REFERENCES pesanan (id_pesanan),
    tanggal_bayar       TIMESTAMP NOT NULL DEFAULT NOW(),
    jumlah_bayar        NUMERIC(12,2) NOT NULL CHECK (jumlah_bayar > 0),
    jenis_pembayaran    VARCHAR(20) NOT NULL,
    status_transaksi    VARCHAR(20) NOT NULL DEFAULT 'lunas',
    CONSTRAINT chk_transaksi_jenis CHECK (jenis_pembayaran IN ('tunai', 'qris', 'transfer')),
    CONSTRAINT chk_transaksi_status CHECK (status_transaksi IN ('lunas', 'belum_lunas'))
);

COMMENT ON TABLE riwayat_transaksi IS 'Riwayat pembayaran per pesanan';
