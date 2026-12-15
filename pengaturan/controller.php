<?php
/**
 * Fast Wash - Controller Modul Pengaturan
 * Mengelola tampilan daftar layanan, validasi form, proteksi CSRF, audit trail, dan aksi CRUD.
 */

/**
 * Menyimpan pesan notifikasi sesi untuk ditampilkan sebagai Flowbite Alert di halaman Pengaturan.
 *
 * @param string $tipe  Nilai: 'sukses' | 'info' | 'gagal'
 * @param string $judul
 * @param string $pesan
 * @return void
 */
function pengaturan_set_flash(string $tipe, string $judul, string $pesan): void
{
    $_SESSION['flash_layanan'] = [
        'tipe'  => $tipe,
        'judul' => $judul,
        'pesan' => $pesan,
    ];
}

/**
 * Mengalihkan permintaan kembali ke halaman utama Pengaturan dan menghentikan eksekusi.
 *
 * @param string $base
 * @return never
 */
function pengaturan_redirect_index(string $base): never
{
    header('Location: ' . $base . 'pengaturan');
    exit;
}

/**
 * Memvalidasi dan menormalkan payload formulir tambah/edit layanan.
 *
 * @param array $post
 * @return array{ok: bool, error: ?string, data: array}
 */
function pengaturan_validasi_form(array $post): array
{
    $nama = trim((string) ($post['nama_layanan'] ?? ''));
    if ($nama === '') {
        return ['ok' => false, 'error' => 'Nama layanan wajib diisi.', 'data' => []];
    }
    if (mb_strlen($nama) > 100) {
        return ['ok' => false, 'error' => 'Nama layanan maksimal 100 karakter.', 'data' => []];
    }

    $deskripsi = trim((string) ($post['deskripsi'] ?? ''));
    if (mb_strlen($deskripsi) > 255) {
        return ['ok' => false, 'error' => 'Deskripsi layanan maksimal 255 karakter.', 'data' => []];
    }

    $hargaRaw = trim((string) ($post['harga'] ?? ''));
    if ($hargaRaw === '') {
        $hargaRaw = trim((string) ($post['harga_view'] ?? ''));
    }
    if ($hargaRaw === '') {
        return ['ok' => false, 'error' => 'Harga layanan wajib diisi.', 'data' => []];
    }
    // Periksa tanda minus sebelum menghapus pemisah ribuan agar nilai negatif tidak lolos menjadi positif.
    if (str_contains($hargaRaw, '-')) {
        return ['ok' => false, 'error' => 'Harga layanan tidak boleh bernilai negatif.', 'data' => []];
    }
    $hargaClean = str_replace(['.', ' '], '', $hargaRaw);
    if (!preg_match('/^\d+$/', $hargaClean)) {
        return ['ok' => false, 'error' => 'Format harga layanan tidak valid.', 'data' => []];
    }
    $harga = (int) $hargaClean;
    if ($harga < 0 || strlen($hargaClean) > 10) {
        return ['ok' => false, 'error' => 'Nilai harga layanan di luar batas yang diperbolehkan.', 'data' => []];
    }

    $satuan = trim((string) ($post['satuan'] ?? ''));
    if ($satuan === '') {
        return ['ok' => false, 'error' => 'Satuan layanan wajib diisi.', 'data' => []];
    }
    if (mb_strlen($satuan) > 30) {
        return ['ok' => false, 'error' => 'Satuan layanan maksimal 30 karakter.', 'data' => []];
    }

    $durasiRaw = trim((string) ($post['durasi_jam'] ?? ''));
    if ($durasiRaw === '' || !preg_match('/^\d+$/', $durasiRaw)) {
        return ['ok' => false, 'error' => 'Estimasi durasi jam wajib berupa bilangan bulat >= 0.', 'data' => []];
    }
    $durasiJam = (int) $durasiRaw;
    if ($durasiJam < 0 || $durasiJam > 8760) {
        return ['ok' => false, 'error' => 'Estimasi durasi jam di luar batas yang diperbolehkan.', 'data' => []];
    }

    $statusRaw = strtolower(trim((string) ($post['is_active'] ?? 'aktif')));
    if (in_array($statusRaw, ['aktif', '1', 'true'], true)) {
        $isActive = true;
    } elseif (in_array($statusRaw, ['nonaktif', '0', 'false'], true)) {
        $isActive = false;
    } else {
        return ['ok' => false, 'error' => 'Status aktif layanan tidak valid.', 'data' => []];
    }

    return [
        'ok'    => true,
        'error' => null,
        'data'  => [
            'nama_layanan' => $nama,
            'deskripsi'    => $deskripsi,
            'harga'        => $harga,
            'satuan'       => $satuan,
            'durasi_jam'   => $durasiJam,
            'is_active'    => $isActive,
        ],
    ];
}

