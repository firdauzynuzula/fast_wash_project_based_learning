<?php
/**
 * Fast Wash - Autentikasi Berbasis Database PostgreSQL
 */

/**
 * Normalisasi nomor telepon (membersihkan spasi/tanda hubung, mengubah format +62/62 menjadi 0).
 */
function normalisasi_telepon(string $tel): string
{
    $clean = preg_replace('/[^0-9]/', '', $tel);
    if (str_starts_with($clean, '62')) {
        $clean = '0' . substr($clean, 2);
    }
    return $clean;
}

/**
 * Username valid: 4-30 karakter, hanya huruf kecil, angka, titik, dan underscore.
 */
function username_valid(string $username): bool
{
    return (bool) preg_match('/^[a-z0-9._]{4,30}$/', $username);
}

/**
 * Cek apakah tabel pengguna memiliki kolom username pada skema database aktif.
 */
function pengguna_punya_kolom_username(PDO $pdo): bool
{
    static $hasUsername = null;
    if ($hasUsername !== null) {
        return $hasUsername;
    }

    $stmt = $pdo->query(
        "SELECT 1
           FROM information_schema.columns
          WHERE table_schema = current_schema()
            AND table_name = 'pengguna'
            AND column_name = 'username'
          LIMIT 1"
    );
    $hasUsername = (bool) $stmt->fetchColumn();
    return $hasUsername;
}

/**
 * Cari pengguna berdasarkan username, email, atau nomor telepon.
 */
