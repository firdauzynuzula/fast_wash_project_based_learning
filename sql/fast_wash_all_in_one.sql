-- =====================================================================
-- FAST WASH - SKEMA DATABASE (PostgreSQL)
-- PBL Kelompok 5
--
-- Daftar isi
--   1. Tabel
--      1.1 role                     1.7 riwayat_status_pesanan
--      1.2 pengguna                 1.8 riwayat_transaksi
--      1.3 layanan                  1.9 sesi_login
--      1.4 grup_pesanan             1.10 reset_password
--      1.5 pesanan                  1.11 log_aktifitas
--      1.6 detail_pesanan
--   2. Indeks
--   3. Data awal
--
-- Catatan:
--   - Jalankan pada database kosong.
--   - Pelanggan, karyawan, dan pemilik berada di satu tabel (pengguna)
--     dan dibedakan oleh role.
--   - Absensi karyawan diturunkan dari sesi_login (tidak ada tabel absensi).
--   - Biaya tambahan (layanan cepat, antar jemput) dicatat sebagai
--     baris detail_pesanan.
--   - total_harga dan status_bayar dihitung aplikasi (PHP).
-- =====================================================================

BEGIN;

-- =====================================================================
-- 1. TABEL
-- =====================================================================

-- 1.1 role : master peran pengguna
CREATE TABLE role (
    id_role     SMALLINT     PRIMARY KEY,
    nama_role   VARCHAR(20)  NOT NULL UNIQUE,   -- pemilik | karyawan | pelanggan
    deskripsi   VARCHAR(100)
);

-- 1.2 pengguna : akun & profil semua pengguna
CREATE TABLE pengguna (
    id_pengguna             SERIAL       PRIMARY KEY,
    id_role                 SMALLINT     NOT NULL REFERENCES role (id_role),
    nama                    VARCHAR(100) NOT NULL,
    no_telepon              VARCHAR(20)  NOT NULL UNIQUE,   -- HP/WhatsApp, dipakai login
    email                   VARCHAR(100) UNIQUE,
    alamat                  TEXT,
    password_hash           VARCHAR(255),                   -- NULL = pelanggan walk-in
    is_active               BOOLEAN      NOT NULL DEFAULT TRUE,
    waktu_dibuat            TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_setuju_ketentuan  TIMESTAMP,
    CONSTRAINT chk_pengguna_password
        CHECK (id_role = 3 OR password_hash IS NOT NULL)    -- selain pelanggan wajib password
);

-- 1.3 layanan : katalog layanan utama & tambahan
CREATE TABLE layanan (
    id_layanan      SERIAL        PRIMARY KEY,
    nama_layanan    VARCHAR(100)  NOT NULL,
    deskripsi       VARCHAR(255),
    harga           NUMERIC(12,2) NOT NULL CHECK (harga >= 0),
    satuan          VARCHAR(30)   NOT NULL DEFAULT 'kg',
    durasi_jam      INTEGER       NOT NULL CHECK (durasi_jam >= 0),  -- layanan tambahan = 0
    is_active       BOOLEAN       NOT NULL DEFAULT TRUE              -- FALSE = disembunyikan
);

-- 1.4 grup_pesanan : satu transaksi dapat memiliki beberapa pesanan
CREATE TABLE grup_pesanan (
    id_grup_pesanan     SERIAL       PRIMARY KEY,
    id_pelanggan        INTEGER      NOT NULL REFERENCES pengguna (id_pengguna),
    tanggal_transaksi   TIMESTAMP    NOT NULL DEFAULT NOW()
);

COMMENT ON TABLE grup_pesanan IS 'Transaksi induk yang dapat memiliki beberapa subpesanan';

