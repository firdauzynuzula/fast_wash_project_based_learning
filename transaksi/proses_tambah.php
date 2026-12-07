<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

$idPelanggan = (int) ($_POST['id_pelanggan'] ?? 0);
$namaBaru    = trim($_POST['nama_baru'] ?? '');
$teleponBaru = trim($_POST['telepon_baru'] ?? '');
$alamatBaru  = trim($_POST['alamat_baru'] ?? '');

if ($idPelanggan <= 0 && $namaBaru !== '') {
    if ($teleponBaru === '') {
        $_SESSION['flash_error'] = 'Nomor telepon pelanggan baru wajib diisi.';
        header('Location: ' . $base . 'transaksi/tambah');
        exit;
    }
    try {
        $telBersih = normalisasi_telepon($teleponBaru) ?: $teleponBaru;
        $stmtCekTel = $pdo->prepare("
            SELECT u.id_pengguna
              FROM pengguna u
              JOIN role r ON r.id_role = u.id_role
             WHERE u.no_telepon = :telp
               AND r.nama_role = 'pelanggan'
             LIMIT 1
        ");
        $stmtCekTel->execute([':telp' => $telBersih]);
        $existingPel = $stmtCekTel->fetchColumn();

        if ($existingPel) {
            $idPelanggan = (int) $existingPel;
        } else {
            $idRolePel = (int) ($pdo->query("SELECT id_role FROM role WHERE nama_role = 'pelanggan' LIMIT 1")->fetchColumn() ?: 3);
            $stmtNew = $pdo->prepare("
                INSERT INTO pengguna (id_role, nama, no_telepon, alamat, is_active, waktu_dibuat)
                VALUES (:id_role, :nama, :telp, :alamat, TRUE, NOW())
                RETURNING id_pengguna
            ");
            $stmtNew->execute([
                'id_role' => $idRolePel,
                'nama'    => $namaBaru,
                'telp'    => $telBersih,
                'alamat'  => $alamatBaru ?: null,
            ]);
            $idPelanggan = (int) $stmtNew->fetchColumn();
        }
    } catch (Exception $e) {
        $_SESSION['flash_error'] = 'Gagal menyimpan data pelanggan baru: ' . $e->getMessage();
        header('Location: ' . $base . 'transaksi/tambah');
        exit;
    }
}

if ($idPelanggan <= 0) {
    $_SESSION['flash_error'] = 'Silakan pilih pelanggan atau daftarkan pelanggan baru.';
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}

$stmtValidasiPelanggan = $pdo->prepare("
    SELECT u.id_pengguna
      FROM pengguna u
      JOIN role r ON r.id_role = u.id_role
     WHERE u.id_pengguna = :id
       AND r.nama_role = 'pelanggan'
       AND u.is_active = TRUE
");
$stmtValidasiPelanggan->execute(['id' => $idPelanggan]);
if (!$stmtValidasiPelanggan->fetchColumn()) {
    $_SESSION['flash_error'] = 'Pelanggan yang dipilih tidak valid atau tidak aktif.';
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}

$idLayanan = (int) ($_POST['id_layanan'] ?? 0);
$qty       = (float) ($_POST['qty'] ?? 0);

if ($qty < 0.5) {
    $_SESSION['flash_error'] = 'Berat cucian minimal 0.5 kg.';
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}

$stmtLay = $pdo->prepare("
    SELECT id_layanan, nama_layanan, harga, durasi_jam
      FROM layanan
     WHERE id_layanan = :id AND is_active = TRUE
");
$stmtLay->execute(['id' => $idLayanan]);
$layananRow = $stmtLay->fetch();

if (!$layananRow) {
    $_SESSION['flash_error'] = 'Layanan yang dipilih tidak valid.';
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}

$layananCepatRow = $pdo->query("
    SELECT id_layanan, harga
      FROM layanan
     WHERE is_active = TRUE
       AND satuan = 'paket'
       AND nama_layanan ILIKE '%Cepat%'
     ORDER BY id_layanan ASC
     LIMIT 1
")->fetch();

$hargaSatuan   = (float) $layananRow['harga'];
$durasiJam     = (int) ($layananRow['durasi_jam'] ?: 24);
$isExpress     = !empty($_POST['layanan_cepat']);
$hargaCepat    = $layananCepatRow ? (float) $layananCepatRow['harga'] : 0.00;
if ($isExpress && !$layananCepatRow) {
    $_SESSION['flash_error'] = 'Layanan Cepat belum tersedia. Tambahkan layanan tersebut di katalog terlebih dahulu.';
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}
$biayaTambahan = $isExpress ? $hargaCepat : 0.00;
$catatanInput  = trim($_POST['catatan'] ?? '');

$subtotalLayanan = round($qty * $hargaSatuan, 2);
$totalHarga      = round($subtotalLayanan + $biayaTambahan, 2);

$jamTambahan     = $isExpress ? 6 : $durasiJam;
$estimasiSelesai = date('Y-m-d H:i:s', strtotime("+{$jamTambahan} hours"));

$statusBayarPilihan = ($_POST['status_bayar_pilihan'] ?? 'belum_lunas') === 'lunas' ? 'lunas' : 'belum_lunas';
$metodePembayaran   = strtolower(trim($_POST['metode_pembayaran'] ?? 'tunai'));
if (!in_array($metodePembayaran, ['tunai', 'qris', 'transfer'], true)) {
    $metodePembayaran = 'tunai';
}

$idPetugas = ambil_id_petugas($pdo);

$catatanFinal = $catatanInput;
if ($isExpress) {
    $catatanFinal = ($catatanFinal !== '' ? ($catatanFinal . ' | ') : '') . 'Layanan Cepat (6 Jam)';
}

try {
    $pdo->beginTransaction();

    $stmtMax = $pdo->query("SELECT COALESCE(MAX(id_pesanan), 0) FROM pesanan");
    $nextNum = ((int) $stmtMax->fetchColumn()) + 1;
    $kodePesanan = '#FW' . date('y') . sprintf('%03d', $nextNum);

    $stmtCek = $pdo->prepare("SELECT id_pesanan FROM pesanan WHERE kode_pesanan = :k");
    $stmtCek->execute(['k' => $kodePesanan]);
    if ($stmtCek->fetch()) {
        $kodePesanan .= '-' . rand(10, 99);
    }

    $stmtGrup = $pdo->prepare("
        INSERT INTO grup_pesanan (id_pelanggan)
        VALUES (:id_pelanggan)
        RETURNING id_grup_pesanan
    ");
    $stmtGrup->execute(['id_pelanggan' => $idPelanggan]);
    $idGrupPesanan = (int) $stmtGrup->fetchColumn();

    $stmtPesanan = $pdo->prepare("
        INSERT INTO pesanan (
            id_grup_pesanan, id_pelanggan, kode_pesanan, tanggal_pesan,
            estimasi_selesai, status, total_harga, status_bayar, catatan
        ) VALUES (
            :id_grup_pesanan, :id_pelanggan, :kode_pesanan, NOW(),
            :estimasi_selesai, 'diterima', :total_harga, :status_bayar, :catatan
        ) RETURNING id_pesanan
    ");

    $stmtPesanan->execute([
        'id_grup_pesanan' => $idGrupPesanan,
        'id_pelanggan'     => $idPelanggan,
        'kode_pesanan'     => $kodePesanan,
        'estimasi_selesai' => $estimasiSelesai,
        'total_harga'      => $totalHarga,
        'status_bayar'     => $statusBayarPilihan,
        'catatan'          => $catatanFinal ?: null,
    ]);

    $idPesananBaru = (int) $stmtPesanan->fetchColumn();

    $stmtDetail = $pdo->prepare("
        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
        VALUES (:id_pesanan, :id_layanan, :qty, :harga_satuan, :catatan)
    ");
    $stmtDetail->execute([
        'id_pesanan'   => $idPesananBaru,
        'id_layanan'   => $idLayanan,
        'qty'          => $qty,
        'harga_satuan' => $hargaSatuan,
        'catatan'      => $catatanInput ?: null,
    ]);

    if ($isExpress && $layananCepatRow) {
        $stmtDetail->execute([
            'id_pesanan'   => $idPesananBaru,
            'id_layanan'   => (int) $layananCepatRow['id_layanan'],
            'qty'          => 1,
            'harga_satuan' => $hargaCepat,
            'catatan'      => 'Layanan Cepat 6 jam',
        ]);
    }

    $stmtRiwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
        VALUES (:id_pesanan, :id_karyawan, 'diterima', NOW())
    ");
    $stmtRiwayat->execute([
        'id_pesanan'  => $idPesananBaru,
        'id_karyawan' => $idPetugas,
    ]);

    if ($statusBayarPilihan === 'lunas') {
        $stmtTrx = $pdo->prepare("
            INSERT INTO riwayat_transaksi (
                id_karyawan, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi
            ) VALUES (
                :id_karyawan, :id_pesanan, NOW(), :jumlah_bayar, :jenis_pembayaran, 'lunas'
            )
        ");
        $stmtTrx->execute([
            'id_karyawan'      => $idPetugas,
            'id_pesanan'       => $idPesananBaru,
            'jumlah_bayar'     => $totalHarga,
            'jenis_pembayaran' => $metodePembayaran,
        ]);
    }

    $pdo->commit();

    $_SESSION['flash_sukses'] = "Pesanan {$kodePesanan} berhasil dibuat!";
    header('Location: ' . $base . 'transaksi/sukses?id=' . $idPesananBaru);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Terjadi kesalahan sistem saat membuat pesanan: ' . $e->getMessage();
    header('Location: ' . $base . 'transaksi/tambah');
    exit;
}
