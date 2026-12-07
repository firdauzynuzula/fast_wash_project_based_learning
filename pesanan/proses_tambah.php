<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

function kembaliError(string $pesan): void
{
    global $base;
    $_SESSION['flash_error'] = $pesan;
    header('Location: ' . $base . 'pesanan/tambah');
    exit;
}

/* ---------- Pelanggan ---------- */
$idPelanggan = (int) ($_POST['id_pelanggan'] ?? 0);
$namaBaru    = trim($_POST['nama_baru'] ?? '');
$teleponBaru = trim($_POST['telepon_baru'] ?? '');

if ($idPelanggan <= 0) {
    if ($namaBaru === '') {
        kembaliError('Silakan masukan data pelanggan.');
    }
    if ($teleponBaru === '') {
        kembaliError('Nomor WhatsApp pelanggan baru wajib diisi.');
    }
}

if ($idPelanggan > 0) {
    $stmtPelanggan = $pdo->prepare("
        SELECT u.id_pengguna
          FROM pengguna u
          JOIN role r ON r.id_role = u.id_role
         WHERE u.id_pengguna = :id
           AND r.nama_role = 'pelanggan'
           AND u.is_active = TRUE
    ");
    $stmtPelanggan->execute(['id' => $idPelanggan]);
    if (!$stmtPelanggan->fetchColumn()) {
        kembaliError('Pelanggan yang dipilih tidak valid atau tidak aktif.');
    }
}

/* ---------- Daftar pesanan (form bisa lebih dari 1) ---------- */
$orders = $_POST['orders'] ?? [];
if (!is_array($orders) || count($orders) === 0) {
    kembaliError('Data pesanan tidak ditemukan.');
}

$statusBayar = (($_POST['status_bayar'] ?? '') === 'lunas') ? 'lunas' : 'belum_lunas';

// Metode pembayaran hanya wajib dipilih jika pelanggan membayar saat membuat pesanan.
$metodeBayar = strtolower(trim($_POST['metode_pembayaran'] ?? ''));
if ($statusBayar === 'lunas' && !in_array($metodeBayar, ['tunai', 'qris', 'transfer'], true)) {
    kembaliError('Silakan pilih metode pembayaran.');
}
if ($statusBayar !== 'lunas') {
    $metodeBayar = null;
}

// Ambil layanan cepat dari tabel layanan (jika aktif)
$layananCepatRow = $pdo->query("
    SELECT id_layanan, harga
      FROM layanan
     WHERE is_active = TRUE
       AND satuan = 'paket'
       AND nama_layanan ILIKE '%Cepat%'
     ORDER BY id_layanan ASC
     LIMIT 1
")->fetch();

if (!$layananCepatRow && array_filter($orders, static fn($order): bool => is_array($order) && !empty($order['layanan_cepat']))) {
    kembaliError('Layanan Cepat belum tersedia. Tambahkan layanan tersebut di katalog sebelum membuat pesanan kilat.');
}

$stmtLay = $pdo->prepare("
    SELECT id_layanan, nama_layanan, harga, durasi_jam
      FROM layanan
     WHERE id_layanan = :id AND is_active = TRUE
");
$items = [];

foreach ($orders as $o) {
    if (!is_array($o)) {
        kembaliError('Format rincian pesanan tidak valid.');
    }

    $idLayanan = (int) ($o['id_layanan'] ?? 0);
    $qty       = (float) ($o['qty'] ?? 0);

    if ($qty < 0.5) {
        kembaliError('Berat cucian minimal 0.5 kg.');
    }

    $stmtLay->execute(['id' => $idLayanan]);
    $lay = $stmtLay->fetch();
    if (!$lay) {
        kembaliError('Layanan yang dipilih tidak valid.');
    }

    $isExpress  = !empty($o['layanan_cepat']);
    $harga      = (float) $lay['harga'];
    $durasiJam  = (int) ($lay['durasi_jam'] ?: 24);
    $hargaCepat = $layananCepatRow ? (float) $layananCepatRow['harga'] : 0.00;
    $biayaCepat = $isExpress ? $hargaCepat : 0.00;
    $catatan    = trim($o['catatan'] ?? '');

    $items[] = [
        'id_layanan'       => $idLayanan,
        'nama_layanan'     => $lay['nama_layanan'],
        'qty'              => $qty,
        'harga'            => $harga,
        'id_layanan_cepat' => ($isExpress && $layananCepatRow) ? (int) $layananCepatRow['id_layanan'] : 0,
        'harga_cepat'      => $hargaCepat,
        'total'            => round($qty * $harga + $biayaCepat, 2),
        'jam'              => $isExpress ? 6 : $durasiJam,
        'express'          => $isExpress,
        'metode'           => $metodeBayar,
        'catatan'          => $catatan,
    ];
}

/* ---------- Petugas / Karyawan (tabel pengguna) ---------- */
$idPetugas = ambil_id_petugas($pdo);

/* ---------- Simpan (satu transaksi untuk semua pesanan) ---------- */
try {
    $pdo->beginTransaction();

    if ($idPelanggan <= 0) {
        $telBersih = normalisasi_telepon($teleponBaru) ?: $teleponBaru;
        $stmtCekTel = $pdo->prepare("
            SELECT u.id_pengguna
              FROM pengguna u
              JOIN role r ON r.id_role = u.id_role
             WHERE u.no_telepon = :telp
               AND r.nama_role = 'pelanggan'
               AND u.is_active = TRUE
             LIMIT 1
        ");
        $stmtCekTel->execute([':telp' => $telBersih]);
        $existingPel = $stmtCekTel->fetchColumn();

        if ($existingPel) {
            $idPelanggan = (int) $existingPel;
        } else {
            $idRolePelanggan = (int) ($pdo->query("SELECT id_role FROM role WHERE nama_role = 'pelanggan' LIMIT 1")->fetchColumn() ?: 3);
            $stmtNew = $pdo->prepare("
                INSERT INTO pengguna (id_role, nama, no_telepon, is_active, waktu_dibuat)
                VALUES (:id_role, :nama, :telp, TRUE, NOW())
                RETURNING id_pengguna
            ");
            $stmtNew->execute([
                'id_role' => $idRolePelanggan,
                'nama'    => $namaBaru,
                'telp'    => $telBersih,
            ]);
            $idPelanggan = (int) $stmtNew->fetchColumn();
        }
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
    $stmtDetail = $pdo->prepare("
        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan, catatan)
        VALUES (:id_pesanan, :id_layanan, :qty, :harga_satuan, :catatan)
    ");
    $stmtRiwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
        VALUES (:id_pesanan, :id_karyawan, 'diterima', NOW())
    ");
    $stmtCekKode = $pdo->prepare("SELECT 1 FROM pesanan WHERE kode_pesanan = :k");

    $stmtTrx = $pdo->prepare("
        INSERT INTO riwayat_transaksi (id_karyawan, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi)
        VALUES (:id_karyawan, :id_pesanan, NOW(), :jumlah, :jenis, 'lunas')
    ");
    $stmtLog = $pdo->prepare("
        INSERT INTO log_aktifitas (id_pengguna, id_pesanan, waktu, kategori, aksi, deskripsi, ip_address)
        VALUES (:id_pengguna, :id_pesanan, NOW(), 'Status Pesanan', 'BUAT_PESANAN', :deskripsi, :ip)
    ");

    $idsBaru = [];

    foreach ($items as $it) {
        $nextNum = ((int) $pdo->query("SELECT COALESCE(MAX(id_pesanan), 0) FROM pesanan")->fetchColumn()) + 1;
        $kode = '#FW' . date('y') . sprintf('%03d', $nextNum);

        $stmtCekKode->execute(['k' => $kode]);
        if ($stmtCekKode->fetch()) {
            $kode .= '-' . rand(10, 99);
        }

        $catatanFinal = $it['catatan'];
        if ($it['express']) {
            $catatanFinal = ($catatanFinal !== '' ? $catatanFinal . ' | ' : '') . 'Layanan Cepat (6 Jam)';
        }

        $stmtPesanan->execute([
            'id_grup_pesanan' => $idGrupPesanan,
            'id_pelanggan'     => $idPelanggan,
            'kode_pesanan'     => $kode,
            'estimasi_selesai' => date('Y-m-d H:i:s', strtotime("+{$it['jam']} hours")),
            'total_harga'      => $it['total'],
            'status_bayar'     => $statusBayar,
            'catatan'          => $catatanFinal ?: null,
        ]);
        $idPesanan = (int) $stmtPesanan->fetchColumn();

        // Item layanan utama
        $stmtDetail->execute([
            'id_pesanan'   => $idPesanan,
            'id_layanan'   => $it['id_layanan'],
            'qty'          => $it['qty'],
            'harga_satuan' => $it['harga'],
            'catatan'      => $it['catatan'] ?: null,
        ]);

        // Item tambahan Layanan Cepat di detail_pesanan (sesuai struktur layanan paket)
        if ($it['express'] && $it['id_layanan_cepat'] > 0) {
            $stmtDetail->execute([
                'id_pesanan'   => $idPesanan,
                'id_layanan'   => $it['id_layanan_cepat'],
                'qty'          => 1,
                'harga_satuan' => $it['harga_cepat'],
                'catatan'      => 'Layanan Cepat 6 jam',
            ]);
        }

        $stmtRiwayat->execute([
            'id_pesanan'  => $idPesanan,
            'id_karyawan' => $idPetugas,
        ]);

        $stmtLog->execute([
            'id_pengguna' => $idPetugas,
            'id_pesanan'  => $idPesanan,
            'deskripsi'   => "Membuat pesanan baru {$kode} ({$it['nama_layanan']}, {$it['qty']} kg" . ($it['express'] ? ', Layanan Cepat' : '') . ')',
            'ip'          => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ]);

        if ($statusBayar === 'lunas') {
            $stmtTrx->execute([
                'id_karyawan' => $idPetugas,
                'id_pesanan'  => $idPesanan,
                'jumlah'      => $it['total'],
                'jenis'       => $it['metode'],
            ]);
        }

        $idsBaru[] = $idPesanan;
    }

    $pdo->commit();

    header('Location: ' . $base . 'pesanan/sukses?ids=' . implode(',', $idsBaru));
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    kembaliError('Terjadi kesalahan sistem saat membuat pesanan: ' . $e->getMessage());
}
