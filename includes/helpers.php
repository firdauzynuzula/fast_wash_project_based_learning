<?php
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan URL aset dengan query version berbasis waktu modifikasi file (cache busting).
 * Memastikan peramban dan CDN (seperti Cloudflare) selalu mengunduh aset terbaru saat ada perubahan.
 */
function asset_url(string $path): string
{
    global $base;
    $prefix = $base ?? './';
    $cleanPath = ltrim($path, '/');
    $fullPath = dirname(__DIR__) . '/' . $cleanPath;
    $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1.0';

    return $prefix . $cleanPath . '?v=' . $version;
}

/**
 * Simpan token reset password di sesi dan server-side cache (temporary file).
 * Ini mencegah token invalid saat link diklik dari aplikasi eksternal (seperti Gmail)
 * di mana browser belum sempat menyertakan cookie PHPSESSID pada first-click.
 */
function simpan_reset_token(string $email, string $token, int $kadaluarsa): void
{
    $data = [
        'email'      => $email,
        'token'      => $token,
        'kadaluarsa' => $kadaluarsa,
    ];

    // 1. Simpan di Sesi PHP
    $_SESSION['dummy_reset'] = $data;

    // 2. Simpan di cache server agar kebal cross-site cookie drop dari Gmail
    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fastwash_reset_tokens.json';
    $tokens = is_file($cacheFile) ? (json_decode(file_get_contents($cacheFile), true) ?: []) : [];

    // Bersihkan token yang sudah expired
    $tokens = array_filter($tokens, fn($item) => ($item['kadaluarsa'] ?? 0) > time());

    $tokens[$token] = $data;
    file_put_contents($cacheFile, json_encode($tokens), LOCK_EX);
}

/**
 * Mengambil dan memvalidasi token reset password.
 */
function ambil_reset_token(string $token): ?array
{
    if (empty($token)) {
        return null;
    }

    // 1. Cek di sesi saat ini jika cookie terbawa
    if (isset($_SESSION['dummy_reset'])) {
        $sessData = $_SESSION['dummy_reset'];
        if (hash_equals($sessData['token'] ?? '', $token)) {
            if (time() <= ($sessData['kadaluarsa'] ?? 0)) {
                return $sessData;
            }
        }
    }

    // 2. Fallback: Ambil dari cache server jika diklik dari Gmail (cross-site first click)
    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fastwash_reset_tokens.json';
    if (is_file($cacheFile)) {
        $tokens = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (isset($tokens[$token])) {
            $data = $tokens[$token];
            if (time() <= ($data['kadaluarsa'] ?? 0)) {
                // Sinkronkan ke sesi tab yang baru dibuka ini
                $_SESSION['dummy_reset'] = $data;
                return $data;
            }
        }
    }

    return null;
}

/**
 * Hapus token setelah digunakan (single-use).
 */
function hapus_reset_token(string $token): void
{
    unset($_SESSION['dummy_reset']);

    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fastwash_reset_tokens.json';
    if (is_file($cacheFile)) {
        $tokens = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (isset($tokens[$token])) {
            unset($tokens[$token]);
            file_put_contents($cacheFile, json_encode($tokens), LOCK_EX);
        }
    }
}

/**
 * Mengambil id_karyawan dari akun pengguna yang sedang login.
 * Mengembalikan integer id_karyawan jika role karyawan, atau null jika pemilik/tanpa relasi karyawan.
 */
function ambil_id_karyawan_sesi(PDO $pdo): ?int
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    if (!empty($_SESSION['id_karyawan']) && ($_SESSION['role'] ?? '') === 'karyawan') {
        return (int) $_SESSION['id_karyawan'];
    }

    $stmt = $pdo->prepare("SELECT id_karyawan, role FROM pengguna WHERE id_pengguna = :id");
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if ($row && !empty($row['id_karyawan']) && $row['role'] === 'karyawan') {
        $_SESSION['id_karyawan'] = (int) $row['id_karyawan'];
        return (int) $row['id_karyawan'];
    }

    return null;
}