-- 1.5 pesanan : subpesanan laundry dalam satu grup transaksi
--     Kasir penerima = karyawan pada riwayat_status_pesanan berstatus 'diterima'
CREATE TABLE pesanan (
    id_pesanan          SERIAL        PRIMARY KEY,
    id_grup_pesanan     INTEGER       NOT NULL REFERENCES grup_pesanan (id_grup_pesanan),
    id_pelanggan        INTEGER       NOT NULL REFERENCES pengguna (id_pengguna),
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
        CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil')),
    CONSTRAINT chk_pesanan_status_bayar
        CHECK (status_bayar IN ('belum_lunas', 'sebagian', 'lunas'))
);

-- 1.6 detail_pesanan : rincian layanan dalam pesanan
CREATE TABLE detail_pesanan (
    id_detail_pesanan   SERIAL        PRIMARY KEY,
    id_pesanan          INTEGER       NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_layanan          INTEGER       NOT NULL REFERENCES layanan (id_layanan),
    qty                 NUMERIC(6,2)  NOT NULL CHECK (qty > 0),
    harga_satuan        NUMERIC(12,2) NOT NULL CHECK (harga_satuan >= 0),  -- snapshot harga
    subtotal            NUMERIC(12,2) GENERATED ALWAYS AS (ROUND(qty * harga_satuan, 2)) STORED,
    catatan             VARCHAR(255)
);

-- 1.7 riwayat_status_pesanan : log tahapan pengerjaan
CREATE TABLE riwayat_status_pesanan (
    id_riwayat_status_pesanan SERIAL    PRIMARY KEY,
    id_pesanan          INTEGER     NOT NULL REFERENCES pesanan (id_pesanan) ON DELETE CASCADE,
    id_karyawan         INTEGER     NOT NULL REFERENCES pengguna (id_pengguna),
    status              VARCHAR(30) NOT NULL,
    waktu               TIMESTAMP   NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_riwayat_status
        CHECK (status IN ('diterima', 'diproses', 'selesai', 'diambil'))
);

-- 1.8 riwayat_transaksi : pembayaran (hanya INSERT; koreksi lewat void)
CREATE TABLE riwayat_transaksi (
    id_transaksi        SERIAL        PRIMARY KEY,
    id_karyawan         INTEGER       REFERENCES pengguna (id_pengguna),
    id_pesanan          INTEGER       NOT NULL REFERENCES pesanan (id_pesanan),
    tanggal_bayar       TIMESTAMP     NOT NULL DEFAULT NOW(),
    jumlah_bayar        NUMERIC(12,2) NOT NULL CHECK (jumlah_bayar > 0),
    jenis_pembayaran    VARCHAR(20)   NOT NULL,
    status_transaksi    VARCHAR(20)   NOT NULL DEFAULT 'lunas',   -- belum_lunas = void
    CONSTRAINT chk_transaksi_jenis
        CHECK (jenis_pembayaran IN ('tunai', 'qris', 'transfer')),
    CONSTRAINT chk_transaksi_status
        CHECK (status_transaksi IN ('lunas', 'belum_lunas'))
);

-- 1.9 sesi_login : sesi login, juga dasar absensi otomatis karyawan
CREATE TABLE sesi_login (
    id_sesion           SERIAL       PRIMARY KEY,
    id_pengguna         INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_login         TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_logout        TIMESTAMP,
    waktu_kadaluarsa    TIMESTAMP    NOT NULL,
    ingat_saya          BOOLEAN      NOT NULL DEFAULT FALSE,
    CONSTRAINT chk_sesi_waktu CHECK (waktu_kadaluarsa > waktu_login)
);

-- 1.10 reset_password : token reset kata sandi
CREATE TABLE reset_password (
    id_reset_password   SERIAL       PRIMARY KEY,
    id_pengguna         INTEGER      NOT NULL REFERENCES pengguna (id_pengguna) ON DELETE CASCADE,
    token_hash          VARCHAR(255) NOT NULL,
    waktu_dibuat        TIMESTAMP    NOT NULL DEFAULT NOW(),
    waktu_kadaluarsa    TIMESTAMP    NOT NULL,
    waktu_dipakai       TIMESTAMP,
    CONSTRAINT chk_reset_waktu CHECK (waktu_kadaluarsa > waktu_dibuat)
);

