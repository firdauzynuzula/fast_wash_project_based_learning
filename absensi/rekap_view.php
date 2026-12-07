<?php
/**
 * Fast Wash - Modul Absensi: Lapisan View Rekap Absensi (Pemilik)
 * Antarmuka berbasis Tailwind CSS v4 & komponen Flowbite:
 * Flowbite Search Input, Dropdown Button Filter Status, Tabel 4 Kolom, dan Pagination with Dropdown.
 */

$base           = $base ?? './';
$listPath       = $listPath ?? 'absensi/rekap';
$cari           = $cari ?? '';
$fStatus        = $fStatus ?? '';
$labelStatus    = $labelStatus ?? [];
$tampil         = $tampil ?? [];
$total          = $total ?? count($tampil);
$perPage        = $perPage ?? 6;
$allowedPerPage = $allowedPerPage ?? [6, 10, 25, 50];
$totalHalaman   = $totalHalaman ?? 1;
$halamanAktif   = $halamanAktif ?? 1;
$qs             = $qs ?? static fn(int $page, ?int $optPerPage = null): string => '?page=' . $page . '&per_page=' . ($optPerPage ?? 6);
$urlExport      = $urlExport ?? '?export=csv';

$inisial = static function (string $nama): string {
    $kata  = preg_split('/\s+/', trim($nama)) ?: [];
    $huruf = mb_substr($kata[0] ?? '', 0, 1) . mb_substr($kata[1] ?? '', 0, 1);

    return mb_strtoupper($huruf !== '' ? $huruf : 'K');
};

$avatarClasses = [
    'bg-blue-100 text-blue-700',
    'bg-sky-100 text-sky-700',
    'bg-indigo-100 text-indigo-700',
    'bg-cyan-100 text-cyan-700',
];

$badgeClasses = [
    'hadir'     => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'terlambat' => 'bg-amber-50 text-amber-700 border-amber-200',
    'izin'      => 'bg-blue-50 text-blue-700 border-blue-200',
    'sakit'     => 'bg-purple-50 text-purple-700 border-purple-200',
    'alpha'     => 'bg-red-50 text-red-700 border-red-200',
];

$dotClasses = [
    'hadir'     => 'bg-emerald-500',
    'terlambat' => 'bg-amber-500',
    'izin'      => 'bg-blue-500',
    'sakit'     => 'bg-purple-500',
    'alpha'     => 'bg-red-500',
];

