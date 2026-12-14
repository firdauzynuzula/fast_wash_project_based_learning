<?php
/**
 * Fast Wash - Halaman Dasbor Pemilik
 * Antarmuka Kinerja Bisnis & Analitik sesuai desain Figma (Fast Wash - Dasboard (Pemilik).png)
 * Menggunakan komponen Flowbite CSS dan ApexCharts.
 * Menerima variabel dari dashboard_controller_index():
 * $base, $title, $userName, $kpiPesanan, $kpiPendapatan, $kpiPelanggan, $kpiSiapDiambil,
 * $labelTotal7Hari, $pesananTerbaru, $jsonCategories, $jsonSeries.
 */

// Inisialisasi variabel defensif (mencegah PHP Notice/Warning & Intelephense: Undefined variable)
$base            = isset($base) ? (string) $base : './';
$title           = isset($title) ? (string) $title : 'Dasbor Pemilik';
$userName        = isset($userName) ? (string) $userName : ($_SESSION['nama'] ?? 'Pemilik');
$kpiPesanan      = (isset($kpiPesanan) && is_array($kpiPesanan)) ? $kpiPesanan : [];
$kpiPendapatan   = (isset($kpiPendapatan) && is_array($kpiPendapatan)) ? $kpiPendapatan : [];
$kpiPelanggan    = (isset($kpiPelanggan) && is_array($kpiPelanggan)) ? $kpiPelanggan : [];
$kpiSiapDiambil  = (isset($kpiSiapDiambil) && is_array($kpiSiapDiambil)) ? $kpiSiapDiambil : [];
$labelTotal7Hari = isset($labelTotal7Hari) ? (string) $labelTotal7Hari : 'Rp 0';
$pesananTerbaru  = (isset($pesananTerbaru) && is_array($pesananTerbaru)) ? $pesananTerbaru : [];
$jsonCategories  = (isset($jsonCategories) && is_string($jsonCategories) && $jsonCategories !== '') ? $jsonCategories : '[]';
$jsonSeries      = (isset($jsonSeries) && is_string($jsonSeries) && $jsonSeries !== '') ? $jsonSeries : '[]';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="h-full flex flex-col justify-between gap-3 sm:gap-4 lg:gap-5 min-h-0 bg-[#EFF6FF]">

    <!-- 1. Sapaan & Tombol Pesanan Baru (Header Section - Shrink 0) -->
    <div class="shrink-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <p class="text-xs sm:text-sm font-semibold text-[#0085ff]">Selamat datang, <?php echo e($userName); ?></p>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0085ff] tracking-tight">Berikut adalah kinerja Fast Wash hari ini</h1>
        </div>
        <a href="<?php echo $base; ?>pesanan/tambah"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#0085ff] hover:bg-[#0073e6] text-white font-bold rounded-2xl shadow-md shadow-[#0085ff]/30 hover:shadow-lg transition-all shrink-0 text-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Pesanan Baru</span>
        </a>
    </div>

    <!-- 2. Empat Kartu Ringkasan Metrik (KPI Cards - Shrink 0) -->
    <div class="shrink-0 grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">

        <!-- Kartu 1: Total Pesanan -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-4 sm:p-5 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Pesanan</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-1"><?php echo max(0, (int) ($kpiPesanan['total'] ?? 0)); ?></p>
                <p class="text-[11px] font-semibold <?php echo e($kpiPesanan['perubahan']['class'] ?? 'text-slate-400'); ?> mt-1">
                    <?php echo e($kpiPesanan['perubahan']['label'] ?? '0 pesanan hari ini'); ?>
                </p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/>
                </svg>
            </div>
        </div>

        <!-- Kartu 2: Pendapatan Hari Ini -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-4 sm:p-5 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pendapatan Hari Ini</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-1"><?php echo e($kpiPendapatan['nominal'] ?? 'Rp 0'); ?></p>
                <p class="text-[11px] font-semibold <?php echo e($kpiPendapatan['perubahan']['class'] ?? 'text-slate-400'); ?> mt-1">
                    <?php echo e($kpiPendapatan['perubahan']['label'] ?? 'Rp 0 hari ini'); ?>
                </p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0 font-bold text-base">
                $
            </div>
        </div>

        <!-- Kartu 3: Pelanggan Aktif -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-4 sm:p-5 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Pelanggan Aktif</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-1"><?php echo max(0, (int) ($kpiPelanggan['aktif'] ?? 0)); ?></p>
                <p class="text-[11px] font-semibold text-emerald-500 mt-1"><?php echo e($kpiPelanggan['baru'] ?? '+0 baru di minggu ini'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
        </div>

        <!-- Kartu 4: Siap Diambil -->
        <div class="bg-white rounded-2xl lg:rounded-3xl p-4 sm:p-5 shadow-xs border border-slate-100 flex items-start justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Siap Diambil</p>
                <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-1"><?php echo max(0, (int) ($kpiSiapDiambil['total'] ?? 0)); ?></p>
                <p class="text-[11px] font-semibold text-emerald-600 mt-1"><?php echo e($kpiSiapDiambil['sebelum17'] ?? '0 pesanan siap diambil'); ?></p>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
            </div>
        </div>

    </div>

    <!-- 3. Dua Kolom Utama: Gambaran Pendapatan (Grafik) & Pesanan Terbaru -->
    <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-5 gap-4 lg:gap-5">

        <!-- Kolom Kiri (3/5): Gambaran Pendapatan (Flowbite / ApexCharts Card) -->
        <div class="lg:col-span-3 bg-white rounded-2xl lg:rounded-3xl p-5 sm:p-6 shadow-xs border border-slate-100 flex flex-col justify-between min-h-0">
            <div class="shrink-0 flex items-start justify-between pb-2">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-800 tracking-tight">Gambaran Pendapatan</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Minggu ini (Senin – Minggu)</p>
                </div>
                <div class="text-right">
                    <span class="text-base sm:text-lg font-extrabold text-[#0085ff]"><?php echo e($labelTotal7Hari); ?></span>
                </div>
            </div>

            <!-- Kontainer Grafik -->
            <div class="flex-1 w-full relative min-h-[220px] flex items-center justify-center">
                <div id="pemilik-revenue-chart" class="w-full h-full"></div>
                <div id="chart-fallback" class="hidden text-xs text-slate-400 text-center py-8">
                    Grafik tidak dapat dimuat
                </div>
            </div>
        </div>

        <!-- Kolom Kanan (2/5): Pesanan Terbaru -->
        <div class="lg:col-span-2 bg-white rounded-2xl lg:rounded-3xl p-5 sm:p-6 shadow-xs border border-slate-100 flex flex-col justify-between min-h-0">
            <div class="shrink-0 flex items-center justify-between pb-3 border-b border-slate-100">
                <h2 class="text-base sm:text-lg font-bold text-slate-800 tracking-tight">Pesanan Terbaru</h2>
                <a href="<?php echo $base; ?>pesanan" class="text-xs sm:text-sm font-semibold text-[#0085ff] hover:underline">Lihat Semua</a>
            </div>

            <div class="flex-1 flex flex-col justify-around divide-y divide-slate-100 my-1 overflow-hidden">
                <?php if (empty($pesananTerbaru)): ?>
                    <div class="py-8 text-center text-slate-400 text-xs sm:text-sm">
                        Belum ada pesanan terbaru.
                    </div>
                <?php else: ?>
                    <?php foreach ($pesananTerbaru as $item): ?>
                        <?php
                        $itemStatus = (string) ($item['status'] ?? '');
                        $badge = function_exists('dashboard_badge_status')
                            ? dashboard_badge_status($itemStatus)
                            : ['label' => $itemStatus !== '' ? $itemStatus : '-', 'class' => 'bg-slate-50 text-slate-600 border border-slate-200'];
                        $tglSingkat = function_exists('dashboard_format_tanggal_singkat')
                            ? dashboard_format_tanggal_singkat($item['tanggal_pesan'] ?? null)
                            : (string) ($item['tanggal_pesan'] ?? '-');
                        ?>
                        <div class="py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/50 rounded-xl px-2 -mx-2 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-[#eaf3fe] text-[#0085ff] flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/>
                                    </svg>
                                </div>
                                <div class="truncate">
                                    <p class="text-sm font-bold text-slate-800 truncate"><?php echo e($item['nama_pelanggan'] ?? '-'); ?></p>
                                    <p class="text-xs text-slate-400 truncate mt-0.5">
                                        <span class="font-medium text-slate-600"><?php echo e($item['kode_pesanan'] ?? '-'); ?></span> &middot; <?php echo e($item['layanan'] ?? '-'); ?> &middot; <?php echo e((string) ($item['total_qty'] ?? 0)); ?> kg
                                    </p>
                                </div>
                            </div>
                            <div class="shrink-0 flex flex-col items-end">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?php echo e($badge['class'] ?? ''); ?>">
                                    <?php echo e($badge['label'] ?? ''); ?>
                                </span>
                                <span class="text-[11px] text-slate-400 mt-1">
                                    <?php echo e($tglSingkat); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>

</div>

<!-- Dependensi Script ApexCharts & Inisialisasi Grafik -->
<script src="<?php echo asset_url('assets/vendor/apexcharts.min.js'); ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const chartEl = document.getElementById('pemilik-revenue-chart');
    const fallbackEl = document.getElementById('chart-fallback');

    if (typeof ApexCharts === 'undefined' || !chartEl) {
        if (fallbackEl) fallbackEl.classList.remove('hidden');
        return;
    }

    const categories = <?php echo $jsonCategories; ?>;
    const seriesData = <?php echo $jsonSeries; ?>;

    const chartOptions = {
        chart: {
            height: 240,
            type: 'line',
            fontFamily: 'Inter, sans-serif',
            toolbar: { show: false },
            sparkline: { enabled: false },
            zoom: { enabled: false },
            dropShadow: {
                enabled: true,
                top: 8,
                left: 0,
                blur: 8,
                color: '#0085ff',
                opacity: 0.28
            }
        },
        stroke: {
            curve: 'smooth',
            width: 3.5,
            colors: ['#0085ff']
        },
        series: [{
            name: 'Pendapatan',
            data: seriesData
        }],
        xaxis: {
            categories: categories,
            labels: {
                style: {
                    colors: '#94a3b8',
                    fontSize: '12px',
                    fontWeight: 500
                },
                rotate: 0,
                hideOverlappingLabels: false,
                trim: false,
                offsetY: 2
            },
            axisBorder: { show: false },
            axisTicks: { show: false }
        },
        yaxis: {
            show: false
        },
        grid: {
            show: false,
            padding: {
                left: 30,
                right: 30,
                top: 8,
                bottom: 4
            }
        },
        responsive: [{
            breakpoint: 480,
            options: {
                xaxis: {
                    labels: {
                        style: {
                            fontSize: '10px'
                        }
                    }
                },
                grid: {
                    padding: {
                        left: 22,
                        right: 22
                    }
                }
            }
        }],
        tooltip: {
            theme: 'light',
            y: {
                formatter: function (val) {
                    return 'Rp ' + Number(val).toLocaleString('id-ID');
                }
            }
        },
        markers: {
            size: 0,
            hover: {
                size: 5,
                sizeOffset: 2
            }
        }
    };

    try {
        const chart = new ApexCharts(chartEl, chartOptions);
        chart.render();
    } catch (e) {
        console.error('Gagal merender grafik dasbor:', e);
        if (fallbackEl) fallbackEl.classList.remove('hidden');
    }
});
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