-- 1.11 log_aktifitas : audit trail (hanya INSERT)
CREATE TABLE log_aktifitas (
    id_log          SERIAL       PRIMARY KEY,
    id_pengguna     INTEGER      NOT NULL REFERENCES pengguna (id_pengguna),
    id_pesanan      INTEGER      REFERENCES pesanan (id_pesanan),   -- opsional
    waktu           TIMESTAMP    NOT NULL DEFAULT NOW(),
    kategori        VARCHAR(50)  NOT NULL DEFAULT 'Operasional',
    aksi            VARCHAR(50)  NOT NULL,
    deskripsi       TEXT         NOT NULL,
    ip_address      VARCHAR(45)  NOT NULL DEFAULT '127.0.0.1'
);


-- =====================================================================
-- 2. INDEKS
-- =====================================================================

-- layanan: nama aktif harus unik (tidak peka huruf besar/kecil)
CREATE UNIQUE INDEX uq_layanan_nama_aktif
    ON layanan (LOWER(TRIM(nama_layanan))) WHERE is_active;

-- pengguna
CREATE INDEX idx_pengguna_role            ON pengguna (id_role);
CREATE INDEX idx_pengguna_waktu_dibuat    ON pengguna (waktu_dibuat);

-- autentikasi
CREATE INDEX idx_sesi_login_pengguna      ON sesi_login (id_pengguna);
CREATE INDEX idx_sesi_login_waktu         ON sesi_login (waktu_login);
CREATE INDEX idx_reset_password_pengguna  ON reset_password (id_pengguna);

-- pesanan & detail
CREATE INDEX idx_pesanan_grup             ON pesanan (id_grup_pesanan);
CREATE INDEX idx_pesanan_pelanggan        ON pesanan (id_pelanggan);
CREATE INDEX idx_pesanan_status           ON pesanan (status);
CREATE INDEX idx_pesanan_status_bayar     ON pesanan (status_bayar);
CREATE INDEX idx_pesanan_token_nota       ON pesanan (token_nota);
CREATE INDEX idx_pesanan_tanggal_pesan    ON pesanan (tanggal_pesan);
CREATE INDEX idx_detail_pesanan_pesanan   ON detail_pesanan (id_pesanan);
CREATE INDEX idx_detail_pesanan_layanan   ON detail_pesanan (id_layanan);

-- riwayat
CREATE INDEX idx_riwayat_status_pesanan   ON riwayat_status_pesanan (id_pesanan);
CREATE INDEX idx_transaksi_pesanan        ON riwayat_transaksi (id_pesanan);
CREATE INDEX idx_transaksi_tanggal_bayar  ON riwayat_transaksi (tanggal_bayar);

-- log aktifitas
CREATE INDEX idx_log_waktu                ON log_aktifitas (waktu DESC);
CREATE INDEX idx_log_pengguna             ON log_aktifitas (id_pengguna);
CREATE INDEX idx_log_pesanan              ON log_aktifitas (id_pesanan);
CREATE INDEX idx_log_kategori             ON log_aktifitas (kategori);
CREATE INDEX idx_log_aksi                 ON log_aktifitas (aksi);


-- =====================================================================
-- 3. DATA AWAL
-- Password default semua akun: password123
-- =====================================================================

-- 3.1 role
INSERT INTO role (id_role, nama_role, deskripsi) VALUES
    (1, 'pemilik',   'Pemilik usaha laundry (Owner)'),
    (2, 'karyawan',  'Karyawan operasional / kasir'),
    (3, 'pelanggan', 'Pelanggan laundry');

