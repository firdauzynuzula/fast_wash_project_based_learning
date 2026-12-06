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

    <!-- Header Dokumen Khusus Cetak (Hanya tampil saat window.print() / PDF) -->
    <div class="hidden print:block border-b-2 border-slate-900 pb-4 mb-6">
        <div class="flex justify-between items-start">
            <div>
                <h1 class="text-2xl font-black uppercase tracking-wider text-slate-900">Fast Wash Laundry</h1>
                <p class="text-sm font-semibold text-slate-700">Laporan Keuangan & Pendapatan</p>
                <p class="text-xs text-slate-500 mt-1">Periode: <?= e($labelPeriode) ?></p>
            </div>
            <div class="text-right text-xs text-slate-500">
                <p>Dicetak pada: <?= date('d F Y, H:i') ?></p>
                <p>Oleh: Pemilik Toko</p>
            </div>
        </div>
    </div>

    <!-- Header Judul Halaman & Tombol Unduh PDF (Persis Fast Wash - Laporan (Pemilik).png) -->
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pt-1">
        <div>
            <p class="text-sm font-semibold text-[#0085ff]">Keuangan Fast Wash</p>
            <h1 class="text-3xl font-bold tracking-tight text-[#0085ff] mt-0.5">Laporan Pendapatan</h1>
            <p class="text-sm text-slate-500 mt-1"><?= e($labelPeriode) ?></p>
        </div>

        <button type="button"
                onclick="window.print()"
                class="no-print inline-flex items-center gap-2 px-5 py-2.5 bg-[#0085ff] hover:bg-blue-600 text-white text-sm font-semibold rounded-xl transition-colors shadow-xs self-start sm:self-auto">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
            </svg>
            Unduh PDF
        </button>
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

    <!-- Filter Bar di Bawah Kartu KPI (Persis Fast Wash - Laporan (Pemilik).png) -->
    <div class="no-print">
        <form id="form-periode" method="GET" action="<?= $base ?>laporan" class="flex flex-wrap items-center gap-4">
            <!-- Filter Periode -->
            <div class="w-36 sm:w-44">
                <label for="periode" class="block text-xs font-medium text-slate-500 mb-1.5">Periode</label>
                <div class="relative">
                    <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <select id="periode"
                            name="periode"
                            class="bg-white border border-slate-200 text-slate-800 text-sm font-medium rounded-2xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full ps-10 p-2.5 shadow-xs">
                        <option value="bulanan" <?= $periode === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
                        <option value="harian" <?= $periode === 'harian' ? 'selected' : '' ?>>Harian</option>
                        <option value="mingguan" <?= $periode === 'mingguan' ? 'selected' : '' ?>>Mingguan</option>
                        <option value="tahunan" <?= $periode === 'tahunan' ? 'selected' : '' ?>>Tahunan</option>
                        <option value="kustom" <?= $periode === 'kustom' ? 'selected' : '' ?>>Kustom</option>
                    </select>
                </div>
            </div>

            <!-- Tanggal Mulai -->
            <div class="w-40 sm:w-48">
                <label for="mulai" class="block text-xs font-medium text-slate-500 mb-1.5">Tanggal mulai</label>
                <div class="relative">
                    <input type="date"
                           id="mulai"
                           name="mulai"
                           value="<?= e($mulai) ?>"
                           class="bg-white border border-slate-200 text-slate-800 text-sm font-medium rounded-2xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5 shadow-xs">
                </div>
            </div>

            <!-- Tanggal Akhir -->
            <div class="w-40 sm:w-48">
                <label for="akhir" class="block text-xs font-medium text-slate-500 mb-1.5">Tanggal akhir</label>
                <div class="relative">
                    <input type="date"
                           id="akhir"
                           name="akhir"
                           value="<?= e($akhir) ?>"
                           class="bg-white border border-slate-200 text-slate-800 text-sm font-medium rounded-2xl focus:ring-[#0085ff] focus:border-[#0085ff] block w-full p-2.5 shadow-xs">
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

    // Filter periode: otomatis sesuaikan tanggal dan kirim form
    const form    = document.getElementById('form-periode');
    const periode = document.getElementById('periode');
    const mulai   = document.getElementById('mulai');
    const akhir   = document.getElementById('akhir');

    const dua = (n) => String(n).padStart(2, '0');
    const iso = (d) => d.getFullYear() + '-' + dua(d.getMonth() + 1) + '-' + dua(d.getDate());

    if (periode && form && mulai && akhir) {
        periode.addEventListener('change', () => {
            const t = new Date();
            let a = new Date(t), b = new Date(t);

            if (periode.value === 'harian') {
                a = new Date(t);
                b = new Date(t);
            } else if (periode.value === 'mingguan') {
                a.setDate(t.getDate() - 6);
            } else if (periode.value === 'bulanan') {
                a = new Date(t.getFullYear(), t.getMonth(), 1);
                b = new Date(t.getFullYear(), t.getMonth() + 1, 0);
            } else if (periode.value === 'tahunan') {
                a = new Date(t.getFullYear(), 0, 1);
                b = new Date(t.getFullYear(), 11, 31);
            }

            if (periode.value !== 'kustom') {
                mulai.value = iso(a);
                akhir.value = iso(b);
            }
            form.submit();
        });

        [mulai, akhir].forEach((el) => el.addEventListener('change', () => {
            periode.value = 'kustom';
            form.submit();
        }));
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
