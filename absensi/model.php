<?php
/**
 * Fast Wash - Kehadiran otomatis dari sesi_login.
 */

if (!defined('ABSENSI_TIMEZONE_SET')) {
    date_default_timezone_set('Asia/Jakarta');
    define('ABSENSI_TIMEZONE_SET', true);
}

function absensi_ambil_id_karyawan(PDO $pdo, int $idPengguna): ?int
{
    if ($idPengguna <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT u.id_pengguna
          FROM pengguna u
          JOIN role r ON r.id_role = u.id_role
         WHERE u.id_pengguna = :id
           AND r.nama_role = 'karyawan'
         LIMIT 1
    ");
    $stmt->execute(['id' => $idPengguna]);
    $id = $stmt->fetchColumn();

    if (!$id) {
        return null;
    }

    $_SESSION['id_karyawan'] = (int) $id;
    return (int) $id;
}

function absensi_hari_ini(PDO $pdo, int $idKaryawan, ?string $tanggal = null): ?array
{
    $stmt = $pdo->prepare("
        WITH batas AS (SELECT CAST(:tanggal AS DATE) AS tanggal)
        SELECT MIN(s.id_sesion) AS id_absensi,
               b.tanggal,
               MIN(s.waktu_login) AS jam_masuk,
               MAX(s.waktu_logout) AS jam_pulang,
               CASE
                   WHEN MIN(s.waktu_login)::TIME <= TIME '08:00:59' THEN 'hadir'
                   ELSE 'terlambat'
               END AS status
          FROM sesi_login s
          CROSS JOIN batas b
         WHERE s.id_pengguna = :id_pengguna
           AND s.waktu_login >= b.tanggal
           AND s.waktu_login < b.tanggal + INTERVAL '1 day'
         GROUP BY b.tanggal
    ");
    $stmt->execute([
        'tanggal'    => $tanggal ?: date('Y-m-d'),
        'id_pengguna' => $idKaryawan,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row && $row['jam_masuk'] !== null ? $row : null;
}

function absensi_hitung_riwayat(PDO $pdo, int $idKaryawan, string $q = '', string $status = ''): int
{
    $sql = "
        SELECT COUNT(*)
          FROM (
              SELECT waktu_login::DATE AS tanggal,
                     CASE
                         WHEN MIN(waktu_login)::TIME <= TIME '08:00:59' THEN 'hadir'
                         ELSE 'terlambat'
                     END AS status
                FROM sesi_login
               WHERE id_pengguna = :id_pengguna
               GROUP BY waktu_login::DATE
          ) riwayat
         WHERE 1 = 1
    ";
    $params = ['id_pengguna' => $idKaryawan];

    if ($q !== '') {
        $sql .= ' AND LOWER(riwayat.status) LIKE :q';
        $params['q'] = '%' . strtolower($q) . '%';
    }

    if ($status !== '' && in_array(strtolower($status), ['hadir', 'terlambat'], true)) {
        $sql .= ' AND riwayat.status = :status';
        $params['status'] = strtolower($status);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function absensi_daftar_riwayat(
    PDO $pdo,
    int $idKaryawan,
    string $q = '',
    string $status = '',
    int $limit = 7,
    int $offset = 0
): array {
    $sql = "
        SELECT *
          FROM (
              SELECT MIN(id_sesion) AS id_absensi,
                     waktu_login::DATE AS tanggal,
                     MIN(waktu_login) AS jam_masuk,
                     MAX(waktu_logout) AS jam_pulang,
                     CASE
                         WHEN MIN(waktu_login)::TIME <= TIME '08:00:59' THEN 'hadir'
                         ELSE 'terlambat'
                     END AS status
                FROM sesi_login
               WHERE id_pengguna = :id_pengguna
               GROUP BY waktu_login::DATE
          ) riwayat
         WHERE 1 = 1
    ";
    $params = ['id_pengguna' => $idKaryawan];

    if ($q !== '') {
        $sql .= ' AND LOWER(riwayat.status) LIKE :q';
        $params['q'] = '%' . strtolower($q) . '%';
    }

    if ($status !== '' && in_array(strtolower($status), ['hadir', 'terlambat'], true)) {
        $sql .= ' AND riwayat.status = :status';
        $params['status'] = strtolower($status);
    }

    $sql .= ' ORDER BY riwayat.tanggal DESC, riwayat.jam_masuk DESC LIMIT :limit OFFSET :offset';
    $stmt = $pdo->prepare($sql);
    foreach ($params as $name => $value) {
        $stmt->bindValue(':' . $name, $value);
    }
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