-- 3.2 layanan (utama + tambahan)
INSERT INTO layanan (nama_layanan, deskripsi, harga, satuan, durasi_jam) VALUES
    ('Cuci + Setrika', 'Pakaian dicuci dan disetrika rapi',  15000.00, 'kg',    48),
    ('Cuci Kering',    'Pakaian dicuci dan dikeringkan',     12000.00, 'kg',    24),
    ('Setrika',        'Pakaian disetrika hingga rapi',       8000.00, 'kg',    24),
    ('Layanan Cepat',  'Tambahan biaya pengerjaan 6 jam',    10000.00, 'paket',  0),
    ('Antar Jemput',   'Tambahan biaya antar jemput cucian',  5000.00, 'paket',  0);

-- 3.3 pengguna (punya_akun = false -> pelanggan walk-in tanpa password)
INSERT INTO pengguna (id_role, nama, no_telepon, email, password_hash, waktu_dibuat)
SELECT r.id_role, v.nama, v.no_telepon, v.email,
       CASE WHEN v.punya_akun
            THEN '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6' END,
       v.dibuat
  FROM (VALUES
        ('pemilik',   'Fassy (Areta Neila Putri)',  '081234567800', 'fastwash@gmail.com',    true,  NOW()),
        ('karyawan',  'Reva Rosalina',              '081234567801', 'reva@fastwash.com',     true,  NOW()),
        ('karyawan',  'Firdauzy Nuzula Pramadhani', '081234567802', 'firdauzy@fastwash.com', true,  NOW()),
        ('karyawan',  'Muhammad Nayaka Alfarezel',  '081234567803', 'nayaka@fastwash.com',   true,  NOW()),
        ('pelanggan', 'Alyssa Naura',               '081234567890', 'alyssa@gmail.com',      true,  NOW() - INTERVAL '15 days'),
        ('pelanggan', 'Sarah Amanda',               '081234567811', NULL,                    false, NOW() - INTERVAL '10 days'),
        ('pelanggan', 'Nadya Alya',                 '081234567812', NULL,                    false, NOW() - INTERVAL '7 days'),
        ('pelanggan', 'Areta Neila',                '081234567813', NULL,                    false, NOW() - INTERVAL '5 days'),
        ('pelanggan', 'Ayusha Marella',             '081234567814', NULL,                    false, NOW() - INTERVAL '4 days'),
        ('pelanggan', 'Lucky Satria Utama',         '081234567815', NULL,                    false, NOW() - INTERVAL '2 days'),
        ('pelanggan', 'Muhammad Nayaka',            '081234567816', NULL,                    false, NOW() - INTERVAL '1 day'),
        ('pelanggan', 'dalta-Nadin',                '081259745399', NULL,                    false, NOW())
       ) AS v(role, nama, no_telepon, email, punya_akun, dibuat)
  JOIN role r ON r.nama_role = v.role;

-- 3.4 grup transaksi dan subpesanan
INSERT INTO grup_pesanan (id_pelanggan, tanggal_transaksi)
SELECT DISTINCT pl.id_pengguna, v.tanggal_pesan
  FROM (VALUES
        ('#FW24043', '081234567890', NOW() - INTERVAL '2 days'),
        ('FW-234',   '081234567813', NOW() - INTERVAL '1 day'),
        ('FW-233',   '081234567814', NOW() - INTERVAL '18 hours'),
        ('FW-232',   '081234567811', NOW() - INTERVAL '20 hours'),
        ('FW-231',   '081234567815', NOW() - INTERVAL '3 days'),
        ('FW-230',   '081234567816', NOW() - INTERVAL '4 days'),
        ('FW-229A',  '081234567890', NOW() - INTERVAL '7 hours'),
        ('FW-229B',  '081234567890', NOW() - INTERVAL '7 hours')
       ) AS v(kode, no_telepon, tanggal_pesan)
  JOIN pengguna pl ON pl.no_telepon = v.no_telepon;

-- 3.5 pesanan
INSERT INTO pesanan (id_grup_pesanan, id_pelanggan, kode_pesanan, tanggal_pesan,
                     estimasi_selesai, waktu_selesai, status, catatan)
