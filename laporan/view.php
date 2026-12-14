<?php
/**
 * Fast Wash - View Modul Laporan
 * Template antarmuka presisi sesuai mockup Figma (Fast Wash - Laporan (Pemilik).png)
 * Menerima variabel dari laporan_controller_index():
 * $kpi, $deretHarian, $pendapatanLayanan, $periode, $mulai, $akhir, $labelPeriode, $jsonCategories, $jsonSeries.
 */

// Inisialisasi variabel defensif (mencegah galat PHP Notice / Warning: Undefined variable)
$base              = $base ?? './';
$kpi               = (isset($kpi) && is_array($kpi)) ? $kpi : [];
$periode           = $periode ?? 'bulanan';
$mulai             = $mulai ?? date('Y-m-01');
$akhir             = $akhir ?? date('Y-m-t');
$labelPeriode      = $labelPeriode ?? (date('d M Y', strtotime($mulai)) . ' – ' . date('d M Y', strtotime($akhir)));
$deretHarian       = (isset($deretHarian) && is_array($deretHarian)) ? $deretHarian : [];
$pendapatanLayanan = (isset($pendapatanLayanan) && is_array($pendapatanLayanan)) ? $pendapatanLayanan : [];
$jsonCategories    = (isset($jsonCategories) && is_string($jsonCategories) && $jsonCategories !== '') ? $jsonCategories : '[]';
$jsonSeries        = (isset($jsonSeries) && is_string($jsonSeries) && $jsonSeries !== '') ? $jsonSeries : '[]';

if (!function_exists('format_rupiah')) {
    function format_rupiah(float|int|null $angka, bool $spasi = true): string
    {
        return 'Rp' . ($spasi ? ' ' : '') . number_format((float) ($angka ?? 0), 0, ',', '.');
    }
}

// Format ringkas total pendapatan untuk header grafik (misal: "Rp 7.8Jt")
$totalOmset = (float) ($kpi['total_pendapatan'] ?? 0);
if ($totalOmset >= 1000000) {
    $teksTotalGrafik = 'Rp ' . rtrim(rtrim(number_format($totalOmset / 1000000, 1, '.', ''), '0'), '.') . 'Jt';
} else {
    $teksTotalGrafik = format_rupiah($totalOmset, true);
}

