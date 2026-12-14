<?php
/**
 * Fast Wash - Modul Log Aktivitas: Lapisan Model
 * Mengelola seluruh kueri PostgreSQL PDO pada view v_log_aktifitas dan tabel log_aktifitas.
 */

if (!defined('LOG_TIMEZONE_SET')) {
    date_default_timezone_set('Asia/Jakarta');
    define('LOG_TIMEZONE_SET', true);
}

/**
 * Membangun klausa WHERE dinamis dan parameter binding dari filter pencarian.
 *
 * @param array{q?: string, role?: string, kategori?: string} $filter
 * @return array{where: string, params: array<string, mixed>}
 */
function _log_activity_build_filter_sql(array $filter): array
{
    $conditions = [];
    $params     = [];

    $q        = trim((string) ($filter['q'] ?? ''));
    $role     = strtolower(trim((string) ($filter['role'] ?? '')));
    $kategori = trim((string) ($filter['kategori'] ?? ''));

    if ($role !== '' && in_array($role, ['pemilik', 'karyawan'], true)) {
        $conditions[]    = 'LOWER(role) = :role';
        $params[':role'] = $role;
    }

    if ($kategori !== '') {
        $conditions[]        = 'LOWER(kategori) = LOWER(:kategori)';
        $params[':kategori'] = $kategori;
    }

    if ($q !== '') {
        $conditions[] = '(deskripsi ILIKE :q OR nama_pengguna ILIKE :q OR ip_address ILIKE :q OR aksi ILIKE :q OR kategori ILIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }

    $where = count($conditions) > 0 ? ('WHERE ' . implode(' AND ', $conditions)) : '';

    return [
        'where'  => $where,
        'params' => $params,
    ];
}

/**
 * Menghasilkan 2 huruf inisial kapital dari nama pengguna.
 */
function _log_activity_inisial(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama));
    if (!$parts || $parts[0] === '') {
        return 'FW';
    }
    if (count($parts) === 1) {
        return strtoupper(mb_substr($parts[0], 0, 2));
    }
    return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
}

/**
 * Memformat satu baris hasil kueri v_log_aktifitas untuk kebutuhan tampilan UI.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function log_activity_format_row(array $row): array
{
    $ts = strtotime((string) ($row['waktu'] ?? 'now')) ?: time();

    $kodePesanan = null;
    if (preg_match('/#FW[0-9]+(?:-[0-9]+)?/i', (string) ($row['deskripsi'] ?? ''), $m)) {
        $kodePesanan = strtoupper($m[0]);
    }

    return [
        'id_log'        => (int) ($row['id_log'] ?? 0),
        'waktu'         => (string) ($row['waktu'] ?? ''),
        'tanggal'       => date('d M Y', $ts),
        'jam'           => date('H.i', $ts) . ' WIB',
        'nama_pengguna' => (string) ($row['nama_pengguna'] ?? 'Sistem'),
        'inisial'       => _log_activity_inisial((string) ($row['nama_pengguna'] ?? 'FW')),
        'role'          => strtolower((string) ($row['role'] ?? 'karyawan')),
        'kategori'      => (string) ($row['kategori'] ?? 'Operasional'),
        'aksi'          => (string) ($row['aksi'] ?? ''),
        'deskripsi'     => (string) ($row['deskripsi'] ?? ''),
        'kode_pesanan'  => $kodePesanan,
        'ip_address'    => (string) ($row['ip_address'] ?? '127.0.0.1'),
    ];
}

/**
 * CTE dasar untuk menyaring entri log duplikat berulang secara berturut-turut.
 */
function _log_activity_dedup_cte(): string
{
    return "WITH log_terurut AS (
                SELECT id_log, waktu, nama_pengguna, role, kategori, aksi, deskripsi, ip_address,
                       LAG(nama_pengguna) OVER (ORDER BY waktu DESC, id_log DESC) AS prev_nama,
                       LAG(kategori)      OVER (ORDER BY waktu DESC, id_log DESC) AS prev_kategori,
                       LAG(aksi)          OVER (ORDER BY waktu DESC, id_log DESC) AS prev_aksi,
                       LAG(deskripsi)     OVER (ORDER BY waktu DESC, id_log DESC) AS prev_deskripsi
                  FROM v_log_aktifitas
            ),
            log_dedup AS (
                SELECT id_log, waktu, nama_pengguna, role, kategori, aksi, deskripsi, ip_address
                  FROM log_terurut
                 WHERE nama_pengguna IS DISTINCT FROM prev_nama
                    OR kategori      IS DISTINCT FROM prev_kategori
                    OR aksi          IS DISTINCT FROM prev_aksi
                    OR deskripsi     IS DISTINCT FROM prev_deskripsi
            )";
}

/**
 * Menghitung total rekaman log sesuai filter (tanpa duplikat berulang).
 */
function log_activity_hitung_total(PDO $pdo, array $filter): int
{
    $built = _log_activity_build_filter_sql($filter);
    $cte   = _log_activity_dedup_cte();
    $sql   = "{$cte} SELECT COUNT(*) FROM log_dedup {$built['where']}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($built['params']);

    return (int) $stmt->fetchColumn();
}

/**
 * Mengambil daftar log aktivitas terpaginasi dari v_log_aktifitas (tanpa duplikat berulang).
 *
 * @return array<int, array<string, mixed>>
 */
function log_activity_ambil_daftar(PDO $pdo, array $filter, int $limit, int $offset): array
{
    $built = _log_activity_build_filter_sql($filter);
    $cte   = _log_activity_dedup_cte();
    $sql   = "{$cte}
              SELECT id_log, waktu, nama_pengguna, role, kategori, aksi, deskripsi, ip_address
                FROM log_dedup
                {$built['where']}
               ORDER BY waktu DESC, id_log DESC
               LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($built['params'] as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return array_map('log_activity_format_row', $rows);
}

/**
 * Mengambil seluruh rekaman log sesuai filter untuk kebutuhan ekspor CSV (tanpa duplikat berulang).
 *
 * @return array<int, array<string, mixed>>
 */
function log_activity_ambil_semua_ekspor(PDO $pdo, array $filter): array
{
    $built = _log_activity_build_filter_sql($filter);
    $cte   = _log_activity_dedup_cte();
    $sql   = "{$cte}
              SELECT id_log, waktu, nama_pengguna, role, kategori, aksi, deskripsi, ip_address
                FROM log_dedup
                {$built['where']}
               ORDER BY waktu DESC, id_log DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($built['params']);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mengambil ringkasan jumlah aktivitas hari ini.
 */
function log_activity_hitung_hari_ini(PDO $pdo): int
{
    $stmt = $pdo->query("SELECT COUNT(*) FROM log_aktifitas WHERE waktu::DATE = CURRENT_DATE");
    return (int) $stmt->fetchColumn();
}
