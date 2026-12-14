-- =====================================================================
-- FAST WASH MIGRATION: seed_data_awal_jika_kosong
-- Dibuat pada: 2026-12-14 15:25:00
-- Deskripsi: Memastikan katalog layanan dasar tersedia dan mengisi data
-- awal (pengguna, pelanggan, pesanan, transaksi, absensi, log) HANYA
-- jika tabel pengguna masih kosong. Aman dijalankan lewat `php migrate.php up`
-- pada Staging, Production, maupun database baru tanpa risiko duplikasi.
-- Password default akun awal: password123 (segera ganti di production!)
-- =====================================================================

DO $$
BEGIN
    -- 1. Pastikan 4 katalog layanan utama tersedia (idempoten)
    INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
    SELECT 'Cuci + Setrika', 'Pakaian dicuci dan disetrika rapi', 15000.00, 'kg', 48, true
     WHERE NOT EXISTS (
         SELECT 1 FROM layanan WHERE LOWER(TRIM(nama_layanan)) = 'cuci + setrika' AND delete_at IS NULL
     );

    INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
    SELECT 'Cuci Kering', 'Pakaian dicuci dan dikeringkan', 12000.00, 'kg', 24, true
     WHERE NOT EXISTS (
         SELECT 1 FROM layanan WHERE LOWER(TRIM(nama_layanan)) = 'cuci kering' AND delete_at IS NULL
     );

    INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
    SELECT 'Setrika', 'Pakaian disetrika hingga rapi', 8000.00, 'kg', 24, true
     WHERE NOT EXISTS (
         SELECT 1 FROM layanan WHERE LOWER(TRIM(nama_layanan)) = 'setrika' AND delete_at IS NULL
     );

    INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam, is_active)
    SELECT 'Layanan Ekspress', 'Cuci + Setrika selesai cepat dalam 6 jam', 25000.00, 'kg', 6, true
     WHERE NOT EXISTS (
         SELECT 1 FROM layanan WHERE LOWER(TRIM(nama_layanan)) = 'layanan ekspress' AND delete_at IS NULL
     );

    -- 2. Isi data awal HANYA jika database masih kosong (belum ada pengguna)
    IF NOT EXISTS (SELECT 1 FROM pengguna) THEN

        -- A. Pengguna (Pemilik & Karyawan)
        INSERT INTO pengguna (nama, no_telepon, email, password_hash, role, is_active) VALUES
            ('Fassy (Areta Neila Putri)',  '081234567800', 'fastwash@gmail.com',    '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'pemilik',  true),
            ('Reva Rosalina',              '081234567801', 'reva@fastwash.com',     '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true),
            ('Firdauzy Nuzula Pramadhani', '081234567802', 'firdauzy@fastwash.com', '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true),
            ('Muhammad Nayaka Alfarezel',  '081234567803', 'nayaka@fastwash.com',   '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6', 'karyawan', true)
        ON CONFLICT (email) DO NOTHING;

        -- B. Pelanggan contoh
        INSERT INTO pelanggan (nama, no_telepon, tanggal_daftar) VALUES
            ('Alyssa Naura',       '081234567890', NOW() - INTERVAL '15 days'),
            ('Sarah Amanda',       '081234567811', NOW() - INTERVAL '10 days'),
            ('Nadya Alya',         '081234567812', NOW() - INTERVAL '7 days'),
            ('Areta Neila',        '081234567813', NOW() - INTERVAL '5 days'),
            ('Ayusha Marella',     '081234567814', NOW() - INTERVAL '4 days'),
            ('Lucky Satria Utama', '081234567815', NOW() - INTERVAL '2 days'),
            ('Muhammad Nayaka',    '081234567816', NOW() - INTERVAL '1 day'),
            ('dalta-Nadin',        '081259745399', NOW())
        ON CONFLICT (no_telepon) DO NOTHING;

        -- C. Pesanan contoh (dengan token_nota siap pakai)
        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, '#FW24043', NOW() - INTERVAL '2 days', NOW() + INTERVAL '1 day', NOW() - INTERVAL '4 hours', 'selesai', 'Pakaian katun & kemeja kerja, pisahkan kerah', md5('#FW24043-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567890' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, 'FW-234', NOW() - INTERVAL '1 day', NOW() + INTERVAL '1 day', 'diproses', 'Gamis & jilbab lembut', md5('FW-234-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567813' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, 'FW-233', NOW() - INTERVAL '18 hours', NOW() + INTERVAL '12 hours', 'diproses', 'Celana bahan', md5('FW-233-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567814' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, 'FW-232', NOW() - INTERVAL '20 hours', NOW() + INTERVAL '10 hours', 'diproses', 'Selimut tebal', md5('FW-232-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567811' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, 'FW-231', NOW() - INTERVAL '3 days', NOW() - INTERVAL '1 day', NOW() - INTERVAL '1 day', 'diambil', 'Layanan ekspress 6 jam', md5('FW-231-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567815' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        INSERT INTO pesanan (id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan, estimasi_selesai, waktu_selesai, status, catatan, token_nota)
        SELECT p.id_pelanggan, u.id_pengguna, 'FW-230', NOW() - INTERVAL '4 days', NOW() - INTERVAL '2 days', NOW() - INTERVAL '2 days', 'diambil', 'Jaket hoodie', md5('FW-230-fastwash-seed')
          FROM pelanggan p, pengguna u
         WHERE p.no_telepon = '081234567816' AND u.no_telepon = '081234567801'
        ON CONFLICT (kode_pesanan) DO NOTHING;

        -- D. Detail pesanan (trigger otomatis menghitung pesanan.total_harga)
        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 4.0, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = '#FW24043' AND LOWER(TRIM(l.nama_layanan)) = 'cuci + setrika' AND l.delete_at IS NULL;

        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 3.0, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = 'FW-234' AND LOWER(TRIM(l.nama_layanan)) = 'cuci kering' AND l.delete_at IS NULL;

        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 5.0, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = 'FW-233' AND LOWER(TRIM(l.nama_layanan)) = 'setrika' AND l.delete_at IS NULL;

        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 3.5, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = 'FW-232' AND LOWER(TRIM(l.nama_layanan)) = 'cuci + setrika' AND l.delete_at IS NULL;

        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 5.0, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = 'FW-231' AND LOWER(TRIM(l.nama_layanan)) = 'layanan ekspress' AND l.delete_at IS NULL;

        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        SELECT p.id_pesanan, l.id_layanan, 2.5, l.harga
          FROM pesanan p, layanan l
         WHERE p.kode_pesanan = 'FW-230' AND LOWER(TRIM(l.nama_layanan)) = 'cuci kering' AND l.delete_at IS NULL;

        -- E. Riwayat status pesanan (sesuai skema terbaru tanpa id_pengguna)
        INSERT INTO riwayat_status_pesanan (id_pesanan, status, waktu)
        SELECT p.id_pesanan, 'diterima', p.tanggal_pesan
          FROM pesanan p;

        INSERT INTO riwayat_status_pesanan (id_pesanan, status, waktu)
        SELECT p.id_pesanan, 'diproses', p.tanggal_pesan + INTERVAL '2 hours'
          FROM pesanan p WHERE p.status IN ('diproses', 'selesai', 'diambil');

        INSERT INTO riwayat_status_pesanan (id_pesanan, status, waktu)
        SELECT p.id_pesanan, 'selesai', p.tanggal_pesan + INTERVAL '12 hours'
          FROM pesanan p WHERE p.status IN ('selesai', 'diambil');

        INSERT INTO riwayat_status_pesanan (id_pesanan, status, waktu)
        SELECT p.id_pesanan, 'diambil', p.tanggal_pesan + INTERVAL '24 hours'
          FROM pesanan p WHERE p.status = 'diambil';

        -- F. Riwayat transaksi pembayaran (trigger otomatis sinkron status_bayar = 'lunas')
        INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
        SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan, p.total_harga, 'qris', 'lunas'
          FROM pesanan p WHERE p.kode_pesanan = '#FW24043' AND p.total_harga > 0;

        INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
        SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan + INTERVAL '1 hour', p.total_harga, 'tunai', 'lunas'
          FROM pesanan p WHERE p.kode_pesanan = 'FW-232' AND p.total_harga > 0;

        INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
        SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan + INTERVAL '2 hours', p.total_harga, 'transfer', 'lunas'
          FROM pesanan p WHERE p.kode_pesanan = 'FW-231' AND p.total_harga > 0;

        INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
        SELECT p.id_pengguna, p.id_pesanan, p.tanggal_pesan, p.total_harga, 'qris', 'lunas'
          FROM pesanan p WHERE p.kode_pesanan = 'FW-230' AND p.total_harga > 0;

        -- G. Absensi karyawan hari ini
        INSERT INTO absensi (id_pengguna, tanggal, jam_masuk, jam_pulang, status)
        SELECT id_pengguna, CURRENT_DATE, CURRENT_DATE + TIME '07:55:00', CURRENT_DATE + TIME '17:05:00', 'hadir'
          FROM pengguna WHERE no_telepon = '081234567801'
        ON CONFLICT (id_pengguna, tanggal) DO NOTHING;

        INSERT INTO absensi (id_pengguna, tanggal, jam_masuk, jam_pulang, status)
        SELECT id_pengguna, CURRENT_DATE, CURRENT_DATE + TIME '08:15:00', NULL, 'terlambat'
          FROM pengguna WHERE no_telepon = '081234567802'
        ON CONFLICT (id_pengguna, tanggal) DO NOTHING;

        -- H. Log aktifitas awal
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

    END IF;
END $$;
