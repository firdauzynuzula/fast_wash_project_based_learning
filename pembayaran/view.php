<?php
/**
 * Fast Wash - View Modul Pembayaran
 * Template antarmuka presisi sesuai mockup Figma (Fast Wash - Pembayaran (Pemilik).png)
 * Menerima data dari pembayaran_controller_index():
 * $kpi, $riwayatTransaksi, $filter, $page, $totalPages, $totalRiwayat, $isPemilik.
 */

// Inisialisasi variabel defensif (mencegah galat PHP Notice / Warning: Undefined variable)
$base              = $base ?? './';
$kpi               = (isset($kpi) && is_array($kpi)) ? $kpi : [];
$riwayatTransaksi  = (isset($riwayatTransaksi) && is_array($riwayatTransaksi)) ? $riwayatTransaksi : [];
$filter            = (isset($filter) && is_array($filter)) ? $filter : [];
$page              = isset($page) ? max(1, (int) $page) : 1;
$totalRiwayat      = isset($totalRiwayat) ? (int) $totalRiwayat : count($riwayatTransaksi);
$totalPages        = isset($totalPages) ? max(1, (int) $totalPages) : 1;
$isPemilik         = $isPemilik ?? (in_array(($_SESSION['role'] ?? ''), ['pemilik', 'admin'], true));
$flash_sukses      = $flash_sukses ?? ($_SESSION['flash_sukses'] ?? null);
$flash_error       = $flash_error ?? ($_SESSION['flash_error'] ?? null);

if (!function_exists('format_rupiah')) {
    function format_rupiah(float|int|null $angka, bool $spasi = false): string
    {
        return 'Rp' . ($spasi ? ' ' : '') . number_format((float) ($angka ?? 0), 0, ',', '.');
    }
}

