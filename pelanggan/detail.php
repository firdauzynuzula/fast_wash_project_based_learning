
<?php
$title = 'Detail Pelanggan';

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/koneksi.php';

// Ambil ID pelanggan dari URL
$idPelanggan = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idPelanggan) {
    exit('ID pelanggan tidak valid.');
}

// Ambil data pelanggan
$stmt = $pdo->prepare("
    SELECT *
    FROM pelanggan
    WHERE id_pelanggan = :id
");

$stmt->execute(['id' => $idPelanggan]);
$pelanggan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pelanggan) {
    exit('Data pelanggan tidak ditemukan.');
}

// Ambil riwayat pesanan pelanggan
$stmtPesanan = $pdo->prepare("
    SELECT
        kode_pesanan,
        tanggal_pesan,
        estimasi_selesai,
        waktu_selesai,
        status,
        total_harga,
        status_bayar
    FROM pesanan
    WHERE id_pelanggan = :id
    ORDER BY tanggal_pesan DESC
");

$stmtPesanan->execute(['id' => $idPelanggan]);
$riwayatPesanan = $stmtPesanan->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="p-6">
    <h1 class="text-2xl font-bold mb-2">
        Detail Pelanggan
    </h1>

    <p class="text-gray-500 mb-6">
        Informasi pelanggan dan riwayat pesanannya.
    </p>

    <div class="bg-white rounded-xl shadow p-5 mb-6">
        <h2 class="font-semibold text-lg mb-4">
            Informasi Pelanggan
        </h2>

        <p>
            <strong>Nama:</strong>
            <?= htmlspecialchars($pelanggan['nama']) ?>
        </p>

        <p>
            <strong>No. Telepon:</strong>
            <?= htmlspecialchars($pelanggan['no_telepon']) ?>
        </p>

        <p>
            <strong>Alamat:</strong>
            <?= htmlspecialchars($pelanggan['alamat'] ?? '-') ?>
        </p>

        <p>
            <strong>Tanggal Daftar:</strong>
            <?= htmlspecialchars($pelanggan['tanggal_daftar']) ?>
        </p>
    </div>

    <div class="bg-white rounded-xl shadow p-5">
        <h2 class="font-semibold text-lg mb-4">
            Riwayat Pesanan
        </h2>

        <p class="mb-4 text-gray-500">
            Total pesanan: <?= count($riwayatPesanan) ?>
        </p>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b">
                        <th class="p-3">Kode Pesanan</th>
                        <th class="p-3">Tanggal</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Total Harga</th>
                        <th class="p-3">Pembayaran</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($riwayatPesanan)): ?>
                        <tr>
                            <td colspan="5" class="p-4 text-center">
                                Pelanggan belum memiliki pesanan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($riwayatPesanan as $pesanan): ?>
                            <tr class="border-b">
                                <td class="p-3">
                                    <?= htmlspecialchars($pesanan['kode_pesanan']) ?>
                                </td>

                                <td class="p-3">
                                    <?= htmlspecialchars($pesanan['tanggal_pesan']) ?>
                                </td>

                                <td class="p-3">
                                    <?= htmlspecialchars($pesanan['status']) ?>
                                </td>

                                <td class="p-3">
                                    Rp <?= number_format((float) $pesanan['total_harga'], 0, ',', '.') ?>
                                </td>

                                <td class="p-3">
                                    <?= htmlspecialchars($pesanan['status_bayar']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