$startPage = max(1, $halamanAktif - 2);
$endPage   = min($totalHalaman, $startPage + 4);
if ($endPage - $startPage < 4) {
    $startPage = max(1, $endPage - 4);
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-100 shadow-xs space-y-6 mb-8">

    <!-- Header Kartu -->
    <div>
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 border border-blue-100 text-[#0085ff] text-xs font-semibold">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
            </svg>
            <span>Presensi &amp; Rekap Kehadiran Operasional</span>
        </span>

        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-3">Rekap Absensi Karyawan</h1>
        <p class="text-sm text-slate-500 mt-1.5 max-w-2xl leading-relaxed">
            Pantau rekam jejak kehadiran karyawan Fast Wash secara transparan, akuntabel, dan real-time langsung dari data presensi sistem.
        </p>
    </div>

    <!-- Toolbar: Flowbite Search Bar + Flowbite Dropdown Button Filter Status + Ekspor -->
    <form method="get" action="<?php echo e($base . $listPath); ?>" id="form-filter-rekap" class="flex flex-col md:flex-row md:items-center gap-3">
        <input type="hidden" name="status" id="input-filter-status" value="<?php echo e($fStatus); ?>">
        <input type="hidden" name="per_page" value="<?php echo (int) $perPage; ?>">

        <!-- Flowbite Search Input -->
        <div class="relative flex-1">
            <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-gray-400">
                <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z"/>
                </svg>
            </div>
            <input type="text"
                   id="input-cari-rekap"
                   name="cari"
                   value="<?php echo e($cari); ?>"
                   placeholder="Cari nama karyawan..."
                   class="block w-full ps-10 pe-4 py-2.5 bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-xl focus:ring-2 focus:ring-[#0085ff]/20 focus:border-[#0085ff] focus:outline-hidden transition-colors">
        </div>

        <!-- Flowbite Dropdown Button: Filter Status -->
        <div class="relative md:w-48 shrink-0">
            <button id="dropdownStatusButton"
                    data-dropdown-toggle="dropdownStatusMenu"
                    data-dropdown-placement="bottom-start"
                    type="button"
                    class="w-full bg-gray-50 border border-gray-300 text-gray-800 hover:bg-gray-100 hover:text-gray-900 focus:ring-4 focus:ring-blue-100 focus:outline-hidden font-medium rounded-xl text-sm px-4 py-2.5 text-center inline-flex items-center justify-between transition-colors cursor-pointer">
                <span class="truncate">
                    <?php echo ($fStatus !== '' && isset($labelStatus[$fStatus])) ? e($labelStatus[$fStatus][0]) : 'Semua Status'; ?>
                </span>
                <svg class="w-2.5 h-2.5 ms-2.5 text-gray-500 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                </svg>
            </button>

            <div id="dropdownStatusMenu"
                 class="z-20 hidden bg-white divide-y divide-gray-100 rounded-xl shadow-lg border border-gray-100 w-48 overflow-hidden">
                <ul class="py-2 text-sm text-gray-700 font-medium" aria-labelledby="dropdownStatusButton">
                    <li>
                        <button type="button"
                                onclick="rekapPilihStatus('')"
                                class="w-full text-left px-4 py-2 hover:bg-gray-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $fStatus === '' ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                            <span>Semua Status</span>
                            <?php if ($fStatus === ''): ?>
                                <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <?php foreach ($labelStatus as $v => $l): ?>
                        <li>
                            <button type="button"
                                    onclick="rekapPilihStatus('<?php echo e($v); ?>')"
                                    class="w-full text-left px-4 py-2 hover:bg-gray-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $fStatus === $v ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                                <span><?php echo e($l[0]); ?></span>
                                <?php if ($fStatus === $v): ?>
                                    <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <?php endif; ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Tombol Ekspor CSV -->
        <a href="<?php echo e($urlExport); ?>"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold text-white bg-[#0085ff] hover:bg-blue-600 focus:ring-4 focus:ring-blue-200 focus:outline-hidden rounded-xl shadow-xs transition-colors whitespace-nowrap">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
            </svg>
            <span>Ekspor Rekap</span>
        </a>
    </form>

    <!-- Flowbite Table 4 Kolom -->
    <div class="relative overflow-x-auto border border-gray-200 rounded-2xl">
        <table class="w-full min-w-[760px] text-sm text-left rtl:text-right text-gray-600">
            <thead class="text-xs text-white uppercase bg-[#0085ff]">
                <tr>
                    <th scope="col" class="px-6 py-4 font-semibold w-[18%]">Tanggal</th>
                    <th scope="col" class="px-6 py-4 font-semibold w-[28%]">Karyawan</th>
                    <th scope="col" class="px-6 py-4 font-semibold w-[36%]">Rincian Kehadiran</th>
                    <th scope="col" class="px-6 py-4 font-semibold text-center w-[18%]">Status &amp; Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
                <?php if (empty($tampil)): ?>
                    <tr>
                        <td colspan="4" class="px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">Data absensi tidak ditemukan</p>
                            <p class="text-xs text-slate-400 mt-1">Coba ubah kata kunci atau filter status yang dipilih.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tampil as $r): ?>
                        <?php
                        $avatarCls = $avatarClasses[abs(crc32((string) $r['nama'])) % count($avatarClasses)];
                        $badgeCls  = $badgeClasses[$r['status']] ?? 'bg-gray-50 text-gray-700 border-gray-200';
                        $dotCls    = $dotClasses[$r['status']] ?? 'bg-slate-400';
                        ?>
                        <tr class="bg-white hover:bg-slate-50/70 transition-colors">
                            <!-- Tanggal -->
                            <td class="px-6 py-4 whitespace-nowrap align-middle">
                                <div class="font-bold text-slate-900 text-sm"><?php echo e($r['tanggal_label']); ?></div>
                                <div class="text-xs text-slate-500 mt-0.5"><?php echo e($r['jam_sub']); ?></div>
                            </td>

                            <!-- Karyawan -->
                            <td class="px-6 py-4 align-middle">
                                <div class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0 <?php echo $avatarCls; ?>">
                                        <?php echo e($inisial($r['nama'])); ?>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 text-sm truncate"><?php echo e($r['nama']); ?></div>
                                        <div class="flex items-center gap-1.5 text-xs text-slate-500 mt-0.5">
                                            <span class="w-2 h-2 rounded-full shrink-0 <?php echo $dotCls; ?>"></span>
                                            <span>Karyawan</span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Rincian Kehadiran -->
                            <td class="px-6 py-4 align-middle">
                                <?php if ($r['is_non_hadir']): ?>
                                    <?php if ($r['status'] === 'izin'): ?>
                                        <div class="text-sm text-slate-600">Status Kehadiran: <span class="font-bold text-slate-900">Izin Tidak Masuk</span></div>
                                        <div class="mt-1.5">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-medium">Tercatat pada sistem absensi</span>
                                        </div>
                                    <?php elseif ($r['status'] === 'sakit'): ?>
                                        <div class="text-sm text-slate-600">Status Kehadiran: <span class="font-bold text-slate-900">Izin Sakit</span></div>
                                        <div class="mt-1.5">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-medium">Tercatat pada sistem absensi</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-sm text-slate-600">Status Kehadiran: <span class="font-bold text-slate-900">Tanpa Keterangan (Alpha)</span></div>
                                        <div class="mt-1.5">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-medium">Tidak ada check-in</span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="text-sm text-slate-600 leading-relaxed">
                                        Check-in:
                                        <span class="font-bold <?php echo $r['telat'] > 0 ? 'text-red-600' : 'text-slate-900'; ?>">
                                            <?php echo e($r['checkin'] !== null ? $r['checkin'] . ' WIB' : '-'); ?>
                                        </span>
                                    </div>

                                    <?php if ($r['telat'] > 0): ?>
                                        <div class="text-xs font-medium text-amber-700">(Terlambat +<?php echo (int) $r['telat']; ?>m)</div>
                                    <?php endif; ?>

                                    <div class="text-sm text-slate-600 leading-relaxed">
                                        <?php if ($r['checkout'] !== null): ?>
                                            Check-Out: <span class="font-bold text-slate-900"><?php echo e($r['checkout']); ?> WIB</span>
                                        <?php elseif ($r['sedang_bertugas']): ?>
                                            Check-Out: <span class="font-bold text-slate-900">Sedang Bertugas</span>
                                        <?php else: ?>
                                            Check-Out: <span class="font-bold text-slate-900">Belum tercatat</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="flex items-center gap-2 mt-1.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-medium">
                                            Durasi: <?php echo e($r['durasi']); ?><?php echo $r['sedang_bertugas'] ? ' (Aktif)' : ''; ?>
                                        </span>
                                        <?php if ($r['selesai']): ?>
                                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                <circle cx="12" cy="12" r="9"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12.5l2.5 2.5 4.5-5"/>
                                            </svg>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Status & Aksi -->
                            <td class="px-6 py-4 text-center align-middle">
                                <span class="<?php echo $badgeCls; ?> text-xs font-semibold px-3 py-1 rounded-full border inline-flex items-center justify-center">
                                    <?php echo e($r['status_label']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Flowbite Pagination with Dropdown -->
    <div class="flex flex-col md:flex-row items-center justify-between gap-4 pt-1">
        <p class="text-xs sm:text-sm text-gray-500">
            Menampilkan <span class="font-semibold text-gray-900"><?php echo count($tampil); ?></span> dari <span class="font-semibold text-gray-900"><?php echo (int) $total; ?></span> data absensi
        </p>

        <nav aria-label="Navigasi Halaman" class="flex flex-wrap items-center justify-center sm:justify-end gap-3">

            <!-- Flowbite Dropdown: Pilih Jumlah Baris per Halaman -->
            <div class="relative">
                <button id="dropdownPerPageButton"
                        data-dropdown-toggle="dropdownPerPageMenu"
                        data-dropdown-placement="top-end"
                        type="button"
                        class="inline-flex items-center justify-between gap-2 px-3.5 py-2 text-xs sm:text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus:ring-4 focus:ring-blue-100 transition-colors cursor-pointer">
                    <span><?php echo (int) $perPage; ?> / halaman</span>
                    <svg class="w-2.5 h-2.5 text-gray-500 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                    </svg>
                </button>

                <div id="dropdownPerPageMenu"
                     class="z-30 hidden bg-white divide-y divide-gray-100 rounded-xl shadow-lg border border-gray-100 w-36 overflow-hidden">
                    <ul class="py-1.5 text-xs sm:text-sm text-gray-700 font-medium" aria-labelledby="dropdownPerPageButton">
                        <?php foreach ($allowedPerPage as $optPerPage): ?>
                            <li>
                                <a href="<?php echo e($qs(1, (int) $optPerPage)); ?>"
                                   class="flex items-center justify-between px-3.5 py-2 hover:bg-gray-50 hover:text-[#0085ff] transition-colors <?php echo $perPage === (int) $optPerPage ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                                    <span><?php echo (int) $optPerPage; ?> baris</span>
                                    <?php if ($perPage === (int) $optPerPage): ?>
                                        <svg class="w-3.5 h-3.5 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Tombol Halaman Flowbite -->
            <ul class="inline-flex -space-x-px text-xs sm:text-sm font-medium">
                <li>
                    <?php if ($halamanAktif > 1): ?>
                        <a href="<?php echo e($qs($halamanAktif - 1)); ?>"
                           class="flex items-center justify-center px-3.5 h-9 ms-0 leading-tight text-gray-600 bg-white border border-e-0 border-gray-300 rounded-s-xl hover:bg-gray-100 hover:text-gray-900 transition-colors">
                            Sebelumnya
                        </a>
                    <?php else: ?>
                        <span class="flex items-center justify-center px-3.5 h-9 ms-0 leading-tight text-gray-400 bg-gray-50 border border-e-0 border-gray-200 rounded-s-xl cursor-not-allowed">
                            Sebelumnya
                        </span>
                    <?php endif; ?>
                </li>

                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <li>
                        <?php if ($i === $halamanAktif): ?>
                            <span aria-current="page"
                                  class="flex items-center justify-center px-3.5 h-9 text-white font-semibold bg-[#0085ff] border border-[#0085ff]">
                                <?php echo $i; ?>
                            </span>
                        <?php else: ?>
                            <a href="<?php echo e($qs($i)); ?>"
                               class="flex items-center justify-center px-3.5 h-9 leading-tight text-gray-600 bg-white border border-gray-300 hover:bg-gray-100 hover:text-gray-900 transition-colors">
                                <?php echo $i; ?>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endfor; ?>

                <li>
                    <?php if ($halamanAktif < $totalHalaman): ?>
                        <a href="<?php echo e($qs($halamanAktif + 1)); ?>"
                           class="flex items-center justify-center px-3.5 h-9 leading-tight text-gray-600 bg-white border border-gray-300 rounded-e-xl hover:bg-gray-100 hover:text-gray-900 transition-colors">
                            Berikutnya
                        </a>
                    <?php else: ?>
                        <span class="flex items-center justify-center px-3.5 h-9 leading-tight text-gray-400 bg-gray-50 border border-gray-200 rounded-e-xl cursor-not-allowed">
                            Berikutnya
                        </span>
                    <?php endif; ?>
                </li>
            </ul>

        </nav>
    </div>

</div>

<script>
function rekapPilihStatus(val) {
    var input = document.getElementById('input-filter-status');
    var form = document.getElementById('form-filter-rekap');
    if (input && form) {
        input.value = val;
        form.submit();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // Fallback interaktif dropdown hanya jika Flowbite JS tidak aktif
    if (typeof window.FlowbiteInstances === 'undefined') {
        function bindDropdownFallback(btnId, menuId) {
            var btn = document.getElementById(btnId);
            var menu = document.getElementById(menuId);
            if (!btn || !menu) return;

            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                menu.classList.toggle('hidden');
            });

            document.addEventListener('click', function (e) {
                if (!btn.contains(e.target) && !menu.contains(e.target)) {
                    menu.classList.add('hidden');
                }
            });
        }

        bindDropdownFallback('dropdownStatusButton', 'dropdownStatusMenu');
        bindDropdownFallback('dropdownPerPageButton', 'dropdownPerPageMenu');
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
