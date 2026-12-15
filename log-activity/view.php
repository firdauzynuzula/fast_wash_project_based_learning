<?php
/**
 * Fast Wash - Modul Log Aktivitas: Lapisan View
 * Merender antarmuka Audit Trail sesuai desain Figma Container.png.
 * Menerima variabel dari log_activity_controller_index():
 * $base, $title, $route, $breadcrumb, $keyword, $filterRole, $filterKategori,
 * $perPage, $pagedLogs, $countOnPage, $totalLogs, $totalHariIni, $totalPages, $page.
 */

// Inisialisasi variabel defensif (mencegah PHP Notice/Warning & Intelephense: Undefined variable)
$base           = isset($base) ? (string) $base : './';
$title          = isset($title) ? (string) $title : 'Log Aktivitas';
$route          = isset($route) ? (string) $route : 'log-activity';
$breadcrumb     = (isset($breadcrumb) && is_array($breadcrumb)) ? $breadcrumb : [
    ['label' => 'Dasbor', 'url' => 'dashboard'],
    ['label' => 'Log Aktivitas', 'url' => ''],
];
$keyword        = isset($keyword) ? (string) $keyword : '';
$filterRole     = isset($filterRole) ? (string) $filterRole : '';
$filterKategori = isset($filterKategori) ? (string) $filterKategori : '';
$perPage        = isset($perPage) ? max(1, (int) $perPage) : 3;
$pagedLogs      = (isset($pagedLogs) && is_array($pagedLogs)) ? $pagedLogs : [];
$countOnPage    = isset($countOnPage) ? (int) $countOnPage : count($pagedLogs);
$totalLogs      = isset($totalLogs) ? (int) $totalLogs : $countOnPage;
$totalHariIni   = isset($totalHariIni) ? (int) $totalHariIni : 0;
$totalPages     = isset($totalPages) ? max(1, (int) $totalPages) : 1;
$page           = isset($page) ? max(1, (int) $page) : 1;

require_once __DIR__ . '/../includes/header.php';
?>