/**
 * Handler halaman utama Pengaturan Tarif & Layanan (GET /pengaturan).
 *
 * @param PDO $pdo
 * @param string $base
 * @return void
 */
function pengaturan_controller_index(PDO $pdo, string $base): void
{
    $flash = $_SESSION['flash_layanan'] ?? null;
    unset($_SESSION['flash_layanan']);

    try {
        $daftarLayanan = pengaturan_ambil_semua_layanan($pdo);
    } catch (PDOException $e) {
        error_log('Gagal mengambil data layanan di Pengaturan: ' . $e->getMessage());
        $daftarLayanan = [];
        if ($flash === null) {
            $flash = [
                'tipe'  => 'gagal',
                'judul' => 'Gagal Memuat Data',
                'pesan' => 'Terjadi kesalahan saat membaca katalog layanan dari database.',
            ];
        }
    }

    $title = 'Pengaturan';
    $breadcrumb = [
        ['label' => 'Pengaturan', 'url' => ''],
    ];

    require __DIR__ . '/view.php';
}

/**
 * Handler tambah layanan baru (POST /pengaturan/proses_tambah).
 *
 * @param PDO $pdo
 * @param string $base
 * @return void
 */
function pengaturan_controller_tambah(PDO $pdo, string $base): void
{
    csrf_check();

    $validasi = pengaturan_validasi_form($_POST);
    if (!$validasi['ok']) {
        pengaturan_set_flash('gagal', 'Validasi Gagal', (string) $validasi['error']);
        pengaturan_redirect_index($base);
    }

    $data = $validasi['data'];

    try {
        if (pengaturan_cek_nama_duplikat($pdo, $data['nama_layanan'])) {
            pengaturan_set_flash('gagal', 'Gagal Menyimpan', "Nama layanan \"{$data['nama_layanan']}\" sudah digunakan.");
            pengaturan_redirect_index($base);
        }

        $idBaru = pengaturan_tambah_layanan($pdo, $data);
        $hargaFmt = number_format((float) $data['harga'], 0, ',', '.');
        catat_log_aktifitas(
            $pdo,
            'Pengaturan',
            'TAMBAH_LAYANAN',
            "Menambahkan layanan baru #{$idBaru}: {$data['nama_layanan']} (Rp {$hargaFmt}/{$data['satuan']}, {$data['durasi_jam']} jam)"
        );

        pengaturan_set_flash('sukses', 'Berhasil', "Layanan \"{$data['nama_layanan']}\" berhasil ditambahkan ke katalog.");
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            pengaturan_set_flash('gagal', 'Gagal Menyimpan', "Nama layanan \"{$data['nama_layanan']}\" sudah digunakan.");
        } else {
            error_log('Gagal menambah layanan: ' . $e->getMessage());
            pengaturan_set_flash('gagal', 'Gagal Menyimpan', 'Terjadi kesalahan saat menyimpan layanan baru ke database.');
        }
    }

    pengaturan_redirect_index($base);
}

/**
 * Handler ubah data layanan (POST /pengaturan/proses_edit).
 *
 * @param PDO $pdo
 * @param string $base
 * @return void
 */
