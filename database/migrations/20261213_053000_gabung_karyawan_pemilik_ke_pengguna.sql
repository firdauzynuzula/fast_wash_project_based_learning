-- =====================================================================
-- FAST WASH MIGRATION: gabung_karyawan_pemilik_ke_pengguna
-- Dibuat pada: 2026-12-13 05:30:00
-- Deskripsi: Tahap 4 revisi skema - menggabungkan tabel karyawan dan
-- pemilik ke dalam tabel pengguna, memetakan ulang & mengganti seluruh
-- FK id_karyawan -> id_pengguna (pesanan, riwayat_status_pesanan,
-- riwayat_transaksi, absensi), memperbarui trigger & view, serta
-- menghapus tabel karyawan dan pemilik.
-- =====================================================================

-- 1. Hapus view yang bergantung pada tabel karyawan/pemilik & kolom lama
DROP VIEW IF EXISTS v_login_identitas CASCADE;
DROP VIEW IF EXISTS v_log_aktifitas CASCADE;
DROP VIEW IF EXISTS v_nota_header CASCADE;
DROP VIEW IF EXISTS v_laporan_absensi CASCADE;

-- 2. Tambah kolom identitas nama & no_telepon ke tabel pengguna
ALTER TABLE pengguna ADD COLUMN IF NOT EXISTS nama VARCHAR(100);
ALTER TABLE pengguna ADD COLUMN IF NOT EXISTS no_telepon VARCHAR(20);

-- 3. Backfill data nama, no_telepon, email, dan status aktif dari pemilik & karyawan
UPDATE pengguna u
   SET nama       = o.nama,
       no_telepon = o.no_telepon,
       email      = COALESCE(NULLIF(TRIM(u.email), ''), o.email)
  FROM pemilik o
 WHERE u.id_pemilik = o.id_pemilik;

UPDATE pengguna u
   SET nama       = k.nama,
       no_telepon = k.no_telepon,
       is_active  = (u.is_active AND k.status_aktif)
  FROM karyawan k
 WHERE u.id_karyawan = k.id_karyawan;

-- 4. Buat baris pengguna untuk pemilik/karyawan lama yang belum memiliki akun login
INSERT INTO pengguna (id_pemilik, nama, no_telepon, email, password_hash, role, is_active, waktu_dibuat)
SELECT DISTINCT ON (LOWER(COALESCE(NULLIF(TRIM(o.email), ''), 'pemilik' || o.id_pemilik || '@fastwash.com')))
       o.id_pemilik,
       o.nama,
       o.no_telepon,
       COALESCE(NULLIF(TRIM(o.email), ''), 'pemilik' || o.id_pemilik || '@fastwash.com') AS email_fix,
       '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6',
       'pemilik',
       TRUE,
       NOW()
  FROM pemilik o
 WHERE NOT EXISTS (SELECT 1 FROM pengguna u WHERE u.id_pemilik = o.id_pemilik)
   AND NOT EXISTS (
       SELECT 1
         FROM pengguna u
        WHERE LOWER(TRIM(u.email)) = LOWER(COALESCE(NULLIF(TRIM(o.email), ''), 'pemilik' || o.id_pemilik || '@fastwash.com'))
   )
 ORDER BY LOWER(COALESCE(NULLIF(TRIM(o.email), ''), 'pemilik' || o.id_pemilik || '@fastwash.com')), o.id_pemilik ASC;

INSERT INTO pengguna (id_karyawan, nama, no_telepon, email, password_hash, role, is_active, waktu_dibuat)
SELECT k.id_karyawan,
       k.nama,
       k.no_telepon,
       'karyawan' || k.id_karyawan || '@fastwash.com',
       '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6',
       'karyawan',
       k.status_aktif,
       NOW()
  FROM karyawan k
 WHERE NOT EXISTS (SELECT 1 FROM pengguna u WHERE u.id_karyawan = k.id_karyawan)
 ON CONFLICT (email) DO NOTHING;

-- 5. Bersihkan akun pengguna lama ber-role 'pelanggan' (jika ada dari seed lama)
DO $$
DECLARE
    v_fallback_owner INTEGER;
BEGIN
    SELECT id_pengguna INTO v_fallback_owner
      FROM pengguna
     WHERE role = 'pemilik'
     ORDER BY id_pengguna ASC
     LIMIT 1;

    IF EXISTS (
        SELECT 1
          FROM log_aktifitas l
          JOIN pengguna u ON u.id_pengguna = l.id_pengguna
         WHERE u.role = 'pelanggan'
    ) THEN
        IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_log_blokir_ubah') THEN
            ALTER TABLE log_aktifitas DISABLE TRIGGER trg_log_blokir_ubah;
        END IF;

        IF v_fallback_owner IS NOT NULL THEN
            UPDATE log_aktifitas l
               SET id_pengguna = v_fallback_owner
              FROM pengguna u
             WHERE u.id_pengguna = l.id_pengguna
               AND u.role = 'pelanggan';
        ELSE
            DELETE FROM log_aktifitas l
             USING pengguna u
             WHERE u.id_pengguna = l.id_pengguna
               AND u.role = 'pelanggan';
        END IF;

        IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_log_blokir_ubah') THEN
            ALTER TABLE log_aktifitas ENABLE TRIGGER trg_log_blokir_ubah;
        END IF;
    END IF;