<div class="space-y-6">

    <!-- 1. Header Card (Sesuai Visual Figma: assets/img/Container.png) -->
    <div class="bg-white rounded-3xl p-6 sm:p-8 shadow-xs border border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        
        <!-- Sisi Kiri: Badge Keamanan, Judul, dan Deskripsi -->
        <div class="max-w-2xl">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50/80 border border-blue-100 text-[#0085ff] text-xs font-semibold mb-2.5">
                <svg class="w-3.5 h-3.5 text-[#0085ff]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                <span>Audit Trail Keamanan &amp; Operasional</span>
            </div>

            <h1 class="text-3xl font-black text-slate-900 tracking-tight">Log Aktivitas</h1>

            <p class="text-sm text-slate-500 mt-2 leading-relaxed">
                Pantau rekam jejak aktivitas operasional kasir, operator cuci, dan wewenang pemilik Fast Wash secara transparan, akuntabel, dan real-time tanpa celah manipulasi.
            </p>
        </div>

        <!-- Sisi Kanan: Status Sinkronisasi Real-time & Info Ledger Tamper-Proof -->
        <div class="flex flex-col sm:flex-row lg:flex-col items-start lg:items-end gap-3.5 shrink-0">
            
            <div class="flex items-center gap-2">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white border border-slate-200/90 shadow-xs text-xs">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span class="text-slate-600 font-medium">Audit Trail:</span>
                    <span class="text-emerald-700 font-bold">Real-time Sync Aktif</span>
                </div>

                <button type="button"
                        onclick="location.reload()"
                        class="w-9 h-9 rounded-2xl bg-white border border-slate-200/90 hover:bg-slate-50 text-slate-600 flex items-center justify-center shadow-xs transition-colors focus:outline-hidden"
                        title="Perbarui log aktivitas">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </button>
            </div>

            <div class="bg-white rounded-2xl p-3 border border-slate-100 shadow-xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </div>
                <div>
                    <div class="text-[11px] text-slate-500 font-medium">Integritas Log Ledger</div>
                    <div class="text-xs font-bold text-slate-900">Immutable &amp; Tamper-Proof</div>
                </div>
            </div>

        </div>

    </div>

    <!-- 2. Toolbar Filter & Pencarian (Flowbite Search Input & Flowbite Dropdown) -->
    <form method="GET" action="<?php echo $base; ?>log-activity" id="form-filter-log" class="flex flex-col md:flex-row md:items-center gap-3">
        
        <!-- Input Pencarian Flowbite -->
        <div class="relative flex-1">
            <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-slate-400">
                <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z"/>
                </svg>
            </div>
            <input type="text"
                   id="input-cari-log"
                   name="q"
                   value="<?php echo e($keyword); ?>"
                   placeholder="Cari pengguna, deskripsi, IP, atau ID pesanan..."
                   class="w-full ps-10 pe-4 py-3 bg-white border border-slate-200 rounded-2xl text-sm text-slate-800 placeholder-slate-400 focus:outline-hidden focus:border-[#0085ff] focus:ring-2 focus:ring-[#0085ff]/20 transition-colors shadow-xs">
        </div>

        <!-- Hidden inputs untuk nilai filter peran, kategori, & per_page -->
        <input type="hidden" name="role" id="input-filter-role" value="<?php echo e($filterRole); ?>">
        <input type="hidden" name="kategori" id="input-filter-kategori" value="<?php echo e($filterKategori); ?>">
        <input type="hidden" name="per_page" id="input-filter-per-page" value="<?php echo (int) $perPage; ?>">

        <!-- Flowbite Dropdown: Filter Peran (Role) -->
        <div class="relative sm:w-44 shrink-0">
            <button id="dropdownRoleButton"
                    data-dropdown-toggle="dropdownRoleMenu"
                    type="button"
                    class="w-full bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:text-slate-900 focus:ring-2 focus:ring-[#0085ff]/20 focus:border-[#0085ff] font-medium rounded-2xl text-sm px-4 py-3 text-center inline-flex items-center justify-between transition-colors shadow-xs cursor-pointer">
                <span class="truncate">
                    <?php 
                    if (strtolower($filterRole) === 'pemilik') {
                        echo 'Pemilik';
                    } elseif (strtolower($filterRole) === 'karyawan') {
                        echo 'Karyawan';
                    } else {
                        echo 'Semua Peran';
                    }
                    ?>
                </span>
                <svg class="w-2.5 h-2.5 ms-2 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                </svg>
            </button>
            <div id="dropdownRoleMenu"
                 class="z-20 hidden bg-white divide-y divide-slate-100 rounded-2xl shadow-lg border border-slate-100 w-full sm:w-44 overflow-hidden absolute top-full mt-1.5 start-0">
                <ul class="py-2 text-sm text-slate-700 font-medium" aria-labelledby="dropdownRoleButton">
                    <li>
                        <button type="button"
                                onclick="logPilihRole('')"
                                class="w-full text-left px-4 py-2.5 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo empty($filterRole) ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                            <span>Semua Peran</span>
                            <?php if (empty($filterRole)): ?>
                                <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <li>
                        <button type="button"
                                onclick="logPilihRole('pemilik')"
                                class="w-full text-left px-4 py-2.5 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo strtolower($filterRole) === 'pemilik' ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                            <span>Pemilik</span>
                            <?php if (strtolower($filterRole) === 'pemilik'): ?>
                                <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <li>
                        <button type="button"
                                onclick="logPilihRole('karyawan')"
                                class="w-full text-left px-4 py-2.5 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo strtolower($filterRole) === 'karyawan' ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                            <span>Karyawan</span>
                            <?php if (strtolower($filterRole) === 'karyawan'): ?>
                                <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Flowbite Dropdown: Filter Kategori -->
        <div class="relative sm:w-48 shrink-0">
            <button id="dropdownKategoriButton"
                    data-dropdown-toggle="dropdownKategoriMenu"
                    type="button"
                    class="w-full bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:text-slate-900 focus:ring-2 focus:ring-[#0085ff]/20 focus:border-[#0085ff] font-medium rounded-2xl text-sm px-4 py-3 text-center inline-flex items-center justify-between transition-colors shadow-xs cursor-pointer">
                <span class="truncate">
                    <?php echo !empty($filterKategori) ? e($filterKategori) : 'Semua Kategori'; ?>
                </span>
                <svg class="w-2.5 h-2.5 ms-2 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                </svg>
            </button>
            <div id="dropdownKategoriMenu"
                 class="z-20 hidden bg-white divide-y divide-slate-100 rounded-2xl shadow-lg border border-slate-100 w-full sm:w-48 overflow-hidden absolute top-full mt-1.5 start-0">
                <ul class="py-2 text-sm text-slate-700 font-medium" aria-labelledby="dropdownKategoriButton">
                    <li>
                        <button type="button"
                                onclick="logPilihKategori('')"
                                class="w-full text-left px-4 py-2.5 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo empty($filterKategori) ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                            <span>Semua Kategori</span>
                            <?php if (empty($filterKategori)): ?>
                                <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <?php foreach (['Status Pesanan', 'Operasional', 'Transaksi', 'Keamanan', 'Pengaturan'] as $kat): ?>
                        <li>
                            <button type="button"
                                    onclick="logPilihKategori('<?php echo e($kat); ?>')"
                                    class="w-full text-left px-4 py-2.5 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo strcasecmp($filterKategori, $kat) === 0 ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                                <span><?php echo e($kat); ?></span>
                                <?php if (strcasecmp($filterKategori, $kat) === 0): ?>
                                    <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <?php endif; ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Tombol Ekspor CSV Nyata & Reset -->
        <div class="flex items-center gap-2 shrink-0">
            <a href="<?php echo $base; ?>log-activity?ekspor=csv&amp;role=<?php echo urlencode($filterRole); ?>&amp;kategori=<?php echo urlencode($filterKategori); ?>&amp;q=<?php echo urlencode($keyword); ?>"
               id="btn-ekspor-log"
               class="w-full md:w-auto px-5 py-3 bg-[#0085ff] hover:bg-[#0073de] text-white text-sm font-semibold rounded-2xl shadow-sm shadow-[#0085ff]/30 transition-colors flex items-center justify-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Ekspor Log</span>
            </a>

            <?php if ($filterRole !== '' || $filterKategori !== '' || $keyword !== ''): ?>
                <a href="<?php echo $base; ?>log-activity"
                   class="px-3.5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 text-sm font-semibold rounded-2xl transition-colors flex items-center justify-center"
                   title="Reset semua filter">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </a>
            <?php endif; ?>
        </div>

    </form>

    <!-- 3. Tabel Data dengan Header Biru (#0085ff) -->
    <div class="bg-white rounded-3xl shadow-xs border border-slate-100 overflow-hidden">
        
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse" id="tabel-log-aktivitas">
                
                <thead>
                    <tr class="bg-[#0085ff] text-white text-sm font-bold">
                        <th class="py-4 px-6 text-white font-bold whitespace-nowrap">Tanggal</th>
                        <th class="py-4 px-6 text-white font-bold whitespace-nowrap">Pengguna &amp; Peran</th>
                        <th class="py-4 px-6 text-white font-bold whitespace-nowrap">Kategori</th>
                        <th class="py-4 px-6 text-white font-bold">Deskripsi Aktivitas</th>
                        <th class="py-4 px-6 text-white font-bold whitespace-nowrap text-right sm:text-left">IP Address &amp; Rincian</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 text-sm">
                    <?php if (empty($pagedLogs)): ?>
                        <tr>
                            <td colspan="5" class="py-14 px-4 text-center">
                                <div class="max-w-sm mx-auto flex flex-col items-center">
                                    <div class="w-14 h-14 rounded-2xl bg-slate-100 flex items-center justify-center text-slate-400 mb-3">
                                        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <circle cx="11" cy="11" r="8"/>
                                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                            <line x1="8" y1="11" x2="14" y2="11"/>
                                        </svg>
                                    </div>
                                    <h3 class="text-base font-bold text-slate-800">Tidak Ada Rekaman Log</h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Tidak ditemukan catatan audit trail yang cocok dengan kata kunci atau filter yang dipilih.
                                    </p>
                                    <?php if ($filterRole !== '' || $filterKategori !== '' || $keyword !== ''): ?>
                                        <a href="<?php echo $base; ?>log-activity" class="mt-4 px-4 py-2 bg-blue-50 text-[#0085ff] text-xs font-bold rounded-xl hover:bg-blue-100 transition-colors">
                                            Hapus Filter
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pagedLogs as $log): ?>
                            <?php
                            $logRole     = (string) ($log['role'] ?? 'karyawan');
                            $logTanggal  = (string) ($log['tanggal'] ?? '-');
                            $logJam      = (string) ($log['jam'] ?? '-');
                            $logInisial  = (string) ($log['inisial'] ?? '?');
                            $logNama     = (string) ($log['nama_pengguna'] ?? '-');
                            $logKategori = (string) ($log['kategori'] ?? '-');
                            $logDesc     = (string) ($log['deskripsi'] ?? '');
                            $logAksi     = (string) ($log['aksi'] ?? '-');
                            $logIp       = (string) ($log['ip_address'] ?? '-');
                            $logId       = (string) ($log['id_log'] ?? '');
                            $isOwner     = ($logRole === 'pemilik');
                            ?>
                            <tr class="hover:bg-slate-50/70 transition-colors log-row">
                                
                                <!-- Kolom 1: Tanggal & Waktu -->
                                <td class="py-5 px-6 align-top whitespace-nowrap">
                                    <div class="font-bold text-slate-800 text-sm"><?php echo e($logTanggal); ?></div>
                                    <div class="text-xs text-slate-400 mt-0.5 font-medium"><?php echo e($logJam); ?></div>
                                </td>

                                <!-- Kolom 2: Pengguna & Peran -->
                                <td class="py-5 px-6 align-top whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-blue-100 text-[#0085ff] font-bold text-xs flex items-center justify-center shrink-0">
                                            <?php echo e($logInisial); ?>
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 text-sm"><?php echo e($logNama); ?></div>
                                            <div class="mt-0.5">
                                                <?php if ($isOwner): ?>
                                                    <span class="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                                                        <span>Pemilik</span>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-[#0085ff]"></span>
                                                        <span>Karyawan</span>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Kolom 3: Kategori -->
                                <td class="py-5 px-6 align-top whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-sky-50 text-sky-600 border border-sky-100">
                                        <?php echo e($logKategori); ?>
                                    </span>
                                </td>

                                <!-- Kolom 4: Deskripsi Aktivitas & Aksi -->
                                <td class="py-5 px-6 align-top">
                                    <div class="text-slate-800 text-sm leading-relaxed">
                                        <?php
                                            $formattedDesc = e($logDesc);
                                            if (!empty($log['kode_pesanan'])) {
                                                $rawKode = (string) $log['kode_pesanan'];
                                                $kp = e($rawKode);
                                                $formattedDesc = str_replace(
                                                    $kp,
                                                    '<a href="' . e($base) . 'pesanan?cari=' . urlencode($rawKode) . '" class="text-[#0085ff] font-bold hover:underline">' . $kp . '</a>',
                                                    $formattedDesc
                                                );
                                            }
                                            echo $formattedDesc;
                                        ?>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] bg-slate-100 text-slate-600 font-mono font-medium">
                                            <?php echo e($logAksi); ?>
                                        </span>
                                    </div>
                                </td>

                                <!-- Kolom 5: IP Address & Tombol Rincian -->
                                <td class="py-5 px-6 align-top whitespace-nowrap text-right sm:text-left">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-end sm:justify-start gap-2.5">
                                        <span class="text-xs font-mono text-slate-500">
                                            <?php echo e($logIp); ?>
                                        </span>
                                        <button type="button"
                                                class="btn-lihat-rincian inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-blue-50 text-[#0085ff] border border-blue-100 hover:bg-blue-100 text-xs font-semibold transition-colors"
                                                data-id="<?php echo e($logId); ?>"
                                                data-user="<?php echo e($logNama); ?>"
                                                data-role="<?php echo e(ucfirst($logRole)); ?>"
                                                data-waktu="<?php echo e($logTanggal . ' ' . $logJam); ?>"
                                                data-ip="<?php echo e($logIp); ?>"
                                                data-kategori="<?php echo e($logKategori); ?>"
                                                data-aksi="<?php echo e($logAksi); ?>"
                                                data-desc="<?php echo e($logDesc); ?>">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                            <span>Rincian</span>
                                        </button>
                                    </div>
                                </td>

                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 4. Paginasi Halaman (Flowbite Pagination with Dropdown) -->
        <div class="p-5 border-t border-slate-100 flex flex-col md:flex-row items-center justify-between gap-4 bg-white">
            
            <div class="text-xs text-slate-500 font-medium">
                Menampilkan <span class="font-bold text-slate-900"><?php echo $countOnPage; ?></span> dari <span class="font-bold text-slate-900"><?php echo $totalLogs; ?></span> aktivitas
                <span class="text-slate-400 ml-1">(<?php echo $totalHariIni; ?> hari ini)</span>
            </div>

            <nav aria-label="Navigasi Halaman" class="flex flex-wrap items-center justify-center sm:justify-end gap-3">

                <!-- Flowbite Dropdown: Pilih Jumlah Baris Per Halaman -->
                <div class="relative">
                    <button id="dropdownPerPageButton"
                            data-dropdown-toggle="dropdownPerPageMenu"
                            data-dropdown-placement="top"
                            type="button"
                            class="inline-flex items-center justify-between gap-2 px-3.5 py-2 text-xs font-medium text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-[#0085ff]/20 focus:border-[#0085ff] transition-colors cursor-pointer">
                        <span><?php echo (int) $perPage; ?> / halaman</span>
                        <svg class="w-2.5 h-2.5 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                        </svg>
                    </button>
                    <div id="dropdownPerPageMenu"
                         class="z-30 hidden bg-white divide-y divide-slate-100 rounded-xl shadow-lg border border-slate-100 w-36 overflow-hidden absolute bottom-full mb-1.5 end-0">
                        <ul class="py-1.5 text-xs text-slate-700 font-medium" aria-labelledby="dropdownPerPageButton">
                            <?php foreach ([3, 5, 10, 25] as $optPerPage): ?>
                                <?php
                                $perPageUrl = $base . 'log-activity?page=1&per_page=' . $optPerPage
                                    . '&role=' . urlencode($filterRole)
                                    . '&kategori=' . urlencode($filterKategori)
                                    . '&q=' . urlencode($keyword);
                                ?>
                                <li>
                                    <a href="<?php echo e($perPageUrl); ?>"
                                       class="flex items-center justify-between px-3.5 py-2 hover:bg-slate-50 hover:text-[#0085ff] transition-colors <?php echo $perPage === $optPerPage ? 'text-[#0085ff] bg-blue-50/50 font-semibold' : ''; ?>">
                                        <span><?php echo $optPerPage; ?> baris</span>
                                        <?php if ($perPage === $optPerPage): ?>
                                            <svg class="w-3.5 h-3.5 text-[#0085ff]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <?php if ($totalPages > 1): ?>
                    <?php
                    $queryBase = '&per_page=' . (int) $perPage
                        . '&role=' . urlencode($filterRole)
                        . '&kategori=' . urlencode($filterKategori)
                        . '&q=' . urlencode($keyword);
                    $startPage = max(1, $page - 2);
                    $endPage   = min($totalPages, $startPage + 4);
                    if ($endPage - $startPage < 4) {
                        $startPage = max(1, $endPage - 4);
                    }
                    ?>
                    <ul class="inline-flex -space-x-px text-xs font-medium">
                        <li>
                            <?php if ($page > 1): ?>
                                <a href="<?php echo $base; ?>log-activity?page=<?php echo ($page - 1) . e($queryBase); ?>"
                                   class="flex items-center justify-center px-3 h-9 ms-0 leading-tight text-slate-600 bg-white border border-e-0 border-slate-200 rounded-s-xl hover:bg-slate-50 hover:text-slate-900 transition-colors">
                                    Sebelumnya
                                </a>
                            <?php else: ?>
                                <span class="flex items-center justify-center px-3 h-9 ms-0 leading-tight text-slate-400 bg-slate-50 border border-e-0 border-slate-200/80 rounded-s-xl cursor-not-allowed">
                                    Sebelumnya
                                </span>
                            <?php endif; ?>
                        </li>

                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <li>
                                <?php if ($i === $page): ?>
                                    <span aria-current="page"
                                          class="flex items-center justify-center px-3.5 h-9 text-white font-bold bg-[#0085ff] border border-[#0085ff] shadow-xs">
                                        <?php echo $i; ?>
                                    </span>
                                <?php else: ?>
                                    <a href="<?php echo $base; ?>log-activity?page=<?php echo $i . e($queryBase); ?>"
                                       class="flex items-center justify-center px-3.5 h-9 leading-tight text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 hover:text-slate-900 transition-colors">
                                        <?php echo $i; ?>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endfor; ?>

                        <li>
                            <?php if ($page < $totalPages): ?>
                                <a href="<?php echo $base; ?>log-activity?page=<?php echo ($page + 1) . e($queryBase); ?>"
                                   class="flex items-center justify-center px-3 h-9 leading-tight text-slate-600 bg-white border border-slate-200 rounded-e-xl hover:bg-slate-50 hover:text-slate-900 transition-colors">
                                    Berikutnya
                                </a>
                            <?php else: ?>
                                <span class="flex items-center justify-center px-3 h-9 leading-tight text-slate-400 bg-slate-50 border border-slate-200/80 rounded-e-xl cursor-not-allowed">
                                    Berikutnya
                                </span>
                            <?php endif; ?>
                        </li>
                    </ul>
                <?php endif; ?>

            </nav>

        </div>

    </div>

