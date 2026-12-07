-- FAST WASH - INDEKS

CREATE INDEX IF NOT EXISTS idx_pengguna_role ON pengguna (id_role);
CREATE INDEX IF NOT EXISTS idx_pengguna_nama ON pengguna (nama);
CREATE UNIQUE INDEX IF NOT EXISTS uq_layanan_nama_aktif
    ON layanan (LOWER(TRIM(nama_layanan)))
    WHERE is_active;
CREATE INDEX IF NOT EXISTS idx_sesi_login_pengguna ON sesi_login (id_pengguna);
CREATE INDEX IF NOT EXISTS idx_reset_password_pengguna ON reset_password (id_pengguna);
CREATE INDEX IF NOT EXISTS idx_pesanan_pelanggan ON pesanan (id_pelanggan);
CREATE INDEX IF NOT EXISTS idx_pesanan_grup ON pesanan (id_grup_pesanan);
CREATE INDEX IF NOT EXISTS idx_pesanan_status ON pesanan (status);
CREATE INDEX IF NOT EXISTS idx_pesanan_status_bayar ON pesanan (status_bayar);
CREATE INDEX IF NOT EXISTS idx_pesanan_tanggal_pesan ON pesanan (tanggal_pesan);
CREATE INDEX IF NOT EXISTS idx_detail_pesanan_pesanan ON detail_pesanan (id_pesanan);
CREATE INDEX IF NOT EXISTS idx_detail_pesanan_layanan ON detail_pesanan (id_layanan);
CREATE INDEX IF NOT EXISTS idx_riwayat_status_pesanan ON riwayat_status_pesanan (id_pesanan);
CREATE INDEX IF NOT EXISTS idx_transaksi_pesanan ON riwayat_transaksi (id_pesanan);
CREATE INDEX IF NOT EXISTS idx_transaksi_tanggal_bayar ON riwayat_transaksi (tanggal_bayar);
CREATE INDEX IF NOT EXISTS idx_log_waktu ON log_aktifitas (waktu DESC);
CREATE INDEX IF NOT EXISTS idx_log_pengguna ON log_aktifitas (id_pengguna);
CREATE INDEX IF NOT EXISTS idx_log_pesanan ON log_aktifitas (id_pesanan);
