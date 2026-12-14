<?php
/**
 * Fast Wash - View Modul Pengaturan Tarif & Layanan
 * Antarmuka 100% berbasis komponen Flowbite 4 + Tailwind CSS v4 (Alert, Table, Modal, Button, Badge).
 */

$base          = $base ?? './';
$daftarLayanan = (isset($daftarLayanan) && is_array($daftarLayanan)) ? $daftarLayanan : [];
$flash         = (isset($flash) && is_array($flash)) ? $flash : null;
$title         = $title ?? 'Pengaturan';
$breadcrumb    = $breadcrumb ?? [['label' => 'Pengaturan', 'url' => '']];

if (!function_exists('pengaturan_format_rupiah')) {
    function pengaturan_format_rupiah(float|int $angka): string
    {
        return 'Rp ' . number_format($angka, 0, ',', '.');
    }
}

if (!function_exists('pengaturan_ikon_layanan')) {
    /**
     * Menghasilkan ikon SVG sesuai jenis nama layanan.
     */
    function pengaturan_ikon_layanan(string $nama): string
    {
        $n = mb_strtolower($nama);
        $buka = '<svg class="w-7 h-7 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">';

        if (str_contains($n, 'kering')) {
            return $buka . '<rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="13" r="4.5"/><path d="M7 7h.01M10 7h.01"/></svg>';
        }
        if (str_contains($n, 'setrika') && !str_contains($n, 'cuci')) {
            return $buka . '<path d="M3 18h17a1.5 1.5 0 0 0 1.5-1.5C21.5 12.5 18.5 10 14.5 10H11L8.5 6.5H5A2 2 0 0 0 3 8.5V18z"/><path d="M8 14h8"/></svg>';
        }
        return $buka . '<path d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/></svg>';
    }
}