function cari_pengguna_login(PDO $pdo, string $identitas, string $role): ?array
{
    if (!in_array($role, ['pemilik', 'karyawan'], true)) {
        return null;
    }

    $tel = normalisasi_telepon($identitas);
    $hasUsername = pengguna_punya_kolom_username($pdo);

    if ($hasUsername) {
        $sql = "SELECT v.id_pengguna, v.email, v.no_telepon, v.password_hash, v.role, v.is_active, v.nama,
                       u.username
                  FROM v_login_identitas v
                  JOIN pengguna u ON u.id_pengguna = v.id_pengguna
                 WHERE v.role = :role
                   AND (LOWER(u.username) = LOWER(:ident_user)
                        OR LOWER(v.email) = LOWER(:ident_email)
                        OR v.no_telepon = :telepon)
                 LIMIT 1";
        $params = [
            ':role'        => $role,
            ':ident_user'  => trim($identitas),
            ':ident_email' => trim($identitas),
            ':telepon'     => $tel !== '' ? $tel : trim($identitas),
        ];
    } else {
        $sql = "SELECT v.id_pengguna, v.email, v.no_telepon, v.password_hash, v.role, v.is_active, v.nama
                  FROM v_login_identitas v
                 WHERE v.role = :role
                   AND (LOWER(v.email) = LOWER(:ident_email)
                        OR v.no_telepon = :telepon
                        OR LOWER(v.nama) = LOWER(:ident_nama))
                 LIMIT 1";
        $params = [
            ':role'        => $role,
            ':ident_email' => trim($identitas),
            ':telepon'     => $tel !== '' ? $tel : trim($identitas),
            ':ident_nama'  => trim($identitas),
        ];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $user = $stmt->fetch();
    return $user ?: null;
}

/**
 * Verifikasi login dengan proteksi timing-attack dan validasi status aktif.
 */
function verifikasi_login(PDO $pdo, string $identitas, string $password, string $role): ?array
{
    $user = cari_pengguna_login($pdo, $identitas, $role);

    // Dummy hash agar password_verify selalu dijalankan (mencegah timing attack)
    $dummyHash = '$2y$12$7AW2RfQtzAPClaI6NZSAA.1Tiich9gYavL1CJGIA1f5BWnCAWs7z6';
    $hashToCheck = $user['password_hash'] ?? $dummyHash;

    $passwordOk = password_verify($password, $hashToCheck);

    if (!$user || !$passwordOk) {
        return null;
    }

    if (empty($user['is_active'])) {
        return null;
    }

    return $user;
}

/**
 * Mulai sesi pengguna dan catat ke tabel sesi_login (+ remember-me cookie opsional).
 */
function mulai_sesi(PDO $pdo, array $user, bool $ingat = false): void
{
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id_pengguna'];
    $_SESSION['nama']    = $user['nama'];
    $_SESSION['role']    = $user['role'];
    // Karyawan bisa tanpa email: tampilkan username di kartu profil sidebar
    $_SESSION['email']   = !empty($user['email']) ? $user['email'] : (string) ($user['username'] ?? '');

    // Buat token sesi acak (32 bytes)
    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    // Durasi kadaluarsa: 6 jam jika "ingat saya", 1 jam jika tidak
    $durasiJam  = $ingat ? 6 : 1;
    $ttlDetik   = $durasiJam * 3600;
    $kadaluarsa = date('Y-m-d H:i:s', time() + $ttlDetik);

    $sql = "INSERT INTO sesi_login (id_pengguna, token_hash, waktu_login, waktu_kadaluarsa, ingat_saya)
            VALUES (:id_pengguna, :token_hash, NOW(), :kadaluarsa, :ingat)
            RETURNING id_sesion";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id_pengguna' => $user['id_pengguna'],
        ':token_hash'  => $tokenHash,
        ':kadaluarsa'  => $kadaluarsa,
        ':ingat'       => $ingat ? 'true' : 'false',
    ]);

    $idSesion = (int) $stmt->fetchColumn();
    $_SESSION['id_sesion'] = $idSesion;

    // Jika role karyawan, lakukan check-in otomatis menggunakan id_pengguna
    if ($user['role'] === 'karyawan') {
        require_once dirname(__DIR__) . '/absensi/model.php';
        absensi_checkin_otomatis($pdo, (int) $user['id_pengguna'], (int) $user['id_pengguna']);
    }

    // Pasang cookie Remember-Me jika dicentang (berlaku 6 jam)
    if ($ingat) {
        $cookieValue  = $idSesion . ':' . $rawToken;
        $cookieExpire = time() + $ttlDetik;

        setcookie('fw_remember', $cookieValue, [
            'expires'  => $cookieExpire,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

/**
 * Pulihkan sesi pengguna dari cookie "fw_remember" jika session PHP kosong.
 */
function pulihkan_dari_cookie(PDO $pdo): bool
{
    if (isset($_SESSION['user_id'])) {
        return true;
    }

    if (empty($_COOKIE['fw_remember'])) {
        return false;
    }

    $parts = explode(':', $_COOKIE['fw_remember'], 2);
    if (count($parts) !== 2) {
        hapus_cookie_remember();
        return false;
    }

    [$idSesion, $rawToken] = $parts;
    $idSesion = (int) $idSesion;
    if ($idSesion <= 0) {
        hapus_cookie_remember();
        return false;
    }

    $hasUsername = pengguna_punya_kolom_username($pdo);
    if ($hasUsername) {
        $sql = "SELECT s.id_sesion, s.token_hash, s.waktu_kadaluarsa, s.ingat_saya,
                       v.id_pengguna, v.email, v.role, v.is_active, v.nama,
                       u.username
                  FROM sesi_login s
                  JOIN v_login_identitas v ON v.id_pengguna = s.id_pengguna
                  JOIN pengguna u ON u.id_pengguna = s.id_pengguna
                 WHERE s.id_sesion = :id_sesion
                   AND s.waktu_logout IS NULL
                   AND s.waktu_kadaluarsa > NOW()
                   AND s.ingat_saya = TRUE
                   AND v.is_active = TRUE
                   AND v.role IN ('pemilik', 'karyawan')
                 LIMIT 1";
    } else {
        $sql = "SELECT s.id_sesion, s.token_hash, s.waktu_kadaluarsa, s.ingat_saya,
                       v.id_pengguna, v.email, v.role, v.is_active, v.nama
                  FROM sesi_login s
                  JOIN v_login_identitas v ON v.id_pengguna = s.id_pengguna
                 WHERE s.id_sesion = :id_sesion
                   AND s.waktu_logout IS NULL
                   AND s.waktu_kadaluarsa > NOW()
                   AND s.ingat_saya = TRUE
                   AND v.is_active = TRUE
                   AND v.role IN ('pemilik', 'karyawan')
                 LIMIT 1";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id_sesion' => $idSesion]);
    $sesi = $stmt->fetch();

    if (!$sesi) {
        hapus_cookie_remember();
        return false;
    }

    // Verifikasi hash token
    $computedHash = hash('sha256', $rawToken);
    if (!hash_equals($sesi['token_hash'], $computedHash)) {
        hapus_cookie_remember();
        return false;
    }

    // Token valid -> isi sesi
    session_regenerate_id(true);
    $_SESSION['user_id']   = (int) $sesi['id_pengguna'];
    $_SESSION['nama']      = $sesi['nama'];
    $_SESSION['role']      = $sesi['role'];
    $_SESSION['email']     = !empty($sesi['email']) ? $sesi['email'] : (string) ($sesi['username'] ?? '');
    $_SESSION['id_sesion'] = (int) $sesi['id_sesion'];

    // Jika role karyawan, lakukan check-in otomatis pada hari baru menggunakan id_pengguna
    if ($sesi['role'] === 'karyawan') {
        require_once dirname(__DIR__) . '/absensi/model.php';
        absensi_checkin_otomatis($pdo, (int) $sesi['id_pengguna'], (int) $sesi['id_pengguna']);
    }

    return true;
}

/**
 * Hapus cookie remember me.
 */
function hapus_cookie_remember(): void
{
    if (isset($_COOKIE['fw_remember'])) {
        setcookie('fw_remember', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE['fw_remember']);
    }
}

/**
 * Akhiri sesi: update sesi_login waktu_logout, hapus cookie, destroy session.
 */
function akhiri_sesi(PDO $pdo): void
{
    if (!empty($_SESSION['id_sesion'])) {
        $stmt = $pdo->prepare("UPDATE sesi_login SET waktu_logout = NOW() WHERE id_sesion = :id");
        $stmt->execute([':id' => $_SESSION['id_sesion']]);
    }

    hapus_cookie_remember();
    $_SESSION = [];
    if (session_id() !== '' || headers_sent() === false) {
        session_destroy();
    }
}

/**
 * Daftarkan akun karyawan baru oleh PEMILIK (atomik ke tabel pengguna dan log_aktifitas).
 * Karyawan login memakai username + kata sandi yang diberikan pemilik.
 *
 * @return array{success: bool, code: string, message: string, id_pengguna?: int}
 */
function daftarkan_karyawan(PDO $pdo, string $nama, string $username, string $telepon, string $password, string $email = ''): array
{
    $nama     = trim($nama);
    $username = strtolower(trim($username));
    $email    = strtolower(trim($email));
    $tel      = normalisasi_telepon($telepon);

    if ($nama === '' || mb_strlen($nama) > 100 || $tel === '' || strlen($tel) > 20 || !username_valid($username)) {
        return ['success' => false, 'code' => 'invalid', 'message' => 'Data belum valid.'];
    }

    // Email wajib: dipakai untuk reset kata sandi
    if ($email === '' || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'code' => 'invalid', 'message' => 'Email wajib diisi dengan format yang benar.'];
    }

    if (strlen($password) < 8) {
        return ['success' => false, 'code' => 'weak_password', 'message' => 'Kata sandi minimal harus 8 karakter.'];
    }

    // Cek duplikasi username
    $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE LOWER(username) = :u LIMIT 1");
    $stmt->execute([':u' => $username]);
    if ($stmt->fetch()) {
        return ['success' => false, 'code' => 'dup_username', 'message' => 'Username sudah dipakai.'];
    }

    // Cek duplikasi email
    $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE LOWER(email) = :e LIMIT 1");
    $stmt->execute([':e' => $email]);
    if ($stmt->fetch()) {
        return ['success' => false, 'code' => 'dup_email', 'message' => 'Email sudah terdaftar.'];
    }

    // Cek duplikasi nomor telepon
    $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE no_telepon = :tel LIMIT 1");
    $stmt->execute([':tel' => $tel]);
    if ($stmt->fetch()) {
        return ['success' => false, 'code' => 'dup_telepon', 'message' => 'Nomor WhatsApp sudah terdaftar.'];
    }

    try {
        $pdo->beginTransaction();

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        $stmtU = $pdo->prepare("INSERT INTO pengguna (nama, username, no_telepon, email, password_hash, role, is_active, waktu_dibuat)
                                VALUES (:nama, :username, :telepon, :email, :password_hash, 'karyawan', TRUE, NOW())
                                RETURNING id_pengguna");
        $stmtU->execute([
            ':nama'          => $nama,
            ':username'      => $username,
            ':telepon'       => $tel,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
        ]);
        $idPengguna = (int) $stmtU->fetchColumn();

        $stmtLog = $pdo->prepare("
            INSERT INTO log_aktifitas (id_pengguna, waktu, kategori, aksi, deskripsi, ip_address)
            VALUES (:u, NOW(), 'Keamanan', 'REGISTER', :d, :ip)
        ");
        $stmtLog->execute([
            ':u'  => (int) ($_SESSION['user_id'] ?? $idPengguna),
            ':d'  => "Pemilik mendaftarkan akun karyawan baru: {$nama} (@{$username})",
            ':ip' => substr(function_exists('ambil_ip_klien') ? ambil_ip_klien() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45),
        ]);

        $pdo->commit();

        return [
            'success'     => true,
            'code'        => 'success',
            'message'     => 'Karyawan berhasil didaftarkan.',
            'id_pengguna' => $idPengguna,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Gagal mendaftarkan karyawan: " . $e->getMessage());

        if ($e instanceof PDOException && $e->getCode() === '23505') {
            return ['success' => false, 'code' => 'dup_username', 'message' => 'Username, email, atau nomor sudah dipakai.'];
        }

        return ['success' => false, 'code' => 'error', 'message' => 'Terjadi kesalahan sistem saat menyimpan data.'];
    }
}
/**
 * Buat token reset kata sandi untuk pengguna (pemilik / karyawan) aktif.
 * Menyimpan hash SHA-256 ke tabel reset_password dengan masa berlaku 1 jam.
 *
 * @return array{plain_token: string, id_pengguna: int, nama: string, email: string, role: string, waktu_kadaluarsa: string}|null
 */
function buat_token_reset_password(PDO $pdo, string $email): ?array
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    // Cari pengguna aktif pemilik atau karyawan dari view identitas
    $sqlUser = "SELECT id_pengguna, email, role, is_active, nama
                  FROM v_login_identitas
                 WHERE LOWER(email) = LOWER(:email)
                   AND role IN ('pemilik', 'karyawan')
                   AND is_active = TRUE
                 LIMIT 1";

    $stmtUser = $pdo->prepare($sqlUser);
    $stmtUser->execute([':email' => $email]);
    $user = $stmtUser->fetch();

    if (!$user) {
        return null;
    }

    try {
        // Buat token 32-byte acak
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash  = hash('sha256', $plainToken);

        $sqlInsert = "INSERT INTO reset_password (id_pengguna, token_hash, waktu_dibuat, waktu_kadaluarsa)
                      VALUES (:id_pengguna, :token_hash, NOW(), NOW() + INTERVAL '1 hour')
                      RETURNING id_reset_password, waktu_kadaluarsa";

        $stmtInsert = $pdo->prepare($sqlInsert);
        $stmtInsert->execute([
            ':id_pengguna' => (int) $user['id_pengguna'],
            ':token_hash'  => $tokenHash,
        ]);

        $row = $stmtInsert->fetch();

        return [
            'plain_token'      => $plainToken,
            'id_pengguna'      => (int) $user['id_pengguna'],
            'nama'             => (string) $user['nama'],
            'email'            => (string) $user['email'],
            'role'             => (string) $user['role'],
            'waktu_kadaluarsa' => (string) ($row['waktu_kadaluarsa'] ?? ''),
        ];
    } catch (Throwable $e) {
        error_log("Gagal membuat token reset password: " . $e->getMessage());
        return null;
    }
}

/**
 * Validasi token reset kata sandi dari database.
 * Memastikan token belum kedaluwarsa (< 1 jam), belum pernah dipakai (waktu_dipakai IS NULL),
 * dan pengguna pemilik/karyawan berstatus aktif.
 *
 * @return array{id_reset_password: int, id_pengguna: int, email: string, role: string, nama: string}|null
 */
function validasi_token_reset(PDO $pdo, string $token): ?array
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }

    $tokenHash = hash('sha256', $token);

    $sql = "SELECT r.id_reset_password, r.id_pengguna, r.waktu_kadaluarsa, r.waktu_dipakai,
                   u.email, u.role, u.is_active,
                   v.nama
              FROM reset_password r
              JOIN pengguna u ON u.id_pengguna = r.id_pengguna
              LEFT JOIN v_login_identitas v ON v.id_pengguna = u.id_pengguna
             WHERE r.token_hash = :hash
               AND r.waktu_dipakai IS NULL
               AND r.waktu_kadaluarsa > NOW()
               AND u.is_active = TRUE
               AND u.role IN ('pemilik', 'karyawan')
             LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':hash' => $tokenHash]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id_reset_password' => (int) $row['id_reset_password'],
        'id_pengguna'      => (int) $row['id_pengguna'],
        'email'            => (string) $row['email'],
        'role'             => (string) $row['role'],
        'nama'             => (string) ($row['nama'] ?? $row['email']),
    ];
}

/**
 * Perbarui kata sandi akun via token reset secara atomik:
 * 1. Mengubah password_hash di tabel pengguna.
 * 2. Menandai waktu_dipakai = NOW() pada token di tabel reset_password (single-use).
 * 3. Memutuskan seluruh sesi aktif lama di tabel sesi_login.
 */
function perbarui_kata_sandi_reset(PDO $pdo, string $token, string $passwordBaru): bool
{
    if (strlen($passwordBaru) < 8) {
        return false;
    }

    $tokenData = validasi_token_reset($pdo, $token);
    if (!$tokenData) {
        return false;
    }

    $idPengguna      = $tokenData['id_pengguna'];
    $idResetPassword = $tokenData['id_reset_password'];
    $newHash         = password_hash($passwordBaru, PASSWORD_BCRYPT);

    try {
        $pdo->beginTransaction();

        // 1. Update password di tabel pengguna
        $stmtUser = $pdo->prepare("UPDATE pengguna SET password_hash = :hash WHERE id_pengguna = :id");
        $stmtUser->execute([
            ':hash' => $newHash,
            ':id'   => $idPengguna,
        ]);

        // 2. Tandai token sudah digunakan (single-use)
        $stmtReset = $pdo->prepare("UPDATE reset_password SET waktu_dipakai = NOW() WHERE id_reset_password = :id");
        $stmtReset->execute([':id' => $idResetPassword]);

        // 3. Putuskan semua sesi aktif lama di tabel sesi_login
        $stmtSesi = $pdo->prepare("UPDATE sesi_login SET waktu_logout = NOW() WHERE id_pengguna = :id AND waktu_logout IS NULL");
        $stmtSesi->execute([':id' => $idPengguna]);

        $stmtLogReset = $pdo->prepare("
            INSERT INTO log_aktifitas (id_pengguna, waktu, kategori, aksi, deskripsi, ip_address)
            VALUES (:u, NOW(), 'Keamanan', 'RESET_PASSWORD', :d, :ip)
        ");
        $stmtLogReset->execute([
            ':u'  => $idPengguna,
            ':d'  => "Berhasil memperbarui kata sandi akun {$tokenData['nama']} ({$tokenData['email']}) melalui tautan reset",
            ':ip' => substr(function_exists('ambil_ip_klien') ? ambil_ip_klien() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45),
        ]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Gagal memperbarui kata sandi via token: " . $e->getMessage());
        return false;
    }
}


// ============================================================================
// Guard Sesi & Otorisasi Peran (otomatis jalan kecuali AUTH_PUBLIC = true)
// ============================================================================
if (!defined('AUTH_PUBLIC') || AUTH_PUBLIC !== true) {
    $base = $base ?? './';

    if (empty($pdo)) {
        require_once __DIR__ . '/koneksi.php';
    }

    if (!isset($_SESSION['user_id'])) {
        if (!empty($pdo) && pulihkan_dari_cookie($pdo)) {
            // Sesi berhasil dipulihkan dari remember-me cookie
        } else {
            header('Location: ' . $base . '');
            exit;
        }
    } elseif (!empty($pdo) && !empty($_SESSION['id_sesion'])) {
        // Pastikan akun masih aktif dan sesi belum diakhiri (mis. akun dinonaktifkan pemilik)
        try {
            $cekSesi = $pdo->prepare(
                "SELECT 1
                   FROM sesi_login s
                   JOIN pengguna u ON u.id_pengguna = s.id_pengguna
                  WHERE s.id_sesion = :id
                    AND s.waktu_logout IS NULL
                    AND s.waktu_kadaluarsa > NOW()
                    AND u.is_active = TRUE
                  LIMIT 1"
            );
            $cekSesi->execute([':id' => (int) $_SESSION['id_sesion']]);

            if (!$cekSesi->fetchColumn()) {
                hapus_cookie_remember();
                $_SESSION = ['flash_error' => 'Sesi Anda telah berakhir atau akun dinonaktifkan.'];
                header('Location: ' . $base . '');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Gagal memeriksa sesi: ' . $e->getMessage());
        }
    }

    if (defined('AUTH_ROLE_PEMILIK') && AUTH_ROLE_PEMILIK === true) {
        $roleSaatIni = $_SESSION['role'] ?? '';
        if ($roleSaatIni !== 'pemilik' && $roleSaatIni !== 'admin') {
            $_SESSION['flash_error'] = 'Anda tidak memiliki akses ke halaman ini.';
            header('Location: ' . $base . 'dashboard');
            exit;
        }
    }
}