SELECT gp.id_grup_pesanan, pl.id_pengguna, v.kode, v.tanggal_pesan,
       v.estimasi, v.selesai, v.status, v.catatan
  FROM (VALUES
        ('#FW24043', '081234567890', NOW() - INTERVAL '2 days',   NOW() + INTERVAL '1 day',    NOW() - INTERVAL '4 hours', 'selesai',   'Pakaian katun & kemeja kerja, pisahkan kerah'),
        ('FW-234',   '081234567813', NOW() - INTERVAL '1 day',    NOW() + INTERVAL '1 day',    NULL,                       'diproses',  'Gamis & jilbab lembut'),
        ('FW-233',   '081234567814', NOW() - INTERVAL '18 hours', NOW() + INTERVAL '12 hours', NULL,                       'diproses',  'Celana bahan'),
        ('FW-232',   '081234567811', NOW() - INTERVAL '20 hours', NOW() + INTERVAL '10 hours', NULL,                       'diproses',  'Selimut tebal'),
        ('FW-231',   '081234567815', NOW() - INTERVAL '3 days',   NOW() - INTERVAL '1 day',    NOW() - INTERVAL '1 day',   'diambil',   'Layanan cepat 6 jam'),
        ('FW-230',   '081234567816', NOW() - INTERVAL '4 days',   NOW() - INTERVAL '2 days',   NOW() - INTERVAL '2 days',  'diambil',   'Jaket hoodie'),
        ('FW-229A',  '081234567890', NOW() - INTERVAL '7 hours',  NOW() + INTERVAL '17 hours', NULL,                       'diproses',  'Pesanan reguler dalam transaksi yang sama'),
        ('FW-229B',  '081234567890', NOW() - INTERVAL '7 hours',  NOW() - INTERVAL '1 hour',   NOW() - INTERVAL '1 hour',  'selesai',   'Pesanan kilat dalam transaksi yang sama')
       ) AS v(kode, telp_pelanggan, tanggal_pesan, estimasi, selesai, status, catatan)
       JOIN pengguna pl ON pl.no_telepon = v.telp_pelanggan
       JOIN grup_pesanan gp
         ON gp.id_pelanggan = pl.id_pengguna
        AND gp.tanggal_transaksi = v.tanggal_pesan;

-- 3.6 detail_pesanan (harga_satuan dari katalog layanan)
INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
SELECT p.id_pesanan, l.id_layanan, v.qty, l.harga, v.catatan
  FROM (VALUES
        ('#FW24043', 'Cuci + Setrika', 4.0, 'Pewangi Ocean Fresh'),
        ('FW-234',   'Cuci Kering',    3.0, 'Bahan halus'),
        ('FW-233',   'Setrika',        5.0, 'Pewangi Lavender'),
        ('FW-232',   'Cuci + Setrika', 3.5, 'Standar'),
        ('FW-231',   'Cuci + Setrika', 5.0, 'Express 6 Jam'),
        ('FW-231',   'Layanan Cepat',  1.0, 'Layanan cepat 6 jam'),
        ('FW-230',   'Cuci Kering',    2.5, 'Kemasan plastik dobel'),
        ('FW-229A',  'Cuci Kering',    2.0, 'Pesanan reguler'),
        ('FW-229B',  'Cuci + Setrika', 1.0, 'Pesanan kilat'),
        ('FW-229B',  'Layanan Cepat',  1.0, 'Layanan cepat 6 jam')
       ) AS v(kode, layanan, qty, catatan)
  JOIN pesanan p ON p.kode_pesanan = v.kode
  JOIN layanan l ON l.nama_layanan = v.layanan;

-- total_harga pesanan = jumlah subtotal detail
UPDATE pesanan p
   SET total_harga = COALESCE(
         (SELECT SUM(d.subtotal) FROM detail_pesanan d WHERE d.id_pesanan = p.id_pesanan), 0);