if (!function_exists('pengaturan_render_modal_form')) {
    /**
     * Merender komponen Flowbite Modal untuk form Tambah atau Edit layanan.
     */
    function pengaturan_render_modal_form(
        string $modalId,
        string $judul,
        string $formId,
        string $actionUrl,
        string $prefix,
        string $submitLabel,
        bool $includeIdField = false
    ): void {
        $judulId = $modalId . '-title';
        ?>
        <div id="<?php echo e($modalId); ?>" tabindex="-1" aria-hidden="true" aria-labelledby="<?php echo e($judulId); ?>"
             class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full">
            <div class="relative p-4 w-full max-w-lg max-h-full">
                <div class="relative bg-white rounded-2xl shadow-xl border border-slate-100">
                    <!-- Header Modal Flowbite -->
                    <div class="flex items-center justify-between p-5 border-b border-slate-100 rounded-t-2xl">
                        <h3 id="<?php echo e($judulId); ?>" class="text-lg font-bold text-slate-900">
                            <?php echo e($judul); ?>
                        </h3>
                        <button type="button"
                                data-modal-hide="<?php echo e($modalId); ?>"
                                class="text-slate-400 bg-transparent hover:bg-slate-100 hover:text-slate-900 rounded-xl text-sm w-8 h-8 ms-auto inline-flex justify-center items-center transition-colors cursor-pointer"
                                aria-label="Tutup modal">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
                            </svg>
                        </button>
                    </div>

                    <!-- Body & Form Modal Flowbite -->
                    <form id="<?php echo e($formId); ?>" action="<?php echo e($actionUrl); ?>" method="post" class="p-5 space-y-4">
                        <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
                        <?php if ($includeIdField): ?>
                            <input type="hidden" name="id_layanan" id="<?php echo e($prefix); ?>-id" value="">
                        <?php endif; ?>

                        <div>
                            <label for="<?php echo e($prefix); ?>-nama" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                Nama Layanan <span class="text-rose-500">*</span>
                            </label>
                            <input type="text"
                                   id="<?php echo e($prefix); ?>-nama"
                                   name="nama_layanan"
                                   maxlength="100"
                                   required
                                   placeholder="Contoh: Cuci + Setrika"
                                   class="bg-slate-50 border border-slate-300 text-slate-900 text-sm rounded-xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5">
                        </div>

                        <div>
                            <label for="<?php echo e($prefix); ?>-deskripsi" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                Deskripsi
                            </label>
                            <textarea id="<?php echo e($prefix); ?>-deskripsi"
                                      name="deskripsi"
                                      rows="2"
                                      maxlength="255"
                                      placeholder="Contoh: Pakaian dicuci dan disetrika rapi"
                                      class="block p-2.5 w-full text-sm text-slate-900 bg-slate-50 rounded-xl border border-slate-300 focus:ring-[#0085ff] focus:border-[#0085ff]"></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="<?php echo e($prefix); ?>-harga-view" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                    Harga <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 start-0 flex items-center ps-3.5 text-sm font-semibold text-slate-500 pointer-events-none">
                                        Rp
                                    </span>
                                    <input type="text"
                                           id="<?php echo e($prefix); ?>-harga-view"
                                           name="harga_view"
                                           inputmode="numeric"
                                           autocomplete="off"
                                           placeholder="0"
                                           required
                                           class="bg-slate-50 border border-slate-300 text-slate-900 text-sm rounded-xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full ps-10 p-2.5">
                                </div>
                                <input type="hidden" id="<?php echo e($prefix); ?>-harga" name="harga" value="">
                            </div>

                            <div>
                                <label for="<?php echo e($prefix); ?>-satuan" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                    Satuan <span class="text-rose-500">*</span>
                                </label>
                                <input type="text"
                                       id="<?php echo e($prefix); ?>-satuan"
                                       name="satuan"
                                       list="daftar-satuan"
                                       maxlength="30"
                                       value="kg"
                                       required
                                       placeholder="kg / pcs / m2"
                                       class="bg-slate-50 border border-slate-300 text-slate-900 text-sm rounded-xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="<?php echo e($prefix); ?>-durasi" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                    Estimasi Durasi (Jam) <span class="text-rose-500">*</span>
                                </label>
                                <input type="number"
                                       id="<?php echo e($prefix); ?>-durasi"
                                       name="durasi_jam"
                                       min="0"
                                       max="8760"
                                       step="1"
                                       value="24"
                                       required
                                       class="bg-slate-50 border border-slate-300 text-slate-900 text-sm rounded-xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5">
                            </div>

                            <div>
                                <label for="<?php echo e($prefix); ?>-status" class="block mb-1.5 text-sm font-semibold text-slate-700">
                                    Status
                                </label>
                                <div class="relative">
                                    <select id="<?php echo e($prefix); ?>-status"
                                            name="is_active"
                                            class="bg-slate-50 border border-slate-300 text-slate-900 text-sm rounded-xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5 pe-9 cursor-pointer">
                                        <option value="aktif">Aktif</option>
                                        <option value="nonaktif">Nonaktif</option>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-3 text-slate-500">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer Modal Flowbite -->
                        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                            <button type="button"
                                    data-modal-hide="<?php echo e($modalId); ?>"
                                    class="py-2.5 px-5 text-sm font-medium text-slate-700 focus:outline-none bg-white rounded-xl border border-slate-300 hover:bg-slate-100 hover:text-slate-900 focus:z-10 focus:ring-4 focus:ring-slate-100 transition-colors cursor-pointer">
                                Batal
                            </button>
                            <button type="submit"
                                    class="text-white bg-[#0085ff] hover:bg-[#0070d8] focus:ring-4 focus:outline-none focus:ring-blue-300 font-semibold rounded-xl text-sm px-5 py-2.5 text-center shadow-xs transition-colors cursor-pointer">
                                <?php echo e($submitLabel); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="bg-white border border-slate-100 rounded-3xl p-6 sm:p-8 shadow-xs mb-8">
    <!-- Header Kartu & Tombol Tambah Flowbite -->
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-[#0085ff] border border-blue-100">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                </svg>
                Operasional
            </span>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-2.5">
                Pengaturan Tarif &amp; Layanan
            </h1>
        </div>

        <button type="button"
                id="btn-buka-tambah"
                data-modal-target="modal-tambah-layanan"
                data-modal-toggle="modal-tambah-layanan"
                class="inline-flex items-center justify-center gap-2 text-white bg-[#0085ff] hover:bg-[#0070d8] focus:ring-4 focus:outline-none focus:ring-blue-300 font-semibold rounded-xl text-sm px-5 py-2.5 shadow-xs transition-colors cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Tambah Layanan</span>
        </button>
    </div>

    <p class="text-sm text-slate-500 mt-1.5 mb-6">
        Kelola jenis layanan laundry yang tersedia, atur tarif, satuan, estimasi waktu, dan status layanan sesuai kebutuhan.
    </p>

    <!-- Flowbite Toast Notification (Pengganti Alert Inline) -->
    <?php if (!empty($flash)): ?>
        <?php
        $tipeFlash = (string) ($flash['tipe'] ?? 'gagal');
        if ($tipeFlash === 'sukses') {
            $toastBorderClass = 'border-emerald-200';
            $toastIconBg      = 'text-emerald-600 bg-emerald-100';
            $toastBarClass    = 'bg-emerald-500';
            $iconPath         = 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.707-9.293a1 1 0 0 0-1.414-1.414L9 10.586 7.707 9.293a1 1 0 0 0-1.414 1.414l2 2a1 1 0 0 0 1.414 0l4-4Z';
        } elseif ($tipeFlash === 'info') {
            $toastBorderClass = 'border-blue-200';
            $toastIconBg      = 'text-[#0085ff] bg-blue-100';
            $toastBarClass    = 'bg-[#0085ff]';
            $iconPath         = 'M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z';
        } else {
            $toastBorderClass = 'border-rose-200';
            $toastIconBg      = 'text-rose-600 bg-rose-100';
            $toastBarClass    = 'bg-rose-500';
            $iconPath         = 'M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm-1-9a1 1 0 0 0-1 1v4a1 1 0 1 0 2 0V6a1 1 0 0 0-1-1Z';
        }
        ?>
        <div id="toast-layanan"
             data-toast-tipe="<?php echo e($tipeFlash); ?>"
             class="fixed top-5 right-4 sm:right-5 z-50 w-[calc(100%-2rem)] sm:w-full max-w-sm overflow-hidden bg-white text-slate-600 rounded-2xl shadow-xl border <?php echo $toastBorderClass; ?>"
             role="alert"
             aria-live="polite">
            <div class="flex items-start p-4">
                <div class="inline-flex items-center justify-center shrink-0 w-9 h-9 rounded-xl <?php echo $toastIconBg; ?>">
                    <svg class="w-5 h-5" aria-hidden="true" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="<?php echo $iconPath; ?>" clip-rule="evenodd"/>
                    </svg>
                </div>
                <div class="ms-3 text-sm font-normal flex-1 min-w-0">
                    <div class="font-bold text-slate-900"><?php echo e($flash['judul'] ?? 'Informasi'); ?></div>
                    <div class="mt-0.5 text-slate-600 leading-relaxed"><?php echo e($flash['pesan'] ?? ''); ?></div>
                </div>
                <button type="button"
                        data-dismiss-target="#toast-layanan"
                        aria-label="Tutup"
                        class="ms-2 -mx-1.5 -my-1.5 bg-white text-slate-400 hover:text-slate-900 rounded-xl focus:ring-2 focus:ring-slate-200 p-1.5 hover:bg-slate-100 inline-flex items-center justify-center h-8 w-8 shrink-0 transition-colors cursor-pointer">
                    <span class="sr-only">Tutup</span>
                    <svg class="w-3 h-3" aria-hidden="true" fill="none" viewBox="0 0 14 14">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
                    </svg>
                </button>
            </div>
            <div class="h-1 w-full bg-slate-100">
                <div id="toast-layanan-progress" class="h-full w-full transition-all ease-linear <?php echo $toastBarClass; ?>" style="transition-duration: 5000ms;"></div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Flowbite Responsive Table -->
    <div class="relative overflow-x-auto rounded-2xl border border-slate-200">
        <table class="w-full min-w-[780px] text-sm text-left text-slate-600">
            <thead class="text-xs font-semibold uppercase tracking-wide text-white bg-[#0085ff]">
                <tr>
                    <th scope="col" class="px-6 py-4">Jenis Layanan</th>
                    <th scope="col" class="px-6 py-4">Harga</th>
                    <th scope="col" class="px-6 py-4">Estimasi</th>
                    <th scope="col" class="px-6 py-4 text-center">Status</th>
                    <th scope="col" class="px-6 py-4 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarLayanan)): ?>
                    <tr class="bg-white">
                        <td colspan="5" class="px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">Belum ada layanan di katalog</p>
                            <p class="text-xs text-slate-400 mt-1">Klik tombol &ldquo;Tambah Layanan&rdquo; untuk membuat layanan laundry pertama.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftarLayanan as $row): ?>
                        <?php
                        $idLayanan  = (int) ($row['id_layanan'] ?? 0);
                        $nama       = (string) ($row['nama_layanan'] ?? '');
                        $deskripsi  = (string) ($row['deskripsi'] ?? '');
                        $hargaFloat = (float) ($row['harga'] ?? 0);
                        $hargaInt   = (string) (int) round($hargaFloat);
                        $satuan     = (string) ($row['satuan'] ?? 'kg');
                        $durasiJam  = (int) ($row['durasi_jam'] ?? 0);
                        $isAktif    = !empty($row['is_active']) && $row['is_active'] !== 'f';
                        $dipakai    = !empty($row['dipakai_pesanan']) && $row['dipakai_pesanan'] !== 'f';
                        ?>
                        <tr class="bg-white border-b border-slate-100 last:border-b-0 hover:bg-slate-50/80 transition-colors">
                            <td class="px-6 py-5">
                                <div class="flex items-center gap-4">
                                    <span class="w-11 h-11 rounded-xl bg-blue-50 border border-blue-100 flex items-center justify-center shrink-0">
                                        <?php echo pengaturan_ikon_layanan($nama); ?>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-slate-900">
                                            <?php echo e($nama); ?>
                                        </div>
                                        <?php if ($deskripsi !== ''): ?>
                                            <div class="text-xs text-slate-500 mt-0.5">
                                                <?php echo e($deskripsi); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-5 whitespace-nowrap">
                                <span class="font-semibold text-slate-900">
                                    <?php echo e(pengaturan_format_rupiah($hargaFloat)); ?>
                                </span>
                                <span class="text-xs font-normal text-slate-500">
                                    / <?php echo e($satuan); ?>
                                </span>
                            </td>

                            <td class="px-6 py-5 whitespace-nowrap">
                                <span class="font-medium text-slate-800"><?php echo e($durasiJam . ' jam'); ?></span>
                                <?php if ($durasiJam >= 24 && $durasiJam % 24 === 0): ?>
                                    <span class="block text-xs text-slate-400 mt-0.5">
                                        (<?php echo e((string) ($durasiJam / 24)); ?> hari)
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="px-6 py-5 text-center whitespace-nowrap">
                                <?php if ($isAktif): ?>
                                    <span class="inline-flex items-center gap-1.5 bg-emerald-50 text-emerald-700 text-xs font-semibold px-3 py-1 rounded-full border border-emerald-200">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1.5 bg-slate-100 text-slate-600 text-xs font-semibold px-3 py-1 rounded-full border border-slate-200">
                                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                                        Nonaktif
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="px-6 py-5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-2">
                                    <button type="button"
                                            data-modal-target="modal-edit-layanan"
                                            data-modal-toggle="modal-edit-layanan"
                                            data-id="<?php echo $idLayanan; ?>"
                                            data-nama="<?php echo e($nama); ?>"
                                            data-deskripsi="<?php echo e($deskripsi); ?>"
                                            data-harga="<?php echo e($hargaInt); ?>"
                                            data-satuan="<?php echo e($satuan); ?>"
                                            data-durasi="<?php echo $durasiJam; ?>"
                                            data-aktif="<?php echo $isAktif ? '1' : '0'; ?>"
                                            aria-label="Edit layanan <?php echo e($nama); ?>"
                                            title="Edit layanan"
                                            class="js-btn-edit inline-flex items-center justify-center w-9 h-9 text-[#0085ff] bg-blue-50 hover:bg-blue-100 border border-blue-200 focus:ring-4 focus:outline-none focus:ring-blue-200 rounded-xl transition-colors cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487 18.55 2.8a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/>
                                        </svg>
                                    </button>

                                    <button type="button"
                                            data-modal-target="modal-hapus-layanan"
                                            data-modal-toggle="modal-hapus-layanan"
                                            data-id="<?php echo $idLayanan; ?>"
                                            data-nama="<?php echo e($nama); ?>"
                                            data-dipakai="<?php echo $dipakai ? '1' : '0'; ?>"
                                            aria-label="Hapus layanan <?php echo e($nama); ?>"
                                            title="Hapus layanan"
                                            class="js-btn-hapus inline-flex items-center justify-center w-9 h-9 text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 focus:ring-4 focus:outline-none focus:ring-rose-200 rounded-xl transition-colors cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Datalist Saran Satuan Umum -->
<datalist id="daftar-satuan">
    <option value="kg"></option>
    <option value="pcs"></option>
    <option value="pasang"></option>
    <option value="m2"></option>
</datalist>

<?php if (empty($daftarLayanan)): ?>
    <!-- Inisialisasi aman instance Modal Flowbite saat tabel masih kosong agar data-modal-hide tidak memicu error console -->
    <span class="hidden" aria-hidden="true" data-modal-target="modal-edit-layanan"></span>
    <span class="hidden" aria-hidden="true" data-modal-target="modal-hapus-layanan"></span>
<?php endif; ?>

<!-- Modal Flowbite 1: Tambah Layanan -->
<?php
pengaturan_render_modal_form(
    'modal-tambah-layanan',
    'Tambah Layanan',
    'form-tambah-layanan',
    $base . 'pengaturan/proses_tambah',
    'tambah',
    'Simpan',
    false
);
?>

<!-- Modal Flowbite 2: Edit Layanan -->
<?php
pengaturan_render_modal_form(
    'modal-edit-layanan',
    'Edit Layanan',
    'form-edit-layanan',
    $base . 'pengaturan/proses_edit',
    'edit',
    'Simpan Perubahan',
    true
);
?>

<!-- Modal Flowbite 3: Konfirmasi Hapus Layanan -->
<div id="modal-hapus-layanan" tabindex="-1" aria-hidden="true" aria-labelledby="modal-hapus-layanan-title"
     class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full">
    <div class="relative p-4 w-full max-w-md max-h-full">
        <div class="relative bg-white rounded-2xl shadow-xl border border-slate-100">
            <button type="button"
                    data-modal-hide="modal-hapus-layanan"
                    class="absolute top-3 end-3 text-slate-400 bg-transparent hover:bg-slate-100 hover:text-slate-900 rounded-xl text-sm w-8 h-8 ms-auto inline-flex justify-center items-center transition-colors cursor-pointer"
                    aria-label="Tutup modal">
                <svg class="w-3.5 h-3.5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
                </svg>
            </button>

            <form id="form-hapus-layanan" action="<?php echo e($base); ?>pengaturan/hapus" method="post" class="p-6 text-center">
                <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="id_layanan" id="hapus-id" value="">

                <div class="w-14 h-14 rounded-full bg-rose-50 text-rose-600 mx-auto mb-4 flex items-center justify-center border border-rose-100">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
                    </svg>
                </div>

                <h3 id="modal-hapus-layanan-title" class="mb-2 text-lg font-bold text-slate-900">
                    Hapus Layanan?
                </h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Layanan <strong id="hapus-nama" class="text-slate-900">-</strong> akan dihapus dari katalog pengaturan.
                </p>
                <p id="hapus-catatan" class="mt-2 mb-6 text-xs text-slate-500 leading-relaxed bg-slate-50 border border-slate-200 rounded-xl p-3">
                    Layanan yang sudah pernah digunakan pada pesanan akan diarsipkan (soft delete) agar histori nota tetap terjaga.
                </p>

                <div class="flex items-center justify-center gap-3">
                    <button type="button"
                            data-modal-hide="modal-hapus-layanan"
                            class="py-2.5 px-5 text-sm font-medium text-slate-700 focus:outline-none bg-white rounded-xl border border-slate-300 hover:bg-slate-100 hover:text-slate-900 focus:z-10 focus:ring-4 focus:ring-slate-100 transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                            class="text-white bg-red-600 hover:bg-red-700 focus:ring-4 focus:outline-none focus:ring-red-300 font-semibold rounded-xl text-sm inline-flex items-center px-5 py-2.5 text-center shadow-xs transition-colors cursor-pointer">
                        Ya, Hapus
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function byId(id) {
        return document.getElementById(id);
    }

    function ambilAngka(s) {
        return String(s || '').replace(/\D/g, '');
    }

    function formatAngka(d) {
        return d === '' ? '' : Number(d).toLocaleString('id-ID');
    }

    function bindHarga(prefix, formId) {
        var viewEl   = byId(prefix + '-harga-view');
        var hiddenEl = byId(prefix + '-harga');
        var formEl   = byId(formId);

        if (!viewEl || !hiddenEl) return;

        function sinkronHarga() {
            var digit = ambilAngka(viewEl.value);
            hiddenEl.value = digit;
            viewEl.value = formatAngka(digit);
        }

        viewEl.addEventListener('input', sinkronHarga);
        if (formEl) {
            formEl.addEventListener('submit', sinkronHarga);
        }
    }

    function setHarga(prefix, angka) {
        var viewEl   = byId(prefix + '-harga-view');
        var hiddenEl = byId(prefix + '-harga');
        var digit    = ambilAngka(angka);
        if (hiddenEl) hiddenEl.value = digit;
        if (viewEl) viewEl.value = formatAngka(digit);
    }

    bindHarga('tambah', 'form-tambah-layanan');
    bindHarga('edit', 'form-edit-layanan');

    var btnTambah = byId('btn-buka-tambah');
    if (btnTambah) {
        btnTambah.addEventListener('click', function () {
            var formTambah = byId('form-tambah-layanan');
            if (formTambah) formTambah.reset();
            if (byId('tambah-satuan')) byId('tambah-satuan').value = 'kg';
            if (byId('tambah-durasi')) byId('tambah-durasi').value = '24';
            if (byId('tambah-status')) byId('tambah-status').value = 'aktif';
            setHarga('tambah', '');

            var namaInput = byId('tambah-nama');
            if (namaInput) {
                setTimeout(function () { namaInput.focus(); }, 80);
            }
        });
    }

    document.querySelectorAll('.js-btn-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = btn.dataset;
            if (byId('edit-id'))        byId('edit-id').value = d.id || '';
            if (byId('edit-nama'))      byId('edit-nama').value = d.nama || '';
            if (byId('edit-deskripsi')) byId('edit-deskripsi').value = d.deskripsi || '';
            setHarga('edit', d.harga || '');
            if (byId('edit-satuan'))    byId('edit-satuan').value = d.satuan || 'kg';
            if (byId('edit-durasi'))    byId('edit-durasi').value = d.durasi || '0';
            if (byId('edit-status'))    byId('edit-status').value = d.aktif === '1' ? 'aktif' : 'nonaktif';

            var namaInput = byId('edit-nama');
            if (namaInput) {
                setTimeout(function () { namaInput.focus(); }, 80);
            }
        });
    });

    document.querySelectorAll('.js-btn-hapus').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = btn.dataset;
            if (byId('hapus-id'))   byId('hapus-id').value = d.id || '';
            if (byId('hapus-nama')) byId('hapus-nama').textContent = d.nama || '-';

            var catatanEl = byId('hapus-catatan');
            if (catatanEl) {
                catatanEl.textContent = d.dipakai === '1'
                    ? 'Layanan ini sudah pernah digunakan pada transaksi pesanan, sehingga akan diarsipkan (soft delete) agar histori nota pelanggan tetap terjaga.'
                    : 'Layanan ini belum pernah dipakai pada pesanan dan akan dihapus secara permanen dari katalog.';
            }
        });
    });
    var toastEl = byId('toast-layanan');
    if (toastEl) {
        var progressEl  = byId('toast-layanan-progress');
        var closeBtn    = toastEl.querySelector('[data-dismiss-target="#toast-layanan"]');
        var autoTimer   = null;

        function tutupToast() {
            if (window.FlowbiteInstances && typeof window.FlowbiteInstances.getInstance === 'function') {
                var inst = window.FlowbiteInstances.getInstance('Dismiss', 'toast-layanan');
                if (inst && typeof inst.hide === 'function') {
                    inst.hide();
                    return;
                }
            }
            if (closeBtn) {
                closeBtn.click();
            } else {
                toastEl.classList.add('hidden');
            }
        }

        function mulaiAutoTutup() {
            clearTimeout(autoTimer);
            if (progressEl) {
                progressEl.style.transitionDuration = '5000ms';
                requestAnimationFrame(function () {
                    progressEl.style.width = '0%';
                });
            }
            autoTimer = setTimeout(tutupToast, 5000);
        }

        toastEl.addEventListener('mouseenter', function () {
            clearTimeout(autoTimer);
            if (progressEl) {
                progressEl.style.transitionDuration = '0ms';
                progressEl.style.width = '100%';
            }
        });
        toastEl.addEventListener('mouseleave', mulaiAutoTutup);
        mulaiAutoTutup();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