</div>

<!-- Modal Detail Rincian Log -->
<div id="modal-rincian-log" tabindex="-1" aria-hidden="true" class="fixed inset-0 z-50 hidden overflow-y-auto overflow-x-hidden p-4 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs">
    <div class="relative w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-100 overflow-hidden">
        
        <div class="px-6 py-5 bg-[#0085ff] text-white flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white leading-tight">Rincian Rekaman Audit</h3>
                    <p class="text-xs text-blue-100 mt-0.5">Jejak ledger immutable terverifikasi</p>
                </div>
            </div>
            <button type="button" id="btn-tutup-modal" class="text-white/80 hover:text-white p-1 rounded-lg">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="p-6 space-y-4 text-sm">
            <div class="grid grid-cols-2 gap-3 p-3.5 bg-slate-50 rounded-2xl border border-slate-100">
                <div>
                    <div class="text-[11px] font-semibold text-slate-400">Pengguna &amp; Peran</div>
                    <div class="font-bold text-slate-800 mt-0.5" id="modal-user">-</div>
                    <div class="text-xs text-slate-500" id="modal-role">-</div>
                </div>
                <div>
                    <div class="text-[11px] font-semibold text-slate-400">Waktu Kejadian</div>
                    <div class="font-bold text-slate-800 mt-0.5" id="modal-waktu">-</div>
                    <div class="text-xs text-slate-500 font-mono" id="modal-ip">-</div>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="text-xs font-semibold text-slate-500 mb-1">Kategori Aktivitas</div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-sky-50 text-sky-600 border border-sky-100" id="modal-kategori">
                        -
                    </span>
                </div>
                <div class="text-right">
                    <div class="text-xs font-semibold text-slate-500 mb-1">Kode Aksi</div>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-mono font-bold bg-slate-100 text-slate-700" id="modal-aksi">
                        -
                    </span>
                </div>
            </div>

            <div>
                <div class="text-xs font-semibold text-slate-500 mb-1">Deskripsi Lengkap</div>
                <div class="p-3.5 bg-white border border-slate-200 rounded-2xl text-slate-700 leading-relaxed font-normal" id="modal-desc">
                    -
                </div>
            </div>

            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-100 text-xs text-emerald-800 flex items-start gap-2.5">
                <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                <span>Catatan ini tersimpan secara immutable dalam log ledger dan tidak dapat diubah oleh peran apa pun demi integritas sistem.</span>
            </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex justify-end">
            <button type="button" id="btn-tutup-modal-bawah" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors">
                Tutup
            </button>
        </div>

    </div>
