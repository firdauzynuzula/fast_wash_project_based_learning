-- =====================================================================
-- FAST WASH - 07_DATA_AWAL_SEED.SQL
-- Data Awal / Seed Data Sesuai Prototype Figma & Dokumen Proposal Kelompok 5
-- Password default semua akun: password123
-- Hash Bcrypt: $2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6
-- =====================================================================

-- 1. SEED LAYANAN LAUNDRY
INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active) VALUES
    ('Cuci + Setrika',   'Pakaian dicuci dan disetrika rapi',        15000.00, 'kg', 48, true),
    ('Cuci Kering',      'Pakaian dicuci dan dikeringkan',           12000.00, 'kg', 24, true),
    ('Setrika',          'Pakaian disetrika hingga rapi',             8000.00, 'kg', 24, true),
    ('Layanan Ekspress', 'Cuci + Setrika selesai cepat dalam 6 jam', 25000.00, 'kg',  6, true)
ON CONFLICT DO NOTHING;

-- 2. SEED PENGGUNA (PEMILIK & KARYAWAN)
-- Password: password123
INSERT INTO pengguna (nama, no_telepon, email, password_hash, role, is_active) VALUES
    ('Fassy (Areta Neila Putri)',  '081234567800', 'fastwash@gmail.com',    '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'pemilik',  true),
    ('Reva Rosalina',              '081234567801', 'reva@fastwash.com',     '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true),
    ('Firdauzy Nuzula Pramadhani', '081234567802', 'firdauzy@fastwash.com', '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true),
    ('Muhammad Nayaka Alfarezel',  '081234567803', 'nayaka@fastwash.com',   '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true)
ON CONFLICT (email) DO NOTHING;

-- 3. SEED PELANGGAN (DATA SESUAI FIGMA & TIM PROPOSAL)
INSERT INTO pelanggan (nama, no_telepon, tanggal_daftar) VALUES
    ('Alyssa Naura',        '081234567890', NOW() - INTERVAL '15 days'),
    ('Sarah Amanda',        '081234567811', NOW() - INTERVAL '10 days'),
    ('Nadya Alya',          '081234567812', NOW() - INTERVAL '7 days'),
    ('Areta Neila',         '081234567813', NOW() - INTERVAL '5 days'),
    ('Ayusha Marella',      '081234567814', NOW() - INTERVAL '4 days'),
    ('Lucky Satria Utama',  '081234567815', NOW() - INTERVAL '2 days'),
    ('Muhammad Nayaka',     '081234567816', NOW() - INTERVAL '1 day'),
    ('dalta-Nadin',         '081259745399', NOW())
ON CONFLICT (no_telepon) DO NOTHING;

-- 4. SEED PESANAN SAMPLE (MEREFLEKSIKAN FIGMA)
-- #FW24043: Alyssa Naura (Cuci + Setrika 4 kg, QRIS Lunas)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, '#FW24043', NOW() - INTERVAL '2 days', NOW() + INTERVAL '1 day', NOW() - INTERVAL '4 hours', 'selesai', 'Pakaian katun & kemeja kerja, pisahkan kerah'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567890' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- #FW-234: Areta Neila (Diproses, Belum Lunas)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, 'FW-234', NOW() - INTERVAL '1 day', NOW() + INTERVAL '1 day', 'diproses', 'Gamis & jilbab lembut'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567813' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- #FW-233: Ayusha Marella (Diproses, Belum Lunas)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, 'FW-233', NOW() - INTERVAL '18 hours', NOW() + INTERVAL '12 hours', 'diproses', 'Celana bahan'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567814' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- #FW-232: Sarah Amanda (Diproses, Lunas Tunai)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, 'FW-232', NOW() - INTERVAL '20 hours', NOW() + INTERVAL '10 hours', 'diproses', 'Selimut tebal'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567811' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- #FW-231: Lucky Satria (Diambil, Lunas Transfer, Layanan Ekspress)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, 'FW-231', NOW() - INTERVAL '3 days', NOW() - INTERVAL '1 day', NOW() - INTERVAL '1 day', 'diambil', 'Layanan ekspress 6 jam'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567815' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- #FW-230: Muhammad Nayaka (Diambil, Lunas QRIS)
INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan)
SELECT p.id_pelanggan, u.id_pengguna, 'FW-230', NOW() - INTERVAL '4 days', NOW() - INTERVAL '2 days', NOW() - INTERVAL '2 days', 'diambil', 'Jaket hoodie'
FROM pelanggan p, pengguna u
WHERE p.no_telepon = '081234567816' AND u.no_telepon = '081234567801'
ON CONFLICT (kode_pesanan) DO NOTHING;

-- 5. SEED DETAIL PESANAN
INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 4.0, l.harga, 'Pewangi Ocean Fresh'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = '#FW24043' AND l.nama_layanan = 'Cuci + Setrika'
ON CONFLICT DO NOTHING;

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 3.0, l.harga, 'Bahan halus'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = 'FW-234' AND l.nama_layanan = 'Cuci Kering'
ON CONFLICT DO NOTHING;

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 5.0, l.harga, 'Pewangi Lavender'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = 'FW-233' AND l.nama_layanan = 'Setrika'
ON CONFLICT DO NOTHING;

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 3.5, l.harga, 'Standar'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = 'FW-232' AND l.nama_layanan = 'Cuci + Setrika'
ON CONFLICT DO NOTHING;

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 5.0, l.harga, 'Ekspress 6 Jam'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = 'FW-231' AND l.nama_layanan = 'Layanan Ekspress'
ON CONFLICT DO NOTHING;

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, 2.5, l.harga, 'Kemasan plastik dobel'
FROM pesanan p, layanan l
WHERE p.kode_pesanan = 'FW-230' AND l.nama_layanan = 'Cuci Kering'
ON CONFLICT DO NOTHING;

-- 6. SEED RIWAYAT STATUS PESANAN
INSERT INTO riwayat_status_pesanan (id_pesanan, id_pengguna, status, waktu)
SELECT p.id_pesanan, p.id_pengguna, 'diterima', p.tanggal_pesan
FROM pesanan p;

INSERT INTO riwayat_status_pesanan (id_pesanan, id_pengguna, status, waktu)
SELECT p.id_pesanan, p.id_pengguna, 'diproses', p.tanggal_pesan + INTERVAL '2 hours'
FROM pesanan p WHERE p.status IN ('diproses', 'selesai', 'diambil');

INSERT INTO riwayat_status_pesanan (id_pesanan, id_pengguna, status, waktu)
SELECT p.id_pesanan, p.id_pengguna, 'selesai', p.tanggal_pesan + INTERVAL '12 hours'
FROM pesanan p WHERE p.status IN ('selesai', 'diambil');

INSERT INTO riwayat_status_pesanan (id_pesanan, id_pengguna, status, waktu)
SELECT p.id_pesanan, p.id_pengguna, 'diambil', p.tanggal_pesan + INTERVAL '24 hours'
FROM pesanan p WHERE p.status = 'diambil';

-- 7. SEED RIWAYAT TRANSAKSI PEMBAYARAN
INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan, p.total_harga, 'qris', 'lunas'
FROM pesanan p WHERE p.kode_pesanan = '#FW24043';

INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan + INTERVAL '1 hour', p.total_harga, 'tunai', 'lunas'
FROM pesanan p WHERE p.kode_pesanan = 'FW-232';

INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan + INTERVAL '2 hours', p.total_harga, 'transfer', 'lunas'
FROM pesanan p WHERE p.kode_pesanan = 'FW-231';

INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan, p.total_harga, 'qris', 'lunas'
FROM pesanan p WHERE p.kode_pesanan = 'FW-230';

-- 8. SEED ABSENSI KARYAWAN
INSERT INTO absensi (id_pengguna, tanggal, jam_masuk, jam_pulang, status)
SELECT id_pengguna, CURRENT_DATE, CURRENT_DATE + TIME '07:55:00', CURRENT_DATE + TIME '17:05:00', 'hadir'
FROM pengguna WHERE no_telepon = '081234567801'
ON CONFLICT (id_pengguna, tanggal) DO NOTHING;

INSERT INTO absensi (id_pengguna, tanggal, jam_masuk, jam_pulang, status)
SELECT id_pengguna, CURRENT_DATE, CURRENT_DATE + TIME '08:15:00', NULL, 'terlambat'
FROM pengguna WHERE no_telepon = '081234567802'
ON CONFLICT (id_pengguna, tanggal) DO NOTHING;

-- 9. SEED LOG AKTIFITAS
INSERT INTO log_aktifitas (id_pengguna, waktu, kategori, aksi, deskripsi, ip_address)
SELECT u.id_pengguna, p.tanggal_pesan, 'Status Pesanan', 'BUAT_PESANAN', 'Pesanan baru ' || p.kode_pesanan || ' dibuat oleh petugas', '127.0.0.1'
FROM pengguna u, pesanan p
WHERE u.role = 'karyawan' AND p.kode_pesanan = '#FW24043'
LIMIT 1;

INSERT INTO log_aktifitas (id_pengguna, waktu, kategori, aksi, deskripsi, ip_address)
SELECT u.id_pengguna, NOW(), 'Transaksi', 'PEMBAYARAN', 'Pembayaran QRIS lunas diterima untuk nota ' || p.kode_pesanan, '127.0.0.1'
FROM pengguna u, pesanan p
WHERE u.role = 'karyawan' AND p.kode_pesanan = '#FW24043'
LIMIT 1;