/**
 * Mendeteksi alamat IP publik klien pengakses.
 * Mengutamakan header proxy/CDN (Cloudflare, X-Forwarded-For, dll.) yang ber-IP publik valid.
 * Jika klien berada di localhost / jaringan privat (127.0.0.1 / private range),
 * fungsi mencoba fallback lookup IP publik eksternal (timeout 1s ter-cache di sesi).
 * Jika tidak tersedia/offline, fallback ke REMOTE_ADDR.
 */
function ambil_ip_klien_publik(): string
{
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'HTTP_CLIENT_IP',
    ];

    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ipList = explode(',', (string) $_SERVER[$header]);
            foreach ($ipList as $rawIp) {
                $ip = trim($rawIp);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
    }

    // Periksa apakah sudah ada cache IP publik di sesi
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['cached_public_ip'])) {
        return (string) $_SESSION['cached_public_ip'];
    }

    // Fallback lookup IP publik eksternal saat berjalan di localhost / private network
    try {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 1,
                'header'  => "User-Agent: FastWash-Audit/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);
        $publicIp = @file_get_contents('https://api.ipify.org', false, $ctx);
        if ($publicIp !== false) {
            $cleanIp = trim($publicIp);
            if (filter_var($cleanIp, FILTER_VALIDATE_IP)) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['cached_public_ip'] = $cleanIp;
                }
                return $cleanIp;
            }
        }
    } catch (\Throwable $e) {
        // Abaikan error jaringan saat offline
    }

    // Fallback terakhir: REMOTE_ADDR (atau 127.0.0.1)
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    return $remoteAddr !== '' ? $remoteAddr : '127.0.0.1';
}

/**
 * Mendeteksi alamat IP klien (alias pembungkus ambil_ip_klien_publik).
 */
function ambil_ip_klien(): string
{
    return ambil_ip_klien_publik();
}

/**
 * Mencatat riwayat aktivitas pengguna ke tabel log_aktifitas (audit trail immutable).
 */
function catat_log_aktifitas(
    PDO $pdo,
    string $kategori,
    string $aksi,
    string $deskripsi,
    ?string $ipAddress = null
): void {
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        $userId = (int) $pdo->query("SELECT id_pengguna FROM pengguna WHERE role = 'pemilik' LIMIT 1")->fetchColumn() ?: 1;
    }

    $ip       = substr($ipAddress ?? ambil_ip_klien_publik(), 0, 45);
    $katTrim  = substr($kategori, 0, 50);
    $aksiTrim = substr($aksi, 0, 50);

    // Guard anti-duplikasi: cegah pencatatan ulang apabila aktivitas identik tercatat dalam 10 detik terakhir
    $cekStmt = $pdo->prepare("
        SELECT 1
          FROM log_aktifitas
         WHERE id_pengguna = :id_pengguna
           AND kategori = :kategori
           AND aksi = :aksi
           AND deskripsi = :deskripsi
           AND waktu >= NOW() - INTERVAL '10 seconds'
         LIMIT 1
    ");
    $cekStmt->execute([
        ':id_pengguna' => $userId,
        ':kategori'    => $katTrim,
        ':aksi'        => $aksiTrim,
        ':deskripsi'   => $deskripsi,
    ]);
    if ($cekStmt->fetchColumn()) {
        return;
    }

    $stmt = $pdo->prepare("
        INSERT INTO log_aktifitas (id_pengguna, waktu, kategori, aksi, deskripsi, ip_address)
        VALUES (:id_pengguna, NOW(), :kategori, :aksi, :deskripsi, :ip_address)
    ");
    $stmt->execute([
        ':id_pengguna' => $userId,
        ':kategori'    => $katTrim,
        ':aksi'        => $aksiTrim,
        ':deskripsi'   => $deskripsi,
        ':ip_address'  => $ip,
    ]);
}

