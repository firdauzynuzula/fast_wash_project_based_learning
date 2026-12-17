<?php
// Front controller (router sederhana).
// .htaccess mengarahkan SEMUA request yang bukan file asli (css/js/gambar) ke file ini,
// lalu router memilih file tujuan berdasarkan URL.

// Daftar route: URL (tanpa .php, tanpa slash di awal/akhir) => file tujuan.
// Hanya URL yang terdaftar di sini yang bisa diakses; selain itu 404.
// Tambah halaman baru = tambah 1 baris di sini.
$routes = [
    ''                      => 'auth/login.php',
    'index'                 => 'auth/login.php',
    'dashboard'             => 'dashboard/index.php',
    'dashboard/index'       => 'dashboard/index.php',

    'auth/login'                 => 'auth/login.php',
    'auth/proses_login'          => 'auth/proses_login.php',
    'auth/forgot_password'       => 'auth/forgot_password.php',
    'auth/reset_password'        => 'auth/reset_password.php',
    'auth/proses_reset_password' => 'auth/proses_reset_password.php',
    'auth/logout'                => 'auth/logout.php',

    'pelanggan/list'          => 'pelanggan/list.php',
    'pelanggan/proses_tambah' => 'pelanggan/proses_tambah.php',
    'pelanggan/proses_edit'   => 'pelanggan/proses_edit.php',

    'pesanan'              => 'pesanan/list.php',
    'pesanan/tambah'       => 'pesanan/tambah.php',
    'pesanan/detail'       => 'pesanan/detail.php',
    'pesanan/sukses'       => 'pesanan/sukses.php',
    'pesanan/bayar'        => 'pesanan/bayar.php',
    'pesanan/proses_tambah'=> 'pesanan/proses_tambah.php',
    'pesanan/proses_tambah_pelanggan' => 'pesanan/proses_tambah_pelanggan.php',
    'pesanan/proses_edit'  => 'pesanan/proses_edit.php',
    'pesanan/proses_undo'  => 'pesanan/proses_undo.php',
    'pesanan/hapus'        => 'pesanan/hapus.php',

    'karyawan'               => 'karyawan/list.php',
    'karyawan/list'          => 'karyawan/list.php',
    'karyawan/proses_tambah' => 'karyawan/proses_tambah.php',
    'karyawan/proses_edit'   => 'karyawan/proses_edit.php',
    'karyawan/proses_status' => 'karyawan/proses_status.php',

    'pembayaran'               => 'pembayaran/index.php',
    'pembayaran/index'         => 'pembayaran/index.php',
    'pembayaran/proses_tambah' => 'pembayaran/proses_tambah.php',
    'pembayaran/proses_void'   => 'pembayaran/proses_void.php',

    'laporan/index'           => 'laporan/index.php',
    'laporan'                 => 'laporan/index.php',
    'laporan/export_pdf'      => 'laporan/export_pdf.php',

    'absensi'                 => 'absensi/index.php',
    'absensi/index'           => 'absensi/index.php',
    'absensi/rekap'           => 'absensi/rekap.php',
    'absensi/proses'          => 'absensi/proses.php',

    'log-activity'            => 'log-activity/index.php',
    'log-activity/index'      => 'log-activity/index.php',

    'nota'                    => 'pelanggan/pesanan.php',
    'nota/status'             => 'pelanggan/api_status.php',

    'pengaturan'               => 'pengaturan/route.php',
    'pengaturan/index'         => 'pengaturan/route.php',
    'pengaturan/proses_tambah' => 'pengaturan/route.php',
    'pengaturan/proses_edit'   => 'pengaturan/route.php',
    'pengaturan/hapus'         => 'pengaturan/route.php',
];

// Path URL relatif terhadap folder aplikasi (mendukung install di subfolder),
// mis. http://localhost/fast-wash-pbl/pelanggan/list?id=1 -> "/pelanggan/list".
$uri    = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
// Apache: SCRIPT_NAME = /<subfolder>/index.php. php -S: SCRIPT_NAME tidak andal, app selalu di root.
$appDir = PHP_SAPI === 'cli-server' ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$path   = ($appDir !== '' && str_starts_with($uri, $appDir . '/')) ? substr($uri, strlen($appDir)) : $uri;

// Server bawaan PHP (`php -S localhost:8000 index.php`) tidak membaca .htaccess:
// biarkan file statis di assets/ disajikan langsung.
if (PHP_SAPI === 'cli-server' && str_starts_with($path, '/assets/') && is_file(__DIR__ . $path)) {
    return false;
}

$route = trim($path, '/');

// $base = prefix relatif ke root aplikasi untuk href/src di view
// ('./' untuk /index, '../' untuk /pelanggan/list, dst). Dipakai bootstrap, header, auth.
$depth = substr_count(ltrim($path, '/'), '/');
$base  = $depth === 0 ? './' : str_repeat('../', $depth);

$legacyRedirects = [
    'transaksi/tambah' => 'pesanan/tambah',
    'transaksi/nota'   => 'pesanan/detail',
    'transaksi/detail' => 'pesanan/detail',
    'transaksi/status' => 'pesanan',
    'pesanan/status'   => 'pesanan',
    'pesanan/list'     => 'pesanan',
];
if (isset($legacyRedirects[$route])) {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: ' . $base . $legacyRedirects[$route] . ($query !== '' ? '?' . $query : ''), true, 302);
    exit;
}

// URL cantik nota pelanggan: nota/{32 hex token}
if (preg_match('#^nota/([a-f0-9]{32})$#', $route, $matches)) {
    $_GET['t'] = $matches[1];
    $route = 'nota';
}

if (!isset($routes[$route])) {
    http_response_code(404);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>404 | Fast Wash</title>
    <link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>assets/img/favicon.svg">
</head>
<body style="font-family:sans-serif;text-align:center;padding:3rem">
    <h1>404 - Halaman tidak ditemukan</h1>
    <p><code><?php echo htmlspecialchars($route, ENT_QUOTES, 'UTF-8'); ?></code> tidak terdaftar.</p>
    <p><a href="<?php echo $base; ?>index">Kembali ke Beranda</a></p>
</body>
</html>
<?php
    exit;
}

// Sengaja di scope global (bukan di dalam fungsi) agar $base dkk. terlihat oleh halaman tujuan.
require __DIR__ . '/' . $routes[$route];
