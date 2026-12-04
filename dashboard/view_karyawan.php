<?php
/**
 * Fast Wash - Halaman Dasbor Karyawan
 * Antarmuka Tugas & Presensi Karyawan berbasis data database.
 * Menggunakan komponen Flowbite CSS.
 * Menerima variabel dari dashboard_controller_index():
 * $base, $title, $userName, $metrik, $antrianPengerjaan, $hariIniIndonesia, $presensiHariIni.
 */

// Inisialisasi variabel defensif (mencegah PHP Notice/Warning & Intelephense: Undefined variable)
$base              = isset($base) ? (string) $base : './';
$title             = isset($title) ? (string) $title : 'Dasbor Karyawan';
$userName          = isset($userName) ? (string) $userName : ($_SESSION['nama'] ?? 'Karyawan');
$metrik            = (isset($metrik) && is_array($metrik)) ? $metrik : [];
$antrianPengerjaan = (isset($antrianPengerjaan) && is_array($antrianPengerjaan)) ? $antrianPengerjaan : [];
$hariIniIndonesia  = isset($hariIniIndonesia) ? (string) $hariIniIndonesia : date('d F Y');
$presensiHariIni   = (isset($presensiHariIni) && is_array($presensiHariIni)) ? $presensiHariIni : [];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="h-full flex flex-col justify-between gap-3 sm:gap-4 lg:gap-5 min-h-0 bg-[#EFF6FF]">

    <!-- 1. Sapaan & Tombol Pesanan Baru (Header Section - Shrink 0) -->
    <div class="shrink-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <p class="text-xs sm:text-sm font-semibold text-[#0085ff]">Selamat datang, <?php echo e($userName); ?></p>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#11315b] tracking-tight">Berikut tugas Anda hari ini</h1>
        </div>
        <a href="<?php echo $base; ?>transaksi/tambah"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#0085ff] hover:bg-[#0073e6] text-white font-bold rounded-2xl shadow-md shadow-[#0085ff]/30 hover:shadow-lg transition-all shrink-0 text-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Pesanan Baru</span>
        </a>
    </div>

    <!-- 2. Empat Kartu Ringkasan Metrik (KPI Cards - Shrink 0) -->
    <div class="shrink-0 grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">

        <!-- Kartu 1: Pesanan Hari Ini -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-3.5 sm:p-4 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pesanan Hari Ini</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-0.5"><?php echo (int) ($metrik['pesanan_hari_ini'] ?? 0); ?></p>
                <p class="text-[11px] font-semibold text-emerald-500 mt-0.5"><?php echo e($metrik['selisih_kemarin'] ?? '+0 dari kemarin'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/>
                </svg>
            </div>
        </div>

        <!-- Kartu 2: Sedang Diproses -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-3.5 sm:p-4 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Sedang Diproses</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-0.5"><?php echo (int) ($metrik['sedang_diproses'] ?? 0); ?></p>
                <p class="text-[11px] font-semibold text-teal-600 mt-0.5"><?php echo e($metrik['info_proses'] ?? '0 menunggu diproses'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="4"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41m14.14-14.14l-1.41 1.41"/>
                </svg>
            </div>
        </div>

        <!-- Kartu 3: Siap Diambil -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-3.5 sm:p-4 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Siap Diambil</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-0.5"><?php echo (int) ($metrik['siap_diambil'] ?? 0); ?></p>
                <p class="text-[11px] font-semibold text-emerald-600 mt-0.5"><?php echo e($metrik['info_siap'] ?? '0 menunggu bayar'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
            </div>
        </div>

        <!-- Kartu 4: Jam Kerja -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-3.5 sm:p-4 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Jam Kerja</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-0.5"><?php echo e($metrik['jam_kerja'] ?? '0j 0m'); ?></p>
                <p class="text-[11px] font-medium text-slate-400 mt-0.5"><?php echo e($metrik['jam_masuk'] ?? 'Belum check-in'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"/>
                    <polyline points="12 6 12 12 16 14"/>
                </svg>
            </div>
        </div>

    </div>

    <!-- 3. Dua Kolom Utama: Antrian Pengerjaan & Absensi Hari Ini (Flex 1 Min-H-0) -->
    <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-3 gap-4 lg:gap-5">

        <!-- Kolom Kiri (2/3): Antrian Pengerjaan -->
        <div class="lg:col-span-2 bg-white rounded-2xl lg:rounded-3xl p-4 sm:p-5 shadow-xs border border-slate-100 flex flex-col justify-between min-h-0">
            <div class="shrink-0 flex items-center justify-between pb-2.5 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-800">Antrian Pengerjaan</h2>
                <a href="<?php echo $base; ?>pesanan" class="text-xs sm:text-sm font-semibold text-[#0085ff] hover:underline">Lihat Semua</a>
            </div>

            <div class="flex-1 flex flex-col justify-around divide-y divide-slate-100 my-1 overflow-hidden">
                <?php if (empty($antrianPengerjaan)): ?>
                    <div class="py-8 text-center text-slate-400 text-xs sm:text-sm">
                        Tidak ada antrian pengerjaan saat ini.
                    </div>
                <?php else: ?>
                    <?php foreach ($antrianPengerjaan as $item): ?>
                        <div class="py-1.5 flex items-center justify-between gap-3 hover:bg-slate-50/50 rounded-xl px-2 -mx-2 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/>
                                    </svg>
                                </div>
                                <div class="truncate">
                                    <p class="text-sm font-bold text-slate-800 truncate"><?php echo e($item['nama_pelanggan'] ?? '-'); ?></p>
                                    <p class="text-xs text-slate-400 truncate">
                                        <span class="font-medium text-slate-600"><?php echo e($item['kode_pesanan'] ?? '-'); ?></span> &middot; <?php echo e($item['layanan'] ?? '-'); ?> &middot; <?php echo e((string) ($item['berat_kg'] ?? 0)); ?> kg
                                    </p>
                                </div>
                            </div>
                            <span class="px-3 py-1 rounded-full text-[11px] font-bold shrink-0 <?php echo e($item['badge_class'] ?? 'bg-slate-50 text-slate-600 border border-slate-200'); ?>">
                                <?php echo e($item['badge_label'] ?? '-'); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kolom Kanan (1/3): Absensi Hari Ini -->
        <div class="bg-white rounded-3xl p-6 shadow-xs border border-slate-100 h-fit self-start">
            <h2 class="text-xl font-bold text-slate-900 tracking-tight">Absensi Hari Ini</h2>
            <p class="text-sm text-slate-500 mt-1"><?php echo e($hariIniIndonesia); ?></p>

            <!-- Box Jam Masuk & Pulang -->
            <div class="grid grid-cols-2 gap-3 mt-6">
                <div class="bg-[#e6f9ed] rounded-2xl p-4">
                    <p class="text-sm font-medium text-slate-600">Check-in</p>
                    <p class="text-2xl font-bold text-[#1f5e3b] mt-1"><?php echo e($presensiHariIni['jam_masuk'] ?? '--:--'); ?></p>
                </div>
                <div class="bg-[#f4f7f9] rounded-2xl p-4">
                    <p class="text-sm font-medium text-slate-600">Check-out</p>
                    <p class="text-2xl font-bold text-slate-700 mt-1"><?php echo e($presensiHariIni['jam_pulang'] ?? '--:--'); ?></p>
                </div>
            </div>

            <!-- Tombol Buka Absensi -->
            <a href="<?php echo $base; ?>absensi"
               class="w-full mt-6 py-3.5 border-2 border-[#0085ff] text-[#0085ff] hover:bg-blue-50/70 font-semibold rounded-2xl flex items-center justify-center gap-2.5 transition-colors text-base">
                <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                    <polyline points="10 17 15 12 10 7"/>
                    <line x1="15" y1="12" x2="3" y2="12"/>
                </svg>
                <span>Buka Absensi</span>
            </a>
        </div>

    </div>

</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
