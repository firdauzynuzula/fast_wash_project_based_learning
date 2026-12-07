-- FAST WASH - DATA AWAL
-- Password akun pemilik, karyawan, dan pelanggan Alyssa: password123.

BEGIN;

INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam)
SELECT v.nama, v.deskripsi, v.harga, v.satuan, v.durasi
  FROM (VALUES
      ('Cuci + Setrika', 'Pakaian dicuci dan disetrika rapi', 15000.00, 'kg', 48),
      ('Cuci Kering', 'Pakaian dicuci dan dikeringkan', 12000.00, 'kg', 24),
      ('Setrika', 'Pakaian disetrika hingga rapi', 8000.00, 'kg', 24),
      ('Layanan Cepat', 'Tambahan biaya pengerjaan 6 jam', 10000.00, 'paket', 0),
      ('Antar Jemput', 'Tambahan biaya antar jemput cucian', 5000.00, 'paket', 0)
  ) AS v(nama, deskripsi, harga, satuan, durasi)
 WHERE NOT EXISTS (
       SELECT 1 FROM layanan l WHERE LOWER(l.nama_layanan) = LOWER(v.nama)
 );

INSERT INTO pengguna (id_role, nama, no_telepon, email, password_hash, waktu_dibuat)
SELECT r.id_role, v.nama, v.telepon, v.email,
       CASE WHEN v.punya_akun
            THEN '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6'
            ELSE NULL END,
       v.dibuat
  FROM (VALUES
      ('pemilik', 'Fassy (Areta Neila Putri)', '081234567800', 'fastwash@gmail.com', TRUE, NOW()),
      ('karyawan', 'Reva Rosalina', '081234567801', 'reva@fastwash.com', TRUE, NOW()),
      ('karyawan', 'Firdauzy Nuzula Pramadhani', '081234567802', 'firdauzy@fastwash.com', TRUE, NOW()),
      ('karyawan', 'Muhammad Nayaka Alfarezel', '081234567803', 'nayaka@fastwash.com', TRUE, NOW()),
      ('pelanggan', 'Alyssa Naura', '081234567890', 'alyssa@gmail.com', TRUE, NOW() - INTERVAL '15 days'),
      ('pelanggan', 'Sarah Amanda', '081234567811', NULL, FALSE, NOW() - INTERVAL '10 days'),
      ('pelanggan', 'Nadya Alya', '081234567812', NULL, FALSE, NOW() - INTERVAL '7 days'),
      ('pelanggan', 'Areta Neila', '081234567813', NULL, FALSE, NOW() - INTERVAL '5 days'),
      ('pelanggan', 'Ayusha Marella', '081234567814', NULL, FALSE, NOW() - INTERVAL '4 days'),
      ('pelanggan', 'Lucky Satria Utama', '081234567815', NULL, FALSE, NOW() - INTERVAL '2 days'),
      ('pelanggan', 'Muhammad Nayaka', '081234567816', NULL, FALSE, NOW() - INTERVAL '1 day')
  ) AS v(role, nama, telepon, email, punya_akun, dibuat)
  JOIN role r ON r.nama_role = v.role
 WHERE NOT EXISTS (
       SELECT 1 FROM pengguna u WHERE u.no_telepon = v.telepon
 );

INSERT INTO grup_pesanan (id_pelanggan, tanggal_transaksi)
SELECT DISTINCT pl.id_pengguna, v.tanggal_pesan
  FROM (VALUES
      ('#FW24043', '081234567890', NOW() - INTERVAL '2 days'),
      ('FW-234', '081234567813', NOW() - INTERVAL '1 day'),
      ('FW-233', '081234567814', NOW() - INTERVAL '18 hours'),
      ('FW-232', '081234567811', NOW() - INTERVAL '20 hours'),
      ('FW-231', '081234567815', NOW() - INTERVAL '3 days'),
      ('FW-230', '081234567816', NOW() - INTERVAL '4 days'),
      ('FW-229A', '081234567890', NOW() - INTERVAL '7 hours'),
      ('FW-229B', '081234567890', NOW() - INTERVAL '7 hours')
  ) AS v(kode, telepon, tanggal_pesan)
  JOIN pengguna pl ON pl.no_telepon = v.telepon
 WHERE NOT EXISTS (
       SELECT 1
         FROM grup_pesanan gp
        WHERE gp.id_pelanggan = pl.id_pengguna
          AND gp.tanggal_transaksi = v.tanggal_pesan
 );

