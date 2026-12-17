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
        kembaliError('Silakan pilih pelanggan atau isi nama pelanggan baru.');
    }
    if ($teleponBaru === '') {
        kembaliError('Nomor WhatsApp pelanggan baru wajib diisi.');
    }
}

/* ---------- Daftar pesanan (form bisa lebih dari 1) ---------- */
$orders = $_POST['orders'] ?? [];
if (!is_array($orders) || count($orders) === 0) {
    kembaliError('Data pesanan tidak ditemukan.');
}

$statusBayar = (($_POST['status_bayar'] ?? '') === 'lunas') ? 'lunas' : 'belum_lunas';

// Metode pembayaran dipilih di ringkasan pesanan (berlaku untuk semua pesanan)
$metodeBayar = strtolower(trim($_POST['metode_pembayaran'] ?? 'tunai'));
if (!in_array($metodeBayar, ['tunai', 'qris', 'transfer'], true)) {
    $metodeBayar = 'tunai';
}

$stmtLay = $pdo->prepare("SELECT id_layanan, nama_layanan, harga, durasi_jam FROM layanan WHERE id_layanan = :id");
$items = [];

foreach ($orders as $o) {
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

    $metode = $metodeBayar;

    $statusItem = isset($o['status_bayar'])
        ? (($o['status_bayar'] === 'lunas') ? 'lunas' : 'belum_lunas')
        : $statusBayar;
    $harga      = (float) $lay['harga'];
    $durasiJam  = (int) ($lay['durasi_jam'] ?: 24);
    $totalItem  = round($qty * $harga, 2);
    $catatan    = trim($o['catatan'] ?? '');

    $items[] = [
        'id_layanan'   => $idLayanan,
        'qty'          => $qty,
        'harga'        => $harga,
        'total'        => $totalItem,
        'jam'          => $durasiJam,
        'metode'       => $metode,
        'status_bayar' => $statusItem,
        'catatan'      => $catatan,
    ];
}

/* ---------- Petugas / Pengguna ---------- */
$idPengguna = ambil_id_pengguna_sesi($pdo);
if (!$idPengguna) {
    $idPengguna = (int) $pdo->query("SELECT id_pengguna FROM pengguna ORDER BY id_pengguna ASC LIMIT 1")->fetchColumn() ?: 1;
}