</div>

    <!-- Skrip Interaktif: Live Filter Flowbite & Modal Rincian -->
    <script>
        function logPilihRole(val) {
            var input = document.getElementById('input-filter-role');
            var form = document.getElementById('form-filter-log');
            if (input && form) {
                input.value = val;
                form.submit();
            }
        }

        function logPilihKategori(val) {
            var input = document.getElementById('input-filter-kategori');
            var form = document.getElementById('form-filter-log');
            if (input && form) {
                input.value = val;
                form.submit();
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            // Dropdown Toggle Handlers (Dukungan Interaktif Flowbite)
            function initDropdown(btnId, menuId) {
                var btn = document.getElementById(btnId);
                var menu = document.getElementById(menuId);
                if (btn && menu) {
                    btn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        document.querySelectorAll('[id$="Menu"]').forEach(function(m) {
                            if (m !== menu && !m.classList.contains('hidden')) {
                                m.classList.add('hidden');
                            }
                        });
                        menu.classList.toggle('hidden');
                    });
                    document.addEventListener('click', function (e) {
                        if (!btn.contains(e.target) && !menu.contains(e.target)) {
                            menu.classList.add('hidden');
                        }
                    });
                }
            }

            initDropdown('dropdownRoleButton', 'dropdownRoleMenu');
            initDropdown('dropdownKategoriButton', 'dropdownKategoriMenu');
            initDropdown('dropdownPerPageButton', 'dropdownPerPageMenu');

            // Pencarian dengan Debounce
            var inputCari = document.getElementById('input-cari-log');
            var formFilter = document.getElementById('form-filter-log');
            if (inputCari && formFilter) {
                var debounceTimeout = null;
                inputCari.addEventListener('input', function () {
                    clearTimeout(debounceTimeout);
                    debounceTimeout = setTimeout(function () {
                        formFilter.submit();
                    }, 400);
                });
            }

            // Modal Rincian Log
            var modal = document.getElementById('modal-rincian-log');
            var btnTutup = document.getElementById('btn-tutup-modal');
            var btnTutupBawah = document.getElementById('btn-tutup-modal-bawah');

            document.querySelectorAll('.btn-lihat-rincian').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.getElementById('modal-user').textContent = this.dataset.user || '-';
                    document.getElementById('modal-role').textContent = this.dataset.role || '-';
                    document.getElementById('modal-waktu').textContent = this.dataset.waktu || '-';
                    document.getElementById('modal-ip').textContent = 'IP: ' + (this.dataset.ip || '-');
                    document.getElementById('modal-kategori').textContent = this.dataset.kategori || '-';
                    document.getElementById('modal-aksi').textContent = this.dataset.aksi || '-';
                    document.getElementById('modal-desc').textContent = this.dataset.desc || '-';
                    if (modal) modal.classList.remove('hidden');
                });
            });

            var closeModal = function () {
                if (modal) modal.classList.add('hidden');
            };

            if (btnTutup) btnTutup.addEventListener('click', closeModal);
            if (btnTutupBawah) btnTutupBawah.addEventListener('click', closeModal);
            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) closeModal();
                });
            }
        });
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