END $$;

DELETE FROM pengguna WHERE role = 'pelanggan';

-- 6. Lepas seluruh FK lama yang merujuk ke tabel karyawan secara dinamis
DO $$
DECLARE
    r RECORD;
BEGIN
    FOR r IN
        SELECT c.conname, c.conrelid::regclass AS tbl
          FROM pg_constraint c
         WHERE c.contype = 'f'
           AND c.confrelid = 'karyawan'::regclass
    LOOP
        EXECUTE format('ALTER TABLE %s DROP CONSTRAINT %I', r.tbl, r.conname);
    END LOOP;
END $$;

ALTER TABLE absensi DROP CONSTRAINT IF EXISTS uq_absensi_karyawan_tanggal;
DROP INDEX IF EXISTS idx_pesanan_karyawan;

-- 7. Nonaktifkan sementara trigger terkait selama remapping ID karyawan -> id_pengguna
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_pesanan_hitung') THEN
        ALTER TABLE pesanan DISABLE TRIGGER trg_pesanan_hitung;
    END IF;
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_transaksi_jaga') THEN
        ALTER TABLE riwayat_transaksi DISABLE TRIGGER trg_transaksi_jaga;
    END IF;
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_transaksi_sinkron_bayar') THEN
        ALTER TABLE riwayat_transaksi DISABLE TRIGGER trg_transaksi_sinkron_bayar;
    END IF;
END $$;

-- 8. Remapping nilai id_karyawan lama ke id_pengguna yang sesuai
UPDATE pesanan p
   SET id_karyawan = u.id_pengguna
  FROM pengguna u
 WHERE u.id_karyawan = p.id_karyawan;

UPDATE riwayat_status_pesanan rsp
   SET id_karyawan = u.id_pengguna
  FROM pengguna u
 WHERE u.id_karyawan = rsp.id_karyawan;

UPDATE riwayat_transaksi rt
   SET id_karyawan = u.id_pengguna
  FROM pengguna u
 WHERE u.id_karyawan = rt.id_karyawan;

UPDATE absensi a
   SET id_karyawan = u.id_pengguna
  FROM pengguna u
 WHERE u.id_karyawan = a.id_karyawan;

-- 9. Rename kolom FK id_karyawan -> id_pengguna pada 4 tabel
ALTER TABLE pesanan                RENAME COLUMN id_karyawan TO id_pengguna;
ALTER TABLE riwayat_status_pesanan RENAME COLUMN id_karyawan TO id_pengguna;
ALTER TABLE riwayat_transaksi      RENAME COLUMN id_karyawan TO id_pengguna;
ALTER TABLE absensi                RENAME COLUMN id_karyawan TO id_pengguna;

-- 10. Pasang kembali FK baru ke pengguna(id_pengguna), indeks, dan unique constraint
ALTER TABLE pesanan
    ADD CONSTRAINT fk_pesanan_pengguna
        FOREIGN KEY (id_pengguna) REFERENCES pengguna (id_pengguna);

ALTER TABLE riwayat_status_pesanan
    ADD CONSTRAINT fk_riwayat_status_pengguna
        FOREIGN KEY (id_pengguna) REFERENCES pengguna (id_pengguna);

ALTER TABLE riwayat_transaksi
    ADD CONSTRAINT fk_riwayat_transaksi_pengguna
        FOREIGN KEY (id_pengguna) REFERENCES pengguna (id_pengguna);

ALTER TABLE absensi
    ADD CONSTRAINT fk_absensi_pengguna
        FOREIGN KEY (id_pengguna) REFERENCES pengguna (id_pengguna);

ALTER TABLE absensi
    ADD CONSTRAINT uq_absensi_pengguna_tanggal UNIQUE (id_pengguna, tanggal);

CREATE INDEX IF NOT EXISTS idx_pesanan_pengguna ON pesanan (id_pengguna);