/* ---------- Simpan (satu transaksi untuk semua pesanan) ---------- */
try {
    $pdo->beginTransaction();

    if ($idPelanggan <= 0) {
        $stmtNew = $pdo->prepare("INSERT INTO pelanggan (nama, no_telepon, tanggal_daftar) VALUES (:nama, :telp, NOW()) RETURNING id_pelanggan");
        $stmtNew->execute(['nama' => $namaBaru, 'telp' => $teleponBaru]);
        $idPelanggan = (int) $stmtNew->fetchColumn();

        catat_log_aktifitas(
            $pdo,
            'Operasional',
            'TAMBAH_PELANGGAN',
            "Mendaftarkan pelanggan baru {$namaBaru} ({$teleponBaru})"
        );
    }

    $stmtPesanan = $pdo->prepare("
        INSERT INTO pesanan (
            id_pelanggan, id_pengguna, kode_pesanan, tanggal_pesan,
            estimasi_selesai, status, total_harga, status_bayar, catatan, token_nota
        ) VALUES (
            :id_pelanggan, :id_pengguna, :kode_pesanan, NOW(),
            :estimasi_selesai, 'diterima', :total_harga, :status_bayar, :catatan, :token_nota
        ) RETURNING id_pesanan
    ");
    $stmtDetail = $pdo->prepare("
        INSERT INTO detail_pesanan (id_pesanan, id_layanan, qty, harga_satuan)
        VALUES (:id_pesanan, :id_layanan, :qty, :harga_satuan)
    ");
    $stmtRiwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, status, waktu)
        VALUES (:id_pesanan, 'diterima', NOW())
    ");
    $stmtCekKode = $pdo->prepare("SELECT 1 FROM pesanan WHERE kode_pesanan = :k");

    $stmtTrx = $pdo->prepare("
        INSERT INTO riwayat_transaksi (id_pengguna, id_pesanan, jumlah_bayar, jenis_pembayaran, status_transaksi, tanggal_bayar)
        VALUES (:id_pengguna, :id_pesanan, :jumlah, :jenis, 'lunas', NOW())
    ");

    // Cari nomor urut pesanan berikutnya berbasis angka terbesar di kode_pesanan atau id_pesanan
    $stmtMaxKode = $pdo->query("SELECT kode_pesanan FROM pesanan WHERE kode_pesanan ~ '^#FW[0-9]{2}[0-9]+' ORDER BY id_pesanan DESC LIMIT 50");
    $allCodes = $stmtMaxKode->fetchAll(PDO::FETCH_COLUMN);
    $maxNum = 0;
    foreach ($allCodes as $c) {
        if (preg_match('/^#FW[0-9]{2}([0-9]{3,})(?:-[0-9]+)?$/', (string) $c, $m)) {
            $numVal = (int) $m[1];
            if ($numVal > $maxNum) {
                $maxNum = $numVal;
            }
        }
    }
    $maxId = (int) $pdo->query("SELECT COALESCE(MAX(id_pesanan), 0) FROM pesanan")->fetchColumn();
    $nextNum = max($maxNum, $maxId) + 1;
    $baseKode = '#FW' . date('y') . sprintf('%03d', $nextNum);

    // Pastikan tidak ada bentrokan kode
    while (true) {
        $stmtCekKode->execute(['k' => $baseKode]);
        if (!$stmtCekKode->fetch()) {
            $stmtCekSub = $pdo->prepare("SELECT 1 FROM pesanan WHERE kode_pesanan LIKE :pfx LIMIT 1");
            $stmtCekSub->execute(['pfx' => $baseKode . '-%']);
            if (!$stmtCekSub->fetch()) {
                break;
            }
        }
        $nextNum++;
        $baseKode = '#FW' . date('y') . sprintf('%03d', $nextNum);
    }

    $tokenNota = bin2hex(random_bytes(16));
    $isMulti = count($items) > 1;
    $idsBaru = [];

    // Simpan pesanan: jika 1 layanan pakai kode induk, jika multi layanan pakai Sub-ID (#FWYYNNN-1, #FWYYNNN-2)
    foreach ($items as $idx => $it) {
        $kodePesanan = $isMulti ? ($baseKode . '-' . ($idx + 1)) : $baseKode;

        $catatanFinal = $it['catatan'] !== '' ? $it['catatan'] : null;

        $stmtPesanan->execute([
            'id_pelanggan'     => $idPelanggan,
            'id_pengguna'      => $idPengguna,
            'kode_pesanan'     => $kodePesanan,
            'estimasi_selesai' => date('Y-m-d H:i:s', strtotime("+{$it['jam']} hours")),
            'total_harga'      => $it['total'],
            'status_bayar'     => $it['status_bayar'],
            'catatan'          => $catatanFinal,
            'token_nota'       => $tokenNota,
        ]);
        $idPesananSub = (int) $stmtPesanan->fetchColumn();

        $stmtDetail->execute([
            'id_pesanan'   => $idPesananSub,
            'id_layanan'   => $it['id_layanan'],
            'qty'          => $it['qty'],
            'harga_satuan' => $it['harga'],
        ]);

        $stmtRiwayat->execute([
            'id_pesanan' => $idPesananSub,
        ]);

        if ($it['status_bayar'] === 'lunas') {
            $stmtTrx->execute([
                'id_pengguna' => $idPengguna,
                'id_pesanan'  => $idPesananSub,
                'jumlah'      => $it['total'],
                'jenis'       => $metodeBayar,
            ]);
        }

        catat_log_aktifitas(
            $pdo,
            'Status Pesanan',
            'BUAT_PESANAN',
            "Membuat pesanan baru {$kodePesanan} (Total: Rp " . number_format($it['total'], 0, ',', '.') . ", Status Bayar: {$it['status_bayar']})"
        );

        $idsBaru[] = $idPesananSub;
    }

    $pdo->commit();

    $idsBaruParam = implode(',', $idsBaru);
    $_SESSION['pesanan_baru_auto_wa'] = $idsBaruParam;

    header('Location: ' . $base . 'pesanan/sukses?ids=' . $idsBaruParam);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    kembaliError('Terjadi kesalahan sistem saat membuat pesanan: ' . $e->getMessage());
}