// Breadcrumb Top Header Bar sesuai mockup Figma
$breadcrumb = [
    ['label' => 'Pelanggan', 'url' => 'pelanggan/list'],
    ['label' => 'Daftar Pembayaran', 'url' => ''],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="space-y-7 pb-12">

    <!-- Notifikasi Flash Sesi (Flowbite Alert) -->
    <?php if (!empty($flash_sukses)): ?>
        <div id="alert-sukses" class="flex items-center p-4 text-emerald-800 rounded-2xl bg-emerald-50 border border-emerald-200" role="alert">
            <svg class="shrink-0 w-5 h-5 me-3" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
            </svg>
            <div class="text-sm font-medium flex-1">
                <?= e($flash_sukses) ?>
            </div>
            <button type="button" class="ms-auto -mx-1.5 -my-1.5 bg-emerald-50 text-emerald-500 rounded-lg p-1.5 hover:bg-emerald-100 inline-flex items-center justify-center h-8 w-8" data-dismiss-target="#alert-sukses" aria-label="Tutup">
                <span class="sr-only">Tutup</span>
                <svg class="w-3 h-3" fill="none" viewBox="0 0 14 14"><path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/></svg>
            </button>
        </div>
    <?php endif; ?>

    <?php if (!empty($flash_error)): ?>
        <div id="alert-error" class="flex items-center p-4 text-rose-800 rounded-2xl bg-rose-50 border border-rose-200" role="alert">
            <svg class="shrink-0 w-5 h-5 me-3" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
            </svg>
            <div class="text-sm font-medium flex-1">
                <?= e($flash_error) ?>
            </div>
            <button type="button" class="ms-auto -mx-1.5 -my-1.5 bg-rose-50 text-rose-500 rounded-lg p-1.5 hover:bg-rose-100 inline-flex items-center justify-center h-8 w-8" data-dismiss-target="#alert-error" aria-label="Tutup">
                <span class="sr-only">Tutup</span>
                <svg class="w-3 h-3" fill="none" viewBox="0 0 14 14"><path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/></svg>
            </button>
        </div>
    <?php endif; ?>

    <!-- Ringkasan Kartu KPI (Persis Fast Wash - Pembayaran (Pemilik).png) -->
    <section class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3 pt-1" aria-label="Ringkasan pembayaran">
        <div class="rounded-3xl border border-slate-100 bg-white px-7 py-6 shadow-[0_6px_20px_rgba(15,23,42,0.05)]">
            <p class="text-sm font-medium text-slate-500">Diterima hari ini</p>
            <p class="mt-3 text-4xl font-extrabold tracking-tight text-slate-900">
                <?= format_rupiah($kpi['diterima_hari_ini'] ?? 0, true) ?>
            </p>
        </div>

        <div class="rounded-3xl border border-slate-100 bg-white px-7 py-6 shadow-[0_6px_20px_rgba(15,23,42,0.05)]">
            <p class="text-sm font-medium text-slate-500">Belum dibayar</p>
            <p class="mt-3 text-4xl font-extrabold tracking-tight text-[#d97706]">
                <?= format_rupiah($kpi['belum_dibayar'] ?? 0, true) ?>
            </p>
        </div>

        <div class="rounded-3xl border border-slate-100 bg-white px-7 py-6 shadow-[0_6px_20px_rgba(15,23,42,0.05)] sm:col-span-2 xl:col-span-1">
            <p class="text-sm font-medium text-slate-500">Transaksi</p>
            <p class="mt-3 text-4xl font-extrabold tracking-tight text-slate-900">
                <?= (int) ($kpi['transaksi_hari_ini'] ?? 0) ?>
            </p>
        </div>
    </section>

    <!-- Info Banner Audit Trail (Persis Fast Wash - Pembayaran (Pemilik).png) -->
    <div class="flex items-center gap-4 rounded-2xl sm:rounded-full border border-[#d3e4f8] bg-[#e3eefc] px-6 py-4 text-[#0a6fd6]" role="note">
        <svg class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="4.5" y="10.5" width="15" height="10.5" rx="2.5"/>
            <path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/>
        </svg>
        <p class="text-sm font-medium">
            Riwayat transaksi bersifat permanen dan tidak dapat dihapus. Koreksi dicatat sebagai transaksi baru.
        </p>
    </div>

    <!-- Tabel Pembayaran (Persis Fast Wash - Pembayaran (Pemilik).png) -->
    <section class="overflow-hidden rounded-3xl border border-slate-100 bg-white shadow-[0_6px_20px_rgba(15,23,42,0.05)]" aria-label="Daftar pembayaran">
        <div class="overflow-x-auto">
            <table class="w-full min-w-175 text-left text-sm">
                <thead class="bg-[#0085ff] text-white">
                    <tr>
                        <th scope="col" class="py-5 pl-9 pr-4 font-semibold text-sm">No. Pesanan</th>
                        <th scope="col" class="px-4 py-5 font-semibold text-sm">Pelanggan</th>
                        <th scope="col" class="px-4 py-5 font-semibold text-sm">Metode</th>
                        <th scope="col" class="px-4 py-5 font-semibold text-sm">Tanggal</th>
                        <th scope="col" class="px-4 py-5 font-semibold text-sm">Jumlah</th>
                        <th scope="col" class="px-4 py-5 pr-9 font-semibold text-sm">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($riwayatTransaksi)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-12 text-slate-400">
                                <svg class="w-10 h-10 mx-auto mb-2 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                Tidak ada data pembayaran.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($riwayatTransaksi as $p): ?>
                            <?php
                            $lunas = (($p['status_transaksi'] ?? '') === 'lunas');
                            // Status badge persis mockup Figma
                            $badge = $lunas
                                ? 'bg-[#dcfce7] text-[#15803d]'
                                : 'bg-[#fef3c7] text-[#b45309]';
                            $statusLabel = $lunas ? 'Lunas' : 'Belum bayar';
                            $metodeLabel = ucfirst((string) ($p['jenis_pembayaran'] ?? 'tunai'));
                            $tglLabel    = !empty($p['tanggal_bayar']) ? date('d M', strtotime($p['tanggal_bayar'])) : '-';
                            ?>
                            <tr class="transition hover:bg-slate-50/70">
                                <td class="py-6 pl-9 pr-4 font-medium text-slate-800">
                                    <a href="<?= $base ?>pesanan/detail?id=<?= (int)($p['id_pesanan'] ?? 0) ?>" class="text-slate-900 hover:text-[#0085ff] font-medium">
                                        <?= e($p['kode_pesanan'] ?? '-') ?>
                                    </a>
                                </td>
                                <td class="px-4 py-6 font-medium text-slate-700">
                                    <?= e($p['nama_pelanggan'] ?? '-') ?>
                                </td>
                                <td class="px-4 py-6 text-slate-500">
                                    <?= e($metodeLabel) ?>
                                </td>
                                <td class="px-4 py-6 text-slate-500">
                                    <?= e($tglLabel) ?>
                                </td>
                                <td class="px-4 py-6 font-medium text-slate-800">
                                    <?= format_rupiah((float) ($p['jumlah_bayar'] ?? 0), false) ?>
                                </td>
                                <td class="px-4 py-6 pr-9">
                                    <span class="inline-block rounded-full px-3.5 py-1.5 text-xs font-semibold <?= $badge ?>">
                                        <?= e($statusLabel) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Paginasi Persis Mockup Figma (Fast Wash - Pembayaran (Pemilik).png) -->
        <div class="flex flex-col gap-4 border-t border-slate-100 px-9 py-6 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-slate-500">
                Menampilkan <span class="font-bold text-slate-700"><?= count($riwayatTransaksi) ?></span>
                dari <span class="font-bold text-slate-700"><?= $totalRiwayat ?></span> pembayaran
            </p>

            <nav aria-label="Paginasi" class="flex items-center gap-2">
                <?php
                $queryParams = is_array($filter) ? array_filter($filter) : [];
                ?>

                <!-- Tombol Sebelumnya -->
                <?php if ($page > 1): ?>
                    <?php $queryParams['page'] = $page - 1; ?>
                    <a href="<?= $base ?>pembayaran?<?= http_build_query($queryParams) ?>"
                       class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 transition-colors">
                        Sebelumnya
                    </a>
                <?php else: ?>
                    <span class="cursor-not-allowed rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-400">
                        Sebelumnya
                    </span>
                <?php endif; ?>

                <!-- Tombol Nomor Halaman -->
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php $queryParams['page'] = $i; ?>
                    <?php if ($i === $page): ?>
                        <span aria-current="page"
                              class="flex size-10 items-center justify-center rounded-xl bg-[#0085ff] text-sm font-semibold text-white shadow-xs">
                            <?= $i ?>
                        </span>
                    <?php else: ?>
                        <a href="<?= $base ?>pembayaran?<?= http_build_query($queryParams) ?>"
                           class="flex size-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50 transition-colors">
                            <?= $i ?>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>

                <!-- Tombol Berikutnya -->
                <?php if ($page < $totalPages): ?>
                    <?php $queryParams['page'] = $page + 1; ?>
                    <a href="<?= $base ?>pembayaran?<?= http_build_query($queryParams) ?>"
                       class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 transition-colors">
                        Berikutnya
                    </a>
                <?php else: ?>
                    <span class="cursor-not-allowed rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-400">
                        Berikutnya
                    </span>
                <?php endif; ?>
            </nav>
        </div>
    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