INSERT INTO pesanan (id_grup_pesanan, id_pelanggan, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan)
SELECT gp.id_grup_pesanan, pl.id_pengguna, v.kode, v.tanggal_pesan, v.estimasi, v.selesai, v.status, v.catatan
  FROM (VALUES
      ('#FW24043', '081234567890', NOW() - INTERVAL '2 days', NOW() + INTERVAL '1 day', NOW() - INTERVAL '4 hours', 'selesai', 'Pakaian katun & kemeja kerja, pisahkan kerah'),
      ('FW-234', '081234567813', NOW() - INTERVAL '1 day', NOW() + INTERVAL '1 day', NULL::TIMESTAMP, 'diproses', 'Gamis & jilbab lembut'),
      ('FW-233', '081234567814', NOW() - INTERVAL '18 hours', NOW() + INTERVAL '12 hours', NULL::TIMESTAMP, 'diproses', 'Celana bahan'),
      ('FW-232', '081234567811', NOW() - INTERVAL '20 hours', NOW() + INTERVAL '10 hours', NULL::TIMESTAMP, 'diproses', 'Selimut tebal'),
      ('FW-231', '081234567815', NOW() - INTERVAL '3 days', NOW() - INTERVAL '1 day', NOW() - INTERVAL '1 day', 'diambil', 'Layanan cepat 6 jam'),
      ('FW-230', '081234567816', NOW() - INTERVAL '4 days', NOW() - INTERVAL '2 days', NOW() - INTERVAL '2 days', 'diambil', 'Jaket hoodie'),
      ('FW-229A', '081234567890', NOW() - INTERVAL '7 hours', NOW() + INTERVAL '17 hours', NULL::TIMESTAMP, 'diproses', 'Pesanan reguler dalam transaksi yang sama'),
      ('FW-229B', '081234567890', NOW() - INTERVAL '7 hours', NOW() - INTERVAL '1 hour', NOW() - INTERVAL '1 hour', 'selesai', 'Pesanan kilat dalam transaksi yang sama')
  ) AS v(kode, telepon, tanggal_pesan, estimasi, selesai, status, catatan)
  JOIN pengguna pl ON pl.no_telepon = v.telepon
  JOIN grup_pesanan gp
    ON gp.id_pelanggan = pl.id_pengguna
   AND gp.tanggal_transaksi = v.tanggal_pesan
 WHERE NOT EXISTS (SELECT 1 FROM pesanan p WHERE p.kode_pesanan = v.kode);

INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, v.qty, l.harga, v.catatan
  FROM (VALUES
      ('#FW24043', 'Cuci + Setrika', 4.0, 'Pewangi Ocean Fresh'),
      ('FW-234', 'Cuci Kering', 3.0, 'Bahan halus'),
      ('FW-233', 'Setrika', 5.0, 'Pewangi Lavender'),
      ('FW-232', 'Cuci + Setrika', 3.5, 'Standar'),
      ('FW-231', 'Cuci + Setrika', 5.0, 'Express 6 Jam'),
      ('FW-231', 'Layanan Cepat', 1.0, 'Layanan cepat 6 jam'),
      ('FW-230', 'Cuci Kering', 2.5, 'Kemasan plastik dobel'),
      ('FW-229A', 'Cuci Kering', 2.0, 'Pesanan reguler'),
      ('FW-229B', 'Cuci + Setrika', 1.0, 'Pesanan kilat'),
      ('FW-229B', 'Layanan Cepat', 1.0, 'Layanan cepat 6 jam')
  ) AS v(kode, layanan, qty, catatan)
  JOIN pesanan p ON p.kode_pesanan = v.kode
  JOIN layanan l ON l.nama_layanan = v.layanan
 WHERE NOT EXISTS (
       SELECT 1 FROM detail_pesanan d
        WHERE d.id_pesanan = p.id_pesanan AND d.id_layanan = l.id_layanan
 );

UPDATE pesanan p
   SET total_harga = COALESCE(
       (SELECT SUM(d.subtotal) FROM detail_pesanan d WHERE d.id_pesanan = p.id_pesanan), 0
   );

INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
SELECT p.id_pesanan, k.id_pengguna, 'diterima', p.tanggal_pesan
  FROM pesanan p
  JOIN pengguna k ON k.no_telepon = '081234567801'
 WHERE NOT EXISTS (
       SELECT 1 FROM riwayat_status_pesanan r
        WHERE r.id_pesanan = p.id_pesanan AND r.status = 'diterima'
 );

INSERT INTO riwayat_transaksi (id_karyawan, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran)
SELECT k.id_pengguna, p.id_pesanan, p.tanggal_pesan, p.total_harga, v.metode
  FROM (VALUES
      ('#FW24043', 'qris'),
      ('FW-232', 'tunai'),
      ('FW-231', 'transfer'),
      ('FW-230', 'qris'),
      ('FW-229B', 'qris')
  ) AS v(kode, metode)
  JOIN pesanan p ON p.kode_pesanan = v.kode
  JOIN pengguna k ON k.no_telepon = '081234567801'
 WHERE p.total_harga > 0
   AND NOT EXISTS (
       SELECT 1 FROM riwayat_transaksi t
        WHERE t.id_pesanan = p.id_pesanan AND t.status_transaksi = 'lunas'
   );

UPDATE pesanan p
   SET status_bayar = CASE
       WHEN p.total_harga > 0 AND COALESCE(s.bayar, 0) >= p.total_harga THEN 'lunas'
       WHEN COALESCE(s.bayar, 0) > 0 THEN 'sebagian'
       ELSE 'belum_lunas'
   END
  FROM (
      SELECT p2.id_pesanan, SUM(t.jumlah_bayar) AS bayar
        FROM pesanan p2
        LEFT JOIN riwayat_transaksi t
          ON t.id_pesanan = p2.id_pesanan AND t.status_transaksi = 'lunas'
       GROUP BY p2.id_pesanan
  ) s
 WHERE s.id_pesanan = p.id_pesanan;

COMMIT;
