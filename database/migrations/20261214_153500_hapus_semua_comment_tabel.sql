-- =====================================================================
-- FAST WASH MIGRATION: hapus_semua_comment_tabel
-- Dibuat pada: 2026-12-14 15:35:00
-- Deskripsi: Menghapus seluruh metadata COMMENT pada tabel, kolom,
-- dan constraint di skema public PostgreSQL.
-- =====================================================================

DO $$
DECLARE
    r RECORD;
BEGIN
    -- 1. Hapus semua COMMENT ON TABLE pada skema public
    FOR r IN
        SELECT c.relname
          FROM pg_class c
          JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public'
           AND c.relkind = 'r'
           AND obj_description(c.oid, 'pg_class') IS NOT NULL
    LOOP
        EXECUTE format('COMMENT ON TABLE %I.%I IS NULL', 'public', r.relname);
    END LOOP;

    -- 2. Hapus semua COMMENT ON COLUMN pada skema public
    FOR r IN
        SELECT c.relname, a.attname
          FROM pg_attribute a
          JOIN pg_class c ON c.oid = a.attrelid
          JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public'
           AND c.relkind = 'r'
           AND a.attnum > 0
           AND NOT a.attisdropped
           AND col_description(c.oid, a.attnum) IS NOT NULL
    LOOP
        EXECUTE format('COMMENT ON COLUMN %I.%I.%I IS NULL', 'public', r.relname, r.attname);
    END LOOP;

    -- 3. Hapus semua COMMENT ON CONSTRAINT pada skema public
    FOR r IN
        SELECT c.relname, con.conname
          FROM pg_constraint con
          JOIN pg_class c ON c.oid = con.conrelid
          JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public'
           AND c.relkind = 'r'
           AND obj_description(con.oid, 'pg_constraint') IS NOT NULL
    LOOP
        EXECUTE format('COMMENT ON CONSTRAINT %I ON %I.%I IS NULL', r.conname, 'public', r.relname);
    END LOOP;
END $$;