function pengaturan_controller_edit(PDO $pdo, string $base): void
{
    csrf_check();

    $id = (int) ($_POST['id_layanan'] ?? 0);
    if ($id <= 0 || pengaturan_ambil_layanan_by_id($pdo, $id) === null) {
        pengaturan_set_flash('gagal', 'Gagal Memperbarui', 'Layanan tidak ditemukan.');
        pengaturan_redirect_index($base);
    }

    $validasi = pengaturan_validasi_form($_POST);
    if (!$validasi['ok']) {
        pengaturan_set_flash('gagal', 'Validasi Gagal', (string) $validasi['error']);
        pengaturan_redirect_index($base);
    }

    $data = $validasi['data'];

    try {
        if (pengaturan_cek_nama_duplikat($pdo, $data['nama_layanan'], $id)) {
            pengaturan_set_flash('gagal', 'Gagal Memperbarui', "Nama layanan \"{$data['nama_layanan']}\" sudah digunakan layanan lain.");
            pengaturan_redirect_index($base);
        }

        $berhasil = pengaturan_ubah_layanan($pdo, $id, $data);
        if (!$berhasil) {
            pengaturan_set_flash('gagal', 'Gagal Memperbarui', 'Layanan tidak ditemukan atau sudah dihapus.');
            pengaturan_redirect_index($base);
        }

        $hargaFmt = number_format((float) $data['harga'], 0, ',', '.');
        catat_log_aktifitas(
            $pdo,
            'Pengaturan',
            'EDIT_LAYANAN',
            "Memperbarui layanan #{$id}: {$data['nama_layanan']} (Rp {$hargaFmt}/{$data['satuan']}, {$data['durasi_jam']} jam)"
        );

        pengaturan_set_flash('sukses', 'Berhasil', "Perubahan pada layanan \"{$data['nama_layanan']}\" berhasil disimpan.");
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            pengaturan_set_flash('gagal', 'Gagal Memperbarui', "Nama layanan \"{$data['nama_layanan']}\" sudah digunakan layanan lain.");
        } else {
            error_log('Gagal memperbarui layanan: ' . $e->getMessage());
            pengaturan_set_flash('gagal', 'Gagal Memperbarui', 'Terjadi kesalahan saat memperbarui data layanan.');
        }
    }

    pengaturan_redirect_index($base);
}

/**
 * Handler hapus layanan hibrida: hard delete atau soft delete (POST /pengaturan/hapus).
 *
 * @param PDO $pdo
 * @param string $base
 * @return void
 */
function pengaturan_controller_hapus(PDO $pdo, string $base): void
{
    csrf_check();

    $id = (int) ($_POST['id_layanan'] ?? 0);
    if ($id <= 0) {
        pengaturan_set_flash('gagal', 'Gagal Menghapus', 'Layanan tidak ditemukan.');
        pengaturan_redirect_index($base);
    }

    try {
        $hasil = pengaturan_hapus_layanan($pdo, $id);
    } catch (PDOException $e) {
        error_log('Gagal menghapus layanan: ' . $e->getMessage());
        pengaturan_set_flash('gagal', 'Gagal Menghapus', 'Terjadi kesalahan saat menghapus layanan dari database.');
        pengaturan_redirect_index($base);
    }

    $status = $hasil['status'];
    $nama   = (string) ($hasil['layanan']['nama_layanan'] ?? '');

    if ($status === 'hard_deleted') {
        catat_log_aktifitas(
            $pdo,
            'Pengaturan',
            'HAPUS_LAYANAN',
            "Menghapus permanen layanan #{$id}: {$nama}"
        );
        pengaturan_set_flash('sukses', 'Berhasil', "Layanan \"{$nama}\" berhasil dihapus dari katalog.");
    } elseif ($status === 'soft_deleted') {
        catat_log_aktifitas(
            $pdo,
            'Pengaturan',
            'HAPUS_LAYANAN',
            "Mengarsipkan (soft delete) layanan #{$id}: {$nama} karena masih memiliki riwayat pesanan"
        );
        pengaturan_set_flash(
            'info',
            'Layanan Diarsipkan',
            "Layanan \"{$nama}\" diarsipkan (soft delete) karena memiliki riwayat pesanan. Data nota historis tetap terjaga."
        );
    } else {
        pengaturan_set_flash('gagal', 'Gagal Menghapus', 'Layanan tidak ditemukan.');
    }

    pengaturan_redirect_index($base);
}