-- 3.7 riwayat_status_pesanan
--     Setiap pesanan mencatat semua tahap yang sudah dilewati.
--     Baris 'diterima' = kasir penerima (Reva Rosalina).
WITH tahap (status, urut, jam) AS (
    VALUES ('diterima', 1, 0), ('diproses', 2, 1),
           ('selesai', 3, 12), ('diambil', 4, 24)
)
INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
SELECT p.id_pesanan, kr.id_pengguna, t.status,
       p.tanggal_pesan + MAKE_INTERVAL(hours => t.jam)
  FROM pesanan p
  JOIN tahap sekarang ON sekarang.status = p.status
  JOIN tahap t        ON t.urut <= sekarang.urut
  JOIN pengguna kr    ON kr.no_telepon = '081234567801';

-- 3.8 riwayat_transaksi (jumlah bayar = total_harga pesanan)
INSERT INTO riwayat_transaksi (id_karyawan, id_pesanan, tanggal_bayar,
                               jumlah_bayar, jenis_pembayaran, status_transaksi)
SELECT kr.id_pengguna, p.id_pesanan, p.tanggal_pesan + v.selang,
       p.total_harga, v.jenis, 'lunas'
  FROM (VALUES
        ('#FW24043', 'qris',     INTERVAL '0 hours'),
        ('FW-232',   'tunai',    INTERVAL '1 hour'),
        ('FW-231',   'transfer', INTERVAL '2 hours'),
        ('FW-230',   'qris',     INTERVAL '0 hours'),
        ('FW-229B',  'qris',     INTERVAL '1 hour')
       ) AS v(kode, jenis, selang)
  JOIN pesanan p   ON p.kode_pesanan = v.kode
  JOIN pengguna kr ON kr.no_telepon = '081234567801';

-- status_bayar pesanan dari total transaksi berstatus lunas
UPDATE pesanan p
   SET status_bayar = CASE
         WHEN p.total_harga > 0 AND s.bayar >= p.total_harga THEN 'lunas'
         WHEN s.bayar > 0                                    THEN 'sebagian'
         ELSE 'belum_lunas' END
  FROM (SELECT p2.id_pesanan, COALESCE(SUM(t.jumlah_bayar), 0) AS bayar
          FROM pesanan p2
          LEFT JOIN riwayat_transaksi t
                 ON t.id_pesanan = p2.id_pesanan AND t.status_transaksi = 'lunas'
         GROUP BY p2.id_pesanan) s
 WHERE s.id_pesanan = p.id_pesanan;

-- 3.9 sesi_login (dasar absensi otomatis karyawan hari ini)
INSERT INTO sesi_login (id_pengguna, token_hash, waktu_login, waktu_logout, waktu_kadaluarsa)
SELECT u.id_pengguna, v.token, CURRENT_DATE + v.masuk, CURRENT_DATE + v.pulang,
       CURRENT_DATE + INTERVAL '1 day'
  FROM (VALUES
        ('081234567801', 'seed-token-reva',     TIME '07:55', TIME '17:05'),
        ('081234567802', 'seed-token-firdauzy', TIME '08:15', NULL::TIME)
       ) AS v(telp, token, masuk, pulang)
  JOIN pengguna u ON u.no_telepon = v.telp;

-- 3.10 log_aktifitas
INSERT INTO log_aktifitas (id_pengguna, id_pesanan, waktu, kategori, aksi, deskripsi)
SELECT u.id_pengguna, p.id_pesanan, v.waktu, v.kategori, v.aksi,
       v.deskripsi || ' ' || p.kode_pesanan || v.akhiran
  FROM (VALUES
        (NOW() - INTERVAL '2 days', 'Status Pesanan', 'BUAT_PESANAN', 'Pesanan baru',                     ' dibuat oleh petugas'),
        (NOW(),                     'Transaksi',      'PEMBAYARAN',   'Pembayaran QRIS lunas untuk nota', '')
       ) AS v(waktu, kategori, aksi, deskripsi, akhiran)
  JOIN pengguna u ON u.email = 'reva@fastwash.com'
  JOIN pesanan  p ON p.kode_pesanan = '#FW24043';

COMMIT;