-- 11. Perbarui fungsi trigger fn_jaga_transaksi agar memakai id_pengguna & aktifkan kembali trigger
CREATE OR REPLACE FUNCTION fn_jaga_transaksi() RETURNS TRIGGER AS $$
BEGIN
    IF (NEW.id_pesanan, NEW.id_pengguna, NEW.tanggal_bayar, NEW.jumlah_bayar, NEW.jenis_pembayaran)
       IS DISTINCT FROM
       (OLD.id_pesanan, OLD.id_pengguna, OLD.tanggal_bayar, OLD.jumlah_bayar, OLD.jenis_pembayaran) THEN
        RAISE EXCEPTION 'Data transaksi pembayaran tidak boleh diubah langsung demi integritas pembukuan kas.';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_pesanan_hitung') THEN
        ALTER TABLE pesanan ENABLE TRIGGER trg_pesanan_hitung;
    END IF;
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_transaksi_jaga') THEN
        ALTER TABLE riwayat_transaksi ENABLE TRIGGER trg_transaksi_jaga;
    END IF;
    IF EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'trg_transaksi_sinkron_bayar') THEN
        ALTER TABLE riwayat_transaksi ENABLE TRIGGER trg_transaksi_sinkron_bayar;
    END IF;
END $$;

-- 12. Finalisasi struktur tabel pengguna & hapus tabel karyawan serta pemilik
ALTER TABLE pengguna DROP CONSTRAINT IF EXISTS chk_pengguna_identitas;
ALTER TABLE pengguna DROP CONSTRAINT IF EXISTS chk_pengguna_role;

ALTER TABLE pengguna DROP COLUMN IF EXISTS id_pelanggan;
ALTER TABLE pengguna DROP COLUMN IF EXISTS id_pemilik;
ALTER TABLE pengguna DROP COLUMN IF EXISTS id_karyawan;

UPDATE pengguna
   SET nama       = COALESCE(NULLIF(TRIM(nama), ''), 'Pengguna ' || id_pengguna),
       no_telepon = COALESCE(NULLIF(TRIM(no_telepon), ''), '08000000' || id_pengguna),
       email      = COALESCE(NULLIF(TRIM(email), ''), 'user' || id_pengguna || '@fastwash.com');

ALTER TABLE pengguna ALTER COLUMN nama SET NOT NULL;
ALTER TABLE pengguna ALTER COLUMN no_telepon SET NOT NULL;
ALTER TABLE pengguna ALTER COLUMN email SET NOT NULL;

ALTER TABLE pengguna
    ADD CONSTRAINT uq_pengguna_no_telepon UNIQUE (no_telepon);

ALTER TABLE pengguna
    ADD CONSTRAINT chk_pengguna_role
        CHECK (role IN ('pemilik', 'karyawan'));

DROP TABLE IF EXISTS karyawan;
DROP TABLE IF EXISTS pemilik;

-- 13. Buat ulang 4 view antarmuka yang kini langsung merujuk ke pengguna
CREATE OR REPLACE VIEW v_login_identitas AS
SELECT u.id_pengguna,
       u.email,
       u.no_telepon,
       u.password_hash,
       u.role,
       u.is_active,
       u.nama
  FROM pengguna u;

CREATE OR REPLACE VIEW v_log_aktifitas AS
SELECT l.id_log,
       l.waktu,
       COALESCE(u.nama, 'Sistem') AS nama_pengguna,
       u.role,
       l.kategori,
       l.aksi,
       l.deskripsi,
       l.ip_address
  FROM log_aktifitas l
  JOIN pengguna u ON u.id_pengguna = l.id_pengguna
 ORDER BY l.waktu DESC;

CREATE OR REPLACE VIEW v_nota_header AS
SELECT p.id_pesanan,
       p.kode_pesanan,
       p.tanggal_pesan   AS tanggal_masuk,
       p.estimasi_selesai,
       p.waktu_selesai,
       pl.nama           AS nama_pelanggan,
       pl.no_telepon     AS no_whatsapp_pelanggan,
       u.nama            AS kasir,
       p.total_harga,
       p.status          AS status_cucian,
       p.status_bayar,
       p.catatan,
       t.jenis_pembayaran AS metode_pembayaran,
       t.tanggal_bayar,
       p.token_nota
  FROM pesanan p
  JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
  JOIN pengguna u   ON u.id_pengguna   = p.id_pengguna
  LEFT JOIN LATERAL (
        SELECT jenis_pembayaran, tanggal_bayar
          FROM riwayat_transaksi x
         WHERE x.id_pesanan = p.id_pesanan AND x.status_transaksi = 'lunas'
         ORDER BY x.tanggal_bayar DESC, x.id_transaksi DESC
         LIMIT 1) t ON TRUE;

CREATE OR REPLACE VIEW v_laporan_absensi AS
SELECT a.id_absensi,
       a.tanggal,
       u.nama            AS nama_karyawan,
       a.jam_masuk,
       a.jam_pulang,
       a.status
  FROM absensi a
  JOIN pengguna u ON u.id_pengguna = a.id_pengguna
 ORDER BY a.tanggal DESC, u.nama;