// Breadcrumb Top Header Bar sesuai mockup Figma
$breadcrumb = [
    ['label' => 'Laporan Pendapatan', 'url' => 'laporan'],
    ['label' => $labelPeriode, 'url' => ''],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="space-y-7 pb-12">

    <!-- Header Judul Halaman & Tombol Unduh PDF Laporan Keuangan -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pt-1">
        <div>
            <p class="text-sm font-semibold text-[#0085ff]">Keuangan Fast Wash</p>
            <h1 class="text-3xl font-bold tracking-tight text-[#0085ff] mt-0.5">Laporan Pendapatan</h1>
            <p class="text-sm text-slate-500 mt-1"><?= e($labelPeriode) ?></p>
        </div>

        <a href="<?= e($base . 'laporan/export_pdf?' . http_build_query(['periode' => $periode, 'mulai' => $mulai, 'akhir' => $akhir])) ?>"
           class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#0085ff] hover:bg-blue-600 text-white text-sm font-semibold rounded-xl transition-colors shadow-xs self-start sm:self-auto">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
            </svg>
            Unduh PDF
        </a>
    </div>

    <!-- 4 Kartu KPI Keuangan (Persis Fast Wash - Laporan (Pemilik).png) -->
    <section class="grid gap-5 grid-cols-1 sm:grid-cols-2 xl:grid-cols-4" aria-label="KPI Keuangan">

        <!-- Card 1: Total Pendapatan -->
        <div class="rounded-3xl border border-slate-100 bg-white py-6 px-3 shadow-[0_6px_20px_rgba(15,23,42,0.05)] flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-slate-500">Total Pendapatan</p>
                <p class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900">
                    <?= format_rupiah($kpi['total_pendapatan'] ?? 0) ?>
                </p>
                <p class="mt-2 text-xs text-slate-400">Pembayaran yang sudah diterima</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-[#dcefff] text-[#0085ff] flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2.5" y="6" width="19" height="12" rx="2.5"/>
                    <circle cx="12" cy="12" r="2.5"/>
                </svg>
            </div>
        </div>

        <!-- Card 2: Belum Dibayar -->
        <div class="rounded-3xl border border-slate-100 bg-white py-6 px-2 shadow-[0_6px_20px_rgba(15,23,42,0.05)] flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-slate-500">Belum Dibayar</p>
                <p class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900">
                    <?= format_rupiah($kpi['belum_dibayar'] ?? 0) ?>
                </p>
                <p class="mt-2 text-xs text-slate-400">
                    <?= (int) ($kpi['jumlah_belum_lunas'] ?? 0) ?> pesanan menunggu pembayaran
                </p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-[#fdeec2] text-[#d97706] flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-2"/>
                    <path d="M21 8H5"/>
                    <path d="M16 12h5v4h-5a2 2 0 0 1 0-4Z"/>
                </svg>
            </div>
        </div>

        <!-- Card 3: Transaksi Lunas -->
        <div class="rounded-3xl border border-slate-100 bg-white py-8 px-2.5 shadow-[0_6px_20px_rgba(15,23,42,0.05)] flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-slate-500">Transaksi Lunas</p>
                <p class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900">
                    <?= (int) ($kpi['pesanan_lunas'] ?? 0) ?>
                </p>
                <p class="mt-2 text-xs text-slate-400">
                    Dari <?= (int) ($kpi['total_pesanan'] ?? 0) ?> pesanan dalam periode ini
                </p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-[#d5f5e3] text-[#059669] flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/>
                    <path d="M14 3v5h5"/>
                    <path d="m9.5 14 2 2 3.5-4"/>
                </svg>
            </div>
        </div>

        <!-- Card 4: Rata-rata Transaksi -->
        <div class="rounded-3xl border border-slate-100 bg-white py-8 px-3 shadow-[0_6px_20px_rgba(15,23,42,0.05)] flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-slate-500">Rata-rata Transaksi</p>
                <p class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900">
                    <?= format_rupiah($kpi['rata_rata_transaksi'] ?? 0) ?>
                </p>
                <p class="mt-2 text-xs text-slate-400">Per transaksi lunas</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-[#64748b] flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 3l4 3-2 5-3-1v10H9V10L6 11 4 6l4-3c1 1.5 3 2 4 2s3-.5 4-2z"/>
                </svg>
            </div>
        </div>

    </section>

    <!-- Filter Bar di Bawah Kartu KPI (Flowbite Dropdown Button + Flowbite Datepicker) -->
    <?php
    $opsiPeriode = [
        'bulanan'  => 'Bulanan',
        'harian'   => 'Harian',
        'mingguan' => 'Mingguan',
        'tahunan'  => 'Tahunan',
        'kustom'   => 'Kustom',
    ];
    $labelPeriodeAktif = $opsiPeriode[$periode] ?? 'Bulanan';
    $mulaiDisplay      = date('d/m/Y', strtotime($mulai));
    $akhirDisplay      = date('d/m/Y', strtotime($akhir));
    ?>
    <div class="no-print">
        <form id="form-periode" method="GET" action="<?= $base ?>laporan" class="flex flex-wrap items-end gap-4">
            <input type="hidden" id="periode" name="periode" value="<?= e($periode) ?>">
            <input type="hidden" id="mulai" name="mulai" value="<?= e($mulai) ?>">
            <input type="hidden" id="akhir" name="akhir" value="<?= e($akhir) ?>">

            <!-- Filter Periode (Flowbite Dropdown Button) -->
            <div class="w-40 sm:w-44">
                <label class="block text-xs font-medium text-slate-500 mb-1.5">Periode</label>
                <button id="dropdownPeriodeButton"
                        data-dropdown-toggle="dropdownPeriodeMenu"
                        type="button"
                        class="bg-white border border-slate-200 hover:bg-slate-50 text-slate-800 text-sm font-medium rounded-2xl focus:ring-4 focus:outline-none focus:ring-blue-100 inline-flex items-center justify-between w-full px-3.5 py-2.5 shadow-xs transition-colors">
                    <span class="inline-flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <span id="label-periode-aktif"><?= e($labelPeriodeAktif) ?></span>
                    </span>
                    <svg class="w-3 h-3 text-slate-400 ms-2 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                    </svg>
                </button>

                <!-- Menu Dropdown Flowbite -->
                <div id="dropdownPeriodeMenu" class="z-30 hidden bg-white divide-y divide-slate-100 rounded-2xl shadow-lg border border-slate-100 w-44">
                    <ul class="py-1.5 text-sm text-slate-700" aria-labelledby="dropdownPeriodeButton">
                        <?php foreach ($opsiPeriode as $key => $label): ?>
                            <?php $aktif = ($periode === $key); ?>
                            <li>
                                <button type="button"
                                        data-periode-option="<?= e($key) ?>"
                                        data-periode-label="<?= e($label) ?>"
                                        class="w-full text-left px-4 py-2 flex items-center justify-between hover:bg-slate-50 transition-colors <?= $aktif ? 'bg-blue-50/70 text-[#0085ff] font-semibold' : 'text-slate-700' ?>">
                                    <span><?= e($label) ?></span>
                                    <?php if ($aktif): ?>
                                        <svg class="w-4 h-4 text-[#0085ff]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    <?php endif; ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Tanggal Mulai (Flowbite Datepicker) -->
            <div class="w-44 sm:w-48">
                <label for="mulai-display" class="block text-xs font-medium text-slate-500 mb-1.5">Tanggal mulai</label>
                <div class="relative">
                    <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M20 4a2 2 0 0 0-2-2h-2V1a1 1 0 0 0-2 0v1h-3V1a1 1 0 0 0-2 0v1H6V1a1 1 0 0 0-2 0v1H2a2 2 0 0 0-2 2v2h20V4ZM0 18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8H0v10Zm5-8h10a1 1 0 0 1 0 2H5a1 1 0 0 1 0-2Z"/>
                        </svg>
                    </div>
                    <input id="mulai-display"
                           type="text"
                           datepicker
                           datepicker-autohide
                           datepicker-format="dd/mm/yyyy"
                           value="<?= e($mulaiDisplay) ?>"
                           placeholder="dd/mm/yyyy"
                           autocomplete="off"
                           class="bg-white border border-slate-200 text-slate-800 text-sm font-medium rounded-2xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full ps-10 p-2.5 shadow-xs cursor-pointer">
                </div>
            </div>

            <!-- Tanggal Akhir (Flowbite Datepicker) -->
            <div class="w-44 sm:w-48">
                <label for="akhir-display" class="block text-xs font-medium text-slate-500 mb-1.5">Tanggal akhir</label>
                <div class="relative">
                    <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M20 4a2 2 0 0 0-2-2h-2V1a1 1 0 0 0-2 0v1h-3V1a1 1 0 0 0-2 0v1H6V1a1 1 0 0 0-2 0v1H2a2 2 0 0 0-2 2v2h20V4ZM0 18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8H0v10Zm5-8h10a1 1 0 0 1 0 2H5a1 1 0 0 1 0-2Z"/>
                        </svg>
                    </div>
                    <input id="akhir-display"
                           type="text"
                           datepicker
                           datepicker-autohide
                           datepicker-format="dd/mm/yyyy"
                           value="<?= e($akhirDisplay) ?>"
                           placeholder="dd/mm/yyyy"
                           autocomplete="off"
                           class="bg-white border border-slate-200 text-slate-800 text-sm font-medium rounded-2xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full ps-10 p-2.5 shadow-xs cursor-pointer">
                </div>
            </div>
        </form>
    </div>

    <!-- Baris Grafik & Layanan (Persis Fast Wash - Laporan (Pemilik).png) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Kolom Kiri: Gambaran Pendapatan (ApexCharts Area Chart) -->
        <section class="lg:col-span-2 rounded-3xl border border-slate-100 bg-white p-6 sm:p-8 shadow-[0_6px_20px_rgba(15,23,42,0.05)] print-break-inside-avoid" aria-labelledby="judul-grafik">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="judul-grafik" class="text-xl font-bold tracking-tight text-[#0f2747]">Gambaran Pendapatan</h2>
                    <p class="mt-1 text-sm text-slate-400">
                        <?= $periode === 'mingguan' ? '7 hari terakhir' : e($labelPeriode) ?>
                    </p>
                </div>
                <p class="text-xl font-extrabold tracking-tight text-[#0085ff]">
                    <?= e($teksTotalGrafik) ?>
                </p>
            </div>

            <!-- Kontainer Grafik ApexCharts Flowbite -->
            <div class="mt-4 w-full">
                <div id="chart-pendapatan" class="w-full h-64 sm:h-72"></div>
            </div>
        </section>

        <!-- Kolom Kanan: Pendapatan per Layanan (Progress Bar Tematik) -->
        <section class="rounded-3xl border border-slate-100 bg-white p-6 sm:p-8 shadow-[0_6px_20px_rgba(15,23,42,0.05)] print-break-inside-avoid" aria-labelledby="judul-layanan">
            <h2 id="judul-layanan" class="text-xl font-bold tracking-tight text-slate-900">Pendapatan per Layanan</h2>
            <p class="mt-1 text-sm text-slate-400">Berdasarkan transaksi lunas</p>

            <ul class="mt-8 space-y-6">
                <?php if (empty($pendapatanLayanan)): ?>
                    <li class="text-center py-12 text-slate-400 text-xs">
                        Belum ada transaksi lunas pada periode ini.
                    </li>
                <?php else: ?>
                    <?php
                    $warnaMapping = [
                        'cuci kering'    => 'bg-[#059669]',
                        'setrika'        => 'bg-[#d97706]',
                        'cuci + setrika' => 'bg-[#0085ff]',
                        'cuci komplit'   => 'bg-[#0085ff]',
                        'dry clean'      => 'bg-purple-600',
                    ];
                    $warnaFallback = ['bg-[#059669]', 'bg-[#d97706]', 'bg-[#0085ff]', 'bg-cyan-600', 'bg-rose-500'];
                    $idx = 0;
                    ?>
                    <?php foreach ($pendapatanLayanan as $item): ?>
                        <?php
                        $nama = $item['nama_layanan'] ?? '-';
                        $namaKey = mb_strtolower(trim($nama));
                        $masihAktif = array_key_exists('masih_aktif', $item) ? (bool) $item['masih_aktif'] : true;
                        $persen = (int) round((float) ($item['persentase'] ?? 0));
                        $barColor = $warnaMapping[$namaKey] ?? $warnaFallback[$idx % count($warnaFallback)];
                        $idx++;
                        ?>
                        <li>
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-[15px] font-semibold text-slate-800">
                                    <?= e($nama) ?>
                                    <?php if (!$masihAktif): ?>
                                        <span class="ms-1.5 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500">Diarsipkan</span>
                                    <?php endif; ?>
                                </p>
                                <div class="text-right">
                                    <p class="text-[15px] font-bold text-slate-900"><?= format_rupiah((float) ($item['total_pendapatan'] ?? 0)) ?></p>
                                    <p class="text-xs font-semibold text-slate-400"><?= $persen ?>%</p>
                                </div>
                            </div>
                            <div class="mt-2.5 h-2.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow="<?= $persen ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Porsi <?= e($nama) ?>">
                                <div class="h-full rounded-full <?= $barColor ?> transition-all duration-500" style="width: <?= $persen ?>%"></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </section>

    </div>

</div>

<!-- Script Vendor ApexCharts -->
<script src="<?= asset_url('assets/vendor/apexcharts.min.js') ?>"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Inisialisasi Grafik Area ApexCharts Flowbite
    const categories = <?= $jsonCategories ?>;
    const seriesData = <?= $jsonSeries ?>;

    const chartOptions = {
        chart: {
            height: 270,
            type: 'area',
            fontFamily: 'Inter, sans-serif',
            toolbar: { show: false },
            sparkline: { enabled: false },
            zoom: { enabled: false }
        },
        dataLabels: { enabled: false },
        stroke: {
            curve: 'smooth',
            width: 3.5,
            colors: ['#0085ff']
        },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.35,
                opacityTo: 0.02,
                stops: [0, 90, 100],
                colorStops: [
                    { offset: 0, color: '#0085ff', opacity: 0.35 },
                    { offset: 100, color: '#0085ff', opacity: 0.0 }
                ]
            }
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
                hideOverlappingLabels: true
            },
            axisBorder: { show: false },
            axisTicks: { show: false }
        },
        yaxis: {
            labels: {
                formatter: function (value) {
                    if (value >= 1000000) {
                        return 'Rp ' + (value / 1000000).toFixed(1) + ' jt';
                    } else if (value >= 1000) {
                        return 'Rp ' + (value / 1000).toFixed(0) + ' rb';
                    }
                    return 'Rp ' + value;
                },
                style: {
                    colors: '#94a3b8',
                    fontSize: '11px',
                    fontWeight: 500
                }
            }
        },
        tooltip: {
            theme: 'light',
            y: {
                formatter: function (val) {
                    return 'Rp ' + Number(val).toLocaleString('id-ID');
                }
            }
        },
        grid: {
            borderColor: '#f1f5f9',
            strokeDashArray: 4,
            padding: { top: 0, right: 10, bottom: 0, left: 10 }
        }
    };

    const chartEl = document.getElementById('chart-pendapatan');
    if (chartEl && typeof ApexCharts !== 'undefined') {
        const chart = new ApexCharts(chartEl, chartOptions);
        chart.render();
    }

    // Filter periode (Flowbite Dropdown Button) & rentang tanggal (Flowbite Datepicker)
    const form         = document.getElementById('form-periode');
    const periodeInput = document.getElementById('periode');
    const labelPeriode = document.getElementById('label-periode-aktif');
    const mulaiHidden  = document.getElementById('mulai');
    const akhirHidden  = document.getElementById('akhir');
    const mulaiDisplay = document.getElementById('mulai-display');
    const akhirDisplay = document.getElementById('akhir-display');

    const dua = (n) => String(n).padStart(2, '0');
    const iso = (d) => d.getFullYear() + '-' + dua(d.getMonth() + 1) + '-' + dua(d.getDate());
    const dmy = (d) => dua(d.getDate()) + '/' + dua(d.getMonth() + 1) + '/' + d.getFullYear();

    const parseDmyToIso = (val) => {
        const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(String(val || '').trim());
        if (!m) return null;
        const dd = Number(m[1]), mm = Number(m[2]), yyyy = Number(m[3]);
        const dt = new Date(yyyy, mm - 1, dd);
        if (dt.getFullYear() !== yyyy || dt.getMonth() !== (mm - 1) || dt.getDate() !== dd) {
            return null;
        }
        return `${yyyy}-${dua(mm)}-${dua(dd)}`;
    };

    if (periodeInput && form && mulaiHidden && akhirHidden) {
        document.querySelectorAll('[data-periode-option]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const val   = btn.getAttribute('data-periode-option') || 'bulanan';
                const label = btn.getAttribute('data-periode-label') || 'Bulanan';
                periodeInput.value = val;
                if (labelPeriode) labelPeriode.textContent = label;

                if (val === 'kustom') {
                    if (mulaiDisplay) mulaiDisplay.focus();
                    return;
                }

                const t = new Date();
                let a = new Date(t), b = new Date(t);
                if (val === 'harian') {
                    a = new Date(t);
                    b = new Date(t);
                } else if (val === 'mingguan') {
                    a.setDate(t.getDate() - 6);
                } else if (val === 'bulanan') {
                    a = new Date(t.getFullYear(), t.getMonth(), 1);
                    b = new Date(t.getFullYear(), t.getMonth() + 1, 0);
                } else if (val === 'tahunan') {
                    a = new Date(t.getFullYear(), 0, 1);
                    b = new Date(t.getFullYear(), 11, 31);
                }

                mulaiHidden.value = iso(a);
                akhirHidden.value = iso(b);
                if (mulaiDisplay) mulaiDisplay.value = dmy(a);
                if (akhirDisplay) akhirDisplay.value = dmy(b);
                form.submit();
            });
        });

        const handleDateSelection = (sourceEl) => {
            const isoMulai = parseDmyToIso(mulaiDisplay ? mulaiDisplay.value : '');
            const isoAkhir = parseDmyToIso(akhirDisplay ? akhirDisplay.value : '');
            if (!isoMulai || !isoAkhir) return;

            let mVal = isoMulai;
            let aVal = isoAkhir;
            if (mVal > aVal) {
                if (sourceEl === mulaiDisplay) {
                    aVal = mVal;
                } else {
                    mVal = aVal;
                }
            }

            mulaiHidden.value = mVal;
            akhirHidden.value = aVal;
            periodeInput.value = 'kustom';
            form.submit();
        };

        [mulaiDisplay, akhirDisplay].forEach((el) => {
            if (!el) return;
            el.addEventListener('changeDate', () => handleDateSelection(el));
            el.addEventListener('change', () => handleDateSelection(el));
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
